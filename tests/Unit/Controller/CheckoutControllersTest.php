<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit\Controller;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\DataObject;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item;
use Mobipaid\Mobipaid\Controller\Payment\Form;
use Mobipaid\Mobipaid\Controller\Payment\HandleCancel;
use Mobipaid\Mobipaid\Controller\Payment\HandleReturn;
use Mobipaid\Mobipaid\Controller\Payment\Index;
use Mobipaid\Mobipaid\Helper\Security;
use Mobipaid\Mobipaid\Test\Doubles\FakeCartRepository;
use Mobipaid\Mobipaid\Test\TestCase;

final class CheckoutControllersTest extends TestCase
{
 /** Payment method double that returns fixed settings. */
 private function method(string $accessKey = self::TEST_KEY): object
 {
  return new class($accessKey) {
   public function __construct(private string $key) {}

   public function getMobipaidSettings()
   {
    return ['access_key' => $this->key];
   }

   public function getShopName()
   {
    return 'Demo Shop';
   }
  };
 }

 private function payableOrder(array $data = [], array $info = []): Order
 {
  $order = $this->order($data + [
   'items' => [
    new Item(['name' => '<b>Shirt</b>', 'sku' => 'S-1', 'qty_ordered' => '2.0000', 'price_incl_tax' => '40.004']),
    new Item(['name' => 'Child', 'sku' => 'S-1-red', 'qty_ordered' => 2, 'price_incl_tax' => '40', 'parent_item' => new DataObject()]),
    new Item(['name' => 'Gift', 'sku' => 'G', 'qty_ordered' => 1, 'price_incl_tax' => '0']),
   ],
  ], $info);
  $order->getPayment()->setMethodInstance($this->method());

  return $order;
 }

 public function test_form_creates_the_payment_link_and_stores_it_in_the_session(): void
 {
  $order = $this->payableOrder();
  $core = $this->core(static fn() => [200, '{"result":"success","long_url":"https://pay.mobipaid.io/p/1"}']);
  $controller = $this->controller(Form::class, [], $order, ['core' => $core]);

  $redirect = $controller->execute();

  $this->assertSame('mobipaid/payment', $redirect->path);
  $reference = $order->getPayment()->getAdditionalInformation('mobipaid_reference');
  $this->assertSame(['trn_id' => $reference, '_secure' => true], $redirect->params);
  $this->assertMatchesRegularExpression('/^000000001\d+$/', $reference);
  $this->assertSame('https://pay.mobipaid.io/p/1', $this->env['session']->getData(Index::SESSION_PAYMENT_URL));
  $this->assertSame([$order], $this->env['orders']->saved);

  $request = json_decode($this->http->clients[0]->calls[0][2], true);
  $this->assertSame('ZAR', $request['currency']);
  $this->assertSame(100, $request['amount']);
  $this->assertSame('DB', $request['payment_type']);
  $this->assertSame([['name' => 'Shirt', 'sku' => 'S-1', 'qty' => 2, 'unit_price' => 40]], $request['cart_items']);
  $this->assertSame('https://shop.example/mobipaid/payment/handlecancel/orderId/000000001/trn_id/' . $reference . '/', $request['cancel_url']);
  $this->assertSame('https://shop.example/mobipaid/payment/handlereturn/orderId/000000001/', $request['return_url']);

  $this->assertTrue((bool)preg_match('#handlestatuscsrf/orderId/000000001/mp_token/([a-f0-9]{64})/$#', $request['response_url'], $m));
  $this->assertTrue($this->env['token']->verify($order, $m[1]));
  $this->assertStringNotContainsString($m[1], $this->logLines());
 }

 public function test_form_refuses_orders_that_cannot_start_a_payment(): void
 {
  $cases = [
   'no order' => null,
   'other method' => $this->order([], [], 'checkmo'),
   'paid' => $this->order(['state' => Order::STATE_PROCESSING]),
   'processed' => $this->order([], ['is_payment_processed' => true]),
  ];

  foreach ($cases as $name => $order) {
   $redirect = $this->controller(Form::class, [], $order)->execute();

   $this->assertSame('checkout/cart', $redirect->path, $name);
   $this->assertSame(['Error while Processing Request: please try again.'], $this->env['messages']->errors, $name);
  }
 }

 public function test_form_refuses_a_missing_access_key(): void
 {
  $order = $this->payableOrder();
  $order->getPayment()->setMethodInstance($this->method(''));

  $redirect = $this->controller(Form::class, [], $order)->execute();

  $this->assertSame('checkout/cart', $redirect->path);
  $this->assertStringContainsString('the access key is missing or malformed', $this->logLines());
 }

