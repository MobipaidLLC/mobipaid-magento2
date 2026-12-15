<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Model;

use Magento\Framework\DB\TransactionFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\InvoiceSender;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Service\InvoiceService;
use Mobipaid\Mobipaid\Helper\Core;
use Mobipaid\Mobipaid\Helper\Logger;
use Mobipaid\Mobipaid\Helper\Security;
use Mobipaid\Mobipaid\Model\Method\AbstractMethod;

/**
 * Applies an authenticated Mobipaid payment result to its order.
 *
 * Amount and currency must match the order, and a paid order is never changed
 * again, so repeated or replayed webhooks are safe.
 *
 * @since 1.1.0
 */
class PaymentProcessor
{
 /**
  * HTTP status for a processed or ignored result.
  */
 public const RESULT_OK = 200;

 /**
  * HTTP status for a result that does not match the order.
  */
 public const RESULT_MISMATCH = 422;

 /**
  * HTTP status for a result that could not be saved; Mobipaid retries it.
  */
 public const RESULT_ERROR = 500;

 /**
  * Payment status saved for a failed or cancelled payment.
  */
 public const STATUS_CANCELED = 'canceled';

 /**
  * Loads and saves orders.
  *
  * @var OrderRepositoryInterface
  */
 private OrderRepositoryInterface $orderRepository;

 /**
  * Prepares invoices for paid orders.
  *
  * @var InvoiceService
  */
 private InvoiceService $invoiceService;

 /**
  * Factory for database transactions.
  *
  * @var TransactionFactory
  */
 private TransactionFactory $transactionFactory;

 /**
  * Invoice email sender.
  *
  * @var InvoiceSender
  */
 private InvoiceSender $invoiceSender;

 /**
  * Order email sender.
  *
  * @var OrderSender
  */
 private OrderSender $orderSender;

 /**
  * Mobipaid helper.
  *
  * @var Core
  */
 private Core $helperCore;

 /**
  * Writes redacted messages to the Mobipaid log.
  *
  * @var Logger
  */
 private Logger $logger;

 /**
  * Create the processor.
  *
  * A new database transaction is created for every invoice,
  * so objects never carry over between webhooks.
  *
  * @param OrderRepositoryInterface $orderRepository Order repository.
  * @param InvoiceService $invoiceService Invoice service.
  * @param TransactionFactory $transactionFactory Factory for database transactions.
  * @param InvoiceSender $invoiceSender Invoice email sender.
  * @param OrderSender $orderSender Order email sender.
  * @param Core $helperCore Mobipaid helper.
  * @param Logger $logger Mobipaid logger.
  * @return void
  */
 public function __construct(
  OrderRepositoryInterface $orderRepository,
  InvoiceService $invoiceService,
  TransactionFactory $transactionFactory,
  InvoiceSender $invoiceSender,
  OrderSender $orderSender,
  Core $helperCore,
  Logger $logger
 ) {
  $this->orderRepository = $orderRepository;
  $this->invoiceService = $invoiceService;
  $this->transactionFactory = $transactionFactory;
  $this->invoiceSender = $invoiceSender;
  $this->orderSender = $orderSender;
  $this->helperCore = $helperCore;
  $this->logger = $logger;
 }

 /**
  * Apply a payment result to an order.
  *
  * The order must already be authenticated by its webhook token;
  * the returned HTTP status is sent back to Mobipaid.
  *
  * @param Order $order Order named in the webhook.
  * @param array $result Normalised result (status, payment_id, currency, amount, ...).
  * @return int HTTP status: 200, 422 or 500.
  */
 public function apply(Order $order, array $result): int
 {
  $orderRef = 'order #' . $order->getIncrementId();

  if (strtoupper((string)$order->getOrderCurrencyCode()) !== $result['currency']) {
   $this->logger->warning('Mobipaid webhook rejected for ' . $orderRef . ': currency does not match the order');
   return self::RESULT_MISMATCH;
  }

  if (!Security::amountsMatch($result['amount'], $order->getGrandTotal())) {
   $this->logger->warning('Mobipaid webhook rejected for ' . $orderRef . ': amount does not match the order');
   return self::RESULT_MISMATCH;
  }

  if ($this->isPaid($order)) {
   $this->logger->info('Mobipaid webhook ignored for ' . $orderRef . ': order is already paid');
   return self::RESULT_OK;
  }

  if ('ACK' !== $result['status']) {
   return $this->applyFailure($order, $result);
  }

  if (!Security::isValidPaymentId($result['payment_id'])) {
   $this->logger->warning('Mobipaid webhook rejected for ' . $orderRef . ': missing or malformed payment ID');
   return self::RESULT_MISMATCH;
  }

  return $this->applySuccess($order, $result);
 }

 /**
  * Tell whether an order is already paid.
  *
  * An order is paid once Mobipaid accepted the payment, it has an
  * invoice, or it has moved on to processing or later.
  *
  * @param Order $order Order.
  * @return bool True when the order must not change again.
  */
 public function isPaid(Order $order): bool
 {
  return AbstractMethod::PAYMENT_ACCEPTED === $order->getPayment()->getAdditionalInformation('mobipaid_status')
   || $order->hasInvoices()
   || in_array($order->getState(), [Order::STATE_PROCESSING, Order::STATE_COMPLETE, Order::STATE_CLOSED], true);
 }

