"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const path = require("node:path");
const sourceRoot = process.env.SIMRS_SOURCE_ROOT || "\\\\192.168.1.2\\htdocs\\nsimrs_dev";
const implementation = require(path.join(sourceRoot, "shared", "arsita_qr_view.js"));
const createVerification = implementation.createVerification;

class SyntheticNode {
    constructor() {
        this.hidden = false; this.disabled = false; this.textContent = ""; this.className = "";
        this.value = ""; this.style = {}; this.attributes = {}; this.listeners = {};
        this.focused = false; this.focusCount = 0; this.draws = 0;
        const values = new Set();
        this.classList = {
            add(...items) { items.forEach(item => values.add(item)); },
            remove(...items) { items.forEach(item => values.delete(item)); },
            contains(item) { return values.has(item); },
            toggle(item, force) { const add = force === undefined ? !values.has(item) : force; if (add) values.add(item); else values.delete(item); return add; }
        };
    }
    setAttribute(name, value) { this.attributes[name] = String(value); }
    getAttribute(name) { return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null; }
    removeAttribute(name) { delete this.attributes[name]; }
    addEventListener(name, handler) { (this.listeners[name] ||= []).push(handler); }
    get disabled() { return this._disabled; }
    set disabled(value) { this._disabled = value; if (value && this.onDisabled) this.onDisabled(); }
    focus() { if (this.disabled || this.hidden) return; this.focused = true; this.focusCount++; if (this.onFocus) this.onFocus(); }
    getContext() {
        if (this.failDrawing) throw new Error("Synthetic unavailable canvas");
        return { fillStyle: "", fillRect: () => { this.draws++; }, clearRect() {}, imageSmoothingEnabled: false };
    }
    fire(name, fields = {}) {
        const event = { preventDefault() {}, target: this, ...fields };
        if (typeof this["on" + name] === "function") this["on" + name](event);
        (this.listeners[name] || []).forEach(handler => handler(event));
    }
}

function fixture(options = {}) {
    const nodes = {}; let activeElement = null;
    ["root", "title", "subtitle", "layout", "section", "help", "canvas", "placeholder", "status", "statusText", "statusIcon", "timer", "refresh", "cancel", "manualOpen", "manualPanel", "manualFormWrap", "manualWait", "manualForm", "manualReason", "manualSubmit", "manualBack", "manualCheck", "manualTimer", "manualMessage", "manualDescription", "manualDecision", "manualProgress", "manualSymbol", "locationNote", "takeover", "takeoverTitle", "takeoverDescription", "takeoverDetails", "takeoverModule", "takeoverDevice", "takeoverTime", "takeoverFeedback", "takeoverConfirm", "takeoverConfirmText", "takeoverCancel"].forEach(key => { nodes[key] = new SyntheticNode(); });
    nodes.canvas.hidden = true; nodes.manualPanel.hidden = true; nodes.manualWait.hidden = true; nodes.takeover.hidden = true;
    Object.values(nodes).forEach(node => {
        node.onFocus = () => { activeElement = node; };
        node.onDisabled = () => { if (activeElement === node) activeElement = null; };
    });
    nodes.manualReason.value = options.reason === undefined ? "HP tertinggal di rumah." : options.reason;
    nodes.canvas.failDrawing = Boolean(options.failDrawing);
    let clock = 2000000000;
    const calls = [], logins = [], intervals = new Map(), cleared = [];
    let nextInterval = 1;
    const app = createVerification({
        nodes,
        request(action, callback, fields) {
            calls.push({ action, callback, fields });
            if (options.request) return options.request(action, callback, fields);
        },
        now() { return clock; },
        activeElement() { return activeElement; },
        isBackgroundFocus() { return activeElement === null; },
        setInterval(callback, delay) { const id = nextInterval++; intervals.set(id, { callback, delay }); return id; },
        clearInterval(id) { cleared.push(id); intervals.delete(id); },
        onLogin(...args) { logins.push(args); },
        manualMode: Boolean(options.manualMode),
        expires: clock + 590,
        serverTime: clock
    });
    return {
        nodes, app, calls, logins, intervals, cleared,
        focused() { return activeElement; },
        focusElsewhere(target) { activeElement = target; },
        advance(seconds) { clock += seconds; },
        reply(index, result, error = null) { calls[index].callback(error, result); },
        fail(index, message = "Synthetic network failure") { calls[index].callback(message, null); }
    };
}
function pending() { return { status: "success", data: { state: "pending", server_time: 2000000000, session_expires_at: 2000000590 } }; }
function qr() { return { status: "success", data: { state: "pending", matrix: Array(21).fill("1".repeat(21)), expires_at: 2000000023, server_time: 2000000000, session_expires_at: 2000000590 } }; }
function manual(status = "pending", note = null) { return { status: "success", data: { state: status === "rejected" ? "manual_rejected" : "manual_pending", manual: { status, reason: "HP tertinggal di rumah.", decision_note: note }, server_time: 2000000000, session_expires_at: 2000000590 } }; }
function approved() { return { status: "success", data: { state: "approved", redirect: "index.php" } }; }

