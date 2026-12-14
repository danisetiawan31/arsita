"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const app = require("../../../client_web/js/scan_simrs.js");

const signed = purpose => Buffer.from(JSON.stringify({ purpose, nonce: "mock-only" })).toString("base64url") + "." + "a".repeat(64);
const token = signed("simrs_access");
const now = 100000;
const position = { timestamp: now, coords: { latitude: -6.1, longitude: 106.6, accuracy: 12 } };
const inspectData = required => ({ purpose: "simrs_access", location_required: required, approved: false, module: { name: "Rawat Jalan" } });
const approvedData = required => ({ ...inspectData(required), approved: true });
const flush = () => new Promise(resolve => setImmediate(resolve));

function flowHarness(overrides = {}) {
    const calls = [];
    const errors = [];
    const approved = [];
    let gps = 0;
    const flow = app.createScanFlow({
        api: async (path, body) => { calls.push({ path, body }); return path === "inspect" ? inspectData(false) : approvedData(false); },
        getPosition: async () => { gps++; return position; }, now: () => now,
        onBusy() {}, onStage() {}, onError: error => errors.push(error), onApproved: async data => approved.push(data), ...overrides
    });
    return { flow, calls, errors, approved, gpsCount: () => gps };
}

test("accepts signed access token raw or in URL without navigating", () => {
    assert.equal(app.extractToken(token), token);
    assert.equal(app.extractToken("https://untrusted.invalid/anything?token=" + token), token);
    assert.throws(() => app.extractToken("https://untrusted.invalid/?token=" + token + "&token=" + token), /Akses SIMRS/);
    assert.throws(() => app.extractToken("javascript:alert(1)"), /Akses SIMRS/);
});

test("attendance QR and malformed tokens are rejected before any API or GPS", async () => {
    const h = flowHarness();
    assert.equal(await h.flow.run(signed("attendance")), false);
    assert.equal(await h.flow.run("QR_ABSENSI_123"), false);
    assert.equal(h.calls.length, 0);
    assert.equal(h.gpsCount(), 0);
    assert.equal(h.errors.length, 2);
    assert.match(h.errors[0].message, /Akses SIMRS/);
});

test("location bypass inspects before scan and never requests GPS", async () => {
    const h = flowHarness();
    assert.equal(await h.flow.run(token), true);
    assert.deepEqual(h.calls.map(call => call.path), ["inspect", "scan"]);
    assert.deepEqual(h.calls[1].body, { token });
    assert.equal(h.gpsCount(), 0);
    assert.equal(h.approved.length, 1);
});

test("required location obtains fresh numeric coordinates only after inspect", async () => {
    const order = [];
    const bodies = [];
    const h = flowHarness({
        api: async (path, body) => { order.push(path); bodies.push(body); return path === "inspect" ? inspectData(true) : approvedData(true); },
        getPosition: async () => { order.push("gps"); return position; }
    });
    assert.equal(await h.flow.run(token), true);
    assert.deepEqual(order, ["inspect", "gps", "scan"]);
    assert.deepEqual(bodies[1], { token, lat: -6.1, lng: 106.6, accuracy: 12 });
});

test("stale, missing, string and out-of-range coordinates cannot reach scan", async () => {
    for (const bad of [
        { ...position, timestamp: now - 10001 }, { ...position, timestamp: undefined },
        { ...position, coords: { ...position.coords, latitude: "-6.1" } },
        { ...position, coords: { ...position.coords, longitude: 181 } },
        { ...position, coords: { ...position.coords, accuracy: NaN } }
    ]) {
        const calls = [];
        const h = flowHarness({ api: async path => { calls.push(path); return inspectData(true); }, getPosition: async () => bad });
        assert.equal(await h.flow.run(token), false);
        assert.deepEqual(calls, ["inspect"]);
        assert.equal(h.errors[0].code, "LOCATION_INVALID");
    }
    assert.deepEqual(app.freshCoordinates({ ...position, timestamp: now - 10000 }, now), { lat: -6.1, lng: 106.6, accuracy: 12 });
});

