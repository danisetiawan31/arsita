"use strict";
// In-memory DOM and synthetic scanner/account data. No camera, real API or login.
const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const app = require("../../../client_web/js/scan_simrs.js");
const html = fs.readFileSync(path.join(__dirname, "../../../client_web/scan_simrs.html"), "utf8");
const css = fs.readFileSync(path.join(__dirname, "../../../client_web/css/scan_simrs.css"), "utf8");
const now = Date.UTC(2026, 9, 22, 0, 15, 30);
const loginRef = "a".repeat(64);
const qr = purpose => Buffer.from(JSON.stringify({ purpose, login_ref: loginRef })).toString("base64url") + "." + "b".repeat(64);
const accounts = [
    { simrs_user_id: 99, nama_user: "doctor-a", modul_id: 4, nama_modul: "Klinik", nama_unit: "Penyakit Dalam", nama_ruang: null },
    { simrs_user_id: 228, nama_user: "doctor-b", modul_id: 4, nama_modul: "Klinik", nama_unit: "Penyakit Dalam", nama_ruang: null },
    { simrs_user_id: 1444, nama_user: "doctor-igd", modul_id: 15, nama_modul: "IGD", nama_unit: "IGD", nama_ruang: "Ruang Utama" }
];
const flush = () => new Promise(resolve => setImmediate(resolve));

class Element {
    constructor(tag = "div", doc) {
        this.tagName = tag.toUpperCase(); this.doc = doc; this.children = []; this.events = {}; this.attrs = {};
        this.dataset = {}; this.hidden = false; this.disabled = false; this.value = ""; this._text = ""; this.srcObject = null;
        const classes = new Set(); this.classList = { add: (...names) => names.forEach(name => classes.add(name)), remove: (...names) => names.forEach(name => classes.delete(name)), contains: name => classes.has(name) };
        const styles = new Map(); this.style = { setProperty: (name, value) => styles.set(name, value), removeProperty: name => styles.delete(name), getPropertyValue: name => styles.get(name) || "" };
    }
    set textContent(value) { this._text = String(value); this.children = []; }
    get textContent() { return this._text + this.children.map(child => child.textContent).join(""); }
    append(child) { this.children.push(child); }
    prepend(child) { this.children.unshift(child); }
    replaceChildren() { this.children = []; }
    setAttribute(name, value) { this.attrs[name] = String(value); }
    addEventListener(name, callback) { (this.events[name] ||= []).push(callback); }
    async fire(name, event = {}) { await Promise.all((this.events[name] || []).map(callback => callback({ target: this, preventDefault() {}, ...event }))); }
    async click() { if (!this.disabled && !this.hidden) await this.fire("click"); }
    focus() { this.doc.activeElement = this; }
    scrollIntoView() { this.scrolled = true; }
    getBoundingClientRect() { return { left: 0, top: 0, width: 390, height: 844 }; }
    getContext() { return { drawImage: () => { this.drawn = true; } }; }
    getClientRects() { return this.hidden ? [] : [{}]; }
    querySelectorAll() { return this.children.filter(child => child.tagName === "BUTTON" && !child.disabled); }
    contains(node) { return this === node || this.children.some(child => child.contains(node)); }
    set innerHTML(value) { throw new Error("Unexpected HTML insertion: " + value); }
}

