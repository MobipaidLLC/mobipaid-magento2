<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Controller\Payment;

use Magento\Framework\Controller\Result\Redirect;
use Magento\Payment\Model\InfoInterface;
use Mobipaid\Mobipaid\Helper\Security;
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
  * Only the customer's own order is shown; a late webhook leaves
  * the order pending and the customer gets a notice.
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
   $this->markPending($payment);
   $this->orderRepository->save($order);
   $this->messageManager->addWarningMessage(
    __('Your order on') . ' ' . $payment->getMethodInstance()->getShopName() . ' ' . __('is in the process.')
     . ' ' . __('Please back again after a minutes and check your order history')
   );
  }

  $this->deactivateQuote($order);

  return $this->redirectToPath('checkout/onepage/success');
 }

 /**
  * Mark a payment as waiting for its webhook.
  *
  * The transaction ID from the return URL is saved only when it
  * is well formed, and a status set by the webhook is never changed.
  *
  * @param InfoInterface $payment Order payment.
  * @return void
  */
 private function markPending(InfoInterface $payment): void
 {
  if (null === $payment->getAdditionalInformation('mobipaid_status')) {
   $payment->setAdditionalInformation('mobipaid_status', AbstractMethod::PENDING);
  }

  $transactionId = $this->getRequest()->getParam('transaction_id');
  if (Security::isValidPaymentId($transactionId)) {
   $payment->setAdditionalInformation('mobipaid_transaction_id', $transactionId);
  }
 }
}
