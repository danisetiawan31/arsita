"use strict";

// Runs the actual admin page script with synthetic rows. Fetch never reaches a server.
const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const source = fs.readFileSync(path.resolve(__dirname, "../../../application/views/admin/simrs_access.php"), "utf8");
const script = source.match(/<script(?:\s[^>]*)?>([\s\S]*?)<\/script>/g).map(block => block.replace(/^<script[^>]*>|<\/script>$/g, "")).find(block => block.includes("var state ="));
assert.ok(script, "Actual manual access page script must be available");
const clone = value => JSON.parse(JSON.stringify(value));
const flush = () => new Promise(resolve => setImmediate(resolve));
const now = Math.floor(Date.now() / 1000);
const row = overrides => ({ id: "301", nama_dokter: "Dokter Fixture", nama_user: "dokterfixture", nama_modul: "Klinik", modul_id: "4", nama_unit: "Penyakit Dalam", nama_ruang: null, reason: "Ponsel tertinggal", status: "pending", requested_at: "2026-10-22 15:00:00", request_expires_at: "2026-10-22 15:10:00", request_expires_epoch: now + 600, active_session: null, ...overrides });
const listing = overrides => ({ ready: true, requests: [row()], history: [], csrf_token: "a".repeat(64), server_time: now, ...overrides });
const reply = data => ({ status: true, data });

class Element {
    constructor(tag, document) {
        this.tagName = tag.toUpperCase(); this.document = document; this.children = []; this.parentElement = null;
        this.listeners = {}; this.dataset = {}; this.attributes = {}; this.style = {}; this.hidden = false;
        this.disabled = false; this.required = false; this.checked = false; this.value = ""; this._text = ""; this.className = "";
        this.classList = { add: (...names) => { this.className = [...new Set(this.className.split(/\s+/).concat(names))].filter(Boolean).join(" "); },
            remove: (...names) => { this.className = this.className.split(/\s+/).filter(name => !names.includes(name)).join(" "); },
            contains: name => this.className.split(/\s+/).includes(name),
            toggle: (name, force) => { const enabled = force === undefined ? !this.classList.contains(name) : force; this.classList[enabled ? "add" : "remove"](name); return enabled; } };
    }
    set textContent(value) { this._text = String(value); this.children = []; }
    get textContent() { return this._text + this.children.map(child => child.textContent).join(""); }
    set innerHTML(value) { throw new Error("Unsafe HTML insertion in manual access UI: " + value); }
    get offsetParent() { for (let node = this; node; node = node.parentElement) if (node.hidden) return null; return this.document.body; }
    appendChild(child) { this.children.push(child); child.parentElement = this; return child; }
    append(...items) { items.forEach(item => this.appendChild(typeof item === "string" ? Object.assign(new Element("text", this.document), { textContent: item }) : item)); }
    replaceChildren(...items) { this.textContent = ""; this.append(...items); }
    setAttribute(name, value) { this.attributes[name] = String(value); if (name === "class") this.className = String(value); }
    getAttribute(name) { return this.attributes[name] ?? null; }
    addEventListener(name, handler) { (this.listeners[name] ||= []).push(handler); }
    querySelectorAll(selector) {
        const result = [], selectors = selector.split(",").map(value => value.trim());
        const matches = node => selectors.some(value => {
            const tag = value.match(/^([a-z]+)/i), className = value.match(/\.([\w-]+)/), attribute = value.match(/\[([\w-]+)(?:=['"]?([^\]'" ]+)['"]?)?\]/);
            return (!tag || node.tagName === tag[1].toUpperCase()) && (!className || node.classList.contains(className[1])) && (!attribute || node.getAttribute(attribute[1]) !== null && (!attribute[2] || node.getAttribute(attribute[1]) === attribute[2]));
        });
        const visit = node => { for (const child of node.children) { if (matches(child)) result.push(child); visit(child); } }; visit(this); return result;
    }
    querySelector(selector) { return this.querySelectorAll(selector)[0] || null; }
    focus() { this.document.activeElement = this; }
    reset() { for (const id of ["decisionNote", "identityConfirmed"]) { const node = this.document.getElementById(id); node.value = ""; node.checked = false; } }
    reportValidity() { return Object.values(this.document.nodes).every(node => !node.required || node.disabled || (node.tagName === "INPUT" ? node.checked : Boolean(node.value))); }
    async fire(name, event = {}) { const emitted = { preventDefault() { this.defaultPrevented = true; }, ...event }; await Promise.all((this.listeners[name] || []).map(handler => handler(emitted))); return emitted; }
}

