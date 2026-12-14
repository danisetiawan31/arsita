"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const source = fs.readFileSync(path.resolve(__dirname, "../../../application/views/admin/simrs_access_monitor.php"), "utf8");
const script = source.match(/<script id="simrs-monitoring-script">([\s\S]*?)<\/script>/)[1];
const copy = value => JSON.parse(JSON.stringify(value));
const flush = () => new Promise(resolve => setImmediate(resolve));
const row = overrides => ({ id: "100000000000000007", nama_dokter: "dr. Dokter Fixture", nama_user: "dokterfixture", nama_modul: "Klinik", nama_unit: "Penyakit Dalam", nama_ruang: null,
    login_method: "qr", client_ip: "192.0.2.10", client_user_agent: "Fixture Browser", logged_in_at: "2026-10-24 09:15:00", last_seen_at: "2026-10-24 09:16:00", expires_at: "2026-10-24 10:15:00",
    logout_at: null, logout_reason: null, effective_status: "active", decided_by_name: null, ...overrides });
const listing = overrides => ({ ready: true, setup_message: "", server_time: "2026-10-24 09:17:00", rows: [row()],
    summary: { total_logins: 120, active_sessions: 10, closed_sessions: 100, expired_sessions: 10 },
    filters: { date_from: "2026-10-24", date_to: "2026-10-24", q: "", method: "all", status: "all", module_id: "all", page: 1, per_page: 20 },
    options: { modules: [{ id: "4", name: "Klinik" }, { id: "99", name: "IGD" }] },
    pagination: { page: 1, per_page: 20, total: 120, total_pages: 6, has_next: true, has_previous: false, has_more: true }, ...overrides });
const reply = data => ({ status: true, data });

class Element {
    constructor(tag, document) { this.tagName = tag.toUpperCase(); this.document = document; this.children = []; this.listeners = {}; this.attributes = {}; this.hidden = false; this.disabled = false; this.value = ""; this.checked = false; this._text = ""; this.className = ""; }
    set textContent(value) { this._text = String(value); this.children = []; }
    get textContent() { return this._text + this.children.map(child => child.textContent).join(""); }
    set innerHTML(value) { throw Error("Unsafe HTML insertion in monitoring view"); }
    appendChild(child) { this.children.push(child); return child; }
    setAttribute(name, value) { this.attributes[name] = String(value); }
    addEventListener(name, handler) { (this.listeners[name] ||= []).push(handler); }
    querySelectorAll(selector) { const items = []; const visit = el => { for (const child of el.children) { if (child.tagName.toLowerCase() === selector) items.push(child); visit(child); } }; visit(this); return items; }
    async fire(name, event = {}) { return Promise.all((this.listeners[name] || []).map(handler => handler({ preventDefault() {}, ...event }))); }
}

function harness(initial = listing(), responder = null, options = {}) {
    const nodes = {}, calls = [], navigation = [], timers = new Map(), windowListeners = {}, documentListeners = {};
    let timerID = 0;
    const document = { hidden: false, getElementById(id) { return nodes[id] ||= new Element("div", document); }, createElement(tag) { return new Element(tag, document); }, addEventListener(name, handler) { (documentListeners[name] ||= []).push(handler); } };
    const window = { location: { href: "https://fixture.invalid/absen_qr_dev/index.php/admin/simrs_access_monitor", origin: "https://fixture.invalid", assign(url) { navigation.push(url); } }, addEventListener(name, handler) { (windowListeners[name] ||= []).push(handler); } };
    const values = [copy(initial), options.endpoint || "/absen_qr_dev/index.php/admin/simrs_access_monitor/data", options.login || "/absen_qr_dev/index.php/admin/login"];
    let expression = 0;
    const executable = script.replace(/<\?=[\s\S]*?\?>/g, () => JSON.stringify(values[expression++])); assert.equal(expression, 3);
    const fetch = async (url, requestOptions) => {
        const call = { url, method: requestOptions.method, options: requestOptions }; calls.push(call);
        const result = responder ? await responder(call, calls.length) : reply(copy(initial));
        if (result && typeof result.json === "function") return result;
        return { ok: true, status: 200, async json() { return result; } };
    };
    vm.runInNewContext(executable, { document, window, fetch, URL, AbortController, console,
        setTimeout(callback, delay) { timers.set(++timerID, { callback, delay }); return timerID; }, clearTimeout(id) { timers.delete(id); } }, { filename: "simrs_access_monitor.inline.js" });
    return { nodes, calls, navigation, timers, document, windowListeners, async submit() { await nodes.filterForm.fire("submit"); await flush(); }, async refresh() { await nodes.refreshButton.fire("click"); await flush(); }, async timer(delay) { const found = [...timers].find(([, item]) => item.delay === delay); assert.ok(found, "timer " + delay + " exists"); timers.delete(found[0]); await found[1].callback(); await flush(); } };
}

