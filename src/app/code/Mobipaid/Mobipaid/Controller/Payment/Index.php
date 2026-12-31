<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Controller\Payment;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;
use Mobipaid\Mobipaid\Helper\Core;
use Mobipaid\Mobipaid\Helper\Logger;
use Mobipaid\Mobipaid\Helper\Security;
use Mobipaid\Mobipaid\Model\PaymentProcessor;
use Mobipaid\Mobipaid\Model\RateLimiter;
use Mobipaid\Mobipaid\Model\WebhookToken;

/**
 * Sends the customer to the Mobipaid payment page.
 *
 * Also the base class of the other payment controllers: it holds the shared
 * dependencies and the checks that tie a request to the customer's own order.
 *
 * @since 1.0.0
 */
class Index extends Action implements HttpGetActionInterface
{
    /**
     * Prefix of every Mobipaid payment method code.
     */
    public const METHOD_PREFIX = 'mobipaid_';

    /**
     * Checkout session key that holds the payment page URL.
     */
    public const SESSION_PAYMENT_URL = 'mobipaid_payment_url';

    /**
     * Generic error shown when a payment cannot be started.
     */
    protected const ERROR_PROCESSING = 'Error while Processing Request: please try again.';

    /**
     * Checkout session of the current customer.
     *
     * @var CheckoutSession
     */
    protected CheckoutSession $checkoutSession;

    /**
     * Factory used to load orders by increment ID.
     *
     * @var OrderFactory
     */
    protected OrderFactory $orderFactory;

    /**
     * Loads and saves orders.
     *
     * @var OrderRepositoryInterface
     */
    protected OrderRepositoryInterface $orderRepository;

    /**
     * Quote repository.
     *
     * @var CartRepositoryInterface
     */
    protected CartRepositoryInterface $cartRepository;

    /**
     * Writes redacted messages to the Mobipaid log.
     *
     * @var Logger
     */
    protected Logger $logger;

    /**
     * Mobipaid helper.
     *
     * @var Core
     */
    protected Core $helperCore;

    /**
     * Webhook token service.
     *
     * @var WebhookToken
     */
    protected WebhookToken $webhookToken;

    /**
     * Applies payment results to orders.
     *
     * @var PaymentProcessor
     */
    protected PaymentProcessor $paymentProcessor;

    /**
     * Failure counter for the webhook endpoint.
     *
     * @var RateLimiter
     */
    protected RateLimiter $rateLimiter;

    /**
     * Client address reader, aware of trusted proxies.
     *
     * @var RemoteAddress
     */
    protected RemoteAddress $remoteAddress;

    /**
     * Create the controller.
     *
     * Every payment controller shares these dependencies,
     * so subclasses do not declare their own constructor.
     *
     * @param Context $context Action context.
     * @param CheckoutSession $checkoutSession Checkout session.
     * @param OrderFactory $orderFactory Order factory.
     * @param OrderRepositoryInterface $orderRepository Order repository.
     * @param CartRepositoryInterface $cartRepository Quote repository.
     * @param Logger $logger Mobipaid logger.
     * @param Core $helperCore Mobipaid helper.
     * @param WebhookToken $webhookToken Webhook token service.
     * @param PaymentProcessor $paymentProcessor Payment result processor.
     * @param RateLimiter $rateLimiter Webhook failure counter.
     * @param RemoteAddress $remoteAddress Client address reader.
     * @return void
     */
    public function __construct(
        Context $context,
        CheckoutSession $checkoutSession,
        OrderFactory $orderFactory,
        OrderRepositoryInterface $orderRepository,
        CartRepositoryInterface $cartRepository,
        Logger $logger,
        Core $helperCore,
        WebhookToken $webhookToken,
        PaymentProcessor $paymentProcessor,
        RateLimiter $rateLimiter,
        RemoteAddress $remoteAddress
    ) {
        parent::__construct($context);
        $this->checkoutSession = $checkoutSession;
        $this->orderFactory = $orderFactory;
        $this->orderRepository = $orderRepository;
        $this->cartRepository = $cartRepository;
        $this->logger = $logger;
        $this->helperCore = $helperCore;
        $this->webhookToken = $webhookToken;
        $this->paymentProcessor = $paymentProcessor;
        $this->rateLimiter = $rateLimiter;
        $this->remoteAddress = $remoteAddress;
    }

    /**
     * Redirect the customer to the payment page.
     *
     * The URL saved by the form action is used once and only when it is https;
     * a paid order goes to the return page instead.
     *
     * @return Redirect Redirect result.
     */
    public function execute()
    {
        $order = $this->getSessionOrder();
        if (null === $order) {
            return $this->redirectError(self::ERROR_PROCESSING);
        }

        if ($order->getPayment()->getAdditionalInformation('is_payment_processed')) {
            return $this->redirectToPath('mobipaid/payment/handlereturn', ['orderId' => $order->getIncrementId()]);
        }

        $paymentUrl = $this->checkoutSession->getData(self::SESSION_PAYMENT_URL, true);
        if (!Security::isHttpsUrl($paymentUrl)) {
            return $this->redirectError(self::ERROR_PROCESSING);
        }

        return $this->resultRedirectFactory->create()->setUrl($paymentUrl);
    }

    /**
     * Get the customer's last order when it was paid with Mobipaid.
     *
     * The order comes from the checkout session, never from the
     * request, so customers can only reach their own order.
     *
     * @return Order|null Order, or null when there is none.
     */
    protected function getSessionOrder(): ?Order
    {
        $order = $this->checkoutSession->getLastRealOrder();

        if (!$order instanceof Order || !$order->getId() || !$this->isMobipaidOrder($order)) {
            return null;
        }

        return $order;
    }

