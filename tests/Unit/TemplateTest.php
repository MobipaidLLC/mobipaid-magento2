<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Unit;

use Magento\Backend\Block\Template\Context as BlockContext;
use Magento\Framework\Escaper;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Sales\Helper\Admin;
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
