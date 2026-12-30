<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit\Model;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\ValidatorException;
use Magento\Store\Model\StoreManagerInterface;
use Mobipaid\Mobipaid\Model\PosLinkValidator;
use Mobipaid\Mobipaid\Test\TestCase;

final class PosLinkValidatorTest extends TestCase
{
 /** @var array<int, array{0: string, 1: string, 2: mixed}> Requests the API received. */
 private array $requests = [];

 /** A validator whose API answers with the given [status, body] pairs in order. */
 private function validator(array $responses, ?array $stores = null): PosLinkValidator
 {
  $core = $this->core(function (string $method, string $uri, $body) use (&$responses) {
   $this->requests[] = [$method, $uri, $body];
   [$status, $json] = array_shift($responses) ?? [500, []];
   return [$status, json_encode($json)];
  });

  $storeManager = $this->createStub(StoreManagerInterface::class);
  $storeManager->method('getStores')->willReturn($stores ?? [
   new DataObject(['id' => 1, 'website_id' => 1, 'available_currency_codes' => ['ZAR']]),
  ]);

  return new PosLinkValidator($core, $storeManager);
 }

 private function assertRefused(PosLinkValidator $validator, string $message, string $scope = 'default', int $scopeId = 0): void
 {
  try {
   $validator->validate(self::TEST_KEY, $scope, $scopeId);
   $this->fail('The settings were accepted.');
  } catch (ValidatorException $e) {
   $this->assertSame($message, $e->getMessage());
  }
 }

 public function test_existing_pos_link_with_store_currencies_is_left_alone(): void
 {
  $this->validator([[200, ['currency' => ['ZAR,EUR']]]])->validate(self::TEST_KEY, 'default', 0);

  $this->assertSame([['GET', 'https://test.mobipaid.io/v2/pos', null]], $this->requests);
 }

 public function test_refused_key_stops_before_creating_a_pos_link(): void
 {
  $this->assertRefused($this->validator([[403, ['message' => '<b>Your account has been suspended</b>']]]), 'Mobipaid rejected the access key: Your account has been suspended');
  $this->assertCount(1, $this->requests);
 }

 public function test_unreachable_api_gives_the_generic_error(): void
 {
  $this->assertRefused(
   $this->validator([[500, []], [500, []], [500, []]]),
   'The access key could not be checked with Mobipaid. Please try again later or contact Mobipaid support.'
  );
 }

 public function test_missing_pos_link_is_created_with_the_scope_currencies(): void
 {
  $stores = [
   new DataObject(['id' => 1, 'website_id' => 1, 'available_currency_codes' => ['ZAR', 'usd']]),
   new DataObject(['id' => 2, 'website_id' => 2, 'available_currency_codes' => ['EUR']]),
  ];

  $this->validator([[400, ['result' => 'Merchant POS link not found.']], [200, ['result' => 'success']]], $stores)
   ->validate(self::TEST_KEY, 'websites', 1);

  $this->assertSame('POST', $this->requests[1][0]);
  $this->assertSame(['ZAR', 'USD'], json_decode($this->requests[1][2], true)['currency']);
 }

 public function test_store_scope_and_empty_stores_fall_back_to_default_currencies(): void
 {
  $this->validator([[404, []], [200, []]], [new DataObject(['id' => 3, 'website_id' => 1, 'available_currency_codes' => ['NAD']])])
   ->validate(self::TEST_KEY, 'stores', 9);

  $this->assertSame(['ZAR', 'USD', 'EUR'], json_decode($this->requests[1][2], true)['currency']);
 }

 public function test_failed_pos_link_creation_shows_the_api_message(): void
 {
  $this->assertRefused(
   $this->validator([[404, []], [422, ['error_message' => 'merchant does not have access to the specified currency: ZAR']]]),
   'Mobipaid rejected the access key: merchant does not have access to the specified currency: ZAR'
  );
 }

 public function test_missing_store_currency_is_added_and_pos_settings_are_kept(): void
 {
  $stores = [new DataObject(['id' => 1, 'website_id' => 1, 'available_currency_codes' => ['ZAR', 'EUR']])];
  $posLink = ['currency' => ['ZAR,NAD'], 'payment_methods' => ['APPLE_PAY'], 'tip_enabled' => false, 'ref_number_prefix' => null, 'db_transaction_id' => '1PO'];

  $this->validator([[200, $posLink], [200, ['result' => 'success']]], $stores)->validate(self::TEST_KEY, 'default', 0);

  $this->assertSame('POST', $this->requests[1][0], 'The stub client records PUT as a POST call.');
  $this->assertSame('PUT', $this->http->clients[1]->options[CURLOPT_CUSTOMREQUEST]);
  $this->assertSame(
   ['payment_methods' => ['APPLE_PAY'], 'tip_enabled' => false, 'currency' => ['ZAR', 'NAD', 'EUR']],
   json_decode($this->requests[1][2], true)
  );
 }

 public function test_currency_the_api_refuses_to_add_is_reported(): void
 {
  $stores = [new DataObject(['id' => 1, 'website_id' => 1, 'available_currency_codes' => ['USD']])];

  $this->assertRefused(
   $this->validator([[200, ['currency' => ['ZAR']]], [422, ['error_message' => 'merchant does not have access to USD']]], $stores),
   'Mobipaid could not add USD to your POS link: merchant does not have access to USD'
  );
 }

 public function test_pos_link_update_without_message_asks_the_merchant(): void
 {
  $stores = [new DataObject(['id' => 1, 'website_id' => 1, 'available_currency_codes' => ['USD']])];

  $this->assertRefused(
   $this->validator([[200, ['currency' => ['ZAR']]], [500, []]], $stores),
   'Your Mobipaid POS link does not accept USD. Add the currency to the POS link in your Mobipaid account, then save again.'
  );
  $this->assertCount(2, $this->requests, 'PUT is never retried.');
 }

 public function test_pos_link_with_custom_fields_is_not_updated(): void
 {
  $stores = [new DataObject(['id' => 1, 'website_id' => 1, 'available_currency_codes' => ['USD']])];

  $this->assertRefused(
   $this->validator([[200, ['currency' => ['ZAR'], 'additional_info_text' => ['note' => 'Note']]]], $stores),
   'Your Mobipaid POS link does not accept USD. Add the currency to the POS link in your Mobipaid account, then save again.'
  );
  $this->assertCount(1, $this->requests);
 }
}
