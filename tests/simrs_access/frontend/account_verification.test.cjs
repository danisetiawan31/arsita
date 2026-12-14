"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const source = fs.readFileSync(path.resolve(__dirname, "../../../application/views/admin/simrs_account_verification.php"), "utf8");
const script = source.match(/<script id="simrs-account-verification-script">([\s\S]*?)<\/script>/)[1];
const clone = value => JSON.parse(JSON.stringify(value));
const flush = () => new Promise(resolve => setImmediate(resolve));
const row = overrides => ({ karyawan_id: "101", nama: "Dokter Fixture", nik_masked: "************1234", pegawai_id_simrs: null,
    status: "unmapped", status_label: "Belum dipetakan", can_verify: true, message: "", qr_required: true,
    policy_version: "required", policy_available: true, can_update_policy: true, ...overrides });
const listing = overrides => ({ ready: true, setup_message: "", csrf_token: "a".repeat(64), rows: [row()],
    pagination: { page: 1, per_page: 20, total: 1, has_more: false }, summary: { total: 1, mapped: 0, unmapped: 1 }, ...overrides });
const reply = (data, message = "Data dokter.") => ({ status: true, message, data });

class Element {
    constructor(tag, document) {
        this.tagName = tag.toUpperCase(); this.document = document; this.children = []; this.listeners = {}; this.dataset = {};
        this.attributes = {}; this.hidden = false; this.disabled = false; this.value = ""; this._text = "";
    }
    set textContent(value) { this._text = String(value); this.children = []; }
    get textContent() { return this._text + this.children.map(child => child.textContent).join(""); }
    set innerHTML(value) { throw new Error("Unsafe HTML insertion in verification view"); }
    appendChild(child) { this.children.push(child); return child; }
    setAttribute(name, value) { this.attributes[name] = String(value); }
    addEventListener(name, handler) { (this.listeners[name] ||= []).push(handler); }
    querySelectorAll(selector) {
        const result = [];
        const visit = element => { for (const child of element.children) { if (child.tagName.toLowerCase() === selector) result.push(child); visit(child); } };
        visit(this); return result;
    }
    focus() { this.document.activeElement = this; }
    async fire(name, event = {}) {
        const emitted = { preventDefault() { this.defaultPrevented = true; }, ...event };
        await Promise.all((this.listeners[name] || []).map(handler => handler(emitted)));
        return emitted;
    }
}

function harness(initial = listing(), responder = null, runtime = {}) {
    const calls = [], nodes = {}, document = { activeElement: null, listeners: {},
        getElementById(id) { return nodes[id] ||= new Element("div", document); },
        createElement(tag) { return new Element(tag, document); },
        addEventListener(name, handler) { (this.listeners[name] ||= []).push(handler); }
    };
    for (const id of ["verifyOverlay", "dialogError", "notice", "policyOverlay", "policyError"]) document.getElementById(id).hidden = true;
    document.getElementById("mappingStatus").value = "all";
    let phpExpression = 0;
    const values = [
        clone(initial),
        "/index.php/admin/simrs_account_verification/data",
        "/index.php/admin/simrs_account_verification/verify",
        "/index.php/admin/simrs_account_verification/policy",
        "csrf_test_name",
        "ci_csrf_hash_fixture",
        "csrf_test_name",
        "ci_csrf_hash_fixture"
    ];
    const executable = script
        .replace(/<\?php\s+if\s*\(.*?\):\s*\?>/g, "")
        .replace(/<\?php\s+endif;\s*\?>/g, "")
        .replace(/<\?=[\s\S]*?\?>/g, () => JSON.stringify(values[phpExpression++]));
    assert.equal(phpExpression, 8);
    const fetch = async (url, options) => {
        calls.push({ url, method: options.method || "GET", body: options.body ? new URLSearchParams(options.body) : null, options });
        const response = responder ? await responder(calls[calls.length - 1], calls.length) : reply(clone(initial));
        if (response && typeof response.json === "function") return response;
        return { ok: true, status: 200, async json() { return response; } };
    };
    const navigation = [], window = {location:{href:'https://fixture.invalid/index.php/admin/simrs_account_verification',origin:'https://fixture.invalid',assign(url){navigation.push(url);}}};
    vm.runInNewContext(executable, { document, fetch, window, URL, URLSearchParams, setTimeout, clearTimeout, AbortController, ...runtime }, { filename: "simrs_account_verification.inline.js" });
    return { nodes, calls, document, navigation,
        button: index => nodes.doctorRows.querySelectorAll("button").filter(button => button.dataset.action === "verify")[index || 0],
        policyButton: index => nodes.doctorRows.querySelectorAll("button").filter(button => button.dataset.action === "policy")[index || 0],
        async submit() { await nodes.verifyForm.fire("submit"); await flush(); },
        async open(index = 0) { const button = this.button(index); button.focus(); await button.fire("click"); },
        async openPolicy(index = 0) { const button = this.policyButton(index); button.focus(); await button.fire("click"); },
        async choosePolicy(value) { nodes.policyChoice.value = value; await nodes.policyChoice.fire("change"); },
        async savePolicy() { await nodes.policyForm.fire("submit"); await flush(); },
        async key(event) { await Promise.all((document.listeners.keydown || []).map(handler => handler({ preventDefault() {}, ...event }))); }
    };
}

