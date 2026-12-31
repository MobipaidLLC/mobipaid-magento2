<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Model\Method;

use Magento\Framework\Api\AttributeValueFactory;
use Magento\Framework\Api\ExtensionAttributesFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Header;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Payment\Model\InfoInterface;
use Magento\Payment\Model\Method\AbstractMethod as PaymentAbstractMethod;
use Magento\Payment\Model\Method\Logger as PaymentLogger;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mobipaid\Mobipaid\Helper\Core;
use Mobipaid\Mobipaid\Helper\Logger;
use Mobipaid\Mobipaid\Helper\Security;

/**
 * Base class of the Mobipaid payment methods.
 *
 * Reads the Mobipaid settings, records the capture and sends online refunds
 * through the Mobipaid API, never more than the amount still paid.
 *
 * @since 1.0.0
 */
abstract class AbstractMethod extends PaymentAbstractMethod
{
    /**
     * Payment status while the webhook has not arrived yet.
     */
    public const PENDING = 'pending';

    /**
     * Order status for a pre-authorised payment.
     */
    public const PAYMENT_PA = 'payment_pa';

    /**
     * Order and payment status for an accepted payment.
     */
    public const PAYMENT_ACCEPTED = 'payment_accepted';

    /**
     * Gateway status code: processed.
     */
    public const PROCESSED_STATUS = '2';

    /**
     * Gateway status code: pending.
     */
    public const PENDING_STATUS = '0';

    /**
     * Gateway status code: failed.
     */
    public const FAILED_STATUS = '-2';

    /**
     * Gateway status code: refunded.
     */
    public const REFUNDED_STATUS = '-4';

    /**
     * Gateway status code: refund failed.
     */
    public const REFUNDFAILED_STATUS = '-5';

    /**
     * Gateway status code: refund pending.
     */
    public const REFUNDPENDING_STATUS = '-6';

    /**
     * Gateway status code: fraud.
     */
    public const FRAUD_STATUS = '-7';

    /**
     * Gateway status code: invalid credentials.
     */
    public const INVALIDCREDENTIAL_STATUS = '-8';

    /**
     * Config group that holds the shared Mobipaid settings.
     */
    private const SETTINGS_PATH = 'general/mobipaid_settings/';

    /**
     * Run initialize() when the order is placed.
     *
     * @var bool
     */
    protected $_isInitializeNeeded = true;

    /**
     * The method supports capture.
     *
     * @var bool
     */
    protected $_canCapture = true;

    /**
     * The method supports online refunds.
     *
     * @var bool
     */
    protected $_canRefund = true;

    /**
     * Partial refunds are allowed: Mobipaid refunds any amount up to what was paid.
     *
     * @var bool
     */
    protected $_canRefundInvoicePartial = true;

    /**
     * Payment method code.
     *
     * @var string
     */
    protected $_code = 'mobipaid_abstract';

    /**
     * Brand name of the method.
     *
     * @var string
     */
    public $brand = '';

    /**
     * Method title fallback.
     *
     * @var string
     */
    public $methodTitle = '';

    /**
     * Logo file name in view/frontend/web/images.
     *
     * @var string
     */
    public $logo = '';

    /**
     * Resolves the current store.
     *
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * Writes redacted messages to the Mobipaid log.
     *
     * @var Logger
     */
    protected Logger $mobipaidLogger;

    /**
     * Mobipaid helper.
     *
     * @var Core
     */
    protected Core $helperCore;

    /**
     * Magento encryptor, used to read the access key.
     *
     * @var EncryptorInterface
     */
    protected EncryptorInterface $encryptorInterface;

    /**
     * Locale resolver.
     *
     * @var ResolverInterface
     */
    protected ResolverInterface $localResolver;

    /**
     * HTTP header reader.
     *
     * @var Header
     */
    protected Header $httpHeader;