test("verification factory initializes without creating a network request", () => {
    assert.equal(typeof createVerification, "function");
    const h = fixture();
    assert.deepEqual(h.calls, []);
    for (const name of ["create", "poll", "tick", "submitManual", "openManual", "closeManual", "cancel", "dispose"]) assert.equal(typeof h.app[name], "function", name);
    h.app.dispose();
});

test("one shared request lock prevents overlapping create and polling requests", () => {
    const h = fixture();
    h.app.create(); h.app.poll(); h.app.create(); h.app.tick();
    assert.equal(h.calls.length, 1); assert.equal(h.calls[0].action, "create");
    h.reply(0, qr()); h.app.poll();
    assert.equal(h.calls.length, 2); assert.equal(h.calls[1].action, "poll");
    h.app.create(); h.app.poll();
    assert.equal(h.calls.length, 2);
    h.reply(1, pending()); h.app.dispose();
});

test("manual approval triggers login exactly once and stops future requests", () => {
    const h = fixture({ manualMode: true });
    h.app.poll(); assert.equal(h.calls[0].action, "poll");
    h.reply(0, approved());
    assert.equal(h.logins.length, 1);
    h.reply(0, approved()); h.app.poll(); h.app.create(); h.app.tick();
    assert.equal(h.logins.length, 1); assert.equal(h.calls.length, 1);
    h.app.dispose();
});

test("an error response cannot navigate even if its data says approved", () => {
    const h = fixture({ manualMode: true }); h.app.poll();
    h.reply(0, { status: "error", message: "Synthetic approval failure", data: { state: "approved", redirect: "index.php" } });
    assert.equal(h.logins.length, 0);
    h.app.poll(); assert.equal(h.calls.length, 2);
    h.reply(1, approved()); assert.equal(h.logins.length, 1);
    h.app.dispose();
});

test("a canvas drawing exception cannot hold the request lock or stop polling", () => {
    const h = fixture({ failDrawing: true }); h.app.create();
    assert.doesNotThrow(() => h.reply(0, qr()));
    h.app.poll(); assert.equal(h.calls.length, 2); assert.equal(h.calls[1].action, "poll");
    h.reply(1, approved()); assert.equal(h.logins.length, 1);
    h.app.dispose();
});

test("manual polling recovers after network and timeout callbacks", () => {
    for (const error of ["Koneksi terputus.", "Waktu permintaan habis."]) {
        const h = fixture({ manualMode: true }); h.app.poll(); h.fail(0, error);
        assert.equal(h.logins.length, 0);
        h.app.poll(); assert.equal(h.calls.length, 2);
        h.reply(1, manual());
        h.app.poll(); assert.equal(h.calls.length, 3);
        h.reply(2, approved()); assert.equal(h.logins.length, 1);
        h.app.dispose();
    }
});

test("manual mode shows waiting state and explicit check continues polling", () => {
    const h = fixture({ manualMode: true }); h.app.poll();
    h.reply(0, manual("pending", "<script>synthetic note</script>"));
    assert.equal(h.nodes.manualPanel.hidden, false); assert.equal(h.nodes.canvas.hidden, true);
    assert.equal(h.logins.length, 0);
    h.nodes.manualCheck.fire("click");
    assert.equal(h.calls.length, 2); assert.equal(h.calls[1].action, "poll");
    h.reply(1, approved()); assert.equal(h.logins.length, 1);
    h.app.dispose();
});

test("late QR response after timeout cannot replace the manual waiting screen", () => {
    const h = fixture(); h.app.create(); h.fail(0, "Synthetic create timeout");
    h.app.openManual(); h.app.submitManual();
    assert.equal(h.calls.length, 2); assert.equal(h.calls[1].action, "manual_request");
    assert.deepEqual(h.calls[1].fields, { reason: "HP tertinggal di rumah." });
    h.reply(1, manual());
    h.reply(0, qr());
    assert.equal(h.nodes.canvas.hidden, true); assert.equal(h.nodes.manualPanel.hidden, false);
    h.app.create(); assert.equal(h.calls.length, 2);
    h.app.poll(); assert.equal(h.calls.length, 3);
    h.reply(2, approved()); assert.equal(h.logins.length, 1);
    h.app.dispose();
});