test("authentication rejection returns to login while CSRF errors stay on the form", async () => {
    for (const code of ['AUTH_REQUIRED','AUTH_CHANGED','FORBIDDEN']) {
        const h=harness(listing(),()=>({ok:false,status:code==='FORBIDDEN'?403:401,async json(){return {status:false,code,data:{login_url:'/index.php/admin/login'}};}}));
        await h.nodes.refreshButton.fire('click'); await flush();
        assert.deepEqual(h.navigation,['https://fixture.invalid/index.php/admin/login']);
    }
    const csrf=harness(listing(),()=>({ok:false,status:403,async json(){return {status:false,code:'CSRF_INVALID'};}}));
    await csrf.nodes.refreshButton.fire('click');await flush();assert.deepEqual(csrf.navigation,[]);
    const outside=harness(listing(),()=>({ok:false,status:401,async json(){return {status:false,code:'AUTH_REQUIRED',data:{login_url:'https://external.invalid/admin/login'}};}}));
    await outside.nodes.refreshButton.fire('click');await flush();assert.deepEqual(outside.navigation,[]);
});

test("initial page shows masked NIK, mapping and active doctor counts without network writes", () => {
    const h = harness();
    assert.match(h.nodes.doctorRows.textContent, /Dokter Fixture/);
    assert.match(h.nodes.doctorRows.textContent, /\*{12}1234/);
    assert.match(h.nodes.doctorRows.textContent, /Belum terisi/);
    assert.equal(h.nodes.summaryTotal.textContent, "1");
    assert.equal(h.calls.length, 0);
    assert.equal(h.button().disabled, false);
});

test("verification view uses only the masked NIK field and never falls back to NIP", () => {
    const h=harness(listing({rows:[row({nik_masked:'',nip_masked:'************4321',nip:'198001012010011001',nik:'1234567890123456'})]}));
    assert.equal(h.nodes.doctorRows.children[0].children[2].textContent,'—');
    assert.doesNotMatch(h.nodes.doctorRows.textContent,/4321|198001012010011001|1234567890123456/);
    assert.match(source,/<th[^>]*scope="col">NIK<\/th>/);
    assert.match(source,/NIK dokter dicocokkan dengan pegawai aktif SIMRS/);
});

test("opening one row is explicit confirmation, not an automatic verify POST", async () => {
    const h = harness();
    await h.open();
    assert.equal(h.nodes.verifyOverlay.hidden, false);
    assert.equal(h.nodes.selectedDoctor.textContent, "ARSITA: Dokter Fixture");
    assert.equal(h.calls.length, 0);
    await h.nodes.cancelVerify.fire("click");
    assert.equal(h.nodes.verifyOverlay.hidden, true);
    assert.equal(h.document.activeElement, h.button());
});