test("initial monitoring displays successful sessions and complete filtered summary without requesting data", () => {
    const h = harness();
    assert.match(h.nodes.loginRows.textContent, /dr\. Dokter Fixture/); assert.match(h.nodes.loginRows.textContent, /Akun: dokterfixture/);
    assert.match(h.nodes.loginRows.textContent, /Penyakit Dalam/); assert.match(h.nodes.loginRows.textContent, /192\.0\.2\.10/);
    assert.equal(h.nodes.summaryTotal.textContent, "120"); assert.equal(h.nodes.summaryActive.textContent, "10"); assert.equal(h.nodes.summaryClosed.textContent, "100"); assert.equal(h.nodes.summaryExpired.textContent, "10");
    assert.equal(h.nodes.loginRows.children.length, 1); assert.equal(h.calls.length, 0); assert.equal(h.timers.size, 0);
    assert.equal(h.nodes.dateFrom.value, "2026-10-24"); assert.equal(h.nodes.dateTo.value, "2026-10-24"); assert.equal(h.nodes.perPage.value, "20");
});

test("both QR and SDM rows show their method, module and actual approver", () => {
    const h = harness(listing({ rows: [row(), row({ id: "9", login_method: "manual", nama_modul: "IGD", nama_unit: null, nama_ruang: "Ruang IGD", decided_by_name: "Admin SDM Fixture" }), row({ id: "10", login_method: "password" })] }));
    const text = h.nodes.loginRows.textContent; assert.match(text, /QR ARSITA/); assert.match(text, /Persetujuan SDM/); assert.match(text, /Disetujui: Admin SDM Fixture/); assert.match(text, /Ruang: Ruang IGD/); assert.match(text, /Username & password/);
});

test("expired sessions never invent a logout time or claim the session was closed", () => {
    const h = harness(listing({ rows: [row({ effective_status: "expired", logout_at: null, logout_reason: null })] }));
    const text = h.nodes.loginRows.textContent; assert.match(text, /Batas sesi terlewati/); assert.match(text, /Keluar: Belum tercatat/); assert.match(text, /Batas sesi: 24 Okt 2026/); assert.doesNotMatch(text, /Ditutup|Logout dari/);
});

test("manual logout and device replacement preserve their distinct recorded reasons", () => {
    const h = harness(listing({ rows: [row({ effective_status: "closed", logout_at: "2026-10-24 09:20:21", logout_reason: "logout_manual" }), row({ effective_status: "closed", logout_at: "2026-10-24 09:21:22", logout_reason: "pindah_pc" })] }));
    const text = h.nodes.loginRows.textContent; assert.match(text, /Ditutup/); assert.match(text, /09\.20\.21 WIB/); assert.match(text, /Logout dari SIMRS/); assert.match(text, /Pindah perangkat/);
});

test("DB local dates retain WIB clock time and last activity rather than relying on browser timezone", () => {
    const h = harness(); const text = h.nodes.loginRows.textContent;
    assert.match(text, /24 Okt 2026 · 09\.15\.00 WIB/); assert.match(text, /Terakhir aktif: 24 Okt 2026 · 09\.16\.00 WIB/);
    assert.match(h.nodes.lastUpdated.textContent, /09\.17\.00 WIB/); assert.doesNotMatch(script, /new Date\([^)]*logged_in_at/);
});