test("blank manual reason never creates a request and valid reason is trimmed", () => {
    const h = fixture({ reason: "   " }); h.app.openManual(); h.app.submitManual();
    assert.equal(h.calls.length, 0);
    h.nodes.manualReason.value = "  HP tertinggal.  "; h.app.submitManual();
    assert.equal(h.calls.length, 1); assert.equal(h.calls[0].action, "manual_request");
    assert.deepEqual(h.calls[0].fields, { reason: "HP tertinggal." });
    h.reply(0, manual()); h.app.dispose();
});

test("manual submission cannot overlap an existing create request", () => {
    const h = fixture(); h.app.create(); h.app.openManual(); h.app.submitManual();
    assert.equal(h.calls.length, 1);
    h.reply(0, qr()); h.app.openManual(); h.app.submitManual();
    assert.equal(h.calls.length, 2); assert.equal(h.calls[1].action, "manual_request");
    h.reply(1, manual()); h.app.dispose();
});

test("rejected or expired verification never navigates to SIMRS", () => {
    for (const result of [manual("rejected", "Synthetic rejection"), { status: "error", message: "Waktu pengajuan habis.", data: { state: "expired" } }]) {
        const h = fixture({ manualMode: true }); h.app.poll(); h.reply(0, result);
        assert.equal(h.logins.length, 0);
        h.app.tick(); h.app.create(); h.app.poll();
        assert.equal(h.calls.length, 1); assert.equal(h.logins.length, 0);
        h.app.dispose();
    }
});

test("local expiry stops polling instead of requesting or inventing approval", () => {
    const h = fixture({ manualMode: true }); h.advance(600); h.app.tick(); h.app.poll(); h.app.create();
    assert.equal(h.calls.length, 0); assert.equal(h.logins.length, 0);
    h.app.dispose();
});

test("disposing clears timers and ignores a late approved response", () => {
    const h = fixture({ manualMode: true }); h.app.poll(); h.app.dispose();
    assert.equal(h.intervals.size, 0);
    h.reply(0, approved()); h.app.poll(); h.app.create(); h.app.tick();
    assert.equal(h.calls.length, 1); assert.equal(h.logins.length, 0);
});

function xhrFixture(options = {}) {
    const requests = [], timers = new Map(), cleared = [], events = [];
    let nextTimer = 1;
    class SyntheticXHR {
        constructor() { this.headers = {}; this.aborts = 0; this.status = 0; this.responseText = ""; requests.push(this); }
        open(...args) { this.openArgs = args; }
        setRequestHeader(name, value) { this.headers[name] = value; }
        send(body) { this.body = body; if (options.sendThrows) throw new Error("Synthetic send failure"); }
        abort() { this.aborts++; events.push("abort"); if (this.onabort) this.onabort(); }
        respond(status, body) { this.status = status; this.responseText = typeof body === "string" ? body : JSON.stringify(body); this.onload(); }
    }
    const win = {
        XMLHttpRequest: SyntheticXHR,
        setTimeout(callback, delay) { const id = nextTimer++; timers.set(id, { callback, delay }); return id; },
        clearTimeout(id) { cleared.push(id); timers.delete(id); }
    };
    return {
        win, requests, timers, cleared, events,
        fireWatchdog() { assert.equal(timers.size, 1); [...timers.values()][0].callback(); }
    };
}

test("transport posts encoded action, CSRF and own reason fields to the same SIMRS entry", () => {
    const network = xhrFixture();
    const csrf = "synthetic csrf &=+ é";
    const fields = Object.create({ forged: "ignored inherited field" });
    fields.reason = "HP tertinggal & rapat=1 + é";
    implementation.transport(network.win, csrf)("manual_request", () => {}, fields);
    const xhr = network.requests[0], body = new URLSearchParams(xhr.body);
    assert.deepEqual(xhr.openArgs, ["POST", "index.php", true]);
    assert.equal(xhr.timeout, 15000);
    assert.equal(xhr.headers["Content-Type"], "application/x-www-form-urlencoded; charset=UTF-8");
    assert.equal(xhr.headers["X-Requested-With"], "XMLHttpRequest");
    assert.equal(body.get("arsita_qr_action"), "manual_request");
    assert.equal(body.get("csrf"), csrf); assert.equal(body.get("reason"), fields.reason);
    assert.deepEqual([...body.keys()], ["arsita_qr_action", "csrf", "reason"]);
    xhr.respond(200, manual()); assert.equal(network.timers.size, 0);
});

