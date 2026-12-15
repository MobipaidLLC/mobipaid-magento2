# Tests

Unit tests for the module in `../src/app/code/Mobipaid/Mobipaid`. They run without Magento, a database or network access: `stubs/magento.php` holds small doubles for the Magento classes the module uses, and `Doubles/` holds in-memory repositories, cache, URL builder and logger.

| Folder / file                                   | What it covers                                                                      |
| ----------------------------------------------- | ----------------------------------------------------------------------------------- |
| `Unit/Helper/SecurityTest.php`                  | Webhook tokens, ID and key validation, amount comparison, URL checks, log redaction |
| `Unit/Helper/CurlTest.php`                      | API client: allowed hosts, TLS 1.2, no redirects, timeouts, GET-only retries        |
| `Unit/Helper/CoreTest.php`                      | API URLs, payment links, refunds, country codes, comments                           |
| `Unit/Helper/LoggerTest.php`                    | Logging switch, redaction, log handler                                              |
| `Unit/Model/WebhookTokenAndRateLimiterTest.php` | Per-order secret, token rotation, rate limiter                                      |
| `Unit/Model/PaymentProcessorTest.php`           | Invoicing, cancelling, idempotency, amount/currency checks, emails                  |
| `Unit/Model/PaymentMethodTest.php`              | Settings, capture, refunds                                                          |
| `Unit/Controller/CheckoutControllersTest.php`   | Payment form, redirect, cancel and return links                                     |
| `Unit/Controller/WebhookTest.php`               | Webhook authentication, payload parsing, size and rate limits                       |
| `Unit/ModuleTest.php`                           | Observers, data patch, config backend, config provider, blocks, registration        |
| `Unit/TemplateTest.php`                         | `.phtml` output escaping and `x-magento-init` scripts                               |
| `Unit/DocblockFormatTest.php`                   | One docblock format across the module PHP and JS source                             |
| `js/*.test.cjs`                                 | `view/**/web/js` scripts, loaded with fake AMD `define`/`require` (`js/amd.cjs`)    |

## Run

```bash
composer install
composer test                 # PHP unit tests
npm run test:js               # JavaScript tests (Node 22.8+, no npm install needed)
```

## Coverage (target: 100%)

```bash
composer test:coverage      # PHP: fails below 100% lines/methods
npm run test:js:coverage    # JS: fails below 100% lines/branches/functions
```

`composer test:coverage` runs `tests/run-coverage.php`, which needs no setup when PHP already has PCOV or Xdebug, or when Laravel Herd is installed (it loads Herd's bundled Xdebug for the running PHP version). Anywhere else, point it at an Xdebug binary:

```bash
MOBIPAID_XDEBUG="/path/to/xdebug.so" composer test:coverage
```

Reports are written to `coverage/php/` (HTML and Clover).
