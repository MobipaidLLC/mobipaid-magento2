<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Doubles;

use Magento\Framework\App\CacheInterface;

/** Array cache that records the lifetime of each entry. */
final class FakeCache implements CacheInterface
{
 public array $data = [];
 public array $lifetimes = [];

 public function load($identifier)
 {
  return $this->data[$identifier] ?? false;
 }

 public function save($data, $identifier, $tags = [], $lifeTime = null)
 {
  $this->data[$identifier] = $data;
  $this->lifetimes[$identifier] = $lifeTime;
  return true;
 }
}