test("native geolocation disables cached positions and requests high accuracy", async () => {
    let received;
    const result = await app.getFreshPosition({ getCurrentPosition(success, failure, options) { received = options; success(position); } });
    assert.equal(result, position);
    assert.deepEqual(received, { enableHighAccuracy: true, maximumAge: 0, timeout: 10000 });
});

test("GPS permission failure leaves QR unconsumed and retry can succeed", async () => {
    let gpsCalls = 0;
    const calls = [];
    const h = flowHarness({
        api: async path => { calls.push(path); return path === "inspect" ? inspectData(true) : approvedData(true); },
        getPosition: async () => { if (++gpsCalls === 1) throw new Error("Izin lokasi ditolak"); return position; }
    });
    assert.equal(await h.flow.run(token), false);
    assert.deepEqual(calls, ["inspect"]);
    assert.equal(await h.flow.run(token), true);
    assert.deepEqual(calls, ["inspect", "inspect", "scan"]);
});

test("inspect rejection never opens GPS or scans", async () => {
    let gps = 0;
    const h = flowHarness({ api: async () => { throw new Error("QR bukan milik Anda"); }, getPosition: async () => { gps++; return position; } });
    assert.equal(await h.flow.run(token), false);
    assert.equal(gps, 0);
    assert.match(h.errors[0].message, /bukan milik/);
});

test("an already approved request refreshes result without requesting location or scan", async () => {
    const calls = [];
    const h = flowHarness({ api: async path => { calls.push(path); return approvedData(true); } });
    assert.equal(await h.flow.run(token), true);
    assert.deepEqual(calls, ["inspect"]);
    assert.equal(h.gpsCount(), 0);
    assert.equal(h.approved.length, 1);
});

test("duplicate decode has one in-flight operation; cancellation prevents approval", async () => {
    let resolveInspect;
    const calls = [];
    const h = flowHarness({ api: path => { calls.push(path); return new Promise(resolve => { resolveInspect = resolve; }); } });
    const first = h.flow.run(token);
    assert.equal(h.flow.isBusy(), true);
    assert.equal(await h.flow.run(token), false);
    h.flow.cancel();
    resolveInspect(inspectData(false));
    assert.equal(await first, false);
    assert.deepEqual(calls, ["inspect"]);
    assert.equal(h.approved.length, 0);
    assert.equal(h.errors.length, 0);
    assert.equal(h.flow.isBusy(), false);
});

test("server location policy change is surfaced without retrying an unverified approval", async () => {
    const h = flowHarness({ api: async path => {
        if (path === "inspect") return inspectData(false);
        const error = new Error("Lokasi wajib diperiksa"); error.code = "LOCATION_REQUIRED"; throw error;
    } });
    assert.equal(await h.flow.run(token), false);
    assert.equal(h.approved.length, 0);
    assert.equal(h.errors[0].code, "LOCATION_REQUIRED");
    assert.equal(h.gpsCount(), 0);
});

test("API uses the current DEV deployment, bearer auth and exclusively new endpoints", async () => {
    const calls = [];
    const api = app.createApiClient({
        pageUrl: "https://example.test/absen_qr_dev/client_web/scan_simrs.html", getToken: () => "mock-jwt", onUnauthorized() {},
        fetch: async (url, options) => { calls.push({ url, options }); return { ok: true, status: 200, json: async () => ({ status: true, data: {} }) }; }
    });
    await api("me"); await api("inspect", { token });
    assert.equal(calls[0].url, "https://example.test/absen_qr_dev/index.php/api/simrs_access/me");
    assert.equal(calls[0].options.method, "GET");
    assert.equal(calls[1].options.method, "POST");
    assert.equal(calls[1].options.headers.Authorization, "Bearer mock-jwt");
    assert.equal(calls[1].options.cache, "no-store");
    assert.deepEqual(JSON.parse(calls[1].options.body), { token });
    await assert.rejects(api("attendance/scan", {}), /tidak dikenal/);
    assert.equal(calls.length, 2);
});

