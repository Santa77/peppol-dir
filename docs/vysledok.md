# Popis výsledkov

Úplný popis dát, ktoré knižnica vracia. Strojovo čitateľná schéma výsledku `lookup()` je v
[`lookup-result.schema.json`](lookup-result.schema.json) (JSON Schema 2020-12). Testy ju kontrolujú voči skutočným odpovediam.

## `lookup()` a `check()`

`lookup()` vracia pole, `check()` vracia `LookupResult` s rovnakými údajmi. `$result->toArray()` vráti pôvodné pole.

| Pole | Typ | Zdroj | Význam |
| --- | --- | --- | --- |
| `peppolId` | `string` | vstup | `0245:` a 10 číslic. Z IČ DPH sa berie číslo za `SK`. |
| `checkedAt` | `string` (ISO 8601, UTC) | lokálne hodiny | Čas začiatku overenia. Pri výsledku z cache čas pôvodného overenia. |
| `registration` | `registered` / `not_registered` / `unknown` | SML (DNS) | `registered` pri nájdenom záznami. `not_registered` až po dvoch nezávislých potvrdených záporných odpovediach. `unknown` pri nepotvrdenom výsledku, napr. pri výpadku resolvera. |
| `smpUrl` | `string` / `null` | SML | SMP server účastníka. Pri centrálnom SMP ho zdieľa viac poštárov. |
| `smpStatus` | `available` / `not_found` / `unavailable` / `not_checked` | SMP | `not_found` pri HTTP 404, `unavailable` pri chybe, `not_checked` bez záznamu v SML. |
| `acceptsInvoice` | `bool` / `null` | SMP Service Group | `true`, ak je medzi publikovanými dokladmi faktúra BIS Billing 3.0. `null`, kým sa Service Group nenačíta. |
| `documents[]` | zoznam | SMP Service Group | Všetky publikované doklady. |
| `documents[].id` | `string` | SMP | Úplný identifikátor typu dokladu. |
| `documents[].label` | `string` | kód knižnice | Čitateľný názov. Má ho 7 rozpoznaných typov, ostatné majú názov z UBL (napr. `Order`). Rovnaký názov môže mať viac profilov, rozlišuj podľa `id`. |
| `documents[].accessPoints` | zoznam | SMP | Len s `allEndpoints: true`. |
| `accessPoints[]` | zoznam | SMP metadáta | Aktívne AS4 endpointy pre `endpointDocument`. |
| `accessPoints[].url` | `string` | SMP | HTTPS adresa AS4 endpointu. |
| `accessPoints[].host` | `string` | SMP | Hostname z `url` malými písmenami. |
| `accessPoints[].processId` | `string` | SMP | Proces Peppol, v ktorom sa doklad prijíma. |
| `accessPoints[].transportProfile` | `string` | SMP | Vždy `peppol-transport-as4-v2_0`. Iné profily sa ignorujú. |
| `accessPoints[].provider` | `string` / `null` | certifikát endpointu | Organizácia (`O`). Informatívna, môže sa líšiť od obchodnej značky. |
| `accessPoints[].description` | `string` / `null` | SMP | Popis, ktorý zadal poštár. |
| `accessPoints[].certificateCommonName` | `string` / `null` | certifikát endpointu | `CN` certifikátu. Nie je to PA SK ID z katalógu. |
| `endpointDocument` | `string` / `null` | parameter alebo kód | Doklad, pre ktorý sú `accessPoints`. Predvolene faktúra, inak prvý publikovaný doklad. |
| `directory` | `null` / objekt | Peppol Directory | `{peppolId, entities: [{name, registeredInDirectoryOn}]}`. Samostatný, nie vždy úplný zdroj. |
| `issues[]` | zoznam kódov | knižnica | Čiastkové chyby, viď nižšie. |
| `fromCache` | `bool` | knižnica | `true`, ak výsledok pochádza z cache. |

Pri endpointoch sa berú len tie, ktoré sú práve platné (`ServiceActivationDate` je v minulosti a `ServiceExpirationDate` v budúcnosti).

### Kódy v `issues`

| Kód | Kedy vznikne | Čo robiť |
| --- | --- | --- |
| `sml_unconfirmed` | Resolvery nepotvrdili ani registráciu, ani jej absenciu (výpadok, nezhoda odpovede). | Zopakuj. Výsledok nie je `not_registered`. |
| `smp_group_unavailable` | SMP odpovedal chybou alebo neplatným XML pri načítaní zoznamu dokladov. | Zopakuj, `acceptsInvoice` je `null`. |
| `smp_endpoint_unavailable` | Zlyhalo načítanie metadát niektorého dokladu. | Zopakuj, `accessPoints` môže byť neúplné. |
| `no_active_as4_endpoint` | Doklad je publikovaný, ale nemá žiadny aktívny AS4 endpoint. | Subjekt nevie doklad prijať, kontaktuj ho alebo poštára. |
| `directory_unavailable` | Directory neodpovedalo pri `lookup()` s `includeDirectory: true`. | `directory` je `null`, zvyšok výsledku platí. |

### Prehľad stavov

