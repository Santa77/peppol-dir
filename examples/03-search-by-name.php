<?php

declare(strict_types=1);

/**
 * Vyhľadanie podľa názvu. Directory vráti kandidátov, každý sa overí živým dopytom.
 * Pri nejednoznačnom názve nechaj používateľa vybrať podľa Peppol ID.
 *
 *   php examples/03-search-by-name.php "Penta Hospitals" [limit]
 */

require __DIR__ . '/bootstrap.php';

use Santa77\PeppolDir\DirectoryUnavailableException;
use Santa77\PeppolDir\PeppolDir;

$name = $argv[1] ?? 'Penta Hospitals';
$limit = (int) ($argv[2] ?? 3);

$peppol = new PeppolDir();
try {
    $search = $peppol->search($name, limit: $limit);
} catch (DirectoryUnavailableException $e) {
    // Directory je samostatná služba. Lookup podľa DIČ ďalej funguje.
    fwrite(STDERR, "Directory je nedostupné, vyhľadanie podľa názvu teraz nejde: {$e->getMessage()}\n");
    exit(2);
}

foreach ($search['results'] as $r) {
    $names = implode(' | ', array_column($r['directory']['entities'] ?? [], 'name'));
    printf("%s  %-40s %s\n", $r['peppolId'], $names, $r['acceptsInvoice'] ? 'prijíma faktúru' : $r['registration']);
}
if ($search['hasMoreCandidates']) {
    echo "Existujú ďalší kandidáti, zvýš limit alebo spresni názov.\n";
}
exit($search['results'] === [] ? 1 : 0);
