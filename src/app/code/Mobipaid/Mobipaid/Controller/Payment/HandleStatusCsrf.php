<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Controller\Payment;

use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;

/**
 * Payment result webhook URL sent to Mobipaid.
 *
 * Mobipaid's server cannot send a Magento form key, so the form key check is
 * replaced by the HMAC token check in HandleStatus::execute().
 *
 * @since 1.0.0
 */
class HandleStatusCsrf extends HandleStatus implements CsrfAwareActionInterface
{
    /**
     * Build the exception for a failed CSRF check.
     *
     * Never used, because validateForCsrf() always lets the request
     * through to the token check.
     *
     * @param RequestInterface $request Current request.
     * @return InvalidRequestException|null Always null.
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * Skip the form key check for the webhook.
     *
     * Safe because every request must carry the per-order HMAC token,
     * which a third-party site cannot know.
     *
     * @param RequestInterface $request Current request.
     * @return bool|null Always true.
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