 public function test_form_refuses_failed_or_unsafe_payment_links(): void
 {
  foreach (['{"result":"failed"}', '{"result":"success","long_url":"javascript:alert(1)"}', 'oops'] as $body) {
   $order = $this->payableOrder();
   $controller = $this->controller(Form::class, [], $order, ['core' => $this->core(static fn() => [200, $body])]);

   $this->assertSame('checkout/cart', $controller->execute()->path, $body);
   $this->assertNull($this->env['session']->getData(Index::SESSION_PAYMENT_URL));
  }

  $this->assertStringContainsString('payment link not created for order #000000001', $this->logLines());
 }

 public function test_form_explains_an_unsupported_currency(): void
 {
  $body = '{"result":"failed","error_field":"currency","error_message":"Currency not supported"}';
  $controller = $this->controller(Form::class, [], $this->payableOrder(), ['core' => $this->core(static fn() => [422, $body])]);

  $this->assertSame('checkout/cart', $controller->execute()->path);
  $this->assertSame(['We are sorry, currency is not supported. Please contact us.'], $this->env['messages']->errors);
 }

 public function test_index_redirects_once_to_the_saved_payment_url(): void
 {
  $order = $this->order();
  $controller = $this->controller(Index::class, [], $order, ['session' => [Index::SESSION_PAYMENT_URL => 'https://pay.mobipaid.io/p/1']]);

  $this->assertInstanceOf(HttpGetActionInterface::class, $controller);
  $this->assertSame('https://pay.mobipaid.io/p/1', $controller->execute()->url);
  $this->assertSame('checkout/cart', $controller->execute()->path);
 }

 public function test_index_sends_processed_or_missing_orders_elsewhere(): void
 {
  $processed = $this->order([], ['is_payment_processed' => true]);
  $redirect = $this->controller(Index::class, [], $processed)->execute();
  $this->assertSame('mobipaid/payment/handlereturn', $redirect->path);
  $this->assertSame(['orderId' => '000000001', '_secure' => true], $redirect->params);

  $this->assertSame('checkout/cart', $this->controller(Index::class)->execute()->path);
  $this->assertSame('checkout/cart', $this->controller(Index::class, [], $this->order(['id' => null]))->execute()->path);

  $order = $this->order();
  $order->setPayment(null);
  $this->assertSame('checkout/cart', $this->controller(Index::class, [], $order)->execute()->path);
 }

 public function test_set_format_number(): void
 {
  $controller = $this->controller(Index::class);

  $this->assertSame('1234.50', $controller->setFormatNumber('1234,5'));
  $this->assertSame('0.00', $controller->setFormatNumber(null));
 }

 public function test_cancel_cancels_only_the_current_attempt_of_the_session_order(): void
 {
  $order = $this->order([], ['mobipaid_reference' => 'REF-1']);
  $quotes = new FakeCartRepository();

  $redirect = $this->controller(HandleCancel::class, ['orderId' => '000000001', 'trn_id' => 'REF-1'], $order, ['quotes' => $quotes])->execute();

  $this->assertSame('checkout/cart', $redirect->path);
  $this->assertSame(['You already cancel the payment'], $this->env['messages']->errors);
  $this->assertSame(Order::STATE_CANCELED, $order->getState());
  $this->assertSame(['The customer cancelled the Mobipaid payment.'], $order->comments);
  $this->assertSame('canceled', $order->getPayment()->getAdditionalInformation('mobipaid_status'));
 }

 public function test_cancel_refuses_foreign_or_stale_links(): void
 {
  $cases = [
   'other order' => [['orderId' => '000000002', 'trn_id' => 'REF-1'], ['mobipaid_reference' => 'REF-1']],
   'old attempt' => [['orderId' => '000000001', 'trn_id' => 'REF-0'], ['mobipaid_reference' => 'REF-1']],
   'no reference' => [['orderId' => '000000001', 'trn_id' => ''], []],
   'array param' => [['orderId' => '000000001', 'trn_id' => ['REF-1']], ['mobipaid_reference' => 'REF-1']],
   'array order' => [['orderId' => ['000000001'], 'trn_id' => 'REF-1'], ['mobipaid_reference' => 'REF-1']],
  ];

  foreach ($cases as $name => [$params, $info]) {
   $order = $this->order([], $info);
   $redirect = $this->controller(HandleCancel::class, $params, $order)->execute();

   $this->assertSame('checkout/cart', $redirect->path, $name);
   $this->assertSame(Order::STATE_PENDING_PAYMENT, $order->getState(), $name);
  }

  $this->controller(HandleCancel::class, ['orderId' => '000000001', 'trn_id' => 'REF-1'])->execute();
  $this->assertStringContainsString('warning: Mobipaid cancel link refused', $this->logLines());
 }

