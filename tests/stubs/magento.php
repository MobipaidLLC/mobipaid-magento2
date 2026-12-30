<?php

/**
 * Minimal Magento doubles for the unit tests.
 *
 * Only the classes, interfaces and methods the Mobipaid module calls exist here,
 * with simple working behaviour (data objects, recorded calls), so the module can
 * be tested without a Magento installation, database or network.
 */

// phpcs:ignoreFile

namespace {
 if (!function_exists('__')) {
  function __($text, ...$args)
  {
   return new \Magento\Framework\Phrase((string)$text, $args);
  }
 }
}

namespace Magento\Framework {
 class Phrase implements \JsonSerializable
 {
  public function __construct(private string $text, private array $arguments = []) {}

  public function getText(): string
  {
   return $this->text;
  }

  public function getArguments(): array
  {
   return $this->arguments;
  }

  public function render(): string
  {
   $text = $this->text;
   foreach (array_values($this->arguments) as $i => $argument) {
    $text = str_replace('%' . ($i + 1), (string)$argument, $text);
   }
   return $text;
  }

  public function __toString(): string
  {
   return $this->render();
  }

  public function jsonSerialize(): string
  {
   return $this->render();
  }
 }

 class DataObject
 {
  protected $_data = [];

  public function __construct(array $data = [])
  {
   $this->_data = $data;
  }

  public function getData($key = '', $index = null)
  {
   if ('' === $key) {
    return $this->_data;
   }
   return $this->_data[$key] ?? null;
  }

  public function setData($key, $value = null)
  {
   if (is_array($key)) {
    $this->_data = $key;
   } else {
    $this->_data[$key] = $value;
   }
   return $this;
  }

  public function unsetData($key = null)
  {
   unset($this->_data[$key]);
   return $this;
  }

  public function hasData($key = '')
  {
   return array_key_exists($key, $this->_data);
  }

  public function __call($method, $args)
  {
   $key = strtolower((string)preg_replace('/(.)([A-Z])/', '$1_$2', substr($method, 3)));
   switch (substr($method, 0, 3)) {
    case 'get':
     return $this->getData($key);
    case 'set':
     return $this->setData($key, $args[0] ?? null);
    case 'uns':
     return $this->unsetData($key);
    case 'has':
     return $this->hasData($key);
   }
   throw new \BadMethodCallException('Invalid method ' . static::class . '::' . $method);
  }
 }

 class Registry
 {
  private array $registry = [];

  public function registry($key)
  {
   return $this->registry[$key] ?? null;
  }

  public function register($key, $value): void
  {
   $this->registry[$key] = $value;
  }
 }

 class Escaper
 {
  public function escapeHtml($data, $allowedTags = null)
  {
   return htmlspecialchars((string)$data, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  }

  public function escapeUrl($data)
  {
   return htmlspecialchars((string)$data, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  }
 }

 interface UrlInterface
 {
  public function getUrl($routePath = null, $routeParams = null);
 }
}

namespace Magento\Framework\Notification {
 interface NotifierInterface
 {
  public function addMajor($title, $description, $url = '', $isInternal = true);
 }
}

namespace Magento\Framework\Exception {

 use Magento\Framework\Phrase;

 class LocalizedException extends \Exception
 {
  private Phrase $phrase;

  public function __construct(Phrase $phrase, ?\Exception $cause = null, $code = 0)
  {
   $this->phrase = $phrase;
   parent::__construct($phrase->render(), (int)$code, $cause);
  }

  public function getRawMessage()
  {
   return $this->phrase->getText();
  }
 }

 class NoSuchEntityException extends LocalizedException {}

 class ValidatorException extends LocalizedException {}
}

namespace Magento\Framework\App {
 interface RequestInterface
 {
  public function getParam($key, $defaultValue = null);

  public function getParams();

  public function isSecure();
 }

 interface CacheInterface
 {
  public function load($identifier);

  public function save($data, $identifier, $tags = [], $lifeTime = null);
 }

 interface ProductMetadataInterface
 {
  public function getVersion();
 }

 interface ActionInterface
 {
  public function execute();
 }

