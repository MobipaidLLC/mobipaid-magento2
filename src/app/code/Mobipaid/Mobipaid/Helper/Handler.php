<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Helper;

use Magento\Framework\Logger\Handler\Base;

/**
 * Log file handler for the Mobipaid channel.
 *
 * Writes info level and above to var/log/mobipaid_log.log
 * through Magento's file handler.
 *
 * @since 1.0.0
 */
class Handler extends Base
{
    /**
     * Lowest level written to the file (200 = info).
     *
     * @var int
     */
    protected $loggerType = 200;

    /**
     * Log file path relative to the Magento root.
     *
     * @var string
     */
    protected $fileName = '/var/log/mobipaid_log.log';
}
