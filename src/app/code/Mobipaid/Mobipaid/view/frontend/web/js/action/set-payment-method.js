/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */
define([
 "underscore",
 "Magento_Checkout/js/model/quote",
 "Magento_Checkout/js/model/url-builder",
 "mage/storage",
 "mage/url",
 "Magento_Checkout/js/model/error-processor",
 "Magento_Customer/js/model/customer",
 "Magento_Checkout/js/model/full-screen-loader",
], function (
 _,
 quote,
 urlBuilder,
 storage,
 url,
 errorProcessor,
 customer,
 fullScreenLoader,
) {
 "use strict";

 /**
  * Remove Knockout template flags from the payment data.
  *
  * The REST API rejects unknown fields, so every __disableTmpl
  * key is removed at any depth before the data is sent.
  *
  * @param {Object|Array} data Payment data.
  * @return {Object|Array} The same object without __disableTmpl keys.
  */
 function filterTemplateData(data) {
  return _.each(data, function (value, key, list) {
   if (_.isArray(value) || _.isObject(value)) {
    list[key] = filterTemplateData(value);
   }

   if (key === "__disableTmpl") {
    delete list[key];
   }
  });
 }

 /**
  * Place the order and open the Mobipaid payment form.
  *
  * Guests and signed-in customers use their own REST endpoint; on success
  * the browser goes to mobipaid/payment/form, on error the message is shown.
  *
  * @param {Object} messageContainer Checkout message container.
  * @param {Object} paymentData Selected payment method data.
  * @return {Object} jQuery promise of the REST call.
  */
 function setPaymentMethod(messageContainer, paymentData) {
  var serviceUrl;
  var payload = {
   cartId: quote.getQuoteId(),
   paymentMethod: filterTemplateData(paymentData),
   billingAddress: quote.billingAddress(),
  };

  if (customer.isLoggedIn()) {
   serviceUrl = urlBuilder.createUrl("/carts/mine/payment-information", {});
  } else {
   serviceUrl = urlBuilder.createUrl(
    "/guest-carts/:quoteId/payment-information",
    {
     quoteId: quote.getQuoteId(),
    },
   );
   payload.email = quote.guestEmail;
  }

  fullScreenLoader.startLoader();

  return storage
   .post(serviceUrl, JSON.stringify(payload))
   .done(function () {
    window.location.replace(url.build("mobipaid/payment/form"));
   })
   .fail(function (response) {
    errorProcessor.process(response, messageContainer);
    fullScreenLoader.stopLoader();
   });
 }

 return setPaymentMethod;
});
