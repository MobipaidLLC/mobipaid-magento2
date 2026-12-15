/**
 * Tests for the checkout scripts: payment renderer, method renderer,
 * set-payment-method action and mini cart reload.
 *
 * Run: npm run test:js
 */

"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const { load, fakeJquery } = require("./amd.cjs");

/** The underscore calls set-payment-method.js makes. */
const underscore = {
 each(list, fn) {
  Object.keys(list).forEach((key) =>
   fn(list[key], Array.isArray(list) ? Number(key) : key, list),
  );
  return list;
 },
 isArray: Array.isArray,
 isObject: (value) => value !== null && typeof value === "object",
};

/**
 * Load set-payment-method.js with recording fakes.
 *
 * @param {boolean} loggedIn Whether the customer is signed in.
 * @return {Object} The action and what the fakes recorded.
 */
function paymentAction(loggedIn) {
 const calls = {
  loader: [],
  url: null,
  body: null,
  errors: [],
  location: null,
 };

 let done;
 let fail;

 const fakes = {
  underscore,
  "Magento_Checkout/js/model/quote": {
   getQuoteId: () => "Q1",
   billingAddress: () => ({ city: "Cape Town" }),
   guestEmail: "guest@example.com",
  },
  "Magento_Checkout/js/model/url-builder": {
   createUrl: (route, params) =>
    route.replace(":quoteId", params.quoteId || ""),
  },
  "mage/storage": {
   post(url, body) {
    calls.url = url;
    calls.body = JSON.parse(body);
    const promise = {
     done: (fn) => ((done = fn), promise),
     fail: (fn) => ((fail = fn), promise),
    };
    return promise;
   },
  },
  "mage/url": { build: (path) => "https://shop.example/" + path },
  "Magento_Checkout/js/model/error-processor": {
   process: (response, container) => calls.errors.push([response, container]),
  },
  "Magento_Customer/js/model/customer": { isLoggedIn: () => loggedIn },
  "Magento_Checkout/js/model/full-screen-loader": {
   startLoader: () => calls.loader.push("start"),
   stopLoader: () => calls.loader.push("stop"),
  },
 };

 global.window = { location: { replace: (to) => (calls.location = to) } };

 const action = load(
  "frontend/web/js/action/set-payment-method.js",
  fakes,
 ).exports;

 return {
  action,
  calls,
  done: () => done(),
  fail: (response) => fail(response),
 };
}

test("guest payment saves the method then opens the Mobipaid form", () => {
 const { action, calls, done } = paymentAction(false);

 action("messages", {
  method: "mobipaid_flexible",
  __disableTmpl: true,
  extension: { __disableTmpl: {}, keep: 1 },
  list: [{ __disableTmpl: 1 }],
 });

 assert.equal(calls.url, "/guest-carts/Q1/payment-information");
 assert.deepEqual(calls.body, {
  cartId: "Q1",
  paymentMethod: {
   method: "mobipaid_flexible",
   extension: { keep: 1 },
   list: [{}],
  },
  billingAddress: { city: "Cape Town" },
  email: "guest@example.com",
 });

 assert.deepEqual(calls.loader, ["start"]);

 done();
 assert.equal(calls.location, "https://shop.example/mobipaid/payment/form");
});

test("signed-in payment uses the customer endpoint and shows errors", () => {
 const { action, calls, fail } = paymentAction(true);

 action("messages", { method: "mobipaid_flexible" });
 fail({ status: 400 });

 assert.equal(calls.url, "/carts/mine/payment-information");
 assert.equal(calls.body.email, undefined);
 assert.deepEqual(calls.errors, [[{ status: 400 }, "messages"]]);
 assert.deepEqual(calls.loader, ["start", "stop"]);
 assert.equal(calls.location, null);
});