 interface CsrfAwareActionInterface
 {
  public function createCsrfValidationException(RequestInterface $request): ?Request\InvalidRequestException;

  public function validateForCsrf(RequestInterface $request): ?bool;
 }
}

namespace Magento\Framework\App\Request {
 class InvalidRequestException extends \RuntimeException {}

 class Http implements \Magento\Framework\App\RequestInterface
 {
  public function __construct(public array $params = [], public string $content = '', public bool $secure = true) {}

  public function getParam($key, $defaultValue = null)
  {
   return $this->params[$key] ?? $defaultValue;
  }

  public function getParams()
  {
   return $this->params;
  }

  public function isSecure()
  {
   return $this->secure;
  }

  public function getContent()
  {
   return $this->content;
  }
 }
}

namespace Magento\Framework\App\Config {
 interface ScopeConfigInterface
 {
  public function getValue($path, $scopeType = 'default', $scopeCode = null);

  public function isSetFlag($path, $scopeType = 'default', $scopeCode = null);
 }

 class FakeScopeConfig implements ScopeConfigInterface
 {
  public array $calls = [];

  public function __construct(public array $values = []) {}

  public function getValue($path, $scopeType = 'default', $scopeCode = null)
  {
   $this->calls[] = [$path, $scopeType, $scopeCode];
   return $this->values[$path] ?? null;
  }

  public function isSetFlag($path, $scopeType = 'default', $scopeCode = null)
  {
   return (bool)$this->getValue($path, $scopeType, $scopeCode);
  }
 }
}

namespace Magento\Framework\App\Helper {
 class Context {}

 abstract class AbstractHelper
 {
  public function __construct(Context $context) {}
 }
}

namespace Magento\Framework\App\Action {

 use Magento\Framework\App\ActionInterface;

 interface HttpGetActionInterface extends ActionInterface {}

 interface HttpPostActionInterface extends ActionInterface {}

 class Context
 {
  public function __construct(
   public \Magento\Framework\App\RequestInterface $request,
   public \Magento\Framework\Controller\Result\RedirectFactory $resultRedirectFactory,
   public \Magento\Framework\Controller\ResultFactory $resultFactory,
   public \Magento\Framework\Message\ManagerInterface $messageManager,
   public \Magento\Framework\UrlInterface $url
  ) {}
 }

 abstract class Action implements ActionInterface
 {
  protected $_request;
  protected $resultRedirectFactory;
  protected $resultFactory;
  protected $messageManager;
  protected $_url;

  public function __construct(Context $context)
  {
   $this->_request = $context->request;
   $this->resultRedirectFactory = $context->resultRedirectFactory;
   $this->resultFactory = $context->resultFactory;
   $this->messageManager = $context->messageManager;
   $this->_url = $context->url;
  }

  public function getRequest()
  {
   return $this->_request;
  }
 }
}

namespace Magento\Framework\Controller {
 class ResultFactory
 {
  public const TYPE_RAW = 'raw';

  public function create($type, array $arguments = [])
  {
   return new Result\Raw();
  }
 }
}

namespace Magento\Framework\Controller\Result {
 class Redirect
 {
  public ?string $path = null;
  public array $params = [];
  public ?string $url = null;

  public function setPath($path, array $params = [])
  {
   $this->path = $path;
   $this->params = $params;
   return $this;
  }

  public function setUrl($url)
  {
   $this->url = $url;
   return $this;
  }
 }

 class RedirectFactory
 {
  public function create(array $data = [])
  {
   return new Redirect();
  }
 }

 class Raw
 {
  public int $code = 200;
  public array $headers = [];
  public string $contents = '';

  public function setHttpResponseCode($httpCode)
  {
   $this->code = $httpCode;
   return $this;
  }

  public function setHeader($name, $value, $replace = false)
  {
   $this->headers[$name] = $value;
   return $this;
  }

  public function setContents($contents)
  {
   $this->contents = $contents;
   return $this;
  }
 }
}

namespace Magento\Framework\Message {
 interface ManagerInterface
 {
  public function addErrorMessage($message, $group = null);

  public function addWarningMessage($message, $group = null);
 }

