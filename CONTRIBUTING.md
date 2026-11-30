# Prispievanie

## Vývoj

```bash
composer install
composer test:online        # PRIMÁRNY test, živé Peppol služby (potrebuje internet)
composer test               # offline validácia (smoke + zaznamenané reálne odpovede)
composer test:examples      # spustí príklady z examples/ naživo
composer test:all
```

Knižnica je určená na prevádzku proti živým službám, preto sa každá zmena správania overuje najprv online testom.
Offline testy len validujú parser a logiku. Ak zmena mení formát spracovávaných odpovedí, spusti
`composer record-fixtures` a skontroluj `git diff tests/fixtures/recorded.json`.

Pri výpadku Peppol Directory sa časti online testu závislé od názvu preskočia (`SKIP`).

## Pravidlá

- PHP 8.2+, `declare(strict_types=1)`, bez runtime závislostí okrem rozšírení `curl`, `dom`, `openssl`.
- Vstupy z externých služieb sa validujú pred použitím. Čiastkové zlyhania sa zapisujú do `issues`, nehádžu sa.
- Nová funkcia potrebuje: kontrolu v `tests/online.php`, validáciu v `tests/smoke.php`, príklad v `examples/` (a prípad v
  `tests/examples.php`), záznam v `CHANGELOG.md` a popis v README.
- V PHP reťazcoch s premennou nasledovanou slovenskou úvodzovkou použi `{$premenna}`. Znak „““ je totiž platný v názve
  premennej a `"$x“"` nič nevypíše.

## Aktualizácia zoznamu poštárov

```bash
pip install pdfplumber
composer update-providers -- --discover            # ukáže rozdiely
composer update-providers -- --discover --write    # zapíše data/providers-sk.json
```

Potom uprav očakávaný počet poštárov v `tests/smoke.php` a `tests/online.php`, spusti `composer test` a `composer test:online`.

## Vydanie

Postup je v `MANAZMENT.md` (súbor nie je v repozitári). Skrátene: `CHANGELOG.md`, `composer validate --strict`,
`composer test:all`, tag `vX.Y.Z`, `git push origin main --follow-tags`, `gh release create`.