| `registration` | `smpStatus` | `acceptsInvoice` | Význam |
| --- | --- | --- | --- |
| `registered` | `available` | `true` | Prijíma faktúru. Pošli ju na `accessPoints[0].url`. |
| `registered` | `available` | `false` | V sieti je, faktúru BIS Billing 3.0 nepublikuje. |
| `registered` | `not_found` / `unavailable` | `null` | V SML je, SMP neodpovedalo správne. Zopakuj. |
| `not_registered` | `not_checked` | `null` | Nie je v sieti Peppol (potvrdené dvoma resolvermi). |
| `unknown` | `not_checked` | `null` | Nepotvrdené, zopakuj. |

## `LookupResult`

Typované vlastnosti: `peppolId`, `checkedAt`, `registration` (`Registration`), `smpUrl`, `smpStatus` (`SmpStatus`),
`acceptsInvoice`, `documents`, `accessPoints`, `endpointDocument`, `directory`, `issues`, `fromCache`.

| Metóda | Význam |
| --- | --- |
| `LookupResult::from(array $r)` | Z výsledku `lookup()`. |
| `toArray()` | Pôvodné pole. |
| `isRegistered()` | `registration === Registered`. |
| `name()` | Prvý názov subjektu z Directory alebo `null`. |
| `canReceive(string $documentId)` | Je doklad medzi publikovanými. |
| `documentIds()` | Zoznam úplných identifikátorov dokladov. |
| `endpoints(?string $documentId)` | AS4 endpointy pre doklad. Iný než `endpointDocument` vyžaduje `allEndpoints: true`. |
| `bestEndpoint(?string $documentId)` | Prvý endpoint alebo `null`. |
| `providers()` | Zoznam organizácií z certifikátov endpointov. |
| `hasIssue(string $code)` | Obsahuje `issues` daný kód. |

## `lookupMany()`

Zoznam v poradí vstupu (duplicity a prázdne riadky sa preskočia):

```php
[
    ['input' => '2022081721', 'result' => [ /* ako lookup() */ ], 'error' => null],
    ['input' => '1000000000', 'result' => null, 'error' => 'The identifier has an invalid checksum ...'],
]
```

`error` je správa výnimky položky (neplatný vstup, výpadok transportu). Jedna chyba neovplyvní ostatné položky.

## `search()` a `searchByName()`

- `searchByName(string $name)` vráti prvú stránku kandidátov z Directory, kľúčovanú Peppol ID:
  `['0245:2022081721' => ['peppolId' => ..., 'entities' => [['name' => ..., 'registeredInDirectoryOn' => ...]]]]`.
- `search(string $query, int $limit = 3)` vráti `['results' => [ /* ako lookup(), s vyplneným directory */ ], 'hasMoreCandidates' => bool]`.
  Pri DIČ, IČ DPH alebo Peppol ID je to jeden výsledok. Pri názve sa živo overí prvých `limit` kandidátov (1 až 10).

## `providers()`

```php
[
    'asOf' => '2026-11-25',          // dátum zoznamu Finančnej správy
    'source' => 'https://...pdf',
    'ageDays' => 5,
    'stale' => false,                // true po 90 dňoch
    'providers' => [[
        'id' => 'EFSK000010', 'name' => 'Asseco Solutions, a.s.', 'country' => 'Slovenská republika', 'website' => 'https://...',
        'capabilityStatus' => 'partial',    // 'unknown' bez pozorovaní
        'capabilities' => [[
            'id' => '...',                  // úplný identifikátor dokladu
            'label' => 'Faktúra – Peppol BIS Billing 3.0 (EN 16931)',
            'direction' => 'receive',
            'status' => 'observed',         // alebo 'reported_observation' s 'source' (odkaz)
            'source' => 'smp', 'checkedAt' => '...', 'endpointHost' => 'api.apex.qasida.sk',
        ]],
    ]],
]
```

Pozorovanie sa priradí poštárovi len pri jednoznačnej zhode názvu organizácie z AS4 certifikátu s názvom v zozname
(porovnáva sa bez medzier, bodiek, čiarok a bez ohľadu na veľkosť písmen). Pozorovanie potvrdzuje publikovanú trasu pre daný typ
dokladu a vzorku, nie rozsah produktov alebo tarifných plánov.

## `health()`

```php
['checkedAt' => '...', 'ok' => true, 'services' => [
    'dnsCloudflare' => ['ok' => true, 'ms' => 140, 'error' => null],
    'dnsGoogle'     => ['ok' => true, 'ms' => 170, 'error' => null],
    'directory'     => ['ok' => false, 'ms' => 250, 'error' => 'HTTP 404'],
]]
```

`ok` je `true`, ak odpovedá aspoň jeden DNS-over-HTTPS resolver, teda funguje lookup podľa DIČ.

## Výnimky

| Výnimka | Kedy |
| --- | --- |
| `InvalidArgumentException` | Nepodporovaný tvar vstupu, nesprávny kontrolný súčet DIČ, príliš krátky názov, `limit` mimo 1 až 10. |
| `DirectoryUnavailableException` (`RuntimeException`) | Directory neodpovedá v `searchByName()` alebo `search()` podľa názvu. |
| `TransientException` (`RuntimeException`) | Prechodná chyba prenosu. Knižnica ju sama opakuje, vonku sa objaví len po vyčerpaní opakovaní a len pri priamom použití transportu. |
