/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */
require(["jquery", "domReady!"], function ($) {
 "use strict";

 /**
  * Credit memo fields the Mobipaid refund API does not support.
  */
 var LOCKED_FIELDS = [
  "adjustment_positive",
  "adjustment_negative",
  "shipping_amount",
 ];

 /**
  * Disable the unsupported credit memo fields.
  *
  * Runs on page load and after every AJAX update, because
  * "Update Qty's" renders the totals block again.
  *
  * @return {void}
  */
 function lockFields() {
  LOCKED_FIELDS.forEach(function (id) {
   var field = document.getElementById(id);

   if (field) {
    field.disabled = true;
   }
  });
 }

 lockFields();
 $(document).on("ajaxComplete", lockFields);
});
