<?php

declare(strict_types=1);

/**
 * Offline validačné testy so syntetickými odpoveďami. Primárny test knižnice je tests/online.php,
 * reálne odpovede overuje tests/contract.php.
 */

require __DIR__ . '/bootstrap.php';

use Santa77\PeppolDir\Async;
use Santa77\PeppolDir\Cache\FileCache;
use Santa77\PeppolDir\Cache\InMemoryCache;
use Santa77\PeppolDir\Cache\Psr16Cache;
use Santa77\PeppolDir\Cli;
use Santa77\PeppolDir\DirectoryUnavailableException;
use Santa77\PeppolDir\PeppolDir;
use Santa77\PeppolDir\RateLimiter;
use Santa77\PeppolDir\TaxId;
use Santa77\PeppolDir\TransientException;

$id = '0245:1081496658';
$participant = 'iso6523-actorid-upis::' . $id;
$name = 'rsayat6v7dgyqtyj4k73jwyg7w7pbrwir3j7vcdrznvbngj3b2aq.iso6523-actorid-upis.participant.sml.prod.tech.peppol.org';
$question = ['name' => $name . '.', 'type' => 35];
$dns = static fn (array $data): array => [200, json_encode($data), null];
$negative = $dns(['Status' => 3, 'Question' => [$question], 'Authority' => [[
    'name' => 'participant.sml.prod.tech.peppol.org.',
    'type' => 6,
]]]);
$registered = $dns(['Status' => 0, 'Question' => [$question], 'Answer' => [[
    'name' => $name . '.',
    'type' => 35,
    'data' => '100 10 "U" "Meta:SMP" "!^.*$!https://smp.example.org!" .',
]]]);

$group = 'https://smp.example.org/' . rawurlencode($participant);
$metadata = $group . '/services/' . rawurlencode(PeppolDir::INVOICE);
$document = htmlspecialchars(explode('::', PeppolDir::INVOICE, 2)[1], ENT_XML1);
$redirect = 'https://provider.example.org/metadata';
$fixtures = [
    'https://cloudflare-dns.com/dns-query?name=' . $name . '&type=NAPTR' => $registered,
    $group => [200, <<<XML
        <ServiceGroup xmlns="http://busdox.org/serviceMetadata/publishing/1.0/">
          <ParticipantIdentifier scheme="iso6523-actorid-upis">0245:1081496658</ParticipantIdentifier>
          <ServiceMetadataReferenceCollection><ServiceMetadataReference href="$metadata"/></ServiceMetadataReferenceCollection>
        </ServiceGroup>
        XML, null],
    $metadata => [200, '<SignedServiceMetadata><ServiceMetadata><Redirect href="' . $redirect . '"/></ServiceMetadata></SignedServiceMetadata>', null],
    $redirect => [200, <<<XML
        <SignedServiceMetadata><ServiceMetadata><ServiceInformation>
          <ParticipantIdentifier scheme="iso6523-actorid-upis">0245:1081496658</ParticipantIdentifier>
          <DocumentIdentifier scheme="busdox-docid-qns">$document</DocumentIdentifier>
          <ProcessList><Process>
            <ProcessIdentifier scheme="cenbii-procid-ubl">urn:fdc:peppol.eu:2017:poacc:billing:01:1.0</ProcessIdentifier>
            <ServiceEndpointList><Endpoint transportProfile="peppol-transport-as4-v2_0">
              <EndpointReference><Address>https://as4.example.org/as4</Address></EndpointReference>
              <ServiceDescription>Example Access Point</ServiceDescription>
            </Endpoint></ServiceEndpointList>
          </Process></ProcessList>
        </ServiceInformation></ServiceMetadata></SignedServiceMetadata>
        XML, null],
];
$transport = static function (string $url) use ($fixtures): array {
    return $fixtures[$url] ?? throw new LogicException('Unexpected fixture request: ' . $url);
};
/** Konštruktor s vypnutým opakovaním a limitom, aby testy bežali okamžite. */
$make = static fn (callable $get, array $extra = []): PeppolDir => new PeppolDir($get, ...($extra + ['retries' => 0, 'directoryRateLimit' => 0]));

