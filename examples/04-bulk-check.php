<?php

declare(strict_types=1);

/**
 * Hromadná kontrola zoznamu zákazníkov. lookupMany() overuje súbežne (Fibers a curl_multi),
 * neplatné vstupy hlási po položkách a neruší ostatné. Výstup je CSV.
 *
 *   php examples/04-bulk-check.php [DIČ ...]
 */

require __DIR__ . '/bootstrap.php';

use Santa77\PeppolDir\PeppolDir;

$ids = array_slice($argv, 1) ?: ['2022081721', 'SK2021230332', '1081496658', '2021230398', '1000000000'];

$peppol = new PeppolDir();
$started = microtime(true);
$rows = $peppol->lookupMany($ids, concurrency: 4, includeDirectory: false);

fputcsv(STDOUT, ['vstup', 'registracia', 'prijima_fakturu', 'postar', 'chyba'], ',', '"', '');
foreach ($rows as $row) {
    $r = $row['result'];
    fputcsv(STDOUT, [
        $row['input'],
        $r['registration'] ?? '',
        $r === null || $r['acceptsInvoice'] === null ? '' : ($r['acceptsInvoice'] ? 'ano' : 'nie'),
        implode(' | ', array_unique(array_filter(array_column($r['accessPoints'] ?? [], 'provider')))),
        $row['error'] ?? '',
    ], ',', '"', '');
}
fprintf(STDERR, "%d položiek za %.1f s\n", count($rows), microtime(true) - $started);
