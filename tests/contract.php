<?php

declare(strict_types=1);

/**
 * Offline kontraktový test: parser beží nad skutočnými odpoveďami Cloudflare/Google DoH, SMP a Peppol Directory
 * zaznamenanými cez `composer record-fixtures`. Slúži len na validáciu, primárny test je tests/online.php.
 */

require __DIR__ . '/bootstrap.php';

use Santa77\PeppolDir\Cache\InMemoryCache;
use Santa77\PeppolDir\LookupResult;
use Santa77\PeppolDir\PeppolDir;
use Santa77\PeppolDir\Registration;
use Santa77\PeppolDir\SmpStatus;

$recorded = json_decode(file_get_contents(__DIR__ . '/fixtures/recorded.json'), true, flags: JSON_THROW_ON_ERROR);
$calls = 0;
$replay = static function (string $url) use ($recorded, &$calls): array {
    ++$calls;
    $r = $recorded['requests'][$url] ?? throw new LogicException('Chýba zaznamenaná odpoveď pre ' . $url);
    return [$r['status'], $r['body'], $r['location']];
};
$make = static fn (?InMemoryCache $cache = null): PeppolDir => new PeppolDir($replay, $cache, retries: 0, directoryRateLimit: 0);

echo "Zaznamenané {$recorded['recordedAt']}\n";

echo "1) Penta Hospitals SK (2022081721), reálne odpovede\n";
$penta = $make()->lookup('2022081721', allEndpoints: true);
check($penta['registration'] === 'registered' && $penta['smpStatus'] === 'available', 'registered a SMP available');
check($penta['acceptsInvoice'] === true && $penta['endpointDocument'] === PeppolDir::INVOICE, 'prijíma faktúru BIS Billing 3.0');
check(count($penta['documents']) === 14, 'publikovaných je 14 dokladov');
check($penta['accessPoints'][0]['host'] === 'api.apex.qasida.sk' && $penta['accessPoints'][0]['provider'] === 'Asseco Solutions, a.s.', 'AS4 endpoint a poskytovateľ z certifikátu');
check($penta['accessPoints'][0]['transportProfile'] === 'peppol-transport-as4-v2_0' && str_starts_with($penta['accessPoints'][0]['url'], 'https://'), 'transportný profil a HTTPS adresa');
check($penta['directory']['entities'][0]['name'] === 'Penta Hospitals SK, a. s.', 'názov z Directory');
check($penta['issues'] === [] && $penta['fromCache'] === false, 'bez problémov');
foreach ($penta['documents'] as $document) {
    check(isset($document['accessPoints']) && $document['label'] !== '', 'doklad „' . $document['label'] . '“ má endpoint a názov');
}

echo "2) Google DoH formát NAPTR (Cloudflare nedostupný)\n";
$google = new PeppolDir(static function (string $url) use ($replay): array {
    return str_starts_with($url, 'https://cloudflare-dns.com/') ? [503, '', null] : $replay($url);
}, retries: 0, directoryRateLimit: 0);
$viaGoogle = $google->lookup('2022081721', includeDirectory: false);
check($viaGoogle['registration'] === 'registered' && $viaGoogle['acceptsInvoice'] === true, 'NAPTR bez úvodzoviek (Google) sa rozpozná');

echo "3) Obec Ožďany (2021230332), poskytovateľ Flowis\n";
$obec = $make()->check('2021230332');
check($obec->isRegistered() && $obec->acceptsInvoice === true, 'registrovaná obec prijíma faktúru');
check($obec->providers() === ['Flowis s.r.o.'] && $obec->name() === 'Obec Ožďany', 'poskytovateľ Flowis a názov obce');
check(count($obec->documents) === 4 && !$obec->canReceive(PeppolDir::INVOICE . 'x') && $obec->canReceive(PeppolDir::CREDIT_NOTE), 'zoznam 4 dokladov, dobropis áno');
check($obec->bestEndpoint()['url'] === 'https://app.postarflowis.sk/as4', 'bestEndpoint()');

echo "4) Neregistrované DIČ (2021230398)\n";
$none = $make()->check('2021230398');
check($none->registration === Registration::NotRegistered && $none->smpStatus === SmpStatus::NotChecked, 'obe DoH potvrdili záporný výsledok');
check($none->acceptsInvoice === null && $none->documents === [] && $none->bestEndpoint() === null && $none->directory === null, 'bez dokladov a endpointov');

echo "5) Vyhľadávanie podľa názvu\n";
$byName = $make()->search('Penta Hospitals', limit: 2);
$ids = array_column($byName['results'], 'peppolId');
check(in_array('0245:2022081721', $ids, true) && in_array('0245:2023239515', $ids, true), 'Directory vráti oboch kandidátov');
check(array_filter($byName['results'], static fn (array $r): bool => $r['acceptsInvoice'] !== true) === [], 'každý kandidát je živo overený');

echo "6) Cache a typovaný výsledok\n";
$cache = new InMemoryCache();
$cached = $make($cache);
$first = $cached->lookup('2022081721', includeDirectory: false);
$before = $calls;
$second = $cached->lookup('2022081721', includeDirectory: false);
check($first['fromCache'] === false && $second['fromCache'] === true && $calls === $before, 'druhé volanie ide z cache bez sieťového dopytu');
check($second['checkedAt'] === $first['checkedAt'], 'cache zachová pôvodný čas overenia');
$cached->lookup('2021230398');
$before = $calls;
check($cached->lookup('2021230398')['fromCache'] === true && $calls === $before, 'potvrdené not_registered sa tiež cachuje');
check(LookupResult::from($first)->toArray() === $first, 'LookupResult::toArray() vráti pôvodné pole');

echo "7) Katalóg poštárov z reálnych pozorovaní\n";
$observations = [$penta, $make()->lookup('2021230332', includeDirectory: false)];
$catalog = $make()->providers($observations);
$byId = array_column($catalog['providers'], null, 'id');
check(count($byId['EFSK000010']['capabilities']) === 14 && $byId['EFSK000010']['capabilities'][0]['status'] === 'observed', 'Asseco má 14 pozorovaných dokladov');
check(count($byId['EFSK000008']['capabilities']) === 1 && $byId['EFSK000008']['capabilityStatus'] === 'partial', 'Flowis sa priradí aj napriek rozdielu v zápise názvu');
check($byId['EFSK000058']['name'] === 'Inexchange ApS', 'aktuálny názov poštára EFSK000058');

echo "8) Schéma výsledku\n";
$schema = json_decode(file_get_contents(__DIR__ . '/../docs/lookup-result.schema.json'), true, flags: JSON_THROW_ON_ERROR);
foreach (['2022081721 (registrovaný)' => $penta, '2021230398 (neregistrovaný)' => $none->toArray()] as $label => $r) {
    check(array_keys($r) === array_values(array_intersect(array_keys($schema['properties']), array_keys($r))) && array_diff($schema['required'], array_keys($r)) === [], "výsledok $label má presne polia zo schémy");
    check(in_array($r['registration'], $schema['properties']['registration']['enum'], true) && in_array($r['smpStatus'], $schema['properties']['smpStatus']['enum'], true), "hodnoty registration a smpStatus sú v schéme ($label)");
}
foreach ($penta['accessPoints'] as $point) {
    check(array_keys($point) === array_keys($schema['$defs']['accessPoint']['properties']), 'accessPoint má presne polia zo schémy');
}

echo "\nKontraktové testy prešli.\n";
