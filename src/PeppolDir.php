<?php

declare(strict_types=1);

namespace Santa77\PeppolDir;

use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;
use Santa77\PeppolDir\Cache\CacheInterface;

final class PeppolDir
{
    private const SCHEME = 'iso6523-actorid-upis';
    private const ZONE = 'participant.sml.prod.tech.peppol.org';
    private const DIRECTORY = 'https://directory.peppol.eu/search/1.0/json';
    private const BILLING = 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0';
    public const INVOICE = 'busdox-docid-qns::urn:oasis:names:specification:ubl:schema:xsd:Invoice-2::Invoice##' . self::BILLING . '::2.1';
    public const CREDIT_NOTE = 'busdox-docid-qns::urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2::CreditNote##' . self::BILLING . '::2.1';

    private readonly \Closure $get;
    private readonly RateLimiter $directoryLimiter;

    /**
     * @param callable|null $get Optional HTTP transport for testing. Takes an absolute HTTPS URL, returns
     *                           [HTTP status, body, Location header or null], and throws on I/O errors
     *                           (throw TransientException to allow a retry). Custom transports must enforce
     *                           their own network and redirect policy.
     * @param CacheInterface|null $cache opt-in cache of lookup() and searchByName() results
     * @param int $cacheTtl seconds a successful result stays cached (not-registered results at most 60 s,
     *                      results with issues or without confirmation are never cached)
     * @param int $retries retries of transient failures (I/O errors, HTTP 429, 502, 503, 504)
     * @param int $retryDelayMs first retry delay; doubles with each attempt
     * @param float $directoryRateLimit maximum Peppol Directory requests per second (0 = unlimited)
     */
    public function __construct(
        ?callable $get = null,
        private readonly ?CacheInterface $cache = null,
        private readonly int $cacheTtl = 300,
        private readonly int $retries = 2,
        private readonly int $retryDelayMs = 200,
        float $directoryRateLimit = 2.0,
    ) {
        $this->get = $get === null ? Http::get(...) : \Closure::fromCallable($get);
        $this->directoryLimiter = new RateLimiter($directoryRateLimit);
    }

    /** Same as lookup(), but returns a typed LookupResult. */
    public function check(string $taxId, bool $includeDirectory = true, ?string $endpointDocument = null, bool $allEndpoints = false, bool $validateChecksum = true): LookupResult
    {
        return LookupResult::from($this->lookup($taxId, $includeDirectory, $endpointDocument, $allEndpoints, $validateChecksum));
    }

    /**
     * @param bool $validateChecksum reject DIČ that fail the offline mod-11 check before any network request
     * @throws InvalidArgumentException on unsupported input or a failed checksum
     */
    public function lookup(string $taxId, bool $includeDirectory = true, ?string $endpointDocument = null, bool $allEndpoints = false, bool $validateChecksum = true): array
    {
        $id = TaxId::normalize($taxId, $validateChecksum);

        $cacheKey = null;
        if ($this->cache !== null) {
            $cacheKey = 'peppoldir:lookup:' . sha1(json_encode([$id, $includeDirectory, $endpointDocument, $allEndpoints]));
            $hit = $this->cache->get($cacheKey);
            if (is_array($hit)) {
                $hit['fromCache'] = true;
                return $hit;
            }
        }

        $result = $this->lookupLive($id, $includeDirectory, $endpointDocument, $allEndpoints);

        if ($cacheKey !== null) {
            $ttl = match (true) {
                $result['registration'] === 'registered' && $result['smpStatus'] === 'available' && $result['issues'] === [] => $this->cacheTtl,
                $result['registration'] === 'not_registered' && $result['issues'] === [] => min($this->cacheTtl, 60),
                default => 0,
            };
            if ($ttl > 0) {
                $this->cache->set($cacheKey, $result, $ttl);
            }
        }
        return $result;
    }

