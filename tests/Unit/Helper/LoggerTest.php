<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit\Helper;

use Mobipaid\Mobipaid\Helper\Handler;
use Mobipaid\Mobipaid\Test\TestCase;

final class LoggerTest extends TestCase
{
 public function test_info_is_written_only_when_logging_is_enabled(): void
 {
  $this->logger(false)->info('hidden');
  $this->assertSame([], $this->logs->records);

  $logger = $this->logger(true);
  $this->assertTrue($logger->isEnabled());
  $logger->info('shown', ['a' => 1]);

  $this->assertSame([['level' => 'info', 'message' => 'shown', 'context' => ['a' => 1]]], $this->logs->records);
 }

 public function test_warnings_and_errors_are_always_written(): void
 {
  $logger = $this->logger(false);
  $this->assertFalse($logger->isEnabled());

  $logger->warning('w');
  $logger->error('e');

  $this->assertSame(['warning: w', 'error: e'], $this->logs->lines());
 }

 public function test_message_and_context_are_redacted(): void
 {
  $this->logger()->error('key ' . self::LIVE_KEY, ['access_key' => self::LIVE_KEY, 'body' => '{"email":"a@b.c"}']);

  $record = $this->logs->records[0];
  $this->assertSame('key mp_live_[REDACTED]', $record['message']);
  $this->assertSame(['access_key' => '[REDACTED]', 'body' => ['email' => '[REDACTED]']], $record['context']);
 }

 public function test_handler_writes_info_and_above_to_the_mobipaid_log(): void
 {
  $handler = new Handler();

  $this->assertSame('/var/log/mobipaid_log.log', $handler->getFileName());
  $this->assertSame(200, $handler->getLoggerType());
 }
}