    /**
     * Create the payment method.
     *
     * Arguments follow Magento's payment method model, followed by
     * the Mobipaid services the method needs.
     *
     * @param Context $context Model context.
     * @param Registry $registry Registry.
     * @param ExtensionAttributesFactory $extensionFactory Extension attributes factory.
     * @param AttributeValueFactory $customAttributeFactory Custom attribute factory.
     * @param PaymentHelper $paymentData Payment helper.
     * @param ScopeConfigInterface $scopeConfig Store configuration reader.
     * @param PaymentLogger $logger Payment logger.
     * @param Logger $mobipaidLogger Mobipaid logger.
     * @param Core $helperCore Mobipaid helper.
     * @param StoreManagerInterface $storeManager Store manager.
     * @param EncryptorInterface $encryptorInterface Magento encryptor.
     * @param ResolverInterface $localResolver Locale resolver.
     * @param Header $httpHeader HTTP header reader.
     * @param AbstractResource|null $resource Resource model.
     * @param AbstractDb|null $resourceCollection Resource collection.
     * @param array $data Model data.
     * @return void
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ExtensionAttributesFactory $extensionFactory,
        AttributeValueFactory $customAttributeFactory,
        PaymentHelper $paymentData,
        ScopeConfigInterface $scopeConfig,
        PaymentLogger $logger,
        Logger $mobipaidLogger,
        Core $helperCore,
        StoreManagerInterface $storeManager,
        EncryptorInterface $encryptorInterface,
        ResolverInterface $localResolver,
        Header $httpHeader,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct(
            $context,
            $registry,
            $extensionFactory,
            $customAttributeFactory,
            $paymentData,
            $scopeConfig,
            $logger,
            $resource,
            $resourceCollection,
            $data
        );
        $this->mobipaidLogger = $mobipaidLogger;
        $this->helperCore = $helperCore;
        $this->storeManager = $storeManager;
        $this->encryptorInterface = $encryptorInterface;
        $this->localResolver = $localResolver;
        $this->httpHeader = $httpHeader;
    }

    /**
     * Get the Mobipaid helper.
     *
     * Kept for code that calls the helper through
     * the payment method instance.
     *
     * @return Core Mobipaid helper.
     */
    public function getHelperCore(): Core
    {
        return $this->helperCore;
    }

    /**
     * Set the initial order state when the order is placed.
     *
     * For the "order" action the order waits in pending payment
     * until the webhook arrives.
     *
     * @param string $paymentAction Payment action.
     * @param \Magento\Framework\DataObject $stateObject Order state holder.
     * @return $this
     */
    public function initialize($paymentAction, $stateObject)
    {
        if (self::ACTION_ORDER === $paymentAction) {
            $stateObject->setState(Order::STATE_PENDING_PAYMENT);
            $stateObject->setStatus($this->getConfigData('order_status'));
            $stateObject->setIsNotified(false);
        }

        return $this;
    }

    /**
     * Tell whether a payment method is active.
     *
     * Reads payment/<code>/active for the current
     * store.
     *
     * @param string $methodCard Payment method code.
     * @return bool True when the method is active.
     */
    public function isMethodActive($methodCard)
    {
        return (bool)$this->getSpecificConfig('payment/' . $methodCard . '/active');
    }

    /**
     * Get the order of the current payment.
     *
     * Returns the order of the payment info instance
     * set by Magento.
     *
     * @return Order Order.
     */
    public function getOrder()
    {
        return $this->getInfoInstance()->getOrder();
    }

    /**
     * Get the title shown at checkout.
     *
     * Taken from the Mobipaid settings and passed
     * through the translator.
     *
     * @return string Method title.
     */
    public function getTitle()
    {
        return (string)__((string)$this->getGeneralConfig('payment_method_title'));
    }

    /**
     * Get the description shown at checkout.
     *
     * Taken from the Mobipaid settings and passed
     * through the translator.
     *
     * @return string Method description.
     */
    public function getPaymentMethodDescription()
    {
        return (string)__((string)$this->getGeneralConfig('payment_method_description'));
    }

    /**
     * Get the logo file name.
     *
     * The file lives in view/frontend/web/images
     * of this module.
     *
     * @return string Logo file name.
     */
    public function getLogo()
    {
        return $this->logo;
    }

    /**
     * Ask Magento to redirect after the order is placed.
     *
     * The checkout script sends the customer to
     * mobipaid/payment/form.
     *
     * @return bool Always true.
     */
    public function getOrderPlaceRedirectUrl()
    {
        return true;
    }

    /**
     * Read a shared Mobipaid setting.
     *
     * Settings live under general/mobipaid_settings and can
     * differ per store view.
     *
     * @param string $field Setting name.
     * @param int|string|null $storeId Store ID, or null for the current store.
     * @return mixed Setting value.
     */
    public function getGeneralConfig($field, $storeId = null)
    {
        return $this->getSpecificConfig(self::SETTINGS_PATH . $field, $storeId);
    }

