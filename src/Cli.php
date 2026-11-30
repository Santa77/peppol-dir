<?php

declare(strict_types=1);

namespace Santa77\PeppolDir;

use InvalidArgumentException;
use Santa77\PeppolDir\Cache\FileCache;

/**
 * Príkazový riadok `bin/peppol-dir`. Beží nad rovnakým API ako knižnica, takže slúži aj ako živý test.
 *
 * Návratové kódy: 0 = v poriadku (pri lookup: prijíma faktúru), 1 = neprijíma, nenájdený alebo neplatný,
 * 2 = nesprávne použitie alebo výpadok služby.
 */
final class Cli
{
    private const USAGE = <<<'TXT'
        Použitie: peppol-dir <príkaz> [argumenty] [voľby]

        Príkazy:
          dic <DIČ>                 živá kontrola podľa 10-miestneho DIČ
          icdph <IČ DPH>            živá kontrola podľa IČ DPH (SK + 10 číslic)
          id <Peppol ID>            živá kontrola podľa Peppol ID (0245:XXXXXXXXXX)
          lookup <hodnota>          rozpozná DIČ, IČ DPH aj Peppol ID
          name <názov>              vyhľadanie podľa názvu (Directory) a živé overenie kandidátov
          bulk <súbor|->            hromadná kontrola, jedno ID na riadok (# je komentár)
          validate <hodnota>        offline kontrola kontrolného súčtu DIČ
          providers                 katalóg certifikovaných poštárov
          health                    dostupnosť DNS-over-HTTPS a Peppol Directory

        Voľby:
          --json                    iba JSON (skratka za --format=json)
          --format=text|json|csv    formát výstupu (štandardne text)
          --limit=N                 počet kandidátov pri name, 1 až 10 (štandardne 3)
          --concurrency=N           súbežné dopyty pri bulk (štandardne 8)
          --country=KRAJINA         filter pri providers, napr. "Slovenská republika"
          --no-directory            nevolať Peppol Directory
          --no-checksum             nevyžadovať platný kontrolný súčet DIČ
          --cache-dir=ADRESÁR       súborová cache výsledkov
          --cache-ttl=SEKUNDY       platnosť cache (štandardne 300)
        TXT;

    /** @var resource */
    private $out;
    /** @var resource */
    private $err;

    /** @param resource|null $out @param resource|null $err */
    public function __construct(private readonly ?PeppolDir $peppol = null, $out = null, $err = null)
    {
        $this->out = $out ?? STDOUT;
        $this->err = $err ?? STDERR;
    }

    /** @param list<string> $args argumenty bez názvu skriptu */
    public function run(array $args): int
    {
        try {
            [$command, $positional, $options] = $this->parse($args);
            $peppol = $this->peppol ?? $this->build($options);
            return match ($command) {
                'dic', 'icdph', 'id', 'lookup' => $this->lookup($peppol, $command, $this->value($positional), $options),
                'name' => $this->name($peppol, $this->value($positional), $options),
                'bulk' => $this->bulk($peppol, $this->value($positional), $options),
                'validate' => $this->validate($this->value($positional), $options),
                'providers' => $this->providers($peppol, $options),
                'health' => $this->health($peppol, $options),
                default => throw new InvalidArgumentException("Neznámy príkaz „{$command}“."),
            };
        } catch (InvalidArgumentException $e) {
            fwrite($this->err, $e->getMessage() . "\n\n" . self::USAGE . "\n");
            return 2;
        } catch (\Throwable $e) {
            fwrite($this->err, 'Dopyt zlyhal: ' . get_class($e) . ': ' . $e->getMessage() . "\n");
            return 2;
        }
    }

    /** @return array{0: string, 1: list<string>, 2: array<string, string|bool>} */
    private function parse(array $args): array
    {
        $positional = [];
        $options = [];
        foreach ($args as $arg) {
            if (preg_match('/\A--([a-z-]+)(?:=(.*))?\z/s', $arg, $m)) {
                $options[$m[1]] = $m[2] ?? true;
            } else {
                $positional[] = $arg;
            }
        }
        if ($positional === [] || in_array($positional[0], ['help', '-h'], true) || isset($options['help'])) {
            throw new InvalidArgumentException('Chýba príkaz.');
        }
        $command = array_shift($positional);

        $known = ['json', 'format', 'limit', 'concurrency', 'country', 'no-directory', 'no-checksum', 'cache-dir', 'cache-ttl', 'help'];
        foreach (array_keys($options) as $name) {
            if (!in_array($name, $known, true)) {
                throw new InvalidArgumentException("Neznáma voľba --$name.");
            }
        }
        $format = isset($options['json']) ? 'json' : ($options['format'] ?? 'text');
        if (!in_array($format, ['text', 'json', 'csv'], true)) {
            throw new InvalidArgumentException('--format musí byť text, json alebo csv.');
        }
        $options['format'] = $format;
        return [$command, $positional, $options];
    }

    /** @param list<string> $positional */
    private function value(array $positional): string
    {
        $value = trim(implode(' ', $positional));
        if ($value === '') {
            throw new InvalidArgumentException('Chýba hodnota.');
        }
        return $value;
    }

    /** @param array<string, string|bool> $options */
    private function build(array $options): PeppolDir
    {
        $cache = isset($options['cache-dir']) && is_string($options['cache-dir']) ? new FileCache($options['cache-dir']) : null;
        return new PeppolDir(cache: $cache, cacheTtl: (int) ($options['cache-ttl'] ?? 300));
    }

    /** @param array<string, string|bool> $options */
    private function lookup(PeppolDir $peppol, string $mode, string $value, array $options): int
    {
        $patterns = [
            'dic' => ['/\A[0-9]{10}\z/', 'DIČ má mať presne 10 číslic, napr. 2022081721.'],
            'icdph' => ['/\ASK[0-9]{10}\z/i', 'IČ DPH má tvar SK + 10 číslic, napr. SK2022081721.'],
            'id' => ['/\A0245:[0-9]{10}\z/', 'Peppol ID má tvar 0245:XXXXXXXXXX, napr. 0245:2022081721.'],
        ];
        if (isset($patterns[$mode]) && !preg_match($patterns[$mode][0], $value)) {
            throw new InvalidArgumentException($patterns[$mode][1]);
        }
        try {
            $result = $peppol->lookup($value, includeDirectory: !isset($options['no-directory']), allEndpoints: true, validateChecksum: !isset($options['no-checksum']));
        } catch (InvalidArgumentException $e) {
            throw $e;
        }
        $this->render([$result], "$mode = $value", false, $options);
        return $result['acceptsInvoice'] === true ? 0 : 1;
    }

    /** @param array<string, string|bool> $options */
    private function name(PeppolDir $peppol, string $name, array $options): int
    {
        $limit = (int) ($options['limit'] ?? 3);
        if ($limit < 1 || $limit > 10) {
            throw new InvalidArgumentException('--limit musí byť od 1 do 10.');
        }
        $candidates = $peppol->searchByName($name);
        $results = [];
        foreach (array_slice($candidates, 0, $limit) as $candidate) {
            $result = $peppol->lookup($candidate['peppolId'], includeDirectory: false, allEndpoints: true, validateChecksum: false);
            $result['directory'] = $candidate;
            $results[] = $result;
        }
        $this->render($results, "name = $name", count($candidates) > $limit, $options);
        return array_filter($results, static fn (array $r): bool => $r['acceptsInvoice'] === true) !== [] ? 0 : 1;
    }

    /** @param array<string, string|bool> $options */
    private function bulk(PeppolDir $peppol, string $source, array $options): int
    {
        $raw = $source === '-' ? stream_get_contents(STDIN) : @file_get_contents($source);
        if ($raw === false) {
            throw new InvalidArgumentException("Súbor „{$source}“ sa nepodarilo prečítať.");
        }
        $inputs = [];
        foreach (preg_split('/\R/', $raw) as $line) {
            $line = trim(preg_replace('/\s*#.*\z/', '', $line));
            if ($line !== '') {
                $inputs[] = $line;
            }
        }
        $rows = $peppol->lookupMany(
            $inputs,
            concurrency: (int) ($options['concurrency'] ?? 8),
            includeDirectory: !isset($options['no-directory']),
            validateChecksum: !isset($options['no-checksum']),
        );

        $format = $options['format'];
        $errors = 0;
        if ($format === 'json') {
            $this->json(['results' => array_values($rows)]);
        } else {
            $csv = $format === 'csv';
            if ($csv) {
                $this->csv(['input', 'peppolId', 'name', 'registration', 'smpStatus', 'acceptsInvoice', 'provider', 'endpoint', 'error']);
            }
            foreach ($rows as $row) {
                $r = $row['result'];
                $errors += $row['error'] !== null ? 1 : 0;
                $fields = [
                    $row['input'], $r['peppolId'] ?? '', $this->names($r['directory'] ?? null), $r['registration'] ?? '', $r['smpStatus'] ?? '',
                    isset($r) ? ($r['acceptsInvoice'] === null ? '' : ($r['acceptsInvoice'] ? 'yes' : 'no')) : '',
                    implode(' | ', array_unique(array_filter(array_column($r['accessPoints'] ?? [], 'provider')))),
                    $r['accessPoints'][0]['url'] ?? '', $row['error'] ?? '',
                ];
                if ($csv) {
                    $this->csv($fields);
                } else {
                    $label = $row['error'] !== null ? 'CHYBA ' . $row['error'] : ($r['acceptsInvoice'] === true ? 'prijíma faktúru' : ($r['registration'] === 'registered' ? 'registrovaný, faktúru neprijíma' : $r['registration']));
                    fwrite($this->out, sprintf("%-18s %-45s %s\n", $row['input'], $this->names($r['directory'] ?? null) ?: '-', $label));
                }
            }
        }
        return $errors === 0 ? 0 : 1;
    }

    /** @param array<string, string|bool> $options */
    private function validate(string $value, array $options): int
    {
        $valid = TaxId::isValid($value);
        if ($options['format'] === 'json') {
            $this->json(['input' => $value, 'valid' => $valid]);
        } else {
            fwrite($this->out, $valid ? "Platný kontrolný súčet: $value\n" : "Neplatný kontrolný súčet (10 číslic, prvá nenulová, deliteľné 11): $value\n");
        }
        return $valid ? 0 : 1;
    }

    /** @param array<string, string|bool> $options */
    private function providers(PeppolDir $peppol, array $options): int
    {
        $catalog = $peppol->providers();
        $rows = $catalog['providers'];
        if (isset($options['country']) && is_string($options['country'])) {
            $rows = array_values(array_filter($rows, static fn (array $p): bool => mb_strtolower($p['country']) === mb_strtolower($options['country'])));
        }
        if ($options['format'] === 'json') {
            $this->json(['asOf' => $catalog['asOf'], 'source' => $catalog['source'], 'ageDays' => $catalog['ageDays'], 'stale' => $catalog['stale'], 'providers' => $rows]);
            return 0;
        }
        if ($options['format'] === 'csv') {
            $this->csv(['id', 'name', 'country', 'website', 'capabilityStatus', 'capabilities']);
            foreach ($rows as $p) {
                $this->csv([$p['id'], $p['name'], $p['country'], $p['website'], $p['capabilityStatus'], count($p['capabilities'])]);
            }
            return 0;
        }
        fwrite($this->out, sprintf("Zoznam Finančnej správy z %s (%d dní), poštárov: %d%s\n", $catalog['asOf'], $catalog['ageDays'], count($rows), $catalog['stale'] ? ' ZASTARANÝ' : ''));
        foreach ($rows as $p) {
            fwrite($this->out, sprintf("%s  %-52s %-22s %s\n", $p['id'], mb_strimwidth($p['name'], 0, 52, '…'), $p['country'], $p['capabilityStatus']));
        }
        return 0;
    }

    /** @param array<string, string|bool> $options */
    private function health(PeppolDir $peppol, array $options): int
    {
        $health = $peppol->health();
        if ($options['format'] === 'json') {
            $this->json($health);
        } else {
            fwrite($this->out, 'Overené (UTC): ' . $health['checkedAt'] . "\n");
            foreach ($health['services'] as $name => $service) {
                fwrite($this->out, sprintf("%-14s %-4s %5d ms %s\n", $name, $service['ok'] ? 'OK' : 'CHYBA', $service['ms'], $service['error'] ?? ''));
            }
            fwrite($this->out, $health['ok'] ? "Lookup podľa DIČ je funkčný.\n" : "Lookup podľa DIČ nie je funkčný (nedostupné DNS-over-HTTPS).\n");
        }
        return array_filter($health['services'], static fn (array $s): bool => !$s['ok']) === [] ? 0 : 1;
    }

    /**
     * @param list<array<string, mixed>> $results
     * @param array<string, string|bool> $options
     */
    private function render(array $results, string $query, bool $hasMore, array $options): void
    {
        $format = $options['format'];
        if ($format === 'json') {
            $this->json(['query' => $query, 'hasMoreCandidates' => $hasMore, 'results' => $results]);
            return;
        }
        if ($format === 'csv') {
            $this->csv(['peppolId', 'name', 'registration', 'smpStatus', 'acceptsInvoice', 'provider', 'endpoint']);
            foreach ($results as $r) {
                $this->csv([$r['peppolId'], $this->names($r['directory']), $r['registration'], $r['smpStatus'],
                    $r['acceptsInvoice'] === null ? '' : ($r['acceptsInvoice'] ? 'yes' : 'no'),
                    implode(' | ', array_unique(array_filter(array_column($r['accessPoints'], 'provider')))), $r['accessPoints'][0]['url'] ?? '']);
            }
            return;
        }

        fwrite($this->out, "Dopyt: $query\n");
        if (count($results) !== 1 || str_starts_with($query, 'name')) {
            fwrite($this->out, 'Kandidátov z Directory: ' . count($results) . ($hasMore ? ' (existujú ďalší, zvýš --limit)' : '') . "\n");
        }
        foreach ($results as $r) {
            $names = $this->names($r['directory']);
            fwrite($this->out, "\n=== {$r['peppolId']}" . ($names !== '' ? " – $names" : '') . " ===\n");
            fwrite($this->out, sprintf("Registrácia v SML : %s\n", $r['registration']));
            fwrite($this->out, sprintf("SMP               : %s (%s)\n", $r['smpUrl'] ?? '-', $r['smpStatus']));
            fwrite($this->out, sprintf("Prijíma faktúru   : %s\n", $r['acceptsInvoice'] === null ? 'neznáme' : ($r['acceptsInvoice'] ? 'ÁNO' : 'NIE')));
            fwrite($this->out, sprintf("Overené (UTC)     : %s%s\n", $r['checkedAt'], ($r['fromCache'] ?? false) ? ' (z cache)' : ''));
            fwrite($this->out, sprintf("Problémy          : %s\n", $r['issues'] === [] ? '-' : implode(', ', $r['issues'])));
            fwrite($this->out, sprintf("Publikované doklady (%d):\n", count($r['documents'])));
            foreach ($r['documents'] as $doc) {
                $hosts = array_unique(array_column($doc['accessPoints'] ?? [], 'host'));
                fwrite($this->out, sprintf("  - %s [%s]\n", $doc['label'], $hosts === [] ? 'bez AS4 endpointu' : implode(', ', $hosts)));
            }
            $providers = array_unique(array_filter(array_column($r['accessPoints'], 'provider')));
            fwrite($this->out, sprintf("AS4 poskytovateľ  : %s\n", $providers === [] ? '-' : implode(', ', $providers)));
        }
        fwrite($this->out, "\n--- Úplný výstup (JSON) ---\n");
        fwrite($this->out, json_encode(count($results) === 1 && !str_starts_with($query, 'name') ? $results[0] : ['hasMoreCandidates' => $hasMore, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
    }

    private function names(?array $directory): string
    {
        return implode(' | ', array_column($directory['entities'] ?? [], 'name'));
    }

    private function json(array $data): void
    {
        fwrite($this->out, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
    }

    /** @param list<scalar|null> $fields */
    private function csv(array $fields): void
    {
        fputcsv($this->out, $fields, ',', '"', '');
    }
}