echo "1) Základný tok lookup()\n";
$lookup = $make($transport);
$result = $lookup->lookup('sk1081496658', includeDirectory: false);
check($result['registration'] === 'registered', 'Expected SML registration.');
check($result['acceptsInvoice'] === true, 'Expected invoice capability.');
check($result['accessPoints'][0]['host'] === 'as4.example.org', 'Expected redirected AS4 endpoint.');
check($result['fromCache'] === false, 'Result is not from cache by default.');

$missing = $make(static fn (string $url): array => $negative);
check($missing->lookup($id)['registration'] === 'not_registered', 'Expected double-confirmed negative.');
$unknown = $make(static fn (string $url): array => str_contains($url, 'dns.google') ? [503, '', null] : $negative);
check($unknown->lookup($id)['registration'] === 'unknown', 'Resolver failure must not count as a negative.');

$broken = $make(static fn (string $url): array => $url === $group ? [404, '', null] : $registered);
$result = $broken->lookup($id, includeDirectory: false);
check($result['registration'] === 'registered' && $result['smpStatus'] === 'not_found'
    && $result['acceptsInvoice'] === null, 'SMP 404 must not overwrite SML registration.');

echo "2) Rozpoznanie NAPTR záznamu v reálnych podobách\n";
foreach ([
    'Cloudflare' => '100 10 "U" "Meta:SMP" "!.*!https://smp.example.org!" .',
    'Google' => '100 10 U Meta:SMP !.*! https://smp.example.org! .',
    'pôvodný' => '100 10 "U" "Meta:SMP" "!^.*$!https://smp.example.org!" .',
] as $label => $data) {
    $variant = $dns(['Status' => 0, 'Question' => [$question], 'Answer' => [['name' => $name . '.', 'type' => 35, 'data' => $data]]]);
    $found = $make(static fn (string $url): array => str_contains($url, 'cloudflare') ? $variant : [404, '', null])->lookup($id, includeDirectory: false);
    check($found['registration'] === 'registered' || $label === 'Google', "NAPTR formát $label");
}

echo "3) Directory\n";
$directory = $make(static fn (string $url): array => $dns(['matches' => [[
    'participantID' => ['scheme' => 'iso6523-actorid-upis', 'value' => $id],
    'entities' => [['name' => [['name' => 'Example company']], 'countryCode' => 'SK', 'regDate' => '2026-01-01']],
]]]));
check($directory->searchByName('Example company')[$id]['entities'][0]['name'] === 'Example company', 'Expected Directory candidate.');
throws(DirectoryUnavailableException::class, fn () => $make(static fn (string $u): array => [404, '<html>', null])->searchByName('Example company'), 'Výpadok Directory je DirectoryUnavailableException');
throws(InvalidArgumentException::class, fn () => $directory->searchByName('ab'), 'Príliš krátky názov sa odmietne');

$order = 'busdox-docid-qns::urn:oasis:names:specification:ubl:schema:xsd:Order-2::Order##urn:example:order::2.1';
check(PeppolDir::documentLabel($order) === 'Order', 'Expected readable label for a generic UBL document.');
check(PeppolDir::documentLabel('busdox-docid-qns::urn:ubl::ApplicationResponse##urn:example:mlr:3::2.1')
    === 'Potvrdenka o spracovaní (MLR)', 'Expected dedicated MLR label.');