    /**
     * Get the session order named by the orderId parameter.
     *
     * The parameter must match the session order exactly, so a
     * link for another order is refused.
     *
     * @return Order|null Order, or null when it does not match.
     */
    protected function getRequestedSessionOrder(): ?Order
    {
        $order = $this->getSessionOrder();
        $orderId = $this->getRequest()->getParam('orderId');

        if (null === $order || !is_string($orderId) || !hash_equals((string)$order->getIncrementId(), $orderId)) {
            return null;
        }

        return $order;
    }

    /**
     * Load an order by increment ID.
     *
     * The ID format is checked first; an unknown ID
     * returns null.
     *
     * @param mixed $incrementId Order increment ID from the request.
     * @return Order|null Order, or null when it does not exist.
     */
    protected function loadOrderByIncrementId(mixed $incrementId): ?Order
    {
        if (!Security::isValidIncrementId($incrementId)) {
            return null;
        }

        $order = $this->orderFactory->create()->loadByIncrementId($incrementId);

        return $order->getId() ? $order : null;
    }

    /**
     * Tell whether an order is paid with a Mobipaid method.
     *
     * Other payment methods are never touched by
     * these controllers.
     *
     * @param Order $order Order.
     * @return bool True for a Mobipaid order.
     */
    protected function isMobipaidOrder(Order $order): bool
    {
        $payment = $order->getPayment();

        return null !== $payment && str_starts_with((string)$payment->getMethod(), self::METHOD_PREFIX);
    }

    /**
     * Build the payment link request for an order.
     *
     * Amount and currency come from the order; the response URL carries
     * the webhook token that authenticates the payment result.
     *
     * @param Order $order Order being paid.
     * @param string $reference Mobipaid reference of this attempt.
     * @param string $token Webhook token.
     * @return array Payment link request.
     */
    protected function getPaymentParameters(Order $order, string $reference, string $token): array
    {
        $orderId = (string)$order->getIncrementId();

        return [
            'reference' => $reference,
            'payment_type' => 'DB',
            'currency' => strtoupper((string)$order->getOrderCurrencyCode()),
            'amount' => (float)$this->setFormatNumber($order->getGrandTotal()),
            'cart_items' => $this->getCartItemsParameters($order),
            'cancel_url' => $this->_url->getUrl(
                'mobipaid/payment/handlecancel',
                ['orderId' => $orderId, 'trn_id' => $reference, '_secure' => true]
            ),
            'return_url' => $this->_url->getUrl(
                'mobipaid/payment/handlereturn',
                ['orderId' => $orderId, '_secure' => true]
            ),
            'response_url' => $this->_url->getUrl(
                'mobipaid/payment/handlestatuscsrf',
                ['orderId' => $orderId, 'mp_token' => $token, '_secure' => true]
            ),
        ];
    }

    /**
     * Build the cart items shown on the payment page.
     *
     * Child items of configurable and bundle products and free items are
     * skipped; prices include tax, in the order currency.
     *
     * @param Order $order Order being paid.
     * @return array List of items with name, sku, qty and unit_price.
     */
    protected function getCartItemsParameters(Order $order): array
    {
        $cartItems = [];

        foreach ($order->getAllItems() as $item) {
            $unitPrice = round((float)$item->getPriceInclTax(), 2);
            if ($item->getParentItem() || $unitPrice <= 0.0) {
                continue;
            }

            $cartItems[] = [
                'name' => Security::plainText($item->getName()),
                'sku' => Security::plainText($item->getSku()),
                'qty' => (int)$item->getQtyOrdered(),
                'unit_price' => $unitPrice,
            ];
        }

        return $cartItems;
    }

    /**
     * Format a number with two decimals.
     *
     * A comma decimal separator is accepted, so locale
     * formatted values are read correctly.
     *
     * @param mixed $number Number or numeric string.
     * @return string Number with two decimals and a dot separator.
     */
    public function setFormatNumber(mixed $number): string
    {
        $number = (float)str_replace(',', '.', (string)$number);

        return number_format($number, 2, '.', '');
    }

    /**
     * Deactivate the quote of the customer's last order.
     *
     * The quote is kept active while the customer pays, so the cart is
     * not lost when the payment is cancelled; it is closed on return.
     *
     * @param Order $order Paid or pending order.
     * @return void
     */
    protected function deactivateQuote(Order $order): void
    {
        $quoteId = (int)$this->checkoutSession->getLastQuoteId();
        if ($quoteId <= 0) {
            return;
        }

        try {
            $quote = $this->cartRepository->get($quoteId);
            $quote->setIsActive(false);
            $quote->setReservedOrderId($order->getIncrementId());
            $this->cartRepository->save($quote);
        } catch (LocalizedException $e) {
            $this->logger->error('Mobipaid could not close quote ' . $quoteId . ': ' . $e->getMessage());
        }
    }

    /**
     * Redirect to the cart with an error message.
     *
     * The message is translated and shown on the next page
     * through the message manager.
     *
     * @param string $message Untranslated error message.
     * @param string $path Route to redirect to.
     * @return Redirect Redirect result.
     */
    protected function redirectError(string $message, string $path = 'checkout/cart'): Redirect
    {
        $this->messageManager->addErrorMessage(__($message));

        return $this->redirectToPath($path);
    }

    /**
     * Redirect to a store route over https.
     *
     * Route parameters are passed to the URL builder,
     * which encodes them.
     *
     * @param string $path Route path.
     * @param array $params Route parameters.
     * @return Redirect Redirect result.
     */
    protected function redirectToPath(string $path, array $params = []): Redirect
    {
        return $this->resultRedirectFactory->create()->setPath($path, $params + ['_secure' => true]);
    }
}
