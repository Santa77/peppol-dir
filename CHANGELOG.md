# Zmeny

Formát vychádza z [Keep a Changelog](https://keepachangelog.com/sk/1.1.0/), verzie podľa [SemVer](https://semver.org/lang/sk/).

## [Nevydané]

## [0.3.1] - 2026-11-30

Bez zmeny kódu knižnice, len metadáta a dokumentácia projektu.

### Pridané

- `CITATION.cff` (GitHub zobrazí „Cite this repository“).
- `llms.txt` so stručným popisom a odkazmi na dokumentáciu.
- `docs/img/social-preview.png`, obrázok 1280×640 pre zdieľanie na sociálnych sieťach.

### Zmenené

- Meno autora v `LICENSE` a v README je „Slavoj SANTA Hruska (santa77)“.

## [0.3.0] - 2026-11-30

### Pridané

- Offline kontrola DIČ cez kontrolný súčet (`TaxId::isValid()`, `TaxId::normalize()`). `lookup()` ju robí pred sieťovým
  dopytom, vypnúť ju možno parametrom `validateChecksum: false`.
- Typovaný výsledok `LookupResult` (`PeppolDir::check()`) s enumami `Registration` a `SmpStatus` a metódami
  `canReceive()`, `endpoints()`, `bestEndpoint()`, `providers()`, `name()`.
- `PeppolDir::lookupMany()`: hromadná kontrola súbežne cez Fibers a curl_multi, chyby po položkách.
- Voliteľná cache výsledkov (`CacheInterface`, `InMemoryCache`, `FileCache`, `Psr16Cache`), pole `fromCache` vo výsledku.
- Opakovanie prechodných chýb s exponenciálnym čakaním (`retries`, `retryDelayMs`, `TransientException`).
- Vstavaný limit dopytov na Peppol Directory (`directoryRateLimit`, štandardne 2 za sekundu).
- `PeppolDir::health()` a príkaz `peppol-dir health`.
- `DirectoryUnavailableException` pri výpadku Directory (podtrieda `RuntimeException`).
- Príkazový riadok `bin/peppol-dir` (príkazy `dic`, `icdph`, `id`, `lookup`, `name`, `bulk`, `validate`, `providers`, `health`,
  výstup text, JSON a CSV). Composer skratky `test:online:dic`, `test:online:icdph`, `test:online:id`, `test:online:name`.
- `ageDays` a `stale` v `providers()`.
- Nástroj `tools/update-providers.py` na porovnanie a aktualizáciu katalógu poštárov z PDF Finančnej správy.
- Osem spustiteľných príkladov v `examples/`, ktoré bežia ako test (`composer test:examples`).
- Zaznamenané reálne odpovede (`tests/fixtures/recorded.json`, `composer record-fixtures`) a offline kontraktový test nad nimi.
- CI (GitHub Actions): offline testy na PHP 8.2 až 8.4, týždenný online test a kontrola aktuálnosti zoznamu poštárov.
- Dokumentácia: diagramy architektúry, FAQ, popis výsledku s JSON Schema, integrácie, anglické README, SECURITY, CONTRIBUTING.

### Zmenené

- Primárny test je teraz online (`composer test:online`), offline testy (`composer test`) slúžia na validáciu.
- `lookup('1000000000')` s nesprávnym kontrolným súčtom vyvolá `InvalidArgumentException`. Predtým vrátil `not_registered`.
- Výpadok Directory v `searchByName()` a `search()` vyvolá `DirectoryUnavailableException` (stále `RuntimeException`).
- Katalóg poštárov aktualizovaný na zoznam Finančnej správy z 25. 11. 2026: 104 poštárov, pribudli `EFSK000103` (ecell s.r.o.)
  a `EFSK000104` (RH IT Solution, s.r.o.), `EFSK000058` sa volá Inexchange ApS (predtým mySupply ApS).
- Konštruktor `PeppolDir` prijíma voľby `cache`, `cacheTtl`, `retries`, `retryDelayMs`, `directoryRateLimit`. Pôvodné volanie
  `new PeppolDir($transport)` funguje bez zmeny.

### Opravené

- Rozpoznanie NAPTR záznamu z SML: reálne odpovede majú regulárny výraz `!.*!` a pole v úvodzovkách (Cloudflare) alebo bez nich (Google).
  Predtým `lookup()` vždy skončil s `registration: unknown`.

## [0.2.0] - 2026-11-27

Prvé vydanie: `lookup()`, `search()`, `searchByName()`, `providers()`, katalóg 102 poštárov.
