<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit;

use Magento\Backend\Block\Template\Context as BlockContext;
use Magento\Backend\Model\Auth;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Event\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\FakeScopeConfig;
use Magento\Framework\Encryption\FakeEncryptor;
use Magento\Framework\Exception\ValidatorException;
use Magento\Framework\Model\Context as ModelContext;
use Magento\Framework\Registry;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\View\Asset\Repository;
use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Sales\Helper\Admin;
use Mobipaid\Mobipaid\Block\Adminhtml\Order\View\Info;
use Mobipaid\Mobipaid\Block\Adminhtml\Order\View\Tab\Howtorefund;
use Mobipaid\Mobipaid\Block\Adminhtml\System\Config\Config;
use Mobipaid\Mobipaid\Model\Config\Backend\AccessKey;
use Mobipaid\Mobipaid\Model\Method\Flexible;
use Mobipaid\Mobipaid\Model\PaymentConfigProvider;
use Mobipaid\Mobipaid\Model\PosLinkValidator;
use Mobipaid\Mobipaid\Observer\InvoiceRegisterObserver;
use Mobipaid\Mobipaid\Observer\QuoteSubmitSuccessObserver;
use Mobipaid\Mobipaid\Observer\RemoveAdjustments;
use Mobipaid\Mobipaid\Setup\Patch\Data\InitialInstall;
use Mobipaid\Mobipaid\Test\Doubles\FakeOrderRepository;
use Mobipaid\Mobipaid\Test\TestCase;

final class ModuleTest extends TestCase
{
 private static function observer(array $event): Observer
 {
  return new Observer(['event' => new Event($event)]);
 }

 public function test_registration_registers_the_module(): void
 {
  require MOBIPAID_MODULE_DIR . '/registration.php';

  $this->assertSame(realpath(MOBIPAID_MODULE_DIR), realpath(ComponentRegistrar::$paths['module']['Mobipaid_Mobipaid']));
 }

 public function test_invoice_observer_sets_payment_accepted_on_mobipaid_orders_only(): void
 {
  $observer = new InvoiceRegisterObserver();

  $order = $this->order();
  $observer->execute(self::observer(['order' => $order]));
  $this->assertSame('payment_accepted', $order->getStatus());

  $other = $this->order([], [], 'checkmo');
  $observer->execute(self::observer(['order' => $other]));
  $this->assertNull($other->getStatus());

  $observer->execute(self::observer([]));
 }

 public function test_quote_observer_keeps_the_cart_for_storefront_mobipaid_orders(): void
 {
  $quote = new DataObject(['payment' => new DataObject(['method' => 'mobipaid_flexible']), 'is_active' => false, 'reserved_order_id' => '1']);
  (new QuoteSubmitSuccessObserver(new Auth()))->execute(self::observer(['quote' => $quote]));
  $this->assertTrue($quote->getIsActive());
  $this->assertNull($quote->getReservedOrderId());

  $admin = new DataObject(['payment' => new DataObject(['method' => 'mobipaid_flexible']), 'is_active' => false]);
  (new QuoteSubmitSuccessObserver(new Auth(new DataObject())))->execute(self::observer(['quote' => $admin]));
  $this->assertFalse($admin->getIsActive());

  $other = new DataObject(['payment' => new DataObject(['method' => 'checkmo']), 'is_active' => false]);
  (new QuoteSubmitSuccessObserver(new Auth()))->execute(self::observer(['quote' => $other]));
  $this->assertFalse($other->getIsActive());

  (new QuoteSubmitSuccessObserver(new Auth()))->execute(self::observer([]));
 }

 public function test_remove_adjustments_adds_the_layout_handle_for_mobipaid_credit_memos(): void
 {
  $method = new class {
   public bool $partial = false;

   public function canRefundPartialPerInvoice()
   {
    return $this->partial;
   }
  };
  $order = $this->order();
  $order->getPayment()->setMethodInstance($method);
  $repository = new FakeOrderRepository([5 => $order, 6 => $this->order([], [], 'checkmo'), 7 => new DataObject()]);

  $run = function (string $action, $orderId) use ($repository): array {
   $update = new class {
    public array $handles = [];

    public function addHandle(string $handle): void
    {
     $this->handles[] = $handle;
    }
   };
   $layout = new DataObject(['update' => $update]);
   $observer = new RemoveAdjustments(new Http(['order_id' => $orderId]), $this->logger(), $repository);
   $observer->execute(self::observer(['full_action_name' => $action, 'layout' => $layout]));

   return $update->handles;
  };

  $this->assertSame(['sales_order_creditmemo_new_remove_adjustments'], $run('sales_order_creditmemo_new', '5'));
  $this->assertSame([], $run('sales_order_view', '5'));
  $this->assertSame([], $run('sales_order_creditmemo_new', '6'));
  $this->assertSame([], $run('sales_order_creditmemo_new', '7'));
  $this->assertSame([], $run('sales_order_creditmemo_new', 'abc'));
  $this->assertSame([], $run('sales_order_creditmemo_new', '0'));
  $this->assertSame([], $run('sales_order_creditmemo_new', '404'));
  $this->assertStringContainsString('credit memo check skipped', $this->logLines());

  $method->partial = true;
  $this->assertSame([], $run('sales_order_creditmemo_new', '5'));
 }

