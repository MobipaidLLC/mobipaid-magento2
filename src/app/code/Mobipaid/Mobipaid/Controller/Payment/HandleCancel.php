<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Controller\Payment;

use Magento\Framework\Controller\Result\Redirect;
use Mobipaid\Mobipaid\Model\WebhookToken;

/**
 * Handles a customer who cancels on the Mobipaid payment page.
 *
 * Cancels only the customer's own order, only when the link carries the
 * reference of the current payment attempt, and never a paid order.
 *
 * @since 1.0.0
 */
class HandleCancel extends Index
{
    /**
     * Cancel the unpaid order and send the customer back to the cart.
     *
     * A link for another order or an old attempt is refused,
     * so it cannot be used to cancel orders by guessing IDs.
     *
     * @return Redirect Redirect result.
     */
    public function execute()
    {
        $order = $this->getRequestedSessionOrder();
        $reference = null === $order
            ? ''
            : (string)$order->getPayment()->getAdditionalInformation(WebhookToken::REFERENCE_KEY);
        $trnId = $this->getRequest()->getParam('trn_id');

        if (null === $order || '' === $reference || !is_string($trnId) || !hash_equals($reference, $trnId)) {
            $this->logger->warning('Mobipaid cancel link refused: order or reference does not match the session');
            return $this->redirectError(self::ERROR_PROCESSING);
        }

        if ($this->paymentProcessor->isPaid($order)) {
            return $this->redirectToPath('mobipaid/payment/handlereturn', ['orderId' => $order->getIncrementId()]);
        }

        $this->logger->info('Mobipaid payment cancelled by the customer for order #' . $order->getIncrementId());
        $this->paymentProcessor->cancel($order, (string)__('The customer cancelled the Mobipaid payment.'));

        return $this->redirectError('You already cancel the payment');
    }
}
