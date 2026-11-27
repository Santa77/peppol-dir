<?php

declare(strict_types=1);

/**
 * Online test: realne dopyty na Cloudflare/Google DNS, SMP a Peppol Directory.
 * Overuje Penta Hospitals SK, a. s. (DIC 2022081721) podla nazvu aj podla DIC.
 * Spustenie: composer test:online   (vyzaduje verejny IPv4 pristup cez HTTPS)
 */

require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/PeppolDir.php';
require __DIR__ . '/../src/ProviderCatalog.php';

use Santa77\PeppolDir\PeppolDir;

const DIC = '2022081721';
const PEPPOL_ID = '0245:' . DIC;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "  ok  $message\n";
}

/** Directory povoluje najviac 2 dopyty za sekundu na IP. */
function pause(): void
{
    usleep(700_000);
}

/** @param array<string,mixed> $result */
function checkLive(array $result, string $label): void
{
    check($result['peppolId'] === PEPPOL_ID, "$label: peppolId je " . PEPPOL_ID);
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

    echo "1) lookup podla DIC\n";
    $byDic = $peppol->lookup(DIC);
    checkLive($byDic, 'DIC');
    check(is_array($byDic['directory']) && str_contains(directoryNames($byDic['directory']), 'Penta Hospitals'),
        'DIC: Directory vracia nazov Penta Hospitals (' . directoryNames($byDic['directory']) . ')');
    check(!in_array('directory_unavailable', $byDic['issues'], true), 'DIC: Directory je dostupne');

    echo "2) lookup podla IC DPH a Peppol ID\n";
    foreach (['SK' . DIC, PEPPOL_ID] as $variant) {
        pause();
        $result = $peppol->lookup($variant, includeDirectory: false);
        checkLive($result, $variant);
    }

    echo "3) searchByName\n";
    pause();
    $candidates = $peppol->searchByName('Penta Hospitals');
    check(isset($candidates[PEPPOL_ID]), 'Directory najde kandidata ' . PEPPOL_ID);
    check(str_contains(directoryNames($candidates[PEPPOL_ID]), 'Penta Hospitals'),
        'Nazov kandidata obsahuje Penta Hospitals (' . directoryNames($candidates[PEPPOL_ID]) . ')');

    echo "4) search podla nazvu (zivy lookup kandidatov)\n";
    pause();
    $search = $peppol->search('Penta Hospitals');
    $matching = array_values(array_filter($search['results'], static fn (array $r): bool => $r['peppolId'] === PEPPOL_ID));
    check(count($matching) === 1, 'search vrati prave jeden vysledok pre ' . PEPPOL_ID);
    checkLive($matching[0], 'search/nazov');
    check(str_contains(directoryNames($matching[0]['directory']), 'Penta Hospitals'), 'search/nazov: directory obsahuje nazov');
    foreach ($search['results'] as $r) {
        check(in_array($r['registration'], ['registered', 'not_registered', 'unknown'], true)
            && $r['peppolId'] !== '', "search/nazov: kandidat {$r['peppolId']} ma registration={$r['registration']}");
    }

    echo "5) search podla DIC\n";
    pause();
    $search = $peppol->search(DIC);
    check(count($search['results']) === 1 && $search['hasMoreCandidates'] === false, 'search podla DIC vrati jeden vysledok');
    checkLive($search['results'][0], 'search/DIC');

    echo "6) vsetky publikovane doklady (allEndpoints)\n";
    $all = $peppol->lookup(DIC, includeDirectory: false, allEndpoints: true);
    check(count($all['documents']) >= 1, 'publikovany je aspon jeden doklad (' . count($all['documents']) . ')');
    foreach ($all['documents'] as $document) {
        check(array_key_exists('accessPoints', $document) && $document['label'] !== '',
            "doklad {$document['label']}: ma label a pole accessPoints");
    }

    echo "7) neexistujuci subjekt\n";
    pause();
    $none = $peppol->lookup('1000000000', includeDirectory: false);
    check($none['acceptsInvoice'] !== true, 'neexistujuce DIC neprijima fakturu (registration=' . $none['registration'] . ')');
} catch (Throwable $e) {
    fwrite(STDERR, "\nONLINE TEST ZLYHAL: " . get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
}

echo "\nOnline testy presli.\n";
