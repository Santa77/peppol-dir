<?php

declare(strict_types=1);

/**
 * Kontrola dostupnosti služieb, od ktorých knižnica závisí. Hodí sa do monitoringu alebo pred hromadným spracovaním.
 * Výpadok Directory neznamená výpadok lookupu podľa DIČ.
 *
 *   php examples/08-health.php
 */

require __DIR__ . '/bootstrap.php';

use Santa77\PeppolDir\PeppolDir;

$health = (new PeppolDir())->health();

foreach ($health['services'] as $name => $service) {
    printf("%-14s %-5s %4d ms %s\n", $name, $service['ok'] ? 'OK' : 'CHYBA', $service['ms'], $service['error'] ?? '');
}
echo $health['ok'] ? "Lookup podľa DIČ funguje.\n" : "Lookup podľa DIČ nefunguje.\n";
exit($health['ok'] ? 0 : 1);
