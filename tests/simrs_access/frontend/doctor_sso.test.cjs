"use strict";
const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const app = require("../../../client_web/js/scan_simrs.js");

const now = 1_000_000;
const loginRef = "a".repeat(64);
const token = Buffer.from(JSON.stringify({ purpose: "simrs_doctor_login", login_ref: loginRef })).toString("base64url") + "." + "b".repeat(64);
const position = { timestamp: now, coords: { latitude: -6.1, longitude: 106.6, accuracy: 8 } };
const accounts = [
    { simrs_user_id: 99, nama_user: "account-a", modul_id: 4, nama_modul: "Klinik", unit_id: 1, nama_unit: "Penyakit Dalam", ruang_id: 0, nama_ruang: null },
    { simrs_user_id: 228, nama_user: "account-b", modul_id: 4, nama_modul: "Klinik", unit_id: 1, nama_unit: "Penyakit Dalam", ruang_id: 0, nama_ruang: null },
    { simrs_user_id: 1444, nama_user: "account-igd", modul_id: 15, nama_modul: "IGD", unit_id: 9, nama_unit: "IGD", ruang_id: 0, nama_ruang: null }
];
const activeSession = id => ({ id: String(id), modul_id: 11, nama_modul: "Rawat Inap", nama_unit: "Unit aktif", nama_ruang: null, client_ip: "192.0.2.1", logged_in_at: "2026-10-21 08:00:00" });
const flush = () => new Promise(resolve => setImmediate(resolve));

function harness(options = {}) {
    const calls = [], errors = [], prompts = [], completed = [], updates = [], stages = [];
    let gps = 0, active = options.active || null, status = "approved";
    const timers = new Map(); let nextTimer = 0;
    async function api(route, body, signal) {
        calls.push({ route, body, signal });
        if (options.api) return options.api(route, body, signal);
        if (route === "inspect") return { purpose: "simrs_doctor_login", login_ref: loginRef, location_required: Boolean(options.required), desktop: { ip: "192.0.2.2" }, expires_at: now / 1000 + 23 };
        if (route === "claim") return { purpose: "simrs_doctor_login", login_ref: loginRef, state: "claimed", claim_expires_at: now / 1000 + 600 };
        if (route === "accounts") return { purpose: "simrs_doctor_login", login_ref: loginRef, state: "claimed", location_required: Boolean(options.required), accounts: options.locked ? accounts.slice(0, 1) : accounts, account_locked: Boolean(options.locked), active_session: active };
        if (route === "authorize") return { state: "approved", login_ref: loginRef, module: { id: 4, name: "Klinik" } };
        if (route === "status") return { state: status, login_ref: loginRef, active_session: active };
        if (route === "cancel") return { state: "cancelled" };
        throw new Error("Unexpected route: " + route);
    }
    const flow = app.createDoctorLoginFlow({ api, now: () => now,
        getPosition: async signal => { gps++; return options.getPosition ? options.getPosition(signal) : position; },
        schedule: callback => { const id = ++nextTimer; timers.set(id, callback); return id; }, unschedule: id => timers.delete(id),
        onError: error => errors.push(error), onTakeoverRequired: state => prompts.push(state), onAccounts: state => updates.push(state),
        onCompleted: state => completed.push(state), onStage: stage => stages.push(stage)
    });
    return { flow, calls, errors, prompts, completed, updates, stages, timers, gps: () => gps, setStatus: value => { status = value; }, setActive: value => { active = value; } };
}

test("new QR purpose dispatches without accepting attendance or navigating QR URLs", () => {
    assert.equal(app.parseQr(token).purpose, "simrs_doctor_login");
    assert.equal(app.parseQr("https://untrusted.invalid/?token=" + token).token, token);
    const wrong = Buffer.from(JSON.stringify({ purpose: "attendance" })).toString("base64url") + "." + "a".repeat(64);
    assert.throws(() => app.parseQr(wrong), /Akses SIMRS/);
});

