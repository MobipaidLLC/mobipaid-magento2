## 1.1.1 - 16 Dec 2026 - shop version compatible Magento 2.4.6 - 2.4.9

- record payments that arrive after an order was cancelled and notify the admin instead of failing
- hide Mobipaid at checkout until a valid access key is saved
- allow partial refunds from the credit memo
- show a clear message when the order currency is not supported
- check the access key and add missing store currencies to the POS link before saving
- fix paid orders missing their payment status and emails when the order update failed and mobipaid sent the webhook again
- fix the return page overwriting a payment result that arrived at the same moment
- show why a refund failed in the credit memo
- warn on the credit memo page that refund offline does not return money, with a link to refund through mobipaid
- redact names, addresses and fax numbers from logs

## 1.1.0 - 15 Dec 2026 - shop version compatible Magento 2.4.6 - 2.4.9

- update compatibility with magento 2.4.9 and php 8.5 (minimum magento 2.4.6, php 8.1)
- sign webhook tokens with HMAC-SHA256 per order and verify amount, currency and payment id
- add rate limiting and request size limit on webhook endpoint
- fix webhook accepting any request without a valid key
- fix cancel and return links working on other customers' orders
- fix api url fatal error in sandbox mode
- fix credit memo script loaded as css
- fix wrong country codes for some countries
- validate access key format on save
- redact access keys, tokens and card data from logs
- enforce TLS 1.2 and host allowlist for API requests
- escape admin order info and move inline scripts to x-magento-init
- remove zend and deprecated code
- add unit tests and phpcs checks

## 1.0.8 - 02 Sep 2023 - shop version compatible Magento CE 2.3.1 - 2.4.6

- update zend_http to laminas. now plugin can support up to Magento CE 2.4.6

## 1.0.7 - 02 Sep 2022 - shop version compatible Magento CE 2.3.1 - 2.4.5

- now plugin can support up to Magento CE 2.4.5

## 1.0.6 - 21 Jun 2022 - shop version compatible Magento CE 2.3.1 - 2.4.4

- fix button pay missing when do checkout on magento 2.4.4

## 1.0.5 - 13 Feb 2022 - shop version compatible Magento CE 2.3.1 - 2.4.3

- fix wrong order status for credit card

## 1.0.4 - 11 Aug 2021 - shop version compatible Magento CE 2.3.1 - 2.4.2

- make place order button disable when address still empty

## 1.0.3 - shop version compatible Magento CE 2.3.1 - 2.4.2

- fix issue when pay with virtual product.

## 1.0.0 - shop version compatible Magento CE 2.3.1

- initial plugin.
