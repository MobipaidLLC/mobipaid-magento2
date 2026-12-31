<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit\Helper;

use Mobipaid\Mobipaid\Helper\Security;
use Mobipaid\Mobipaid\Test\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class SecurityTest extends TestCase
{
 public function test_webhook_token_is_hmac_sha256_of_order_currency_and_reference(): void
 {
  $token = Security::webhookToken('100000001', 'zar', 'REF1', 'secret');

  $this->assertSame(hash_hmac('sha256', '100000001|ZAR|REF1', 'secret'), $token);
  $this->assertNotSame($token, Security::webhookToken('100000002', 'ZAR', 'REF1', 'secret'));
  $this->assertNotSame($token, Security::webhookToken('100000001', 'ZAR', 'REF1', 'other'));
 }

 public function test_verify_webhook_token_needs_two_equal_well_formed_tokens(): void
 {
  $expected = Security::webhookToken('1', 'ZAR', 'R', 's');

  $this->assertTrue(Security::verifyWebhookToken($expected, $expected));
  $this->assertFalse(Security::verifyWebhookToken(strtoupper($expected), $expected));
  $this->assertFalse(Security::verifyWebhookToken(str_repeat('a', 64), $expected));
  $this->assertFalse(Security::verifyWebhookToken('', ''));
  $this->assertFalse(Security::verifyWebhookToken(['x'], $expected));
  $this->assertFalse(Security::verifyWebhookToken($expected, 'short'));
 }

 #[DataProvider('tokens')]
 public function test_is_well_formed_token(mixed $token, bool $expected): void
 {
  $this->assertSame($expected, Security::isWellFormedToken($token));
 }

 public static function tokens(): array
 {
  return [
   'sha256' => [str_repeat('ab', 32), true],
   'md5' => [str_repeat('a', 32), false],
   'upper' => [str_repeat('AB', 32), false],
   'newline' => [str_repeat('a', 64) . "\n", false],
   'int' => [123, false],
   'null' => [null, false],
  ];
 }

 public function test_generate_secret_is_random_hex(): void
 {
  $a = Security::generateSecret();

  $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $a);
  $this->assertNotSame($a, Security::generateSecret());
 }

 #[DataProvider('paymentIds')]
 public function test_is_valid_payment_id(mixed $id, bool $expected): void
 {
  $this->assertSame($expected, Security::isValidPaymentId($id));
 }

 public static function paymentIds(): array
 {
  return [
   'alnum' => ['pay_123-ABC.x', true],
   'int' => [42, true],
   'path traversal' => ['../refunds', false],
   'slash' => ['a/b', false],
   'empty' => ['', false],
   'too long' => [str_repeat('a', 129), false],
   'newline' => ["abc\n", false],
   'array' => [['a'], false],
  ];
 }

 #[DataProvider('incrementIds')]
 public function test_is_valid_increment_id(mixed $id, bool $expected): void
 {
  $this->assertSame($expected, Security::isValidIncrementId($id));
 }

 public static function incrementIds(): array
 {
  return [
   'default' => ['000000123', true],
   'prefixed' => ['WEB-2_100', true],
   'space' => ['1 2', false],
   'quote' => ["1'", false],
   'int' => [123, false],
   'too long' => [str_repeat('1', 51), false],
  ];
 }

 public function test_amounts_match_at_currency_precision(): void
 {
  $this->assertTrue(Security::amountsMatch('100.00', 100));
  $this->assertTrue(Security::amountsMatch(10.1 + 0.2, '10.30'));
  $this->assertFalse(Security::amountsMatch('100.01', '100'));
  $this->assertTrue(Security::amountsMatch('100.4', '100', 0));
  $this->assertTrue(Security::amountsMatch('7', '7.4', -2));
  $this->assertFalse(Security::amountsMatch('abc', '1'));
  $this->assertFalse(Security::amountsMatch('1', null));
 }

 public function test_access_key_format_and_mode(): void
 {
  $this->assertTrue(Security::isValidAccessKey(self::TEST_KEY));
  $this->assertFalse(Security::isValidAccessKey('short'));
  $this->assertFalse(Security::isValidAccessKey("mp_test_abc\r\nX-Evil: 1"));
  $this->assertFalse(Security::isValidAccessKey(null));
  $this->assertTrue(Security::isTestKey(self::TEST_KEY));
  $this->assertFalse(Security::isTestKey(self::LIVE_KEY));
 }

 #[DataProvider('urls')]
 public function test_is_https_url(mixed $url, bool $expected): void
 {
  $this->assertSame($expected, Security::isHttpsUrl($url));
 }

 public static function urls(): array
 {
  return [
   'https' => ['https://pay.mobipaid.io/p/abc', true],
   'uppercase scheme' => ['HTTPS://pay.mobipaid.io/', true],
   'http' => ['http://pay.mobipaid.io/', false],
   'javascript' => ['javascript:alert(1)', false],
   'protocol relative' => ['//evil.example/', false],
   'credentials' => ['https://user@evil.example/', false],
   'credentials that look like a port' => ['https://user:123@evil.example/', false],
   'backslash before the host' => ['https://evil.example\\@pay.mobipaid.io/', false],
   'port' => ['https://pay.mobipaid.io:8443/p/abc', true],
   'query only' => ['https://pay.mobipaid.io?id=1', true],
   'bad port' => ['https://pay.mobipaid.io:x/', false],
   'new line after the host' => ["https://pay.mobipaid.io\n", false],
   'malformed' => ['https://', false],
   'too long' => ['https://a.example/' . str_repeat('a', 2048), false],
   'not a string' => [['https://a.example'], false],
  ];
 }

 public function test_plain_text_strips_tags_and_control_characters(): void
 {
  $this->assertSame('Declined alert(1) by bank', Security::plainText("Declined <script>alert(1)</script>\n\tby bank"));
  $this->assertSame(255, mb_strlen(Security::plainText(str_repeat('é', 300))));
  $this->assertSame('', Security::plainText(['x']));
  $this->assertSame('12', Security::plainText(12));
 }

 public function test_redact_masks_sensitive_keys_at_any_depth(): void
 {
  $data = [
   'access_key' => self::LIVE_KEY,
   'Access-Key' => 'x',
   'accessKey' => 'y',
   'email' => 'a@b.c',
   'customer' => ['phone_number' => '123', 'name' => 'Ann'],
   'billing' => ['firstname' => 'Ann', 'last_name' => 'Lee', 'billing_address' => 'Main St 1', 'fax' => '021', 'city' => 'Durban'],
   'cvv' => '123',
   'amount' => 10.5,
   'mp_token' => 'abc',
   'securePayment' => 'ABC',
   'expiry' => '12/30',
   7 => 'kept',
  ];

  $this->assertSame([
   'access_key' => Security::REDACTED,
   'Access-Key' => Security::REDACTED,
   'accessKey' => Security::REDACTED,
   'email' => Security::REDACTED,
   'customer' => ['phone_number' => Security::REDACTED, 'name' => 'Ann'],
   'billing' => ['firstname' => Security::REDACTED, 'last_name' => Security::REDACTED, 'billing_address' => Security::REDACTED, 'fax' => Security::REDACTED, 'city' => 'Durban'],
   'cvv' => Security::REDACTED,
   'amount' => 10.5,
   'mp_token' => Security::REDACTED,
   'securePayment' => Security::REDACTED,
   'expiry' => Security::REDACTED,
   7 => 'kept',
  ], Security::redact($data));
 }

 public function test_api_message_reads_either_field_as_plain_text(): void
 {
  $this->assertSame('Too late', Security::apiMessage(['message' => ' <b>Too late</b> ', 'error_message' => 'x']));
  $this->assertSame('Refused', Security::apiMessage(['message' => '', 'error_message' => 'Refused']));
  $this->assertSame('', Security::apiMessage(['message' => ['x']]));
  $this->assertSame('', Security::apiMessage(false));
 }

 public function test_redact_decodes_json_and_objects(): void
 {
  $object = new \stdClass();
  $object->password = 'p';
  $object->ok = 1;

  $this->assertSame(['password' => Security::REDACTED, 'ok' => 1], Security::redact($object));
  $this->assertSame(['token' => Security::REDACTED], Security::redact('{"token":"t"}'));
  $this->assertSame([['secret' => Security::REDACTED]], Security::redact(' [{"secret":"s"}]'));
  $this->assertSame('{not json', Security::redact('{not json'));
  $this->assertNull(Security::redact(null));
  $this->assertSame(5, Security::redact(5));
 }

 public function test_redact_masks_card_numbers_keys_and_tokens_in_text(): void
 {
  $text = 'card 4111 1111 1111 1111 key ' . self::LIVE_KEY . ' Bearer abc.DEF-123 '
   . 'url https://shop.example/mobipaid/payment/handlestatuscsrf/orderId/1/mp_token/abcdef/ '
   . 'old ?securePayment=ABCDEF&x=1 order 000000123';

  $redacted = Security::redact($text);

  $this->assertStringContainsString('[PAN ****1111]', $redacted);
  $this->assertStringContainsString('mp_live_[REDACTED]', $redacted);
  $this->assertStringContainsString('Bearer [REDACTED]', $redacted);
  $this->assertStringContainsString('mp_token/[REDACTED]/', $redacted);
  $this->assertStringContainsString('securePayment=[REDACTED]&x=1', $redacted);
  $this->assertStringContainsString('order 000000123', $redacted);
  $this->assertStringNotContainsString('abcdefgh1234', $redacted);
  $this->assertSame('', Security::redact(''));
 }
}
