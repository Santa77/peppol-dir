# PeppolDir

PHP knižnica na kontrolu slovenského príjemcu e-faktúr v produkčnej sieti Peppol.
Potrebuje PHP 8.2+ s rozšíreniami cURL, DOM a OpenSSL. Funguje bez účtu, API kľúča a databázy.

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
Neplatný vstup vyvolá `InvalidArgumentException`. Výpadok Directory pri
`searchByName()` vyvolá `RuntimeException`.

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
Finančnej správy je vo výstupe v poli `asOf`. Ak potrebuješ novšie údaje:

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

Verejné Directory má neúplné pokrytie. Vyhľadanie názvu vráti prvú stránku
slovenských kandidátov zo schémy 0245. Prázdny zoznam znamená, že vyhľadávanie
nenašlo kandidáta. Pri nejednoznačnom názve zobraz výber podľa Peppol ID.
Dodrž limit Directory najviac dva dopyty za sekundu na IP.

Provider je informatívny údaj o prevádzkovateľovi AS4 endpointu. Môže sa líšiť
od obchodnej značky sprostredkovateľa. Knižnica vyžaduje overenie HTTPS a
zobrazuje metadáta. Kontrola podpisu SMP, dôveryhodnosti/revokácie AS4
certifikátu a samotné doručovanie patria do klienta Access Pointu.
Dátum v Directory je dátum z adresára. Historický dátum prvého pozorovania
v SML by vyžadoval vlastný index.

Predvolený transport potrebuje verejný IPv4 prístup cez HTTPS k Cloudflare DNS,
Google DNS, Directory a objaveným SMP. Opakované požiadavky prechádzajú živým
vyhľadávaním bez vlastnej cache. Pri publikovaní vlastného webového formulára
zobrazuj hodnoty z metadát ako escapovaný text.

## Zdroje

- [OpenPeppol SML](https://docs.peppol.eu/edelivery/sml/Peppol-EDN-Service-Metadata-Locator-1.3.0-2025-02-06.pdf)
- [OpenPeppol SMP](https://docs.peppol.eu/edelivery/smp/Peppol-EDN-Service-Metadata-Publishing-1.4.0-2025-02-06.pdf)
- [Peppol Directory REST API](https://directory.peppol.eu/public/locale-en_US/menuitem-docs-rest-api)
