/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */
define([
 "jquery",
 "Magento_Checkout/js/view/payment/default",
 "Mobipaid_Mobipaid/js/action/set-payment-method",
], function ($, Component, setPaymentMethodAction) {
 "use strict";

 /**
  * Logo settings used when the checkout config has none.
  */
 var NO_LOGO = { url: "", height: "", display: "none", description: "" };

 return Component.extend({
  defaults: {
   template: "Mobipaid_Mobipaid/payment/mobipaid-method",
  },

  /**
   * Save the payment method and open the Mobipaid payment form.
   *
   * Replaces the default place order action, because the
   * payment itself happens on the Mobipaid payment page.
   *
   * @return {boolean} Always false, to stop the default action.
   */
  placeOrderAction: function () {
   this.selectPaymentMethod();
   setPaymentMethodAction(this.messageContainer, { method: this.getCode() });

   return false;
  },

  /**
   * Get the logo settings of this method.
   *
   * Read from window.checkoutConfig.payment.mobipaid.logos; a method
   * without settings shows its title instead of a logo.
   *
   * @return {{url: string, height: string, display: string, description: string}} Logo settings.
   */
  getLogos: function () {
   var config =
    window.checkoutConfig &&
    window.checkoutConfig.payment &&
    window.checkoutConfig.payment.mobipaid;
   var logos = config && config.logos ? config.logos[this.getCode()] : null;

   return logos || NO_LOGO;
  },

  /**
   * Reload the checkout when the shipping step continues.
   *
   * The payment step must show the totals of the new shipping
   * method, so the page is reloaded on the payment section.
   *
   * @return {boolean} Always false.
   */
  initMobipaid: function () {
   $("[data-role=opc-continue]")
    .off("click.mobipaid")
    .on("click.mobipaid", function () {
     window.location.assign(window.location.href.split("#")[0] + "#payment");
     window.location.reload();
    });

   return false;
  },
 });
});
