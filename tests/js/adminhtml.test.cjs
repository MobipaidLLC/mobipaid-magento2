/**
 * Tests for the admin scripts: config-logos.js.
 *
 * Run: npm run test:js
 */

"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const { load, fakeJquery } = require("./amd.cjs");

const element = () => ({ styles: {}, children: [], classes: [] });

test("config-logos adds one logo per known method heading", () => {
 const heading = element();
 const $ = fakeJquery({
  "#mobipaid_mobipaid_payments_mobipaid_flexible-head": heading,
 });

 const { exports: addLogos, deps } = load("adminhtml/web/js/config-logos.js", {
  jquery: $,
 });

 assert.deepEqual(deps, ["jquery"]);
 addLogos({
  imagesUrl: "https://shop.example/static/images",
  methods: ["flexible", "missing"],
 });

 addLogos({
  imagesUrl: "https://shop.example/static/images",
  methods: ["flexible"],
 });

 assert.equal(heading.children.length, 1);
 const logo = heading.children[0];
 assert.deepEqual(logo.classes, ["mobipaid-logo"]);
 assert.equal(logo.styles.width, "200px");
 assert.deepEqual(logo.children[0].attrs, {
  src: "https://shop.example/static/images/flexible.png",
  alt: "Mobipaid",
 });

 assert.equal(logo.children[0].styles.height, "40px");
});

test("config-logos ignores unsafe method names and missing config", () => {
 const heading = element();
 const $ = fakeJquery({
  '#mobipaid_mobipaid_payments_mobipaid_x"],body,[id="-head': heading,
 });

 const { exports: addLogos } = load("adminhtml/web/js/config-logos.js", {
  jquery: $,
 });

 addLogos({ imagesUrl: "", methods: ['x"],body,[id="'] });
 addLogos({});

 assert.equal(heading.children.length, 0);
});