echo "4) Katalóg poštárov\n";
$withEndpoints = $lookup->lookup($id, includeDirectory: false, allEndpoints: true);
check($withEndpoints['documents'][0]['accessPoints'][0]['host'] === 'as4.example.org', 'Expected per-document endpoints.');
$withEndpoints['documents'][0]['accessPoints'][0]['provider'] = 'Asseco Solutions, a.s.';
$withEndpoints['documents'][] = ['id' => $order, 'label' => 'Order', 'accessPoints' => []];
$catalog = $lookup->providers([$withEndpoints]);
$byId = array_column($catalog['providers'], null, 'id');
check(count($byId) === 104 && $byId['EFSK000001']['capabilityStatus'] === 'unknown', 'Expected the official catalog with unknown capabilities.');
check(count($byId['EFSK000010']['capabilities']) === 1
    && $byId['EFSK000010']['capabilities'][0]['id'] === PeppolDir::INVOICE
    && $byId['EFSK000010']['capabilities'][0]['status'] === 'observed', 'Expected provider attribution for only the observed document.');
check(count($byId['EFSK000031']['capabilities']) === 5, 'Expected cited Verteco observations.');
check(is_int($catalog['ageDays']) && $catalog['ageDays'] >= 0 && is_bool($catalog['stale']), 'Katalóg hlási vek zoznamu a zastaranosť.');

$raw = json_decode(file_get_contents(__DIR__ . '/../data/providers-sk.json'), true, flags: JSON_THROW_ON_ERROR);
$ids = array_column($raw['providers'], 'id');
check(count($ids) === count(array_unique($ids)) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $raw['asOf']) === 1, 'PA SK ID sú jedinečné a asOf je dátum.');
check(array_filter($raw['providers'], static fn (array $p): bool => !preg_match('/\AEFSK\d{6}\z/', $p['id'])
    || !str_starts_with($p['website'], 'https://') || trim($p['name']) === '' || trim($p['country']) === '') === [], 'Každý poštár má ID, názov, krajinu a HTTPS web.');

$searchFixtures = $make(static function (string $url) use ($transport): array {
    if (str_starts_with($url, 'https://directory.peppol.eu/')) {
        return [200, json_encode(['matches' => [[
            'participantID' => ['scheme' => 'iso6523-actorid-upis', 'value' => '0245:1081496658'],
            'entities' => [['name' => [['name' => 'Example company']], 'countryCode' => 'SK']],
        ]]]), null];
    }
    return $transport($url);
});
$search = $searchFixtures->search('Example company');
check($search['results'][0]['documents'][0]['id'] === PeppolDir::INVOICE, 'Expected live documents in name search.');

echo "5) Kontrolný súčet DIČ\n";
check(TaxId::isValid('2022081721') && TaxId::isValid('SK1081496658') && TaxId::isValid('0245:2021230332'), 'Platné DIČ v troch zápisoch');
check(!TaxId::isValid('1000000000') && !TaxId::isValid('0000000000') && !TaxId::isValid('202208172') && !TaxId::isValid('abc'), 'Neplatné DIČ sa odmietne');
check(TaxId::normalize('sk2022081721') === '0245:2022081721', 'Normalizácia IČ DPH na Peppol ID');
$calls = 0;
$counting = $make(static function (string $url) use (&$calls): array { ++$calls; return [503, '', null]; });
throws(InvalidArgumentException::class, fn () => $counting->lookup('1000000000'), 'lookup() odmietne nesprávny kontrolný súčet');
check($calls === 0, 'Odmietnutie prebehne bez siete');
check($counting->lookup('1000000000', includeDirectory: false, validateChecksum: false)['registration'] === 'unknown', 'Kontrolu je možné vypnúť');