test("native XHR error, timeout and abort each settle once and clear the watchdog", () => {
    for (const event of ["onerror", "ontimeout", "onabort"]) {
        const network = xhrFixture(), results = [];
        implementation.transport(network.win, "synthetic-csrf")("poll", (...args) => results.push(args));
        const xhr = network.requests[0]; assert.equal(typeof xhr[event], "function", event);
        xhr[event]();
        assert.equal(results.length, 1); assert.equal(typeof results[0][0], "string"); assert.equal(results[0][1], null);
        assert.equal(network.timers.size, 0);
        xhr.onload(); xhr.onerror(); xhr.ontimeout(); xhr.onabort();
        assert.equal(results.length, 1, event + " must not call the controller twice");
    }
});

test("watchdog releases the callback and aborts XHR if native timeout never arrives", () => {
    const network = xhrFixture(), results = [];
    implementation.transport(network.win, "synthetic-csrf")("poll", (...args) => { network.events.push("callback"); results.push(args); });
    assert.equal([...network.timers.values()][0].delay, 16000);
    network.fireWatchdog();
    assert.equal(results.length, 1); assert.equal(typeof results[0][0], "string"); assert.equal(results[0][1], null);
    assert.equal(network.requests[0].aborts, 1); assert.deepEqual(network.events, ["callback", "abort"]);
    assert.equal(network.timers.size, 0);
});

test("aborted manual polling releases the real shared lock and the next poll can log in", () => {
    const network = xhrFixture();
    const h = fixture({ manualMode: true, request: implementation.transport(network.win, "synthetic-csrf") });
    h.app.poll(); network.requests[0].abort();
    assert.equal(h.logins.length, 0);
    h.app.poll(); assert.equal(network.requests.length, 2);
    network.requests[1].respond(200, approved());
    assert.equal(h.logins.length, 1); assert.equal(network.timers.size, 0);
    h.app.dispose();
});

test("watchdog recovery also releases the controller lock before an explicit status check", () => {
    const network = xhrFixture();
    const h = fixture({ manualMode: true, request: implementation.transport(network.win, "synthetic-csrf") });
    h.app.poll(); network.fireWatchdog(); h.nodes.manualCheck.fire("click");
    assert.equal(network.requests.length, 2);
    network.requests[1].respond(200, approved());
    assert.equal(h.logins.length, 1); assert.equal(network.timers.size, 0);
    h.app.dispose();
});

test("invalid JSON and HTTP 503 never falsely approve and leave polling retryable", () => {
    for (const response of [{ status: 200, body: "<html>synthetic proxy error</html>" }, { status: 503, body: approved() }]) {
        const network = xhrFixture();
        const h = fixture({ manualMode: true, request: implementation.transport(network.win, "synthetic-csrf") });
        h.app.poll(); network.requests[0].respond(response.status, response.body);
        assert.equal(h.logins.length, 0); assert.equal(network.timers.size, 0);
        h.app.poll(); assert.equal(network.requests.length, 2);
        network.requests[1].respond(200, approved()); assert.equal(h.logins.length, 1);
        h.app.dispose();
    }
});

test("duplicate XHR callbacks cannot apply an approved response twice", () => {
    const network = xhrFixture(), results = [];
    implementation.transport(network.win, "synthetic-csrf")("poll", (...args) => results.push(args));
    const xhr = network.requests[0];
    xhr.respond(200, approved()); xhr.respond(200, approved()); xhr.onerror(); xhr.ontimeout(); xhr.abort();
    assert.equal(results.length, 1); assert.equal(results[0][0], null); assert.equal(results[0][1].data.state, "approved");
    assert.equal(network.timers.size, 0);
});

test("synchronous send failure settles with an error and leaves no watchdog behind", () => {
    const network = xhrFixture({ sendThrows: true }), results = [];
    assert.doesNotThrow(() => implementation.transport(network.win, "synthetic-csrf")("poll", (...args) => results.push(args)));
    assert.equal(results.length, 1); assert.equal(typeof results[0][0], "string"); assert.equal(results[0][1], null);
    assert.equal(network.timers.size, 0);
});

test("HTTP expiry is a terminal decision and cannot navigate or restart polling", () => {
    const network = xhrFixture();
    const h = fixture({ manualMode: true, request: implementation.transport(network.win, "synthetic-csrf") });
    h.app.poll(); network.requests[0].respond(409, { status: "error", message: "Pengajuan sudah kedaluwarsa.", data: { state: "expired" } });
    h.app.poll(); h.app.tick();
    assert.equal(network.requests.length, 1); assert.equal(h.logins.length, 0); assert.equal(network.timers.size, 0);
    h.app.dispose();
});


