<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit\Controller;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Sales\Model\Order;
use Mobipaid\Mobipaid\Controller\Payment\HandleStatus;
use Mobipaid\Mobipaid\Controller\Payment\HandleStatusCsrf;
use Mobipaid\Mobipaid\Model\RateLimiter;
use Mobipaid\Mobipaid\Test\Doubles\FakeCache;
use Mobipaid\Mobipaid\Test\TestCase;

final class WebhookTest extends TestCase
{
 private Order $order;
 private string $token;

 protected function setUp(): void
 {
  parent::setUp();
  $this->order = $this->order();
  Order::$registry['000000001'] = $this->order;

  // Issue a token the same way the payment form does.
  $this->controller(HandleStatusCsrf::class);
  $this->token = $this->env['token']->issue($this->order, 'REF-1');
 }

 private function send(array $params = [], string $content = '', array $options = []): object
 {
  $params += ['orderId' => '000000001', 'mp_token' => $this->token];
  $controller = $this->controller(HandleStatusCsrf::class, $params, null, $options + ['content' => $content]);

  return $controller->execute();
 }

 private static function payload(array $overrides = []): string
 {
  return json_encode($overrides + [
   'result' => 'ACK',
   'payment_id' => 'PAY-1',
   'currency' => 'zar',
   'amount' => 100,
  ]);
 }

 public function test_csrf_check_is_replaced_by_the_token_check(): void
 {
  $controller = $this->controller(HandleStatusCsrf::class);
  $request = new Http();

  $this->assertInstanceOf(CsrfAwareActionInterface::class, $controller);
  $this->assertInstanceOf(HttpPostActionInterface::class, $controller);
  $this->assertInstanceOf(HandleStatus::class, $controller);
  $this->assertTrue($controller->validateForCsrf($request));
  $this->assertNull($controller->createCsrfValidationException($request));
 }

 public function test_valid_webhook_as_form_field_pays_the_order(): void
 {
  $result = $this->send(['response' => self::payload()]);

  $this->assertSame(200, $result->code);
  $this->assertSame('OK', $result->contents);
  $this->assertSame('text/plain', $result->headers['Content-Type']);
  $this->assertSame('payment_accepted', $this->order->getPayment()->getAdditionalInformation('mobipaid_status'));
 }

 public function test_valid_webhook_as_json_body_with_nested_response(): void
 {
  $payload = json_encode(['response' => json_encode([
   'status' => 'ack',
   'response' => ['id' => 'PAY-2', 'currency' => 'ZAR', 'amount' => '100.00'],
   'customParameters' => ['transaction_id' => 'TRX-2'],
   'result_code' => '000.100.110',
  ])]);

  $result = $this->send([], $payload);

  $payment = $this->order->getPayment();
  $this->assertSame(200, $result->code);
  $this->assertSame('PAY-2', $payment->getAdditionalInformation('mobipaid_payment_id'));
  $this->assertSame('TRX-2', $payment->getAdditionalInformation('mobipaid_transaction_id'));
  $this->assertSame('000.100.110', $payment->getAdditionalInformation('mobipaid_result_code'));
  $this->assertStringNotContainsString($this->token, $this->logLines());
 }

 public function test_body_that_is_the_result_object_itself(): void
 {
  $result = $this->send([], self::payload(['result' => 'NOK', 'result_description' => 'Declined', 'payment_id' => ['x']]));

  $this->assertSame(200, $result->code);
  $this->assertSame(Order::STATE_CANCELED, $this->order->getState());
  $this->assertSame('Declined', $this->order->getPayment()->getAdditionalInformation('failed_reason_code'));
 }

 public function test_mismatched_result_answers_422(): void
 {
  $result = $this->send(['response' => self::payload(['amount' => 1])]);

  $this->assertSame(422, $result->code);
  $this->assertSame('Not Processed', $result->contents);
 }

 public function test_invalid_token_is_refused_and_counted(): void
 {
  foreach ([str_repeat('a', 64), null, ['x']] as $token) {
   $result = $this->send(['mp_token' => $token, 'response' => self::payload()]);
   $this->assertSame(403, $result->code);
  }

  $this->assertNull($this->order->getPayment()->getAdditionalInformation('mobipaid_status'));
  $this->assertStringContainsString('warning: Mobipaid webhook rejected from 203.0.113.10: unknown order or invalid token', $this->logLines());
 }

 public function test_unknown_or_foreign_orders_are_refused(): void
 {
  Order::$registry['000000002'] = $this->order(['increment_id' => '000000002'], [], 'checkmo');

  foreach (['999', '000000002', "1' OR 1=1", ['1']] as $orderId) {
   $this->assertSame(403, $this->send(['orderId' => $orderId])->code);
  }
 }

 public function test_orders_without_a_110_token_are_refused_without_counting(): void
 {
  Order::$registry['000000003'] = $this->order(['increment_id' => '000000003']);

  $result = $this->send(['orderId' => '000000003', 'securePayment' => 'ABC']);

  $this->assertSame(403, $result->code);
  $this->assertSame([], $this->env['cache']->data);
  $this->assertStringContainsString('order #000000003: order has no 1.1.0 token', $this->logLines());
 }

 public function test_repeated_failures_are_rate_limited(): void
 {
  $cache = new FakeCache();
  $limiter = new RateLimiter($cache);
  for ($i = 0; $i < HandleStatus::MAX_FAILURES; $i++) {
   $limiter->recordFailure('webhook:203.0.113.10', HandleStatus::FAILURE_WINDOW);
  }

  $result = $this->send(['response' => self::payload()], '', ['cache' => $cache]);

  $this->assertSame(429, $result->code);
  $this->assertNotEmpty($cache->data);
  $this->assertNull($this->order->getPayment()->getAdditionalInformation('mobipaid_status'));
  $this->assertStringContainsString('too many failed attempts from 203.0.113.10', $this->logLines());
 }

 public function test_unknown_client_ip_still_gets_a_bucket(): void
 {
  $result = $this->send(['mp_token' => 'bad'], '', ['ip' => false]);

  $this->assertSame(403, $result->code);
  $this->assertStringContainsString('rejected from unknown:', $this->logLines());
 }

 public function test_large_bodies_are_refused(): void
 {
  $result = $this->send([], str_repeat('a', HandleStatus::MAX_BODY_BYTES + 1));

  $this->assertSame(413, $result->code);
 }

 public function test_invalid_json_answers_400(): void
 {
  foreach (['', 'not json', '"just a string"', json_encode(['response' => 'not json'])] as $content) {
   $this->assertSame(400, $this->send([], $content)->code, $content);
  }

  $this->assertStringContainsString('payload is not valid JSON', $this->logLines());
 }
}