test("verification sends only CSRF and selected ARSITA doctor ID", async () => {
    const input = listing({ rows: [row({ nik: "1234567890123456", candidate_pegawai_id: "999", pegawai_id_simrs: "777" })] });
    const h = harness(input, call => call.method === "POST" ? reply({ status: "verified", item: {} }, "Akun berhasil diverifikasi.") : reply(input));
    await h.open(); await h.submit();
    const posted = h.calls.find(call => call.method === "POST");
    assert.deepEqual([...posted.body.keys()].sort(), ["csrf_test_name", "csrf_token", "karyawan_id"]);
    assert.equal(posted.body.get("karyawan_id"), "101");
    assert.equal(posted.body.get("csrf_token"), "a".repeat(64));
    assert.equal(posted.body.get("csrf_test_name"), "ci_csrf_hash_fixture");
    assert.equal(posted.options.credentials, "same-origin");
    assert.equal(posted.options.cache, "no-store");
    assert.match(h.nodes.notice.textContent, /berhasil diverifikasi/);
    assert.equal(h.nodes.verifyOverlay.hidden, true);
});

test("schema not ready displays setup message and blocks every verify button", async () => {
    const h = harness(listing({ ready: false, setup_message: "Data NIK belum tersedia. Hubungi IT." }));
    assert.equal(h.nodes.schemaNotice.hidden, false);
    assert.match(h.nodes.schemaMessage.textContent, /Hubungi IT/);
    assert.equal(h.button().disabled, true);
    await h.button().fire("click"); await h.submit();
    assert.equal(h.nodes.verifyOverlay.hidden, true);
    assert.equal(h.calls.length, 0);
});

test("ineligible or already mapped rows cannot be submitted", async () => {
    for (const item of [row({ can_verify: false }), row({ can_verify: false, status: "mapped", pegawai_id_simrs: "202", status_label: "Terhubung" }), row({ karyawan_id: "invalid" })]) {
        const h = harness(listing({ rows: [item] }));
        assert.equal(h.button().disabled, true);
        await h.button().fire("click"); await h.submit();
        assert.equal(h.calls.length, 0);
    }
});

test("doctor names, status messages and setup notices render as plain text", async () => {
    const name = '<img src=x onerror="alert(1)">';
    const h = harness(listing({ rows: [row({ nama: name, message: "<script>unsafe()</script>" })] }));
    assert.match(h.nodes.doctorRows.textContent, /<img src=x/);
    assert.equal(h.nodes.doctorRows.querySelectorAll("img").length, 0);
    assert.equal(h.nodes.doctorRows.querySelectorAll("script").length, 0);
    await h.open(); assert.equal(h.nodes.selectedDoctor.textContent, "ARSITA: " + name);
});

test("a mistakenly unmasked display field is masked before rendering", () => {
    const h = harness(listing({ rows: [row({ nik_masked: "1234567890123456" })] }));
    assert.doesNotMatch(h.nodes.doctorRows.textContent, /1234567890123456/);
    assert.match(h.nodes.doctorRows.textContent, /\*{12}3456/);
});

test("unexpected raw values in the masked NIK field stay concealed", () => {
    for (const nik of ["1", "1234", "12345", "198012312010011001", "ABCD-1234", "X".repeat(60)]) {
        const h = harness(listing({ rows: [row({ nik_masked: nik })] }));
        const rendered = h.nodes.doctorRows.children[0].children[2].textContent;
        const expected = nik.length <= 4 ? "*".repeat(nik.length) : "*".repeat(nik.length - 4) + nik.slice(-4);
        assert.equal(rendered, expected);
    }
    const h = harness(listing({ rows: [row({ nik_masked: "" })] }));
    assert.equal(h.nodes.doctorRows.children[0].children[2].textContent, "—");
});

test("search uses read-only GET with name, status and first page", async () => {
    const h = harness();
    h.nodes.searchName.value = "  Dokter & Fixture  "; h.nodes.mappingStatus.value = "unmapped";
    await h.nodes.filterForm.fire("submit"); await flush();
    assert.equal(h.calls.length, 1); assert.equal(h.calls[0].method, "GET");
    const url = new URL(h.calls[0].url, "https://fixture.invalid");
    assert.equal(url.searchParams.get("q"), "Dokter & Fixture");
    assert.equal(url.searchParams.get("status"), "unmapped");
    assert.equal(url.searchParams.get("page"), "1"); assert.equal(url.searchParams.get("per_page"), "20");
});

