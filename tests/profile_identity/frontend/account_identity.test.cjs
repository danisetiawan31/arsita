"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const source = fs.readFileSync(path.resolve(__dirname, "../../../client_web/js/account.js"), "utf8");
const flush = () => new Promise(resolve => setImmediate(resolve));
const profile = overrides => ({
    karyawanid: 41, nama: "Dokter Fixture", nama_asli: "Fixture", tgllahir: "1980-01-01", jeniskelamin: "L",
    email: "fixture@example.invalid", telpon: "0812345678", nik: "0123456789012345", nik_available: true,
    jabatan: "Dokter", nip: "001234", divisiid: 1, status_pegawai: "PNS", tipe_pegawai_id: 1,
    requires_sip: true, sip_available: true, sip_source: "simrs", sip_simrs_available: true,
    sip_simrs_message: "", sip_expected: "SIP/OLD", sip_mirror_synced: true, nomor_sip: "SIP/OLD",
    sip_berlaku_sampai: "2028-12-31", user_photo: "fixture.jpg", photo_url: "/fixture.jpg", ...overrides
});
const result = data => ({ status: true, data, options: { divisi: [{ divisiid: 1, namadiv: "Fixture" }],
    tipe_pegawai: [{ tipe_pegawai_id: 1, ket_tipe_pegawai: "Dokter" }, { tipe_pegawai_id: 2, ket_tipe_pegawai: "Perawat" }], status_pegawai: ["PNS"] } });

class Element {
    constructor(tag, document) {
        this.tagName = tag.toUpperCase(); this.document = document; this.children = []; this.listeners = {};
        this.attributes = {}; this.dataset = {}; this.hidden = false; this.disabled = false; this.value = "";
        this._text = ""; this.customValidity = ""; this.style = {}; this.classList = { add() {}, remove() {} };
        this.isConnected = true;
    }
    set id(value) { this._id = value; this.document.nodes[value] = this; }
    get id() { return this._id; }
    set textContent(value) { this._text = String(value); this.children = []; }
    get textContent() { return this._text + this.children.map(child => child.textContent).join(""); }
    set innerHTML(value) { throw new Error("Unexpected HTML insertion"); }
    append(...items) { items.forEach(item => { item.parentNode = this; this.children.push(item); }); }
    insertBefore(item, before) { item.parentNode = this; this.children.splice(this.children.indexOf(before), 0, item); }
    replaceChildren(...items) { this.children = []; this.append(...items); }
    replaceWith(item) { const parent = this.parentNode; parent.children.splice(parent.children.indexOf(this), 1, item); item.parentNode = parent; }
    setAttribute(name, value) { this.attributes[name] = String(value); }
    addEventListener(name, handler) { (this.listeners[name] ||= []).push(handler); }
    focus() { this.document.activeElement = this; }
    click() { return this.fire("click"); }
    contains(target) { return this === target || this.children.some(child => child.contains(target)); }
    descendants() { return this.children.flatMap(child => [child, ...child.descendants()]); }
    reset() { this.descendants().filter(child => ["INPUT", "SELECT"].includes(child.tagName)).forEach(child => { child.value = ""; child.customValidity = ""; }); }
    setCustomValidity(message) { this.customValidity = message; }
    getContext() { return { clearRect() {}, fillRect() {}, drawImage() {} }; }
    toBlob(callback, type) { callback(new Blob(["synthetic resized image"], { type })); }
    reportValidity() {
        if (this.tagName === "FORM") return this.descendants().every(child => !["INPUT", "SELECT"].includes(child.tagName) || child.reportValidity());
        if (this.disabled) return true;
        if (this.customValidity || (this.required && !this.value)) return false;
        if (this.value && this.pattern && !new RegExp("^(?:" + this.pattern + ")$").test(this.value)) return false;
        return !(this.maxLength && this.value.length > this.maxLength);
    }
    async fire(name, event = {}) { await Promise.all((this.listeners[name] || []).map(handler => handler({ preventDefault() {}, target: this, ...event }))); }
}

