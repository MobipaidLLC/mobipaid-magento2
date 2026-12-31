<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Adds the Mobipaid order statuses.
 *
 * Creates the statuses and assigns them to their order states; rows that
 * already exist are updated, so the patch is safe to run again.
 *
 * @since 1.0.0
 */
class InitialInstall implements DataPatchInterface
{
    /**
     * Status codes, their labels and the order state they belong to.
     */
    private const STATUSES = [
        'payment_pa' => ['label' => 'Pre-Authorization of Payment', 'state' => 'new'],
        'invalid_credential' => ['label' => 'Invalid Credential', 'state' => 'new'],
        'payment_accepted' => ['label' => 'Payment Accepted', 'state' => 'processing'],
    ];

    /**
     * Database setup used to write the statuses.
     *
     * @var ModuleDataSetupInterface
     */
    private ModuleDataSetupInterface $moduleDataSetup;

    /**
     * Create the patch.
     *
     * Magento runs it once during setup:upgrade
     * and records it in patch_list.
     *
     * @param ModuleDataSetupInterface $moduleDataSetup Module data setup.
     * @return void
     */
    public function __construct(ModuleDataSetupInterface $moduleDataSetup)
    {
        $this->moduleDataSetup = $moduleDataSetup;
    }

    /**
     * Insert or update the order statuses.
     *
     * Uses insertOnDuplicate with bound values, so existing
     * rows are updated and no SQL is built from strings.
     *
     * @return $this
     */
    public function apply()
    {
        $this->moduleDataSetup->startSetup();
        $connection = $this->moduleDataSetup->getConnection();

        $statuses = [];
        $states = [];
        foreach (self::STATUSES as $status => $info) {
            $statuses[] = ['status' => $status, 'label' => $info['label']];
            $states[] = [
                'status' => $status,
                'state' => $info['state'],
                'is_default' => 0,
                'visible_on_front' => 1,
            ];
        }

        $connection->insertOnDuplicate($this->moduleDataSetup->getTable('sales_order_status'), $statuses, ['label']);
        $connection->insertOnDuplicate(
            $this->moduleDataSetup->getTable('sales_order_status_state'),
            $states,
            ['is_default', 'visible_on_front']
        );

        $this->moduleDataSetup->endSetup();

        return $this;
    }

    /**
     * Get the old names of this patch.
     *
     * The patch was never renamed, so
     * there are none.
     *
     * @return string[] Patch aliases.
     */
    public function getAliases()
    {
        return [];
    }

    /**
     * Get the patches that must run first.
     *
     * The patch only needs the core sales tables,
     * so it has no dependencies.
     *
     * @return string[] Patch class names.
     */
    public static function getDependencies()
    {
        return [];
    }
}
