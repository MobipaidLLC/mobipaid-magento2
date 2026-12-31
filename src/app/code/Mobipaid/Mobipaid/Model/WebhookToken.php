<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Model;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Sales\Model\Order;
use Mobipaid\Mobipaid\Helper\Security;

/**
 * Issues and checks the token that authenticates payment webhooks.
 *
 * Each payment attempt gets a random secret, stored encrypted on the order payment;
 * the token in the response URL is an HMAC-SHA256 of the order, currency and reference.
 *
 * @since 1.1.0
 */
class WebhookToken
{
    /**
     * Payment additional information key of the Mobipaid reference.
     */
    public const REFERENCE_KEY = 'mobipaid_reference';

    /**
     * Payment additional information key of the encrypted secret.
     */
    public const SECRET_KEY = 'mobipaid_secret_key';

    /**
     * Magento encryptor, keyed with the deployment crypt key.
     *
     * @var EncryptorInterface
     */
    private EncryptorInterface $encryptor;

    /**
     * Create the token service.
     *
     * Secrets are encrypted with Magento's crypt key, so a database
     * dump alone does not reveal them.
     *
     * @param EncryptorInterface $encryptor Magento encryptor.
     * @return void
     */
    public function __construct(EncryptorInterface $encryptor)
    {
        $this->encryptor = $encryptor;
    }

    /**
     * Start a payment attempt and get its webhook token.
     *
     * Stores the reference and a new encrypted secret on the order payment;
     * the caller saves the order before sending the payment request.
     *
     * @param Order $order Order being paid.
     * @param string $reference Mobipaid reference of this attempt.
     * @return string Webhook token for the response URL.
     */
    public function issue(Order $order, string $reference): string
    {
        $secret = Security::generateSecret();
        $payment = $order->getPayment();
        $payment->setAdditionalInformation(self::REFERENCE_KEY, $reference);
        $payment->setAdditionalInformation(self::SECRET_KEY, $this->encryptor->encrypt($secret));

        return Security::webhookToken(
            (string)$order->getIncrementId(),
            (string)$order->getOrderCurrencyCode(),
            $reference,
            $secret
        );
    }

    /**
     * Check the token of a webhook for an order.
     *
     * Returns null when the order has no secret (created before 1.1.0),
     * so the caller can reject it without counting a failed attempt.
     *
     * @param Order $order Order named in the webhook URL.
     * @param mixed $token Token received in the webhook URL.
     * @return bool|null True when valid, false when invalid, null without a secret.
     */
    public function verify(Order $order, mixed $token): ?bool
    {
        $payment = $order->getPayment();
        $reference = (string)$payment->getAdditionalInformation(self::REFERENCE_KEY);
        $encrypted = (string)$payment->getAdditionalInformation(self::SECRET_KEY);
        $secret = '' === $encrypted ? '' : (string)$this->encryptor->decrypt($encrypted);

        if ('' === $reference || '' === $secret) {
            return null;
        }

        $expected = Security::webhookToken(
            (string)$order->getIncrementId(),
            (string)$order->getOrderCurrencyCode(),
            $reference,
            $secret
        );

        return Security::verifyWebhookToken($token, $expected);
    }
}