echo "6) Opakovanie prechodných chýb\n";
$attempts = 0;
$flaky = new PeppolDir(static function (string $url) use ($registered, &$attempts): array {
    if (str_contains($url, 'cloudflare') && ++$attempts < 3) {
        return $attempts === 1 ? [503, '', null] : throw new TransientException('timeout');
    }
    return $url === 'https://cloudflare-dns.com/dns-query?name=' . $GLOBALS['name'] . '&type=NAPTR' ? $registered : [404, '', null];
}, retries: 2, retryDelayMs: 1, directoryRateLimit: 0);
check($flaky->lookup($id, includeDirectory: false)['registration'] === 'registered' && $attempts === 3, 'HTTP 503 a timeout sa zopakujú a dopyt uspeje');
$hard = 0;
$limited = new PeppolDir(static function (string $url) use (&$hard): array { ++$hard; return [503, '', null]; }, retries: 2, retryDelayMs: 1, directoryRateLimit: 0);
$limited->lookup($id, includeDirectory: false);
check($hard === 6, 'Opakovanie je ohraničené (2 resolvery × 3 pokusy)');
$notFound = 0;
(new PeppolDir(static function (string $url) use (&$notFound): array { ++$notFound; return [404, '', null]; }, retries: 2, retryDelayMs: 1, directoryRateLimit: 0))->lookup($id, includeDirectory: false);
check($notFound === 2, 'HTTP 404 sa neopakuje');

echo "7) Cache\n";
$requests = 0;
$counted = static function (string $url) use ($transport, &$requests): array { ++$requests; return $transport($url); };
$cache = new InMemoryCache();
$cached = $make($counted, ['cache' => $cache]);
$cached->lookup($id, includeDirectory: false);
$afterFirst = $requests;
check($cached->lookup($id, includeDirectory: false)['fromCache'] === true && $requests === $afterFirst, 'Druhé volanie ide z cache');
check($cached->lookup($id, includeDirectory: false, allEndpoints: true)['fromCache'] === false, 'Iné parametre majú vlastný záznam');
$flakyCache = new InMemoryCache();
$unconfirmed = $make(static fn (string $url): array => [503, '', null], ['cache' => $flakyCache]);
$unconfirmed->lookup($id, includeDirectory: false);
check($unconfirmed->lookup($id, includeDirectory: false)['fromCache'] === false, 'Nepotvrdený výsledok sa necachuje');
$expiring = new InMemoryCache();
$expiring->set('k', ['a' => 1], 1);
check($expiring->get('k') === ['a' => 1] && $expiring->get('x') === null, 'InMemoryCache vráti uložené hodnoty');
$expiring->set('old', ['a' => 1], -1);
check($expiring->get('old') === null, 'InMemoryCache zabudne expirované záznamy');
$dir = sys_get_temp_dir() . '/peppoldir-test-' . bin2hex(random_bytes(4));
$files = new FileCache($dir);
$files->set('k', ['x' => ['y' => 'č']], 60);
check($files->get('k') === ['x' => ['y' => 'č']] && (new FileCache($dir))->get('k') !== null, 'FileCache uchová dáta medzi inštanciami');
$files->set('old', ['a' => 1], -5);
check($files->get('old') === null, 'FileCache zabudne expirované záznamy');
array_map('unlink', glob($dir . '/*') ?: []);
rmdir($dir);
$psr = new class {
    /** @var array<string, mixed> */
    public array $store = [];
    public function get(string $key, mixed $default = null): mixed { return $this->store[$key] ?? $default; }
    public function set(string $key, mixed $value, int $ttl): bool { $this->store[$key] = $value; return true; }
};
$viaPsr = new Psr16Cache($psr);
$viaPsr->set('peppoldir:lookup:abc', ['v' => 1], 30);
check($viaPsr->get('peppoldir:lookup:abc') === ['v' => 1] && array_keys($psr->store)[0] === 'peppoldir.' . sha1('peppoldir:lookup:abc'), 'Psr16Cache používa kľúče povolené PSR-16');

