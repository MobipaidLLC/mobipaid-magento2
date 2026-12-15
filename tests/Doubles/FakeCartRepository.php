<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Doubles;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;

/** Quote repository over an array of data objects. */
final class FakeCartRepository implements CartRepositoryInterface
{
 public array $saved = [];

 public function __construct(public array $quotes = []) {}

 public function get($cartId, array $sharedStoreIds = [])
 {
  if (!isset($this->quotes[$cartId])) {
   throw new NoSuchEntityException(__('No such entity with cartId = %1', $cartId));
  }
  return $this->quotes[$cartId];
 }

 public function save($quote)
 {
  $this->saved[] = $quote;
 }
}