test("claimed compact QR stops rotating but keeps polling until desktop login acknowledgement", () => {
    const h = fixture(); h.app.create(); h.reply(0, qr());
    h.app.poll(); h.reply(1, { status: "success", data: { state: "claimed" } });
    assert.equal(h.nodes.canvas.hidden, true);
    assert.equal(h.nodes.placeholder.textContent, "Lanjutkan di ARSITA");
    assert.equal(h.nodes.manualOpen.disabled, true);
    h.advance(30); h.app.tick(); h.app.create(); h.app.openManual(); h.app.submitManual();
    assert.equal(h.calls.length, 2);
    assert.equal(h.logins.length, 0);
    h.app.poll(); h.reply(2, { status: "success", data: { state: "needs_confirmation" } });
    assert.match(h.nodes.statusText.textContent, /Konfirmasi pemindahan akses/);
    h.app.poll(); h.reply(3, { status: "success", data: { state: "finalizing" } });
    assert.equal(h.logins.length, 0);
    h.app.poll(); h.reply(4, approved());
    assert.equal(h.logins.length, 1);
});

test("phone claim wins while a manual form is open and hides the obsolete form", () => {
    const h = fixture(); h.app.openManual();
    assert.equal(h.nodes.manualPanel.hidden, false);
    h.app.poll(); h.reply(0, { status: "success", data: { state: "claimed" } });
    assert.equal(h.nodes.manualPanel.hidden, true);
    assert.equal(h.nodes.section.hidden, false);
    h.app.submitManual(); assert.equal(h.calls.length, 1);
    assert.equal(h.nodes.manualOpen.disabled, true);
});

function manualConfirmation(session = { id: "9007199254740993", nama_modul: "Klinik", nama_unit: "Penyakit Dalam", nama_ruang: null, client_ip: "192.168.4.38", logged_in_at: "2026-10-23 10:59:09" }) {
    return { status: "success", data: { state: "needs_confirmation", manual: { status: "approved", decision_note: "Identitas diperiksa." }, active_session: session } };
}

test("SDM approval with another device waits for the doctor's explicit desktop consent", () => {
    const h = fixture({ manualMode: true }); h.app.poll();
    assert.equal(h.nodes.takeoverCancel.disabled, true, "in-flight requests lock the dialog controls");
    h.reply(0, manualConfirmation());
    assert.equal(h.nodes.takeoverCancel.disabled, false, "controls must be enabled before initial focus");
    assert.equal(h.nodes.takeoverCancel.focusCount, 1, "a browser cannot focus a disabled control");
    assert.equal(h.logins.length, 0); assert.equal(h.nodes.takeover.hidden, false);
    assert.equal(h.nodes.takeoverTitle.textContent, "Pindahkan akses ke perangkat ini?");
    assert.equal(h.nodes.takeoverModule.textContent, "Klinik · Penyakit Dalam");
    assert.equal(h.nodes.takeoverDevice.textContent, "Perangkat: 192.168.4.38");
    assert.equal(h.nodes.takeoverTime.textContent, "Masuk: 2026-10-23 10:59:09");
    h.app.poll(); h.reply(1, manualConfirmation());
    assert.equal(h.focused(), h.nodes.takeoverCancel, "read-only polling restores the same focused control after native disabling");
    assert.equal(h.calls.filter(call => call.action === "manual_confirm").length, 0);
    h.nodes.takeoverConfirm.fire("click");
    assert.equal(h.calls.length, 3); assert.equal(h.calls[2].action, "manual_confirm");
    assert.deepEqual(h.calls[2].fields, { expected_session_id: "9007199254740993", takeover_confirmed: "1" });
    h.nodes.takeoverConfirm.fire("click"); h.app.poll(); assert.equal(h.calls.length, 3);
    assert.equal(h.logins.length, 0);
    h.reply(2, approved()); assert.equal(h.logins.length, 1); assert.equal(h.nodes.takeover.hidden, true);
    h.app.dispose();
});

test("desktop takeover renders public device labels as literal text", () => {
    const h = fixture({ manualMode: true }); h.app.poll();
    h.reply(0, manualConfirmation({ id: "41", nama_modul: "<img src=x onerror=alert(1)>", nama_unit: "<script>unit</script>", client_ip: "<svg onload=alert(1)>", logged_in_at: "<b>today</b>" }));
    assert.equal(h.nodes.takeoverModule.textContent, "<img src=x onerror=alert(1)> · <script>unit</script>");
    assert.equal(h.nodes.takeoverDevice.textContent, "Perangkat: <svg onload=alert(1)>");
    assert.equal(h.nodes.takeoverTime.textContent, "Masuk: <b>today</b>");
    assert.equal(h.nodes.takeoverModule.innerHTML, undefined);
    h.app.dispose();
});