test("metadata, browser details, approver and module options render only as plain text", () => {
    const attack = '<img src=x onerror="alert(1)">';
    const h = harness(listing({ rows: [row({ nama_dokter: attack, nama_user: attack, nama_modul: attack, nama_unit: attack, nama_ruang: attack, client_ip: attack, client_user_agent: attack, login_method: "manual", decided_by_name: attack, logout_reason: attack })], options: { modules: [{ id: "4", name: attack }] } }));
    assert.match(h.nodes.loginRows.textContent, /<img src=x/); assert.equal(h.nodes.loginRows.querySelectorAll("img").length, 0); assert.equal(h.nodes.loginRows.querySelectorAll("script").length, 0); assert.equal(h.nodes.moduleFilter.children[1].textContent, attack);
});

test("filter submit sends only a read-only same-origin GET and the applied filter values", async () => {
    const h = harness();
    h.nodes.dateFrom.value = "2026-10-01"; h.nodes.dateTo.value = "2026-10-24"; h.nodes.searchQuery.value = "  dokter & IP  "; h.nodes.methodFilter.value = "qr"; h.nodes.statusFilter.value = "closed"; h.nodes.moduleFilter.value = "4"; h.nodes.perPage.value = "50";
    await h.submit(); const call = h.calls[0], url = new URL(call.url);
    assert.equal(call.method, "GET"); assert.equal(call.options.credentials, "same-origin"); assert.equal(call.options.cache, "no-store"); assert.equal(call.options.redirect, "error"); assert.equal(call.options.body, undefined);
    assert.deepEqual(Object.fromEntries(url.searchParams), { date_from: "2026-10-01", date_to: "2026-10-24", q: "dokter & IP", method: "qr", status: "closed", module_id: "4", page: "1", per_page: "50" });
});

test("pagination requests another server page and uses server row offsets without slicing to a fixed limit", async () => {
    const second = listing({ rows: [row({ nama_dokter: "Dokter Halaman Dua" })], pagination: { page: 2, per_page: 50, total: 51, total_pages: 2, has_next: false, has_previous: true }, filters: { date_from: "2026-10-24", date_to: "2026-10-24", page: 2, per_page: 50 } });
    const h = harness(listing({ filters: { date_from: "2026-10-24", date_to: "2026-10-24", page: 1, per_page: 50 }, pagination: { page: 1, per_page: 50, total: 51, has_next: true } }), () => reply(second));
    await h.nodes.nextPage.fire("click"); await flush(); const url = new URL(h.calls[0].url);
    assert.equal(url.searchParams.get("page"), "2"); assert.equal(url.searchParams.get("per_page"), "50"); assert.equal(h.nodes.loginRows.children[0].children[0].textContent, "51");
    assert.equal(h.nodes.pageInfo.textContent, "51–51 dari 51 login"); assert.equal(h.nodes.nextPage.disabled, true); assert.equal(h.nodes.previousPage.disabled, false);
});

test("50 returned server records all render rather than truncating results at 20", () => {
    const h = harness(listing({ rows: Array.from({ length: 50 }, (_, i) => row({ id: String(i + 1) })) })); assert.equal(h.nodes.loginRows.children.length, 50);
});

test("reset restores today in DB time and clears filters", async () => {
    const h = harness(); h.nodes.dateFrom.value = "2026-01-01"; h.nodes.searchQuery.value = "something"; h.nodes.methodFilter.value = "manual";
    await h.nodes.resetButton.fire("click"); await flush(); const url = new URL(h.calls[0].url);
    assert.equal(url.searchParams.get("date_from"), "2026-10-24"); assert.equal(url.searchParams.get("date_to"), "2026-10-24"); assert.equal(url.searchParams.get("q"), ""); assert.equal(url.searchParams.get("method"), "all"); assert.equal(url.searchParams.get("page"), "1");
});

test("invalid, reversed or oversized date ranges are explained without requesting the server", async () => {
    for (const [from, to, message] of [["", "2026-10-24", /Isi tanggal/], ["2026-10-25", "2026-10-24", /Tanggal akhir/], ["2025-01-01", "2026-10-24", /maksimal 366/]]) {
        const h = harness(); h.nodes.dateFrom.value = from; h.nodes.dateTo.value = to; await h.submit(); assert.equal(h.calls.length, 0); assert.match(h.nodes.errorMessage.textContent, message);
    }
});