function harness(initial = profile(), responder = null, runtime = {}) {
    const calls = [], storageWrites = [], tokenWrites = [], logs = [], alerts = [], alertSources = [], imageLoads = [];
    const document = { nodes: {}, activeElement: null, listeners: {},
        getElementById(id) { return this.nodes[id] || null; }, createElement(tag) { return new Element(tag, this); },
        addEventListener(name, handler) { (this.listeners[name] ||= []).push(handler); }, querySelector() { return null; }
    };
    document.body = new Element("body", document);
    const localStorage = { getItem() { return null; }, setItem(key, value) { storageWrites.push([key, value]); } };
    const window = { location: {} };
    function popup(source) {
        return { isVisible() { return false; }, async fire(options) {
            alerts.push(options); alertSources.push(source);
            if (runtime.onAlert) return runtime.onAlert(options);
            if (runtime.rejectAlert) throw new Error("Synthetic popup unavailable");
            return { isConfirmed: true };
        } };
    }
    if (runtime.windowSwal !== false) window.Swal = popup("window");
    const globalSwal = runtime.globalSwal === false ? undefined : popup("global");
    class SyntheticImage {
        constructor() { this.naturalWidth = 640; this.naturalHeight = 480; }
        set src(value) {
            const finish = () => { if (this.onload) this.onload(); };
            if (runtime.deferImageLoad) imageLoads.push(finish); else queueMicrotask(finish);
        }
    }
    let objectUrlSequence = 0;
    const fetch = async (url, options) => {
        const call = { url, options, body: options.body instanceof FormData ? options.body : options.body ? JSON.parse(options.body) : null, method: options.method };
        calls.push(call);
        const response = responder ? await responder(call, calls.length) : result(initial);
        if (response && (typeof response.json === "function" || typeof response.text === "function")) return response;
        return { ok: true, status: 200, async json() { return response; } };
    };
    vm.runInNewContext(source, {
        document, window, fetch, localStorage, sessionStorage: { getItem() { return null; }, removeItem() {} },
        API_BASE: "/api/", getToken() { return "fixture.jwt.token"; }, saveToken(value) { tokenWrites.push(value); },
        FormData, Blob, Image: SyntheticImage, URL: { createObjectURL() { return "blob:synthetic-image-" + (++objectUrlSequence); }, revokeObjectURL() {} },
        Swal: globalSwal, AbortController, setTimeout, clearTimeout, atob, console: { error(...items) { logs.push(items); } }, ...runtime
    }, { filename: "account.js" });
    return { calls, document, storageWrites, tokenWrites, logs, alerts, alertSources, imageLoads,
        get(id) { return document.getElementById(id); }, field(name) { return this.get("account-field-" + name); },
        async open() { window.openArsitaAccountSettings(); await this.get("arsitaAccountEditButton").fire("click"); await flush(); },
        async save() {
            await this.get("arsitaAccountDataTab").fire("click");
            await this.get("arsitaAccountForm").fire("submit"); await flush();
        },
        async sip() { await this.get("arsitaAccountSipSave").fire("click"); await flush(); },
        async reload() { await this.get("arsitaAccountSipReload").fire("click"); await flush(); },
        async choosePhoto() {
            await this.get("arsitaAccountPhotoTab").fire("click");
            const input = document.body.descendants().find(element => element.className === "arsita-account-photo-input");
            input.files = [{ type: "image/jpeg", size: 4000 }];
            await input.fire("change"); await flush();
        },
        async applyPhoto() {
            const apply = this.get("arsitaPhotoCrop").descendants().find(element => element.tagName === "BUTTON" && element.className === "arsita-account-primary");
            assert.ok(apply, "synthetic photo reached the public crop UI");
            await apply.fire("click"); await flush();
        },
        async savePhoto() {
            await this.get("arsitaAccountPhotoTab").fire("click");
            await this.get("arsitaAccountPhotoSave").fire("click"); await flush();
        },
        photoPreview() { return document.body.descendants().find(element => element.className === "arsita-account-photo-preview"); },
        async removePhoto() {
            await this.get("arsitaAccountPhotoTab").fire("click");
            await document.body.descendants().find(element => element.className === "arsita-account-photo-remove").fire("click"); await flush();
        }
    };
}

test("NIK is an optional text field in Data Diri and preserves its leading zero", async () => {
    const h = harness(); await h.open();
    const nik = h.field("nik");
    assert.equal(nik.type, "text"); assert.equal(nik.inputMode, "numeric");
    assert.equal(nik.maxLength, 16); assert.equal(nik.pattern, undefined); assert.equal(nik.required, false);
    assert.equal(h.get("arsitaAccountDataTab").textContent, "Data Diri");
    assert.equal(h.get("arsitaAccountPhotoTab").textContent, "Foto Profil");
    assert.equal(h.get("arsitaAccountDataTab").attributes["aria-selected"], "true");
    assert.equal(h.get("arsitaAccountPhotoPanel").hidden, true);
    assert.equal(nik.value, "0123456789012345");
    assert.match(nik.parentNode.parentNode.parentNode.textContent, /^Data Diri/);
});

