/* PIN length policy for the employee web app.
 * The server owns the numbers (GET api/auth/pin_policy). When the call fails, or the answer is
 * not sane, the app uses 6 and 6, the default of the whole system.
 * Plain script for the browser; Node can require it for the unit test. */
(function (root) {
  var DEFAULT_LENGTH = 6;
  var FLOOR_LENGTH = 6;
  var CEILING_LENGTH = 20;

  function toInt(v) {
    if (typeof v === 'number' && isFinite(v) && Math.floor(v) === v) return v;
    if (typeof v === 'string' && /^\d+$/.test(v)) return parseInt(v, 10);
    return null;
  }

  function normalizePolicy(raw) {
    var min = raw ? toInt(raw.pin_min_length) : null;
    var max = raw ? toInt(raw.pin_max_length) : null;
    if (min === null || max === null || min < FLOOR_LENGTH || max < min || max > CEILING_LENGTH) {
      return { min: DEFAULT_LENGTH, max: DEFAULT_LENGTH };
    }
    return { min: min, max: max };
  }

  /* One fixed length: the keypad sends by itself. A range: the user presses OK. */
  function usesOkButton(policy) { return policy.min !== policy.max; }
  function shouldAutoSubmit(length, policy) { return !usesOkButton(policy) && length === policy.max; }
  function isAllowedLength(length, policy) { return length >= policy.min && length <= policy.max; }
  function describe(policy) {
    return policy.min === policy.max ? policy.min + ' digit' : policy.min + ' sampai ' + policy.max + ' digit';
  }

  function loadPinPolicy(apiBase, fetchFn) {
    var doFetch = fetchFn || (typeof fetch === 'function' ? fetch : null);
    if (!doFetch) return Promise.resolve(normalizePolicy(null));
    return doFetch(apiBase + 'auth/pin_policy', { method: 'GET', cache: 'no-store' })
      .then(function (res) { return res.ok ? res.json() : null; })
      .then(function (j) { return normalizePolicy(j && j.status ? j : null); })
      .catch(function () { return normalizePolicy(null); });
  }

  var api = {
    normalizePolicy: normalizePolicy,
    usesOkButton: usesOkButton,
    shouldAutoSubmit: shouldAutoSubmit,
    isAllowedLength: isAllowedLength,
    describe: describe,
    loadPinPolicy: loadPinPolicy
  };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else root.PinPolicy = api;
})(typeof window !== 'undefined' ? window : this);