test("an inclusive 366-day date range remains allowed", async () => {
    const h = harness(); h.nodes.dateFrom.value = "2025-10-24"; h.nodes.dateTo.value = "2026-10-24"; await h.submit(); assert.equal(h.calls.length, 1);
});

test("network errors preserve the last successful rows, counts and timestamp", async () => {
    const h = harness(listing(), () => { throw Error("Koneksi gagal. Coba lagi."); });
    const before = h.nodes.loginRows.textContent, updated = h.nodes.lastUpdated.textContent;
    await h.refresh(); assert.equal(h.nodes.loginRows.textContent, before); assert.equal(h.nodes.lastUpdated.textContent, updated); assert.equal(h.nodes.summaryTotal.textContent, "120"); assert.equal(h.nodes.errorNotice.hidden, false); assert.equal(h.nodes.loadingState.hidden, true); assert.equal(h.nodes.refreshButton.disabled, false);
});

test("HTTP and malformed JSON errors do not become a false empty history", async () => {
    for (const response of [{ ok: false, status: 500, async json() { return { status: false, message: "Data belum dapat dimuat." }; } }, { ok: true, status: 200, async json() { throw Error("<html>login</html>"); } }, { ok: true, status: 200, async json() { return { status: true, data: { rows: "invalid" } }; } }]) {
        const h = harness(listing(), () => response); await h.refresh(); assert.match(h.nodes.loginRows.textContent, /Dokter Fixture/); assert.equal(h.nodes.errorNotice.hidden, false); assert.equal(h.nodes.summaryTotal.textContent, "120");
    }
});

test("a successful retry clears error state and updates the results", async () => {
    const h = harness(listing(), (call, index) => { if (index === 1) throw Error("Offline"); return reply(listing({ rows: [row({ nama_dokter: "Dokter Baru" })] })); });
    await h.refresh(); assert.equal(h.nodes.errorNotice.hidden, false); await h.nodes.retryButton.fire("click"); await flush(); assert.equal(h.nodes.errorNotice.hidden, true); assert.match(h.nodes.loginRows.textContent, /Dokter Baru/);
});

test("a newer filter response wins even when the aborted earlier response arrives later", async () => {
    const resolve = []; const h = harness(listing(), () => new Promise(done => resolve.push(done)));
    const first = h.nodes.filterForm.fire("submit"); await flush(); const firstSignal = h.calls[0].options.signal;
    h.nodes.searchQuery.value = "second"; const second = h.nodes.filterForm.fire("submit"); await flush(); assert.equal(firstSignal.aborted, true);
    resolve[1](reply(listing({ rows: [row({ nama_dokter: "Second Latest" })] }))); await second;
    resolve[0](reply(listing({ rows: [row({ nama_dokter: "Old Response" })] }))); await first; assert.match(h.nodes.loginRows.textContent, /Second Latest/); assert.doesNotMatch(h.nodes.loginRows.textContent, /Old Response/); assert.equal(h.nodes.resultRegion.attributes["aria-busy"], "false");
});

test("request timeout restores controls and retains data for retry", async () => {
    const h = harness(listing(), call => new Promise((resolve, reject) => call.options.signal.addEventListener("abort", () => { const error = Error("Aborted"); error.name = "AbortError"; reject(error); })));
    const pending = h.nodes.refreshButton.fire("click"); await flush(); assert.equal(h.nodes.refreshButton.disabled, true); await h.timer(15000); await pending;
    assert.match(h.nodes.errorMessage.textContent, /terlalu lama/); assert.match(h.nodes.loginRows.textContent, /Dokter Fixture/); assert.equal(h.nodes.refreshButton.disabled, false);
});

test("admin session expiry redirects only to the configured same-origin login", async () => {
    const h = harness(listing(), () => ({ ok: false, status: 401, async json() { throw Error("not needed"); } })); await h.refresh(); assert.deepEqual(h.navigation, ["https://fixture.invalid/absen_qr_dev/index.php/admin/login"]);
    const external = harness(listing(), () => ({ ok: false, status: 401, async json() { return {}; } }), { login: "https://external.invalid/login" }); await external.refresh(); assert.equal(external.navigation.length, 0); assert.match(external.nodes.errorMessage.textContent, /Sesi admin berakhir/);
});

