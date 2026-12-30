<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit;

use Magento\Backend\Block\Template\Context as BlockContext;
use Magento\Framework\Escaper;
use Magento\Framework\Registry;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Template;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Helper\Admin;
use Mobipaid\Mobipaid\Block\Adminhtml\Order\Creditmemo\OfflineRefundNotice;
use Mobipaid\Mobipaid\Block\Adminhtml\Order\View\Info;
use Mobipaid\Mobipaid\Block\Adminhtml\System\Config\Config;
use Mobipaid\Mobipaid\Test\TestCase;

final class TemplateTest extends TestCase
{
 private static function render(string $template, object $block): string
 {
  $escaper = new Escaper();
  ob_start();
  (static function () use ($template, $block, $escaper) {
   include MOBIPAID_MODULE_DIR . '/view/' . $template;
  })();

  return (string)ob_get_clean();
 }

 public function test_order_info_escapes_stored_values(): void
 {
  $registry = new Registry();
  $registry->register('current_order', $this->order([], [
   'mobipaid_transaction_id' => '"><script>alert(1)</script>',
   'mobipaid_status' => 'payment_accepted',
   'mobipaid_secret_key' => 'enc:secret',
  ]));
  $html = self::render('adminhtml/templates/order/view/info.phtml', new Info(new BlockContext(), $registry, new Admin(), $this->core()));

  $this->assertStringContainsString('Transaction ID :', $html);
  $this->assertStringContainsString('&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;', $html);
  $this->assertStringNotContainsString('<script>', $html);
  $this->assertStringContainsString('Order Status :', $html);
  $this->assertStringNotContainsString('secret', $html);
  $this->assertSame(2, substr_count($html, 'additional-information-item'));
 }

 /** The credit memo notice for an order; $invoice is the invoice the memo was opened from. */
 private function notice(?Order $order, ?Invoice $invoice = null): string
 {
  $registry = new Registry();
  if (null !== $order) {
   $registry->register('current_creditmemo', new DataObject(['order' => $order, 'invoice' => $invoice]));
  }

  return self::render('adminhtml/templates/order/creditmemo/offline_refund_notice.phtml', new OfflineRefundNotice(new BlockContext(), $registry, new Admin()));
 }

 public function test_offline_refund_notice_links_to_the_online_refund(): void
 {
  $paid = ['mobipaid_payment_id' => 'PAY-1'];
  $invoices = [
   new Invoice(['id' => 3, 'transaction_id' => null]),
   new Invoice(['id' => 4, 'transaction_id' => 'TRX-0', 'can_refund' => false]),
   new Invoice(['id' => 5, 'transaction_id' => 'TRX-1']),
  ];

  $html = $this->notice($this->order(['invoices' => $invoices], $paid));
  $this->assertStringContainsString('Refund Offline only records the refund in Magento. It does not return money to the customer.', $html);
  $this->assertStringContainsString('href="https://shop.example/admin/sales/order_creditmemo/start?order_id=1&amp;invoice_id=5"', $html);

  $html = $this->notice($this->order([], $paid), new Invoice(['id' => 3]));
  $this->assertStringContainsString('Refund Offline only records', $html);
  $this->assertStringNotContainsString('<a ', $html);
 }

 public function test_offline_refund_notice_is_hidden_when_it_does_not_apply(): void
 {
  $paid = ['mobipaid_payment_id' => 'PAY-1'];

  $this->assertSame('', trim($this->notice($this->order([], $paid), new Invoice(['id' => 5, 'transaction_id' => 'TRX-1']))), 'Online refund is available.');
  $this->assertSame('', trim($this->notice($this->order())), 'No Mobipaid payment.');
  $this->assertSame('', trim($this->notice($this->order([], $paid, 'checkmo'))), 'Other payment method.');
  $this->assertSame('', trim($this->notice(null)), 'No credit memo.');
 }

 public function test_offline_refund_notice_is_on_the_page_and_its_update_qty_reload(): void
 {
  foreach (['sales_order_creditmemo_new', 'sales_order_creditmemo_updateqty'] as $handle) {
   $layout = simplexml_load_file(MOBIPAID_MODULE_DIR . '/view/adminhtml/layout/' . $handle . '.xml');
   $block = $layout->xpath('//referenceContainer[@name="submit_before"]/block')[0];
   $this->assertSame(OfflineRefundNotice::class, (string)$block['class']);
   $this->assertSame('Mobipaid_Mobipaid::order/creditmemo/offline_refund_notice.phtml', (string)$block['template']);
  }
 }

 public function test_translation_files_have_the_same_strings(): void
 {
  $files = glob(MOBIPAID_MODULE_DIR . '/i18n/*.csv');
  $keys = static fn(string $file): array => array_map(static fn(string $line): string => str_getcsv($line, ',', '"', '')[0], file($file, FILE_IGNORE_NEW_LINES));
  $expected = $keys(MOBIPAID_MODULE_DIR . '/i18n/en_US.csv');

  $this->assertContains('Mobipaid could not refund this payment: %1', $expected);
  foreach ($files as $file) {
   $this->assertSame($expected, $keys($file), basename($file));
  }
 }

 public function test_refund_steps_are_escaped(): void
 {
  $html = self::render('adminhtml/templates/order/view/tab/howtorefund.phtml', new Template());

  $this->assertStringContainsString('<h2>How to execute a Full Refund?</h2>', $html);
  $this->assertStringContainsString('Sales &gt; Orders', $html);
  $this->assertSame(15, substr_count($html, '<li>'));
 }

 public function test_config_logos_use_x_magento_init_without_inline_script(): void
 {
  $html = self::render('adminhtml/templates/system/config/config.phtml', new Config(new BlockContext()));

  $this->assertMatchesRegularExpression('#^\s*<script type="text/x-magento-init">\s*(.+)\s*</script>\s*$#s', $html);
  preg_match('#>\s*(\{.+\})\s*<#s', $html, $m);
  $this->assertSame(['*' => ['Mobipaid_Mobipaid/js/config-logos' => [
   'imagesUrl' => 'https://shop.example/static/Mobipaid_Mobipaid/images',
   'methods' => ['flexible'],
  ]]], json_decode($m[1], true));
 }

 public function test_reload_cart_uses_x_magento_init(): void
 {
  $html = self::render('frontend/templates/checkout/reload_cart.phtml', new Template());

  $this->assertStringContainsString('<script type="text/x-magento-init">', $html);
  $this->assertSame(['*' => ['Mobipaid_Mobipaid/js/clear_mini_cart' => []]], json_decode(trim(strip_tags($html)), true));
 }
}
