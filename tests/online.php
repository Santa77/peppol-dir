<?php

declare(strict_types=1);

/**
 * PRIMÁRNY TEST: reálne dopyty na Cloudflare/Google DoH, SMP a Peppol Directory.
 * Spustenie: composer test:online   (vyžaduje verejný IPv4 prístup cez HTTPS)
 *
 * Overuje známe subjekty (Penta Hospitals SK, Obec Ožďany, Martin Nvoška AUTO - AGRO, neregistrované DIČ)
 * podľa DIČ, IČ DPH, Peppol ID aj názvu a všetky funkcie knižnice: kontrolný súčet, cache, hromadnú kontrolu,
 * typovaný výsledok, katalóg poštárov a CLI. Časti závislé od Peppol Directory sa pri jeho výpadku
 * preskočia (vypíše sa SKIP), lebo lookup podľa DIČ na ňom nezávisí.
 */

require __DIR__ . '/bootstrap.php';

use Santa77\PeppolDir\Cache\InMemoryCache;
use Santa77\PeppolDir\Cli;
use Santa77\PeppolDir\LookupResult;
use Santa77\PeppolDir\PeppolDir;
use Santa77\PeppolDir\Registration;
use Santa77\PeppolDir\SmpStatus;

const DIC = '2022081721';
const PEPPOL_ID = '0245:' . DIC;
const OBEC_DIC = '2021230332';
const AUTOAGRO_DIC = '1081496658';
const UNREGISTERED_DIC = '2021230398';

function skip(string $message): void
{
    echo "  SKIP $message\n";
}

/** @param array<string,mixed> $result */
function checkLive(array $result, string $label, string $id = PEPPOL_ID): void
{
    check($result['peppolId'] === $id, "$label: peppolId je $id");
    check($result['registration'] === 'registered', "$label: registracia v SML je registered");
    check(is_string($result['smpUrl']) && str_starts_with($result['smpUrl'], 'https://'), "$label: SMP URL z SML");
    check($result['smpStatus'] === 'available', "$label: SMP je dostupne");
    check($result['acceptsInvoice'] === true, "$label: prijima fakturu BIS Billing 3.0");
    check(in_array(PeppolDir::INVOICE, array_column($result['documents'], 'id'), true), "$label: faktura je medzi publikovanymi dokladmi");
    check($result['endpointDocument'] === PeppolDir::INVOICE, "$label: endpointDocument je faktura");
    check($result['accessPoints'] !== [], "$label: aspon jeden aktivny AS4 access point");
    foreach ($result['accessPoints'] as $point) {
        check(str_starts_with($point['url'], 'https://') && $point['host'] !== '', "$label: access point {$point['host']} je HTTPS");
    }
    check(!in_array('sml_unconfirmed', $result['issues'], true)
        && !in_array('smp_group_unavailable', $result['issues'], true), "$label: bez chyb SML/SMP");
}

function directoryNames(?array $directory): string
{
    return implode(' | ', array_column($directory['entities'] ?? [], 'name'));
}