test("cross-origin monitoring endpoints are blocked before any network access", async () => {
    const h = harness(listing(), null, { endpoint: "https://external.invalid/monitor" }); await h.refresh(); assert.equal(h.calls.length, 0); assert.match(h.nodes.errorMessage.textContent, /Alamat monitoring tidak valid/);
});

test("revoked monitoring access logs out safely, while service errors keep the page",async()=>{
    const denied=harness(listing(),()=>({ok:false,status:403,async json(){return {status:false,code:'FORBIDDEN',data:{login_url:'/absen_qr_dev/index.php/admin/login'}};}}));
    await denied.refresh();assert.deepEqual(denied.navigation,['https://fixture.invalid/absen_qr_dev/index.php/admin/login']);
    const outside=harness(listing(),()=>({ok:false,status:403,async json(){return {status:false,code:'FORBIDDEN',data:{login_url:'https://external.invalid/admin/login'}};}}));
    await outside.refresh();assert.deepEqual(outside.navigation,[]);
    const unavailable=harness(listing(),()=>({ok:false,status:503,async json(){return {status:false,code:'SERVICE_UNAVAILABLE'};}}));
    await unavailable.refresh();assert.deepEqual(unavailable.navigation,[]);
});

test("ready false and genuine empty results have separate setup and empty states", () => {
    const missing = harness(listing({ ready: false, setup_message: "Tabel sesi belum tersedia.", rows: [], summary: {}, pagination: {} }));
    assert.equal(missing.nodes.setupNotice.hidden, false); assert.equal(missing.nodes.setupMessage.textContent, "Tabel sesi belum tersedia."); assert.equal(missing.nodes.summaryTotal.textContent, "—"); assert.match(missing.nodes.loginRows.textContent, /belum tersedia/);
    const empty = harness(listing({ rows: [], summary: { total_logins: 0 }, pagination: { page: 1, per_page: 20, total: 0 } })); assert.equal(empty.nodes.setupNotice.hidden, true); assert.equal(empty.nodes.summaryTotal.textContent, "0"); assert.match(empty.nodes.loginRows.textContent, /sesuai dengan filter/); assert.equal(empty.nodes.pageInfo.textContent, "0 login");
});

test("automatic refresh is opt-in, uses applied filters, and pauses while the page is hidden", async () => {
    const h = harness(); assert.equal(h.timers.size, 0); h.nodes.autoRefresh.checked = true; await h.nodes.autoRefresh.fire("change");
    h.document.hidden = true; await h.timer(30000); assert.equal(h.calls.length, 0);
    h.document.hidden = false; h.nodes.searchQuery.value = "Unsubmitted Draft"; await h.timer(30000); assert.equal(h.calls.length, 1); assert.equal(new URL(h.calls[0].url).searchParams.get("q"), "");
    h.nodes.autoRefresh.checked = false; await h.nodes.autoRefresh.fire("change"); assert.equal(h.timers.size, 0);
});

test("pagehide cancels active requests and scheduled refresh without showing a new error", async () => {
    const h = harness(listing(), () => new Promise(() => {})); h.nodes.autoRefresh.checked = true; await h.nodes.autoRefresh.fire("change");
    h.nodes.refreshButton.fire("click"); await flush(); for (const handler of h.windowListeners.pagehide) handler(); assert.equal(h.calls[0].options.signal.aborted, true); assert.equal([...h.timers.values()].filter(item => item.delay === 30000).length, 0);
});

test("page uses local icon assets, safe JSON whitelist, read-only controls and mobile card labels", () => {
    assert.match(source, /assets\/vendor\/fontawesome-6\.5\.2\/css\/all\.min\.css/); assert.match(source, /JSON_HEX_TAG \| JSON_HEX_AMP \| JSON_HEX_APOS \| JSON_HEX_QUOT/);
    assert.match(source, /foreach \(array\('id', 'nama_dokter'/); assert.match(source, /'client_user_agent', 'logged_in_at', 'last_seen_at'/);
    assert.match(source, /td:before\{content:attr\(data-label\)/); assert.match(source, /scope="col"/); assert.match(source, /aria-busy="false"/);
    assert.doesNotMatch(script, /innerHTML|localStorage|sessionStorage|Bearer|method:\s*['"]POST/); assert.doesNotMatch(source, /<form[^>]*action=/);
});
