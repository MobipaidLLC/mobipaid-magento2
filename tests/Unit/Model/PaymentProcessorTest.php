<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit\Model;

use Magento\Framework\DB\TransactionFactory;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\InvoiceSender;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Service\InvoiceService;
use Mobipaid\Mobipaid\Model\PaymentProcessor;
use Mobipaid\Mobipaid\Test\Doubles\FakeOrderRepository;
use Mobipaid\Mobipaid\Test\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PaymentProcessorTest extends TestCase
{
 private function paymentResult(array $overrides = []): array
 {
  return $overrides + [
   'status' => 'ACK',
   'payment_id' => 'PAY-1',
   'transaction_id' => 'TRX-1',
   'currency' => 'ZAR',
   'amount' => '100.00',
   'result_code' => '000.100.110',
   'message' => '',
  ];
 }

 public function test_successful_payment_invoices_the_order_once(): void
 {
  $repository = new FakeOrderRepository();
  $transactions = new TransactionFactory();
  $orderSender = $this->createMock(OrderSender::class);
  $invoiceSender = $this->createMock(InvoiceSender::class);
  $orderSender->expects($this->once())->method('send');
  $invoiceSender->expects($this->once())->method('send')->with($this->isInstanceOf(Invoice::class));
  $processor = new PaymentProcessor($repository, new InvoiceService(), $transactions, $invoiceSender, $orderSender, $this->core(), $this->logger(), $this->notifier);
  $order = $this->order();

  $this->assertSame(200, $processor->apply($order, $this->paymentResult(['message' => 'Approved'])));

  $payment = $order->getPayment();
  $this->assertSame('payment_accepted', $payment->getAdditionalInformation('mobipaid_status'));
  $this->assertTrue($payment->getAdditionalInformation('is_payment_processed'));
  $this->assertSame('PAY-1', $payment->getAdditionalInformation('mobipaid_payment_id'));
  $this->assertSame('TRX-1', $payment->getAdditionalInformation('mobipaid_transaction_id'));
  $this->assertSame('100.00', $payment->getAdditionalInformation('mobipaid_amount'));
  $this->assertSame(['Mobipaid payment successful (payment ID: PAY-1). Message : Approved.'], $order->comments);
  $this->assertSame([], $repository->saved, 'The order is saved once, together with its invoice.');
  $this->assertTrue($order->getIsInProcess());
  $this->assertFalse($order->getCustomerNoteNotify());

  $transaction = $transactions->created[0];
  $this->assertTrue($transaction->saved);
  $this->assertTrue($transaction->objects[0]->registered);
  $this->assertSame(Invoice::CAPTURE_ONLINE, $transaction->objects[0]->getRequestedCaptureCase());
  $this->assertSame($order, $transaction->objects[1]);

  $this->assertSame(200, $processor->apply($order, $this->paymentResult()));
  $this->assertCount(1, $transactions->created);
  $this->assertStringContainsString('order is already paid', $this->logLines());
 }

 public function test_order_email_is_not_sent_twice_and_bad_transaction_ids_are_dropped(): void
 {
  $orderSender = $this->createMock(OrderSender::class);
  $orderSender->expects($this->never())->method('send');
  $processor = new PaymentProcessor(new FakeOrderRepository(), new InvoiceService(), new TransactionFactory(), new InvoiceSender(), $orderSender, $this->core(), $this->logger(), $this->notifier);
  $order = $this->order(['email_sent' => 1]);

  $this->assertSame(200, $processor->apply($order, $this->paymentResult(['transaction_id' => '<x>'])));
  $this->assertNull($order->getPayment()->getAdditionalInformation('mobipaid_transaction_id'));
 }

 public function test_email_errors_do_not_fail_the_webhook(): void
 {
  $orderSender = $this->createStub(OrderSender::class);
  $orderSender->method('send')->willThrowException(new \Exception('SMTP down'));
  $processor = new PaymentProcessor(new FakeOrderRepository(), new InvoiceService(), new TransactionFactory(), new InvoiceSender(), $orderSender, $this->core(), $this->logger(), $this->notifier);

  $this->assertSame(200, $processor->apply($this->order(), $this->paymentResult()));
  $this->assertStringContainsString('error: Mobipaid could not send emails for order #000000001: SMTP down', $this->logLines());
 }

 public function test_save_errors_return_500_so_mobipaid_retries(): void
 {
  $transactions = new TransactionFactory();
  $transactions->saveError = new \Exception('Deadlock');
  $orderSender = $this->createMock(OrderSender::class);
  $orderSender->expects($this->never())->method('send');
  $processor = new PaymentProcessor(new FakeOrderRepository(), new InvoiceService(), $transactions, new InvoiceSender(), $orderSender, $this->core(), $this->logger(), $this->notifier);

  $this->assertSame(500, $processor->apply($this->order(), $this->paymentResult()));
  $this->assertStringContainsString('could not invoice order #000000001: Deadlock', $this->logLines());
 }

 public function test_invoice_status_and_comment_are_saved_in_one_transaction(): void
 {
  $order = $this->order();
  $transactions = new TransactionFactory();
  $atSave = [];
  $transactions->onSave = static function () use ($order, &$atSave): void {
   $atSave = [$order->getPayment()->getAdditionalInformation('mobipaid_status'), $order->comments];
  };
  $processor = new PaymentProcessor(new FakeOrderRepository(), new InvoiceService(), $transactions, new InvoiceSender(), new OrderSender(), $this->core(), $this->logger(), $this->notifier);

  $this->assertSame(200, $processor->apply($order, $this->paymentResult()));
  $this->assertSame(['payment_accepted', ['Mobipaid payment successful (payment ID: PAY-1).']], $atSave);
 }

 #[DataProvider('mismatches')]
 public function test_results_that_do_not_match_the_order_are_rejected(array $result, string $log): void
 {
  $order = $this->order();

  $this->assertSame(422, $this->processor()->apply($order, $this->paymentResult($result)));
  $this->assertNull($order->getPayment()->getAdditionalInformation('mobipaid_status'));
  $this->assertStringContainsString($log, $this->logLines());
 }

 public static function mismatches(): array
 {
  return [
   'currency' => [['currency' => 'USD'], 'currency does not match'],
   'amount' => [['amount' => '1.00'], 'amount does not match'],
   'missing amount' => [['amount' => ''], 'amount does not match'],
   'payment id' => [['payment_id' => '../x'], 'missing or malformed payment ID'],
  ];
 }

 public function test_failed_payment_cancels_the_order(): void
 {
  $repository = new FakeOrderRepository();
  $order = $this->order();

  $this->assertSame(200, $this->processor($repository)->apply($order, $this->paymentResult(['status' => 'NOK', 'message' => 'Declined'])));

  $payment = $order->getPayment();
  $this->assertSame(Order::STATE_CANCELED, $order->getState());
  $this->assertSame('canceled', $payment->getAdditionalInformation('mobipaid_status'));
  $this->assertSame('Declined', $payment->getAdditionalInformation('failed_reason_code'));
  $this->assertTrue($payment->getAdditionalInformation('is_payment_processed'));
  $this->assertSame(['Mobipaid payment failed. Message : Declined.'], $order->comments);
  $this->assertSame([$order], $repository->saved);
 }

 public function test_failed_payment_leaves_orders_that_cannot_be_cancelled(): void
 {
  $repository = new FakeOrderRepository();
  $order = $this->order(['can_cancel' => false]);

  $this->assertSame(200, $this->processor($repository)->apply($order, $this->paymentResult(['status' => 'NOK'])));
  $this->assertSame(Order::STATE_PENDING_PAYMENT, $order->getState());
  $this->assertNull($order->getPayment()->getAdditionalInformation('failed_reason_code'));
  $this->assertSame([], $repository->saved);
 }

 public function test_cancel_errors_return_500(): void
 {
  $order = $this->order();
  $order->cancelError = new \Exception('Locked');

  $this->assertSame(500, $this->processor()->apply($order, $this->paymentResult(['status' => 'NOK'])));
  $this->assertStringContainsString('could not cancel order #000000001: Locked', $this->logLines());
 }

 public function test_payment_for_a_cancelled_order_is_recorded_and_reported(): void
 {
  $repository = new FakeOrderRepository();
  $order = $this->order(['state' => Order::STATE_CANCELED], ['mobipaid_status' => 'canceled']);

  $this->assertSame(200, $this->processor($repository)->apply($order, $this->paymentResult()));

  $payment = $order->getPayment();
  $message = 'Mobipaid received a payment (payment ID: PAY-1) after order #000000001 was cancelled. '
   . 'Refund it in your Mobipaid account, or create a new order for the customer.';
  $this->assertSame('paid_after_cancel', $payment->getAdditionalInformation('mobipaid_status'));
  $this->assertSame('PAY-1', $payment->getAdditionalInformation('mobipaid_payment_id'));
  $this->assertSame('100.00', $payment->getAdditionalInformation('mobipaid_amount'));
  $this->assertSame('ZAR', $payment->getAdditionalInformation('mobipaid_currency'));
  $this->assertSame([$message], $order->comments);
  $this->assertSame([$order], $repository->saved);
  $this->assertSame([['Mobipaid payment for cancelled order #000000001', $message]], $this->notifier->major);
  $this->assertStringContainsString('error: Mobipaid payment PAY-1 received after order #000000001 was cancelled', $this->logLines());

  // A replayed webhook changes nothing.
  $this->assertSame(200, $this->processor($repository)->apply($order, $this->paymentResult()));
  $this->assertCount(1, $this->notifier->major);
 }

 public function test_late_payment_save_errors_return_500(): void
 {
  $repository = new FakeOrderRepository();
  $repository->saveError = new \Exception('Deadlock');

  $this->assertSame(500, $this->processor($repository)->apply($this->order(['state' => Order::STATE_CANCELED]), $this->paymentResult()));
  $this->assertSame([], $this->notifier->major);
  $this->assertStringContainsString('could not save the late payment of order #000000001: Deadlock', $this->logLines());
 }

 #[DataProvider('paidOrders')]
 public function test_is_paid(array $data, array $info, bool $expected): void
 {
  $this->assertSame($expected, $this->processor()->isPaid($this->order($data, $info)));
 }

 public static function paidOrders(): array
 {
  return [
   'pending' => [[], [], false],
   'accepted' => [[], ['mobipaid_status' => 'payment_accepted'], true],
   'invoiced' => [['has_invoices' => true], [], true],
   'processing' => [['state' => Order::STATE_PROCESSING], [], true],
   'complete' => [['state' => Order::STATE_COMPLETE], [], true],
   'closed' => [['state' => Order::STATE_CLOSED], [], true],
   'paid after cancel' => [['state' => Order::STATE_CANCELED], ['mobipaid_status' => 'paid_after_cancel'], true],
  ];
 }
}
