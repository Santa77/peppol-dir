<?php

declare(strict_types=1);

/**
 * Validácia DIČ vo formulári: najprv offline kontrola kontrolného súčtu (okamžitá, bez siete),
 * potom živé overenie v Peppol. Funkcia vracia dáta pripravené na zobrazenie používateľovi.
 *
 *   php examples/02-form-validation.php [DIČ]
 */

require __DIR__ . '/bootstrap.php';

use Santa77\PeppolDir\PeppolDir;
use Santa77\PeppolDir\Registration;
use Santa77\PeppolDir\TaxId;

/** @return array{ok: bool, canSendViaPeppol: bool, message: string} */
function checkRecipient(PeppolDir $peppol, string $input): array
{
    if (!TaxId::isValid($input)) {
        return ['ok' => false, 'canSendViaPeppol' => false, 'message' => 'DIČ nie je platné, skontroluj preklep.'];
    }
    try {
        $result = $peppol->check($input);
    } catch (Throwable $e) {
        return ['ok' => false, 'canSendViaPeppol' => false, 'message' => 'Overenie sa nepodarilo, skús to neskôr.'];
    }

    return match (true) {
        $result->acceptsInvoice === true => ['ok' => true, 'canSendViaPeppol' => true,
            'message' => 'Príjemca prijíma e-faktúry cez Peppol (' . implode(', ', $result->providers() ?: ['poštár neuvedený']) . ').'],
        $result->registration === Registration::NotRegistered => ['ok' => true, 'canSendViaPeppol' => false,
            'message' => 'Príjemca nie je v sieti Peppol, použi iný spôsob doručenia.'],
        $result->isRegistered() => ['ok' => true, 'canSendViaPeppol' => false,
            'message' => 'Príjemca je v Peppol, ale faktúru BIS Billing 3.0 nepublikuje.'],
        default => ['ok' => false, 'canSendViaPeppol' => false, 'message' => 'Výsledok sa nepodarilo potvrdiť, zopakuj kontrolu.'],
    };
}

$peppol = new PeppolDir();
foreach (array_slice($argv, 1) ?: ['2022081721', '2021230398', '1000000000', 'abc'] as $input) {
    $r = checkRecipient($peppol, $input);
    // Hodnoty z metadát vždy zobrazuj ako escapovaný text (htmlspecialchars), ak ich vkladáš do HTML.
    echo str_pad($input, 12) . ($r['canSendViaPeppol'] ? '[PEPPOL] ' : '[-]      ') . $r['message'] . "\n";
}
