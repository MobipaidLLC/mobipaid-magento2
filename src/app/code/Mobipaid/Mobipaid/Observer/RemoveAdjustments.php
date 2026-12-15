<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Observer;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Mobipaid\Mobipaid\Helper\Logger;

/**
 * Locks the credit memo adjustment fields for Mobipaid orders.
 *
 * Listens to layout_load_before on the new credit memo page and adds a layout
 * handle that disables adjustments the Mobipaid refund API does not support.
 *
 * @since 1.0.0
 */
class RemoveAdjustments implements ObserverInterface
{
 /**
  * Full action name of the new credit memo page.
  */
 private const CREDITMEMO_ACTION = 'sales_order_creditmemo_new';

 /**
  * Current request.
  *
  * @var RequestInterface
  */
 private RequestInterface $request;

 /**
  * Writes redacted messages to the Mobipaid log.
  *
  * @var Logger
  */
 private Logger $mobipaidLogger;

 /**
  * Loads and saves orders.
  *
  * @var OrderRepositoryInterface
  */
 private OrderRepositoryInterface $orderRepository;

 /**
  * Create the observer.
  *
  * Orders are loaded through the repository, so no shared
  * order model is reused between requests.
  *
  * @param RequestInterface $request Current request.
  * @param Logger $mobipaidLogger Mobipaid logger.
  * @param OrderRepositoryInterface $orderRepository Order repository.
  * @return void
  */
 public function __construct(
  RequestInterface $request,
  Logger $mobipaidLogger,
  OrderRepositoryInterface $orderRepository
 ) {
  $this->request = $request;
  $this->mobipaidLogger = $mobipaidLogger;
  $this->orderRepository = $orderRepository;
 }

 /**
  * Add the "remove adjustments" layout handle when needed.
  *
  * Only for the new credit memo page of a Mobipaid order whose
  * method does not allow partial refunds per invoice.
  *
  * @param Observer $observer Event observer.
  * @return void
  */
 public function execute(Observer $observer)
 {
  $fullActionName = $observer->getEvent()->getFullActionName();
  if (self::CREDITMEMO_ACTION !== $fullActionName) {
   return;
  }

  $order = $this->getOrder($this->request->getParam('order_id'));
  $payment = $order ? $order->getPayment() : null;

  $isMobipaid = $payment && str_starts_with((string)$payment->getMethod(), 'mobipaid_');

  if ($isMobipaid && !$payment->getMethodInstance()->canRefundPartialPerInvoice()) {
   $observer->getEvent()->getLayout()->getUpdate()->addHandle($fullActionName . '_remove_adjustments');
  }
 }

 /**
  * Load an order by entity ID.
  *
  * Non-numeric or unknown IDs return null instead of
  * breaking the admin page.
  *
  * @param mixed $orderId Order entity ID from the request.
  * @return Order|null Order, or null when it cannot be loaded.
  */
 private function getOrder(mixed $orderId): ?Order
 {
  if (!is_numeric($orderId) || (int)$orderId <= 0) {
   return null;
  }

  try {
   $order = $this->orderRepository->get((int)$orderId);
  } catch (LocalizedException $e) {
   $this->mobipaidLogger->warning('Mobipaid credit memo check skipped: ' . $e->getMessage());
   return null;
  }

  return $order instanceof Order ? $order : null;
 }
}
