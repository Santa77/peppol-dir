# Integrácie

Fragmenty pre bežné prostredia. Všetky používajú iba verejné API knižnice. Spustiteľné príklady sú v [`../examples/`](../examples/).

## Čistý PHP: validácia vo formulári

```php
use Santa77\PeppolDir\PeppolDir;
use Santa77\PeppolDir\TaxId;

function peppolStatus(PeppolDir $peppol, string $dic): array
{
    if (!TaxId::isValid($dic)) {
        return ['status' => 'invalid', 'text' => 'DIČ nie je platné.'];
    }
    $result = $peppol->check($dic);
    return match (true) {
        $result->acceptsInvoice === true => ['status' => 'peppol', 'text' => 'Prijíma e-faktúry cez Peppol.', 'endpoint' => $result->bestEndpoint()['url']],
        $result->registration->value === 'not_registered' => ['status' => 'none', 'text' => 'Nie je v sieti Peppol.'],
        default => ['status' => 'unknown', 'text' => 'Overenie sa nepodarilo potvrdiť.'],
    };
}

// V HTML vždy escapuj: echo htmlspecialchars($status['text'], ENT_QUOTES);
```

Úplný príklad: [`examples/02-form-validation.php`](../examples/02-form-validation.php).

## Symfony

Služba s cache z Symfony Cache cez adaptér PSR-16:

```yaml
# config/services.yaml
services:
    Santa77\PeppolDir\PeppolDir:
        arguments:
            $cache: '@app.peppol_cache'
            $cacheTtl: 300

    app.peppol_cache:
        class: Santa77\PeppolDir\Cache\Psr16Cache
        arguments: ['@app.peppol_psr16']

    app.peppol_psr16:
        class: Symfony\Component\Cache\Psr16Cache
        arguments: ['@cache.app']
```

```php
final class RecipientChecker
{
    public function __construct(private PeppolDir $peppol) {}

    public function canReceiveInvoice(string $dic): bool
    {
        return $this->peppol->check($dic)->acceptsInvoice === true;
    }
}
```

Argument `$get` (transport) nechaj nenastavený, použije sa predvolený. Pri pomenovaných argumentoch v konštruktore Symfony
dosadí len tie, ktoré uvedieš.

## Laravel

```php
// app/Providers/AppServiceProvider.php
use Santa77\PeppolDir\Cache\Psr16Cache;
use Santa77\PeppolDir\PeppolDir;
use Illuminate\Support\Facades\Cache;

public function register(): void
{
    $this->app->singleton(PeppolDir::class, fn () => new PeppolDir(
        cache: new Psr16Cache(Cache::store('redis')),   // Cache store je PSR-16 kompatibilný
        cacheTtl: 300,
    ));
}

// Použitie
public function store(Request $request, PeppolDir $peppol)
{
    $result = $peppol->check($request->input('dic'));
    // ...
}
```

Chyba `InvalidArgumentException` pri nesprávnom DIČ sa hodí zachytiť a premeniť na validačnú správu. Samotnú kontrolu bez siete
môžeš dať do pravidla validácie cez `TaxId::isValid()`.

## Hromadné spracovanie vo fronte

`lookupMany()` je určený na dávku v jednom procese. Pre front (Messenger, Laravel Queue) kontroluj po jednej položke
alebo po dávkach 50 až 100 a výsledky ukladaj. Directory vynechaj, ak názov nepotrebuješ:

```php
$rows = $peppol->lookupMany($batch, concurrency: 8, includeDirectory: false);
foreach ($rows as $row) {
    if ($row['error'] !== null) { /* neplatný vstup alebo výpadok, vyrieš po položkách */ continue; }
    // $row['result']['acceptsInvoice'], $row['result']['accessPoints'] ...
}
```

Pred veľkou dávkou skontroluj `$peppol->health()['ok']`.

## Cron: aktuálnosť katalógu poštárov

```php
$catalog = $peppol->providers();
if ($catalog['stale']) {
    // zoznam Finančnej správy je starší ako 90 dní, upozorni správcu
}
```

## Monitoring

`bin/peppol-dir health` vracia kód 0, keď funguje DNS-over-HTTPS aj Directory, a 1 pri výpadku niektorej služby, takže ho
použiješ priamo v health checku. `--json` poskytne latencie.

```bash
bin/peppol-dir health --json
bin/peppol-dir dic 2022081721 --no-directory --json   # živý test známeho subjektu
```
