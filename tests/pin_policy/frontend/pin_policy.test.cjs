"use strict";
// Keypad rule of client_web/js/pin-policy.js. No browser, network or server: fetch is faked.
const test = require("node:test");
const assert = require("node:assert/strict");
const path = require("node:path");
const P = require(path.join(__dirname, "..", "..", "..", "client_web", "js", "pin-policy.js"));

const six = { min: 6, max: 6 };
const range = { min: 6, max: 8 };

test("sane answers are kept, anything else becomes 6 and 6", () => {
  assert.deepEqual(P.normalizePolicy({ pin_min_length: 6, pin_max_length: 8 }), range);
  assert.deepEqual(P.normalizePolicy({ pin_min_length: "6", pin_max_length: "8" }), range);
  for (const bad of [null, undefined, {}, { pin_min_length: 4, pin_max_length: 6 }, { pin_min_length: 8, pin_max_length: 6 },
    { pin_min_length: 6, pin_max_length: 21 }, { pin_min_length: "x", pin_max_length: 6 }, { pin_min_length: 6.5, pin_max_length: 8 }]) {
    assert.deepEqual(P.normalizePolicy(bad), six, JSON.stringify(bad));
  }
});

test("one fixed length sends by itself, a range waits for OK", () => {
  assert.equal(P.usesOkButton(six), false);
  assert.equal(P.shouldAutoSubmit(5, six), false);
  assert.equal(P.shouldAutoSubmit(6, six), true);
  assert.equal(P.usesOkButton(range), true);
  for (const len of [6, 7, 8]) assert.equal(P.shouldAutoSubmit(len, range), false, "no auto-submit at " + len);
});

test("allowed length and its text", () => {
  assert.equal(P.isAllowedLength(5, range), false);
  assert.equal(P.isAllowedLength(6, range) && P.isAllowedLength(8, range), true);
  assert.equal(P.isAllowedLength(9, range), false);
  assert.equal(P.describe(six), "6 digit");
  assert.equal(P.describe(range), "6 sampai 8 digit");
});

test("loadPinPolicy reads the server and falls back to 6 and 6 on any failure", async () => {
  let url;
  const ok = async (u) => { url = u; return { ok: true, json: async () => ({ status: true, pin_min_length: 6, pin_max_length: 8 }) }; };
  assert.deepEqual(await P.loadPinPolicy("http://x/api/", ok), range);
  assert.equal(url, "http://x/api/auth/pin_policy");
  assert.deepEqual(await P.loadPinPolicy("http://x/api/", async () => { throw new Error("offline"); }), six);
  assert.deepEqual(await P.loadPinPolicy("http://x/api/", async () => ({ ok: false })), six);
  assert.deepEqual(await P.loadPinPolicy("http://x/api/", async () => ({ ok: true, json: async () => ({ status: false }) })), six);
  assert.deepEqual(await P.loadPinPolicy("http://x/api/", async () => ({ ok: true, json: async () => { throw new Error("not json"); } })), six);
});