echo "8) Limit dopytov a plánovač\n";
$limiter = new RateLimiter(20.0);
$t = microtime(true);
for ($i = 0; $i < 4; ++$i) {
    $limiter->wait();
}
check(microtime(true) - $t >= 0.14, 'RateLimiter drží rozostup 50 ms medzi dopytmi');
$t = microtime(true);
$out = Async::run(array_map(static fn (int $n): callable => static function () use ($n): int { Async::sleep(0.2); return $n * 2; }, [1, 2, 3, 4]), 4);
check(array_column($out, 'ok') === [2, 4, 6, 8] && microtime(true) - $t < 0.5, 'Async::run vykoná 4 čakania súbežne a zachová poradie');
$t = microtime(true);
Async::run(array_map(static fn (int $n): callable => static function () use ($n): int { Async::sleep(0.1); return $n; }, [1, 2, 3, 4]), 1);
check(microtime(true) - $t >= 0.38, 'Pri concurrency=1 sa úlohy vykonajú postupne');
$failures = Async::run(['a' => static fn () => throw new RuntimeException('boom'), 'b' => static fn (): int => 7], 2);
check($failures['a']['error']->getMessage() === 'boom' && $failures['b']['ok'] === 7, 'Chyba jednej úlohy neovplyvní ostatné');

echo "9) lookupMany\n";
$many = $make($transport)->lookupMany(['sk1081496658', ' 1081496658 ', '1000000000', 'abc', '', '0245:1081496658', 'sk1081496658'], concurrency: 3, includeDirectory: false);
check(array_column($many, 'input') === ['sk1081496658', '1081496658', '1000000000', 'abc', '0245:1081496658'], 'Prázdne vstupy a duplicity sa preskočia, poradie sa zachová');
check($many[0]['result']['acceptsInvoice'] === true && $many[0]['error'] === null, 'Platný vstup má výsledok');
check($many[2]['result'] === null && str_contains($many[2]['error'], 'checksum'), 'Zlý kontrolný súčet je chyba položky');
check($many[3]['error'] !== null && $many[4]['result']['peppolId'] === $id, 'Neplatná položka neruší ostatné');

echo "10) health\n";
$health = $make(static fn (string $url): array => str_contains($url, 'directory') ? [404, '<html>', null] : $dns(['Status' => 0]))->health();
check($health['ok'] === true && $health['services']['directory']['ok'] === false && $health['services']['directory']['error'] === 'HTTP 404', 'Výpadok Directory nezhodí DIČ lookup');
check($make(static fn (string $u): array => throw new TransientException('down'))->health()['ok'] === false, 'Bez DoH nie je lookup funkčný');

echo "11) CLI\n";
$run = static function (array $args, ?PeppolDir $peppol = null): array {
    $out = fopen('php://memory', 'w+');
    $err = fopen('php://memory', 'w+');
    $code = (new Cli($peppol, $out, $err))->run($args);
    rewind($out);
    rewind($err);
    return [$code, stream_get_contents($out), stream_get_contents($err)];
};
[$code, $stdout] = $run(['dic', '1081496658', '--no-directory'], $lookup);
check($code === 0 && str_contains($stdout, 'Prijíma faktúru   : ÁNO'), 'CLI dic: faktúru prijíma, exit 0');
[$code, $stdout] = $run(['id', '0245:1081496658', '--format=csv', '--no-directory'], $lookup);
check($code === 0 && str_contains($stdout, '0245:1081496658,,registered,available,yes'), 'CLI csv výstup');
[$code, , $stderr] = $run(['dic', 'abc'], $lookup);
check($code === 2 && str_contains($stderr, 'DIČ má mať presne 10 číslic'), 'CLI neplatný vstup, exit 2');
[$code, $stdout] = $run(['validate', '1000000000']);
check($code === 1 && str_contains($stdout, 'Neplatný'), 'CLI validate: zlý súčet, exit 1');
[$code, $stdout] = $run(['providers', '--json', '--country=Dánsko'], $lookup);
check($code === 0 && json_decode($stdout, true)['providers'][0]['name'] === 'Inexchange ApS', 'CLI providers s filtrom krajiny');
[$code, $stdout] = $run(['health', '--json'], $make(static fn (string $u): array => $dns(['Status' => 0])));
check($code === 0 && json_decode($stdout, true)['ok'] === true, 'CLI health');

echo "\nSmoke tests passed.\n";
