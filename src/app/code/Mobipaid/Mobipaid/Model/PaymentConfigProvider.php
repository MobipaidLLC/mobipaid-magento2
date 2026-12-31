<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Model;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Asset\File;
use Magento\Framework\View\Asset\Repository;
use Magento\Payment\Helper\Data as PaymentHelper;
use Mobipaid\Mobipaid\Model\Method\Flexible as MobipaidAbstract;

/**
 * Adds the Mobipaid logo and description to the checkout config.
 *
 * Read by the checkout payment renderer as window.checkoutConfig.payment.mobipaid;
 * only methods that are available for the current quote are added.
 *
 * @since 1.0.0
 */
class PaymentConfigProvider implements ConfigProviderInterface
{
    /**
     * Payment method codes handled by this provider.
     */
    private const METHOD_CODES = ['mobipaid_flexible'];

    /**
     * Resolves payment method instances.
     *
     * @var PaymentHelper
     */
    private PaymentHelper $paymentHelper;

    /**
     * Static asset repository.
     *
     * @var Repository
     */
    private Repository $assetRepo;

    /**
     * Current request.
     *
     * @var RequestInterface
     */
    private RequestInterface $request;

    /**
     * Mobipaid payment method, used for the description.
     *
     * @var MobipaidAbstract
     */
    private MobipaidAbstract $mobipaidAbstract;

    /**
     * Create the provider.
     *
     * Registered for the checkout in etc/frontend/di.xml
     * and etc/adminhtml/di.xml.
     *
     * @param PaymentHelper $paymentHelper Payment helper.
     * @param Repository $assetRepo Static asset repository.
     * @param RequestInterface $request Current request.
     * @param MobipaidAbstract $mobipaidAbstract Mobipaid payment method.
     * @return void
     */
    public function __construct(
        PaymentHelper $paymentHelper,
        Repository $assetRepo,
        RequestInterface $request,
        MobipaidAbstract $mobipaidAbstract
    ) {
        $this->paymentHelper = $paymentHelper;
        $this->assetRepo = $assetRepo;
        $this->request = $request;
        $this->mobipaidAbstract = $mobipaidAbstract;
    }

    /**
     * Get the checkout config for the Mobipaid methods.
     *
     * Methods that are unknown or unavailable are skipped,
     * so the checkout never breaks on a bad configuration.
     *
     * @return array Checkout config.
     */
    public function getConfig()
    {
        $config = [];

        foreach (self::METHOD_CODES as $code) {
            try {
                $methodInstance = $this->paymentHelper->getMethodInstance($code);
            } catch (LocalizedException $e) {
                continue;
            }

            if (!$methodInstance->isAvailable()) {
                continue;
            }

            $config['payment']['mobipaid']['logos'][$code] = [
                'url' => $this->createAsset('Mobipaid_Mobipaid::images/' . $methodInstance->getLogo())->getUrl(),
                'height' => '50px',
                'display' => 'block',
                'description' => $this->mobipaidAbstract->getPaymentMethodDescription(),
            ];
        }

        return $config;
    }

    /**
     * Create a static asset URL.
     *
     * The asset is served over https when the
     * current request is secure.
     *
     * @param string $fileId Asset ID, for example Mobipaid_Mobipaid::images/flexible.png.
     * @param array $params Extra asset parameters.
     * @return File Asset.
     */
    public function createAsset($fileId, array $params = [])
    {
        $params = array_merge(['_secure' => $this->request->isSecure()], $params);

        return $this->assetRepo->createAsset($fileId, $params);
    }
}
