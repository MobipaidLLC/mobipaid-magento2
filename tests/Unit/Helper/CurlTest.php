<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit\Helper;

use Magento\Framework\App\Helper\Context;
use Magento\Framework\HTTP\Client\CurlFactory;
use Mobipaid\Mobipaid\Helper\Curl;
use Mobipaid\Mobipaid\Test\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class CurlTest extends TestCase
{
 private const URL = 'https://test.mobipaid.io/v2/pos/generate-link';

 private function client(\Closure $responder): Curl
 {
  $this->http = new CurlFactory($responder);

  return new Curl(new Context(), $this->http, $this->logger());
 }

 public function test_post_sends_json_with_bearer_key_over_tls12_without_redirects(): void
 {
  $curl = $this->client(static fn() => [200, '{"result":"success"}']);

  $result = $curl->sendRequest(self::URL, ['amount' => 1.5, 'url' => 'https://a/b'], self::TEST_KEY, 'post');

  $this->assertSame(['result' => 'success'], $result);
  $client = $this->http->clients[0];
  $this->assertSame([['POST', self::URL, '{"amount":1.5,"url":"https://a/b"}']], $client->calls);
  $this->assertSame(Curl::TIMEOUT, $client->timeout);
  $this->assertSame('Bearer ' . self::TEST_KEY, $client->headers['Authorization']);
  $this->assertSame('application/json', $client->headers['Content-Type']);
  $this->assertFalse($client->options[CURLOPT_FOLLOWLOCATION]);
  $this->assertSame(0, $client->options[CURLOPT_MAXREDIRS]);
  $this->assertSame(CURLPROTO_HTTPS, $client->options[CURLOPT_PROTOCOLS]);
  $this->assertTrue($client->options[CURLOPT_SSL_VERIFYPEER]);
  $this->assertSame(2, $client->options[CURLOPT_SSL_VERIFYHOST]);
  $this->assertSame(CURL_SSLVERSION_TLSv1_2, $client->options[CURLOPT_SSLVERSION]);
  $this->assertSame(Curl::CONNECT_TIMEOUT, $client->options[CURLOPT_CONNECTTIMEOUT]);
  $this->assertStringNotContainsString('abcdefgh1234', $this->logLines());
 }

 public function test_request_returns_status_and_decoded_body(): void
 {
  $curl = $this->client(static fn() => [403, '{"message":"Your account has been suspended"}']);

  $this->assertSame(
   ['status' => 403, 'body' => ['message' => 'Your account has been suspended']],
   $curl->request('https://test.mobipaid.io/v2/pos', [], self::TEST_KEY)
  );

  $curl = $this->client(static fn() => [200, 'not json']);
  $this->assertSame(['status' => 200, 'body' => []], $curl->request('https://test.mobipaid.io/v2/pos', [], self::TEST_KEY));
 }

 public function test_request_reports_status_zero_when_blocked_or_unanswered(): void
 {
  $curl = $this->client(static function () {
   throw new \Exception('Connection refused');
  });

  $this->assertSame(['status' => 0, 'body' => []], $curl->request('https://evil.example/v2/pos', [], self::TEST_KEY));
  $this->assertSame(['status' => 0, 'body' => []], $curl->request('https://test.mobipaid.io/v2/pos', [], self::TEST_KEY, 'DELETE'));
  $this->assertSame(['status' => 0, 'body' => []], $curl->request('https://test.mobipaid.io/v2/pos', [], 'bad key'));
  $this->assertSame(['status' => 0, 'body' => []], $curl->request('https://test.mobipaid.io/v2/pos', [], self::TEST_KEY, 'PUT'));
  $this->assertCount(1, $this->http->clients, 'Only the valid PUT reached the network, once.');
 }

 public function test_put_sends_json_once_with_custom_request_method(): void
 {
  $curl = $this->client(static fn() => [200, '{"result":"success"}']);

  $this->assertSame(['result' => 'success'], $curl->sendRequest('https://test.mobipaid.io/v2/pos', ['currency' => ['ZAR']], self::TEST_KEY, 'put'));

  $client = $this->http->clients[0];
  $this->assertSame([['POST', 'https://test.mobipaid.io/v2/pos', '{"currency":["ZAR"]}']], $client->calls);
  $this->assertSame('PUT', $client->options[CURLOPT_CUSTOMREQUEST]);
  $this->assertFalse($client->options[CURLOPT_FOLLOWLOCATION]);
 }

 public function test_post_is_never_retried(): void
 {
  $curl = $this->client(static fn() => [503, '']);

  $this->assertFalse($curl->sendRequest(self::URL, [], self::TEST_KEY, 'POST'));
  $this->assertCount(1, $this->http->clients);
 }

 public function test_get_is_retried_on_network_errors_and_5xx(): void
 {
  $attempt = 0;
  $curl = $this->client(static function () use (&$attempt) {
   $attempt++;
   if (1 === $attempt) {
    throw new \Exception('Connection timed out');
   }
   return 2 === $attempt ? [502, 'bad gateway'] : [200, '{"ok":true}'];
  });

  $this->assertSame(['ok' => true], $curl->sendRequest('https://live.mobipaid.io/v2/payments/1', [], self::LIVE_KEY));
  $this->assertCount(3, $this->http->clients);
  $this->assertSame('GET', $this->http->clients[2]->calls[0][0]);
  $this->assertStringContainsString('error: Mobipaid API request failed: Connection timed out', $this->logLines());
 }

 public function test_get_gives_up_after_three_attempts(): void
 {
  $curl = $this->client(static fn() => [500, '']);

  $this->assertFalse($curl->sendRequest('https://live.mobipaid.io/v2/payments/1', [], self::LIVE_KEY, 'GET'));
  $this->assertCount(Curl::MAX_GET_ATTEMPTS, $this->http->clients);
 }

 public function test_client_error_bodies_are_returned_for_the_caller_to_read(): void
 {
  $curl = $this->client(static fn() => [422, '{"result":"failed","message":"Invalid amount"}']);

  $this->assertSame(['result' => 'failed', 'message' => 'Invalid amount'], $curl->sendRequest(self::URL, [], self::TEST_KEY, 'POST'));
 }

 public function test_unexpected_status_invalid_json_and_raw_body(): void
 {
  $this->assertFalse($this->client(static fn() => [302, '{}'])->sendRequest(self::URL, [], self::TEST_KEY, 'POST'));
  $this->assertStringContainsString('error: Mobipaid API returned HTTP 302', $this->logLines());

  $this->assertFalse($this->client(static fn() => [200, 'not json'])->sendRequest(self::URL, [], self::TEST_KEY, 'POST'));
  $this->assertSame('raw', $this->client(static fn() => [200, 'raw'])->sendRequest(self::URL, [], self::TEST_KEY, 'POST', false));
 }

 #[DataProvider('blockedRequests')]
 public function test_blocked_requests_are_never_sent(string $url, string $method, string $key, string $log): void
 {
  $curl = $this->client(static fn() => [200, '{}']);

  $this->assertFalse($curl->sendRequest($url, [], $key, $method));
  $this->assertSame([], $this->http->clients);
  $this->assertStringContainsString($log, $this->logLines());
 }

 public static function blockedRequests(): array
 {
  $urlLog = 'URL or method not allowed';

  return [
   'http' => ['http://test.mobipaid.io/v2', 'POST', self::TEST_KEY, $urlLog],
   'other host' => ['https://evil.example/v2', 'POST', self::TEST_KEY, $urlLog],
   'look-alike host' => ['https://test.mobipaid.io.evil.example/v2', 'POST', self::TEST_KEY, $urlLog],
   'port' => ['https://test.mobipaid.io:8443/v2', 'POST', self::TEST_KEY, $urlLog],
   'credentials' => ['https://user@test.mobipaid.io/v2', 'POST', self::TEST_KEY, $urlLog],
   'malformed' => ['https:///v2', 'POST', self::TEST_KEY, $urlLog],
   'delete' => [self::URL, 'DELETE', self::TEST_KEY, $urlLog],
   'bad key' => [self::URL, 'POST', "bad key\r\n", 'access key is missing or malformed'],
  ];
 }

 public function test_is_allowed_url(): void
 {
  $curl = $this->client(static fn() => [200, '{}']);

  $this->assertTrue($curl->isAllowedUrl('https://LIVE.mobipaid.io/v2/refunds/1'));
  $this->assertTrue($curl->isAllowedUrl('https://live.mobipaid.io?a=1'));
  $this->assertFalse($curl->isAllowedUrl('ftp://live.mobipaid.io/'));
  $this->assertFalse($curl->isAllowedUrl('https://live.mobipaid.io@evil.example/'));
  $this->assertFalse($curl->isAllowedUrl('https://evil.example\\@live.mobipaid.io/'));
  $this->assertFalse($curl->isAllowedUrl("https://live.mobipaid.io\n/v2"));
  $this->assertFalse($curl->isAllowedUrl('https://evil.example/https://live.mobipaid.io/'));
 }
}