function browser(options = {}) {
    const doc = { hidden: false, events: {}, activeElement: null,
        getElementById(id) { return nodes[id] || null; }, createElement(tag) { return new Element(tag, doc); },
        addEventListener(name, callback) { this.events[name] = callback; }
    };
    const nodes = Object.fromEntries(Array.from(html.matchAll(/<(\w+)\b([^>]*\bid="([^"]+)"[^>]*)>/g), match => {
        const element = new Element(match[1], doc); element.hidden = /\bhidden(?:\s|>|$)/.test(match[2]); return [match[3], element];
    }));
    doc.body = new Element("body", doc); nodes.simrsPreview.videoWidth = 640; nodes.simrsPreview.videoHeight = 480;
    const animations = new Map(), intervals = new Map(), polls = new Map(); let serial = 0, status = "approved", stops = 0;
    const oldCalls = [], newCalls = [], scanners = [], alerts = [], navigations = [];
    const calendarProbe = { opens: 0, closes: 0, reloads: 0, active: false };
    const fullscreenProbe = { requests: [], exits: 0 };
    if (options.nativeFullscreen) {
        doc.fullscreenElement = null;
        nodes.cameraOverlay.requestFullscreen = settings => {
            fullscreenProbe.requests.push(settings);
            if (options.nativeFullscreen === "throw") throw new Error("Fullscreen unsupported");
            if (options.nativeFullscreen === "reject") return Promise.reject(new Error("Fullscreen permission denied"));
            doc.fullscreenElement = nodes.cameraOverlay;
            if (doc.events.fullscreenchange) doc.events.fullscreenchange();
            return Promise.resolve();
        };
        doc.exitFullscreen = async () => {
            fullscreenProbe.exits++;
            doc.fullscreenElement = null;
            if (doc.events.fullscreenchange) doc.events.fullscreenchange();
        };
    }
    const win = { SimrsTolerance: require('../../../assets/js/simrs_tolerance.js'), document: doc, navigator: {}, events: {}, location: { href: "https://example.invalid/dev/client_web/scan_simrs.html" },
        addEventListener(name, callback) { this.events[name] = callback; },
        setInterval(callback, milliseconds) { assert.equal(milliseconds, 1000); const id = ++serial; intervals.set(id, callback); return id; }, clearInterval(id) { intervals.delete(id); },
        matchMedia: () => ({ matches: Boolean(options.reducedMotion) })
    };
    if (options.calendar) {
        win.ArsitaSimrsHistoryCalendar = { createHistoryCalendar: () => ({
            async open() { calendarProbe.opens++; calendarProbe.active = true; },
            close() { calendarProbe.closes++; calendarProbe.active = false; },
            async reload() { calendarProbe.reloads++; },
            async refresh() { calendarProbe.reloads++; }
        }) };
    }
    if (!options.noAnimationTimer) {
        win.setTimeout = (callback, milliseconds) => { assert.equal(milliseconds, 380); const id = ++serial; animations.set(id, callback); return id; };
        win.clearTimeout = id => animations.delete(id);
    }
    class Scanner {
        constructor(video, callback) {
            this.callback = callback; scanners.push(this); this.flash = false;
            video.srcObject = { getTracks: () => [{ stop() { stops++; } }] };
            if (options.flash !== undefined) {
                this.hasFlash = async () => options.flash;
                this.toggleFlash = async () => { if (options.flashError) throw new Error("Unavailable"); this.flash = !this.flash; };
                this.isFlashOn = () => this.flash;
            }
        }
        async start() { if (options.cameraError) throw options.cameraError; }
        destroy() { this.destroyed = true; }
    }
    const controller = app.mount(win, {
        now: () => now, loadScanner: async () => Scanner,
        schedule(callback) { const id = ++serial; polls.set(id, callback); return id; }, unschedule: id => polls.delete(id),
        api: async (route, body) => {
            oldCalls.push({ route, body });
            if (options.api) return options.api(route, body);
            if (route === "me") return { eligible: true, nama: "Dokter Sintetis", location_required: false, photo_url: "/dev/photo.jpg", ...options.me };
            if (route.startsWith("history")) return { items: [], page: 1, total: 0, has_more: false };
            if (route === "inspect") return { purpose: "simrs_access", location_required: false, module: { name: "Klinik" } };
            return { approved: true, module: { name: "Klinik" } };
        },
        doctorApi: async (route, body) => {
            newCalls.push({ route, body });
            if (options.doctorApi) return options.doctorApi(route, body);
            if (route === "inspect") return { purpose: "simrs_doctor_login", login_ref: loginRef, location_required: false, desktop: { ip: "192.0.2.2" } };
            if (route === "claim") return { purpose: "simrs_doctor_login", login_ref: loginRef, state: "claimed", claim_expires_at: now / 1000 + 600 };
            if (route === "accounts") return { purpose: "simrs_doctor_login", login_ref: loginRef, state: "claimed", accounts: options.accounts || accounts, location_required: false, active_session: null };
            if (route === "authorize") return { state: "approved" };
            return { state: route === "cancel" ? "cancelled" : status };
        },
        successAlert: popup => { alerts.push(popup); return options.successAlert ? options.successAlert(popup) : Promise.resolve(); },
        navigate: target => navigations.push(target)
    });
    return { nodes, doc, win, controller, animations, intervals, polls, oldCalls, newCalls, scanners, alerts, navigations, calendarProbe, fullscreenProbe,
        stops: () => stops, setStatus: value => { status = value; },
        async ready() { await flush(); },
        async scan(value = qr("simrs_doctor_login")) { await controller.startCamera(); scanners.at(-1).callback({ data: value }); await flush(); },
        async finishAnimation() { const jobs = [...animations.values()]; animations.clear(); jobs.forEach(callback => callback()); await flush(); },
        async claim() { await this.scan(); await this.finishAnimation(); }
    };
}