test("mapping denial does not log out; 401 and explicit auth errors do", async () => {
    let loggedOut = 0;
    let code = "NOT_ELIGIBLE";
    let status = 403;
    const api = app.createApiClient({ pageUrl: "https://example.test/dev/client_web/scan_simrs.html", getToken: () => "mock-jwt", onUnauthorized: () => loggedOut++,
        fetch: async () => ({ ok: false, status, json: async () => ({ status: false, code, message: "Mapping belum tersedia" }) }) });
    await assert.rejects(api("inspect", { token }), /Mapping belum tersedia/);
    assert.equal(loggedOut, 0);
    code = "AUTH_INVALID";
    await assert.rejects(api("me"), /Sesi Anda berakhir/);
    assert.equal(loggedOut, 1);
    status = 401; code = "OTHER";
    await assert.rejects(api("me"), /Sesi Anda berakhir/);
    assert.equal(loggedOut, 2);
});

test("calendar API accepts month and day filters while rejecting duplicate or foreign query fields", async () => {
    const calls = [];
    const api = app.createApiClient({ pageUrl: "https://example.test/absen_qr_dev/client_web/scan_simrs.html", getToken: () => "fixture-jwt", onUnauthorized() {},
        fetch: async (url, options) => { calls.push({ url, options }); return { ok: true, status: 200, json: async () => ({ status: true, data: {} }) }; } });
    await api("history?month=2026-10&page=1&page_size=20");
    await api("history?month=2026-10&page=2&page_size=20&date=2026-10-22");
    assert.match(calls[1].url, /date=2026-10-22$/);
    assert.equal(calls[1].options.headers.Authorization, "Bearer fixture-jwt");
    for (const route of ["history?month=2026-10&karyawan_id=99", "history?month=2026-10&month=2026-11", "history?month=2101-01", "history?month=2026-10&date=2026-11-01", "history?date=2026-10-22", "history?month=2026-10&page_size=51", "history?month=2026-10&page=0"]) {
        await assert.rejects(api(route), /tidak dikenal/);
    }
    assert.equal(calls.length, 2);
});

test("non-JSON 401 still clears the expired session", async () => {
    let loggedOut = 0;
    const api = app.createApiClient({ pageUrl: "https://example.test/dev/client_web/scan_simrs.html", getToken: () => "mock-jwt", onUnauthorized: () => loggedOut++,
        fetch: async () => ({ status: 401, ok: false, json: async () => { throw new Error("HTML"); } }) });
    await assert.rejects(api("me"), /Sesi Anda berakhir/);
    assert.equal(loggedOut, 1);
});

class FakeElement {
    constructor() { this.textContent = ""; this.dataset = {}; this.hidden = false; this.disabled = false; this.children = []; this.events = {}; this.srcObject = null; const classes=new Set();this.classList={toggle(name,on){if(on)classes.add(name);else classes.delete(name);},contains(name){return classes.has(name);}}; }
    addEventListener(name, callback) { this.events[name] = callback; }
    append(child) { this.children.push(child); }
    replaceChildren() { this.children = []; }
    setAttribute(name, value) { this[name] = value; }
    focus() {}
    click() { if (this.events.click) this.events.click({ target: this }); }
    set innerHTML(value) { throw new Error("Untrusted innerHTML write: " + value); }
}

