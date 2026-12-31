<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Controller\Payment;

use Magento\Framework\Controller\Result\Redirect;
use Magento\Sales\Model\Order;
use Mobipaid\Mobipaid\Helper\Security;

/**
 * Creates the Mobipaid payment link after the order is placed.
 *
 * Works only on the customer's own unpaid order from the checkout session,
 * and issues a new webhook token for every attempt.
 *
 * @since 1.0.0
 */
class Form extends Index
{
    /**
     * Shown when the Mobipaid POS link does not accept the order currency.
     */
    private const ERROR_CURRENCY = 'We are sorry, currency is not supported. Please contact us.';

    /**
     * Order states in which a payment may still be started.
     */
    private const PAYABLE_STATES = [Order::STATE_NEW, Order::STATE_PENDING_PAYMENT];

    /**
     * Create the payment link and continue to the payment page.
     *
     * The link URL is kept in the checkout session and opened by the index
     * action, so it never appears in a URL the customer can change.
     *
     * @return Redirect Redirect result.
     */
    public function execute()
    {
        $order = $this->getSessionOrder();
        if (null === $order || !$this->isPayable($order)) {
            return $this->redirectError(self::ERROR_PROCESSING);
        }

        $settings = $order->getPayment()->getMethodInstance()->getMobipaidSettings();
        $accessKey = (string)($settings['access_key'] ?? '');
        if (!Security::isValidAccessKey($accessKey)) {
            $this->logger->error('Mobipaid payment not started: the access key is missing or malformed');
            return $this->redirectError(self::ERROR_PROCESSING);
        }

        $reference = $order->getIncrementId() . time();
        $token = $this->webhookToken->issue($order, $reference);
        $this->orderRepository->save($order);

        $this->helperCore->accessKey = $accessKey;
        $response = $this->helperCore->getPaymentUrl($this->getPaymentParameters($order, $reference, $token));
        $paymentUrl = is_array($response) ? ($response['long_url'] ?? null) : null;

        if (!is_array($response) || 'success' !== ($response['result'] ?? null) || !Security::isHttpsUrl($paymentUrl)) {
            $this->logger->error('Mobipaid payment link not created for order #' . $order->getIncrementId(), [
                'response' => $response,
            ]);

            $isCurrencyError = is_array($response) && 'currency' === ($response['error_field'] ?? null);
            return $this->redirectError($isCurrencyError ? self::ERROR_CURRENCY : self::ERROR_PROCESSING);
        }

        $this->checkoutSession->setData(self::SESSION_PAYMENT_URL, $paymentUrl);

        return $this->redirectToPath('mobipaid/payment', ['trn_id' => $reference]);
    }

    /**
     * Tell whether a payment may be started for an order.
     *
     * The order must still wait for payment and must not have
     * received a payment result yet.
     *
     * @param Order $order Session order.
     * @return bool True when a payment link may be created.
     */
    private function isPayable(Order $order): bool
    {
        return in_array($order->getState(), self::PAYABLE_STATES, true)
            && !$order->getPayment()->getAdditionalInformation('is_payment_processed');
    }
}