test("mini cart reload invalidates and reloads the cart section", () => {
 const calls = [];
 const customerData = {
  invalidate: (sections) => calls.push(["invalidate", sections]),
  reload: (sections, force) => calls.push(["reload", sections, force]),
 };

 const reloadCart = load("frontend/web/js/clear_mini_cart.js", {
  "Magento_Customer/js/customer-data": customerData,
 }).exports;
 reloadCart();

 assert.deepEqual(calls, [
  ["invalidate", ["cart"]],
  ["reload", ["cart"], true],
 ]);
});

test("payment renderer registers the flexible method", () => {
 const renderers = [];
 const component = load("frontend/web/js/view/payment/mobipaid.js", {
  uiComponent: { extend: (definition) => ({ extended: definition }) },
  "Magento_Checkout/js/model/payment/renderer-list": renderers,
 }).exports;

 assert.deepEqual(component, { extended: {} });
 assert.deepEqual(renderers, [
  {
   type: "mobipaid_flexible",
   component:
    "Mobipaid_Mobipaid/js/view/payment/method-renderer/mobipaid-method",
  },
 ]);
});

/**
 * Load mobipaid-method.js and bind its methods to a fake component.
 *
 * @param {Object} $ Fake jQuery.
 * @param {Array} actionCalls Receives the set-payment-method calls.
 * @return {Object} The component definition bound to `this`.
 */
function methodRenderer($, actionCalls = []) {
 const definition = load(
  "frontend/web/js/view/payment/method-renderer/mobipaid-method.js",
  {
   jquery: $,
   "Magento_Checkout/js/view/payment/default": { extend: (def) => def },
   "Mobipaid_Mobipaid/js/action/set-payment-method": (...args) =>
    actionCalls.push(args),
  },
 ).exports;

 return Object.assign(Object.create(definition), {
  selected: false,
  messageContainer: "messages",
  getCode: () => "mobipaid_flexible",
  selectPaymentMethod() {
   this.selected = true;
  },
 });
}

test("place order saves the method through the Mobipaid action", () => {
 const actionCalls = [];
 const renderer = methodRenderer(fakeJquery(), actionCalls);

 assert.equal(
  renderer.defaults.template,
  "Mobipaid_Mobipaid/payment/mobipaid-method",
 );

 assert.equal(renderer.placeOrderAction(), false);
 assert.equal(renderer.selected, true);
 assert.deepEqual(actionCalls, [["messages", { method: "mobipaid_flexible" }]]);
});

test("logos come from the checkout config with a safe fallback", () => {
 const renderer = methodRenderer(fakeJquery());
 const logo = {
  url: "https://shop.example/flexible.png",
  height: "50px",
  display: "block",
  description: "Cards",
 };

 const none = { url: "", height: "", display: "none", description: "" };

 global.window = {};
 assert.deepEqual(renderer.getLogos(), none);
 global.window = { checkoutConfig: { payment: {} } };
 assert.deepEqual(renderer.getLogos(), none);
 global.window = { checkoutConfig: { payment: { mobipaid: {} } } };
 assert.deepEqual(renderer.getLogos(), none);
 global.window = { checkoutConfig: { payment: { mobipaid: { logos: {} } } } };
 assert.deepEqual(renderer.getLogos(), none);
 global.window = {
  checkoutConfig: {
   payment: { mobipaid: { logos: { mobipaid_flexible: logo } } },
  },
 };

 assert.deepEqual(renderer.getLogos(), logo);
});

test("continuing from shipping reloads the payment step once per click handler", () => {
 const button = { styles: {}, children: [], classes: [] };
 const renderer = methodRenderer(
  fakeJquery({ "[data-role=opc-continue]": button }),
 );

 const visits = [];
 global.window = {
  location: {
   href: "https://shop.example/checkout/#shipping",
   assign: (to) => visits.push(["assign", to]),
   reload: () => visits.push(["reload"]),
  },
 };

 assert.equal(renderer.initMobipaid(), false);
 assert.deepEqual(button.offs, ["click.mobipaid"]);
 button.handlers["click.mobipaid"]();

 assert.deepEqual(visits, [
  ["assign", "https://shop.example/checkout/#payment"],
  ["reload"],
 ]);
});