function browserHarness({ eligible = true, items = [], pages = null, me = {} } = {}) {
    const ids = ["simrsPreview", "startSimrsScan", "stopSimrsScan", "simrsStatus", "cameraPlaceholder", "cameraBadge", "accountHeading", "eligibilityNotice", "locationNotice", "reloadSimrsAccess", "approvalResult", "approvedModule", "approvedUser", "simrsHistory", "historyNotice", "refreshSimrsHistory", "openSimrsHistory", "closeSimrsHistory", "simrsHistoryOverlay", "previousSimrsHistory", "nextSimrsHistory", "simrsHistoryPage", "doctorLoginPanel", "doctorPcContext", "doctorAccountList", "selectedDoctorAccount", "doctorLoginNotice", "authorizeDoctorLogin", "cancelDoctorLogin", "doctorTakeoverOverlay", "activeDoctorSessionDetails", "confirmDoctorTakeover", "cancelDoctorTakeover", "simrsTolerance", "simrsTolerancePeriod", "simrsToleranceUsage", "simrsToleranceDetail", "simrsToleranceProgress"];
    const elements = Object.fromEntries(ids.map(id => [id, new FakeElement()]));
    const doc = { hidden: false, events: {}, getElementById: id => elements[id], createElement: () => new FakeElement(), addEventListener(name, callback) { this.events[name] = callback; } };
    const win = { SimrsTolerance: require('../../../assets/js/simrs_tolerance.js'), document: doc, navigator: {}, events: {}, location: { href: "https://example.test/absen_qr_dev/client_web/scan_simrs.html" }, addEventListener(name, callback) { this.events[name] = callback; } };
    const calls = [];
    const cameras = [];
    let stoppedTracks = 0;
    let gps = 0;
    class FakeScanner {
        constructor(video, callback) { this.callback = callback; this.destroyed = false; cameras.push(this); video.srcObject = { getTracks: () => [{ stop: () => stoppedTracks++ }] }; }
        async start() {}
        destroy() { this.destroyed = true; }
    }
    const controller = app.mount(win, {
        loadScanner: async () => FakeScanner, now: () => now,
        getPosition: async () => { gps++; return position; },
        api: async (path, body) => {
            calls.push({ path, body });
            if (path === "me") return { eligible, nama: "Akun uji", eligibility_message: "Mapping dokter belum tersedia", location_required: false, ...me };
            if (path.startsWith("history?")) {
                const page = Number(new URLSearchParams(path.split("?")[1]).get("page"));
                return { items: pages ? pages[page] || [] : items, page, page_size: 20, total: pages ? Object.values(pages).reduce((sum, list) => sum + list.length, 0) : items.length, has_more: pages ? page < Object.keys(pages).length : false };
            }
            return path === "inspect" ? inspectData(false) : { ...approvedData(false), module: { name: "<img src=x onerror=alert(1)>" } };
        }
    });
    return { controller, elements, win, doc, calls, cameras, gpsCount: () => gps, stoppedTracks: () => stoppedTracks };
}

test("browser: ineligible account displays mapping notice and disables camera without logout", async () => {
    const h = browserHarness({ eligible: false }); await flush();
    assert.equal(h.elements.startSimrsScan.disabled, true);
    assert.match(h.elements.eligibilityNotice.textContent, /Mapping dokter/);
    assert.equal(h.cameras.length, 0);
    assert.deepEqual(h.calls.map(call => call.path), ["me"]);
});

test("browser: render history as text; camera stops on decode; approval returns to attendance", async () => {
    const h = browserHarness({ items: [{ nama_modul: "<script>attack</script>", nama_unit: "Unit", nama_ruang: "Ruang", login_at: "2026-10-21 08:00:00", location_required: false }] });
    await flush();
    assert.equal(h.elements.startSimrsScan.disabled, false);
    h.elements.openSimrsHistory.click(); await flush();
    assert.equal(h.elements.simrsHistory.children[0].children[0].textContent, "<script>attack</script>");
    await h.controller.startCamera();
    h.cameras[0].callback({ data: token });
    await flush();
    assert.equal(h.cameras[0].destroyed, true);
    assert.equal(h.stoppedTracks(), 1);
    assert.equal(h.gpsCount(), 0);
    assert.equal(h.elements.approvalResult.hidden, false);
    assert.equal(h.elements.approvedModule.textContent, "<img src=x onerror=alert(1)>");
    assert.equal(h.elements.startSimrsScan.disabled, true);
    assert.equal(h.elements.simrsHistoryOverlay.hidden, true);
    assert.equal(h.win.location.href, "scan.html");
    assert.deepEqual(h.calls.map(call => call.path), ["me", "history?page=1&page_size=20", "inspect", "scan"]);
    await h.controller.startCamera();
    assert.equal(h.cameras.length, 1);
});