 class FakeManager implements ManagerInterface
 {
  public array $errors = [];
  public array $warnings = [];

  public function addErrorMessage($message, $group = null)
  {
   $this->errors[] = (string)$message;
   return $this;
  }

  public function addWarningMessage($message, $group = null)
  {
   $this->warnings[] = (string)$message;
   return $this;
  }
 }
}

namespace Magento\Framework\Encryption {
 interface EncryptorInterface
 {
  public function encrypt($data);

  public function decrypt($data);
 }

 class FakeEncryptor implements EncryptorInterface
 {
  public function encrypt($data)
  {
   return 'enc:' . base64_encode((string)$data);
  }

  public function decrypt($data)
  {
   return str_starts_with((string)$data, 'enc:') ? (string)base64_decode(substr((string)$data, 4)) : '';
  }
 }
}

namespace Magento\Framework\HTTP {
 class Header
 {
  public function __construct(public string $host = 'shop.example') {}

  public function getHttpHost($clean = true)
  {
   return $this->host;
  }
 }
}

namespace Magento\Framework\HTTP\PhpEnvironment {
 class RemoteAddress
 {
  public function __construct(public string|false $address = '203.0.113.10') {}

  public function getRemoteAddress($ipToLong = false)
  {
   return $this->address;
  }
 }
}

namespace Magento\Framework\HTTP\Client {
 class Curl
 {
  public array $calls = [];
  public array $options = [];
  public array $headers = [];
  public int $timeout = 0;
  public int $status = 0;
  public string $body = '';

  public function __construct(private ?\Closure $responder = null) {}

  public function setTimeout($value)
  {
   $this->timeout = (int)$value;
  }

  public function setOptions($arr)
  {
   $this->options = $arr;
  }

  public function setHeaders($headers)
  {
   $this->headers = $headers;
  }

  public function get($uri)
  {
   $this->request('GET', $uri, null);
  }

  public function post($uri, $params)
  {
   $this->request('POST', $uri, $params);
  }

  public function getStatus()
  {
   return $this->status;
  }

  public function getBody()
  {
   return $this->body;
  }

  private function request(string $method, string $uri, $params): void
  {
   $this->calls[] = [$method, $uri, $params];
   [$this->status, $this->body] = ($this->responder)($method, $uri, $params);
  }
 }

 class CurlFactory
 {
  public array $clients = [];

  public function __construct(private ?\Closure $responder = null) {}

  public function create(array $data = [])
  {
   return $this->clients[] = new Curl($this->responder);
  }
 }
}

namespace Magento\Framework\Locale {
 class TranslatedLists
 {
  public function getCountryTranslation($value, $locale = null)
  {
   return ['ID' => 'Indonesia', 'ZA' => 'South Africa'][$value] ?? '';
  }
 }

 interface ResolverInterface
 {
  public function getLocale();
 }
}

namespace Magento\Framework\Logger\Handler {
 class Base
 {
  protected $fileName;
  protected $loggerType = 100;

  public function getFileName()
  {
   return $this->fileName;
  }

  public function getLoggerType()
  {
   return $this->loggerType;
  }
 }
}

namespace Magento\Framework\Event {
 interface ObserverInterface
 {
  public function execute(Observer $observer);
 }

 class Event extends \Magento\Framework\DataObject {}

 class Observer extends \Magento\Framework\DataObject
 {
  public function getEvent()
  {
   return $this->getData('event');
  }
 }
}

namespace Magento\Framework\DB {
 class Transaction
 {
  public array $objects = [];
  public bool $saved = false;

  public function __construct(private ?\Closure $onSave = null, private ?\Throwable $saveError = null) {}

  public function addObject($object, $alias = '')
  {
   $this->objects[] = $object;
   return $this;
  }

  public function save()
  {
   if (null !== $this->saveError) {
    throw $this->saveError;
   }
   if (null !== $this->onSave) {
    ($this->onSave)();
   }
   $this->saved = true;
   return $this;
  }
 }

 class TransactionFactory
 {
  public array $created = [];
  public ?\Closure $onSave = null;
  public ?\Throwable $saveError = null;