test('Akses SIMRS displays monthly tolerance and keeps QR available after the limit', async () => {
    const h = browser({ me: { tolerance: { available: true, limit_days: 7, used_days: 7, remaining_days: 0, usage_percent: 100, period: '2026-10', today_used: false, manual_allowed: false } } }); await h.ready();
    assert.equal(h.nodes.simrsTolerance.hidden, false); assert.match(h.nodes.simrsToleranceUsage.textContent, /7\/7 hari/);
    assert.equal(h.nodes.simrsTolerancePeriod.textContent, 'Oktober 2026'); assert.match(h.nodes.simrsToleranceDetail.textContent, /Gunakan scan QR ARSITA/);
    assert.equal(h.nodes.startSimrsScan.disabled, false); assert.equal(h.nodes.simrsToleranceProgress.value, 100);
});
test('Akses SIMRS explains unlimited repeat access on the seventh recorded day', async () => {
    const h = browser({ me: { tolerance: { available: true, limit_days: 7, used_days: 7, remaining_days: 0, usage_percent: 100, period: '2026-10', today_used: true, manual_allowed: true } } }); await h.ready();
    assert.match(h.nodes.simrsToleranceDetail.textContent, /tetap dapat digunakan hari ini/); assert.equal(h.nodes.startSimrsScan.disabled, false);
});
test('unknown tolerance never claims a zero balance or disables QR', async () => {
    const h = browser({ me: { tolerance: { available: false } } }); await h.ready();
    assert.equal(h.nodes.simrsTolerance.hidden, false); assert.match(h.nodes.simrsToleranceUsage.textContent, /belum tersedia/); assert.equal(h.nodes.simrsToleranceProgress.hidden, true); assert.equal(h.nodes.startSimrsScan.disabled, false);
    const legacy = browser(); await legacy.ready(); assert.equal(legacy.nodes.simrsTolerance.hidden, true);
});
test("header shows the authenticated name and Jakarta clock, and cleans the clock interval", async () => {
    const h = browser(); await h.ready();
    assert.equal(h.nodes.userHeaderName.textContent, "Dokter Sintetis");
    assert.match(h.nodes.userHeaderClock.textContent, /22 Oktober 2026/);
    assert.match(h.nodes.userHeaderClock.textContent, /07[.:]15[.:]30/);
    assert.equal(h.intervals.size, 1); h.controller.cleanup(); assert.equal(h.intervals.size, 0);
});

