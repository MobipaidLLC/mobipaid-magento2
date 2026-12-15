<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit\Helper;

use Mobipaid\Mobipaid\Helper\Core;
use Mobipaid\Mobipaid\Test\TestCase;

final class CoreTest extends TestCase
{
 public function test_api_url_follows_the_access_key_prefix(): void
 {
  $core = $this->core();

  $core->accessKey = self::LIVE_KEY;
  $this->assertSame(Core::API_LIVE_URL, $core->getApiUrl());

  $core->accessKey = self::TEST_KEY;
  $this->assertSame(Core::API_TEST_URL, $core->getApiUrl());

  $core->accessKey = self::LIVE_KEY;
  $core->isTestMode = true;
  $this->assertSame(Core::API_TEST_URL, $core->getApiUrl());
 }

 public function test_payment_url_posts_to_generate_link(): void
 {
  $core = $this->core(static fn() => [200, '{"result":"success","long_url":"https://pay.example/x"}']);
  $core->accessKey = self::TEST_KEY;

  $this->assertSame(['result' => 'success', 'long_url' => 'https://pay.example/x'], $core->getPaymentUrl(['amount' => 1]));
  $this->assertSame(['POST', 'https://test.mobipaid.io/v2/pos/generate-link', '{"amount":1}'], $this->http->clients[0]->calls[0]);
 }

 public function test_failed_and_raw_responses_become_false(): void
 {
  $core = $this->core(static fn() => [500, '']);
  $core->accessKey = self::TEST_KEY;

  $this->assertFalse($core->getPaymentUrl([]));
 }

 public function test_refund_posts_to_the_payment_and_validates_the_id(): void
 {
  $core = $this->core(static fn() => [200, '{"status":"refund"}']);
  $core->accessKey = self::LIVE_KEY;

  $this->assertSame(['status' => 'refund'], $core->doRefund('PAY-1', ['amount' => 5]));
  $this->assertSame('https://live.mobipaid.io/v2/refunds/PAY-1', $this->http->clients[0]->calls[0][1]);

  $this->assertFalse($core->doRefund('../pos/generate-link', ['amount' => 5]));
  $this->assertCount(1, $this->http->clients);
  $this->assertStringContainsString('error: Mobipaid refund blocked: payment ID is missing or malformed', $this->logLines());
 }

 public function test_country_codes_and_names(): void
 {
  $core = $this->core();

  $this->assertSame('ZA', $core->getCountryIso2('zaf'));
  $this->assertSame('HT', $core->getCountryIso2('HTI'));
  $this->assertSame('GY', $core->getCountryIso2('GUY'));
  $this->assertSame('', $core->getCountryIso2('XXX'));
  $this->assertSame('South Africa', $core->getCountryName('ZAF'));
  $this->assertSame('Indonesia', $core->getCountryName('id'));
  $this->assertSame('', $core->getCountryName('XXX'));
  $this->assertSame('', $core->getCountryName('1'));
 }

 public function test_comment_is_plain_text(): void
 {
  $core = $this->core();

  $this->assertSame('Message : Card declined. ', $core->getComment(['message' => '<b>Card declined</b>']));
  $this->assertSame('', $core->getComment([]));
 }

 public function test_shop_version_comes_from_product_metadata(): void
 {
  $this->assertSame('2.4.8-p3', $this->core()->getShopVersion());
 }
}
