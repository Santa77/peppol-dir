<?php

declare(strict_types=1);

/**
 * Voliteľná cache. Cachuje sa len potvrdený výsledok (registered s dostupným SMP bez problémov,
 * alebo potvrdené not_registered najviac 60 s). Nepotvrdené a čiastočné výsledky sa necachujú.
 *
 *   php examples/05-cache.php [DIČ]
 */

require __DIR__ . '/bootstrap.php';

use Santa77\PeppolDir\Cache\FileCache;
use Santa77\PeppolDir\PeppolDir;

$taxId = $argv[1] ?? '2022081721';

// InMemoryCache stačí na jeden beh, FileCache zdieľajú viaceré procesy (php-fpm, cron).
$cache = new FileCache(sys_get_temp_dir() . '/peppol-dir-example');
$peppol = new PeppolDir(cache: $cache, cacheTtl: 300);

for ($i = 1; $i <= 2; ++$i) {
    $started = microtime(true);
    $result = $peppol->lookup($taxId, includeDirectory: false);
    printf("Pokus %d: %-10s %5.0f ms  (overené %s)\n", $i, $result['fromCache'] ? 'z cache' : 'zo siete', (microtime(true) - $started) * 1000, $result['checkedAt']);
}
echo "Záznamy v " . sys_get_temp_dir() . "/peppol-dir-example platia 300 s.\n";