test("NIK is saved with profile data and loaded from the active application API", async () => {
    const p = profile({ nik_available: true, nik: null });
    const h = harness(p, call => call.method === "POST"
        ? { ...result({ ...p, nik: call.body.nik }), token: "updated.jwt" } : result(p));
    await h.open(); assert.equal(h.field("nik").disabled, false);
    assert.match(h.get("arsitaAccountNikNotice").textContent, /tekan Simpan Data/i);
    assert.doesNotMatch(h.get("arsitaAccountNikNotice").textContent, /Hubungi|SDM/);
    assert.equal(h.calls[0].url, "../index.php/api/attendance/me");
    h.field("nik").value = "9999999999999999"; await h.save();
    assert.equal(h.calls[1].body.nik, "9999999999999999");
    assert.equal(h.calls[1].url, "../index.php/api/attendance/update_profile");
    assert.equal(h.field("nik").value, "9999999999999999");
});

test("profile save accepts blank or exactly 16 digit NIK and never persists it in browser storage", async () => {
    for (const nik of ["", "0123456789012345"]) {
        const p = profile();
        const h = harness(p, call => call.method === "POST"
            ? { ...result({ ...p, nik: nik || null }), token: "updated.jwt" } : result(p));
        await h.open(); h.field("nik").value = nik; await h.save();
        assert.equal(h.calls[1].body.nik, nik); assert.equal(h.calls[1].url, "../index.php/api/attendance/update_profile");
        assert.deepEqual(h.tokenWrites, ["updated.jwt"]);
        assert.equal(h.storageWrites.some(([key, value]) => key === "nik" || (nik !== "" && String(value).includes(nik))), false);
        assert.equal(JSON.stringify(h.logs).includes("0123456789012345"), false);
    }
});

test("general profile save includes the NIK field", async () => {
    const p = profile({ nik: null });
    const h = harness(p, call => call.method === "POST"
        ? { ...result({ ...p, nik: call.body.nik }), token: "updated.jwt" } : result(p));
    await h.open(); h.field("nik").value = "1111111111111111"; await h.save();
    assert.equal(h.calls[1].url, "../index.php/api/attendance/update_profile");
    assert.equal(h.calls[1].body.nik, "1111111111111111");
    assert.equal(h.field("nik").value, "1111111111111111");
});

test("invalid NIK cannot trigger a profile save request", async () => {
    for (const nik of ["123", "12345678901234567", "123456789012345X", "0000000000000000", "１２３４５６７８９０１２３４５６"]) {
        const h = harness(); await h.open(); h.field("nik").value = nik; await h.save();
        assert.equal(h.calls.length, 1); assert.match(h.field("nik").customValidity, /16 angka/);
    }
});

test("doctor SIP is authoritative SIMRS data with a separate explicit save button", async () => {
    const h = harness(); await h.open();
    assert.equal(h.field("nomor_sip").value, "SIP/OLD"); assert.equal(h.field("nomor_sip").maxLength, 60);
    assert.equal(h.get("arsitaAccountSipSave").hidden, false); assert.equal(h.get("arsitaAccountSipSave").disabled, false);
    assert.equal(h.calls.length, 1);
    assert.match(h.get("arsitaAccountSip").textContent, /Gunakan Simpan Nomor SIP/);
});

test("SIP-only action sends the exact old value and new number without unrelated unsaved data", async () => {
    const h = harness(profile(), call => call.method === "POST" ? { status: true, message: "Nomor SIP tersimpan.", data: {
        nomor_sip: "SIP/NEW", sip_expected: "SIP/NEW", sip_mirror_synced: true
    } } : result(profile()));
    await h.open(); h.field("nama").value = "Nama belum disimpan"; h.field("nik").value = "1111111111111111";
    h.field("sip_berlaku_sampai").value = "2030-01-01"; h.field("nomor_sip").value = " SIP/NEW "; await h.sip();
    assert.equal(h.calls[1].url, "../index.php/api/attendance/update_simrs_sip");
    assert.deepEqual(h.calls[1].body, { nomor_sip: "SIP/NEW", expected_sip: "SIP/OLD" });
    assert.equal(h.calls[1].options.headers.Authorization, "Bearer fixture.jwt.token");
    assert.equal(h.field("nama").value, "Nama belum disimpan"); assert.equal(h.field("nik").value, "1111111111111111");
    assert.equal(h.field("sip_berlaku_sampai").value, "2030-01-01"); assert.equal(h.field("nomor_sip").value, "SIP/NEW");
    assert.equal(h.tokenWrites.length, 0);
});

