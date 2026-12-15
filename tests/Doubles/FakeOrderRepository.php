<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Doubles;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\OrderRepositoryInterface;

/** Order repository over an array; save() can be made to fail. */
final class FakeOrderRepository implements OrderRepositoryInterface
{
 public array $saved = [];
 public ?\Throwable $saveError = null;

 public function __construct(public array $orders = []) {}

 public function get($id)
 {
  if (!isset($this->orders[$id])) {
   throw new NoSuchEntityException(__('The entity that was requested doesn\'t exist.'));
  }
  return $this->orders[$id];
 }

 public function save($entity)
 {
  if (null !== $this->saveError) {
   throw $this->saveError;
  }
  $this->saved[] = $entity;
  return $entity;
 }
}