test("own-origin photo becomes visible only on load and hides again on failure", async () => {
    const h = browser(); await h.ready();
    assert.equal(h.nodes.userHeaderPhoto.src, "https://example.invalid/dev/photo.jpg");
    assert.equal(h.nodes.userHeaderPhoto.hidden, true);
    await h.nodes.userHeaderPhoto.fire("load"); assert.equal(h.nodes.userHeaderPhoto.hidden, false);
    await h.nodes.userHeaderPhoto.fire("error"); assert.equal(h.nodes.userHeaderPhoto.hidden, true);
    const external = browser({ me: { photo_url: "https://untrusted.invalid/photo.jpg" } }); await external.ready();
    assert.equal(external.nodes.userHeaderPhoto.src, undefined);
});

test("camera opens its independent overlay and closes history before capture; close stops tracks", async () => {
    const h = browser(); await h.ready(); await h.nodes.openSimrsHistory.click(); await flush();
    assert.equal(h.nodes.simrsHistoryOverlay.hidden, false);
    await h.controller.startCamera();
    assert.equal(h.nodes.simrsHistoryOverlay.hidden, true); assert.equal(h.nodes.cameraOverlay.hidden, false);
    assert.equal(h.doc.body.classList.contains("camera-open"), true); assert.equal(h.nodes.cameraFrame.dataset.state, "scanning");
    assert.equal(h.nodes.cameraPlaceholder.hidden, true);
    await h.nodes.stopSimrsScan.click();
    assert.equal(h.nodes.cameraOverlay.hidden, true); assert.equal(h.scanners[0].destroyed, true); assert.equal(h.stops(), 1);
    assert.equal(h.doc.body.classList.contains("camera-open"), false);
});

test("native fullscreen closes only the owned camera and hardware exit stops capture", async () => {
    const h = browser({ nativeFullscreen: "supported" }); await h.ready();
    await h.controller.startCamera(); await flush();
    assert.deepEqual(h.fullscreenProbe.requests, [{ navigationUI: "hide" }]);
    assert.equal(h.doc.fullscreenElement, h.nodes.cameraOverlay);
    await h.nodes.stopSimrsScan.click(); await flush();
    assert.equal(h.fullscreenProbe.exits, 1); assert.equal(h.doc.fullscreenElement, null);
    assert.equal(h.stops(), 1); assert.equal(h.nodes.cameraOverlay.hidden, true);
    await h.controller.startCamera(); await flush();
    h.doc.fullscreenElement = null; h.doc.events.fullscreenchange(); await flush();
    assert.equal(h.stops(), 2); assert.equal(h.nodes.cameraOverlay.hidden, true);
    assert.equal(h.fullscreenProbe.exits, 1);
    const unrelatedFullscreen = new Element("section", h.doc);
    h.doc.fullscreenElement = unrelatedFullscreen; h.controller.cleanup();
    assert.equal(h.doc.fullscreenElement, unrelatedFullscreen); assert.equal(h.fullscreenProbe.exits, 1);
});

test("rejected or unavailable native fullscreen retains the fixed camera overlay", async () => {
    for (const mode of ["reject", "throw"]) {
        const h = browser({ nativeFullscreen: mode }); await h.ready(); await h.controller.startCamera(); await flush();
        assert.equal(h.fullscreenProbe.requests.length, 1); assert.equal(h.fullscreenProbe.exits, 0);
        assert.equal(h.nodes.cameraOverlay.hidden, false); assert.equal(h.doc.body.classList.contains("camera-open"), true);
        assert.equal(h.scanners.length, 1); assert.equal(h.scanners[0].destroyed, undefined); assert.equal(h.stops(), 0);
        assert.equal(h.newCalls.length, 0); assert.deepEqual(h.oldCalls.map(call => call.route), ["me"]);
        await h.nodes.stopSimrsScan.click(); assert.equal(h.stops(), 1); assert.equal(h.nodes.cameraOverlay.hidden, true);
        assert.equal(h.fullscreenProbe.exits, 0);
    }
});

