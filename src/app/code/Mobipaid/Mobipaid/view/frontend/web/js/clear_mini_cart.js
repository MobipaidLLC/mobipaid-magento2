/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */
define(["Magento_Customer/js/customer-data"], function (customerData) {
 "use strict";

 /**
  * Refresh the mini cart after a Mobipaid payment.
  *
  * The quote changes on the server while the customer pays,
  * so the cached cart section is dropped and loaded again.
  *
  * @return {void}
  */
 function reloadCart() {
  var sections = ["cart"];

  customerData.invalidate(sections);
  customerData.reload(sections, true);
 }

 return reloadCart;
});