 public function test_data_patch_upserts_the_statuses(): void
 {
  $connection = $this->createMock(AdapterInterface::class);
  $connection->expects($this->exactly(2))->method('insertOnDuplicate')->willReturnCallback(function ($table, $rows, $fields) {
   if ('sales_order_status' === $table) {
    $this->assertSame(['label'], $fields);
    $this->assertSame(['status' => 'payment_accepted', 'label' => 'Payment Accepted'], $rows[2]);
   } else {
    $this->assertSame('sales_order_status_state', $table);
    $this->assertSame(['status' => 'payment_accepted', 'state' => 'processing', 'is_default' => 0, 'visible_on_front' => 1], $rows[2]);
   }
   return 3;
  });
  $setup = $this->createMock(ModuleDataSetupInterface::class);
  $setup->method('getConnection')->willReturn($connection);
  $setup->method('getTable')->willReturnArgument(0);
  $setup->expects($this->once())->method('startSetup');
  $setup->expects($this->once())->method('endSetup');

  $patch = new InitialInstall($setup);

  $this->assertSame($patch, $patch->apply());
  $this->assertSame([], $patch->getAliases());
  $this->assertSame([], InitialInstall::getDependencies());
 }

 /** An access key backend model whose POS link validator is a mock. */
 private function accessKey(array $data, PosLinkValidator $validator, array $saved = []): AccessKey
 {
  return new AccessKey(
   new ModelContext(),
   new Registry(),
   new FakeScopeConfig($saved),
   $this->createStub(TypeListInterface::class),
   new FakeEncryptor(),
   $validator,
   null,
   null,
   $data
  );
 }

 public function test_access_key_is_validated_with_mobipaid_before_it_is_encrypted(): void
 {
  $validator = $this->createMock(PosLinkValidator::class);
  $validator->expects($this->once())->method('validate')->with(self::LIVE_KEY, 'websites', 2);

  $backend = $this->accessKey(['value' => '  ' . self::LIVE_KEY . "\n", 'scope' => 'websites', 'scope_id' => '2'], $validator);

  $this->assertSame($backend, $backend->beforeSave());
  $this->assertTrue($backend->parentCalled);
  $this->assertSame(self::LIVE_KEY, $backend->getValue());
 }

 public function test_masked_access_key_checks_the_saved_key_again(): void
 {
  $validator = $this->createMock(PosLinkValidator::class);
  $validator->expects($this->once())->method('validate')->with(self::TEST_KEY, 'default', 0);
  $path = 'general/mobipaid_settings/access_key';
  $saved = [$path => (new FakeEncryptor())->encrypt(self::TEST_KEY)];

  $backend = $this->accessKey(['value' => '******', 'path' => $path], $validator, $saved);

  $this->assertSame($backend, $backend->beforeSave());
  $this->assertSame('******', $backend->getValue());
 }

 public function test_empty_access_key_is_saved_without_calling_mobipaid(): void
 {
  $validator = $this->createMock(PosLinkValidator::class);
  $validator->expects($this->never())->method('validate');

  $backend = $this->accessKey(['value' => ''], $validator);

  $this->assertSame($backend, $backend->beforeSave());
  $this->assertTrue($backend->parentCalled);
 }

 public function test_malformed_or_refused_access_key_is_not_saved(): void
 {
  $validator = $this->createMock(PosLinkValidator::class);
  $validator->expects($this->never())->method('validate');
  $backend = $this->accessKey(['value' => 'bad key <script>'], $validator);
  try {
   $backend->beforeSave();
   $this->fail('Invalid key was accepted.');
  } catch (ValidatorException $e) {
   $this->assertStringContainsString('access key is not valid', $e->getMessage());
   $this->assertFalse($backend->parentCalled);
  }

  $refusing = $this->createStub(PosLinkValidator::class);
  $refusing->method('validate')->willThrowException(new ValidatorException(__('Mobipaid rejected the access key: %1', 'suspended')));
  $backend = $this->accessKey(['value' => self::LIVE_KEY], $refusing);
  try {
   $backend->beforeSave();
   $this->fail('Refused key was accepted.');
  } catch (ValidatorException $e) {
   $this->assertSame('Mobipaid rejected the access key: suspended', $e->getMessage());
   $this->assertFalse($backend->parentCalled, 'Nothing is encrypted or saved.');
  }
 }