test("backgrounding and page exit destroy camera tracks and cannot submit a late decode", async () => {
    const h = browser(); await h.ready(); await h.controller.startCamera();
    h.doc.hidden = true; h.doc.events.visibilitychange(); assert.equal(h.stops(), 1); assert.equal(h.nodes.cameraOverlay.hidden, true);
    h.doc.hidden = false; await h.controller.startCamera(); h.win.events.pagehide();
    assert.equal(h.stops(), 2); assert.equal(h.intervals.size, 0);
    h.scanners.at(-1).callback({ data: qr("simrs_doctor_login") }); await flush(); assert.equal(h.newCalls.length, 0);
});

test("found animation freezes one frame, stops tracks and dispatches exactly one claim after 380 ms", async () => {
    const h = browser(); await h.ready(); await h.scan();
    assert.equal(h.nodes.cameraSnapshot.drawn, true); assert.equal(h.nodes.cameraSnapshot.hidden, false);
    assert.equal(h.nodes.scanReticle.classList.contains("is-found"), true); assert.equal(h.nodes.cameraFoundLabel.hidden, false);
    assert.equal(h.nodes.cameraFrame.dataset.state, "found"); assert.equal(h.stops(), 1);
    assert.equal(h.newCalls.length, 0); assert.equal(h.animations.size, 1);
    h.scanners[0].callback({ data: qr("simrs_doctor_login") }); await flush(); assert.equal(h.animations.size, 1);
    await h.finishAnimation();
    assert.deepEqual(h.newCalls.map(call => call.route), ["inspect", "claim", "accounts"]);
    assert.equal(h.nodes.cameraOverlay.hidden, true); assert.equal(h.nodes.doctorLoginPanel.hidden, false);
    assert.equal(h.nodes.scanLanding.hidden, true);
});

test("cancel or background during found animation never reaches inspect or claim", async () => {
    for (const cancel of [h => h.controller.stop(), h => { h.doc.hidden = true; h.doc.events.visibilitychange(); }]) {
        const h = browser(); await h.ready(); await h.scan(); cancel(h); await h.finishAnimation();
        assert.equal(h.newCalls.length, 0); assert.equal(h.animations.size, 0); assert.equal(h.nodes.cameraOverlay.hidden, true);
        assert.equal(h.controller.doctorFlow.hasSession(), false);
    }
});

test("attendance QR is rejected before animation and before any access endpoint call", async () => {
    const h = browser(); await h.ready(); await h.scan(qr("attendance"));
    assert.equal(h.animations.size, 0); assert.equal(h.newCalls.length, 0);
    assert.deepEqual(h.oldCalls.map(call => call.route), ["me"]); assert.equal(h.nodes.cameraOverlay.hidden, true);
    assert.equal(h.nodes.simrsStatus.dataset.kind, "error");
});

test("flat module cards have FA icons and preserve every real USER_ID while searching", async () => {
    const h = browser(); await h.ready(); await h.claim();
    const cards = h.nodes.doctorAccountList.children;
    assert.equal(cards.length, 3); assert.ok(cards.every(card => card.tagName === "BUTTON"));
    assert.deepEqual(cards.map(card => card.dataset.userId), ["99", "228", "1444"]);
    assert.equal(cards[0].children.find(child => child.className === "module-icon").children[0].className, "fa-solid fa-stethoscope");
    assert.equal(cards[2].children.find(child => child.className === "module-icon").children[0].className, "fa-solid fa-truck-medical");
    await cards[1].click(); assert.equal(h.controller.doctorFlow.getState().selected_id, "228");
    h.nodes.doctorAccountSearch.value = "IGD"; await h.nodes.doctorAccountSearch.fire("input");
    assert.deepEqual(cards.map(card => card.hidden), [true, true, false]); assert.equal(h.controller.doctorFlow.getState().selected_id, "228");
    h.nodes.doctorAccountSearch.value = "doctor-b"; await h.nodes.doctorAccountSearch.fire("input");
    assert.deepEqual(cards.map(card => card.hidden), [true, false, true]); assert.match(h.nodes.doctorAccountCount.textContent, /1 akses/);
    h.nodes.doctorAccountSearch.value = "unmatched"; await h.nodes.doctorAccountSearch.fire("input");
    assert.equal(h.nodes.doctorAccountEmpty.hidden, false); assert.equal(h.controller.doctorFlow.getState().selected_id, "228");
});

