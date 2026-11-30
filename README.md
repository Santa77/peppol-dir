<div align="center">

# PeppolDir

**Živá kontrola slovenského príjemcu e-faktúr v produkčnej sieti Peppol.**
Zadáš DIČ, IČ DPH, Peppol ID alebo názov. Dostaneš odpoveď, či príjemca prijíma faktúru, a na aký AS4 endpoint ju treba poslať.

[![CI](https://github.com/Santa77/peppol-dir/actions/workflows/ci.yml/badge.svg)](https://github.com/Santa77/peppol-dir/actions/workflows/ci.yml)
[![Verzia](https://img.shields.io/github/v/release/Santa77/peppol-dir?label=release&color=2ea44f)](https://github.com/Santa77/peppol-dir/releases)
[![Packagist](https://img.shields.io/packagist/v/santa77/peppol-dir?label=packagist&color=f28d1a)](https://packagist.org/packages/santa77/peppol-dir)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A5%208.2-777bb4?logo=php&logoColor=white)](https://www.php.net/)
[![Licencia: MIT](https://img.shields.io/badge/licencia-MIT-blue)](LICENSE)
![Závislosti](https://img.shields.io/badge/z%C3%A1vislosti-0-brightgreen)
![Bez API kľúča](https://img.shields.io/badge/API%20k%C4%BE%C3%BA%C4%8D-nie%20je%20potrebn%C3%BD-brightgreen)

![Peppol](https://img.shields.io/badge/sie%C5%A5-Peppol%20produkcia-0a7bbb)
![BIS Billing](https://img.shields.io/badge/BIS%20Billing-3.0-0a7bbb)
![EN 16931](https://img.shields.io/badge/EN-16931-0a7bbb)
![Schéma](https://img.shields.io/badge/sch%C3%A9ma-0245%20(SK%20DI%C4%8C)-0a7bbb)
![Transport](https://img.shields.io/badge/transport-AS4-0a7bbb)
![Poskytovateľov](https://img.shields.io/badge/pošt%C3%A1rov%20v%20katal%C3%B3gu-104-orange)
![Testy](https://img.shields.io/badge/testy-online%20primárne%20%2B%20offline-informational)
![CLI](https://img.shields.io/badge/CLI-bin%2Fpeppol--dir-informational)

[Rýchly štart](#rýchly-štart) ·
[Štatistiky](#štatistiky) ·
[Ako to funguje](#ako-to-funguje) ·
[Použitie](#použitie) ·
[Funkcie v príkladoch](#funkcie-v-príkladoch) ·
[CLI](#príkazový-riadok-binpeppol-dir) ·
[FAQ](docs/faq.md) ·
[Čítanie výsledku](#čítanie-výsledku) ·
[Bezpečnosť](#bezpečnosť)

</div>

`peppol` · `e-invoicing` · `efaktura` · `slovensko` · `sml` · `smp` · `as4` · `bis-billing-3` · `en16931` · `ubl` · `php`

---

## Čo to je

PHP knižnica, ktorá bez účtu, API kľúča a databázy prejde rovnakú cestu ako Access Point pri odosielaní
e-faktúry: nájde príjemcu v SML, načíta jeho SMP a zistí, aké doklady prijíma a kam sa majú doručiť.
Potrebuje PHP 8.2+ s rozšíreniami cURL, DOM a OpenSSL. Žiadne ďalšie balíky sa neinštalujú.

- **Overenie podľa DIČ, IČ DPH, Peppol ID aj názvu** (`lookup`, `search`, `searchByName`).
- **Živé dáta.** Každé volanie ide priamo do SML (DNS-over-HTTPS), SMP a Directory. Cache je voliteľná (`FileCache`, `InMemoryCache`, PSR-16).
- **Všetky publikované doklady** so slovenským názvom (faktúra, dobropis, samofakturácia, MLS, MLR, odpoveď na faktúru...).
- **AS4 endpointy** s poskytovateľom z certifikátu a platnosťou (`ServiceActivationDate`, `ServiceExpirationDate`).
- **Katalóg 104 certifikovaných poštárov** Finančnej správy so zisteným stavom, čo prijímajú, a upozornením na zastaraný zoznam.
- **Opatrná logika:** „nie je registrovaný“ sa vráti až po dvoch nezávislých potvrdených záporných odpovediach.
- **Kontrola DIČ bez siete** (kontrolný súčet modulo 11), aby sa preklep nepočítal ako „nie je registrovaný“.
- **Typovaný výsledok** `LookupResult` s pomocnými metódami `canReceive()` a `bestEndpoint()`.
- **Hromadná kontrola** `lookupMany()` súbežne cez Fibers a curl_multi, s chybami po položkách.
- **Odolnosť:** opakovanie prechodných chýb s exponenciálnym čakaním, vstavaný limit 2 dopyty/s na Directory, `health()`.
- **CLI `bin/peppol-dir`** s výstupom text, JSON a CSV (lookup, name, bulk, validate, providers, health).

## Rýchly štart

```bash
composer require santa77/peppol-dir
```

```php
require __DIR__ . '/vendor/autoload.php';

use Santa77\PeppolDir\PeppolDir;

$result = (new PeppolDir())->lookup('2022081721');

var_dump($result['acceptsInvoice']);   // true
echo $result['accessPoints'][0]['url']; // adresa AS4 endpointu poštára
```

Typovaný výsledok a offline kontrola DIČ:

```php
$result = $peppol->check('2022081721');       // LookupResult
if ($result->canReceive(PeppolDir::CREDIT_NOTE)) {
    echo $result->bestEndpoint(PeppolDir::CREDIT_NOTE)['url'];
}
```

Alebo z príkazového riadku:

```bash
composer install
bin/peppol-dir dic 2022081721            # alebo: composer test:online:dic -- 2022081721
```

Všetky príklady sú spustiteľné v [`examples/`](examples/) a bežia aj ako test (`composer test:examples`).

## Štatistiky

Údaje platia k 30. 11. 2026. Katalóg poštárov vychádza zo zoznamu Finančnej správy z 25. 11. 2026.

| Ukazovateľ | Hodnota |
| --- | --- |
| Certifikovaných poštárov v katalógu | **104** |
| z toho slovenských | **43** (41 %) |
| z toho zahraničných | **61** (59 %) v **18** ďalších krajinách |
| Verejné metódy `PeppolDir` | 8 (`lookup`, `check`, `lookupMany`, `search`, `searchByName`, `providers`, `health`, `documentLabel`) |
| Rozpoznané typy dokladov s vlastným názvom | 7 (faktúra, dobropis, samofakturácia ×2, MLS, MLR, odpoveď na faktúru) |
| Ostatné typy dokladov | čitateľný názov z UBL identifikátora (napr. `Order`, `DespatchAdvice`) |
| Závislosti okrem rozšírení PHP | **0** |
| Zdrojový kód (`src/`) | 1 660 riadkov v 17 súboroch |
| Príklady (`examples/`) | 8 spustiteľných, všetky bežia ako test |
| Online test (primárny) | 111 overení na živých dátach pri jednom behu |
| Offline validácia | 56 kontrol so syntetickými odpoveďami + 42 kontrol nad zaznamenanými reálnymi odpoveďami |
| Zdroje dát | 4: SML (DNS), SMP, Peppol Directory, zoznam Finančnej správy |

### Poštári podľa krajiny sídla

```text
Slovenská republika  ███████████████████████████████████████████ 43
Nemecko              ████████████ 12
Česká republika      ██████████ 10
Belgicko             ██████ 6
Holandsko            █████ 5
Poľsko               ████ 4
Švédsko              ████ 4
Francúzsko           ████ 4
Španielsko           ███ 3
Fínsko               ███ 3
ostatných 9 krajín   ██████████ 10
```

### Overené na živých dátach

Výsledky z 30. 11. 2026, ktoré dáva `composer test:online:dic`. Podrobný rozbor výstupov je v časti
[Príklady výstupu a rozbor](#príklady-výstupu-a-rozbor).

| DIČ | Subjekt | Poštár (AS4) | Doklady | Prijíma faktúru |
| --- | --- | --- | --- | --- |
| `2022081721` | Penta Hospitals SK, a. s. | Asseco Solutions, a.s. | 14 | áno |
| `2021230332` | Obec Ožďany | Flowis s.r.o. | 4 | áno |
| `1081496658` | Martin Nvoška AUTO - AGRO | Verteco digital services, s. r. o. | 6 | áno |
| `2021230398` | – | – | 0 | neregistrovaný (`not_registered`) |

## Ako to funguje

```mermaid
flowchart LR
    A[DIČ / IČ DPH /<br/>Peppol ID] --> B[SHA-256 → base32<br/>→ SML hostname]
    B --> C[NAPTR cez DoH<br/>Cloudflare + Google]
    C -->|nie je záznam<br/>2× potvrdené| X[not_registered]
    C -->|záznam| D[SMP Service Group]
    D --> E[Zoznam dokladov]
    E --> F[Metadáta dokladu<br/>AS4 endpointy]
    F --> G[Výsledok:<br/>acceptsInvoice,<br/>accessPoints]
    A -.-> H[Peppol Directory<br/>názov subjektu]
    H -.-> G
```

Názov firmy sa najprv vyhľadá v Peppol Directory. Pre každého kandidáta sa potom spustí rovnaký živý
dopyt cez DIČ, takže odpoveď nikdy nevychádza len z adresára.

Podrobnejšie diagramy (zdroje dát, sekvencia dopytu, rozhodovanie pri SML a SMP, stavy výsledku,
katalóg poštárov, sieťová ochrana, chyby) sú v [docs/architektura.md](docs/architektura.md).

## Bezpečnosť

Knižnica vykonáva dopyty na adresy, ktoré získava z externých služieb, preto je transport prísny:

- iba HTTPS na porte 443, bez prihlasovacích údajov, fragmentov a hostiteľov mimo verejného DNS,
- DNS sa rieši vopred a pripína sa len na verejné IPv4 adresy (`CURLOPT_RESOLVE`),
- presmerovania sa nesledujú automaticky, každú adresu overuje knižnica znova (najviac 3 skoky),
- limit odpovede 2 MiB, timeouty 2 s (pripojenie) a 5 s (celkovo),
- SMP XML s `DOCTYPE` sa odmieta, identifikátory účastníka a dokladu v odpovedi sa porovnajú s tým, čo sa pýtalo,
- negatívny výsledok vyžaduje dôkaz z DNS (záznam SOA) od dvoch resolverov.

Kontrola podpisu SMP, dôveryhodnosti a revokácie AS4 certifikátu aj samotné doručovanie patria do klienta Access Pointu.

---

## Inštalácia

Po zverejnení balíka na Packagiste ho nainštaluješ cez Composer.

```bash
composer require santa77/peppol-dir
```

Na lokálne použitie rozbaľ ZIP, prejdi do adresára `peppol-dir` a spusti
`composer install`.

## Použitie

```php
require __DIR__ . '/vendor/autoload.php';

use Santa77\PeppolDir\PeppolDir;

$peppol = new PeppolDir();
$result = $peppol->lookup('1081496658');

if ($result['acceptsInvoice'] === true) {
    foreach ($result['accessPoints'] as $point) {
        echo ($point['provider'] ?? $point['host']) . PHP_EOL;
    }
}

$candidates = $peppol->searchByName('AUTO - AGRO');
// Po výbere konkrétneho kandidáta zavolaj lookup($candidate['peppolId']).
```

`lookup()` akceptuje aj `SK1081496658` a `0245:1081496658`. Pri IČ DPH
použije číslice za predponou SK ako kandidáta na DIČ v schéme 0245.
Ak má subjekt odlišné údaje, zadaj jeho DIČ priamo.
`lookup($dic, includeDirectory: false)` vynechá obohatenie z Directory.
Pri bežnom dopyte sa poštár hľadá cez metadáta faktúry, prípadne cez prvý
publikovaný typ dokladu. Pre dobropis použi `lookup($dic, endpointDocument: PeppolDir::CREDIT_NOTE)`.
Neplatný vstup vrátane nesprávneho kontrolného súčtu DIČ vyvolá `InvalidArgumentException`.
Výpadok Directory pri `searchByName()` a `search()` podľa názvu vyvolá `DirectoryUnavailableException`
(podtrieda `RuntimeException`). `lookup()` podľa DIČ na Directory nezávisí.

## Funkcie v príkladoch

Každý príklad je súbor v [`examples/`](examples/), ktorý môžeš spustiť (`php examples/01-basic-lookup.php`)
a ktorý beží aj v teste `composer test:examples`.

### Kontrolný súčet DIČ (bez siete)

Platné DIČ je 10-miestne číslo s nenulovou prvou číslicou, deliteľné 11. `lookup()` ho kontroluje predtým,
než ide na sieť, takže preklep skončí okamžite výnimkou a nie ako zdanlivo „neregistrovaný“ subjekt.

```php
use Santa77\PeppolDir\TaxId;

TaxId::isValid('2022081721');          // true
TaxId::isValid('SK2022081721');        // true, akceptuje aj predponu
TaxId::isValid('1000000000');          // false
TaxId::normalize('sk2022081721');      // '0245:2022081721'

$peppol->lookup('1000000000');                                  // InvalidArgumentException, bez siete
$peppol->lookup('1000000000', validateChecksum: false);         // kontrolu možno vypnúť
```

Príklad: [`examples/02-form-validation.php`](examples/02-form-validation.php) (validácia vo formulári).

### Typovaný výsledok

`check()` vracia `LookupResult` s typovanými poľami (`Registration` a `SmpStatus` sú enumy) a pomocnými metódami.
`lookup()` zostáva pri poli, `$result->toArray()` ho vráti späť.

```php
$result = $peppol->check('2021230332', allEndpoints: true);

$result->isRegistered();                          // true
$result->name();                                  // 'Obec Ožďany'
$result->canReceive(PeppolDir::CREDIT_NOTE);      // true
$result->bestEndpoint()['url'];                   // 'https://app.postarflowis.sk/as4'
$result->providers();                             // ['Flowis s.r.o.']
$result->registration === Registration::Registered;
```

Príklad: [`examples/01-basic-lookup.php`](examples/01-basic-lookup.php).

### Hromadná kontrola

`lookupMany()` overuje zoznam súbežne. Pri čakaní na sieť sa pozastaví len jeden dopyt, ostatné bežia ďalej.
Neplatná položka dostane chybu a ostatné neovplyvní. Výsledok je zoznam v poradí vstupu, duplicity a prázdne riadky sa preskočia.

```php
$rows = $peppol->lookupMany(['2022081721', 'SK2021230332', '2021230398', '1000000000'], concurrency: 8);

foreach ($rows as $row) {
    // ['input' => '1000000000', 'result' => null, 'error' => 'The identifier has an invalid checksum ...']
    echo $row['input'], ' ', $row['result']['registration'] ?? $row['error'], PHP_EOL;
}
```

Príklad: [`examples/04-bulk-check.php`](examples/04-bulk-check.php). Z príkazového riadku: `bin/peppol-dir bulk zoznam.txt --format=csv`.

### Cache

Cache je voliteľná. Cachuje sa len potvrdený výsledok: `registered` s dostupným SMP a bez problémov na `cacheTtl` sekúnd,
potvrdené `not_registered` najviac 60 s. Výsledky s `issues`, `unknown` a výpadky sa nikdy necachujú.
Z cache vráti `lookup()` pôvodný `checkedAt` a `fromCache: true`.

```php
use Santa77\PeppolDir\Cache\FileCache;      // viac procesov (php-fpm, cron)
use Santa77\PeppolDir\Cache\InMemoryCache;  // jeden beh alebo worker
use Santa77\PeppolDir\Cache\Psr16Cache;     // adaptér na Symfony Cache, Laravel Cache, ...

$peppol = new PeppolDir(cache: new FileCache('/var/cache/peppol'), cacheTtl: 300);
$peppol = new PeppolDir(cache: new Psr16Cache($symfonyPsr16Cache));
```

Vlastná cache implementuje dve metódy rozhrania `Santa77\PeppolDir\Cache\CacheInterface`. Príklady:
[`examples/05-cache.php`](examples/05-cache.php) a [`examples/06-psr16-cache.php`](examples/06-psr16-cache.php).

### Opakovanie chýb a limit dopytov

Prechodné chyby (výpadok spojenia, timeout, HTTP 429, 502, 503, 504) sa opakujú najviac `retries` krát (štandardne 2)
s exponenciálnym čakaním od `retryDelayMs` (štandardne 200 ms). HTTP 404 a ďalšie chyby sa neopakujú.
Dopyty na Peppol Directory limituje `RateLimiter` na `directoryRateLimit` za sekundu (štandardne 2, čo je limit Directory).
Pri `lookupMany()` čaká limiter bez blokovania ostatných dopytov.

```php
$peppol = new PeppolDir(retries: 3, retryDelayMs: 500, directoryRateLimit: 1.0);
```

### Kontrola dostupnosti služieb

```php
$health = $peppol->health();
// ['checkedAt' => ..., 'ok' => true, 'services' => ['dnsCloudflare' => ['ok' => true, 'ms' => 140, 'error' => null], 'dnsGoogle' => ..., 'directory' => ...]]
```

`ok` znamená, že lookup podľa DIČ funguje (aspoň jeden DNS-over-HTTPS resolver odpovedá). Výpadok Directory ovplyvní len
vyhľadávanie podľa názvu. Príklad: [`examples/08-health.php`](examples/08-health.php).

### Katalóg poštárov a zastaranosť zoznamu

`providers()` pridáva `ageDays` a `stale` (zoznam starší ako 90 dní). Príklad: [`examples/07-providers.php`](examples/07-providers.php).

### Vlastný transport

Konštruktor prijíma ako prvý argument vlastný transport `fn(string $url): array{int, string, ?string}` (status, telo, hlavička Location).
Používa sa v testoch (viď `tests/smoke.php`). Vlastný transport musí sám vynucovať sieťovú a redirect politiku.
Predvolený transport ignoruje systémovú proxy (`CURLOPT_PROXY => ''`), pre prevádzku za proxy treba vlastný transport,
pozri [FAQ](docs/faq.md#knižnica-nefunguje-za-firemnou-proxy).

## Prijímané doklady a katalóg poštárov

```php
$search = $peppol->search('Penta Hospitals');
foreach ($search['results'] as $recipient) {
    $labels = array_column($recipient['documents'], 'label');
    // Každý výsledok má vlastný zoznam do časti „Prijíma“.
}

$catalog = $peppol->providers();

$observation = $peppol->lookup('2022081721', includeDirectory: false, allEndpoints: true);
$catalog = $peppol->providers([$observation]);
```

`search()` akceptuje aj DIČ, IČ DPH alebo Peppol ID. Pri názve overí štandardne prvých
troch kandidátov z prvej stránky Directory. Limit sa dá nastaviť na 1 až 10.
`hasMoreCandidates` signalizuje ďalších kandidátov z tejto stránky.
Každý doklad má čitateľný `label` aj úplný `id`. Viaceré profily môžu mať rovnaký názov.

`providers()` vráti `asOf`, `source` a `providers` zo snapshotu Finančnej správy
z 18. 11. 2026. Každý poštár má `capabilities` a `capabilityStatus`.
Balík obsahuje východiskové publikované pozorovania pre Verteco a ePošťák.
Stav `unknown` označuje poštára bez dostupných pozorovaní a `partial` poštára
s čiastočnými údajmi. Každá capability je v smere `receive` a nesie stav
`reported_observation` s odkazom alebo `observed` s časom a hostom endpointu.

`allEndpoints: true` načíta metadáta pre každý publikovaný doklad. Odovzdané výsledky
`lookup()` sa priradia ku katalógu podľa jednoznačnej zhody názvu organizácie
z AS4 certifikátu s názvom zo zoznamu. Výsledok katalógu si môžeš uložiť
vo svojej aplikácii. Pozorovanie potvrdzuje publikovanú trasu pre konkrétny
typ dokladu a vzorku. Rozsah produktov alebo tarifných plánov vyžaduje údaje poštára.

## Aktualizácia zoznamu poštárov a capabilities

`providers()` načíta pribalený súbor `data/providers-sk.json`. Dátum zoznamu
Finančnej správy je vo výstupe v poli `asOf`, vek zoznamu v `ageDays` a príznak `stale`.

**Automaticky** (vývojári balíka, vyžaduje `pip install pdfplumber`):

```bash
composer update-providers -- --discover            # nájde najnovší PDF a vypíše rozdiely
composer update-providers -- --discover --write    # zapíše zmeny do data/providers-sk.json
```

Potom skontroluj `git diff`, uprav v `tests/smoke.php` a `tests/online.php` očakávaný počet poštárov a spusti `composer test`.
Týždenný beh CI (`--check`) upozorní, keď FS zverejní novší zoznam.

**Ručne**, ak potrebuješ novšie údaje vo vlastnej kópii:

1. Na webe Finančnej správy v sekcii **eFaktúra** vyhľadaj najnovší **Zoznam
   certifikovaných poskytovateľov doručovacej služby** (PDF). Pôvodný odkaz
   nájdeš v poli `source`.
2. Vo vlastnej kópii balíka otvor `data/providers-sk.json`. Do `asOf` zapíš dátum
   vydania zoznamu vo formáte `YYYY-MM-DD` a do `source` jeho priamu URL.
   V poli `providers` aktualizuj všetky riadky podľa PDF. Mapovanie je
   `id` = PA SK ID (napr. `EFSK000031`), `name` = názov poskytovateľa,
   `country` = krajina a `website` = úplná URL webu. Pridaj nové riadky,
   uprav zmenené a vyraď poskytovateľov, ktorí v novom zozname chýbajú.
   Každé PA SK ID má byť v súbore iba raz.
3. Zavolaj `providers()` a skontroluj dátum a prítomnosť upravených záznamov.
   Ak balík používaš cez Composer, úpravu uchovaj vo vlastnom forku alebo
   v lokálnej kópii nainštalovanej ako Composer `path` repozitár. Pri aktualizácii
   balíka môže Composer prepísať ručné úpravy v `vendor/`.

Capabilities obnovíš samostatne. Pre známe Peppol ID, ktoré daného poštára
využíva, spusti nový SMP dopyt a odovzdaj výsledok do katalógu:

```php
$observations = [
    $peppol->lookup('0245:2022081721', includeDirectory: false, allEndpoints: true),
];
$catalog = $peppol->providers($observations);
```

Výsledný katalóg si môžeš uložiť ako JSON do cache svojej aplikácie a podľa
potreby ho vytvoriť znova z čerstvých pozorovaní. Dátum `asOf` patrí zoznamu
Finančnej správy a `checkedAt` patrí konkrétnemu pozorovaniu zo SMP. Volanie
`providers($observations)` nemení súbor `data/providers-sk.json`.

## Príkazový riadok (`bin/peppol-dir`)

Po `composer require` je príkaz dostupný ako `vendor/bin/peppol-dir`, v kópii repozitára ako `bin/peppol-dir`.
Beží nad rovnakým API ako knižnica, takže slúži aj ako rýchly živý test. Hodnotu pri `composer test:online:*` odovzdaj za `--`.

| Príkaz | Čo robí | Composer skratka |
| --- | --- | --- |
| `peppol-dir dic 2022081721` | živá kontrola podľa DIČ | `composer test:online:dic -- 2022081721` |
| `peppol-dir icdph SK2022081721` | podľa IČ DPH | `composer test:online:icdph -- SK2022081721` |
| `peppol-dir id 0245:2022081721` | podľa Peppol ID | `composer test:online:id -- 0245:2022081721` |
| `peppol-dir lookup <hodnota>` | rozpozná DIČ, IČ DPH aj Peppol ID | |
| `peppol-dir name "Penta Hospitals" --limit=5` | Directory a živé overenie kandidátov | `composer test:online:name -- "Penta Hospitals"` |
| `peppol-dir bulk zoznam.txt --format=csv` | hromadná kontrola, jedno ID na riadok (`#` je komentár, `-` číta stdin) | |
| `peppol-dir validate 2022081721` | offline kontrola kontrolného súčtu | |
| `peppol-dir providers --country=Dánsko` | katalóg poštárov | |
| `peppol-dir health` | dostupnosť DNS-over-HTTPS a Directory | |

Voľby: `--json`, `--format=text|json|csv`, `--no-directory`, `--no-checksum`, `--limit=N`, `--concurrency=N`,
`--country=KRAJINA`, `--cache-dir=ADRESÁR`, `--cache-ttl=SEKUNDY`.
Návratový kód je `0`, ak subjekt prijíma faktúru BIS Billing 3.0 (pri `bulk` ak sa nevyskytla chyba, pri `validate` ak je súčet platný),
`1`, ak ju neprijíma, nenašiel sa alebo je vstup neplatný, a `2` pri nesprávnom použití alebo výpadku služby.
`composer test:online` spustí pevný scenár s Penta Hospitals SK a ďalšími subjektmi.

Hromadná kontrola so súborom `zoznam.txt`:

```text
2022081721
SK2021230332   # obec
2021230398
1000000000
```

```text
$ bin/peppol-dir bulk zoznam.txt --format=csv --no-directory
input,peppolId,name,registration,smpStatus,acceptsInvoice,provider,endpoint,error
2022081721,0245:2022081721,,registered,available,yes,"Asseco Solutions, a.s.",https://api.apex.qasida.sk/as4,
SK2021230332,0245:2021230332,,registered,available,yes,Flowis s.r.o.,https://app.postarflowis.sk/as4,
2021230398,0245:2021230398,,not_registered,not_checked,,,,
1000000000,,,,,,,,The identifier has an invalid checksum (the number must be divisible by 11).
```

```text
$ bin/peppol-dir health
Overené (UTC): 2026-11-30T19:36:02+00:00
dnsCloudflare  OK     393 ms
dnsGoogle      OK     194 ms
directory      OK     275 ms
Lookup podľa DIČ je funkčný.
```

### Príklady výstupu a rozbor

Každý príkaz vypíše najprv čitateľný súhrn a potom úplný JSON. Nižšie sú skutočné výstupy
z 30. 11. 2026 (čas `checkedAt` a zoznam dokladov sa u teba môže líšiť). Opakujúce sa časti
JSON sú skrátené znakom `…`.

#### 1. Neregistrovaný subjekt: DIČ 2021230398

```bash
composer test:online:dic -- 2021230398
```

```text
Dopyt: dic = 2021230398

=== 0245:2021230398 ===
Registrácia v SML : not_registered
SMP               : - (not_checked)
Prijíma faktúru   : neznáme
Overené (UTC)     : 2026-11-30T19:17:53+00:00
Problémy          : -
Publikované doklady (0):
AS4 poskytovateľ  : -
```

```json
{
    "peppolId": "0245:2021230398",
    "registration": "not_registered",
    "smpUrl": null,
    "smpStatus": "not_checked",
    "acceptsInvoice": null,
    "documents": [],
    "accessPoints": [],
    "endpointDocument": null,
    "directory": null,
    "issues": [],
    "fromCache": false
}
```

Návratový kód: `1`.

**Rozbor:**

- `registration: not_registered` znamená, že obaja DNS resolvery (Cloudflare aj Google) nezávisle
  potvrdili, že pre toto Peppol ID neexistuje záznam v SML. Subjekt teda **nie je zaregistrovaný
  v sieti Peppol** (v schéme 0245). Nič to nehovorí o tom, či firma existuje alebo či je platiteľom DPH.
- Bez záznamu v SML nie je známy SMP server, preto je `smpUrl` `null` a `smpStatus` je `not_checked`.
  Nemá sa kde zistiť, čo subjekt prijíma. Preto je `acceptsInvoice` `null` (neznáme), nie `false`.
- `documents`, `accessPoints` a `endpointDocument` sú prázdne z rovnakého dôvodu.
- `directory` je `null`: pri nezaregistrovanom subjekte sa dopyt na Directory nerobí.
- `issues` je prázdne. Tento stav je potvrdený výsledok, nie chyba. Ak by jeden resolver
  zlyhal, výsledok by bol `unknown` s `issues: ["sml_unconfirmed"]` a nesmie sa čítať ako „nie je registrovaný“.
- Faktúru tomuto subjektu cez Peppol poslať nemožno. Použi iný spôsob doručenia.

#### 2. Registrovaný subjekt: DIČ 2021230332 (obec)

```bash
composer test:online:dic -- 2021230332
```

```text
Dopyt: dic = 2021230332

=== 0245:2021230332 – Obec Ožďany ===
Registrácia v SML : registered
SMP               : https://sml.peppol-smp.sk (available)
Prijíma faktúru   : ÁNO
Overené (UTC)     : 2026-11-30T19:17:56+00:00
Problémy          : -
Publikované doklady (4):
  - Faktúra – Peppol BIS Billing 3.0 (EN 16931) [app.postarflowis.sk]
  - Dobropis – Peppol BIS Billing 3.0 (EN 16931) [app.postarflowis.sk]
  - Samofakturácia – faktúra (Peppol BIS Self-Billing 3.0) [app.postarflowis.sk]
  - Samofakturácia – dobropis (Peppol BIS Self-Billing 3.0) [app.postarflowis.sk]
AS4 poskytovateľ  : Flowis s.r.o.
```

```json
{
    "peppolId": "0245:2021230332",
    "registration": "registered",
    "smpUrl": "https://sml.peppol-smp.sk",
    "smpStatus": "available",
    "acceptsInvoice": true,
    "documents": [
        {
            "id": "busdox-docid-qns::urn:oasis:names:specification:ubl:schema:xsd:Invoice-2::Invoice##urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0::2.1",
            "label": "Faktúra – Peppol BIS Billing 3.0 (EN 16931)",
            "accessPoints": [
                {
                    "url": "https://app.postarflowis.sk/as4",
                    "host": "app.postarflowis.sk",
                    "processId": "cenbii-procid-ubl::urn:fdc:peppol.eu:2017:poacc:billing:01:1.0",
                    "transportProfile": "peppol-transport-as4-v2_0",
                    "provider": "Flowis s.r.o.",
                    "description": "Flowis G3 Prod",
                    "certificateCommonName": "PSK000925"
                }
            ]
        },
        …
    ],
    "accessPoints": [ … ],
    "endpointDocument": "busdox-docid-qns::urn:oasis:names:specification:ubl:schema:xsd:Invoice-2::Invoice##urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0::2.1",
    "directory": {
        "peppolId": "0245:2021230332",
        "entities": [ { "name": "Obec Ožďany", "registeredInDirectoryOn": "2026-11-10" } ]
    },
    "issues": [],
    "fromCache": false
}
```

Návratový kód: `0`.

#### 3. Registrovaný subjekt: DIČ 1081496658 (živnostník)

```bash
composer test:online:dic -- 1081496658
```

```text
Dopyt: dic = 1081496658

=== 0245:1081496658 – Martin Nvoška AUTO - AGRO ===
Registrácia v SML : registered
SMP               : https://sml.peppol-smp.sk (available)
Prijíma faktúru   : ÁNO
Overené (UTC)     : 2026-11-30T19:18:00+00:00
Problémy          : -
Publikované doklady (6):
  - Faktúra – Peppol BIS Billing 3.0 (EN 16931) [peppol.verteco.digital]
  - Dobropis – Peppol BIS Billing 3.0 (EN 16931) [peppol.verteco.digital]
  - Samofakturácia – faktúra (Peppol BIS Self-Billing 3.0) [peppol.verteco.digital]
  - Stav spracovania správy (Peppol MLS) [peppol.verteco.digital]
  - Samofakturácia – dobropis (Peppol BIS Self-Billing 3.0) [peppol.verteco.digital]
  - Odpoveď na faktúru (Invoice Response) [peppol.verteco.digital]
AS4 poskytovateľ  : Verteco digital services, s. r. o.
```

JSON má rovnakú štruktúru ako v príklade 2. Líši sa napríklad endpointom
(`https://peppol.verteco.digital/as4`, `provider: "Verteco digital services, s. r. o."`,
`description: "Verteco AS4 Production Endpoint"`) a tým, že `documents` obsahuje 6 položiek.

**Rozbor príkladov 2 a 3:**

- `registration: registered` znamená, že v SML existuje záznam (NAPTR) a z neho vieme, na ktorom
  SMP serveri sú publikované metadáta. `smpUrl` je ten server. Obaja poštári tu používajú
  centrálny SMP `https://sml.peppol-smp.sk`, takže jeden SMP server publikuje údaje pre viacerých
  poštárov. Podľa `smpUrl` sa teda poskytovateľ nedá určiť, určuje ho až `provider` v `accessPoints`.
- `smpStatus: available` znamená, že SMP odpovedal a identifikátor účastníka v odpovedi sedí so zadaným.
- `acceptsInvoice: true` znamená, že medzi publikovanými dokladmi je faktúra BIS Billing 3.0 (UBL Invoice).
  Samotné slovo „registrovaný“ na to nestačí: subjekt môže byť v sieti, ale publikovať napríklad len
  objednávky. Pri dobropise použi `lookup($dic, endpointDocument: PeppolDir::CREDIT_NOTE)`.
- `documents` je zoznam všetkého, čo subjekt prijíma. `label` je čitateľný názov, `id` úplný
  identifikátor typu dokladu. Rovnaký `label` (napr. `Invoice`) môže mať viac profilov. Rozlišuj podľa `id`.
  Pri obci sú to len 4 doklady (faktúra, dobropis a ich samofakturačné varianty), pri živnostníkovi
  6 (pribudli MLS a odpoveď na faktúru). Pri Pente z predchádzajúcich príkladov ich je 14.
- `accessPoints` (a v CLI aj pole `accessPoints` pri každom doklade, lebo skript beží s
  `allEndpoints: true`) sú AS4 adresy, na ktoré sa doklad doručuje:
  - `url`, `host`: adresa AS4 endpointu poštára, vždy HTTPS.
  - `processId`: proces Peppol, v ktorom sa doklad prijíma (napr. `…poacc:billing:01:1.0`).
  - `transportProfile`: vždy `peppol-transport-as4-v2_0`. Iné profily sa ignorujú.
  - `provider`: organizácia z certifikátu endpointu (`O`). Je informatívna a nemusí sa presne
    zhodovať s názvom v katalógu (tu „Flowis s.r.o.“ proti „Flowis, s.r.o.“). `providers()` ich porovnáva
    po normalizácii.
  - `description`: popis endpointu, ktorý si zadal poštár.
  - `certificateCommonName`: `CN` z certifikátu endpointu. Nie je to PA SK ID z katalógu poštárov.
- `endpointDocument` je doklad, pre ktorý sa vyplnili hlavné `accessPoints`. Predvolene je to faktúra.
- `directory` je názov subjektu a dátum zápisu do verejného Directory. Je to samostatný zdroj, ktorý
  nemusí byť úplný. Názov „Martin Nvoška AUTO - AGRO“ pochádza z Directory, nie zo SMP.
- `issues` je prázdne: žiadna čiastková chyba. Ak by SMP pre niektorý doklad neodpovedal, objaví sa tu
  `smp_endpoint_unavailable`, pri výpadku Directory `directory_unavailable`.

**Ako rozlíšiť tri základné stavy:**

| Situácia | `registration` | `acceptsInvoice` | Kód | Čo to znamená |
| --- | --- | --- | --- | --- |
| Príklad 1 (2021230398) | `not_registered` | `null` | 1 | Nie je v sieti Peppol, faktúru cez Peppol poslať nemožno. |
| Príklady 2 a 3 | `registered` | `true` | 0 | Prijíma faktúru, pošli ju na AS4 endpoint z `accessPoints`. |
| Registrovaný bez faktúry | `registered` | `false` | 1 | Je v sieti, ale faktúru BIS Billing 3.0 nepublikuje. |
| Nepotvrdené | `unknown` | `null` | 1 | Resolver alebo SMP zlyhal. Zopakuj dopyt a pozri `issues`. |

## Čítanie výsledku

| Pole | Význam |
| --- | --- |
| `registration` | `registered` pri nájdení SML U-NAPTR. `not_registered` pri dvoch potvrdených záporných odpovediach. `unknown` pri nepotvrdenom výsledku. |
| `smpUrl` | SMP z produkčného SML. Pri centrálnom SMP môže jeden server publikovať metadáta pre viacerých poštárov. |
| `smpStatus` | `available`, `not_found` pri HTTP 404, `unavailable` pri chybe, `not_checked` bez použiteľného SML záznamu. |
| `acceptsInvoice` | Prítomnosť identifikátora faktúry BIS Billing 3.0 v živom SMP Service Group. `null`, kým sa Service Group nepodarí načítať. |
| `documents` | Všetky publikované identifikátory dokladov zo Service Group. Pre podporované typy obsahuje slovenský názov. |
| `accessPoints` | AS4 adresy a procesy pre `endpointDocument` z dokumentových metadát SMP. `provider` je organizácia z publikovaného certifikátu, ak je dostupná. |
| `directory` | Voliteľné názvy subjektu a dátumy zápisu z Directory pre uvedené Peppol ID. |
| `checkedAt`, `issues` | Čas začiatku overenia v UTC a kódy čiastočných chýb. |
| `fromCache` | `true`, ak výsledok pochádza z voliteľnej cache (vtedy je `checkedAt` čas pôvodného overenia). |

Verejné Directory má neúplné pokrytie. Vyhľadanie názvu vráti prvú stránku
slovenských kandidátov zo schémy 0245. Prázdny zoznam znamená, že vyhľadávanie
nenašlo kandidáta. Pri nejednoznačnom názve zobraz výber podľa Peppol ID.
Directory povoľuje najviac dva dopyty za sekundu na IP. Knižnica ich limituje sama (`directoryRateLimit`). Úplný popis polí je v [docs/vysledok.md](docs/vysledok.md).

Provider je informatívny údaj o prevádzkovateľovi AS4 endpointu. Môže sa líšiť
od obchodnej značky sprostredkovateľa. Knižnica vyžaduje overenie HTTPS a
zobrazuje metadáta. Kontrola podpisu SMP, dôveryhodnosti/revokácie AS4
certifikátu a samotné doručovanie patria do klienta Access Pointu.
Dátum v Directory je dátum z adresára. Historický dátum prvého pozorovania
v SML by vyžadoval vlastný index.

Predvolený transport potrebuje verejný IPv4 prístup cez HTTPS k Cloudflare DNS,
Google DNS, Directory a objaveným SMP. Štandardne ide každé volanie živo, cache treba zapnúť
(pozri [Cache](#cache)). Pri publikovaní vlastného webového formulára
zobrazuj hodnoty z metadát ako escapovaný text. Výsledok je informatívny a nie je zárukou doručenia dokladu.
Ďalšie otázky rieši [FAQ](docs/faq.md).

## Zdroje

- [OpenPeppol SML](https://docs.peppol.eu/edelivery/sml/Peppol-EDN-Service-Metadata-Locator-1.3.0-2025-02-06.pdf)
- [OpenPeppol SMP](https://docs.peppol.eu/edelivery/smp/Peppol-EDN-Service-Metadata-Publishing-1.4.0-2025-02-06.pdf)
- [Peppol Directory REST API](https://directory.peppol.eu/public/locale-en_US/menuitem-docs-rest-api)

## Štruktúra repozitára

```text
src/PeppolDir.php          verejné API a tok overenia (lookup, check, lookupMany, search, providers, health)
src/LookupResult.php       typovaný výsledok, enumy Registration a SmpStatus
src/TaxId.php              normalizácia a offline kontrola DIČ
src/Cache/                 CacheInterface, InMemoryCache, FileCache, Psr16Cache
src/RateLimiter.php        limit dopytov na Directory
src/Async.php              plánovač (Fibers a curl_multi) pre lookupMany (interné)
src/Http.php               prísny HTTPS transport (interné)
src/ProviderCatalog.php    katalóg poštárov a ich capabilities (interné)
src/Cli.php                príkazový riadok, spúšťa ho bin/peppol-dir
data/providers-sk.json     zoznam certifikovaných poštárov Finančnej správy
examples/                  8 spustiteľných príkladov
tests/online.php           PRIMÁRNY živý test (composer test:online)
tests/examples.php         spúšťa príklady naživo (composer test:examples)
tests/smoke.php            offline validácia so syntetickými odpoveďami
tests/contract.php         offline validácia nad zaznamenanými reálnymi odpoveďami
tests/fixtures/            zaznamenané odpovede (composer record-fixtures)
tools/update-providers.py  porovnanie katalógu s PDF Finančnej správy
docs/                      architektúra (diagramy), FAQ, popis výsledku, integrácie
```

## Testy

Knižnica je určená na prevádzku proti živým službám, preto je **primárny test online**. Offline testy len validujú parser
a logiku a bežia rýchlo bez siete.

```bash
composer test:online        # PRIMÁRNY: živé dopyty, 111 overení
composer test:examples      # spustí všetky príklady naživo
composer test               # offline validácia: smoke + zaznamenané reálne odpovede
composer test:all           # všetko vyššie
composer record-fixtures    # obnoví zaznamenané odpovede zo živých služieb
```

Živé testy potrebujú verejný IPv4 prístup cez HTTPS. Pri výpadku Peppol Directory sa časti závislé od názvu preskočia
(vypíše sa `SKIP`), lebo lookup podľa DIČ na ňom nezávisí. CI spúšťa online testy aj týždenne.
Prispievanie: [CONTRIBUTING.md](CONTRIBUTING.md), bezpečnosť: [SECURITY.md](SECURITY.md), zmeny: [CHANGELOG.md](CHANGELOG.md).

## Licencia

[MIT](LICENSE), © 2026 Slavoj SANTA Hruska (santa77).
