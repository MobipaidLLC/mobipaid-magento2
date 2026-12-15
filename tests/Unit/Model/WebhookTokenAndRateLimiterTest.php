<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit\Model;

use Magento\Framework\Encryption\FakeEncryptor;
use Mobipaid\Mobipaid\Helper\Security;
use Mobipaid\Mobipaid\Model\RateLimiter;
use Mobipaid\Mobipaid\Model\WebhookToken;
use Mobipaid\Mobipaid\Test\Doubles\FakeCache;
use Mobipaid\Mobipaid\Test\TestCase;

final class WebhookTokenAndRateLimiterTest extends TestCase
{
 public function test_issue_stores_reference_and_encrypted_secret(): void
 {
  $encryptor = new FakeEncryptor();
  $service = new WebhookToken($encryptor);
  $order = $this->order();

  $token = $service->issue($order, 'REF-1');

  $payment = $order->getPayment();
  $this->assertSame('REF-1', $payment->getAdditionalInformation(WebhookToken::REFERENCE_KEY));
  $encrypted = $payment->getAdditionalInformation(WebhookToken::SECRET_KEY);
  $this->assertStringStartsWith('enc:', $encrypted);
  $secret = $encryptor->decrypt($encrypted);
  $this->assertSame(Security::webhookToken('000000001', 'ZAR', 'REF-1', $secret), $token);
  $this->assertTrue($service->verify($order, $token));
 }

 public function test_a_new_attempt_invalidates_the_old_token(): void
 {
  $service = new WebhookToken(new FakeEncryptor());
  $order = $this->order();

  $old = $service->issue($order, 'REF-1');
  $new = $service->issue($order, 'REF-2');

  $this->assertFalse($service->verify($order, $old));
  $this->assertTrue($service->verify($order, $new));
  $this->assertFalse($service->verify($order, null));
 }

 public function test_orders_without_a_secret_return_null(): void
 {
  $service = new WebhookToken(new FakeEncryptor());

  $this->assertNull($service->verify($this->order(), str_repeat('a', 64)));
  $this->assertNull($service->verify($this->order([], ['mobipaid_reference' => 'R']), str_repeat('a', 64)));
  $this->assertNull($service->verify($this->order([], ['mobipaid_reference' => 'R', 'mobipaid_secret_key' => 'corrupt']), str_repeat('a', 64)));
 }

 public function test_rate_limiter_counts_failures_per_bucket(): void
 {
  $cache = new FakeCache();
  $limiter = new RateLimiter($cache);

  $this->assertFalse($limiter->isLimited('webhook:1.2.3.4', 2));
  $limiter->recordFailure('webhook:1.2.3.4', 900);
  $this->assertFalse($limiter->isLimited('webhook:1.2.3.4', 2));
  $limiter->recordFailure('webhook:1.2.3.4', 900);
  $this->assertTrue($limiter->isLimited('webhook:1.2.3.4', 2));
  $this->assertFalse($limiter->isLimited('webhook:5.6.7.8', 2));

  $key = 'mobipaid_rl_' . hash('sha256', 'webhook:1.2.3.4');
  $this->assertSame('2', $cache->data[$key]);
  $this->assertSame(900, $cache->lifetimes[$key]);
 }
}
