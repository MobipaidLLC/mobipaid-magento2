<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit\Model;

use Magento\Quote\Api\Data\CartInterface;
use Magento\Framework\Api\AttributeValueFactory;
use Magento\Framework\Api\ExtensionAttributesFactory;
use Magento\Framework\App\Config\FakeScopeConfig;
use Magento\Framework\DataObject;
use Magento\Framework\Encryption\FakeEncryptor;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Header;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Payment\Model\Method\Logger as PaymentLogger;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;
use Mobipaid\Mobipaid\Helper\Core;
use Mobipaid\Mobipaid\Model\Method\Flexible;
use Mobipaid\Mobipaid\Test\TestCase;

final class PaymentMethodTest extends TestCase
{
 private FakeScopeConfig $config;

 private function method(array $config = [], ?Core $core = null, string $locale = 'id_ID', string $host = 'shop.example'): Flexible
 {
  $this->config = new FakeScopeConfig($config + [
   'general/mobipaid_settings/payment_method_title' => 'Pay with Mobipaid',
   'general/mobipaid_settings/payment_method_description' => 'Cards and wallets',
   'general/mobipaid_settings/mobipaid_log' => '1',
   'general/mobipaid_settings/access_key' => (new FakeEncryptor())->encrypt(' ' . self::LIVE_KEY . ' '),
   'payment/mobipaid_flexible/order_status' => 'pending_payment',
   'payment/mobipaid_flexible/active' => '1',
  ]);
  $resolver = $this->createStub(ResolverInterface::class);
  $resolver->method('getLocale')->willReturn($locale);

  return new Flexible(
   new Context(),
   new Registry(),
   new ExtensionAttributesFactory(),
   new AttributeValueFactory(),
   new PaymentHelper(),
   $this->config,
   new PaymentLogger(),
   $this->logger(),
   $core ?? $this->core(),
   $this->createStub(StoreManagerInterface::class),
   new FakeEncryptor(),
   $resolver,
   new Header($host)
  );
 }

 public function test_settings_title_description_and_flags(): void
 {
  $method = $this->method();

  $this->assertSame('mobipaid_flexible', $method->getCode());
  $this->assertSame('FLEXIBLE', $method->getBrand());
  $this->assertSame('flexible.png', $method->getLogo());
  $this->assertSame('Pay with Mobipaid', $method->getTitle());
  $this->assertSame('Cards and wallets', $method->getPaymentMethodDescription());
  $this->assertTrue($method->getOrderPlaceRedirectUrl());
  $this->assertTrue($method->isMethodActive('mobipaid_flexible'));
  $this->assertFalse($method->isMethodActive('other'));
  $this->assertTrue($method->canRefundPartialPerInvoice());
  $this->assertInstanceOf(Core::class, $method->getHelperCore());
  $this->assertSame('ID', $method->getLangCode());
  $this->assertSame([
   'payment_method_title' => 'Pay with Mobipaid',
   'payment_method_description' => 'Cards and wallets',
   'mobipaid_log' => '1',
   'access_key' => self::LIVE_KEY,
  ], $method->getMobipaidSettings('zar'));
 }

 public function test_store_id_is_passed_to_config_and_missing_key_is_empty(): void
 {
  $method = $this->method(['general/mobipaid_settings/access_key' => null]);
  $method->setStore(3);

  $this->assertSame('', $method->getMobipaidGeneralSettings()['access_key']);
  $this->assertSame(3, end($this->config->calls)[2]);
  $method->getGeneralConfig('title', 5);
  $this->assertSame(['general/mobipaid_settings/title', 'store', 5], end($this->config->calls));
 }

 public function test_available_only_with_a_well_formed_access_key_of_the_quote_store(): void
 {
  $quote = $this->createStub(CartInterface::class);
  $quote->method('getStoreId')->willReturn(7);

  $this->assertTrue($this->method()->isAvailable($quote));
  $this->assertSame(['general/mobipaid_settings/access_key', 'store', 7], end($this->config->calls));
  $this->assertTrue($this->method()->isAvailable());
  $this->assertFalse($this->method(['general/mobipaid_settings/access_key' => null])->isAvailable($quote));
  $this->assertFalse($this->method(['general/mobipaid_settings/access_key' => (new FakeEncryptor())->encrypt("bad\nkey")])->isAvailable());
 }

 public function test_language_code_falls_back_to_en(): void
 {
  $this->assertSame('EN', $this->method([], null, '')->getLangCode());
 }

 public function test_shop_name_falls_back_to_the_host(): void
 {
  $this->assertSame('Demo', $this->method(['general/store_information/name' => 'Demo'])->getShopName());
  $this->assertSame('shop.example', $this->method()->getShopName());
 }

 public function test_initialize_sets_pending_payment_for_the_order_action(): void
 {
  $method = $this->method();
  $state = new DataObject();

  $this->assertSame($method, $method->initialize('order', $state));
  $this->assertSame(Order::STATE_PENDING_PAYMENT, $state->getState());
  $this->assertSame('pending_payment', $state->getStatus());
  $this->assertFalse($state->getIsNotified());

  $other = new DataObject();
  $method->initialize('authorize', $other);
  $this->assertSame([], $other->getData());
 }