  public function create(array $data = [])
  {
   return $this->created[] = new Transaction($this->onSave, $this->saveError);
  }
 }
}

namespace Magento\Framework\DB\Adapter {
 interface AdapterInterface
 {
  public function insertOnDuplicate($table, array $data, array $fields = []);
 }
}

namespace Magento\Framework\Setup {
 interface ModuleDataSetupInterface
 {
  public function getConnection();

  public function getTable($tableName);

  public function startSetup();

  public function endSetup();
 }
}

namespace Magento\Framework\Setup\Patch {
 interface DataPatchInterface
 {
  public function apply();

  public function getAliases();

  public static function getDependencies();
 }
}

namespace Magento\Framework\Component {
 class ComponentRegistrar
 {
  public const MODULE = 'module';
  public static array $paths = [];

  public static function register($type, $componentName, $path)
  {
   self::$paths[$type][$componentName] = $path;
  }
 }
}

namespace Magento\Framework\Api {
 class ExtensionAttributesFactory {}

 class AttributeValueFactory {}
}

namespace Magento\Framework\Model {
 class Context {}
}

namespace Magento\Framework\Model\ResourceModel {
 abstract class AbstractResource {}
}

namespace Magento\Framework\Data\Collection {
 abstract class AbstractDb {}
}

namespace Magento\Framework\Data\Form\Element {
 class AbstractElement extends \Magento\Framework\DataObject {}
}

namespace Magento\Framework\View\Asset {
 class File
 {
  public function __construct(private string $url) {}

  public function getUrl()
  {
   return $this->url;
  }
 }

 class Repository
 {
  public array $calls = [];

  public function createAsset($fileId, array $params = [])
  {
   $this->calls[] = [$fileId, $params];
   return new File('https://shop.example/static/' . str_replace('::', '/', $fileId));
  }
 }
}

namespace Magento\Framework\View\Element {
 class Template extends \Magento\Framework\DataObject
 {
  protected $_template;

  public function getTemplate()
  {
   return $this->_template;
  }

  public function setTemplate($template)
  {
   $this->_template = $template;
   return $this;
  }

  public function getViewFileUrl($fileId, array $params = [])
  {
   return 'https://shop.example/static/' . str_replace('::', '/', $fileId);
  }

  protected function _prepareLayout()
  {
   return $this;
  }

  protected function _toHtml()
  {
   return '<template:' . $this->_template . '>';
  }
 }
}

namespace Magento\Backend\Block\Template {
 class Context {}
}

namespace Magento\Backend\Block {
 class Template extends \Magento\Framework\View\Element\Template
 {
  public function __construct(Template\Context $context, array $data = [])
  {
   parent::__construct($data);
  }

  public function getUrl($route = '', $params = [])
  {
   return 'https://shop.example/admin/' . $route . '?' . http_build_query($params);
  }
 }
}

namespace Magento\Backend\Block\Widget\Tab {
 interface TabInterface
 {
  public function getTabLabel();

  public function getTabTitle();

  public function canShowTab();

  public function isHidden();
 }
}

namespace Magento\Backend\Model {
 class Auth
 {
  public function __construct(public $user = null) {}

  public function getUser()
  {
   return $this->user;
  }
 }
}

namespace Magento\Config\Block\System\Config\Form {
 class Field extends \Magento\Backend\Block\Template
 {
  public function render(\Magento\Framework\Data\Form\Element\AbstractElement $element)
  {
   return '<tr>' . $this->_getElementHtml($element) . '</tr>';
  }

  protected function _getElementHtml(\Magento\Framework\Data\Form\Element\AbstractElement $element)
  {
   return '';
  }
 }
}

namespace Magento\Framework\App\Cache {
 interface TypeListInterface {}
}

namespace Magento\Config\Model\Config\Backend {
 class Encrypted extends \Magento\Framework\DataObject
 {
  public bool $parentCalled = false;

  protected $_config;

  protected $_encryptor;