test("SIP CAS preserves NULL versus empty source values", async () => {
    for (const expected of [null, ""]) {
        const p = profile({ sip_expected: expected, nomor_sip: expected });
        const h = harness(p, call => call.method === "POST" ? { status: true, data: { nomor_sip: "NEW", sip_expected: "NEW", sip_mirror_synced: true } } : result(p));
        await h.open(); h.field("nomor_sip").value = "NEW"; await h.sip(); assert.equal(h.calls[1].body.expected_sip, expected);
    }
});

test("doctor general save omits SIP number but retains local expiry and an unsaved SIP draft", async () => {
    const p = profile();
    const h = harness(p, call => call.method === "POST" ? { ...result(p), token: "updated.jwt" } : result(p));
    await h.open(); h.field("nomor_sip").value = "UNSAVED/SIP"; h.field("sip_berlaku_sampai").value = "2030-01-01"; await h.save();
    assert.equal(h.calls[1].body.nomor_sip, undefined); assert.equal(h.calls[1].body.expected_sip, undefined);
    assert.equal(h.calls[1].body.sip_berlaku_sampai, "2030-01-01"); assert.equal(h.field("nomor_sip").value, "UNSAVED/SIP");
});

test("a doctor SIP validation error does not block saving other profile fields", async () => {
    const p = profile(); const h = harness(p, call => call.method === "POST" ? { ...result(p), token: "updated.jwt" } : result(p));
    await h.open(); h.field("nomor_sip").value = "X".repeat(61); await h.sip();
    assert.equal(h.calls.length, 1); await h.save(); assert.equal(h.calls.length, 2);
    assert.equal(h.calls[1].body.nomor_sip, undefined);
});

test("SIMRS unavailable disables only doctor number save while NIK, profile and local expiry remain usable", async () => {
    const p = profile({ sip_simrs_available: false, sip_simrs_message: "Data SIMRS belum dapat dibaca.", nomor_sip: null });
    const h = harness(p, call => call.method === "POST" ? { ...result(p), token: "updated.jwt" } : result(p));
    await h.open(); assert.equal(h.field("nomor_sip").disabled, true); assert.equal(h.get("arsitaAccountSipSave").disabled, true);
    assert.equal(h.field("sip_berlaku_sampai").disabled, false); assert.equal(h.field("nik").disabled, false);
    assert.match(h.get("arsitaAccountSipNotice").textContent, /Data SIMRS belum/);
    await h.sip(); assert.equal(h.calls.length, 1); await h.save(); assert.equal(h.calls.length, 2);
});

test("non-doctor health professions keep local SIP behavior and cannot gain remote save from dropdown", async () => {
    const p = profile({ tipe_pegawai_id: 2, sip_source: "local", sip_simrs_available: false });
    const h = harness(p, call => call.method === "POST" ? { ...result(p), token: "updated.jwt" } : result(p));
    await h.open(); assert.equal(h.field("nomor_sip").maxLength, 100); assert.equal(h.get("arsitaAccountSipSave").hidden, true);
    h.field("tipe_pegawai_id").value = "1"; await h.field("tipe_pegawai_id").fire("change");
    assert.equal(h.get("arsitaAccountSipSave").hidden, true); await h.sip(); assert.equal(h.calls.length, 1);
    h.field("nomor_sip").value = "LOCAL/SIP"; await h.save(); assert.equal(h.calls[1].body.nomor_sip, "LOCAL/SIP");
});

test("missing local SIP columns do not prevent an available doctor SIMRS number update", async () => {
    const h = harness(profile({ sip_available: false })); await h.open();
    assert.equal(h.field("nomor_sip").disabled, false); assert.equal(h.field("sip_berlaku_sampai").disabled, true);
    assert.equal(h.get("arsitaAccountSipSave").disabled, false);
});

test("a stored doctor with incomplete source metadata never falls back to local number writes", async () => {
    for (const fields of [{ sip_source: undefined }, { nomor_sip: undefined }, { sip_expected: undefined }]) {
        const p = profile(fields); const h = harness(p, call => call.method === "POST" ? { ...result(p), token: "updated.jwt" } : result(p));
        await h.open(); assert.equal(h.field("nomor_sip").disabled, true); await h.save();
        assert.equal(h.calls[1].body.nomor_sip, undefined);
    }
});

test("mirror failure is shown as a SIMRS success with an ARSITA copy warning", async () => {
    const h = harness(profile(), call => call.method === "POST" ? { status: true, data: { nomor_sip: "NEW", sip_expected: "NEW", sip_mirror_synced: false } } : result(profile()));
    await h.open(); h.field("nomor_sip").value = "NEW"; await h.sip();
    assert.match(h.get("arsitaAccountSipNotice").textContent, /sudah tersimpan di SIMRS/);
    assert.match(h.get("arsitaAccountSipNotice").textContent, /Salinan data di ARSITA belum/);
    assert.equal(h.get("arsitaAccountSipSave").disabled, false);
});

