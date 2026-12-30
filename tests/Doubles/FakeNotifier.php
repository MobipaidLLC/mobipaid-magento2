<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Doubles;

use Magento\Framework\Notification\NotifierInterface;

/** Records admin inbox messages instead of saving them. */
final class FakeNotifier implements NotifierInterface
{
 public array $major = [];

 public function addMajor($title, $description, $url = '', $isInternal = true)
 {
  $this->major[] = [$title, $description];
  return $this;
 }
}
