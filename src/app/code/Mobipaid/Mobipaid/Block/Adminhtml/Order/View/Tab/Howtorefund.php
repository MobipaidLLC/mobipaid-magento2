<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Block\Adminhtml\Order\View\Tab;

use Magento\Backend\Block\Widget\Tab\TabInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Block\Adminhtml\Order\AbstractOrder;

/**
 * "How to execute a Refund?" tab on the admin order page.
 *
 * Shown only for orders paid with Mobipaid; renders the static
 * steps in order/view/tab/howtorefund.phtml.
 *
 * @since 1.0.0
 */
class Howtorefund extends AbstractOrder implements TabInterface
{
    /**
     * Template rendered by this tab.
     *
     * @var string
     */
    protected $_template = 'Mobipaid_Mobipaid::order/view/tab/howtorefund.phtml';

    /**
     * Get the tab label.
     *
     * Shown in the order page tab list;
     * translated.
     *
     * @return \Magento\Framework\Phrase Tab label.
     */
    public function getTabLabel()
    {
        return __('How to execute a Refund?');
    }

    /**
     * Get the tab title.
     *
     * Shown as the tooltip of the tab;
     * translated.
     *
     * @return \Magento\Framework\Phrase Tab title.
     */
    public function getTabTitle()
    {
        return __('How to execute a Refund?');
    }

    /**
     * Tell whether the tab is shown.
     *
     * Only orders paid with a Mobipaid method get the tab;
     * pages without a current order never show it.
     *
     * @return bool True for a Mobipaid order.
     */
    public function canShowTab()
    {
        try {
            $payment = $this->getOrder()->getPayment();
        } catch (LocalizedException $e) {
            return false;
        }

        return $payment && str_starts_with((string)$payment->getMethod(), 'mobipaid_');
    }

    /**
     * Tell whether the tab is hidden.
     *
     * The tab is never hidden once
     * canShowTab() allows it.
     *
     * @return bool Always false.
     */
    public function isHidden()
    {
        return false;
    }
}