test("pagination asks the server for another page and displays server numbering", async () => {
    const first = listing({ pagination: { page: 1, per_page: 20, total: 21, has_more: true } });
    const second = listing({ rows: [row({ karyawan_id: "201", nama: "Dokter Halaman Dua" })], pagination: { page: 2, per_page: 20, total: 21, has_more: false } });
    const h = harness(first, () => reply(second));
    assert.equal(h.nodes.previousPage.disabled, true); assert.equal(h.nodes.nextPage.disabled, false);
    await h.nodes.nextPage.fire("click"); await flush();
    assert.equal(new URL(h.calls[0].url, "https://fixture.invalid").searchParams.get("page"), "2");
    assert.equal(h.nodes.pageNumber.textContent, "Halaman 2");
    assert.match(h.nodes.pageInfo.textContent, /21–21 dari 21/);
    assert.equal(h.nodes.nextPage.disabled, true); assert.equal(h.nodes.previousPage.disabled, false);
});

test("ambiguous server match shows Hubungi IT and never claims success", async () => {
    const h = harness(listing(), () => ({ ok: false, status: 409, async json() { return { status: false, code: "DUPLICATE_NIK", message: "Data NIK tidak unik. Hubungi IT." }; } }));
    await h.open(); await h.submit();
    assert.equal(h.nodes.verifyOverlay.hidden, false); assert.equal(h.nodes.dialogError.hidden, false);
    assert.match(h.nodes.dialogError.textContent, /Hubungi IT/);
    assert.equal(h.nodes.notice.hidden, true);
    assert.equal(h.calls.filter(call => call.method === "POST").length, 1);
});

test("double submit and refresh during a pending verification cannot send parallel writes", async () => {
    let resolvePost;
    const h = harness(listing(), call => call.method === "POST" ? new Promise(resolve => { resolvePost = resolve; }) : reply(listing()));
    await h.open(); const pending = h.nodes.verifyForm.fire("submit"); await flush();
    assert.equal(h.nodes.confirmVerify.disabled, true); assert.equal(h.button().disabled, true);
    await h.nodes.verifyForm.fire("submit"); await h.nodes.refreshButton.fire("click"); await flush();
    assert.equal(h.calls.length, 1);
    resolvePost(reply({ status: "verified" }, "Berhasil.")); await pending; await flush();
    assert.deepEqual(h.calls.map(call => call.method), ["POST", "GET"]);
    assert.equal(h.nodes.confirmVerify.disabled, false);
});

test("CSRF rejection blocks retries until successful reload provides a fresh token", async () => {
    let reject = true;
    const updated = listing({ csrf_token: "b".repeat(64) });
    const h = harness(listing(), call => {
        if (call.method === "GET") return reply(updated);
        if (reject) return { ok: false, status: 403, async json() { return { status: false, message: "Sesi formulir tidak valid." }; } };
        return reply({ status: "verified" }, "Berhasil.");
    });
    await h.open(); await h.submit(); await h.submit();
    assert.equal(h.calls.filter(call => call.method === "POST").length, 1);
    assert.equal(h.nodes.confirmVerify.disabled, true);
    await h.nodes.cancelVerify.fire("click"); reject = false;
    await h.nodes.refreshButton.fire("click"); await flush(); await h.open(); await h.submit();
    const posts = h.calls.filter(call => call.method === "POST");
    assert.equal(posts.length, 2); assert.equal(posts[1].body.get("csrf_token"), "b".repeat(64));
});

test("HTML login response becomes a safe session error without closing the dialog", async () => {
    const h = harness(listing(), () => ({ ok: true, status: 200, async json() { throw new Error("<html>login</html>"); } }));
    await h.open(); await h.submit();
    assert.equal(h.nodes.verifyOverlay.hidden, false);
    assert.match(h.nodes.dialogError.textContent, /login admin/);
    assert.doesNotMatch(h.nodes.dialogError.textContent, /<html>/);
});

