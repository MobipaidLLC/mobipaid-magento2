/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */
define([
 "uiComponent",
 "Magento_Checkout/js/model/payment/renderer-list",
], function (Component, rendererList) {
 "use strict";

 rendererList.push({
  type: "mobipaid_flexible",
  component:
   "Mobipaid_Mobipaid/js/view/payment/method-renderer/mobipaid-method",
 });

 return Component.extend({});
});