test("loading an unsynchronized mirror shows the SIMRS number and a clear copy warning", async () => {
    const h = harness(profile({ sip_mirror_synced: false })); await h.open();
    assert.equal(h.field("nomor_sip").value, "SIP/OLD");
    assert.equal(h.get("arsitaAccountSipNotice").hidden, false);
    assert.match(h.get("arsitaAccountSipNotice").textContent, /Nomor SIP terbaru dari SIMRS/);
    assert.equal(h.get("arsitaAccountSipSave").disabled, false);
});

test("stale and uncertain server decisions require reload without retrying a SIP update", async () => {
    for (const code of ["DATA_CHANGED", "SAVE_UNCERTAIN"]) {
        const h = harness(profile(), call => call.method === "POST" ? { ok: false, status: 409,
            async json() { return { status: false, code, message: "Data perlu diperiksa kembali." }; } } : result(profile()));
        await h.open(); h.field("nomor_sip").value = "NEW"; await h.sip(); await h.sip();
        assert.equal(h.calls.length, 2); assert.equal(h.get("arsitaAccountSipSave").disabled, true);
        assert.equal(h.get("arsitaAccountSipReload").hidden, false); assert.equal(h.get("arsitaAccountSave").disabled, false);
        await h.reload(); assert.equal(h.get("arsitaAccountSipSave").disabled, false); assert.equal(h.field("nomor_sip").value, "SIP/OLD");
    }
});

test("lost and malformed SIP responses are uncertain, disable retries and keep other drafts", async () => {
    for (const failure of [() => { throw new TypeError("Failed to fetch"); }, () => ({ status: true, data: {} })]) {
        const h = harness(profile(), call => call.method === "POST" ? failure() : result(profile()));
        await h.open(); h.field("nama").value = "Unsaved name"; h.field("nomor_sip").value = "NEW"; await h.sip();
        assert.equal(h.get("arsitaAccountSipSave").disabled, true); assert.equal(h.field("nama").value, "Unsaved name");
        assert.match(h.get("arsitaAccountSipNotice").textContent, /Muat ulang profil/); await h.sip(); assert.equal(h.calls.length, 2);
    }
});

test("SIP request timeout releases shared busy state without AbortController and ignores late success", async () => {
    let expire, finish;
    const h = harness(profile(), call => call.method === "POST" ? new Promise(resolve => { finish = resolve; }) : result(profile()), {
        AbortController: undefined, setTimeout(callback) { expire = callback; return 1; }, clearTimeout() {}
    });
    await h.open(); h.field("nomor_sip").value = "NEW";
    const pending = h.get("arsitaAccountSipSave").fire("click"); await flush(); expire(); await pending; await flush();
    assert.equal(h.get("arsitaAccountSave").disabled, false); assert.equal(h.get("arsitaAccountSipSave").disabled, true);
    finish({ status: true, message: "Late success", data: { nomor_sip: "NEW", sip_expected: "NEW" } }); await flush();
    assert.doesNotMatch(h.get("arsitaAccountSipNotice").textContent, /Late success/);
});

test("SIP and general/photo writes share a lock and never send concurrent saves", async () => {
    let finish;
    const h = harness(profile(), call => call.method === "POST" ? new Promise(resolve => { finish = resolve; }) : result(profile()));
    await h.open(); h.field("nomor_sip").value = "NEW"; const pending = h.get("arsitaAccountSipSave").fire("click"); await flush();
    assert.equal(h.get("arsitaAccountSave").disabled, true); assert.equal(h.field("nik").disabled, true);
    await h.save(); await h.sip();
    const photoRemove = h.document.body.descendants().find(element => element.className === "arsita-account-photo-remove");
    await photoRemove.fire("click"); assert.equal(h.calls.length, 2);
    finish({ status: true, data: { nomor_sip: "NEW", sip_expected: "NEW", sip_mirror_synced: true } }); await pending; await flush();
    assert.equal(h.get("arsitaAccountSave").disabled, false);
});

test("general profile response cannot silently replace a dirty SIP draft after a remote edit", async () => {
    const h = harness(profile(), call => call.method === "POST" ? { ...result(profile({ nomor_sip: "OTHER", sip_expected: "OTHER" })), token: "updated.jwt" } : result(profile()));
    await h.open(); h.field("nomor_sip").value = "MY/DRAFT"; await h.save();
    assert.equal(h.field("nomor_sip").value, "MY/DRAFT"); assert.equal(h.get("arsitaAccountSipSave").disabled, true);
    assert.match(h.get("arsitaAccountSipNotice").textContent, /Muat ulang profil/);
});