test("browser: background and pagehide clean up camera tracks", async () => {
    const h = browserHarness(); await flush();
    await h.controller.startCamera();
    h.doc.hidden = true; h.doc.events.visibilitychange();
    assert.equal(h.cameras[0].destroyed, true);
    assert.equal(h.stoppedTracks(), 1);
    h.doc.hidden = false;
    await h.controller.startCamera();
    h.win.events.pagehide();
    assert.equal(h.cameras[1].destroyed, true);
    assert.equal(h.stoppedTracks(), 2);
    h.cameras[1].callback({ data: token });
    await flush();
    assert.equal(h.calls.some(call => call.path === "scan"), false);
});

test("browser: consumed manual history explicitly labels admin approval, never GPS validation", async () => {
    const h = browserHarness({ items: [{ access_method: "manual", nama_modul: "Modul manual", nama_unit: "Unit", nama_ruang: "Ruang",
        login_at: "2026-10-21 09:00:00", st_akses_simrs: null, location_required: false,
        decided_by_name: "<img src=x onerror=alert(1)>" }] });
    await flush();
    h.elements.openSimrsHistory.click(); await flush();
    const texts = h.elements.simrsHistory.children[0].children.map(child => child.textContent);
    assert.ok(texts.includes("Manual · Persetujuan admin"));
    assert.ok(texts.includes("Disetujui oleh <img src=x onerror=alert(1)>"));
    assert.equal(texts.some(text => text === "Lokasi diperiksa" || text === "Tanpa pemeriksaan lokasi"), false);
});

test("browser: manual label overrides a stale location-required field, QR labels stay unchanged", async () => {
    const h = browserHarness({ items: [
        { access_method: "manual", nama_modul: "Manual", login_at: "2026-10-21 09:00:00", location_required: true },
        { access_method: "qr", nama_modul: "QR", login_at: "2026-10-21 08:00:00", location_required: true }
    ] });
    await flush();
    h.elements.openSimrsHistory.click(); await flush();
    const cards = h.elements.simrsHistory.children;
    assert.ok(cards[0].children.some(child => child.textContent === "Manual · Persetujuan admin"));
    assert.ok(cards[1].children.some(child => child.textContent === "Lokasi diperiksa"));
});

test("browser: history is requested only from its button, with pagination beyond twenty records", async () => {
    const h = browserHarness({ pages: { 1: Array.from({ length: 20 }, (_, id) => ({ nama_modul: "Page1 " + id, login_at: "2026-10-21 08:00:00", location_required: false })), 2: [{ nama_modul: "Older access", login_at: "2026-10-20 08:00:00", location_required: false }] } });
    await flush(); assert.deepEqual(h.calls.map(call => call.path), ["me"]);
    assert.equal(h.elements.simrsHistoryOverlay.hidden, true);
    h.elements.openSimrsHistory.click(); await flush();
    assert.equal(h.elements.simrsHistoryOverlay.hidden, false);
    assert.equal(h.elements.simrsHistory.children.length, 20);
    assert.equal(h.elements.nextSimrsHistory.disabled, false);
    h.elements.nextSimrsHistory.click(); await flush();
    assert.equal(h.elements.simrsHistory.children[0].children[0].textContent, "Older access");
    assert.match(h.elements.simrsHistoryPage.textContent, /Halaman 2.*21 akses/);
    assert.equal(h.elements.nextSimrsHistory.disabled, true);
    assert.equal(h.elements.previousSimrsHistory.disabled, false);
    h.elements.closeSimrsHistory.click();
    assert.equal(h.elements.simrsHistoryOverlay.hidden, true);
    assert.ok(h.calls.some(call => call.path === "history?page=2&page_size=20"));
});

test("browser: history displays real registry logout metadata as escaped text", async () => {
    const h = browserHarness({ items: [{ nama_modul: "Rawat Jalan", login_at: "2026-10-21 08:00:00", location_required: false,
        session_status: "closed", client_ip: "<img onerror=bad()>", logout_at: "2026-10-21 09:00:00", logout_reason: "takeover" }] });
    await flush(); h.elements.openSimrsHistory.click(); await flush();
    const text = h.elements.simrsHistory.children[0].children.find(child => child.className === "history-session-state").textContent;
    assert.match(text, /PC <img onerror=bad\(\)>/);
    assert.match(text, /Akses dipindahkan/);
});