test("a changed session requires a fresh desktop click rather than replaying consent", () => {
    const h = fixture({ manualMode: true }); h.app.poll(); h.reply(0, manualConfirmation());
    h.nodes.takeoverConfirm.fire("click");
    const replacement = manualConfirmation(); replacement.data.active_session.id = "52";
    h.reply(1, replacement);
    assert.equal(h.logins.length, 0); assert.equal(h.calls.length, 2);
    assert.equal(h.focused(), h.nodes.takeoverCancel);
    h.app.poll(); h.reply(2, replacement); assert.equal(h.calls.length, 3);
    assert.equal(h.focused(), h.nodes.takeoverCancel);
    h.nodes.takeoverConfirm.fire("click");
    assert.deepEqual(h.calls[3].fields, { expected_session_id: "52", takeover_confirmed: "1" });
    h.reply(3, approved()); assert.equal(h.logins.length, 1); h.app.dispose();
});

test("Batal cancels only the pending login through the existing cancel action", () => {
    const h = fixture({ manualMode: true }); h.app.poll(); h.reply(0, manualConfirmation());
    h.nodes.takeoverCancel.fire("click"); assert.equal(h.calls[1].action, "cancel");
    assert.equal(h.calls.filter(call => call.action === "manual_confirm").length, 0);
    h.reply(1, { status: "success", data: { state: "cancelled" } });
    assert.equal(h.logins.length, 1); assert.equal(h.nodes.takeover.hidden, true);
    h.app.poll(); assert.equal(h.calls.length, 2); h.app.dispose();
});

test("confirmation network failure remains retryable and never silently grants access", () => {
    const h = fixture({ manualMode: true }); h.app.poll(); h.reply(0, manualConfirmation());
    h.nodes.takeoverConfirm.fire("click"); h.fail(1, "Koneksi terputus saat konfirmasi.");
    assert.equal(h.logins.length, 0); assert.equal(h.nodes.takeover.hidden, false);
    assert.equal(h.nodes.takeoverFeedback.hidden, false);
    assert.equal(h.nodes.takeoverFeedback.textContent, "Koneksi terputus saat konfirmasi.");
    h.app.poll(); h.reply(2, manualConfirmation());
    assert.equal(h.calls.length, 3, "polling must not retry consent automatically");
    h.nodes.takeoverConfirm.fire("click"); h.reply(3, approved());
    assert.equal(h.logins.length, 1); h.app.dispose();
});

test("a disappearing active session still needs fresh consent when server requests it", () => {
    const h = fixture({ manualMode: true }); h.app.poll(); h.reply(0, manualConfirmation());
    h.nodes.takeoverConfirm.fire("click"); h.reply(1, manualConfirmation(null));
    assert.equal(h.logins.length, 0); assert.equal(h.nodes.takeoverDetails.hidden, true);
    assert.equal(h.nodes.takeoverTitle.textContent, "Lanjutkan login di perangkat ini?");
    assert.equal(h.nodes.takeoverConfirmText.textContent, "Lanjutkan login");
    assert.equal(h.calls.length, 2);
    h.nodes.takeoverConfirm.fire("click");
    assert.deepEqual(h.calls[2].fields, { expected_session_id: "", takeover_confirmed: "1" });
    h.reply(2, approved()); h.app.dispose();
});

test("manual finalization hides the dialog and waits for the server acknowledgement", () => {
    const h = fixture({ manualMode: true }); h.app.poll(); h.reply(0, manualConfirmation());
    h.nodes.takeoverConfirm.fire("click");
    h.reply(1, { status: "success", data: { state: "finalizing", manual: { status: "approved" } } });
    assert.equal(h.nodes.takeover.hidden, true); assert.equal(h.logins.length, 0);
    assert.equal(h.nodes.title.textContent, "Menyelesaikan login SIMRS");
    h.nodes.takeoverConfirm.fire("click"); assert.equal(h.calls.length, 2);
    h.app.poll(); h.reply(2, approved()); assert.equal(h.logins.length, 1); h.app.dispose();
});

test("pending, rejected, expired or disposed states remove any stale desktop consent", () => {
    for (const response of [manual(), manual("rejected"), { status: "error", message: "Kedaluwarsa", data: { state: "expired" } }]) {
        const h = fixture({ manualMode: true }); h.app.poll(); h.reply(0, manualConfirmation());
        h.app.poll(); h.reply(1, response);
        assert.equal(h.nodes.takeover.hidden, true); assert.equal(h.logins.length, 0);
        h.nodes.takeoverConfirm.fire("click");
        assert.equal(h.calls.filter(call => call.action === "manual_confirm").length, 0); h.app.dispose();
    }
    const h = fixture({ manualMode: true }); h.app.poll(); h.reply(0, manualConfirmation());
    h.app.dispose(); assert.equal(h.nodes.takeover.hidden, true);
});