test("source messages and SIP numbers render as text without HTML execution", async () => {
    const h = harness(profile({ sip_simrs_available: false, sip_simrs_message: '<img src=x onerror="alert(1)">' }));
    await h.open(); assert.equal(h.get("arsitaAccountSipNotice").textContent, '<img src=x onerror="alert(1)">');
    assert.equal(h.get("arsitaAccountSipNotice").children.length, 0);
});

function assertPlainPopup(h, icon, message) {
    const popup = h.alerts.at(-1);
    assert.ok(popup, "the completed operation presented a SweetAlert");
    assert.equal(popup.icon, icon); assert.equal(typeof popup.title, "string"); assert.ok(popup.title.length);
    assert.equal(popup.text, message); assert.equal(Object.prototype.hasOwnProperty.call(popup, "html"), false);
    assert.match(popup.customClass.container, /arsita-account-swal-container/);
}

test("profile success uses an escaped-text SweetAlert above the edit dialog", async () => {
    const message = '<img src=x onerror="bad()"> Profil tersimpan.';
    const h = harness(profile(), call => call.method === "POST" ? { ...result(profile()), token: "updated.jwt", message } : result(profile()));
    await h.open(); await h.save();
    assertPlainPopup(h, "success", message); assert.deepEqual(h.alertSources, ["window"]);
    assert.equal(h.get("arsitaAccountNotice").dataset.kind, "success");
    assert.equal(h.field("nik").disabled, false);
});

test("profile request error presents SweetAlert without pretending the profile was saved", async () => {
    const message = '<script>not executable</script> Profil belum tersimpan.';
    const h = harness(profile(), call => call.method === "POST" ? { ok: false, status: 503,
        async json() { return { status: false, message }; } } : result(profile()));
    await h.open(); await h.save();
    assertPlainPopup(h, "error", message); assert.equal(h.tokenWrites.length, 0);
    assert.equal(h.get("arsitaAccountNotice").dataset.kind, "error"); assert.equal(h.field("nik").disabled, false);
});

test("profile save still blocks malformed and all-zero NIK when availability is false", async () => {
    for (const nik of ["123", "0000000000000000"]) {
        const h = harness(profile({ nik_available: false })); await h.open();
        assert.equal(h.field("nik").disabled, false); h.field("nik").value = nik; await h.save();
        assert.equal(h.calls.length, 1); assert.equal(h.alerts.length, 0); assert.match(h.field("nik").customValidity, /16 angka/);
    }
});

test("global SweetAlert remains a fallback when window.Swal is unavailable", async () => {
    const h = harness(profile(), call => call.method === "POST" ? { ...result(profile()), token: "updated.jwt", message: "Tersimpan." } : result(profile()), { windowSwal: false });
    await h.open(); await h.save(); assertPlainPopup(h, "success", "Tersimpan.");
    assert.deepEqual(h.alertSources, ["global"]);
});

test("cropping only prepares a draft; explicit Save Foto uploads one bounded JPEG", async () => {
    const message = "Foto profil berhasil diperbarui.";
    const h = harness(profile(), call => call.url.endsWith("upload_profile_photo")
        ? { status: true, message, photo_url: "/synthetic-new.jpg", user_photo: "synthetic-new.jpg" } : result(profile()));
    await h.open(); await h.choosePhoto(); assert.equal(h.get("arsitaPhotoCrop").hidden, false);
    await h.applyPhoto();
    assert.equal(h.calls.length, 1); assert.equal(h.alerts.length, 0);
    assert.equal(h.get("arsitaPhotoCrop").hidden, true); assert.equal(h.get("arsitaAccountPhotoSave").hidden, false);
    await h.savePhoto();
    const post = h.calls.find(call => call.url.endsWith("upload_profile_photo"));
    assert.ok(post); assert.equal(post.method, "POST"); assert.ok(post.body instanceof FormData);
    assert.deepEqual([...post.body.keys()], ["photo"]);
    const photo = post.body.get("photo"); assert.equal(photo.name, "profile.jpg"); assert.equal(photo.type, "image/jpeg"); assert.ok(photo.size <= 204800);
    assert.equal(post.options.headers.Authorization, "Bearer fixture.jwt.token");
    assertPlainPopup(h, "success", message); assert.equal(h.get("arsitaPhotoCrop").hidden, true);
    assert.equal(h.get("arsitaAccountSave").disabled, false);
});