  public function __construct(
   \Magento\Framework\Model\Context $context,
   \Magento\Framework\Registry $registry,
   \Magento\Framework\App\Config\ScopeConfigInterface $config,
   \Magento\Framework\App\Cache\TypeListInterface $cacheTypeList,
   \Magento\Framework\Encryption\EncryptorInterface $encryptor,
   ?\Magento\Framework\Model\ResourceModel\AbstractResource $resource = null,
   ?\Magento\Framework\Data\Collection\AbstractDb $resourceCollection = null,
   array $data = []
  ) {
   $this->_config = $config;
   $this->_encryptor = $encryptor;
   parent::__construct($data);
  }

  /** Same lookup as Magento's Value::getOldValue(). */
  public function getOldValue()
  {
   return (string)$this->_config->getValue($this->getPath(), $this->getScope() ?: 'default', $this->getScopeCode());
  }

  public function beforeSave()
  {
   $this->parentCalled = true;
   return $this;
  }
 }
}

namespace Magento\Checkout\Model {
 interface ConfigProviderInterface
 {
  public function getConfig();
 }

 class Session extends \Magento\Framework\DataObject
 {
  public function getData($key = '', $clear = false)
  {
   $value = parent::getData($key);
   if ($clear) {
    $this->unsetData($key);
   }
   return $value;
  }

  public function getLastRealOrder()
  {
   return $this->_data['last_real_order'] ?? new \Magento\Sales\Model\Order();
  }
 }
}

namespace Magento\Payment\Model {
 interface InfoInterface
 {
  public function setAdditionalInformation($key, $value = null);

  public function getAdditionalInformation($key = null);

  public function getMethodInstance();
 }
}

namespace Magento\Payment\Model\Method {
 class Logger {}

 abstract class AbstractMethod extends \Magento\Framework\DataObject
 {
  public const ACTION_ORDER = 'order';
  public const ACTION_AUTHORIZE = 'authorize';

  protected $_code;
  protected $_isInitializeNeeded = false;
  protected $_canCapture = false;
  protected $_canRefund = false;
  protected $_canRefundInvoicePartial = false;
  protected $_scopeConfig;

  public function __construct(
   \Magento\Framework\Model\Context $context,
   \Magento\Framework\Registry $registry,
   \Magento\Framework\Api\ExtensionAttributesFactory $extensionFactory,
   \Magento\Framework\Api\AttributeValueFactory $customAttributeFactory,
   \Magento\Payment\Helper\Data $paymentData,
   \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig,
   Logger $logger,
   ?\Magento\Framework\Model\ResourceModel\AbstractResource $resource = null,
   ?\Magento\Framework\Data\Collection\AbstractDb $resourceCollection = null,
   array $data = []
  ) {
   parent::__construct($data);
   $this->_scopeConfig = $scopeConfig;
  }

  public function getCode()
  {
   return $this->_code;
  }

  public function getConfigData($field, $storeId = null)
  {
   return $this->_scopeConfig->getValue('payment/' . $this->_code . '/' . $field, 'store', $storeId);
  }

  public function getInfoInstance()
  {
   return $this->getData('info_instance');
  }

  public function getStore()
  {
   return $this->getData('store');
  }

  public function canRefundPartialPerInvoice()
  {
   return $this->_canRefundInvoicePartial;
  }

  public function isAvailable(?\Magento\Quote\Api\Data\CartInterface $quote = null)
  {
   return true;
  }
 }
}

namespace Magento\Payment\Helper {
 class Data
 {
  public function __construct(public array $methods = []) {}

  public function getMethodInstance($code)
  {
   if (!isset($this->methods[$code])) {
    throw new \Magento\Framework\Exception\LocalizedException(__('The payment method you requested is not available.'));
   }
   return $this->methods[$code];
  }
 }
}

namespace Magento\Quote\Api\Data {
 interface CartInterface
 {
  public function getStoreId();
 }
}

namespace Magento\Quote\Api {
 interface CartRepositoryInterface
 {
  public function get($cartId, array $sharedStoreIds = []);

  public function save($quote);
 }
}

namespace Magento\Sales\Api {
 interface OrderRepositoryInterface
 {
  public function get($id);