test("browser: canonical SIMRS logout reasons have accurate history labels", async () => {
    const expected = { akses_diubah: "Pengaturan akses berubah", logout_manual: "Logout", pindah_pc: "Akses dipindahkan ke PC lain", kedaluwarsa: "Masa akses berakhir", timeout: "Batas waktu tidak aktif" };
    const h = browserHarness({ items: Object.keys(expected).map(reason => ({ nama_modul: "SIMRS", login_at: "2026-10-21 08:00:00", location_required: false,
        session_status: "closed", logout_at: "2026-10-21 09:00:00", logout_reason: reason })) });
    await flush(); h.elements.openSimrsHistory.click(); await flush();
    h.elements.simrsHistory.children.forEach((card, index) => {
        const text = card.children.find(child => child.className === "history-session-state").textContent;
        assert.ok(text.startsWith(Object.values(expected)[index] + " · "));
    });
});


test("browser: policy one explains direct username/password login while QR remains optional", async () => {
    const h = browserHarness({ me: { qr_required: false, st_akses_simrs: 1, login_mode: "password" } }); await flush();
    assert.match(h.elements.eligibilityNotice.textContent, /username\/password tanpa scan QR ARSITA/);
    assert.match(h.elements.locationNotice.textContent, /Login Akun.*opsional/);
    assert.equal(h.elements.startSimrsScan.disabled, false);
    assert.equal(h.gpsCount(), 0);
    assert.deepEqual(h.calls.map(call => call.path), ["me"]);
});

test("browser: required policy still explains GPS validation for QR", async () => {
    const h = browserHarness({ me: { qr_required: true, st_akses_simrs: null, location_required: true, login_mode: "qr" } }); await flush();
    assert.match(h.elements.locationNotice.textContent, /Lokasi Anda diperiksa/);
    assert.equal(h.elements.startSimrsScan.disabled, false);
    assert.equal(h.gpsCount(), 0);
});

test("browser: password session history never claims a QR scan or GPS check", async () => {
    const h = browserHarness({ items: [{ access_method: "password", nama_modul: "Klinik", login_at: "2026-10-22 08:00:00", location_required: true }] });
    await flush();h.elements.openSimrsHistory.click();await flush();
    const texts = h.elements.simrsHistory.children[0].children.map(child => child.textContent);
    assert.ok(texts.includes("Username/password · Tanpa scan QR ARSITA"));
    assert.equal(texts.some(text => text === "Lokasi diperiksa" || text === "Manual · Persetujuan admin"), false);
});

test('browser: violation notice never blocks QR scanning or requests GPS before a scan', async () => {
    const h=browserHarness({me:{tolerance:{available:true,limit_days:7,used_days:9,remaining_days:0,period:'2026-10',today_used:false,manual_allowed:true}}});await flush();
    assert.equal(h.elements.startSimrsScan.disabled,false);assert.equal(h.elements.simrsTolerance.hidden,false);
    assert.equal(h.elements.simrsTolerance.classList.contains('has-violations'),true);
    assert.match(h.elements.simrsToleranceUsage.textContent,/9\/7 hari/);assert.match(h.elements.simrsToleranceDetail.textContent,/Pelanggaran: 2 hari/);
    assert.equal(h.elements.simrsToleranceProgress.value,100);assert.equal(h.gpsCount(),0);assert.deepEqual(h.calls.map(c=>c.path),['me']);
});
test('browser: QR today is shown green while monthly violation history remains visible', async () => {
    const h=browserHarness({me:{tolerance:{available:true,limit_days:7,used_days:8,remaining_days:0,period:'2026-10',today_used:false,today_qr:true,manual_allowed:true}}});await flush();
    assert.equal(h.elements.simrsTolerance.classList.contains('has-qr-today'),true);
    assert.match(h.elements.simrsToleranceDetail.textContent,/hijau dan tidak mengurangi toleransi/);
    assert.match(h.elements.simrsToleranceDetail.textContent,/Total pelanggaran bulan ini: 1 hari/);assert.equal(h.elements.startSimrsScan.disabled,false);
});