test("inspect -> claim -> accounts; bypass never touches GPS or automatically authorizes", async () => {
    const h = harness(); assert.equal(await h.flow.run(token), true);
    assert.deepEqual(h.calls.map(call => call.route), ["inspect", "claim", "accounts"]);
    assert.deepEqual(h.calls[1].body, { token });
    assert.equal(h.gps(), 0); assert.equal(h.flow.hasSession(), true);
    assert.equal(h.flow.getState().selected_id, null);
    assert.equal(h.calls.some(call => call.route === "authorize"), false);
});

test("group labels preserve distinct USER_IDs for identical module/unit/room", async () => {
    const groups = app.groupAccounts(accounts);
    assert.equal(groups.length, 2);
    assert.deepEqual(groups[0].accounts.map(account => account.simrs_user_id), [99, 228]);
    assert.equal(groups[1].name, "IGD");
    const h = harness(); await h.flow.run(token);
    assert.equal(h.flow.select(228), true);
    assert.equal(h.flow.getState().selected_id, "228");
    assert.equal(h.flow.select(999999), false);
    assert.equal(h.flow.getState().selected_id, "228");
});

test("location-required claim and authorization each request fresh GPS", async () => {
    const h = harness({ required: true }); await h.flow.run(token); h.flow.select(99);
    assert.equal(await h.flow.authorize(), true);
    assert.equal(h.gps(), 2);
    const claim = h.calls.find(call => call.route === "claim").body;
    const authorization = h.calls.find(call => call.route === "authorize").body;
    assert.deepEqual({ lat: claim.lat, lng: claim.lng, accuracy: claim.accuracy }, { lat: -6.1, lng: 106.6, accuracy: 8 });
    assert.equal(authorization.lat, -6.1);
    assert.equal(authorization.simrs_user_id, 99);
    assert.equal(authorization.expected_session_id, null);
    assert.equal(authorization.takeover_confirmed, false);
    assert.equal("password" in authorization || "username" in authorization || "KUNCI" in authorization, false);
});

test("stale or denied location cannot claim or authorize a computer", async () => {
    const denied = harness({ required: true, getPosition: async () => { throw new Error("GPS denied"); } });
    assert.equal(await denied.flow.run(token), false);
    assert.deepEqual(denied.calls.map(call => call.route), ["inspect"]);
    const stale = harness({ required: true, getPosition: async () => ({ ...position, timestamp: now - 10001 }) });
    assert.equal(await stale.flow.run(token), false);
    assert.equal(stale.errors[0].code, "LOCATION_INVALID");
    assert.equal(stale.calls.some(call => call.route === "claim"), false);
});

test("explicit account selection is required before Masuk di PC ini", async () => {
    const h = harness(); await h.flow.run(token);
    assert.equal(await h.flow.authorize(), false);
    assert.equal(h.errors[0].code, "ACCOUNT_REQUIRED");
    assert.equal(h.calls.some(call => call.route === "authorize"), false);
});

test("active PC triggers explicit prompt before authorization; confirmation binds exact session ID", async () => {
    const h = harness({ active: activeSession(10) }); await h.flow.run(token); h.flow.select(228);
    assert.equal(await h.flow.authorize(), false);
    assert.equal(h.prompts[0].active_session.id, "10");
    assert.equal(h.calls.some(call => call.route === "authorize"), false);
    assert.equal(await h.flow.authorize({ takeover_confirmed: true, expected_session_id: "9" }), false);
    assert.equal(h.calls.some(call => call.route === "authorize"), false);
    assert.equal(await h.flow.authorize({ takeover_confirmed: true, expected_session_id: "10" }), true);
    const sent = h.calls.find(call => call.route === "authorize").body;
    assert.equal(sent.expected_session_id, "10"); assert.equal(sent.takeover_confirmed, true); assert.equal(sent.simrs_user_id, 228);
});

test("cancelling takeover closes only the new owned claim and never logs out existing PC", async () => {
    const h = harness({ active: activeSession(10) }); await h.flow.run(token); h.flow.select(99);
    await h.flow.authorize(); h.flow.cancel(); await flush();
    assert.equal(h.flow.hasSession(), false);
    assert.deepEqual(h.calls.at(-1).body, { login_ref: loginRef });
    assert.equal(h.calls.at(-1).route, "cancel");
    assert.equal(h.calls.some(call => call.route === "authorize" || call.route === "logout"), false);
});

