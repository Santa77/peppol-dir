<?php

declare(strict_types=1);

/**
 * Základná kontrola: prijíma subjekt faktúru a kam ju treba poslať?
 *
 *   php examples/01-basic-lookup.php [DIČ|IČ DPH|Peppol ID]
 */

require __DIR__ . '/bootstrap.php';

use Santa77\PeppolDir\PeppolDir;

$taxId = $argv[1] ?? '2022081721';

$peppol = new PeppolDir();
$result = $peppol->check($taxId);   // typovaný LookupResult, lookup() vráti to isté ako pole

echo "Subjekt           : " . ($result->name() ?? '(názov nie je v Directory)') . " ({$result->peppolId})\n";
echo "Registrácia       : {$result->registration->value}\n";

if ($result->acceptsInvoice === true) {
    $endpoint = $result->bestEndpoint();
    echo "Prijíma faktúru   : áno\n";
    echo "AS4 endpoint      : {$endpoint['url']}\n";
    echo "Poštár (certifikát): " . ($endpoint['provider'] ?? 'neuvedený') . "\n";
    echo "Dobropis          : " . ($result->canReceive(PeppolDir::CREDIT_NOTE) ? 'áno' : 'nie') . "\n";
    exit(0);
}

// acceptsInvoice je null, kým sa nepodarí načítať SMP, a false, ak subjekt faktúru nepublikuje.
echo "Prijíma faktúru   : " . ($result->acceptsInvoice === null ? 'neznáme' : 'nie') . "\n";
if ($result->issues !== []) {
    echo "Problémy          : " . implode(', ', $result->issues) . "\n";
}
exit(1);