test("successful verification refreshes the currently selected search and page", async () => {
    const data = listing({ pagination: { page: 2, per_page: 20, total: 21, has_more: false } });
    const h = harness(data, call => call.method === "POST" ? reply({ status: "already_mapped" }, "Akun sudah terhubung.") : reply(data));
    h.nodes.searchName.value = "Fixture"; h.nodes.mappingStatus.value = "mapped";
    await h.nodes.filterForm.fire("submit"); await flush(); await h.open(); await h.submit();
    const last = new URL(h.calls[h.calls.length - 1].url, "https://fixture.invalid");
    assert.equal(last.searchParams.get("q"), "Fixture"); assert.equal(last.searchParams.get("status"), "mapped");
    assert.equal(last.searchParams.get("page"), "2"); assert.match(h.nodes.notice.textContent, /sudah terhubung/);
});

test("schema becoming unavailable on refresh disables verification in the new listing", async () => {
    const h = harness(listing(), () => reply(listing({ ready: false, setup_message: "Hubungi IT untuk menyiapkan NIK." })));
    await h.nodes.refreshButton.fire("click"); await flush();
    assert.equal(h.button().disabled, true); assert.equal(h.nodes.schemaNotice.hidden, false);
    assert.match(h.nodes.listStatus.textContent, /dinonaktifkan/);
});

test("Escape closes confirmation and restores row focus without writing", async () => {
    const h = harness(); await h.open(); await h.key({ key: "Escape" });
    assert.equal(h.nodes.verifyOverlay.hidden, true); assert.equal(h.document.activeElement, h.button());
    assert.equal(h.calls.length, 0);
});