function harness(initial = listing(), responder = null) {
    const calls = [], nodes = {}, intervals = [], navigations = [];
    const document = { nodes, activeElement: null, hidden: false, listeners: {},
        getElementById(id) { return nodes[id] ||= new Element("div", document); },
        createElement(tag) { return new Element(tag, document); },
        createTextNode(text) { const node = new Element("text", document); node.textContent = text; return node; },
        addEventListener(name, handler) { (this.listeners[name] ||= []).push(handler); } };
    document.body = new Element("body", document);
    for (const match of source.matchAll(/<([a-z][a-z0-9]*)\b[^>]*\bid="([^"]+)"[^>]*>/gi)) {
        const node = document.getElementById(match[2]); node.tagName = match[1].toUpperCase(); node.hidden = /\bhidden(?:\s|>|=)/i.test(match[0]); node.required = /\brequired(?:\s|>|=)/i.test(match[0]);
    }
    nodes.decisionNote.required = true;
    let expression = 0;
    const values = [clone(initial), "/manual/data", "/manual/decide"];
    const executable = script.replace(/<\?=[\s\S]*?\?>/g, () => JSON.stringify(values[expression++]));
    assert.equal(expression, 3, "Only synthetic state and two local URLs are injected");
    const fetch = async (url, options) => {
        const call = { url, method: options.method || "GET", body: options.body ? new URLSearchParams(options.body) : null, options }; calls.push(call);
        const response = responder ? await responder(call, calls.length) : reply(clone(initial));
        if (response && typeof response.json === "function") return response;
        return { ok: true, status: 200, async json() { return response; } };
    };
    vm.runInNewContext(executable, { window: { SimrsTolerance: require('../../../assets/js/simrs_tolerance.js'), location: { href: 'https://arsita.test/absen_qr_dev/index.php/admin/simrs_access', origin: 'https://arsita.test', replace(url) { navigations.push(url); } } }, document, fetch, URL, URLSearchParams, Date, setTimeout, clearTimeout, setInterval(handler, delay) { intervals.push({ handler, delay }); return intervals.length; }, clearInterval() {} }, { filename: "simrs_access.inline.js" });
    return { nodes, calls, document, intervals, navigations,
        buttons() { return nodes.pending.querySelectorAll("button"); },
        async open(decision = "approve", index = 0) { const button = this.buttons()[index * 2 + (decision === "reject" ? 1 : 0)]; assert.ok(button); button.focus(); await button.fire("click"); },
        async submit() { await nodes.decisionForm.fire("submit"); await flush(); },
        async refresh() { await nodes.refreshButton.fire("click"); await flush(); },
        async documentEvent(name, event = {}) { const emitted = { preventDefault() { this.defaultPrevented = true; }, ...event }; await Promise.all((document.listeners[name] || []).map(handler => handler(emitted))); await flush(); return emitted; }
    };
}

test("initial pending request renders all context without making a network request", () => {
    const h = harness(); assert.match(h.nodes.pending.textContent, /Dokter Fixture/); assert.match(h.nodes.pending.textContent, /Penyakit Dalam/); assert.match(h.nodes.pending.textContent, /Ponsel tertinggal/);
    assert.equal(h.nodes.emptyPending.hidden, true); assert.equal(h.buttons().length, 2); assert.equal(h.buttons()[0].disabled, false); assert.equal(h.calls.length, 0);
});