test("SESSION_CHANGED refreshes accounts and demands new confirmation without auto-eviction", async () => {
    let active = activeSession(10), authorizations = 0;
    const h = harness({ api: async route => {
        if (route === "inspect") return { purpose: "simrs_doctor_login", login_ref: loginRef, location_required: false };
        if (route === "claim") return { purpose: "simrs_doctor_login", login_ref: loginRef, claim_expires_at: now / 1000 + 600 };
        if (route === "accounts") return { purpose: "simrs_doctor_login", accounts, location_required: false, active_session: active };
        if (route === "authorize") {
            authorizations++;
            if (authorizations === 1) { active = activeSession(20); const error = new Error("Session changed"); error.code = "SESSION_CHANGED"; error.data = { active_session: active }; throw error; }
            return { state: "approved" };
        }
        return { state: "approved" };
    } });
    await h.flow.run(token); h.flow.select(99);
    assert.equal(await h.flow.authorize({ takeover_confirmed: true, expected_session_id: "10" }), false);
    assert.equal(authorizations, 1); assert.equal(h.prompts.at(-1).active_session.id, "20");
    assert.equal(await h.flow.authorize({ takeover_confirmed: true, expected_session_id: "10" }), false);
    assert.equal(authorizations, 1);
    assert.equal(await h.flow.authorize({ takeover_confirmed: true, expected_session_id: "20" }), true);
    assert.equal(authorizations, 2);
});

test("PC acknowledgement controls success; approved/finalizing cannot prematurely show completed", async () => {
    const h = harness(); await h.flow.run(token); h.flow.select(1444); await h.flow.authorize();
    assert.equal(h.completed.length, 0); assert.equal(h.flow.select(99), false);
    h.setStatus("finalizing"); await h.flow.poll(); assert.equal(h.completed.length, 0);
    h.setStatus("completed"); await h.flow.poll();
    assert.equal(h.completed.length, 1); assert.equal(h.completed[0].selected_id, "1444");
    assert.equal(h.flow.hasSession(), false); assert.equal(h.timers.size, 0);
});

test("needs_confirmation after approval freezes selected account and asks again for a new active ID", async () => {
    const h = harness(); await h.flow.run(token); h.flow.select(228); await h.flow.authorize();
    h.setActive(activeSession(30)); h.setStatus("needs_confirmation"); await h.flow.poll();
    assert.equal(h.prompts.at(-1).active_session.id, "30");
    assert.equal(h.flow.select(99), false); assert.equal(h.flow.getState().selected_id, "228");
    assert.equal(h.calls.filter(call => call.route === "authorize").length, 1);
});

test("duplicate decode has one request; cancellation discards an in-flight response", async () => {
    let release;
    const h = harness({ api: () => new Promise(resolve => { release = resolve; }) });
    const first = h.flow.run(token); assert.equal(await h.flow.run(token), false);
    h.flow.cancel(); release({ purpose: "simrs_doctor_login", login_ref: loginRef, location_required: false });
    assert.equal(await first, false);
    assert.deepEqual(h.calls.map(call => call.route), ["inspect"]); assert.equal(h.flow.hasSession(), false);
});

test("SSO API errors retain active-session metadata and use the DEV service only", async () => {
    const requests = [];
    const api = app.createApiClient({ service: "simrs_doctor_login", pageUrl: "https://example.test/absen_qr_dev/client_web/scan_simrs.html", getToken: () => "mock-jwt", onUnauthorized() {},
        fetch: async (url, options) => { requests.push({ url, options }); return { status: 409, ok: false, json: async () => ({ status: false, code: "SESSION_CHANGED", message: "Changed", data: { active_session: activeSession(20) } }) }; } });
    await assert.rejects(api("authorize", { login_ref: loginRef }), error => error.code === "SESSION_CHANGED" && error.data.active_session.id === "20");
    assert.equal(requests[0].url, "https://example.test/absen_qr_dev/index.php/api/simrs_doctor_login/authorize");
    assert.equal(requests[0].options.headers.Authorization, "Bearer mock-jwt");
    await assert.rejects(api("scan", {}), /tidak dikenal/);
    await assert.rejects(api("../auth/login", {}), /tidak dikenal/);
});