test("view exposes no NIK entry, target mapping input or bulk action", () => {
    assert.doesNotMatch(source, /<input[^>]*name=["'](?:nip|nik|pegawai_id_simrs|target_id)["']/i);
    assert.doesNotMatch(source, /<input[^>]*type=["']checkbox["']/i);
    assert.match(source, /site_url\('admin\/dashboard'\)/);
    assert.match(source, /assets\/image\/logo-arsita\.png/);
});

test("hung verification unlocks after 20 seconds and requires a fresh listing before retry", async () => {
    let expire, finishPost, clearCount = 0;
    const updated = listing({ rows: [row({ pegawai_id_simrs: "202", status: "mapped", status_label: "Terhubung", can_verify: false }), row({ karyawan_id: "102", nama: "Dokter Berikutnya" })] });
    const h = harness(listing(), call => call.method === "POST" ? new Promise(resolve => { finishPost = resolve; }) : reply(updated), {
        setTimeout(callback, milliseconds) { assert.equal(milliseconds, 20000); expire = callback; return 1; },
        clearTimeout() { clearCount++; }
    });
    await h.open(); const pending = h.nodes.verifyForm.fire("submit"); await flush();
    const post = h.calls[0]; assert.equal(post.options.signal.aborted, false);
    expire(); await pending; await flush();
    assert.equal(post.options.signal.aborted, true);
    assert.equal(h.nodes.cancelVerify.disabled, false);
    assert.equal(h.nodes.confirmVerify.disabled, true);
    assert.match(h.nodes.dialogError.textContent, /Hasilnya belum dapat dipastikan/);
    assert.match(h.nodes.dialogError.textContent, /perbarui daftar/);
    await h.submit(); assert.equal(h.calls.length, 1);
    await h.nodes.cancelVerify.fire("click"); assert.equal(h.button().disabled, true);
    await h.nodes.refreshButton.fire("click"); await flush();
    assert.deepEqual(h.calls.map(call => call.method), ["POST", "GET"]);
    assert.equal(h.button().disabled, true); assert.equal(h.button(1).disabled, false);
    assert.match(h.nodes.notice.textContent, /Periksa status mapping/);
    finishPost(reply({ status: "verified" }, "Late response must be ignored")); await flush();
    assert.doesNotMatch(h.nodes.notice.textContent, /Late response/);
    assert.equal(clearCount, 2);
});

test("hung GET times out without leaving search and row controls locked", async () => {
    let expire;
    const h = harness(listing(), () => new Promise(() => {}), {
        setTimeout(callback) { expire = callback; return 1; }, clearTimeout() {}
    });
    await h.nodes.refreshButton.fire("click"); await flush();
    assert.equal(h.nodes.searchButton.disabled, true);
    expire(); await flush();
    assert.equal(h.nodes.searchButton.disabled, false); assert.equal(h.button().disabled, false);
    assert.match(h.nodes.notice.textContent, /Waktu memuat daftar habis/);
});

test("timeout still releases a hung request if AbortController is unavailable", async () => {
    let expire;
    const h = harness(listing(), () => new Promise(() => {}), {
        AbortController: undefined, setTimeout(callback) { expire = callback; return 1; }, clearTimeout() {}
    });
    await h.open(); const pending = h.nodes.verifyForm.fire("submit"); await flush();
    expire(); await pending; await flush();
    assert.equal(h.nodes.cancelVerify.disabled, false);
    assert.equal(h.nodes.confirmVerify.disabled, true);
    assert.match(h.nodes.dialogError.textContent, /Hasilnya belum dapat dipastikan/);
});

test("each doctor shows the current QR policy with the corresponding login behavior", () => {
    const h = harness(listing({ rows: [row(), row({ karyawan_id: "102", nama: "Dokter Tanpa QR", qr_required: false, policy_version: "bypass" })] }));
    const policies = h.nodes.doctorRows.children.map(tr => tr.children[5].textContent);
    assert.match(policies[0], /Wajib scan QR/);
    assert.match(policies[0], /QR ARSITA \+ lokasi/);
    assert.match(policies[1], /Tanpa scan QR/);
    assert.match(policies[1], /Username \+ password/);
    assert.equal(h.calls.length, 0);
});

test("policy dialog requires an explicit changed choice and permits an unmapped active doctor", async () => {
    const h = harness(listing({ rows: [row({ can_verify: false, status: "no_match" })] }));
    assert.equal(h.button().disabled, true); assert.equal(h.policyButton().disabled, false);
    await h.openPolicy();
    assert.equal(h.nodes.policyOverlay.hidden, false);
    assert.equal(h.nodes.policyDoctor.textContent, "Dokter Fixture");
    assert.equal(h.nodes.policyChoice.value, "yes");
    assert.match(h.nodes.policyExplanation.textContent, /wajib scan QR ARSITA dan lolos pemeriksaan lokasi/);
    assert.equal(h.nodes.savePolicy.disabled, true);
    await h.savePolicy(); assert.equal(h.calls.length, 0);
    await h.choosePolicy("no");
    assert.equal(h.nodes.savePolicy.disabled, false);
    assert.match(h.nodes.policyExplanation.textContent, /username dan password SIMRS, tanpa scan QR ARSITA dan tanpa pemeriksaan lokasi/);
    await h.nodes.cancelPolicy.fire("click");
    assert.equal(h.nodes.policyOverlay.hidden, true);
    assert.equal(h.document.activeElement, h.policyButton());
    assert.equal(h.calls.length, 0);
});

test("saving No sends only the selected doctor, CSRF, semantic no and captured policy version", async () => {
    const changed = row({ qr_required: false, policy_version: "bypass" });
    const h = harness(listing(), call => call.method === "POST"
        ? reply({ status: "updated", item: changed }, "Pengaturan login berhasil disimpan.")
        : reply(listing({ rows: [changed] })));
    await h.openPolicy(); await h.choosePolicy("no"); await h.savePolicy();
    const post = h.calls[0];
    assert.equal(post.url, "/index.php/admin/simrs_account_verification/policy");
    assert.deepEqual([...post.body.keys()].sort(), ["csrf_test_name", "csrf_token", "expected_policy", "karyawan_id", "qr_required"]);
    assert.equal(post.body.get("karyawan_id"), "101");
    assert.equal(post.body.get("csrf_token"), "a".repeat(64));
    assert.equal(post.body.get("csrf_test_name"), "ci_csrf_hash_fixture");
    assert.equal(post.body.get("qr_required"), "no");
    assert.equal(post.body.get("expected_policy"), "required");
    assert.equal(post.body.has("ST_AKSES_SIMRS"), false);
    assert.deepEqual(h.calls.map(call => call.method), ["POST", "GET"]);
    assert.equal(h.nodes.policyOverlay.hidden, true);
    assert.match(h.nodes.doctorRows.textContent, /Tanpa scan QR/);
});

test("saving Yes from bypass sends yes and the bypass version for the chosen doctor only", async () => {
    const input = listing({ rows: [row(), row({ karyawan_id: "202", nama: "Dokter Kedua", qr_required: false, policy_version: "bypass" })] });
    const h = harness(input, call => call.method === "POST" ? reply({ status: "updated" }, "Tersimpan.") : reply(input));
    await h.openPolicy(1); await h.choosePolicy("yes"); await h.savePolicy();
    assert.equal(h.calls[0].body.get("karyawan_id"), "202");
    assert.equal(h.calls[0].body.get("qr_required"), "yes");
    assert.equal(h.calls[0].body.get("expected_policy"), "bypass");
});

test("unavailable, contradictory or nonsemantic policy values remain visibly unavailable and cannot be posted", async () => {
    for (const fields of [
        { policy_available: false }, { can_update_policy: false },
        { qr_required: null, policy_version: null }, { qr_required: false, policy_version: "required" },
        { qr_required: true, policy_version: "bypass" }, { qr_required: "yes" },
        { policy_version: "1" }, { karyawan_id: "invalid" }
    ]) {
        const h = harness(listing({ rows: [row(fields)] }));
        assert.equal(h.policyButton().disabled, true);
        await h.openPolicy(); await h.choosePolicy("no"); await h.savePolicy();
        assert.equal(h.nodes.policyOverlay.hidden, true);
        assert.equal(h.calls.length, 0);
    }
    const h = harness(listing({ rows: [row({ qr_required: null, policy_version: null, policy_available: false })] }));
    assert.match(h.nodes.doctorRows.children[0].children[5].textContent, /Belum tersedia/);
    assert.doesNotMatch(h.nodes.doctorRows.children[0].children[5].textContent, /Wajib scan QR/);
});

test("policy save blocks repeated submits, other writes and refresh while pending", async () => {
    let resolvePost;
    const h = harness(listing(), call => call.method === "POST" ? new Promise(resolve => { resolvePost = resolve; }) : reply(listing()));
    await h.openPolicy(); await h.choosePolicy("no");
    const pending = h.nodes.policyForm.fire("submit"); await flush();
    assert.equal(h.nodes.savePolicy.disabled, true); assert.equal(h.nodes.cancelPolicy.disabled, true);
    assert.equal(h.nodes.policyChoice.disabled, true); assert.equal(h.button().disabled, true); assert.equal(h.policyButton().disabled, true);
    await h.nodes.policyForm.fire("submit"); await h.nodes.verifyForm.fire("submit"); await h.nodes.refreshButton.fire("click");
    assert.equal(h.calls.length, 1);
    resolvePost(reply({ status: "updated" }, "Tersimpan.")); await pending; await flush();
    assert.deepEqual(h.calls.map(call => call.method), ["POST", "GET"]);
});

test("a stale policy version requires a fresh listing before another decision", async () => {
    const changed = listing({ rows: [row({ qr_required: false, policy_version: "bypass" })] });
    const h = harness(listing(), call => call.method === "GET" ? reply(changed) : {
        ok: false, status: 409, async json() { return { status: false, code: "DATA_CHANGED", message: "Pengaturan berubah. Muat ulang daftar." }; }
    });
    await h.openPolicy(); await h.choosePolicy("no"); await h.savePolicy();
    assert.equal(h.nodes.policyOverlay.hidden, false); assert.match(h.nodes.policyError.textContent, /Pengaturan berubah/);
    assert.equal(h.nodes.savePolicy.disabled, true);
    await h.savePolicy(); assert.equal(h.calls.length, 1);
    await h.nodes.cancelPolicy.fire("click"); await h.nodes.refreshButton.fire("click"); await flush();
    await h.openPolicy();
    assert.equal(h.nodes.policyChoice.value, "no");
    await h.choosePolicy("yes"); assert.equal(h.nodes.savePolicy.disabled, false);
});

test("policy CSRF rejection blocks retries until authenticated reload", async () => {
    const h = harness(listing(), () => ({ ok: false, status: 403, async json() { return { status: false, code: "CSRF_INVALID", message: "Sesi formulir tidak valid." }; } }));
    await h.openPolicy(); await h.choosePolicy("no"); await h.savePolicy(); await h.savePolicy();
    assert.equal(h.calls.length, 1); assert.equal(h.nodes.savePolicy.disabled, true);
    assert.match(h.nodes.policyError.textContent, /Sesi formulir tidak valid/);
});

test("a timed-out policy write does not claim success and ignores its later response", async () => {
    let expire, finishPost;
    const changed = row({ qr_required: false, policy_version: "bypass" });
    const h = harness(listing(), call => call.method === "POST" ? new Promise(resolve => { finishPost = resolve; }) : reply(listing({ rows: [changed] })), {
        setTimeout(callback) { expire = callback; return 1; }, clearTimeout() {}
    });
    await h.openPolicy(); await h.choosePolicy("no");
    const pending = h.nodes.policyForm.fire("submit"); await flush(); expire(); await pending; await flush();
    assert.equal(h.nodes.policyOverlay.hidden, false); assert.equal(h.nodes.cancelPolicy.disabled, false);
    assert.equal(h.nodes.savePolicy.disabled, true); assert.equal(h.nodes.policyChoice.disabled, true);
    assert.match(h.nodes.policyError.textContent, /Hasilnya belum dapat dipastikan/);
    await h.nodes.cancelPolicy.fire("click"); assert.equal(h.policyButton().disabled, true);
    await h.nodes.refreshButton.fire("click"); await flush();
    assert.match(h.nodes.doctorRows.textContent, /Tanpa scan QR/); assert.equal(h.policyButton().disabled, false);
    finishPost(reply({ status: "updated" }, "Late policy response")); await flush();
    assert.doesNotMatch(h.nodes.notice.textContent, /Late policy response/);
});

test("a lost policy response is uncertain and cannot silently retry a write", async () => {
    const h = harness(listing(), () => { throw new TypeError("Failed to fetch"); });
    await h.openPolicy(); await h.choosePolicy("no"); await h.savePolicy();
    assert.equal(h.nodes.savePolicy.disabled, true); assert.equal(h.nodes.cancelPolicy.disabled, false);
    assert.match(h.nodes.policyError.textContent, /Hasilnya belum dapat dipastikan/);
    assert.doesNotMatch(h.nodes.policyError.textContent, /Failed to fetch/);
    await h.savePolicy(); assert.equal(h.calls.length, 1);
});

test("successful policy response updates the row even if the follow-up listing is unavailable", async () => {
    const changed = { karyawan_id: "101", qr_required: false, policy_version: "bypass", policy_available: true, can_update_policy: true };
    const h = harness(listing(), call => call.method === "POST" ? reply({ status: "updated", item: changed })
        : { ok: false, status: 503, async json() { return { status: false, message: "Daftar belum tersedia." }; } });
    await h.openPolicy(); await h.choosePolicy("no"); await h.savePolicy();
    assert.equal(h.nodes.policyOverlay.hidden, true);
    assert.match(h.nodes.doctorRows.textContent, /Tanpa scan QR/);
    assert.match(h.nodes.doctorRows.textContent, /Dokter Fixture/);
    assert.match(h.nodes.doctorRows.textContent, /\*{12}1234/);
    assert.equal(h.button().disabled, false);
});

test("policy dialog escapes names and supports Escape and keyboard focus without a write", async () => {
    const h = harness(listing({ rows: [row({ nama: '<img src=x onerror="alert(1)">' })] }));
    await h.openPolicy();
    assert.equal(h.nodes.policyDoctor.textContent, '<img src=x onerror="alert(1)">');
    assert.equal(h.nodes.policyDoctor.querySelectorAll("img").length, 0);
    assert.equal(h.document.activeElement, h.nodes.policyChoice);
    await h.key({ key: "Tab", shiftKey: true }); assert.equal(h.document.activeElement, h.nodes.cancelPolicy);
    await h.key({ key: "Tab" }); assert.equal(h.document.activeElement, h.nodes.policyChoice);
    await h.key({ key: "Escape" });
    assert.equal(h.nodes.policyOverlay.hidden, true); assert.equal(h.document.activeElement, h.policyButton());
    assert.equal(h.calls.length, 0);
    assert.match(source, /Wajib scan QR ARSITA saat login SIMRS\?/);
    assert.match(source, /Akun SIMRS dokter tetap perlu terverifikasi/);
});