const tolerance = overrides => ({ available: true, limit_days: 7, used_days: 7, remaining_days: 0, usage_percent: 100, period: '2026-10', today_used: false, manual_allowed: true, dates: [], ...overrides });
test('assistance on an eighth date remains approvable and warns about a violation', async () => {
    const h = harness(listing({ requests: [row({ tolerance: tolerance({ prospective_day_ordinal: 8 }) })] }));
    assert.equal(h.buttons()[0].disabled, false); assert.equal(h.buttons()[1].disabled, false);
    assert.match(h.nodes.pending.textContent, /7\/7 hari/); assert.match(h.nodes.pending.textContent, /pelanggaran \(merah\)/);
    await h.open(); assert.equal(h.nodes.decisionOverlay.hidden, false); assert.equal(h.calls.length, 0);
});
test('seven recorded dates remain tolerable on the same assistance date', async () => {
    const h = harness(listing({ requests: [row({ tolerance: tolerance({ today_used: true, prospective_day_ordinal: 7 }) })] }));
    assert.equal(h.buttons()[0].disabled, false); await h.open();
    assert.match(h.nodes.decisionTolerance.textContent, /Toleransi 7 hari · Pelanggaran 0 hari/);
    assert.match(h.nodes.decisionTolerance.textContent, /Oktober 2026/);
});
test('over-limit assistance displays violation count while still requiring identity confirmation', async () => {
    const h = harness(listing({ requests: [row({ tolerance: tolerance({ used_days: 9, prospective_day_ordinal: 10 }) })] }));
    assert.equal(h.buttons()[0].disabled, false); await h.open();
    assert.match(h.nodes.decisionTolerance.textContent, /Pelanggaran 2 hari/);
    assert.equal(h.nodes.identityConfirmed.required, true);
});
test('unavailable service cannot offer approval or claim zero usage', () => {
    const h = harness(listing({ requests: [row({ tolerance: { available: false } })] }));
    assert.equal(h.buttons()[0].disabled, true); assert.equal(h.buttons()[1].disabled, false);
    assert.match(h.nodes.pending.textContent, /Informasi toleransi belum tersedia/); assert.ok(!h.nodes.pending.textContent.includes('0/7'));
});

test("approval opens an explicit identity decision dialog and returns focus on cancellation", async () => {
    const h = harness(); const button = h.buttons()[0]; await h.open();
    assert.equal(h.nodes.decisionOverlay.hidden, false); assert.match(h.nodes.decisionContext.textContent, /Dokter Fixture/); assert.equal(h.nodes.identityLabel.hidden, false); assert.equal(h.nodes.identityConfirmed.required, true); assert.equal(h.nodes.doctorSessionNotice.hidden, false); assert.equal(h.calls.length, 0);
    await h.nodes.cancelDecision.fire("click"); assert.equal(h.nodes.decisionOverlay.hidden, true); assert.equal(h.document.activeElement, button);
});

test("approval requires a note and explicit confirmation before any mocked POST", async () => {
    const h = harness(); await h.open(); await h.submit(); assert.equal(h.calls.length, 0);
    h.nodes.decisionNote.value = "Identitas telah diperiksa"; await h.submit(); assert.equal(h.calls.length, 0);
});

test("approval sends only request decision and authorization fields, then refreshes", async () => {
    const h = harness(listing(), call => call.method === "POST" ? reply({ approved: true }) : reply(listing({ requests: [] })));
    await h.open(); h.nodes.decisionNote.value = "  Identitas diperiksa  "; h.nodes.identityConfirmed.checked = true; await h.submit();
    const posted = h.calls[0]; assert.equal(posted.method, "POST"); assert.equal(posted.url, "/manual/decide");
    assert.deepEqual([...posted.body.keys()].sort(), ["csrf_token", "decision", "decision_note", "identity_confirmed", "request_id"]);
    assert.equal(posted.body.get("request_id"), "301"); assert.equal(posted.body.get("decision"), "approve"); assert.equal(posted.body.get("decision_note"), "Identitas diperiksa"); assert.equal(posted.body.get("identity_confirmed"), "1");
    assert.equal(posted.options.credentials, "same-origin"); assert.equal(posted.options.cache, "no-store"); assert.equal(h.calls[1].method, "GET"); assert.equal(h.nodes.decisionOverlay.hidden, true); assert.match(h.nodes.notice.textContent, /berhasil/);
});