 public function test_cancel_never_cancels_a_paid_order(): void
 {
  $order = $this->order([], ['mobipaid_reference' => 'REF-1', 'mobipaid_status' => 'payment_accepted']);

  $redirect = $this->controller(HandleCancel::class, ['orderId' => '000000001', 'trn_id' => 'REF-1'], $order)->execute();

  $this->assertSame('mobipaid/payment/handlereturn', $redirect->path);
  $this->assertSame(Order::STATE_PENDING_PAYMENT, $order->getState());
 }

 public function test_return_after_a_paid_webhook_shows_the_success_page_and_closes_the_quote(): void
 {
  $order = $this->order([], ['mobipaid_status' => 'payment_accepted']);
  $quote = new DataObject(['is_active' => true]);
  $quotes = new FakeCartRepository([7 => $quote]);

  $redirect = $this->controller(HandleReturn::class, ['orderId' => '000000001'], $order, [
   'quotes' => $quotes,
   'session' => ['last_quote_id' => 7],
  ])->execute();

  $this->assertSame('checkout/onepage/success', $redirect->path);
  $this->assertFalse($quote->getIsActive());
  $this->assertSame('000000001', $quote->getReservedOrderId());
  $this->assertSame([$quote], $quotes->saved);
  $this->assertSame([], $this->env['messages']->warnings);
 }

 public function test_return_before_the_webhook_marks_the_payment_pending(): void
 {
  $order = $this->order();
  $order->getPayment()->setMethodInstance($this->method());

  $redirect = $this->controller(HandleReturn::class, ['orderId' => '000000001', 'transaction_id' => 'TRX-9'], $order)->execute();

  $payment = $order->getPayment();
  $this->assertSame('checkout/onepage/success', $redirect->path);
  $this->assertSame('pending', $payment->getAdditionalInformation('mobipaid_status'));
  $this->assertSame('TRX-9', $payment->getAdditionalInformation('mobipaid_transaction_id'));
  $this->assertSame([$order], $this->env['orders']->saved);
  $this->assertSame(['Your order on Demo Shop is in the process. Please back again after a minutes and check your order history'], $this->env['messages']->warnings);
 }

 public function test_return_keeps_a_status_set_by_the_webhook_and_ignores_bad_transaction_ids(): void
 {
  $order = $this->order([], ['mobipaid_status' => 'pending']);
  $order->getPayment()->setMethodInstance($this->method());

  $this->controller(HandleReturn::class, ['orderId' => '000000001', 'transaction_id' => '"><script>'], $order)->execute();

  $this->assertSame('pending', $order->getPayment()->getAdditionalInformation('mobipaid_status'));
  $this->assertNull($order->getPayment()->getAdditionalInformation('mobipaid_transaction_id'));
 }

 public function test_return_for_a_cancelled_payment_goes_to_the_cart(): void
 {
  foreach ([$this->order([], ['mobipaid_status' => 'canceled']), $this->order(['state' => Order::STATE_CANCELED])] as $order) {
   $redirect = $this->controller(HandleReturn::class, ['orderId' => '000000001'], $order)->execute();

   $this->assertSame('checkout/cart', $redirect->path);
   $this->assertSame(['order already canceled'], $this->env['messages']->errors);
  }
 }

 public function test_return_refuses_another_customers_order(): void
 {
  $redirect = $this->controller(HandleReturn::class, ['orderId' => '000000002'], $this->order())->execute();

  $this->assertSame('checkout/cart', $redirect->path);
  $this->assertStringContainsString('warning: Mobipaid return link refused', $this->logLines());
 }

 public function test_quote_errors_are_logged_and_missing_quotes_skipped(): void
 {
  $order = $this->order([], ['mobipaid_status' => 'payment_accepted']);

  $this->controller(HandleReturn::class, ['orderId' => '000000001'], $order, ['session' => ['last_quote_id' => 99]])->execute();
  $this->assertStringContainsString('error: Mobipaid could not close quote 99', $this->logLines());

  $quotes = new FakeCartRepository();
  $this->controller(HandleReturn::class, ['orderId' => '000000001'], $order, ['quotes' => $quotes])->execute();
  $this->assertSame([], $quotes->saved);
 }
}
