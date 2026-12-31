<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Block\Adminhtml\Order\View;

use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;
use Magento\Sales\Block\Adminhtml\Order\AbstractOrder;
use Magento\Sales\Helper\Admin;
use Mobipaid\Mobipaid\Helper\Core;

/**
 * Shows the Mobipaid payment details on the admin order page.
 *
 * Renders order/view/info.phtml in the payment information box;
 * every value is escaped by the template.
 *
 * @since 1.0.0
 */
class Info extends AbstractOrder
{
    /**
     * Payment details shown in the admin, in display order.
     */
    public const DISPLAYED_FIELDS = [
        'mobipaid_transaction_id' => 'Transaction ID',
        'mobipaid_status' => 'Order Status',
        'mobipaid_payment_id' => 'Payment ID',
    ];

    /**
     * Mobipaid helper.
     *
     * @var Core
     */
    private Core $helperCore;

    /**
     * Create the block.
     *
     * Arguments follow Magento's admin order block,
     * followed by the Mobipaid helper.
     *
     * @param Context $context Block context.
     * @param Registry $registry Registry that holds the current order.
     * @param Admin $adminHelper Sales admin helper.
     * @param Core $helperCore Mobipaid helper.
     * @param array $data Block data.
     * @return void
     */
    public function __construct(
        Context $context,
        Registry $registry,
        Admin $adminHelper,
        Core $helperCore,
        array $data = []
    ) {
        parent::__construct($context, $registry, $adminHelper, $data);
        $this->helperCore = $helperCore;
    }

    /**
     * Get one payment detail.
     *
     * Returns the raw stored value;
     * the template escapes it.
     *
     * @param string $name Additional information key.
     * @return mixed Stored value, or null.
     */
    public function getAdditionalInfo($name)
    {
        return $this->getOrder()->getPayment()->getAdditionalInformation($name);
    }

    /**
     * Get all payment details.
     *
     * Returns the raw stored values;
     * the template escapes them.
     *
     * @return array Additional information.
     */
    public function getAllAdditionalInfo()
    {
        return (array)$this->getOrder()->getPayment()->getAdditionalInformation();
    }

    /**
     * Get the Mobipaid details to display.
     *
     * Only the known fields are returned, as plain strings,
     * so internal values such as the webhook secret are never shown.
     *
     * @return array<string, string> Additional information keys mapped to values.
     */
    public function getDisplayedInfo(): array
    {
        $info = $this->getAllAdditionalInfo();
        $rows = [];

        foreach (array_keys(self::DISPLAYED_FIELDS) as $key) {
            if (isset($info[$key]) && is_scalar($info[$key]) && '' !== (string)$info[$key]) {
                $rows[$key] = (string)$info[$key];
            }
        }

        return $rows;
    }

    /**
     * Get a country name from an ISO code.
     *
     * Accepts alpha-2 or alpha-3 codes and returns
     * an empty string for unknown codes.
     *
     * @param string $countryIsoCode ISO 3166-1 code.
     * @return string Country name.
     */
    public function getCountryNameByIsoCode($countryIsoCode)
    {
        return $this->helperCore->getCountryName((string)$countryIsoCode);
    }
}