test("photo upload error keeps the prepared draft available for explicit retry", async () => {
    const message = "<b>Foto belum tersimpan</b>";
    const h = harness(profile(), call => call.url.endsWith("upload_profile_photo") ? { ok: false, status: 503,
        async json() { return { status: false, message }; } } : result(profile()));
    await h.open(); await h.choosePhoto(); await h.applyPhoto(); const preview = h.photoPreview().src;
    await h.savePhoto();
    assertPlainPopup(h, "error", message); assert.equal(h.get("arsitaPhotoCrop").hidden, true);
    assert.equal(h.get("arsitaAccountPhotoSave").hidden, false); assert.equal(h.get("arsitaAccountPhotoSave").disabled, false);
    assert.equal(h.photoPreview().src, preview); assert.equal(h.get("arsitaAccountSave").disabled, false);
    assert.equal(h.calls.filter(call => call.method === "POST").length, 1);
});

test("photo deletion success updates the preview and presents a success SweetAlert", async () => {
    const message = "Foto profil dihapus.";
    const h = harness(profile(), call => call.url.endsWith("delete_profile_photo")
        ? { status: true, message, photo_url: "/default-photo.jpg", user_photo: null } : result(profile()));
    await h.open(); await h.removePhoto();
    const post = h.calls.find(call => call.url.endsWith("delete_profile_photo"));
    assert.deepEqual(post.body, {}); assertPlainPopup(h, "success", message);
    assert.equal(h.document.body.descendants().find(element => element.className === "arsita-account-photo-preview").src, "/default-photo.jpg");
    assert.equal(h.document.body.descendants().find(element => element.className === "arsita-account-photo-remove").hidden, true);
});

test("photo deletion failure preserves the current photo and shows a safe error SweetAlert", async () => {
    const message = "Foto belum dapat dihapus.";
    const h = harness(profile(), call => call.url.endsWith("delete_profile_photo") ? { ok: false, status: 503,
        async json() { return { status: false, message }; } } : result(profile()));
    await h.open(); await h.removePhoto(); assertPlainPopup(h, "error", message);
    assert.equal(h.document.body.descendants().find(element => element.className === "arsita-account-photo-preview").src, "/fixture.jpg");
    assert.equal(h.document.body.descendants().find(element => element.className === "arsita-account-photo-remove").hidden, false);
});

test("a rejected popup never turns a saved profile or photo operation into failure", async () => {
    for (const action of ["profile", "upload", "delete"]) {
        const h = harness(profile(), call => {
            if (call.url.endsWith("upload_profile_photo")) return { status: true, message: "Foto tersimpan.", photo_url: "/new.jpg", user_photo: "new.jpg" };
            if (call.url.endsWith("delete_profile_photo")) return { status: true, message: "Foto dihapus.", photo_url: "/default.jpg", user_photo: null };
            return call.method === "POST" ? { ...result(profile()), token: "updated.jwt", message: "Profil tersimpan." } : result(profile());
        }, { rejectAlert: true });
        await h.open();
        if (action === "profile") await h.save();
        if (action === "upload") { await h.choosePhoto(); await h.applyPhoto(); await h.savePhoto(); }
        if (action === "delete") await h.removePhoto();
        assert.equal(h.calls.filter(call => call.method === "POST").length, 1);
        assert.equal(h.alerts.length, 1); assert.equal(h.alerts[0].icon, "success");
        assert.equal(h.get(action === "profile" ? "arsitaAccountNotice" : "arsitaAccountPhotoNotice").dataset.kind, "success"); assert.equal(h.field("nik").disabled, false);
    }
});

test("awaiting profile SweetAlert keeps NIK busy and prevents concurrent profile or photo writes", async () => {
    let dismiss;
    const h = harness(profile({ nik_available: false }), call => call.method === "POST"
        ? { ...result(profile({ nik_available: false })), token: "updated.jwt", message: "Tersimpan." } : result(profile({ nik_available: false })),
    { onAlert: () => new Promise(resolve => { dismiss = resolve; }) });
    await h.open(); const pending = h.get("arsitaAccountForm").fire("submit"); await flush();
    assert.equal(h.field("nik").disabled, true); assert.equal(h.get("arsitaAccountSave").disabled, true);
    await h.save(); await h.removePhoto(); assert.equal(h.calls.filter(call => call.method === "POST").length, 1);
    dismiss({ isConfirmed: true }); await pending; await flush();
    assert.equal(h.field("nik").disabled, false); assert.equal(h.get("arsitaAccountSave").disabled, false);
});