  public function save($entity);
 }
}

namespace Magento\Sales\Model {
 class Order extends \Magento\Framework\DataObject
 {
  public const STATE_NEW = 'new';
  public const STATE_PENDING_PAYMENT = 'pending_payment';
  public const STATE_PROCESSING = 'processing';
  public const STATE_COMPLETE = 'complete';
  public const STATE_CLOSED = 'closed';
  public const STATE_CANCELED = 'canceled';

  public static array $registry = [];
  public array $comments = [];
  public ?\Throwable $cancelError = null;

  public function loadByIncrementId($incrementId)
  {
   return self::$registry[$incrementId] ?? $this;
  }

  public function getPayment()
  {
   return $this->getData('payment');
  }

  public function canCancel()
  {
   return $this->getData('can_cancel') ?? !in_array($this->getState(), [self::STATE_CANCELED, self::STATE_COMPLETE, self::STATE_CLOSED], true);
  }

  public function cancel()
  {
   if (null !== $this->cancelError) {
    throw $this->cancelError;
   }
   $this->setState(self::STATE_CANCELED);
   return $this;
  }

  public function isCanceled()
  {
   return self::STATE_CANCELED === $this->getState();
  }

  public function getInvoiceCollection()
  {
   return $this->getData('invoices') ?? [];
  }

  public function hasInvoices()
  {
   return (bool)$this->getData('has_invoices');
  }

  public function addStatusHistoryComment($comment, $status = false)
  {
   $this->comments[] = (string)$comment;
   return $this;
  }

  public function getAllItems()
  {
   return $this->getData('items') ?? [];
  }
 }

 class OrderFactory
 {
  public function create(array $data = [])
  {
   return new Order($data);
  }
 }
}

namespace Magento\Sales\Model\Order {
 class Payment extends \Magento\Framework\DataObject implements \Magento\Payment\Model\InfoInterface
 {
  private array $additionalInformation = [];

  public function setAdditionalInformation($key, $value = null)
  {
   $this->additionalInformation[$key] = $value;
   return $this;
  }

  public function getAdditionalInformation($key = null)
  {
   return null === $key ? $this->additionalInformation : ($this->additionalInformation[$key] ?? null);
  }

  public function getMethodInstance()
  {
   return $this->getData('method_instance');
  }
 }

 class Invoice extends \Magento\Framework\DataObject
 {
  public const CAPTURE_ONLINE = 'online';
  public bool $registered = false;

  public function canRefund()
  {
   return $this->getData('can_refund') ?? true;
  }

  public function register()
  {
   $this->registered = true;
   return $this;
  }
 }

 class Item extends \Magento\Framework\DataObject {}
}

namespace Magento\Sales\Model\Order\Email\Sender {
 class OrderSender
 {
  public function send($order, $forceSyncMode = false)
  {
   return true;
  }
 }

 class InvoiceSender
 {
  public function send($invoice, $forceSyncMode = false)
  {
   return true;
  }
 }
}

namespace Magento\Sales\Model\Service {
 class InvoiceService
 {
  public function prepareInvoice($order, array $orderItemsQtyToInvoice = [])
  {
   return new \Magento\Sales\Model\Order\Invoice(['order' => $order]);
  }
 }
}

namespace Magento\Sales\Helper {
 class Admin {}
}

namespace Magento\Sales\Block\Adminhtml\Order {
 class AbstractOrder extends \Magento\Backend\Block\Template
 {
  public function __construct(
   \Magento\Backend\Block\Template\Context $context,
   protected \Magento\Framework\Registry $_coreRegistry,
   \Magento\Sales\Helper\Admin $adminHelper,
   array $data = []
  ) {
   parent::__construct($context, $data);
  }

  public function getOrder()
  {
   $order = $this->_coreRegistry->registry('current_order');
   if (null === $order) {
    throw new \Magento\Framework\Exception\LocalizedException(__('We can\'t get the order instance right now.'));
   }
   return $order;
  }
 }
}

namespace Magento\Store\Model {
 class ScopeInterface
 {
  public const SCOPE_STORE = 'store';
 }

 interface StoreManagerInterface
 {
  public function getStore($storeId = null);

  public function getStores($withDefault = false, $codeKey = false);
 }
}
