# FAQ a riešenie problémov

## Význam výsledkov

### Prečo je `not_registered`, hoci firma určite existuje?

`not_registered` hovorí len o sieti Peppol: pre toto Peppol ID (schéma 0245) neexistuje záznam v SML. Firma môže existovať,
byť platiteľom DPH a nemusí byť v Peppol. Faktúru jej cez Peppol poslať nemožno, použi iný spôsob doručenia.
Výsledok sa vráti až po dvoch nezávislých záporných odpovediach (Cloudflare a Google), inak je `unknown`.

### Prečo je `acceptsInvoice` `null` a nie `false`?

`false` znamená „SMP odpovedalo a faktúru BIS Billing 3.0 nepublikuje“. `null` znamená „nevieme“: subjekt nie je v SML,
alebo sa SMP nepodarilo načítať. Pozri `issues`.

### Čo je `unknown`?

Registráciu sa nepodarilo potvrdiť ani poprieť, najčastejšie pre výpadok DNS-over-HTTPS resolvera. Zopakuj dopyt.
`unknown` sa nikdy necachuje.

### Subjekt je `registered`, ale `accessPoints` je prázdne

Skontroluj `issues`. `no_active_as4_endpoint` znamená, že doklad je publikovaný bez platného AS4 endpointu (expirovaný alebo
ešte neplatný). `smp_endpoint_unavailable` je prechodná chyba, zopakuj dopyt.

### Čo je `provider` a môžem sa naň spoliehať?

Je to organizácia z certifikátu AS4 endpointu. Je informatívna a môže sa líšiť od obchodnej značky, ktorú subjekt používa.
Nie je to overenie dôveryhodnosti certifikátu.

### Je výsledok zárukou, že faktúra bude doručená?

Nie. Knižnica ukazuje, čo subjekt publikuje v SMP. Podpis SMP, dôveryhodnosť a revokácia certifikátu aj samotné doručenie patria
do klienta Access Pointu.

## DIČ a názvy

### Prečo `lookup()` odmietne moje DIČ?

Platné DIČ je 10-miestne číslo s nenulovou prvou číslicou, deliteľné 11. `lookup()` to kontroluje pred sieťou, aby sa preklep
nepočítal ako neregistrovaný subjekt. Ak potrebuješ identifikátor s iným súčtom, vypni kontrolu: `lookup($id, validateChecksum: false)`.
Offline kontrola: `TaxId::isValid($dic)` alebo `bin/peppol-dir validate <DIČ>`.

### Zadal som IČ DPH s predponou SK, funguje to?

Áno. `SK2022081721`, `2022081721` aj `0245:2022081721` dajú rovnaký výsledok. Z IČ DPH sa berie číslo za `SK` ako kandidát na DIČ
v schéme 0245. Ak má subjekt odlišné údaje, zadaj jeho DIČ.

### Vyhľadávanie podľa názvu nenašlo firmu

Directory má neúplné pokrytie a vráti len prvú stránku slovenských kandidátov. Prázdny zoznam neznamená, že firma
nie je v Peppol. Skús DIČ. Pri nejednoznačnom názve zobraz používateľovi výber podľa Peppol ID.

## Prevádzka

### Peppol Directory neodpovedá (HTTP 404 alebo chyba)

Directory je samostatná verejná služba a občas vypadne. Postihnuté je len vyhľadávanie podľa názvu
(`DirectoryUnavailableException`) a názov subjektu vo výsledku (`issues: directory_unavailable`). `lookup()` podľa DIČ
funguje ďalej. Stav zistíš cez `$peppol->health()` alebo `bin/peppol-dir health`.

### Chyba „Lookup host has no public IPv4 address“

Predvolený transport sa pripája len na verejné IPv4 adresy (ochrana pred SSRF). Prostredie bez verejného IPv4 (len IPv6,
NAT64, DNS vracajúce súkromné adresy) tento transport nepodporí.

### Knižnica nefunguje za firemnou proxy

Predvolený transport ignoruje systémovú proxy (`CURLOPT_PROXY => ''`) a pripína IP adresy. Za proxy odovzdaj vlastný transport
`fn(string $url): array{int, string, ?string}`. Musí sám vynucovať politiku (len HTTPS 443, bez presmerovania, limity). Vzorom je
`Http::host()` a `Http::prepare()` v `src/Http.php`. Chyby, ktoré sa majú opakovať, vyhoď ako `TransientException`.

### Dopyty sú pomalé

Jeden `lookup()` robí 3 až 5 sieťových dopytov (DNS, SMP Service Group, metadáta dokladu, Directory), typicky 0,5 až 1 s.
Zapni cache (`new PeppolDir(cache: ...)`), pre zoznamy použi `lookupMany()` a vynechaj Directory, ak názov nepotrebuješ
(`includeDirectory: false`). `allEndpoints: true` robí dopyt na každý publikovaný doklad, použi ho len keď ho potrebuješ.

### Ako často cachovať?

Štandardne 300 s (`cacheTtl`). Registrácia sa mení zriedka. Potvrdené `not_registered` sa cachuje najviac 60 s, aby nová
registrácia bola čoskoro viditeľná. Výsledky s `issues` sa necachujú vôbec.

### Dostávam HTTP 429 alebo 503

Knižnica prechodné chyby sama opakuje (`retries`, štandardne 2, exponenciálne čakanie). Directory povoľuje 2 dopyty za sekundu
na IP, limiter ich drží (`directoryRateLimit`). Pri veľkej hromadnej kontrole zníž `concurrency` alebo vynechaj Directory.

### Pri `lookupMany()` nevidím zrýchlenie

Zrýchlenie vzniká pri čakaní na sieť, takže vidno ho pri desiatkach položiek. Pri malom zozname dominuje preklad DNS mena
a dopyty na Directory (limit 2 za sekundu). Zrýchlenie získaš s `includeDirectory: false`.

## Katalóg poštárov

### Prečo má poštár `unknown`?

`capabilityStatus: unknown` znamená, že pre poštára nemáme žiadne pozorovanie. Neznamená to, že doklady neprijíma. Endpointy
sú v SMP pre každého účastníka zvlášť, preto sa dajú zistiť len cez známe Peppol ID zákazníka poštára. Odovzdaj výsledky
`lookup(..., allEndpoints: true)` do `providers($observations)`.

### Zoznam je zastaraný (`stale: true`)

Zoznam Finančnej správy je starší ako 90 dní. Aktualizuj ho podľa [README](../README.md#aktualizácia-zoznamu-poštárov-a-capabilities)
alebo `composer update-providers -- --discover --write`.

## Vývoj

### Online test zlyhal, hoci nič nemením

Online testy závisia od živých služieb a od údajov známych subjektov. Zlyhanie môže znamenať výpadok služby (pozri
`health`), alebo že sa zmenili údaje subjektu (zmena poštára, zrušenie registrácie). Offline testy (`composer test`) bežia nad
zaznamenanými odpoveďami a výpadkom nie sú ovplyvnené.