try {
    $peppol = new PeppolDir();

    echo "1) Dostupnost sluzieb (health)\n";
    $health = $peppol->health();
    foreach ($health['services'] as $service => $state) {
        echo sprintf("  %-14s %s %d ms %s\n", $service, $state['ok'] ? 'OK  ' : 'CHYBA', $state['ms'], $state['error'] ?? '');
    }
    check($health['ok'] === true, 'aspon jeden DNS-over-HTTPS resolver odpoveda, lookup podla DIC je funkcny');
    $directoryUp = $health['services']['directory']['ok'];
    if (!$directoryUp) {
        skip('Peppol Directory je nedostupne, kontroly podla nazvu a nazvov z Directory sa preskocia');
    }

    echo "2) Kontrolny sucet DIC (bez siete)\n";
    check(PeppolDir::documentLabel(PeppolDir::INVOICE) !== '', 'staticke metody su dostupne');
    foreach ([DIC, OBEC_DIC, AUTOAGRO_DIC, UNREGISTERED_DIC] as $dic) {
        check(Santa77\PeppolDir\TaxId::isValid($dic), "DIC $dic ma platny kontrolny sucet");
    }
    throws(InvalidArgumentException::class, fn () => $peppol->lookup('1000000000'), 'nesprávne DIC 1000000000 sa odmietne pred dopytom');
    throws(InvalidArgumentException::class, fn () => $peppol->lookup('abc'), 'neplatny format sa odmietne');

    echo "3) lookup podla DIC\n";
    $byDic = $peppol->lookup(DIC, includeDirectory: $directoryUp);
    checkLive($byDic, 'DIC');
    if ($directoryUp) {
        check(is_array($byDic['directory']) && str_contains(directoryNames($byDic['directory']), 'Penta Hospitals'),
            'DIC: Directory vracia nazov Penta Hospitals (' . directoryNames($byDic['directory']) . ')');
        check(!in_array('directory_unavailable', $byDic['issues'], true), 'DIC: Directory je dostupne');
    }

    echo "4) lookup podla IC DPH a Peppol ID\n";
    foreach (['SK' . DIC, PEPPOL_ID] as $variant) {
        $result = $peppol->lookup($variant, includeDirectory: false);
        checkLive($result, $variant);
    }

    echo "5) Dalsie skutocne subjekty\n";
    $obec = $peppol->check(OBEC_DIC, includeDirectory: false);
    check($obec->isRegistered() && $obec->acceptsInvoice === true && $obec->canReceive(PeppolDir::CREDIT_NOTE), 'Obec Ozdany prijima fakturu aj dobropis');
    check($obec->providers() !== [] && $obec->bestEndpoint() !== null, 'Obec Ozdany: poskytovatel ' . implode(', ', $obec->providers()));
    $auto = $peppol->check(AUTOAGRO_DIC, includeDirectory: false);
    check($auto->isRegistered() && $auto->acceptsInvoice === true, 'AUTO - AGRO prijima fakturu, poskytovatel ' . implode(', ', $auto->providers()));
    $none = $peppol->check(UNREGISTERED_DIC);
    check($none->registration === Registration::NotRegistered && $none->smpStatus === SmpStatus::NotChecked, 'DIC ' . UNREGISTERED_DIC . ' nie je registrovane v Peppol');
    check($none->acceptsInvoice === null && $none->documents === [] && $none->bestEndpoint() === null, 'neregistrovane DIC nema doklady ani endpointy');

    echo "6) Typovany vysledok\n";
    $typed = $peppol->check(DIC, includeDirectory: $directoryUp, allEndpoints: true);
    check($typed->canReceive(PeppolDir::INVOICE) && $typed->canReceive(PeppolDir::CREDIT_NOTE), 'canReceive() pre fakturu aj dobropis');
    check($typed->bestEndpoint(PeppolDir::CREDIT_NOTE)['host'] === $typed->bestEndpoint()['host'], 'bestEndpoint() pre dobropis');
    check(count($typed->documents) === count($typed->documentIds()) && count($typed->documents) >= 2, 'zoznam dokladov (' . count($typed->documents) . ')');
    check($typed->name() === null || str_contains($typed->name(), 'Penta'), 'name() z Directory: ' . ($typed->name() ?? 'nedostupne'));
    check(LookupResult::from($typed->toArray())->peppolId === PEPPOL_ID, 'toArray() a from() sú konzistentné');

    echo "7) Vyhladavanie podla nazvu\n";
    if ($directoryUp) {
        $candidates = $peppol->searchByName('Penta Hospitals');
        check(isset($candidates[PEPPOL_ID]), 'Directory najde kandidata ' . PEPPOL_ID);
        check(str_contains(directoryNames($candidates[PEPPOL_ID]), 'Penta Hospitals'),
            'Nazov kandidata obsahuje Penta Hospitals (' . directoryNames($candidates[PEPPOL_ID]) . ')');

        $search = $peppol->search('Penta Hospitals');
        $matching = array_values(array_filter($search['results'], static fn (array $r): bool => $r['peppolId'] === PEPPOL_ID));
        check(count($matching) === 1, 'search vrati prave jeden vysledok pre ' . PEPPOL_ID);
        checkLive($matching[0], 'search/nazov');
        check(str_contains(directoryNames($matching[0]['directory']), 'Penta Hospitals'), 'search/nazov: directory obsahuje nazov');
        foreach ($search['results'] as $r) {
            check(in_array($r['registration'], ['registered', 'not_registered', 'unknown'], true), "search/nazov: kandidat {$r['peppolId']} ma registration={$r['registration']}");
        }
        $one = $peppol->search('Penta Hospitals', limit: 1);
        check(count($one['results']) === 1 && $one['hasMoreCandidates'] === true, 'limit=1 vrati 1 vysledok a signalizuje dalsich kandidatov');

        $auto = $peppol->searchByName('AUTO - AGRO');
        check(isset($auto['0245:' . AUTOAGRO_DIC]), 'nazov AUTO - AGRO sa najde v Directory');
    } else {
        skip('vyhladavanie podla nazvu (Directory nedostupne)');
        throws(Santa77\PeppolDir\DirectoryUnavailableException::class, fn () => $peppol->searchByName('Penta Hospitals'), 'vypadok Directory je DirectoryUnavailableException');
    }

    echo "8) search podla DIC\n";
    $search = $peppol->search(DIC);
    check(count($search['results']) === 1 && $search['hasMoreCandidates'] === false, 'search podla DIC vrati jeden vysledok');
    checkLive($search['results'][0], 'search/DIC');

    echo "9) Vsetky publikovane doklady (allEndpoints)\n";
    $all = $peppol->lookup(DIC, includeDirectory: false, allEndpoints: true);
    check(count($all['documents']) >= 1, 'publikovany je aspon jeden doklad (' . count($all['documents']) . ')');
    foreach ($all['documents'] as $document) {
        check(array_key_exists('accessPoints', $document) && $document['label'] !== '', "doklad {$document['label']}: ma label a pole accessPoints");
    }

    echo "10) Cache\n";
    $cached = new PeppolDir(cache: new InMemoryCache(), cacheTtl: 60);
    $started = microtime(true);
    $first = $cached->lookup(DIC, includeDirectory: false);
    $cold = microtime(true) - $started;
    $started = microtime(true);
    $second = $cached->lookup(DIC, includeDirectory: false);
    $warm = microtime(true) - $started;
    check($first['fromCache'] === false && $second['fromCache'] === true, 'druhy lookup ide z cache');
    check($second['checkedAt'] === $first['checkedAt'] && $warm < $cold, sprintf('cache je rychlejsia (%.0f ms proti %.0f ms)', $warm * 1000, $cold * 1000));
    check($cached->lookup(UNREGISTERED_DIC, includeDirectory: false) !== [] && $cached->lookup(UNREGISTERED_DIC, includeDirectory: false)['fromCache'] === true, 'potvrdene not_registered sa kratko cachuje');

    echo "11) Hromadna kontrola (lookupMany)\n";
    $inputs = [DIC, 'SK' . OBEC_DIC, '0245:' . AUTOAGRO_DIC, UNREGISTERED_DIC, '1000000000', 'abc', DIC];
    $started = microtime(true);
    $many = $peppol->lookupMany($inputs, concurrency: 4, includeDirectory: false);
    $elapsed = microtime(true) - $started;
    check(count($many) === 6, 'duplicity sa odstrania, spracovanych je 6 poloziek');
    check($many[0]['result']['acceptsInvoice'] === true && $many[1]['result']['acceptsInvoice'] === true && $many[2]['result']['acceptsInvoice'] === true, 'tri registrovane subjekty prijimaju fakturu');
    check($many[3]['result']['registration'] === 'not_registered', 'neregistrovane DIC je v hromadnom vysledku not_registered');
    check($many[4]['result'] === null && $many[4]['error'] !== null && $many[5]['error'] !== null, 'neplatne polozky maju chybu a neovplyvnia ostatne');
    $sequential = [];
    foreach ([DIC, 'SK' . OBEC_DIC, '0245:' . AUTOAGRO_DIC] as $input) {
        $sequential[] = $peppol->lookup($input, includeDirectory: false)['accessPoints'][0]['host'];
    }
    check(array_map(static fn (int $i): string => $many[$i]['result']['accessPoints'][0]['host'], [0, 1, 2]) === $sequential, sprintf('paralelny vysledok sa zhoduje so sekvencnym (%.1f s)', $elapsed));

    echo "12) Katalog postarov z zivych pozorovani\n";
    $observations = [
        $peppol->lookup(DIC, includeDirectory: false, allEndpoints: true),
        $peppol->lookup(OBEC_DIC, includeDirectory: false, allEndpoints: true),
        $peppol->lookup(AUTOAGRO_DIC, includeDirectory: false, allEndpoints: true),
    ];
    $catalog = $peppol->providers($observations);
    $byId = array_column($catalog['providers'], null, 'id');
    check(count($byId) === 104, 'katalog obsahuje 104 certifikovanych postarov');
    check($catalog['stale'] === false, "zoznam Financnej spravy z {$catalog['asOf']} nie je zastarany ({$catalog['ageDays']} dni)");
    foreach (['EFSK000010' => 'Asseco', 'EFSK000008' => 'Flowis', 'EFSK000031' => 'Verteco'] as $providerId => $label) {
        $observed = array_filter($byId[$providerId]['capabilities'], static fn (array $c): bool => $c['status'] === 'observed');
        check($observed !== [] && $byId[$providerId]['capabilityStatus'] === 'partial', "$label ($providerId): " . count($observed) . ' dokladov pozorovanych na zivych datach');
    }

    echo "13) CLI nad zivymi datami\n";
    $cli = static function (array $args) use ($peppol): array {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new Cli($peppol, $out, $err))->run($args);
        rewind($out);
        rewind($err);
        return [$code, stream_get_contents($out), stream_get_contents($err)];
    };
    [$code, $stdout] = $cli(['dic', DIC, '--json', '--no-directory']);
    check($code === 0 && json_decode($stdout, true)['results'][0]['acceptsInvoice'] === true, 'CLI dic prijima fakturu, exit 0');
    [$code, $stdout] = $cli(['dic', UNREGISTERED_DIC, '--no-directory']);
    check($code === 1 && str_contains($stdout, 'not_registered'), 'CLI neregistrovane DIC, exit 1');
    [$code, , $stderr] = $cli(['dic', '1000000000']);
    check($code === 2 && str_contains($stderr, 'checksum'), 'CLI zly kontrolny sucet, exit 2');
    [$code, $stdout] = $cli(['health', '--json']);
    check($code === ($directoryUp ? 0 : 1) && json_decode($stdout, true)['ok'] === true, 'CLI health');
} catch (Throwable $e) {
    fwrite(STDERR, "\nONLINE TEST ZLYHAL: " . get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
}

echo "\nOnline testy presli.\n";
