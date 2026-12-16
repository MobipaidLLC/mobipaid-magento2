<?php

/**
 * Base test case with builders for orders, loggers and controllers.
 */

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Config\FakeScopeConfig;
use Magento\Framework\App\Helper\Context as HelperContext;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\DB\TransactionFactory;
use Magento\Framework\Encryption\FakeEncryptor;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Locale\TranslatedLists;
use Magento\Framework\Message\FakeManager;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\InvoiceSender;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\OrderFactory;
use Magento\Sales\Model\Service\InvoiceService;
use Mobipaid\Mobipaid\Helper\Core;
use Mobipaid\Mobipaid\Helper\Curl;
use Mobipaid\Mobipaid\Helper\Logger;
use Mobipaid\Mobipaid\Model\PaymentProcessor;
use Mobipaid\Mobipaid\Model\RateLimiter;
use Mobipaid\Mobipaid\Model\WebhookToken;
use Mobipaid\Mobipaid\Test\Doubles\FakeCache;
use Mobipaid\Mobipaid\Test\Doubles\FakeCartRepository;
use Mobipaid\Mobipaid\Test\Doubles\FakeNotifier;
use Mobipaid\Mobipaid\Test\Doubles\FakeOrderRepository;
use Mobipaid\Mobipaid\Test\Doubles\FakeUrl;
use Mobipaid\Mobipaid\Test\Doubles\MemoryLogger;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
 /** Sandbox access key accepted by Security::isValidAccessKey(). */
 protected const TEST_KEY = 'mp_test_abcdefgh1234';

 /** Live access key accepted by Security::isValidAccessKey(). */
 protected const LIVE_KEY = 'mp_live_abcdefgh1234';

 protected MemoryLogger $logs;

 /** Admin inbox of the processor() doubles. */
 protected FakeNotifier $notifier;

 /** HTTP client factory of the last core() call; its clients record every request. */
 protected CurlFactory $http;

 /** Everything the last controller() call created, by name. */
 protected array $env = [];

 protected function setUp(): void
 {
  parent::setUp();
  Order::$registry = [];
  ComponentRegistrar::$paths = [];
  $this->logs = new MemoryLogger();
  $this->notifier = new FakeNotifier();
  $this->http = new CurlFactory(static fn() => [200, '{}']);
 }

 protected function logger(bool $enabled = true): Logger
 {
  return new Logger($this->logs, new FakeScopeConfig([Logger::XML_PATH_ENABLED => $enabled ? '1' : '0']));
 }

 /** A Mobipaid order with a payment; $info is the payment additional information. */
 protected function order(array $data = [], array $info = [], string $method = 'mobipaid_flexible'): Order
 {
  $payment = new Payment(['method' => $method]);
  foreach ($info as $key => $value) {
   $payment->setAdditionalInformation($key, $value);
  }

  $order = new Order($data + [
   'id' => 1,
   'increment_id' => '000000001',
   'order_currency_code' => 'ZAR',
   'grand_total' => '100.00',
   'state' => Order::STATE_PENDING_PAYMENT,
   'customer_email' => 'buyer@example.com',
   'payment' => $payment,
  ]);
  $payment->setOrder($order);

  return $order;
 }

 /** A Core helper whose HTTP client answers with $responder(method, uri, body). */
 protected function core(?\Closure $responder = null): Core
 {
  $this->http = new CurlFactory($responder ?? static fn() => [200, '{}']);
  $curl = new Curl(new HelperContext(), $this->http, $this->logger());

  $metadata = $this->createStub(ProductMetadataInterface::class);
  $metadata->method('getVersion')->willReturn('2.4.8-p3');

  return new Core(new HelperContext(), $this->logger(), $curl, new TranslatedLists(), $metadata);
 }

 /** A payment processor wired to in-memory doubles. */
 protected function processor(?FakeOrderRepository $repository = null, ?Core $core = null): PaymentProcessor
 {
  return new PaymentProcessor(
   $repository ?? new FakeOrderRepository(),
   new InvoiceService(),
   new TransactionFactory(),
   new InvoiceSender(),
   new OrderSender(),
   $core ?? $this->core(),
   $this->logger(),
   $this->notifier
  );
 }

 /**
  * Build a payment controller.
  *
  * @param string     $class        Controller class.
  * @param array      $params       Request parameters.
  * @param Order|null $sessionOrder Last order in the checkout session.
  * @param array      $options      content, core, processor, orders, quotes, cache, ip, session.
  */
 protected function controller(string $class, array $params = [], ?Order $sessionOrder = null, array $options = []): object
 {
  $env = [
   'request' => new Http($params, $options['content'] ?? ''),
   'messages' => new FakeManager(),
   'session' => new Session($options['session'] ?? []),
   'orders' => $options['orders'] ?? new FakeOrderRepository(),
   'quotes' => $options['quotes'] ?? new FakeCartRepository(),
   'cache' => $options['cache'] ?? new FakeCache(),
   'encryptor' => new FakeEncryptor(),
  ];
  if (null !== $sessionOrder) {
   $env['session']->setData('last_real_order', $sessionOrder);
  }
  $env['core'] = $options['core'] ?? $this->core();
  $env['processor'] = $options['processor'] ?? $this->processor($env['orders'], $env['core']);
  $env['limiter'] = new RateLimiter($env['cache']);
  $env['token'] = new WebhookToken($env['encryptor']);

  $context = new Context($env['request'], new RedirectFactory(), new ResultFactory(), $env['messages'], new FakeUrl());

  $this->env = $env;

  return new $class(
   $context,
   $env['session'],
   new OrderFactory(),
   $env['orders'],
   $env['quotes'],
   $this->logger(),
   $env['core'],
   $env['token'],
   $env['processor'],
   $env['limiter'],
   new RemoteAddress($options['ip'] ?? '203.0.113.10')
  );
 }

 /** Log lines written so far. */
 protected function logLines(): string
 {
  return implode("\n", $this->logs->lines());
 }
}