class Element {
    constructor() { this.textContent = ""; this.className = ""; this.children = []; this.events = {}; this.dataset = {}; this.hidden = false; this.disabled = false; this.attrs = {}; this.srcObject = null; }
    append(child) { this.children.push(child); }
    replaceChildren() { this.children = []; }
    setAttribute(name, value) { this.attrs[name] = value; }
    addEventListener(name, callback) { this.events[name] = callback; }
    click() { if (!this.disabled && this.events.click) this.events.click({ target: this }); }
    focus() {}
    set innerHTML(value) { throw new Error("Unsafe HTML: " + value); }
}

function browser({ active = null, locked = false } = {}) {
    const html = fs.readFileSync(path.join(__dirname, "../../../client_web/scan_simrs.html"), "utf8");
    const nodes = Object.fromEntries(Array.from(html.matchAll(/id="([^"]+)"/g), match => [match[1], new Element()]));
    const document = { hidden: false, events: {}, getElementById: id => nodes[id], createElement: () => new Element(), addEventListener(name, cb) { this.events[name] = cb; } };
    const win = { document, navigator: {}, location: { href: "https://example.test/dev/client_web/scan_simrs.html" }, events: {}, addEventListener(name, cb) { this.events[name] = cb; } };
    const oldCalls = [], newCalls = [], scanners = []; let status = "approved";
    class Scanner { constructor(video, callback) { this.callback = callback; scanners.push(this); } async start() {} destroy() { this.destroyed = true; } }
    const controller = app.mount(win, {
        now: () => now, schedule: () => 1, unschedule() {}, loadScanner: async () => Scanner,
        api: async route => { oldCalls.push(route); if (route === "me") return { eligible: true, nama: "Synthetic doctor", location_required: false }; return { items: [], page: 1, total: 0, has_more: false }; },
        doctorApi: async (route, body) => {
            newCalls.push({ route, body });
            if (route === "inspect") return { purpose: "simrs_doctor_login", login_ref: loginRef, location_required: false, desktop: { ip: "192.0.2.2" } };
            if (route === "claim") return { purpose: "simrs_doctor_login", login_ref: loginRef, claim_expires_at: now / 1000 + 600 };
            if (route === "accounts") return { purpose: "simrs_doctor_login", account_locked: locked, accounts: (locked ? accounts.slice(0, 1) : accounts).map(account => ({ ...account, nama_unit: "<img onerror=bad()>" })), location_required: false, active_session: active };
            if (route === "authorize") return { state: "approved" };
            return { state: status };
        }
    });
    return { nodes, win, controller, scanners, newCalls, oldCalls, setStatus: value => { status = value; } };
}

test("browser: scan -> flat choices -> explicit click -> PC acknowledgement -> return to attendance", async () => {
    const h = browser(); await flush(); await h.controller.startCamera(); h.scanners[0].callback({ data: token }); await flush();
    assert.equal(h.nodes.doctorLoginPanel.hidden, false); assert.equal(h.nodes.authorizeDoctorLogin.disabled, true);
    const choices = h.nodes.doctorAccountList.children;
    assert.equal(choices[0].children[0].children[0].textContent, "<img onerror=bad()>");
    assert.equal(choices.length, 3); // One card for every distinct USER_ID, without group headings.
    choices[1].click(); assert.equal(h.nodes.authorizeDoctorLogin.disabled, false);
    h.nodes.authorizeDoctorLogin.click(); await flush();
    assert.equal(h.newCalls.find(call => call.route === "authorize").body.simrs_user_id, 228);
    assert.notEqual(h.nodes.simrsStatus.dataset.kind, "success");
    h.setStatus("completed"); await h.controller.doctorFlow.poll();
    assert.equal(h.nodes.simrsStatus.dataset.kind, "success");
    assert.equal(h.nodes.startSimrsScan.disabled, true);
    assert.equal(h.win.location.href, "scan.html");
    assert.deepEqual(h.oldCalls, ["me"]);
});

test("browser: takeover prompt shows old PC context; cancelling preserves it", async () => {
    const h = browser({ active: { ...activeSession(10), nama_modul: "<script>bad()</script>" } });
    await flush(); await h.controller.startCamera(); h.scanners[0].callback({ data: token }); await flush();
    h.nodes.doctorAccountList.children[0].click(); h.nodes.authorizeDoctorLogin.click(); await flush();
    assert.equal(h.nodes.doctorTakeoverOverlay.hidden, false);
    const details = h.nodes.activeDoctorSessionDetails.children.map(node => node.textContent).join(" ");
    assert.match(details, /<script>bad\(\)<\/script>/); assert.match(details, /192\.0\.2\.1/);
    assert.equal(h.newCalls.some(call => call.route === "authorize"), false);
    h.nodes.cancelDoctorTakeover.click(); await flush();
    assert.equal(h.nodes.doctorTakeoverOverlay.hidden, true);
    assert.equal(h.newCalls.at(-1).route, "cancel");
    assert.equal(h.newCalls.some(call => call.route === "authorize"), false);
});


test("password-bound compact QR selects only its existing account and waits for desktop completion", async () => {
    const h = harness({ locked: true, required: true });
    assert.equal(await h.flow.run(token), true);
    assert.equal(h.flow.getState().selected_id, "99");
    assert.equal(h.flow.select(228), false);
    assert.deepEqual(h.calls.map(call => call.route), ["inspect", "claim", "accounts", "authorize"]);
    assert.equal(h.calls[3].body.simrs_user_id, 99);
    assert.equal(h.calls[3].body.takeover_confirmed, false);
    assert.equal(h.gps(), 2);
    assert.equal(h.completed.length, 0);
    h.setStatus("completed"); await h.flow.poll();
    assert.equal(h.completed.length, 1);
});

test("password-bound QR prompts before any authorization and binds the exact previous device", async () => {
    const h = harness({ locked: true, active: activeSession(71) });
    await h.flow.run(token);
    assert.equal(h.prompts.length, 1);
    assert.equal(h.calls.some(call => call.route === "authorize"), false);
    assert.equal(h.flow.getState().selected_id, "99");
    await h.flow.authorize({ expected_session_id: "70", takeover_confirmed: true });
    assert.equal(h.calls.some(call => call.route === "authorize"), false);
    await h.flow.authorize({ expected_session_id: "71", takeover_confirmed: true });
    assert.deepEqual(h.calls.find(call => call.route === "authorize").body, { login_ref: loginRef, simrs_user_id: 99, expected_session_id: "71", takeover_confirmed: true });
    assert.equal(h.completed.length, 0);
});

test("password-bound QR cancellation leaves existing device unmodified", async () => {
    const h = harness({ locked: true, active: activeSession(72) });
    await h.flow.run(token); h.flow.cancel(); await flush();
    assert.deepEqual(h.calls.map(call => call.route), ["inspect", "claim", "accounts", "cancel"]);
    assert.equal(h.flow.hasSession(), false);
});

test("browser: bound verification QR automatically opens the same takeover dialog", async () => {
    const h = browser({ locked: true, active: activeSession(73) });
    await flush(); await h.controller.startCamera(); h.scanners[0].callback({ data: token }); await flush();
    assert.equal(h.nodes.doctorTakeoverOverlay.hidden, false);
    assert.equal(h.nodes.doctorAccountList.children.length, 1);
    assert.equal(h.newCalls.some(call => call.route === "authorize"), false);
    assert.match(h.nodes.activeDoctorSessionDetails.children.map(node => node.textContent).join(" "), /Perangkat: 192\.0\.2\.1/);
    h.nodes.confirmDoctorTakeover.click(); await flush();
    assert.equal(h.newCalls.find(call => call.route === "authorize").body.expected_session_id, "73");
    const html = fs.readFileSync(path.join(__dirname, "../../../client_web/scan_simrs.html"), "utf8");
    assert.match(html, /Pindahkan akses ke perangkat ini\?/);
    assert.doesNotMatch(html, /Pindahkan akses ke PC ini\?/);
});
