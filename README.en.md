# PeppolDir

**Live check of a Slovak recipient's e-invoicing capability in the production Peppol network.**
Give it a DIČ (tax ID), an IČ DPH (VAT ID), a Peppol ID or a company name. It tells you whether the recipient accepts
invoices and which AS4 endpoint to deliver them to.

[Slovensky / Slovak](README.md) · [Architecture diagrams](docs/architektura.md) · [FAQ](docs/faq.md) (Slovak) · [Changelog](CHANGELOG.md)

- PHP 8.2+ with the cURL, DOM and OpenSSL extensions. No other dependencies, no account, no API key, no database.
- Walks the same path as an Access Point: SML (DNS-over-HTTPS) → SMP Service Group → document metadata → AS4 endpoints.
- Optional enrichment from the public Peppol Directory (names, name search).
- Catalogue of the 104 providers certified by the Slovak Financial Administration (list dated 2026-11-25).

## Install

```bash
composer require santa77/peppol-dir
```

## Quick start

```php
require __DIR__ . '/vendor/autoload.php';

use Santa77\PeppolDir\PeppolDir;

$peppol = new PeppolDir();
$result = $peppol->check('2022081721');   // typed LookupResult; lookup() returns the same data as an array

if ($result->acceptsInvoice === true) {
    echo $result->bestEndpoint()['url'];                       // AS4 endpoint of the recipient's provider
    var_dump($result->canReceive(PeppolDir::CREDIT_NOTE));     // credit notes?
}
```

`lookup()` accepts `2022081721`, `SK2022081721` and `0245:2022081721`.

## Features

| Feature | API |
| --- | --- |
| Live lookup by DIČ, IČ DPH or Peppol ID | `lookup()`, `check()` |
| Lookup by company name (Directory + live verification of candidates) | `search()`, `searchByName()` |
| Offline checksum check (number divisible by 11) | `TaxId::isValid()`, enforced by `lookup()` |
| Concurrent bulk check (Fibers + curl_multi), per-item errors | `lookupMany()` |
| Optional cache (in-memory, file, any PSR-16) | `new PeppolDir(cache: ...)` |
| Retries with exponential backoff, built-in Directory rate limit (2 req/s) | `retries`, `retryDelayMs`, `directoryRateLimit` |
| Service health probe | `health()` |
| Provider catalogue with observed capabilities and staleness flag | `providers()` |
| Command line (text, JSON, CSV) | `bin/peppol-dir` |

```bash
bin/peppol-dir dic 2022081721
bin/peppol-dir name "Penta Hospitals" --limit=5
bin/peppol-dir bulk customers.txt --format=csv
bin/peppol-dir health
```

Exit code: `0` accepts invoices, `1` does not / not found / invalid, `2` usage error or service outage.

## Reading the result

| Field | Meaning |
| --- | --- |
| `registration` | `registered` (SML record found), `not_registered` (two independent resolvers confirmed there is none), `unknown` (unconfirmed, retry) |
| `smpStatus` | `available`, `not_found` (HTTP 404), `unavailable`, `not_checked` |
| `acceptsInvoice` | `true` if the Peppol BIS Billing 3.0 invoice is published, `false` if not, `null` if the SMP could not be read |
| `documents` | every published document type with a readable `label` |
| `accessPoints` | active AS4 endpoints (`url`, `host`, `provider` from the endpoint certificate, ...) |
| `directory` | names from the Peppol Directory (optional, may be incomplete) |
| `issues` | partial failures such as `directory_unavailable` |

`not_registered` only means the subject is not in Peppol. A company can exist and be a VAT payer without being registered.
A result is informative and not a guarantee of delivery. Full reference: [docs/vysledok.md](docs/vysledok.md) (Slovak) and the
JSON Schema [docs/lookup-result.schema.json](docs/lookup-result.schema.json).

## Examples and tests

Eight runnable examples live in [`examples/`](examples/) and also run as a test. The library is meant to run against live
services, so the primary test is online. Offline tests only validate the parser and logic.

```bash
composer test:online     # primary: live Peppol services
composer test:examples   # run all examples live
composer test            # offline validation (synthetic + recorded real responses)
```

## Security

HTTPS on port 443 only, public IPv4 addresses only (pinned), no automatic redirects, bounded body size and time, XXE-safe XML
parsing. The library does not verify SMP signatures or AS4 certificate trust and does not deliver documents. See
[SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE)