 public function test_order_and_get_order(): void
 {
  $method = $this->method();
  $order = $this->order();
  $method->setInfoInstance($order->getPayment());

  $this->assertSame($order, $method->getOrder());
  $this->assertSame($method, $method->order($order->getPayment(), 10));
 }

 public function test_capture_records_the_transaction(): void
 {
  $method = $this->method();
  $payment = $this->order([], ['mobipaid_transaction_id' => 'TRX-1', 'mobipaid_payment_id' => 'PAY-1'])->getPayment();

  $this->assertSame($method, $method->capture($payment, 100));
  $this->assertSame('APPROVED', $payment->getStatus());
  $this->assertSame('TRX-1', $payment->getTransactionId());
  $this->assertSame(0, $payment->getIsTransactionClosed());

  $payment = $this->order([], ['mobipaid_payment_id' => 'PAY-1'])->getPayment();
  $method->capture($payment, 100);
  $this->assertSame('PAY-1', $payment->getTransactionId());
 }

 public function test_refund_sends_the_credit_memo_total_and_tracks_the_remainder(): void
 {
  $core = $this->core(static fn() => [200, '{"status":"refund","ref_number":"RF-1"}']);
  $method = $this->method([], $core);
  $order = $this->order([], ['mobipaid_payment_id' => 'PAY-1', 'mobipaid_amount' => '100.00', 'mobipaid_refunded_amount' => '30.00']);
  $payment = $order->getPayment();
  $payment->setCreditmemo(new DataObject(['grand_total' => '90.00']));

  $this->assertSame($method, $method->refund($payment, 5));

  $this->assertSame('https://live.mobipaid.io/v2/refunds/PAY-1', $this->http->clients[0]->calls[0][1]);
  $this->assertSame(['email' => 'buyer@example.com', 'amount' => 70], json_decode($this->http->clients[0]->calls[0][2], true));
  $this->assertSame('100.00', $payment->getAdditionalInformation('mobipaid_refunded_amount'));
  $this->assertSame('RF-1', $payment->getAdditionalInformation('mobipaid_ref_number'));
  $this->assertSame('RF-1', $payment->getTransactionId());
  $this->assertSame(1, $payment->getIsTransactionClosed());
  $this->assertSame(['Mobipaid refund successful: 70'], $order->comments);
  $this->assertStringNotContainsString('buyer@example.com', $this->logLines());

  try {
   $method->refund($payment, 5);
   $this->fail('Nothing is left to refund.');
  } catch (LocalizedException $e) {
   $this->assertSame('There is no amount left to refund for this Mobipaid payment.', $e->getMessage());
  }
  $this->assertCount(1, $this->http->clients);
 }

 public function test_refund_without_credit_memo_uses_the_order_total_and_a_unique_transaction_id(): void
 {
  $method = $this->method([], $this->core(static fn() => [200, '{"status":"refund","ref_number":"../x"}']));
  $payment = $this->order(['grand_total' => '50.00'], ['mobipaid_payment_id' => 'PAY-1'])->getPayment();

  $method->refund($payment, 50);

  $this->assertSame('50.00', $payment->getAdditionalInformation('mobipaid_refunded_amount'));
  $this->assertSame('', $payment->getAdditionalInformation('mobipaid_ref_number'));
  $this->assertStringStartsWith('PAY-1-refund-', $payment->getTransactionId());
 }

 public function test_refund_failures_throw(): void
 {
  $unknown = 'Mobipaid could not refund this payment: Unknown error from Mobipaid. Please try again or contact Mobipaid support.';
  $paid = ['mobipaid_payment_id' => 'PAY-1'];
  $cases = [
   'declined' => [static fn() => [400, '{"result":"failed","message":"<b>Too late</b>"}'], $paid, [], 'Mobipaid could not refund this payment: Too late', 'refund failed for order #000000001: Too late'],
   'error_message' => [static fn() => [400, '{"error_message":"Not settled"}'], $paid, [], 'Mobipaid could not refund this payment: Not settled', 'Not settled'],
   'network' => [static fn() => [500, ''], $paid, [], $unknown, 'Mobipaid API returned HTTP 500'],
   'no payment id' => [static fn() => [200, '{}'], [], [], 'No successful Mobipaid payment was found to refund for this order.', 'missing payment ID'],
   'no key' => [static fn() => [200, '{}'], $paid, ['general/mobipaid_settings/access_key' => null], 'The Mobipaid access key is not valid. Copy it again from the Mobipaid developer portal.', 'access key is missing or malformed'],
  ];

  foreach ($cases as $name => [$responder, $info, $config, $message, $log]) {
   $method = $this->method($config, $this->core($responder));
   $payment = $this->order([], $info)->getPayment();
   try {
    $method->refund($payment, 10);
    $this->fail($name);
   } catch (LocalizedException $e) {
    $this->assertSame($message, $e->getMessage(), $name);
   }
   $this->assertNull($payment->getAdditionalInformation('mobipaid_refunded_amount'), $name);
   $this->assertStringContainsString($log, $this->logLines(), $name);
  }
 }

 public function test_refund_of_zero_is_refused(): void
 {
  $this->expectException(LocalizedException::class);

  $this->method()->refund($this->order([], ['mobipaid_payment_id' => 'PAY-1'])->getPayment(), 0);
 }
}
