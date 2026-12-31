<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Mobipaid\Mobipaid\Model\Method\AbstractMethod;

/**
 * Sets the "Payment Accepted" status when a Mobipaid invoice is registered.
 *
 * Listens to sales_order_invoice_register; orders paid with other
 * methods are not touched.
 *
 * @since 1.0.0
 */
class InvoiceRegisterObserver implements ObserverInterface
{
    /**
     * Set the order status of a Mobipaid order.
     *
     * Only the status label changes; the order state is
     * set by Magento's invoice flow.
     *
     * @param Observer $observer Event observer.
     * @return void
     */
    public function execute(Observer $observer)
    {
        $order = $observer->getEvent()->getOrder();
        $payment = $order ? $order->getPayment() : null;

        if ($payment && str_starts_with((string)$payment->getMethod(), 'mobipaid_')) {
            $order->setStatus(AbstractMethod::PAYMENT_ACCEPTED);
        }
    }
}