test("rejecting a request requires its note without doctor identity confirmation", async () => {
    const h = harness(); await h.open("reject"); assert.equal(h.nodes.identityLabel.hidden, true); assert.equal(h.nodes.identityConfirmed.required, false);
    h.nodes.decisionNote.value = "Permintaan tidak sesuai"; await h.submit(); const posted = h.calls[0];
    assert.equal(posted.body.get("decision"), "reject"); assert.equal(posted.body.get("identity_confirmed"), "0"); assert.equal(h.nodes.doctorSessionNotice.hidden, true);
});

test("SDM approves identity with a live device while doctor device consent stays on SIMRS", async () => {
    const active = { id: "402", nama_modul: "Klinik", client_ip: "192.0.2.12", client_user_agent: "Synthetic Browser", logged_in_at: "2026-10-22 14:00:00" };
    const h = harness(listing({ requests: [row({ active_session: active })] })); await h.open();
    assert.equal(h.nodes.doctorSessionNotice.hidden, false); assert.doesNotMatch(h.nodes.pending.textContent, /192\.0\.2\.12/);
    assert.equal(h.nodes.takeoverConfirmed, undefined); assert.equal(h.nodes.takeoverContext, undefined);
    h.nodes.decisionNote.value = "Identitas diperiksa"; h.nodes.identityConfirmed.checked = true; await h.submit();
    assert.equal(h.calls[0].method, "POST"); assert.equal(h.calls[0].body.has("expected_session_id"), false); assert.equal(h.calls[0].body.has("takeover_confirmed"), false);
});

test("unexpected legacy conflict cannot turn SDM dialog into doctor takeover confirmation", async () => {
    const active = { id: "403", nama_modul: "Rawat Inap", client_ip: "192.0.2.13", client_user_agent: "Fixture", logged_in_at: "2026-10-22 15:00:00" };
    const h = harness(listing(), () => ({ ok: false, status: 409, async json() { return { status: false, message: "Sesi berubah. Periksa kembali.", data: { active_session: active } }; } }));
    await h.open(); h.nodes.decisionNote.value = "Identitas diperiksa"; h.nodes.identityConfirmed.checked = true; await h.submit();
    assert.equal(h.nodes.decisionOverlay.hidden, false); assert.match(h.nodes.dialogError.textContent, /Sesi berubah/); assert.equal(h.nodes.doctorSessionNotice.hidden, false);
    assert.equal(h.nodes.takeoverConfirmed, undefined); assert.doesNotMatch(h.nodes.pending.textContent, /192\.0\.2\.13/); assert.equal(h.calls.length, 1);
});

test("unready schema and expired requests cannot open actionable approval", async () => {
    for (const initial of [listing({ ready: false }), listing({ requests: [row({ request_expires_epoch: now - 5 })] }), listing({ requests: [row({ status: "approved" })] })]) {
        const h = harness(initial); assert.equal(h.buttons()[0].disabled, true); await h.open(); await h.submit(); assert.equal(h.nodes.decisionOverlay.hidden, true); assert.equal(h.calls.length, 0);
    }
});

test("server clock offset determines the pending deadline, independent of browser clock", () => {
    const ahead = listing({ server_time: now + 3600, requests: [row({ request_expires_epoch: now + 60 })] });
    const behind = listing({ server_time: now - 3600, requests: [row({ request_expires_epoch: now - 60 })] });
    assert.equal(harness(ahead).buttons()[0].disabled, true); assert.equal(harness(behind).buttons()[0].disabled, false);
});

