<div align="center">

  <h1>Mobipaid for Magento 2</h1>
  <p>
    Official Magento 2 payment module for Mobipaid!
  </p>

  <h4>
    <a href="https://mobipaid.com">View Demo</a>
    <span> · </span>
    <a href="https://github.com/MobipaidLLC/mobipaid-magento2#readme">Documentation</a>
    <span> · </span>
    <a href="https://github.com/MobipaidLLC/mobipaid-magento2/issues/">Report Bug</a>
    <span> · </span>
    <a href="https://github.com/MobipaidLLC/mobipaid-magento2/issues/">Request Feature</a>
  </h4>
</div>

<br />

<!-- About the Project -->

## 📝 About the Project

The **Mobipaid for Magento 2** module lets merchants accept card-not-present payments in their Magento store. Customers pay on Mobipaid's hosted payment page with credit/debit cards, Apple Pay, Google Pay, SEPA, Nedbank EFT and more, and the order is updated by a signed webhook.

<!-- Features -->

### 🌟 Features

- **Hosted Payment Page**: Redirects customers to a Mobipaid payment link created for each order.
- **Automatic Invoicing**: Paid orders are invoiced and moved to `Payment Accepted`; failed or cancelled payments cancel the order.
- **Refunds from the Admin**: Full refunds from the credit memo page via the Mobipaid API.
- **Signed Webhooks**: Per-order HMAC-SHA256 token, amount and currency checks, idempotent processing and rate limiting.
- **Sandbox & Live Environments**: Driven by the access key (`mp_test_` keys use the sandbox).
- **Safe Logging**: Optional log in `var/log/mobipaid_log.log` with access keys, tokens and card data redacted.

<!-- Getting Started -->

## 🚀 Getting Started

<!-- Prerequisites -->

### 🔧 Prerequisites

- **Magento Open Source / Adobe Commerce** (v2.4.6 – v2.4.9)
- **PHP** (v8.1+ required, as supported by your Magento version)
- **SSL Certificate** (HTTPS required for production mode)
- An active **Mobipaid Merchant Account** and **API Access Key** from the [Mobipaid Portal](https://merchant.mobipaid.com)

<!-- Installation -->

### 🏃 Installation

1. Copy `src/app/code/Mobipaid/Mobipaid` to `app/code/Mobipaid/Mobipaid` in your Magento root.
2. Run:

```bash
  bin/magento module:enable Mobipaid_Mobipaid
  bin/magento setup:upgrade
  bin/magento setup:di:compile
  bin/magento setup:static-content:deploy
  bin/magento cache:flush
```

3. Go to **Stores > Configuration > Sales > Mobipaid** and enter your access key.

<!-- Available Settings -->

### 📜 Available Settings

| Setting          | Description                                                                 |
| ---------------- | --------------------------------------------------------------------------- |
| `Title`          | Payment method title presented to customers during checkout.                |
| `Description`    | Payment method description displayed to customers during checkout.         |
| `Access Key`     | API access key issued by the Mobipaid Merchant Portal (stored encrypted).   |
| `Enable Logging` | Write payment and API details to `var/log/mobipaid_log.log`.                |
| `Active`         | Enable or disable Mobipaid on the checkout page (under Payment Methods).    |

<!-- Development -->

### 🧪 Development

```bash
  composer install
  composer test            # PHP unit tests
  composer test:coverage   # fails below 100%
  composer lint            # Magento coding standard
  npm run test:js          # JS tests (Node 22.8+)
```

See [tests/README.md](tests/README.md) for details.

<!-- Contributing -->

## 👋 Contributing

Contributions are welcome! Open an issue or a pull request on [GitHub](https://github.com/MobipaidLLC/mobipaid-magento2).

<!-- License -->

## ⚠️ License

This module is licensed under the [GNU General Public License v3.0](./LICENSE).

<!-- Contact -->

## 🤝 Contact

Mobipaid Team - [info@mobipaid.com](mailto:info@mobipaid.com)

Project Link: [https://github.com/MobipaidLLC/mobipaid-magento2](https://github.com/MobipaidLLC/mobipaid-magento2)

<!-- Acknowledgements -->

## 🎓 Acknowledgements

We extend our gratitude to the creators and maintainers of the outstanding tools and libraries that power this project:

- [Magento Open Source](https://business.adobe.com/products/magento/open-source.html) - For the eCommerce platform and module architecture.
- [Mage-OS](https://mage-os.org/) - For the community distribution and package mirror.
- [Mobipaid Engineering](https://mobipaid.com) - For payment infrastructure and API v2 services.