test("ordinary QR confirmation remains in ARSITA rather than opening the desktop modal", () => {
    const h = fixture(); h.app.poll(); h.reply(0, { status: "success", data: { state: "needs_confirmation", active_session: { id: "52" } } });
    assert.equal(h.nodes.takeover.hidden, true); assert.equal(h.logins.length, 0);
    assert.match(h.nodes.statusText.textContent, /melalui ARSITA/);
    h.nodes.takeoverConfirm.fire("click"); assert.equal(h.calls.length, 1); h.app.dispose();
});

test("keyboard focus stays in the takeover dialog and Escape cancels the new login", () => {
    const h = fixture({ manualMode: true }); h.app.poll(); h.reply(0, manualConfirmation());
    h.nodes.takeover.fire("keydown", { key: "Tab", target: h.nodes.takeoverCancel });
    assert.equal(h.nodes.takeoverConfirm.focusCount, 1);
    h.nodes.takeover.fire("keydown", { key: "Tab", shiftKey: true, target: h.nodes.takeoverConfirm });
    assert.equal(h.nodes.takeoverCancel.focusCount, 2);
    h.nodes.takeover.fire("keydown", { key: "Escape" }); assert.equal(h.calls[1].action, "cancel");
    h.reply(1, { status: "success", data: { state: "cancelled" } }); h.app.dispose();
});

test("manual confirmation sends encoded CSRF and exact session ID through existing transport", () => {
    const network = xhrFixture();
    implementation.transport(network.win, "csrf &=token")("manual_confirm", () => {}, { expected_session_id: "9007199254740993", takeover_confirmed: "1" });
    const body = new URLSearchParams(network.requests[0].body);
    assert.equal(body.get("csrf"), "csrf &=token"); assert.equal(body.get("arsita_qr_action"), "manual_confirm");
    assert.equal(body.get("expected_session_id"), "9007199254740993"); assert.equal(body.get("takeover_confirmed"), "1");
    network.requests[0].respond(200, approved());
});

test("manual CAS conflict can return fresh metadata over HTTP 409 without granting access", () => {
    const network = xhrFixture();
    const h = fixture({ manualMode: true, request: implementation.transport(network.win, "synthetic-csrf") });
    h.app.poll(); network.requests[0].respond(200, manualConfirmation());
    h.nodes.takeoverConfirm.fire("click");
    const conflict = manualConfirmation(); conflict.status = "error"; conflict.message = "Sesi berubah. Periksa perangkat yang akan diganti.";
    conflict.data.active_session.id = "53";
    network.requests[1].respond(409, conflict);
    assert.equal(h.logins.length, 0); assert.equal(h.nodes.takeover.hidden, false);
    assert.equal(h.nodes.takeoverFeedback.textContent, conflict.message);
    h.nodes.takeoverConfirm.fire("click");
    assert.equal(new URLSearchParams(network.requests[2].body).get("expected_session_id"), "53");
    network.requests[2].respond(200, approved()); assert.equal(h.logins.length, 1); h.app.dispose();
});

test("invalid session identifiers never become implicit consent for an absent session", () => {
    const h = fixture({ manualMode: true }); h.app.poll(); h.reply(0, manualConfirmation({ id: "1e3" }));
    assert.equal(h.nodes.takeover.hidden, true); assert.equal(h.logins.length, 0);
    h.nodes.takeoverConfirm.fire("click"); assert.equal(h.calls.length, 1);
    h.app.poll(); h.reply(1, manualConfirmation()); assert.equal(h.nodes.takeover.hidden, false); h.app.dispose();
});

test("read-only manual polling preserves a focused confirmation button after native disabling", () => {
    const h = fixture({ manualMode: true }); h.app.poll(); h.reply(0, manualConfirmation());
    h.nodes.takeoverConfirm.focus(); assert.equal(h.focused(), h.nodes.takeoverConfirm);
    h.app.poll(); assert.equal(h.focused(), null, "native disabled controls lose document focus");
    h.reply(1, manualConfirmation()); assert.equal(h.focused(), h.nodes.takeoverConfirm);
    assert.equal(h.calls.filter(call => call.action === "manual_confirm").length, 0);
    h.app.dispose();
});

test("a completed read-only poll never steals a user's newer focus target", () => {
    const h = fixture({ manualMode: true }); h.app.poll(); h.reply(0, manualConfirmation());
    h.nodes.takeoverConfirm.focus(); h.app.poll();
    const externalInput = new SyntheticNode(); h.focusElsewhere(externalInput);
    h.reply(1, manualConfirmation()); assert.equal(h.focused(), externalInput);
    assert.equal(h.calls.filter(call => call.action === "manual_confirm").length, 0);
    h.app.dispose();
});