 public function test_config_provider_adds_logos_of_available_methods(): void
 {
  $method = $this->createStub(Flexible::class);
  $method->method('isAvailable')->willReturn(true);
  $method->method('getLogo')->willReturn('flexible.png');
  $method->method('getPaymentMethodDescription')->willReturn('Cards');
  $assets = new Repository();

  $provider = new PaymentConfigProvider(new PaymentHelper(['mobipaid_flexible' => $method]), $assets, new Http([], '', true), $method);

  $this->assertSame(['payment' => ['mobipaid' => ['logos' => ['mobipaid_flexible' => [
   'url' => 'https://shop.example/static/Mobipaid_Mobipaid/images/flexible.png',
   'height' => '50px',
   'display' => 'block',
   'description' => 'Cards',
  ]]]]], $provider->getConfig());
  $this->assertSame(['_secure' => true], $assets->calls[0][1]);
  $this->assertSame(['_secure' => false], $provider->createAsset('x', ['_secure' => false]) ? $assets->calls[1][1] : null);
 }

 public function test_config_provider_skips_unavailable_or_unknown_methods(): void
 {
  $method = $this->createStub(Flexible::class);
  $method->method('isAvailable')->willReturn(false);

  $this->assertSame([], (new PaymentConfigProvider(new PaymentHelper(['mobipaid_flexible' => $method]), new Repository(), new Http(), $method))->getConfig());
  $this->assertSame([], (new PaymentConfigProvider(new PaymentHelper(), new Repository(), new Http(), $method))->getConfig());
 }

 public function test_config_block_renders_its_template_without_scope_labels(): void
 {
  $block = new Config(new BlockContext());
  (new \ReflectionMethod(Config::class, '_prepareLayout'))->invoke($block);
  $this->assertSame(Config::JS_TEMPLATE, $block->getTemplate());

  $element = new AbstractElement(['scope' => 'store', 'can_use_website_value' => 1, 'can_use_default_value' => 1]);
  $this->assertSame('<tr><template:' . Config::JS_TEMPLATE . '></tr>', $block->render($element));
  $this->assertSame([], $element->getData());

  $custom = new Config(new BlockContext());
  $custom->setTemplate('custom.phtml');
  (new \ReflectionMethod(Config::class, '_prepareLayout'))->invoke($custom);
  $this->assertSame('custom.phtml', $custom->getTemplate());
 }

 public function test_info_block_returns_only_the_displayed_fields(): void
 {
  $registry = new Registry();
  $registry->register('current_order', $this->order([], [
   'mobipaid_transaction_id' => 'TRX-1',
   'mobipaid_status' => 'payment_accepted',
   'mobipaid_payment_id' => '',
   'mobipaid_secret_key' => 'enc:secret',
   'mobipaid_amount' => ['x'],
  ]));
  $block = new Info(new BlockContext(), $registry, new Admin(), $this->core());

  $this->assertSame(['mobipaid_transaction_id' => 'TRX-1', 'mobipaid_status' => 'payment_accepted'], $block->getDisplayedInfo());
  $this->assertSame('TRX-1', $block->getAdditionalInfo('mobipaid_transaction_id'));
  $this->assertArrayHasKey('mobipaid_secret_key', $block->getAllAdditionalInfo());
  $this->assertSame('South Africa', $block->getCountryNameByIsoCode('ZAF'));
 }

 public function test_refund_tab_is_shown_only_for_mobipaid_orders(): void
 {
  $tab = static function ($order): Howtorefund {
   $registry = new Registry();
   if (null !== $order) {
    $registry->register('current_order', $order);
   }
   return new Howtorefund(new BlockContext(), $registry, new Admin());
  };

  $block = $tab($this->order());
  $this->assertTrue($block->canShowTab());
  $this->assertFalse($block->isHidden());
  $this->assertSame('How to execute a Refund?', (string)$block->getTabLabel());
  $this->assertSame('How to execute a Refund?', (string)$block->getTabTitle());
  $this->assertSame('Mobipaid_Mobipaid::order/view/tab/howtorefund.phtml', $block->getTemplate());

  $this->assertFalse($tab($this->order([], [], 'checkmo'))->canShowTab());
  $this->assertFalse($tab(new DataObject())->canShowTab());
  $this->assertFalse($tab(null)->canShowTab());
 }
}
