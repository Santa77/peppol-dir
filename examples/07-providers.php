<?php

declare(strict_types=1);

/**
 * Katalóg certifikovaných poštárov a ich pozorované schopnosti. Pozorovania z lookup(..., allEndpoints: true)
 * sa priradia poštárovi podľa názvu organizácie v AS4 certifikáte.
 *
 *   php examples/07-providers.php
 */

require __DIR__ . '/bootstrap.php';

use Santa77\PeppolDir\PeppolDir;

$peppol = new PeppolDir();
$observations = [];
foreach (['2022081721', '2021230332', '1081496658'] as $dic) {
    $observations[] = $peppol->lookup($dic, includeDirectory: false, allEndpoints: true);
}
$catalog = $peppol->providers($observations);

printf("Zoznam Finančnej správy z %s (%d dní%s), poštárov: %d\n", $catalog['asOf'], $catalog['ageDays'], $catalog['stale'] ? ', ZASTARANÝ' : '', count($catalog['providers']));

$byCountry = [];
foreach ($catalog['providers'] as $provider) {
    $byCountry[$provider['country']] = ($byCountry[$provider['country']] ?? 0) + 1;
}
arsort($byCountry);
foreach (array_slice($byCountry, 0, 3, true) as $country => $count) {
    echo "  $country: $count\n";
}

echo "\nPoštári s pozorovanými dokladmi:\n";
foreach ($catalog['providers'] as $provider) {
    if ($provider['capabilities'] !== []) {
        printf("  %s %-38s %-8s %d dokladov\n", $provider['id'], $provider['name'], $provider['capabilityStatus'], count($provider['capabilities']));
    }
}
