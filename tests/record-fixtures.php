<?php

declare(strict_types=1);

/**
 * Zaznamená skutočné odpovede Peppol služieb do tests/fixtures/recorded.json.
 * Z nich beží offline test tests/contract.php, takže parser sa overuje proti reálnym dátam.
 * Spusti po zmene formátu odpovedí alebo raz za čas: composer record-fixtures
 */

require __DIR__ . '/bootstrap.php';

use Santa77\PeppolDir\Http;
use Santa77\PeppolDir\PeppolDir;

$store = [];
$record = static function (string $url) use (&$store): array {
    $response = Http::get($url);
    $store[$url] = ['status' => $response[0], 'body' => $response[1], 'location' => $response[2]];
    return $response;
};
$peppol = new PeppolDir($record, retries: 1, directoryRateLimit: 2.0);

$known = ['2022081721', '2021230332', '2021230398'];
foreach ($known as $dic) {
    echo "Zaznamenávam lookup $dic\n";
    $peppol->lookup($dic, allEndpoints: $dic === '2022081721');
}
echo "Zaznamenávam Directory a kandidátov podľa názvu\n";
$peppol->search('Penta Hospitals', limit: 2);

// Google DoH odpoveď pre registrovaného aj neregistrovaného (lookup ju použije len pri výpadku Cloudflare).
foreach (['2022081721', '2021230398'] as $dic) {
    $m = new ReflectionMethod(PeppolDir::class, 'smlName');
    $name = $m->invoke(null, '0245:' . $dic);
    $record('https://dns.google/resolve?name=' . $name . '&type=NAPTR');
}

ksort($store);
$file = __DIR__ . '/fixtures/recorded.json';
file_put_contents($file, json_encode(['recordedAt' => gmdate(DATE_ATOM), 'requests' => $store], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
printf("Uložených %d odpovedí (%d kB) do %s\n", count($store), filesize($file) / 1024, $file);