test("search works on room/module text and does not turn displayed text into HTML", async () => {
    const h = browser({ accounts: accounts.map(account => ({ ...account, nama_unit: "<img onerror=bad()>" })) }); await h.ready(); await h.claim();
    assert.equal(h.nodes.doctorAccountList.children[0].children[0].children[0].textContent, "<img onerror=bad()>");
    h.nodes.doctorAccountSearch.value = "ruang utama"; await h.nodes.doctorAccountSearch.fire("input");
    assert.deepEqual(h.nodes.doctorAccountList.children.map(card => card.hidden), [true, true, false]);
});

test("approved/finalizing states never show success or navigate before PC acknowledgement", async () => {
    const h = browser(); await h.ready(); await h.claim(); await h.nodes.doctorAccountList.children[1].click();
    await h.nodes.authorizeDoctorLogin.click(); await flush();
    assert.equal(h.newCalls.find(call => call.route === "authorize").body.simrs_user_id, 228);
    assert.equal(h.alerts.length, 0); assert.equal(h.navigations.length, 0);
    h.setStatus("finalizing"); await h.controller.doctorFlow.poll();
    assert.equal(h.alerts.length, 0); assert.equal(h.navigations.length, 0);
    h.setStatus("completed"); await h.controller.doctorFlow.poll(); await flush();
    assert.equal(h.alerts.length, 1); assert.equal(h.alerts[0].icon, "success"); assert.match(h.alerts[0].title, /Login SIMRS berhasil/);
    assert.deepEqual(h.navigations, ["scan.html"]); assert.equal(h.nodes.startSimrsScan.disabled, true);
});

test("delayed popup navigates only after it resolves and completion cannot present it twice", async () => {
    let dismiss;
    const h = browser({ successAlert: () => new Promise(resolve => { dismiss = resolve; }) }); await h.ready(); await h.claim();
    await h.nodes.doctorAccountList.children[0].click(); await h.nodes.authorizeDoctorLogin.click(); await flush();
    h.setStatus("completed"); await h.controller.doctorFlow.poll(); await flush();
    assert.equal(h.alerts.length, 1); assert.equal(h.navigations.length, 0); assert.equal(h.nodes.startSimrsScan.disabled, true);
    await h.controller.doctorFlow.poll(); await h.controller.startCamera(); assert.equal(h.alerts.length, 1); assert.equal(h.scanners.length, 1);
    dismiss(); await flush(); assert.deepEqual(h.navigations, ["scan.html"]);
});

test("leaving while success popup is open prevents an unwanted redirect afterwards", async () => {
    let dismiss;
    const h = browser({ successAlert: () => new Promise(resolve => { dismiss = resolve; }) }); await h.ready(); await h.claim();
    await h.nodes.doctorAccountList.children[0].click(); await h.nodes.authorizeDoctorLogin.click(); await flush();
    h.setStatus("completed"); await h.controller.doctorFlow.poll(); await flush();
    h.win.events.pagehide(); dismiss(); await flush(); assert.equal(h.navigations.length, 0);
});

