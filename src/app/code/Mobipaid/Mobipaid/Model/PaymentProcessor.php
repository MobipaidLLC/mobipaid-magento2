<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Model;

use Magento\Framework\DB\TransactionFactory;
use Magento\Framework\Notification\NotifierInterface;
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
     * Payment status saved when Mobipaid confirms a payment for a cancelled order.
     */
    public const STATUS_PAID_AFTER_CANCEL = 'paid_after_cancel';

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
     * Adds messages to the admin notification inbox.
     *
     * @var NotifierInterface
     */
    private NotifierInterface $notifier;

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
     * @param NotifierInterface $notifier Admin notification inbox.
     * @return void
     */
    public function __construct(
        OrderRepositoryInterface $orderRepository,
        InvoiceService $invoiceService,
        TransactionFactory $transactionFactory,
        InvoiceSender $invoiceSender,
        OrderSender $orderSender,
        Core $helperCore,
        Logger $logger,
        NotifierInterface $notifier
    ) {
        $this->orderRepository = $orderRepository;
        $this->invoiceService = $invoiceService;
        $this->transactionFactory = $transactionFactory;
        $this->invoiceSender = $invoiceSender;
        $this->orderSender = $orderSender;
        $this->helperCore = $helperCore;
        $this->logger = $logger;
        $this->notifier = $notifier;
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
            $this->logger->warning(
                'Mobipaid webhook rejected for ' . $orderRef . ': currency does not match the order'
            );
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

        if ($order->isCanceled()) {
            return $this->applyPaymentAfterCancel($order, $result);
        }

        return $this->applySuccess($order, $result);
    }

    /**
     * Tell whether an order is already paid.
     *
     * An order is paid once Mobipaid accepted the payment (also after a cancellation),
     * it has an invoice, or it has moved on to processing or later.
     *
     * @param Order $order Order.
     * @return bool True when the order must not change again.
     */
    public function isPaid(Order $order): bool
    {
        $status = $order->getPayment()->getAdditionalInformation('mobipaid_status');

        return in_array($status, [AbstractMethod::PAYMENT_ACCEPTED, self::STATUS_PAID_AFTER_CANCEL], true)
            || $order->hasInvoices()
            || in_array(
                $order->getState(),
                [Order::STATE_PROCESSING, Order::STATE_COMPLETE, Order::STATE_CLOSED],
                true
            );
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
            $this->logger->error(
                'Mobipaid could not cancel order #' . $order->getIncrementId() . ': ' . $e->getMessage()
            );
            return self::RESULT_ERROR;
        }

        $this->logger->info('Mobipaid webhook processed for order #' . $order->getIncrementId() . ': payment failed');

        return self::RESULT_OK;
    }

    /**
     * Apply a successful payment result.
     *
     * The invoice, order, payment status and comment are saved in one transaction,
     * so after a failed save nothing is stored and Mobipaid's retry starts over.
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
            $invoice = $this->registerInvoice($order);
            $payment->setAdditionalInformation('mobipaid_status', AbstractMethod::PAYMENT_ACCEPTED);
            $payment->setAdditionalInformation('is_payment_processed', true);
            $order->addStatusHistoryComment(
                trim(__('Mobipaid payment successful (payment ID: %1).', $result['payment_id']) . ' '
                    . $this->helperCore->getComment($result))
            );
            $this->transactionFactory->create()
                ->addObject($invoice)
                ->addObject($order)
                ->save();
        } catch (\Exception $e) {
            $this->logger->error(
                'Mobipaid could not invoice order #' . $order->getIncrementId() . ': ' . $e->getMessage()
            );
            return self::RESULT_ERROR;
        }

        $this->sendEmails($order, $invoice);
        $this->logger->info(
            'Mobipaid webhook processed for order #' . $order->getIncrementId() . ': payment successful'
        );

        return self::RESULT_OK;
    }

    /**
     * Record a payment that Mobipaid confirmed after the order was cancelled.
     *
     * A cancelled order cannot be invoiced, so the payment is saved on the order
     * and the admin is told to refund it or reinstate the sale; answered with 200.
     *
     * @param Order $order Cancelled order.
     * @param array $result Normalised result.
     * @return int HTTP status: 200 or 500.
     */
    private function applyPaymentAfterCancel(Order $order, array $result): int
    {
        $orderId = (string)$order->getIncrementId();
        $payment = $order->getPayment();
        $payment->setAdditionalInformation('mobipaid_payment_id', $result['payment_id']);
        $payment->setAdditionalInformation('mobipaid_amount', (string)$result['amount']);
        $payment->setAdditionalInformation('mobipaid_currency', $result['currency']);
        $payment->setAdditionalInformation('mobipaid_result', $result['status']);
        $payment->setAdditionalInformation('mobipaid_status', self::STATUS_PAID_AFTER_CANCEL);

        $message = (string)__(
            'Mobipaid received a payment (payment ID: %1) after order #%2 was cancelled. '
                . 'Refund it in your Mobipaid account, or create a new order for the customer.',
            $result['payment_id'],
            $orderId
        );

        try {
            $order->addStatusHistoryComment($message);
            $this->orderRepository->save($order);
        } catch (\Exception $e) {
            $this->logger->error(
                'Mobipaid could not save the late payment of order #' . $orderId . ': ' . $e->getMessage()
            );
            return self::RESULT_ERROR;
        }

        $this->logger->error(
            'Mobipaid payment ' . $result['payment_id'] . ' received after order #' . $orderId . ' was cancelled'
        );
        $this->notifier->addMajor((string)__('Mobipaid payment for cancelled order #%1', $orderId), $message);

        return self::RESULT_OK;
    }

    /**
     * Prepare the invoice of a paid order; the caller saves it.
     *
     * The invoice is captured online, which records the Mobipaid
     * transaction through the payment method's capture().
     *
     * @param Order $order Order.
     * @return Invoice Registered invoice, not saved yet.
     */
    private function registerInvoice(Order $order): Invoice
    {
        $invoice = $this->invoiceService->prepareInvoice($order);
        $invoice->setRequestedCaptureCase(Invoice::CAPTURE_ONLINE);
        $invoice->register();
        $order->setCustomerNoteNotify(false);
        $order->setIsInProcess(true);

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
