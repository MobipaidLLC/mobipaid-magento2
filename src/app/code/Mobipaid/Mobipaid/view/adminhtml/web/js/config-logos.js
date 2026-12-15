/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */
define(["jquery"], function ($) {
 "use strict";

 /**
  * Allowed characters of a payment method suffix.
  */
 var METHOD_PATTERN = /^[a-z0-9_]+$/;

 /**
  * Add the Mobipaid logo to each payment method heading.
  *
  * Called by x-magento-init from system/config/config.phtml; headings
  * that are missing or already have a logo are skipped.
  *
  * @param {{imagesUrl: string, methods: string[]}} config Widget config.
  * @return {void}
  */
 function addLogos(config) {
  (config.methods || []).forEach(function (method) {
   var heading = METHOD_PATTERN.test(method)
    ? $("#mobipaid_mobipaid_payments_mobipaid_" + method + "-head")
    : $();

   if (!heading.length || heading.find(".mobipaid-logo").length) {
    return;
   }

   var logo = $("<div/>", { class: "mobipaid-logo" }).css({
    width: "200px",
    "text-align": "center",
    "vertical-align": "middle",
    display: "inline-block",
   });

   $("<img/>", {
    src: config.imagesUrl + "/" + method + ".png",
    alt: "Mobipaid",
   })
    .css("height", "40px")
    .appendTo(logo);

   heading.prepend(logo);
  });
 }

 return addLogos;
});
