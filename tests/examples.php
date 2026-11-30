<?php

declare(strict_types=1);

/**
 * Spustí všetky príklady z examples/ naživo a overí návratový kód a kľúčové časti výstupu.
 * Príklady sú tak súčasť testov a dokumentácia sa nemôže rozísť s kódom. Spustenie: composer test:examples
 */

require __DIR__ . '/bootstrap.php';

/** @return array{0: int, 1: string} */
function runExample(string $script, array $args = []): array
{
    $cmd = array_merge([PHP_BINARY, __DIR__ . '/../examples/' . $script], $args);
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    return [proc_close($proc), $out];
}

// Cache príklad: začni s prázdnou cache, aby bol prvý pokus vždy zo siete.
foreach (glob(sys_get_temp_dir() . '/peppol-dir-example/*') ?: [] as $file) {
    @unlink($file);
}

$cases = [
    ['01-basic-lookup.php', [], 0, ['Penta Hospitals SK, a. s.', 'Prijíma faktúru   : áno', 'https://', 'Dobropis          : áno']],
    ['01-basic-lookup.php', ['2021230398'], 1, ['not_registered', 'Prijíma faktúru   : neznáme']],
    ['02-form-validation.php', [], 0, ['[PEPPOL] Príjemca prijíma e-faktúry cez Peppol', 'nie je v sieti Peppol', 'DIČ nie je platné']],
    ['03-search-by-name.php', ['Penta Hospitals'], 0, ['0245:2022081721', 'Penta Hospitals SK, a. s.']],
    ['04-bulk-check.php', [], 0, ['vstup,registracia', '2022081721,registered,ano', 'SK2021230332,registered,ano', '2021230398,not_registered', 'checksum', '5 položiek']],
    ['05-cache.php', [], 0, ['Pokus 1: zo siete', 'Pokus 2: z cache']],
    ['06-psr16-cache.php', [], 0, ['Druhé volanie z cache: áno', 'peppoldir.']],
    ['07-providers.php', [], 0, ['poštárov: 104', 'Asseco Solutions, a.s.', 'Flowis']],
    ['08-health.php', [], 0, ['Lookup podľa DIČ funguje.']],
];

foreach ($cases as [$script, $args, $expectedCode, $needles]) {
    echo "examples/$script " . implode(' ', $args) . "\n";
    [$code, $output] = runExample($script, $args);
    check($code === $expectedCode, "$script: návratový kód $expectedCode");
    foreach ($needles as $needle) {
        check(str_contains($output, $needle), "$script: výstup obsahuje „{$needle}“");
    }
}

// Príklad 03 pri výpadku Directory končí kódom 2, preto sa nepovažuje za zlyhanie testu, keď Directory nejde.
echo "\nPríklady prešli.\n";
