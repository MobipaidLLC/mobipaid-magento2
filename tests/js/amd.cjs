/**
 * Loads a module AMD file under Node with fake dependencies.
 *
 * The module files call the global define() or require(); this helper installs
 * both, loads the file fresh, and runs its factory with the given fakes.
 */

"use strict";

const Module = require("node:module");
const path = require("node:path");

const VIEW = path.resolve(
 __dirname,
 "../../src/app/code/Mobipaid/Mobipaid/view",
);

/**
 * Load one view script and return what its factory returned.
 *
 * @param {string} file Path relative to the module view folder.
 * @param {Object<string, *>} fakes Dependency fakes by AMD name.
 * @return {{exports: *, deps: string[]}} Factory result and requested names.
 */
function load(file, fakes) {
 const script = path.join(VIEW, file);
 const loaded = { exports: undefined, deps: [] };

 const amd = (deps, factory) => {
  loaded.deps = deps;
  loaded.exports = factory(...deps.map((name) => fakes[name]));
 };

 // The CommonJS wrapper passes its own require(), which would hide the AMD one;
 // the patched wrapper declares the AMD globals first, on the same line.
 const wrap = Module.wrap;
 Module.wrap = (code) =>
  wrap("var define = globalThis.define, require = globalThis.require;" + code);
 global.define = amd;
 global.require = amd;
 delete require.cache[script];
 try {
  require(script);
 } finally {
  Module.wrap = wrap;
  delete global.define;
  delete global.require;
 }

 return loaded;
}

/**
 * A tiny jQuery stand-in over plain objects.
 *
 * Elements are { tag, attrs, styles, children, classes }; "#id" lookups read
 * from the `dom` map. Only the calls the module scripts make exist.
 *
 * @param {Object<string, Object>} dom Elements by id.
 * @return {Function} The fake $.
 */
function fakeJquery(dom = {}) {
 const wrap = (items) => ({
  length: items.length,
  items,
  find: (selector) =>
   wrap(
    items.flatMap((el) =>
     el.children.filter((child) => child.classes.includes(selector.slice(1))),
    ),
   ),
  prepend: (other) => {
   items.forEach((el) => el.children.unshift(...other.items));
   return wrap(items);
  },
  css: (name, value) => {
   items.forEach((el) =>
    Object.assign(
     el.styles,
     typeof name === "string" ? { [name]: value } : name,
    ),
   );
   return wrap(items);
  },
  appendTo: (parent) => {
   parent.items.forEach((el) => el.children.push(...items));
   return wrap(items);
  },
  on: (event, handler) => {
   items.forEach((el) => (el.handlers = { ...el.handlers, [event]: handler }));
   return wrap(items);
  },
  off: (event) => {
   items.forEach((el) => (el.offs = [...(el.offs || []), event]));
   return wrap(items);
  },
 });

 const $ = (selector, attrs) => {
  if (selector === undefined) {
   return wrap([]);
  }
  if (typeof selector !== "string") {
   return wrap([selector]);
  }
  const tag = /^<(\w+)\/>$/.exec(selector);
  if (tag) {
   const classes = attrs && attrs.class ? attrs.class.split(" ") : [];
   return wrap([
    { tag: tag[1], attrs: attrs || {}, styles: {}, children: [], classes },
   ]);
  }
  return wrap(dom[selector] ? [dom[selector]] : []);
 };

 return $;
}

module.exports = { load, fakeJquery };