test("doctor names, notes, reasons and decision context are rendered as plain text", async () => {
    const unsafe = '<img src=x onerror="alert(1)">'; const initial = listing({ requests: [row({ nama_dokter: unsafe, reason: "<script>unsafe()</script>" })], history: [row({ status: "approved", decided_by_name: unsafe, decision_note: "<script>unsafe()</script>" })] });
    const h = harness(initial); assert.match(h.nodes.pending.textContent, /<img src=x/); assert.match(h.nodes.history.textContent, /<script>/); assert.equal(h.nodes.pending.querySelectorAll("img,script").length, 0); assert.equal(h.nodes.history.querySelectorAll("img,script").length, 0); await h.open(); assert.match(h.nodes.decisionContext.textContent, /<img src=x/);
});

test("HTML or network failures preserve the open decision and never show a success", async () => {
    for (const failure of [async () => { throw new Error("Koneksi terputus"); }, async () => ({ ok: true, async json() { throw new Error("<html>login</html>"); } })]) {
        const h = harness(listing(), failure); await h.open(); h.nodes.decisionNote.value = "Identitas diperiksa"; h.nodes.identityConfirmed.checked = true; await h.submit();
        assert.equal(h.nodes.decisionOverlay.hidden, false); assert.equal(h.nodes.dialogError.hidden, false); assert.equal(h.nodes.notice.hidden, true); assert.equal(h.nodes.submitDecision.disabled, false); assert.doesNotMatch(h.nodes.dialogError.textContent, /<html>/);
    }
});

test("double submit and refresh while saving cannot issue parallel requests", async () => {
    let resolvePost; const h = harness(listing(), call => call.method === "POST" ? new Promise(resolve => { resolvePost = resolve; }) : reply(listing({ requests: [] })));
    await h.open(); h.nodes.decisionNote.value = "Identitas diperiksa"; h.nodes.identityConfirmed.checked = true; const first = h.nodes.decisionForm.fire("submit"); await flush();
    await h.nodes.decisionForm.fire("submit"); await h.refresh(); await h.nodes.cancelDecision.fire("click");
    assert.equal(h.calls.length, 1); assert.equal(h.nodes.decisionOverlay.hidden, false); assert.equal(h.nodes.submitDecision.disabled, true);
    resolvePost(reply({ approved: true })); await first; await flush(); assert.deepEqual(h.calls.map(call => call.method), ["POST", "GET"]);
});

test("refresh failure keeps existing request context and a later retry can recover", async () => {
    let fail = true; const h = harness(listing(), () => { if (fail) throw new Error("Layanan belum tersedia"); return reply(listing({ requests: [] })); });
    await h.refresh(); assert.match(h.nodes.pending.textContent, /Dokter Fixture/); assert.match(h.nodes.notice.textContent, /Layanan/); assert.equal(h.nodes.refreshButton.disabled, false);
    fail = false; await h.refresh(); assert.equal(h.nodes.emptyPending.hidden, false); assert.equal(h.nodes.pending.children.length, 0);
});

test("automatic refresh waits while a decision is open and resumes when dismissed", async () => {
    const h = harness(); const polling = h.intervals.find(interval => interval.delay === 10000); assert.ok(polling); await h.open(); polling.handler(); await flush(); assert.equal(h.calls.length, 0);
    await h.nodes.cancelDecision.fire("click"); polling.handler(); await flush(); assert.equal(h.calls.length, 1); assert.equal(h.calls[0].method, "GET");
});

test("Escape dismisses the decision without any write", async () => {
    const h = harness(); await h.open(); const event = await h.documentEvent("keydown", { key: "Escape" }); assert.equal(event.defaultPrevented, true); assert.equal(h.nodes.decisionOverlay.hidden, true); assert.equal(h.calls.length, 0);
});

