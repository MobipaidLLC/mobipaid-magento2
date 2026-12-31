<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Model\Method;

/**
 * Mobipaid payment method shown at checkout.
 *
 * The customer picks the card or wallet on the Mobipaid
 * payment page, so one method covers every option.
 *
 * @since 1.0.0
 */
class Flexible extends AbstractMethod
{
    /**
     * Payment method code.
     *
     * @var string
     */
    protected $_code = 'mobipaid_flexible';

    /**
     * Brand name of the method.
     *
     * @var string
     */
    public $brand = 'FLEXIBLE';

    /**
     * Logo file name in view/frontend/web/images.
     *
     * @var string
     */
    public $logo = 'flexible.png';
}
