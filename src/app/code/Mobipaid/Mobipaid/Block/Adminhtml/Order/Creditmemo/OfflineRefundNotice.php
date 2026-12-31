<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Block\Adminhtml\Order\Creditmemo;

use Magento\Sales\Block\Adminhtml\Order\AbstractOrder;
use Mobipaid\Mobipaid\Helper\Security;

/**
 * Warns that "Refund Offline" does not return the customer's money.
 *
 * Magento offers the online refund only when the credit memo is opened from an
 * invoice, so the notice links to the right page.
 *
 * @since 1.1.1
 */
class OfflineRefundNotice extends AbstractOrder
{
    /**
     * Tell whether the notice is shown.
     *
     * Shown for orders paid through Mobipaid when this credit
     * memo has no online refund button.
     *
     * @return bool True when only an offline refund is possible here.
     */
    public function canShow(): bool
    {
        $creditmemo = $this->_coreRegistry->registry('current_creditmemo');
        $payment = $creditmemo ? $creditmemo->getOrder()->getPayment() : null;

        if (!$payment || !str_starts_with((string)$payment->getMethod(), 'mobipaid_')) {
            return false;
        }

        $invoice = $creditmemo->getInvoice();

        return Security::isValidPaymentId($payment->getAdditionalInformation('mobipaid_payment_id'))
            && !($invoice && $invoice->getTransactionId());
    }

    /**
     * Get the credit memo page that can refund through Mobipaid.
     *
     * Uses the first invoice that was captured online and
     * still has an amount to refund.
     *
     * @return string Page URL, or an empty string when there is no such invoice.
     */
    public function getOnlineRefundUrl(): string
    {
        $order = $this->_coreRegistry->registry('current_creditmemo')->getOrder();

        foreach ($order->getInvoiceCollection() as $invoice) {
            if ($invoice->getTransactionId() && $invoice->canRefund()) {
                return (string)$this->getUrl(
                    'sales/order_creditmemo/start',
                    ['order_id' => $order->getId(), 'invoice_id' => $invoice->getId()]
                );
            }
        }

        return '';
    }
}
