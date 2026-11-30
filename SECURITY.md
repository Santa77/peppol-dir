# Bezpečnosť

## Nahlásenie zraniteľnosti

Zraniteľnosť nahlás súkromne cez [GitHub Security Advisories](https://github.com/Santa77/peppol-dir/security/advisories/new)
(Security, Report a vulnerability). Neotváraj verejný issue s detailmi. Odpoveď očakávaj do niekoľkých dní.

## Čo knižnica ošetruje

Knižnica vykonáva dopyty na adresy získané z externých služieb (DNS, SMP), preto má prísny transport (`src/Http.php`):

- iba HTTPS na porte 443, verejný hostname, bez prihlasovacích údajov a fragmentu,
- DNS sa rieši vopred a pripína sa len na verejné IPv4 adresy, takže adresa v SMP nemôže smerovať do vnútornej siete,
- presmerovania sa nesledujú automaticky, každú novú adresu overuje knižnica znova (najviac 3),
- limit odpovede 2 MiB, timeouty 2 s (pripojenie) a 5 s (celkovo),
- SMP XML s `DOCTYPE` sa odmieta (ochrana pred XXE), identifikátory v odpovedi sa porovnávajú s dopytom,
- záporný výsledok registrácie vyžaduje dôkaz z DNS od dvoch resolverov.

## Čo knižnica neposkytuje

- Kontrolu podpisu SMP odpovede a dôveryhodnosti či revokácie AS4 certifikátu. Patrí do klienta Access Pointu.
- Doručenie dokladu. Výsledok `lookup()` je informatívny a nie je zárukou doručenia.
- Ochranu vlastného transportu. Ak odovzdáš vlastný callable, musí vynucovať rovnakú sieťovú politiku (`Http::host()` je vzor).

## Pri zobrazovaní výsledku

Hodnoty z metadát (`provider`, `description`, názov z Directory) pochádzajú od tretích strán. Do HTML ich vkladaj
vždy ako escapovaný text (`htmlspecialchars`).

## Podporované verzie

Opravy dostáva posledná vydaná minor verzia.
