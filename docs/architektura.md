# Architektúra PeppolDir

Tento dokument ukazuje v diagramoch (Mermaid), **odkiaľ knižnica berie ktoré údaje** a **ako funguje**.
Diagramy zodpovedajú kódu v `src/PeppolDir.php`, `src/Http.php` a `src/ProviderCatalog.php`.
Slovníček pojmov: **SML** je Peppol lokátor (DNS), **SMP** je server s metadátami účastníka,
**AS4** je transport, ktorým sa doklad doručuje, **Directory** je verejný adresár Peppol.

Obsah:
[1. Prehľad zdrojov](#1-prehľad-zdrojov-dát) ·
[2. Priebeh lookup()](#2-priebeh-lookup) ·
[3. Mapa polí výsledku](#3-odkiaľ-je-ktoré-pole-výsledku) ·
[4. Zisťovanie registrácie (SML)](#4-zisťovanie-registrácie-sml) ·
[5. Načítanie SMP](#5-načítanie-smp-a-presmerovania) ·
[6. Stavy výsledku](#6-stavy-výsledku) ·
[7. Vyhľadávanie podľa názvu](#7-vyhľadávanie-podľa-názvu-search) ·
[8. Katalóg poštárov](#8-katalóg-poštárov-providers) ·
[9. Sieťová ochrana](#9-sieťová-ochrana-httpget) ·
[10. Chyby a issues](#10-chyby-a-pole-issues) ·
[11. Cache, opakovanie a limit](#11-cache-opakovanie-a-limit-dopytov) ·
[12. Hromadná kontrola](#12-hromadná-kontrola-lookupmany)

---

## 1. Prehľad zdrojov dát

Knižnica nemá vlastnú databázu. Všetko okrem katalógu poštárov sa zisťuje živo pri každom volaní, cache je voliteľná (pozri [11](#11-cache-opakovanie-a-limit-dopytov)).

```mermaid
flowchart LR
    APP["Tvoja aplikácia"]

    subgraph LIB["PeppolDir (src/)"]
        PD["PeppolDir.php<br/>lookup, search,<br/>searchByName, providers"]
        HT["Http.php<br/>prísny HTTPS transport"]
        PC["ProviderCatalog.php<br/>katalóg poštárov"]
    end

    subgraph NET["Živé externé zdroje"]
        CF["Cloudflare DoH<br/>cloudflare-dns.com"]
        GO["Google DoH<br/>dns.google"]
        SMP["SMP server poštára<br/>adresu dá SML"]
        DIR["Peppol Directory<br/>directory.peppol.eu"]
    end

    subgraph FILES["Súbory v balíku"]
        JSON[("data/providers-sk.json<br/>zoznam Finančnej správy")]
    end

    APP --> PD
    PD --> HT
    PD -.-> EXT["TaxId, LookupResult,<br/>Cache, RateLimiter,<br/>Async, Cli"]
    HT -->|NAPTR dopyt| CF
    HT -->|NAPTR dopyt, ak Cloudflare nestačí| GO
    HT -->|ServiceGroup a metadáta dokladov| SMP
    HT -->|názov subjektu, dátum zápisu| DIR
    PD --> PC
    PC --> JSON
    PC -. "pozorovania z lookup()" .-> PD
```

| Zdroj | Čo z neho knižnica berie | Kedy sa pýta |
| --- | --- | --- |
| SML cez DNS-over-HTTPS | Je účastník registrovaný a na ktorom SMP sú jeho údaje | Pri každom `lookup()` |
| SMP | Zoznam prijímaných dokladov a AS4 endpointy s certifikátom | Pri `lookup()`, ak SML vrátilo SMP |
| Peppol Directory | Názvy subjektu, dátum zápisu, kandidáti podľa názvu | `searchByName()`, `search()` a `lookup()` s `includeDirectory: true` |
| `data/providers-sk.json` | Zoznam certifikovaných poštárov (PA SK ID, názov, krajina, web) | Len `providers()` |
| Kód knižnice | Slovenské názvy dokladov (`documentLabel()`), pevné pozorovania Verteco a ePošťák | Vždy lokálne |

## 2. Priebeh lookup()

Čo sa stane pri `lookup('2022081721')`. Bloky `opt` sa vykonajú len za uvedenej podmienky.

```mermaid
sequenceDiagram
    autonumber
    participant A as Aplikácia
    participant L as PeppolDir
    participant DNS as Cloudflare / Google DoH
    participant S as SMP server
    participant D as Peppol Directory

    A->>L: lookup("2022081721")
    L->>L: normalizácia na 0245:2022081721
    L->>L: SHA-256, base32, SML hostname
    L->>DNS: NAPTR dopyt pre hostname
    DNS-->>L: záznam s adresou SMP, alebo záporná odpoveď

    alt SML záznam nenájdený alebo nepotvrdený
        L-->>A: registration = not_registered alebo unknown<br/>smpStatus = not_checked, bez dokladov
    else SML záznam nájdený
        L->>S: GET Service Group účastníka
        S-->>L: XML so zoznamom dokladov
        L->>L: kontrola identifikátora účastníka
        L->>L: acceptsInvoice = faktúra BIS Billing 3.0 v zozname
        L->>S: GET metadáta vybraného dokladu
        S-->>L: procesy, AS4 endpointy, certifikát
        opt allEndpoints = true
            loop každý publikovaný doklad
                L->>S: GET metadáta dokladu
                S-->>L: AS4 endpointy
            end
        end
        opt includeDirectory = true
            L->>D: dopyt podľa Peppol ID
            D-->>L: názov subjektu, dátum zápisu
        end
        L-->>A: výsledok so stavom, dokladmi a accessPoints
    end
```

Doklad pre `accessPoints` sa vyberá takto: použije sa `endpointDocument`, ak ho zadáš. Inak je to faktúra,
keď ju subjekt publikuje, a inak prvý publikovaný doklad.

## 3. Odkiaľ je ktoré pole výsledku

```mermaid
flowchart LR
    subgraph SRC["Zdroj"]
        S1["SML (DNS)"]
        S2["SMP Service Group"]
        S3["SMP metadáta dokladu"]
        S4["Certifikát v metadátach"]
        S5["Peppol Directory"]
        S6["Kód knižnice"]
    end

    subgraph OUT["Pole výsledku lookup()"]
        F1["registration<br/>smpUrl"]
        F2["smpStatus<br/>acceptsInvoice<br/>documents[].id"]
        F3["accessPoints[].url, host,<br/>processId, transportProfile,<br/>description"]
        F4["accessPoints[].provider<br/>certificateCommonName"]
        F5["directory.entities[]"]
        F6["documents[].label<br/>checkedAt, issues"]
    end

    S1 --> F1
    S2 --> F2
    S3 --> F3
    S4 --> F4
    S5 --> F5
    S6 --> F6
```

| Pole | Zdroj | Poznámka |
| --- | --- | --- |
| `peppolId` | Vstup | `0245:` + 10 číslic. Z IČ DPH sa berie číslo za `SK`. |
| `registration` | SML | `registered`, `not_registered` (2× potvrdené), `unknown` |
| `smpUrl` | SML (NAPTR) | Pri centrálnom SMP ho zdieľa viac poštárov |
| `smpStatus` | SMP | `available`, `not_found` (HTTP 404), `unavailable`, `not_checked` |
| `acceptsInvoice` | SMP Service Group | `null`, kým sa Service Group nenačíta |
| `documents[].id` | SMP Service Group | Odkazy `ServiceMetadataReference` |
| `documents[].label` | Kód knižnice | `documentLabel()`, rozpoznáva 7 typov, inak názov z UBL |
| `accessPoints[]` (url, host, processId, transportProfile, description) | SMP metadáta dokladu | Len AS4 `peppol-transport-as4-v2_0`, len HTTPS, len platné v čase dopytu |
| `accessPoints[].provider`, `certificateCommonName` | Certifikát endpointu | Polia `O` a `CN` subjektu. Je to informácia, nie overenie. |
| `directory` | Peppol Directory | Samostatný zdroj, pokrytie nemusí byť úplné |
| `checkedAt` | Lokálne hodiny | Čas začiatku overenia v UTC |

## 4. Zisťovanie registrácie (SML)

Funkcia `discover()`. Zlyhanie resolvera sa nikdy nepočíta ako dôkaz, že subjekt neexistuje.
`not_registered` vyžaduje záporný dôkaz od **oboch** resolverov.

```mermaid
flowchart TD
    START(["Peppol ID"]) --> HASH["sha256 z ID malými písmenami,<br/>base32, pripojiť SML zónu"]
    HASH --> NEXT{"Ďalší resolver?<br/>Cloudflare, potom Google"}
    NEXT -->|nie| FIN{"Záporné dôkazy = 2?"}
    FIN -->|áno| NR(["not_registered"])
    FIN -->|nie| UNK(["unknown<br/>issue: sml_unconfirmed"])

    NEXT -->|áno| Q["GET NAPTR cez DoH"]
    Q -->|chyba spojenia alebo HTTP| NEXT
    Q --> CHK{"Odpoveď je dôveryhodná?<br/>bez TC a CD,<br/>otázka a typ NAPTR sedia"}
    CHK -->|nie| NEXT
    CHK -->|áno| EMPTY{"Status 0 alebo 3<br/>a žiadna odpoveď?"}
    EMPTY -->|áno| SOA{"V Authority je SOA<br/>pre nadradenú zónu?"}
    SOA -->|áno| NEG["záporný dôkaz + 1"]
    SOA -->|nie| ST
    NEG --> ST{"Status = 0?"}
    EMPTY -->|nie| ST
    ST -->|nie| NEXT
    ST -->|áno| PARSE["Nájsť NAPTR meta:smp<br/>s HTTPS adresou"]
    PARSE -->|žiadny záznam| NEXT
    PARSE -->|záznam| PICK["Zoradiť, vziať prvý<br/>a overiť URL"]
    PICK --> REG(["registered<br/>smpUrl"])
```

Záznam NAPTR sa rozpoznáva v oboch reálnych podobách: Cloudflare vracia polia v úvodzovkách,
Google bez nich, a regulárny výraz býva `!.*!` alebo `!^.*$!`.

## 5. Načítanie SMP a presmerovania

Funkcia `smp()` sa používa pre Service Group aj pre metadáta dokladu. SMP môže presmerovať dvoma spôsobmi:
HTTP presmerovaním a značkou `Redirect` v metadátach. Dokopy je dovolených najviac 4 požiadavky (3 presmerovania).

```mermaid
flowchart TD
    A(["URL"]) --> V["Overiť URL:<br/>https, port 443,<br/>verejný hostname, bez query"]
    V --> G["GET url"]
    G --> R{"HTTP status"}
    R -->|"301 302 303 307 308<br/>a je Location"| LOC["Nová URL z Location<br/>relatívna cesta sa doplní o host"]
    LOC --> H{"Presiahnutý limit<br/>3 presmerovaní?"}
    R -->|404| NF(["null<br/>smpStatus = not_found"])
    R -->|iný ako 200| ERR(["RuntimeException"])
    R -->|200| XML{"Platné XML,<br/>bez DOCTYPE?"}
    XML -->|nie| ERR
    XML -->|áno| RED{"Metadáta majú Redirect<br/>a sleduje sa?<br/>len pri metadátach dokladu"}
    RED -->|áno| NEWURL["URL z atribútu href"]
    NEWURL --> H
    RED -->|nie| OK(["XML pripravené na spracovanie"])
    H -->|nie| V
    H -->|áno| ERR
```

Po načítaní sa vždy porovná, že identifikátor účastníka (a pri metadátach aj identifikátor dokladu)
v odpovedi sedí s tým, na čo sa pýtalo. Nesedí-li, výsledok sa zahodí ako chyba.

## 6. Stavy výsledku

Ako sa z dopytu stane stav. Všetky stavy v zátvorke sú hodnoty `registration`. Pole `acceptsInvoice`
je `true` len pri dostupnom SMP, kde je medzi dokladmi faktúra BIS Billing 3.0.

```mermaid
stateDiagram-v2
    [*] --> SML
    SML --> NotRegistered: 2 potvrdené záporné odpovede
    SML --> Unknown: výpadok alebo jediná záporná odpoveď
    SML --> Registered: nájdený záznam NAPTR

    NotRegistered --> [*]: acceptsInvoice = null
    Unknown --> [*]: acceptsInvoice = null<br/>issue sml_unconfirmed

    Registered --> SmpNotFound: SMP vráti 404
    Registered --> SmpUnavailable: SMP chyba, neplatné XML
    Registered --> SmpAvailable: Service Group načítaná

    SmpNotFound --> [*]: acceptsInvoice = null
    SmpUnavailable --> [*]: acceptsInvoice = null<br/>issue smp_group_unavailable

    SmpAvailable --> AcceptsInvoice: faktúra medzi dokladmi
    SmpAvailable --> NoInvoice: faktúry niet
    AcceptsInvoice --> [*]: acceptsInvoice = true
    NoInvoice --> [*]: acceptsInvoice = false
```

## 7. Vyhľadávanie podľa názvu (search)

Pri názve sa najprv použije Directory, ale **zhoda z adresára nestačí**. Každý kandidát sa overí živým dopytom,
takže údaj o príjme faktúry vždy pochádza zo SMP.

```mermaid
flowchart TD
    Q(["search(dotaz, limit = 3)"]) --> T{"Dotaz je DIČ,<br/>IČ DPH alebo 0245 ID?"}
    T -->|áno| LK["lookup() s Directory"]
    LK --> OUT1(["1 výsledok,<br/>hasMoreCandidates = false"])
    T -->|nie| LIM{"limit 1 až 10?"}
    LIM -->|nie| E1(["InvalidArgumentException"])
    LIM -->|áno| VAL{"Aspoň 3 písmená alebo číslice,<br/>najviac 220 znakov?"}
    VAL -->|nie| E1
    VAL -->|áno| DIR["Directory: q = názov, country = SK<br/>prvá stránka výsledkov"]
    DIR -->|výpadok| E2(["RuntimeException"])
    DIR --> FLT["Ponechať len ID v tvare 0245 + 10 číslic<br/>a entity s krajinou SK"]
    FLT --> TOP["Prvých limit kandidátov"]
    TOP --> LOOP["Pre každého: lookup()<br/>bez Directory,<br/>potom pripojiť údaje z Directory"]
    LOOP --> OUT2(["results[],<br/>hasMoreCandidates"])
```

## 8. Katalóg poštárov (providers)

`providers()` spája statický zoznam Finančnej správy s dôkazmi o tom, aké doklady poštár prijíma.
Poštár bez dôkazov má stav `unknown`, poštár s aspoň jedným dôkazom `partial`.

```mermaid
flowchart TD
    JSON[("data/providers-sk.json<br/>104 poštárov, asOf, source")] --> BASE["Základ: každý poštár<br/>capabilities = prázdne<br/>capabilityStatus = unknown"]

    BASE --> REP["Pevné hlásené pozorovania v kóde<br/>Verteco 5 dokladov<br/>ePošťák faktúra<br/>status reported_observation<br/>so zdrojovým odkazom"]

    OBS["Pozorovania z lookup()<br/>odovzdané do providers()"] --> F1{"smpStatus = available?"}
    F1 -->|nie| SKIP1(["preskočiť"])
    F1 -->|áno| F2["Pre každý doklad a jeho endpointy<br/>vziať provider z certifikátu O"]
    F2 --> KEY["Normalizácia názvu:<br/>malé písmená, bez medzier,<br/>bodiek a čiarok"]
    KEY --> F3{"Zhoduje sa<br/>práve s 1 poštárom?"}
    F3 -->|nie| SKIP2(["preskočiť<br/>nejednoznačné alebo neznáme"])
    F3 -->|áno| F4{"Novšie pozorovanie<br/>tohto dokladu?"}
    F4 -->|áno| SET["Zapísať capability<br/>status observed, source smp,<br/>checkedAt, endpointHost"]
    F4 -->|nie| SKIP3(["ponechať staršie"])

    REP --> FIN["Výsledok: asOf, source, providers[]<br/>s capabilities a capabilityStatus"]
    SET --> FIN
```

Katalóg `providers()` nemení súbor `data/providers-sk.json`. Aktualizácia zoznamu je popísaná v README.

## 9. Sieťová ochrana (Http::get)

Adresy sa získavajú z externých služieb (DNS, SMP), preto má každý dopyt prísne pravidlá proti zneužitiu
na dopyty do vnútornej siete (SSRF).

```mermaid
flowchart TD
    U(["URL"]) --> H{"Povolená?<br/>https, port 443,<br/>verejný hostname,<br/>bez user, pass, fragmentu,<br/>bez riadiacich znakov"}
    H -->|nie| X(["RuntimeException"])
    H -->|áno| R["Preložiť meno na IPv4<br/>ponechať len verejné adresy"]
    R --> P{"Existuje verejná<br/>IPv4 adresa?"}
    P -->|nie| X
    P -->|áno| C["curl s pripnutou IP<br/>CURLOPT_RESOLVE<br/>bez proxy,<br/>len protokol HTTPS,<br/>bez automatických presmerovaní"]
    C --> L["Limity: pripojenie 2 s,<br/>celkovo 5 s,<br/>telo najviac 2 MiB"]
    L --> RES(["status, telo, hlavička Location"])
```

Presmerovania teda rieši knižnica sama v `smp()` a každú novú adresu overuje znova rovnakým pravidlom.
Vlastný transport odovzdaný do konštruktora musí tieto pravidlá vynucovať sám.

## 10. Chyby a pole issues

Čiastkové zlyhania sa nehádžu, zapisujú sa do `issues`. Výnimka sa hádže len pri neplatnom vstupe
a pri výpadku Directory v `searchByName()`.

```mermaid
flowchart LR
    subgraph KROK["Krok, ktorý zlyhal"]
        K1["SML nepotvrdené"]
        K2["Service Group sa nenačítala"]
        K3["Metadáta dokladu sa nenačítali"]
        K4["Doklad nemá aktívny AS4 endpoint"]
        K5["Directory neodpovedá<br/>pri lookup()"]
    end

    subgraph KOD["Kód v issues"]
        I1["sml_unconfirmed"]
        I2["smp_group_unavailable"]
        I3["smp_endpoint_unavailable"]
        I4["no_active_as4_endpoint"]
        I5["directory_unavailable"]
    end

    K1 --> I1
    K2 --> I2
    K3 --> I3
    K4 --> I4
    K5 --> I5
```

| Vstup / situácia | Reakcia |
| --- | --- |
| Neplatné DIČ, IČ DPH alebo Peppol ID | `InvalidArgumentException` |
| Názov kratší ako 3 písmená alebo číslice, dlhší ako 220 znakov, `limit` mimo 1 až 10 | `InvalidArgumentException` |
| Directory nedostupné v `searchByName()` alebo `search()` podľa názvu | `RuntimeException` |
| Directory nedostupné v `lookup()` | `issues: directory_unavailable`, výsledok sa vráti |

## 11. Cache, opakovanie a limit dopytov

Každý sieťový dopyt prechádza pomocnou funkciou `request()`, ktorá opakuje len prechodné chyby. Cache a limiter sú voliteľné vrstvy
okolo `lookup()` a `directory()`.

```mermaid
flowchart TD
    A(["lookup(DIČ)"]) --> V{"Kontrolný súčet DIČ<br/>platný?"}
    V -->|nie| E(["InvalidArgumentException<br/>bez siete"])
    V -->|áno| C{"Cache nastavená<br/>a záznam existuje?"}
    C -->|áno| H(["výsledok, fromCache = true"])
    C -->|nie| L["lookupLive()"]
    L --> R["každý sieťový dopyt:<br/>request()"]
    R --> T{"Odpoveď"}
    T -->|"HTTP 429 502 503 504<br/>alebo TransientException"| B{"Zostali pokusy?"}
    B -->|áno| W["čakanie retryDelayMs × 2^pokus"] --> R
    B -->|nie| X["chyba sa spracuje ako<br/>čiastkové zlyhanie, issues"]
    T -->|"ostatné vrátane 404"| OK["odpoveď sa spracuje"]
    L -. "dopyt na Directory" .-> RL["RateLimiter<br/>najviac 2 dopyty za sekundu"]
    RL --> R
    OK --> S{"Cachovať?"}
    X --> S
    S -->|"registered, SMP available,<br/>issues prázdne"| P1["uložiť na cacheTtl"]
    S -->|"not_registered potvrdené,<br/>issues prázdne"| P2["uložiť najviac 60 s"]
    S -->|"unknown, chyby, issues"| P3["neukladať"]
    P1 --> Z(["výsledok"])
    P2 --> Z
    P3 --> Z
```

| Vrstva | Trieda | Poznámka |
| --- | --- | --- |
| Kontrola DIČ | `TaxId` | prvá číslica nenulová a číslo deliteľné 11 |
| Cache | `CacheInterface`: `InMemoryCache`, `FileCache`, `Psr16Cache` | kľúč = SHA-1 z Peppol ID a parametrov dopytu |
| Opakovanie | `PeppolDir::request()` | `retries` (2), `retryDelayMs` (200), exponenciálne |
| Limit Directory | `RateLimiter` | rezervuje čas dopytu a čaká bez blokovania ostatných dopytov |

## 12. Hromadná kontrola (lookupMany)

`lookupMany()` spustí každú položku ako Fiber. Kód `lookup()` zostáva sekvenčný: keď fiber čaká na sieť alebo limiter,
pozastaví sa a plánovač `Async` pustí ďalší. Sieťové dopyty bežia v jednom `curl_multi`. Pri vlastnom transporte (callable)
beží každá položka postupne, lebo callable je blokujúci.

```mermaid
sequenceDiagram
    autonumber
    participant A as lookupMany()
    participant S as Async::run
    participant F as Fiber (jedna položka)
    participant M as curl_multi
    participant N as Sieť

    A->>S: úlohy, concurrency = 4
    loop kým sú úlohy alebo bežiace fibery
        S->>F: start (do zaplnenia concurrency)
        F->>F: lookup(): kontrola DIČ, cache
        F->>S: Fiber::suspend(curl handle)
        S->>M: pridať handle
        M->>N: dopyty súbežne
        N-->>M: odpovede
        S->>M: curl_multi_info_read
        S->>F: resume(status, telo, Location)
        F-->>S: ďalší dopyt, čakanie limitera alebo výsledok
    end
    S-->>A: výsledky v poradí vstupu, chyba po položkách
```

Čakanie limitera a opakovania využívajú `Async::sleep()`: vo fibere pozastaví len ten fiber, mimo plánovača je to `usleep()`.
Chyba jednej položky (výnimka vo fibere) sa zapíše k tejto položke a ostatné pokračujú.