test("empty history displays an understandable empty state", () => {
    const h = harness(listing({ requests: [], history: [] })); assert.equal(h.nodes.emptyPending.hidden, false); assert.match(h.nodes.history.textContent, /Belum ada riwayat/);
});

test("summary separates usable approvals from expired unused requests", () => {
    const h = harness(listing({ history: [row({ status: "approved" }), row({ id: "302", status: "approved", request_expires_epoch: now - 1 }), row({ id: "303", status: "consumed", request_expires_epoch: now - 1 })] }));
    assert.equal(h.nodes.summaryPending.textContent, "1");
    assert.equal(h.nodes.summaryApproved.textContent, "1");
    assert.equal(h.nodes.summaryConsumed.textContent, "1");
    assert.match(h.nodes.history.textContent, /Kedaluwarsa/);
});

test("history search and status filter only change visible local rows", async () => {
    const h = harness(listing({ history: [row({ status: "approved", nama_dokter: "Dokter Satu" }), row({ id: "302", status: "consumed", nama_dokter: "Dokter Dua", nama_modul: "Kamar Operasi" })] }));
    h.nodes.historySearch.value = "OPERASI"; await h.nodes.historySearch.fire("input");
    assert.match(h.nodes.history.textContent, /Dokter Dua/); assert.doesNotMatch(h.nodes.history.textContent, /Dokter Satu/);
    h.nodes.historyStatus.value = "approved"; await h.nodes.historyStatus.fire("change");
    assert.match(h.nodes.history.textContent, /sesuai pencarian/); assert.equal(h.nodes.historyCount.textContent, "0 permintaan");
    assert.equal(h.calls.length, 0);
});

test("pending actions and dialog submit retain icons without inserting HTML", async () => {
    const h = harness();
    assert.equal(h.buttons()[0].querySelectorAll("i").length, 1);
    assert.match(h.buttons()[0].textContent, /Periksa & setujui/);
    await h.open(); assert.equal(h.nodes.submitDecision.querySelectorAll("i").length, 1);
    assert.match(h.nodes.decisionRequest.textContent, /Ponsel tertinggal/);
});

test("dialog close icon dismisses and restores focus without posting", async () => {
    const h = harness(); const button = h.buttons()[0]; await h.open();
    await h.nodes.dialogClose.fire("click");
    assert.equal(h.nodes.decisionOverlay.hidden, true); assert.equal(h.document.activeElement, button); assert.equal(h.calls.length, 0);
});

test('expired backend session navigates directly to same-origin login', async () => {
    const h = harness(listing(), () => ({ok:false,status:401,async json(){return {status:false,code:'AUTH_REQUIRED',message:'Session ended',data:{login_url:'/absen_qr_dev/index.php/admin/login'}};}}));
    await h.refresh(); assert.deepEqual(h.navigations,['https://arsita.test/absen_qr_dev/index.php/admin/login']);
});
test('authorization failure cannot redirect to another origin or a credential URL', async () => {
    for(const login_url of ['https://evil.test/login','javascript:alert(1)','https://name:pass@arsita.test/login']){
        const h = harness(listing(), () => ({ok:false,status:403,async json(){return {status:false,code:'FORBIDDEN',message:'Denied',data:{login_url}};}}));
        await h.refresh(); assert.equal(h.navigations.length,0);
    }
});
test('form-CSRF rejection is preserved as a decision error without logging out', async () => {
    const h = harness(listing(), () => ({ok:false,status:403,async json(){return {status:false,code:'CSRF_INVALID',message:'Reload form',data:{login_url:'/login'}};}}));
    await h.open(); h.nodes.decisionNote.value='Checked';h.nodes.identityConfirmed.checked=true;await h.submit();
    assert.equal(h.navigations.length,0);assert.equal(h.nodes.decisionOverlay.hidden,false);assert.match(h.nodes.dialogError.textContent,/Reload form/);
});