test("profile data with NIK and photo use separate tabs and save actions", async () => {
    const p = profile({ nik: null });
    const h = harness(p, call => {
        if (call.url.endsWith("update_profile")) return { ...result({ ...p, nik: call.body.nik }), token: "updated.jwt", message: "Data profil berhasil disimpan." };
        if (call.url.endsWith("upload_profile_photo")) return { status: true, photo_url: "/saved-photo.jpg", user_photo: "saved-photo.jpg", message: "Foto profil berhasil disimpan." };
        return result(p);
    });
    await h.open(); h.field("nik").value = "1111111111111111";
    await h.choosePhoto(); await h.applyPhoto(); const draft = h.photoPreview().src;
    assert.equal(h.get("arsitaAccountPhotoTab").attributes["aria-selected"], "true");
    assert.equal(h.get("arsitaAccountPhotoPanel").hidden, false);
    assert.equal(h.calls.length, 1); assert.equal(h.alerts.length, 0);
    await h.save();
    assert.equal(h.calls[1].url, "../index.php/api/attendance/update_profile");
    assert.equal(h.calls[1].body.nik, "1111111111111111");
    assert.equal(h.calls[1].body.photo, undefined); assert.equal(h.photoPreview().src, draft);
    assert.equal(h.get("arsitaAccountPhotoSave").hidden, false);
    assert.equal(h.alerts[0].title, "Berhasil"); assert.equal(h.alerts[0].text, "Data profil berhasil disimpan.");
    await h.savePhoto();
    assert.deepEqual(h.calls.map(call => call.url), ["../index.php/api/attendance/me", "../index.php/api/attendance/update_profile", "../index.php/api/attendance/upload_profile_photo"]);
    assert.deepEqual([...h.calls[2].body.keys()], ["photo"]);
    assert.equal(h.field("nik").value, "1111111111111111"); assert.equal(h.get("arsitaAccountPhotoSave").hidden, true);
    assert.equal(h.alerts[1].title, "Berhasil"); assert.equal(h.alerts[1].text, "Foto profil berhasil disimpan.");
});

test("Save Foto never saves or validates an unsaved NIK or other profile fields", async () => {
    const h = harness(profile({ nik: null }), call => call.url.endsWith("upload_profile_photo")
        ? { status: true, photo_url: "/saved-photo.jpg", user_photo: "saved-photo.jpg", message: "Foto profil berhasil disimpan." }
        : result(profile({ nik: null })));
    await h.open(); h.field("nik").value = "123"; h.field("nama").value = "Nama belum disimpan";
    await h.choosePhoto(); await h.applyPhoto(); await h.savePhoto();
    const writes = h.calls.filter(call => call.method === "POST");
    assert.equal(writes.length, 1); assert.equal(writes[0].url, "../index.php/api/attendance/upload_profile_photo");
    assert.deepEqual([...writes[0].body.keys()], ["photo"]);
    assert.equal(h.field("nik").value, "123"); assert.equal(h.field("nama").value, "Nama belum disimpan");
    assert.equal(h.tokenWrites.length, 0); assert.equal(h.get("arsitaAccountNotice").textContent, "");
});

test("discarding a prepared photo restores the saved preview without saving NIK or making a request", async () => {
    const h = harness(); await h.open(); h.field("nik").value = "1111111111111111";
    await h.choosePhoto(); await h.applyPhoto(); assert.notEqual(h.photoPreview().src, "/fixture.jpg");
    await h.get("arsitaAccountPhotoCancel").fire("click"); await flush();
    assert.equal(h.photoPreview().src, "/fixture.jpg"); assert.equal(h.get("arsitaAccountPhotoSave").hidden, true);
    assert.equal(h.field("nik").value, "1111111111111111"); assert.equal(h.calls.length, 1); assert.equal(h.alerts.length, 0);
});

test("Save Foto and Save Data cannot start concurrently while a photo upload is pending", async () => {
    let finish;
    const h = harness(profile(), call => call.url.endsWith("upload_profile_photo") ? new Promise(resolve => { finish = resolve; }) : result(profile()));
    await h.open(); await h.choosePhoto(); await h.applyPhoto();
    const pending = h.get("arsitaAccountPhotoSave").fire("click"); await flush();
    assert.equal(h.get("arsitaAccountSave").disabled, true); assert.equal(h.get("arsitaAccountPhotoSave").disabled, true);
    await h.save(); await h.savePhoto(); assert.equal(h.calls.filter(call => call.method === "POST").length, 1);
    finish({ status: true, photo_url: "/saved.jpg", user_photo: "saved.jpg", message: "Foto profil berhasil disimpan." });
    await pending; await flush(); assert.equal(h.get("arsitaAccountSave").disabled, false);
});