 /**
  * Cancel an unpaid order.
  *
  * Used for failed payments and for customers who cancel on the
  * payment page; orders that cannot be cancelled are left alone.
  *
  * @param Order $order Order.
  * @param string $comment Order history comment.
  * @return bool True when the order was cancelled.
  */
 public function cancel(Order $order, string $comment): bool
 {
  if (!$order->canCancel()) {
   return false;
  }

  $order->getPayment()->setAdditionalInformation('mobipaid_status', self::STATUS_CANCELED);
  $order->cancel();
  $order->addStatusHistoryComment($comment);
  $this->orderRepository->save($order);

  return true;
 }

 /**
  * Apply a failed payment result.
  *
  * The order is cancelled when it still can be; a cancelled or
  * closed order is left as it is.
  *
  * @param Order $order Order.
  * @param array $result Normalised result.
  * @return int HTTP status: 200 or 500.
  */
 private function applyFailure(Order $order, array $result): int
 {
  $payment = $order->getPayment();
  $payment->setAdditionalInformation('is_payment_processed', true);
  $payment->setAdditionalInformation('mobipaid_result', $result['status']);

  if ('' !== $result['message']) {
   $payment->setAdditionalInformation('failed_reason_code', $result['message']);
  }

  try {
   $comment = trim(__('Mobipaid payment failed.') . ' ' . $this->helperCore->getComment($result));
   $this->cancel($order, $comment);
  } catch (\Exception $e) {
   $this->logger->error('Mobipaid could not cancel order #' . $order->getIncrementId() . ': ' . $e->getMessage());
   return self::RESULT_ERROR;
  }

  $this->logger->info('Mobipaid webhook processed for order #' . $order->getIncrementId() . ': payment failed');

  return self::RESULT_OK;
 }

 /**
  * Apply a successful payment result.
  *
  * The invoice is created first and the payment marked as accepted after,
  * so a failed save is retried by Mobipaid instead of being skipped.
  *
  * @param Order $order Order.
  * @param array $result Normalised result.
  * @return int HTTP status: 200 or 500.
  */
 private function applySuccess(Order $order, array $result): int
 {
  $payment = $order->getPayment();
  $payment->setAdditionalInformation('mobipaid_payment_id', $result['payment_id']);
  $payment->setAdditionalInformation('mobipaid_amount', (string)$result['amount']);
  $payment->setAdditionalInformation('mobipaid_currency', $result['currency']);
  $payment->setAdditionalInformation('mobipaid_result', $result['status']);
  $payment->setAdditionalInformation('mobipaid_result_code', $result['result_code']);

  if (Security::isValidPaymentId($result['transaction_id'])) {
   $payment->setAdditionalInformation('mobipaid_transaction_id', $result['transaction_id']);
  }

  try {
   $invoice = $this->createInvoice($order);
   $payment->setAdditionalInformation('mobipaid_status', AbstractMethod::PAYMENT_ACCEPTED);
   $payment->setAdditionalInformation('is_payment_processed', true);
   $order->addStatusHistoryComment(
    trim(__('Mobipaid payment successful (payment ID: %1).', $result['payment_id']) . ' '
     . $this->helperCore->getComment($result))
   );
   $this->orderRepository->save($order);
  } catch (\Exception $e) {
   $this->logger->error('Mobipaid could not invoice order #' . $order->getIncrementId() . ': ' . $e->getMessage());
   return self::RESULT_ERROR;
  }

  $this->sendEmails($order, $invoice);
  $this->logger->info('Mobipaid webhook processed for order #' . $order->getIncrementId() . ': payment successful');

  return self::RESULT_OK;
 }

 /**
  * Create and save the invoice of a paid order.
  *
  * The invoice is captured online, which records the Mobipaid
  * transaction through the payment method's capture().
  *
  * @param Order $order Order.
  * @return Invoice Saved invoice.
  */
 private function createInvoice(Order $order): Invoice
 {
  $invoice = $this->invoiceService->prepareInvoice($order);
  $invoice->setRequestedCaptureCase(Invoice::CAPTURE_ONLINE);
  $invoice->register();
  $order->setCustomerNoteNotify(false);
  $order->setIsInProcess(true);

  $this->transactionFactory->create()
   ->addObject($invoice)
   ->addObject($order)
   ->save();

  return $invoice;
 }

 /**
  * Send the order and invoice emails.
  *
  * Mail errors are logged and do not fail the webhook,
  * because the payment itself is already saved.
  *
  * @param Order $order Order.
  * @param Invoice $invoice Invoice.
  * @return void
  */
 private function sendEmails(Order $order, Invoice $invoice): void
 {
  try {
   if (!$order->getEmailSent()) {
    $this->orderSender->send($order);
   }
   $this->invoiceSender->send($invoice);
  } catch (\Exception $e) {
   $this->logger->error(
    'Mobipaid could not send emails for order #' . $order->getIncrementId() . ': ' . $e->getMessage()
   );
  }
 }
}