test("BFCache restore discards a prior success popup and permits a fresh camera session", async () => {
    let dismiss;
    const h = browser({ successAlert: () => new Promise(resolve => { dismiss = resolve; }) });
    await h.ready(); await h.claim(); await h.nodes.doctorAccountList.children[0].click();
    await h.nodes.authorizeDoctorLogin.click(); await flush();
    h.setStatus("completed"); await h.controller.doctorFlow.poll(); await flush();
    assert.equal(h.alerts.length, 1); assert.equal(h.nodes.approvalResult.hidden, false);
    assert.equal(h.nodes.startSimrsScan.disabled, true);
    h.win.events.pagehide(); assert.equal(h.intervals.size, 0);
    h.win.events.pageshow(); await flush();
    assert.equal(h.nodes.approvalResult.hidden, true);
    assert.equal(h.nodes.startSimrsScan.disabled, false); assert.equal(h.intervals.size, 1);
    dismiss(); await flush(); assert.deepEqual(h.navigations, []);
    await h.controller.startCamera();
    assert.equal(h.scanners.length, 2); assert.equal(h.nodes.cameraOverlay.hidden, false);
    assert.equal(h.alerts.length, 1); h.controller.cleanup();
});

test("BFCache restores a visible history calendar with open rather than reloading a closed controller", async () => {
    const h = browser({ calendar: true }); await h.ready();
    await h.nodes.openSimrsHistory.click(); await flush();
    assert.equal(h.nodes.simrsHistoryOverlay.hidden, false); assert.equal(h.calendarProbe.opens, 1);
    h.win.events.pagehide(); assert.equal(h.calendarProbe.active, false); assert.equal(h.calendarProbe.closes, 1);
    h.win.events.pageshow(); await flush();
    assert.equal(h.calendarProbe.opens, 2); assert.equal(h.calendarProbe.active, true); assert.equal(h.calendarProbe.reloads, 0);
    await h.nodes.closeSimrsHistory.click(); assert.equal(h.nodes.simrsHistoryOverlay.hidden, true);
    h.win.events.pagehide(); h.win.events.pageshow(); await flush();
    assert.equal(h.calendarProbe.opens, 2); assert.equal(h.calendarProbe.active, false);
    assert.deepEqual(h.oldCalls.map(call => call.route), ["me", "me", "me"]); h.controller.cleanup();
});

test("torch is optional, reflects flash state, and resets when the camera closes", async () => {
    const unsupported = browser(); await unsupported.ready(); await unsupported.controller.startCamera();
    assert.equal(unsupported.nodes.toggleSimrsTorch.hidden, true); unsupported.controller.cleanup();
    const h = browser({ flash: true }); await h.ready(); await h.controller.startCamera(); await flush();
    assert.equal(h.nodes.toggleSimrsTorch.hidden, false); await h.nodes.toggleSimrsTorch.click();
    assert.equal(h.nodes.toggleSimrsTorch.attrs["aria-pressed"], "true");
    await h.nodes.toggleSimrsTorch.click(); assert.equal(h.nodes.toggleSimrsTorch.attrs["aria-pressed"], "false");
    h.controller.stop(); assert.equal(h.nodes.toggleSimrsTorch.hidden, true); assert.equal(h.nodes.toggleSimrsTorch.attrs["aria-pressed"], "false");
});

test("unavailable torch reports a camera notice and does not submit a login", async () => {
    const h = browser({ flash: true, flashError: true }); await h.ready(); await h.controller.startCamera(); await flush();
    await h.nodes.toggleSimrsTorch.click(); assert.match(h.nodes.cameraStatus.textContent, /Lampu kamera tidak tersedia/);
    assert.equal(h.nodes.toggleSimrsTorch.disabled, false); assert.equal(h.newCalls.length, 0); h.controller.cleanup();
});

test("reduced motion CSS disables animation and the scanner also works without optional window timers", async () => {
    assert.match(css, /@media\s*\(prefers-reduced-motion:\s*reduce\)/);
    assert.match(css, /animation:\s*none\s*!important/);
    const h = browser({ reducedMotion: true, noAnimationTimer: true }); await h.ready(); await h.scan();
    assert.equal(h.animations.size, 0); assert.deepEqual(h.newCalls.map(call => call.route), ["inspect", "claim", "accounts"]);
    h.controller.cleanup();
});
