<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Doubles;

use Psr\Log\AbstractLogger;

/** PSR-3 logger that keeps every record in memory. */
final class MemoryLogger extends AbstractLogger
{
 /** @var array<int, array{level: string, message: string, context: array}> */
 public array $records = [];

 public function log($level, \Stringable|string $message, array $context = []): void
 {
  $this->records[] = ['level' => (string)$level, 'message' => (string)$message, 'context' => $context];
 }

 /** All messages as "level: message" lines. */
 public function lines(): array
 {
  return array_map(static fn($r) => $r['level'] . ': ' . $r['message'], $this->records);
 }
}
