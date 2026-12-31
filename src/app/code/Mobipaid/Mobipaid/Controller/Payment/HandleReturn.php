<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Controller\Payment;

use Magento\Framework\Controller\Result\Redirect;
use Mobipaid\Mobipaid\Model\Method\AbstractMethod;
use Mobipaid\Mobipaid\Model\PaymentProcessor;

/**
 * Handles the customer's return from the Mobipaid payment page.
 *
 * The payment status is never taken from this request: it only shows the
 * result the webhook saved, or a "still processing" notice.
 *
 * @since 1.0.0
 */
class HandleReturn extends Index
{
    /**
     * Show the success page, or the cart for a cancelled payment.
     *
     * Only the customer's own order is shown, and it is never saved here: that
     * could overwrite a webhook handled at the same moment.
     *
     * @return Redirect Redirect result.
     */
    public function execute()
    {
        $order = $this->getRequestedSessionOrder();
        if (null === $order) {
            $this->logger->warning('Mobipaid return link refused: order does not match the session');
            return $this->redirectError(self::ERROR_PROCESSING);
        }

        $payment = $order->getPayment();
        $status = $payment->getAdditionalInformation('mobipaid_status');

        if (PaymentProcessor::STATUS_CANCELED === $status || $order->isCanceled()) {
            $this->logger->info('Mobipaid return for order #' . $order->getIncrementId() . ': payment failed');
            return $this->redirectError('order already canceled');
        }

        if (AbstractMethod::PAYMENT_ACCEPTED !== $status) {
            $this->logger->info('Mobipaid return for order #' . $order->getIncrementId() . ': waiting for the webhook');
            $this->messageManager->addWarningMessage(
                __('Your order on') . ' ' . $payment->getMethodInstance()->getShopName()
                    . ' ' . __('is in the process.')
                    . ' ' . __('Please back again after a minutes and check your order history')
            );
        }

        $this->deactivateQuote($order);

        return $this->redirectToPath('checkout/onepage/success');
    }
}
