'use strict';
/**
 * Loads app.js inside a Node `vm` sandbox with a tiny fake DOM, fake storage
 * and a controllable fetch(). No npm packages are needed.
 *
 * app.js is a plain browser script (top-level functions, `let`/`const` state,
 * DOM access on load), so we run the real file unmodified and then poke at it.
 */
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const APP_PATH = process.env.APP_JS_PATH || path.resolve(__dirname, '..', '..', '..', 'app.js');

// ---- Fixtures shared by the tests ---------------------------------------
const TYPES = [
  { type_id: 1, type_name: 'Single', base_rate: 40, max_capacity: 1 },
  { type_id: 2, type_name: 'Suite', base_rate: 120, max_capacity: 4 },
];
const ROOMS = [
  { room_id: 1, type_id: 1, room_number: '101', floor: 1, status: 'available' },
  { room_id: 2, type_id: 1, room_number: '102', floor: 1, status: 'maintenance' },
  { room_id: 3, type_id: 2, room_number: '201', floor: 2, status: 'reserved' },
  { room_id: 4, type_id: 2, room_number: '202', floor: 2, status: 'occupied' },
];

// ---- Tiny fake DOM --------------------------------------------------------
function makeStorage() {
  const store = new Map();
  return {
    getItem: (k) => (store.has(k) ? store.get(k) : null),
    setItem: (k, v) => { store.set(k, String(v)); },
    removeItem: (k) => { store.delete(k); },
    clear: () => store.clear(),
  };
}

function makeElement(props = {}) {
  const el = {
    tagName: '', value: '', textContent: '', className: '',
    hidden: false, style: {}, children: [], listeners: {},
  };
  let html = '';
  // Like the real DOM, assigning innerHTML wipes existing children.
  Object.defineProperty(el, 'innerHTML', {
    enumerable: true,
    get: () => html,
    set: (v) => { html = String(v); el.children.length = 0; },
  });
  Object.defineProperty(el, 'options', { get: () => el.children });
  el.appendChild = (child) => { el.children.push(child); return child; };
  el.addEventListener = (type, fn) => { (el.listeners[type] = el.listeners[type] || []).push(fn); };
  el.reset = () => {};
  el.scrollIntoView = () => {};
  const { innerHTML, ...rest } = props;
  Object.assign(el, rest);
  if (innerHTML !== undefined) el.innerHTML = innerHTML;
  return el;
}

// ---- fetch helpers ----------------------------------------------------------
const ok = (body) => ({ ok: true, status: 200, json: async () => body });
const httpError = (status = 500, body = {}) => ({ ok: false, status, json: async () => body });
const networkDown = async () => { throw new Error('network down'); };

/** Build a fetch stub from [urlFragment, handler] pairs. Unmatched URLs throw. */
function router(routes) {
  return async (url, init) => {
    for (const [fragment, handler] of routes) {
      if (String(url).includes(fragment)) {
        return typeof handler === 'function' ? handler(url, init) : handler;
      }
    }
    throw new Error('Unmocked fetch: ' + url);
  };
}

const plain = (value) => JSON.parse(JSON.stringify(value)); // strips cross-realm prototypes
const settle = async () => { for (let i = 0; i < 6; i++) await new Promise((r) => setImmediate(r)); };

/**
 * @param {object} [options]
 * @param {Object<string, object>} [options.elements]  elements that must exist
 *        BEFORE app.js runs (needed for code that runs at load, e.g. #loginForm)
 * @param {Object<string, any>} [options.localStorage] initial localStorage (values are JSON-encoded)
 * @param {Function} [options.fetch]
 * @param {Function} [options.confirm]
 */
async function loadApp(options = {}) {
  const elements = {};
  const addElement = (id, props = {}) => (elements[id] = makeElement(props));
  Object.entries(options.elements || {}).forEach(([id, props]) => addElement(id, props));

  const localStorage = makeStorage();
  const sessionStorage = makeStorage();
  Object.entries(options.localStorage || {}).forEach(([k, v]) =>
    localStorage.setItem(k, JSON.stringify(v)));

  const calls = [];
  const confirms = [];
  const state = { fetch: options.fetch || networkDown, confirm: options.confirm || (() => true) };
  const location = { href: '' };
  const silent = { log() {}, error() {}, warn() {}, info() {} };

  const sandbox = {
    document: {
      getElementById: (id) => elements[id] || null,
      createElement: (tag) => makeElement({ tagName: tag }),
    },
    window: { location, scrollTo() {} },
    localStorage,
    sessionStorage,
    fetch: async (url, init) => { calls.push({ url: String(url), init }); return state.fetch(url, init); },
    confirm: (message) => { confirms.push(message); return state.confirm(message); },
    FormData,
    console: silent,
  };
  const ctx = vm.createContext(sandbox);
  vm.runInContext(fs.readFileSync(APP_PATH, 'utf8'), ctx, { filename: 'app.js' });
  await settle(); // let the fire-and-forget loadDatabaseData() finish

  const run = (code) => vm.runInContext(code, ctx);
  const app = {
    ctx, elements, calls, confirms, location, localStorage, sessionStorage,
    el: (id) => elements[id],
    addElement,
    run,
    call: (name, ...args) => ctx[name](...args),
    setFetch: (fn) => { state.fetch = fn; },
    setConfirm: (fn) => { state.confirm = fn; },
    resetCalls: () => { calls.length = 0; confirms.length = 0; },
    setCustomer: (user) => localStorage.setItem('CurrentCustomer', JSON.stringify(user)),
    setData: ({ rooms, types, bookings } = {}) => {
      if (rooms !== undefined) run(`databaseData.hotel_rooms = ${JSON.stringify(rooms)};`);
      if (types !== undefined) run(`databaseData.room_types = ${JSON.stringify(types)};`);
      if (bookings !== undefined) run(`databaseData.bookings = ${JSON.stringify(bookings)};`);
    },
    get: (expression) => plain(run(expression)),
  };
  app.resetCalls(); // forget the requests made while the page "loaded"
  return app;
}

module.exports = { loadApp, plain, settle, ok, httpError, networkDown, router, makeElement, TYPES, ROOMS };