    /**
     * Read any store setting.
     *
     * Uses the store of the payment when no store ID
     * is given.
     *
     * @param string $field Full config path.
     * @param int|string|null $storeId Store ID, or null for the current store.
     * @return mixed Setting value.
     */
    public function getSpecificConfig($field, $storeId = null)
    {
        if (null === $storeId) {
            $storeId = $this->getStore();
        }

        return $this->_scopeConfig->getValue($field, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Get the Mobipaid settings.
     *
     * Kept for callers that pass a currency; the settings
     * are the same for every currency.
     *
     * @param string|false $currency Unused currency code.
     * @return array Settings with the decrypted access key.
     */
    public function getMobipaidSettings($currency = false)
    {
        return $this->getMobipaidGeneralSettings();
    }

    /**
     * Get the shared Mobipaid settings.
     *
     * The access key is stored encrypted and is
     * decrypted here, never logged.
     *
     * @return array Title, description, logging flag and access key.
     */
    public function getMobipaidGeneralSettings()
    {
        return [
            'payment_method_title' => $this->getGeneralConfig('payment_method_title'),
            'payment_method_description' => $this->getGeneralConfig('payment_method_description'),
            'mobipaid_log' => $this->getGeneralConfig('mobipaid_log'),
            'access_key' => $this->getAccessKey(),
        ];
    }

    /**
     * Tell whether Mobipaid can be offered at checkout.
     *
     * Magento's own checks must pass and the store needs a well-formed access key,
     * so customers never pick a method that can only fail.
     *
     * @param CartInterface|null $quote Quote being checked out.
     * @return bool True when the method is available.
     */
    public function isAvailable(?CartInterface $quote = null)
    {
        $storeId = $quote ? $quote->getStoreId() : null;

        return parent::isAvailable($quote) && Security::isValidAccessKey($this->getAccessKey($storeId));
    }

    /**
     * Get the decrypted access key for a store.
     *
     * Reads the encrypted setting of the given store (the current one when null)
     * and trims it; an unset key gives an empty string.
     *
     * @param int|string|null $storeId Store ID.
     * @return string Access key, or an empty string.
     */
    private function getAccessKey($storeId = null): string
    {
        $encryptedKey = (string)$this->getGeneralConfig('access_key', $storeId);

        return '' === $encryptedKey ? '' : trim((string)$this->encryptorInterface->decrypt($encryptedKey));
    }

    /**
     * Get the brand name.
     *
     * Used by the checkout to tell the Mobipaid
     * methods apart.
     *
     * @return string Brand name.
     */
    public function getBrand()
    {
        return $this->brand;
    }

    /**
     * Accept the "order" payment action.
     *
     * Nothing is sent to Mobipaid here; the payment starts
     * when the customer reaches the payment page.
     *
     * @param InfoInterface $payment Order payment.
     * @param float $amount Order amount.
     * @return $this
     */
    public function order(InfoInterface $payment, $amount)
    {
        return $this;
    }

    /**
     * Get the two-letter language code of the store.
     *
     * Falls back to EN when the locale
     * cannot be read.
     *
     * @return string Upper-case language code.
     */
    public function getLangCode()
    {
        $language = explode('_', (string)$this->localResolver->getLocale())[0];

        return '' === $language ? 'EN' : strtoupper($language);
    }

    /**
     * Record the capture of a paid order.
     *
     * The money is already taken on the payment page, so this only
     * records the Mobipaid transaction on the invoice.
     *
     * @param InfoInterface $payment Order payment.
     * @param float $amount Captured amount.
     * @return $this
     */
    public function capture(InfoInterface $payment, $amount)
    {
        /** @var Payment $payment */
        $transactionId = (string)$payment->getAdditionalInformation('mobipaid_transaction_id');
        if ('' === $transactionId) {
            $transactionId = (string)$payment->getAdditionalInformation('mobipaid_payment_id');
        }

        $payment->setStatus('APPROVED');
        $payment->setTransactionId($transactionId);
        $payment->setIsTransactionClosed(0);

        return $this;
    }

    /**
     * Refund a payment online through Mobipaid.
     *
     * The credit memo total in the order currency is refunded, capped at the
     * amount not refunded yet, so a refund is never sent twice.
     *
     * @param InfoInterface $payment Order payment.
     * @param float $amount Refund amount in the base currency.
     * @return $this
     * @throws LocalizedException When the refund cannot be sent or is declined.
     */
    public function refund(InfoInterface $payment, $amount)
    {
        /** @var Payment $payment */
        $order = $payment->getOrder();
        $paymentId = (string)$payment->getAdditionalInformation('mobipaid_payment_id');
        $settings = $this->getMobipaidSettings();
        $orderRef = 'order #' . $order->getIncrementId();

        if (!Security::isValidPaymentId($paymentId)) {
            $this->mobipaidLogger->error('Mobipaid refund blocked for ' . $orderRef . ': missing payment ID');
            throw new LocalizedException(__('No successful Mobipaid payment was found to refund for this order.'));
        }

        if (!Security::isValidAccessKey($settings['access_key'])) {
            $this->mobipaidLogger->error(
                'Mobipaid refund blocked for ' . $orderRef . ': access key is missing or malformed'
            );
            throw new LocalizedException(
                __('The Mobipaid access key is not valid. Copy it again from the Mobipaid developer portal.')
            );
        }

        $refundAmount = $this->getRefundAmount($payment, (float)$amount);
        if ($refundAmount <= 0) {
            throw new LocalizedException(__('There is no amount left to refund for this Mobipaid payment.'));
        }

        $this->helperCore->accessKey = $settings['access_key'];
        $response = $this->helperCore->doRefund($paymentId, [
            'email' => (string)$order->getCustomerEmail(),
            'amount' => $refundAmount,
        ]);

        if (!is_array($response) || 'refund' !== ($response['status'] ?? null)) {
            $message = Security::apiMessage($response);
            if ('' === $message) {
                $message = __('Unknown error from Mobipaid. Please try again or contact Mobipaid support.');
            }

            $this->mobipaidLogger->error('Mobipaid refund failed for ' . $orderRef . ': ' . $message);
            throw new LocalizedException(__('Mobipaid could not refund this payment: %1', $message));
        }

        $refunded = (float)$payment->getAdditionalInformation('mobipaid_refunded_amount') + $refundAmount;
        $refNumber = Security::isValidPaymentId($response['ref_number'] ?? null) ? (string)$response['ref_number'] : '';

        $payment->setAdditionalInformation('mobipaid_refunded_amount', number_format($refunded, 2, '.', ''));
        $payment->setAdditionalInformation('mobipaid_refund_status', 'refund');
        $payment->setAdditionalInformation('mobipaid_ref_number', $refNumber);
        $payment->setTransactionId('' === $refNumber ? $paymentId . '-refund-' . time() : $refNumber);
        $payment->setIsTransactionClosed(1);
        $order->addStatusHistoryComment((string)__('Mobipaid refund successful: %1', $refundAmount));

        $this->mobipaidLogger->info('Mobipaid refund successful for ' . $orderRef);

        return $this;
    }

    /**
     * Work out the amount to refund in the order currency.
     *
     * Uses the credit memo grand total when there is one, then caps it
     * at the paid amount minus earlier Mobipaid refunds.
     *
     * @param InfoInterface $payment Order payment.
     * @param float $amount Refund amount in the base currency.
     * @return float Amount to refund, 0 when nothing is left.
     */
    private function getRefundAmount(InfoInterface $payment, float $amount): float
    {
        /** @var Payment $payment */
        $creditmemo = $payment->getCreditmemo();
        $requested = $creditmemo ? (float)$creditmemo->getGrandTotal() : $amount;

        $paid = (float)$payment->getAdditionalInformation('mobipaid_amount');
        if ($paid <= 0) {
            $paid = (float)$payment->getOrder()->getGrandTotal();
        }

        $remaining = round($paid - (float)$payment->getAdditionalInformation('mobipaid_refunded_amount'), 2);

        return max(0.0, min(round($requested, 2), $remaining));
    }

    /**
     * Get the store name shown to customers.
     *
     * Falls back to the host name when no store name
     * is configured.
     *
     * @return string Store name.
     */
    public function getShopName()
    {
        $shopName = (string)$this->getSpecificConfig('general/store_information/name');

        return '' === $shopName ? (string)$this->httpHeader->getHttpHost() : $shopName;
    }
}