test("eighth-date assistance submission remains available and continues normal approval", () => {
    const h = fixture(); h.nodes.manualOpen.fire('click'); h.nodes.manualReason.value = 'HP tertinggal';
    h.nodes.manualForm.fire('submit');
    h.reply(0, manual());
    assert.equal(h.nodes.manualCheck.disabled, false); assert.equal(h.nodes.manualWait.hidden, false);
    assert.equal(h.logins.length, 0);
    h.app.poll(); assert.equal(h.calls.at(-1).action, 'poll');
    const usage = {available:true,today_qr:false,today_used:true,used_days:8,prospective_day_ordinal:8,violation_days:1};
    h.reply(1, { status:'success',data:{state:'approved',redirect:'index.php',manual_usage:usage} });
    assert.deepEqual(h.logins, [['index.php', usage]]); h.app.dispose();
});

test("assistance count or approval alone never displays a successful-login notification", () => {
    const h = fixture({ manualMode: true }); h.app.poll();
    h.reply(0, { status:'success',data:{state:'finalizing',manual:{status:'approved'},manual_usage:{used_days:8}} });
    assert.equal(h.nodes.cancel.disabled, false); assert.equal(h.logins.length, 0);
    h.app.poll(); assert.equal(h.calls.length, 2);
    h.reply(1, approved()); assert.deepEqual(h.logins, [['index.php']]); h.app.dispose();
});

test("unavailable tolerance remains retryable and does not masquerade as expiration", () => {
    const h = fixture({ manualMode: true }); h.app.poll();
    h.reply(0, { status: 'error', message: 'Toleransi belum dapat diperiksa.', data: { state: 'manual_tolerance_unavailable', code: 'MANUAL_TOLERANCE_UNAVAILABLE' } });
    assert.equal(h.nodes.manualCheck.disabled, false); assert.equal(h.nodes.cancel.disabled, false);
    h.app.poll(); assert.equal(h.calls.length, 2); assert.equal(h.logins.length, 0); h.app.dispose();
});

function assistanceUsage(day, extra = {}) {
    return { available:true,today_qr:false,today_used:true,used_days:day,prospective_day_ordinal:day,
        violation_days:Math.max(0,day-7),...extra };
}
test('notification distinguishes seventh tolerance from eighth and later violation dates', () => {
    const seven = implementation.manualLoginNotice(assistanceUsage(7));
    assert.equal(seven.title, 'Toleransi bantuan login'); assert.equal(seven.icon, 'info');
    assert.match(seven.text, /hari ke-7 dari 7/);
    const eight = implementation.manualLoginNotice(assistanceUsage(8));
    assert.equal(eight.title, 'Pelanggaran bantuan login'); assert.equal(eight.icon, 'warning');
    assert.match(eight.text, /Jumlah hari pelanggaran bulan ini: 1 hari/);
    assert.match(implementation.manualLoginNotice(assistanceUsage(10)).text, /3 hari/);
});
test('same-date QR or unavailable and uncommitted counts produce no manual warning', () => {
    for (const input of [undefined, assistanceUsage(8,{today_qr:true}),assistanceUsage(8,{available:false}),
        assistanceUsage(8,{today_used:false}),assistanceUsage(8,{violation_days:0})]) {
        assert.equal(implementation.manualLoginNotice(input), null);
    }
});
test('SweetAlert acknowledges actual successful assistance before a single navigation', () => {
    const calls = [], logins = []; let confirmed;
    const win = { location:{replace:path=>logins.push(path)},Swal:{fire:options=>{
        calls.push(options); return {then:fn=>{confirmed=fn;}};
    }}};
    implementation.completeLogin(win, assistanceUsage(8));
    assert.equal(calls.length,1); assert.equal(calls[0].title,'Pelanggaran bantuan login');
    assert.equal(calls[0].confirmButtonText,'Lanjut ke SIMRS'); assert.deepEqual(logins,[]);
    confirmed(); confirmed(); assert.deepEqual(logins,['index.php']);
});
test('QR success skips assistance modal and notification failures cannot block login', () => {
    const logins = [], calls = [];
    const win = {location:{replace:path=>logins.push(path)},Swal:{fire:options=>{calls.push(options);throw Error('synthetic modal failure');}}};
    implementation.completeLogin(win, assistanceUsage(8,{today_qr:true}));
    assert.deepEqual(calls,[]); assert.deepEqual(logins,['index.php']);
    implementation.completeLogin(win, assistanceUsage(8));
    assert.equal(calls.length,1); assert.deepEqual(logins,['index.php','index.php']);
});
test('without SweetAlert a plain assistance notice remains available before login', () => {
    const events=[];
    implementation.completeLogin({alert:text=>events.push(text),location:{replace:path=>events.push(path)}},assistanceUsage(2));
    assert.match(events[0],/Toleransi bantuan login/);assert.equal(events[1],'index.php');
});