    /**
     * Checks many identifiers concurrently (Fibers and curl_multi). A failure of one item never affects the others.
     * Invalid inputs are reported per item without any network request.
     *
     * @param iterable<string> $taxIds
     * @param int $concurrency number of lookups in flight at once
     * @return list<array{input: string, result: ?array, error: ?string}> in input order, duplicates and empty lines removed
     */
    public function lookupMany(iterable $taxIds, int $concurrency = 8, bool $includeDirectory = true, bool $allEndpoints = false, bool $validateChecksum = true): array
    {
        $tasks = [];
        foreach ($taxIds as $input) {
            $input = trim((string) $input);
            if ($input !== '' && !isset($tasks[$input])) {
                $tasks[$input] = fn (): array => $this->lookup($input, $includeDirectory, null, $allEndpoints, $validateChecksum);
            }
        }

        $out = [];
        foreach (Async::run($tasks, $concurrency) as $input => $outcome) {
            $out[] = [
                'input' => (string) $input,
                'result' => $outcome['ok'] ?? null,
                'error' => isset($outcome['error']) ? $outcome['error']->getMessage() : null,
            ];
        }
        return $out;
    }

    /**
     * Quick probe of the services the library depends on. A failing Directory only affects name search
     * and Directory enrichment, a lookup by DIČ still works.
     *
     * @return array{checkedAt: string, ok: bool, services: array<string, array{ok: bool, ms: int, error: ?string}>}
     */
    public function health(): array
    {
        $probes = [
            'dnsCloudflare' => 'https://cloudflare-dns.com/dns-query?name=participant.sml.prod.tech.peppol.org&type=SOA',
            'dnsGoogle' => 'https://dns.google/resolve?name=participant.sml.prod.tech.peppol.org&type=SOA',
            'directory' => self::DIRECTORY . '?' . http_build_query(['participant' => self::SCHEME . '::0245:2022081721'], '', '&', PHP_QUERY_RFC3986),
        ];
        $services = [];
        foreach ($probes as $name => $url) {
            $started = microtime(true);
            $error = null;
            try {
                [$status, $body] = ($this->get)($url);
                if ($status !== 200) {
                    $error = "HTTP $status";
                } elseif ($name !== 'directory' && !is_array(json_decode($body, true))) {
                    $error = 'Invalid JSON';
                }
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
            $services[$name] = ['ok' => $error === null, 'ms' => (int) round((microtime(true) - $started) * 1000), 'error' => $error];
        }

        return [
            'checkedAt' => gmdate(DATE_ATOM),
            'ok' => ($services['dnsCloudflare']['ok'] || $services['dnsGoogle']['ok']),
            'services' => $services,
        ];
    }

    private function lookupLive(string $id, bool $includeDirectory, ?string $endpointDocument, bool $allEndpoints): array
    {
        $checkedAt = gmdate(DATE_ATOM);
        [$smpUrl, $status] = $this->discover($id);
        $result = [
            'peppolId' => $id,
            'checkedAt' => $checkedAt,
            'registration' => $status,
            'smpUrl' => $smpUrl,
            'smpStatus' => 'not_checked',
            'acceptsInvoice' => null,
            'documents' => [],
            'accessPoints' => [],
            'endpointDocument' => null,
            'directory' => null,
            'issues' => [],
            'fromCache' => false,
        ];

        if ($smpUrl === null) {
            if ($status === 'unknown') {
                $result['issues'][] = 'sml_unconfirmed';
            }
            return $result;
        }

        $participant = self::SCHEME . '::' . $id;
        $groupUrl = rtrim($smpUrl, '/') . '/' . rawurlencode($participant);
        try {
            $xml = $this->smp($groupUrl);
            if ($xml === null) {
                $result['smpStatus'] = 'not_found';
            } else {
                self::confirmIdentifier($xml, 'ServiceGroup', 'ParticipantIdentifier', $participant);
                $documents = self::documents($xml, $participant);
                $result['smpStatus'] = 'available';
                $result['acceptsInvoice'] = in_array(self::INVOICE, $documents, true);
                foreach ($documents as $document) {
                    $result['documents'][] = ['id' => $document, 'label' => self::documentLabel($document)];
                }
                $endpointDocument ??= $result['acceptsInvoice'] ? self::INVOICE : ($documents[0] ?? null);
                if ($endpointDocument !== null && in_array($endpointDocument, $documents, true)) {
                    $result['endpointDocument'] = $endpointDocument;
                    $result['accessPoints'] = $this->documentEndpoints($groupUrl, $participant, $endpointDocument, $result['issues']);
                }
                if ($allEndpoints) {
                    foreach ($result['documents'] as &$document) {
                        $document['accessPoints'] = $document['id'] === $result['endpointDocument']
                            ? $result['accessPoints']
                            : $this->documentEndpoints($groupUrl, $participant, $document['id'], $result['issues']);
                    }
                    unset($document);
                }
            }
        } catch (RuntimeException) {
            if ($result['smpStatus'] === 'available') {
                $result['issues'][] = 'smp_endpoint_unavailable';
            } else {
                $result['smpStatus'] = 'unavailable';
                $result['issues'][] = 'smp_group_unavailable';
            }
        }

        if ($includeDirectory) {
            try {
                $result['directory'] = $this->directory(['participant' => $participant])[$id] ?? null;
            } catch (RuntimeException) {
                $result['issues'][] = 'directory_unavailable';
            }
        }

        return $result;
    }

    /**
     * Returns the first Directory result page, keyed by short 0245 participant ID.
     * Call lookup() on the selected candidate to check live receipt capability.
     *
     * @throws DirectoryUnavailableException when the Directory does not answer
     */
    public function searchByName(string $name): array
    {
        $name = trim($name);
        if (preg_match_all('/[\p{L}\p{N}]/u', $name) < 3 || strlen($name) > 220) {
            throw new InvalidArgumentException('Expected a company name with at least three letters or digits.');
        }

        $cacheKey = $this->cache === null ? null : 'peppoldir:name:' . sha1(mb_strtolower($name));
        if ($cacheKey !== null && ($hit = $this->cache->get($cacheKey)) !== null) {
            return $hit;
        }
        $candidates = $this->directory(['q' => $name, 'country' => 'SK']);
        if ($cacheKey !== null && $candidates !== []) {
            $this->cache->set($cacheKey, $candidates, $this->cacheTtl);
        }
        return $candidates;
    }

    /** Verify a tax identifier or a bounded set of Directory name matches. */
    public function search(string $query, int $limit = 3): array
    {
        $query = trim($query);
        if (preg_match('/\A(?:(?:SK|0245:)?[0-9]+)\z/i', $query)) {
            return ['results' => [$this->lookup($query)], 'hasMoreCandidates' => false];
        }
        if ($limit < 1 || $limit > 10) {
            throw new InvalidArgumentException('The live name lookup limit must be between 1 and 10.');
        }
        $candidates = $this->searchByName($query);
        $results = [];
        foreach (array_slice($candidates, 0, $limit) as $candidate) {
            $result = $this->lookup($candidate['peppolId'], includeDirectory: false, validateChecksum: false);
            $result['directory'] = $candidate;
            $results[] = $result;
        }
        return ['results' => $results, 'hasMoreCandidates' => count($candidates) > $limit];
    }

    public function providers(iterable $observations = []): array
    {
        return ProviderCatalog::read($observations);
    }

    private function documentEndpoints(string $groupUrl, string $participant, string $id, array &$issues): array
    {
        try {
            $metadata = $this->smp($groupUrl . '/services/' . rawurlencode($id), true);
            if ($metadata === null) {
                throw new RuntimeException('SMP returned no metadata for a listed document.');
            }
            self::confirmIdentifier($metadata, 'ServiceInformation', 'ParticipantIdentifier', $participant);
            self::confirmIdentifier($metadata, 'ServiceInformation', 'DocumentIdentifier', $id);
            $endpoints = self::endpoints($metadata);
            if ($endpoints === []) {
                $issues[] = 'no_active_as4_endpoint';
            }
            return $endpoints;
        } catch (RuntimeException) {
            $issues[] = 'smp_endpoint_unavailable';
            return [];
        }
    }

    private static function smlName(string $id): string
    {
        $bits = '';
        foreach (str_split(hash('sha256', strtolower($id), true)) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $hash = '';
        foreach (str_split($bits, 5) as $chunk) {
            $hash .= 'abcdefghijklmnopqrstuvwxyz234567'[bindec(str_pad($chunk, 5, '0'))];
        }
        return $hash . '.' . self::SCHEME . '.' . self::ZONE;
    }

    private function discover(string $id): array
    {
        $name = self::smlName($id);
        $negatives = 0;
        foreach (['https://cloudflare-dns.com/dns-query', 'https://dns.google/resolve'] as $resolver) {
            try {
                $data = $this->json($resolver . '?name=' . $name . '&type=NAPTR');
                if (!empty($data['TC']) || !empty($data['CD'])) {
                    continue;
                }
                $status = $data['Status'] ?? null;
                $question = $data['Question'][0] ?? [];
                if (rtrim(strtolower($question['name'] ?? ''), '.') !== $name || ($question['type'] ?? null) !== 35) {
                    continue;
                }
                $answers = $data['Answer'] ?? [];
                if (in_array($status, [0, 3], true) && $answers === []) {
                    // Require negative DNS evidence, not an empty or malformed API response.
                    foreach ($data['Authority'] ?? [] as $record) {
                        $zone = rtrim(strtolower($record['name'] ?? ''), '.');
                        if (($record['type'] ?? null) === 6 && $zone !== ''
                            && ($name === $zone || str_ends_with($name, '.' . $zone))) {
                            ++$negatives;
                            break;
                        }
                    }
                }
                if ($status !== 0) {
                    continue;
                }
                $candidates = [];
                foreach ($answers as $record) {
                    if (($record['type'] ?? null) === 35
                        && rtrim(strtolower($record['name'] ?? ''), '.') === $name
                        // Cloudflare vracia polia v uvodzovkach, Google bez nich; regexp je `!.*!` alebo `!^.*$!`.
                        && preg_match('~\A([0-9]+)\s+([0-9]+)\s+"?u"?\s+"?meta:smp"?\s+"?!(?:\^\.\*\$|\.\*)!(https://[^!\s"]+)!"?\s+\.\z~i', $record['data'] ?? '', $m)) {
                        $candidates[] = [(int) $m[1], (int) $m[2], $m[3]];
                    }
                }
                if ($candidates !== []) {
                    sort($candidates);
                    Http::host($candidates[0][2], false);
                    return [$candidates[0][2], 'registered'];
                }
            } catch (RuntimeException) {
                // An unsuccessful resolver is not evidence of a negative registration.
            }
        }
        return [null, $negatives === 2 ? 'not_registered' : 'unknown'];
    }

    private function smp(string $url, bool $followMetadataRedirect = false): ?DOMXPath
    {
        for ($hop = 0; $hop <= 3; ++$hop) {
            Http::host($url, false);
            [$status, $body, $location] = $this->request($url);
            if (in_array($status, [301, 302, 303, 307, 308], true) && is_string($location)) {
                if (str_starts_with($location, '/') && !str_starts_with($location, '//')) {
                    $url = 'https://' . Http::host($url, false) . $location;
                } else {
                    $url = $location;
                }
                continue;
            }
            if ($status === 404) {
                return null;
            }
            if ($status !== 200) {
                throw new RuntimeException("SMP returned HTTP $status.");
            }

            $document = new DOMDocument();
            if ($body === '' || !@$document->loadXML($body, LIBXML_NONET) || $document->doctype !== null) {
                throw new RuntimeException('Invalid SMP XML.');
            }
            $xml = new DOMXPath($document);
            $redirect = $xml->evaluate('string(/*[local-name()="SignedServiceMetadata" or local-name()="ServiceMetadata"]//*[local-name()="Redirect"]/@href)');
            if ($followMetadataRedirect && $redirect !== '') {
                $url = $redirect;
                continue;
            }

            return $xml;
        }
        throw new RuntimeException('SMP redirect limit exceeded.');
    }

    private static function confirmIdentifier(DOMXPath $xml, string $parent, string $field, string $expected): void
    {
        $nodes = $xml->query('//*[local-name()="' . $parent . '"]/*[local-name()="' . $field . '"]');
        $node = $nodes->item(0);
        if ($nodes->length !== 1 || !$node instanceof \DOMElement || $node->getAttribute('scheme') . '::' . trim($node->textContent) !== $expected) {
            throw new RuntimeException("Unexpected SMP $field.");
        }
    }

    private static function documents(DOMXPath $xml, string $participant): array
    {
        $documents = [];
        foreach ($xml->query('/*[local-name()="ServiceGroup"]/*[local-name()="ServiceMetadataReferenceCollection"]/*[local-name()="ServiceMetadataReference"]/@href') as $href) {
            $path = parse_url($href->nodeValue, PHP_URL_PATH);
            if (!is_string($path) || !preg_match('~(?:^|/)([^/]+)/services/([^/]+)$~', $path, $match)
                || rawurldecode($match[1]) !== $participant) {
                throw new RuntimeException('Invalid SMP service metadata reference.');
            }
            $documents[] = rawurldecode($match[2]);
        }
        return array_values(array_unique($documents));
    }

    /** Display label for a full Peppol document type identifier. */
    public static function documentLabel(string $id): string
    {
        return match (true) {
            $id === self::INVOICE => 'Faktúra – Peppol BIS Billing 3.0 (EN 16931)',
            $id === self::CREDIT_NOTE => 'Dobropis – Peppol BIS Billing 3.0 (EN 16931)',
            str_contains($id, 'selfbilling:3.0') && str_contains($id, '::Invoice##') => 'Samofakturácia – faktúra (Peppol BIS Self-Billing 3.0)',
            str_contains($id, 'selfbilling:3.0') && str_contains($id, '::CreditNote##') => 'Samofakturácia – dobropis (Peppol BIS Self-Billing 3.0)',
            str_contains($id, ':mls:') => 'Stav spracovania správy (Peppol MLS)',
            str_contains($id, ':invoice_response:') => 'Odpoveď na faktúru (Invoice Response)',
            str_contains($id, ':mlr:') => 'Potvrdenka o spracovaní (MLR)',
            preg_match('/::([A-Za-z][A-Za-z0-9]*)(?:##|::|$)/', $id, $match) === 1 => $match[1],
            default => $id,
        };
    }

    private static function endpoints(DOMXPath $xml): array
    {
        $out = [];
        $now = time();
        foreach ($xml->query('//*[local-name()="ServiceInformation"]/*[local-name()="ProcessList"]/*[local-name()="Process"]') as $process) {
            $processId = $xml->evaluate('string(./*[local-name()="ProcessIdentifier"])', $process);
            $processScheme = $xml->evaluate('string(./*[local-name()="ProcessIdentifier"]/@scheme)', $process);
            foreach ($xml->query('./*[local-name()="ServiceEndpointList"]/*[local-name()="Endpoint"]', $process) as $endpoint) {
                $profile = $endpoint->getAttribute('transportProfile');
                $url = trim($xml->evaluate('string(./*[local-name()="EndpointReference"]/*[local-name()="Address"] | ./*[local-name()="EndpointURI"])', $endpoint));
                if ($profile !== 'peppol-transport-as4-v2_0' || !str_starts_with(strtolower($url), 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false) {
                    continue;
                }
                $starts = self::endpointDate($xml, $endpoint, 'ServiceActivationDate');
                $ends = self::endpointDate($xml, $endpoint, 'ServiceExpirationDate');
                if ($starts === false || $ends === false
                    || ($starts !== null && $starts > $now) || ($ends !== null && $ends <= $now)) {
                    continue;
                }

                $certificate = trim($xml->evaluate('string(./*[local-name()="Certificate"])', $endpoint));
                $subject = [];
                if ($certificate !== '') {
                    $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split(preg_replace('/\s+/', '', $certificate), 64, "\n") . "-----END CERTIFICATE-----\n";
                    $subject = (@openssl_x509_parse($pem)['subject'] ?? []);
                }
                $description = trim($xml->evaluate('string(./*[local-name()="ServiceDescription"])', $endpoint));
                $out[] = [
                    'url' => $url,
                    'host' => strtolower(parse_url($url, PHP_URL_HOST)),
                    'processId' => $processScheme . '::' . $processId,
                    'transportProfile' => $profile,
                    'provider' => $subject['O'] ?? null,
                    'description' => $description === '' ? null : $description,
                    'certificateCommonName' => $subject['CN'] ?? null,
                ];
            }
        }
        return $out;
    }

    private static function endpointDate(DOMXPath $xml, \DOMElement $endpoint, string $field): int|false|null
    {
        $value = trim($xml->evaluate('string(./*[local-name()="' . $field . '"])', $endpoint));
        if ($value === '') {
            return null;
        }
        if (!preg_match('/(?:Z|[+-]\d{2}:\d{2})$/i', $value)) {
            $value .= ' UTC';
        }
        return strtotime($value);
    }

    private function directory(array $query): array
    {
        try {
            $this->directoryLimiter->wait();
            $data = $this->json(self::DIRECTORY . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986), true);
            if (!isset($data['matches']) || !is_array($data['matches'])) {
                throw new RuntimeException('Unexpected Peppol Directory response.');
            }
        } catch (DirectoryUnavailableException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            throw new DirectoryUnavailableException('Peppol Directory is unavailable: ' . $e->getMessage(), 0, $e);
        }
        $out = [];
        foreach ($data['matches'] as $match) {
            $id = $match['participantID']['value'] ?? '';
            if (($match['participantID']['scheme'] ?? '') !== self::SCHEME || !preg_match('/\A0245:[0-9]{10}\z/', $id)) {
                continue;
            }
            $entities = [];
            foreach ($match['entities'] ?? [] as $entity) {
                if (($entity['countryCode'] ?? '') !== 'SK') {
                    continue;
                }
                foreach ($entity['name'] ?? [] as $name) {
                    if (is_string($name['name'] ?? null)) {
                        $entities[] = [
                            'name' => $name['name'],
                            'registeredInDirectoryOn' => $entity['regDate'] ?? null,
                        ];
                    }
                }
            }
            if ($entities !== []) {
                $out[$id] = ['peppolId' => $id, 'entities' => $entities];
            }
        }
        return $out;
    }

    /** One transport call with a bounded retry of transient failures and exponential backoff. */
    private function request(string $url): array
    {
        for ($attempt = 0;; ++$attempt) {
            try {
                $response = ($this->get)($url);
            } catch (TransientException $e) {
                if ($attempt >= $this->retries) {
                    throw $e;
                }
                Async::sleep($this->retryDelayMs * (2 ** $attempt) / 1000);
                continue;
            }
            if ($attempt < $this->retries && in_array($response[0], [429, 502, 503, 504], true)) {
                Async::sleep($this->retryDelayMs * (2 ** $attempt) / 1000);
                continue;
            }
            return $response;
        }
    }

    private function json(string $url, bool $allowEmpty = false): array
    {
        [$status, $body] = $this->request($url);
        if ($status !== 200) {
            throw new RuntimeException("Lookup service returned HTTP $status.");
        }
        if ($allowEmpty && trim($body) === '') {
            return ['matches' => []];
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException('Invalid JSON from lookup service.');
        }
        return $data;
    }
}
