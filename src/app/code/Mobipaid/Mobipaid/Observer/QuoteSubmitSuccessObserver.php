<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Observer;

use Magento\Backend\Model\Auth;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/**
 * Keeps the customer's cart while they pay on the Mobipaid page.
 *
 * Listens to sales_model_service_quote_submit_success and reactivates the quote
 * of a storefront Mobipaid order, so a cancelled payment does not empty the cart.
 *
 * @since 1.0.0
 */
class QuoteSubmitSuccessObserver implements ObserverInterface
{
    /**
     * Admin authentication.
     *
     * @var Auth
     */
    private Auth $auth;

    /**
     * Create the observer.
     *
     * The admin session tells storefront orders apart
     * from orders created in the admin.
     *
     * @param Auth $auth Admin authentication.
     * @return void
     */
    public function __construct(Auth $auth)
    {
        $this->auth = $auth;
    }

    /**
     * Reactivate the quote of a storefront Mobipaid order.
     *
     * Orders created by an admin user and orders paid with
     * other methods are not touched.
     *
     * @param Observer $observer Event observer.
     * @return void
     */
    public function execute(Observer $observer)
    {
        if ($this->auth->getUser()) {
            return;
        }

        $quote = $observer->getEvent()->getQuote();
        $payment = $quote ? $quote->getPayment() : null;

        if ($payment && str_starts_with((string)$payment->getMethod(), 'mobipaid_')) {
            $quote->setIsActive(true);
            $quote->setReservedOrderId(null);
        }
    }
}
