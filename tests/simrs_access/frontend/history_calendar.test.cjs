"use strict";
const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const calendarApi = require("../../../client_web/js/simrs_history_calendar.js");
const flush = () => new Promise(resolve => setImmediate(resolve));
const current = Date.parse("2026-10-21T18:30:00Z"); // 22 October in Jakarta.

class Element {
    constructor(tag) { this.tagName = tag.toUpperCase(); this.children = []; this.attributes = {}; this.listeners = {}; this._text = ""; this.disabled = false; this.value = ""; }
    set textContent(value) { this._text = String(value); this.children = []; }
    get textContent() { return this._text + this.children.map(child => child.textContent).join(""); }
    set innerHTML(value) { throw new Error("Calendar must never insert HTML strings"); }
    appendChild(child) { this.children.push(child); return child; }
    setAttribute(key, value) { this.attributes[key] = String(value); }
    getAttribute(key) { return this.attributes[key] ?? null; }
    addEventListener(name, handler) { (this.listeners[name] ||= []).push(handler); }
    removeEventListener(name, handler) { this.listeners[name] = (this.listeners[name] || []).filter(item => item !== handler); }
    querySelectorAll(selector) {
        const result = [];
        const visit = node => { for (const child of node.children) { if (child.tagName.toLowerCase() === selector) result.push(child); visit(child); } };
        visit(this); return result;
    }
    async fire(name = "click") { await Promise.all((this.listeners[name] || []).map(handler => handler({ preventDefault() {} }))); await flush(); }
}
const ids = ["simrsCalendar", "historyMonthLabel", "historyPreviousMonth", "historyNextMonth", "historyMonthPicker", "historyMonthTotal",
    "historySelectedDate", "historyAllDates", "refreshSimrsHistory", "historyPagination", "previousSimrsHistory", "nextSimrsHistory", "simrsHistoryPage"];
function dataFor(url, overrides = {}) {
    const query = new URL(url, "https://fixture.invalid/").searchParams;
    const month = query.get("month"), date = query.get("date"), page = Number(query.get("page"));
    return { items:date && !date.endsWith("-22") ? [] : [{ id:page, source:"fixture" }], page,
        total:date && !date.endsWith("-22") ? 0 : 3, has_more:false, selected_date:date,
        calendar:{ month, total_access:3, days:[{ date:month + "-22", count:3 }] }, ...overrides };
}
function harness(options = {}) {
    const nodes = Object.fromEntries(ids.map(id => [id, new Element(id === "historyMonthPicker" ? "input" : "div")]));
    nodes.historyPagination.hidden = true;
    const document = { getElementById:id => nodes[id] || null, createElement:tag => new Element(tag) };
    const calls = [], items = [], notices = [], busy = [], pages = [], selected = [];
    const api = (url, body, signal) => {
        const call = { url, body, signal }; calls.push(call);
        return options.api ? options.api(call, calls.length) : Promise.resolve(dataFor(url));
    };
    const card = calendarApi.createHistoryCalendar({ document, api, now:() => options.now ?? current,
        onItems:(value, response) => items.push({ value, response }), onNotice:(message, kind) => notices.push({ message, kind }),
        onBusy:value => busy.push(value), onPage:value => pages.push(value), onSelectedDate:value => selected.push(value), ...options.extra });
    return { card, nodes, document, calls, items, notices, busy, pages, selected,
        buttons:() => nodes.simrsCalendar.querySelectorAll("button"),
        day(date) { return this.buttons().find(button => button.getAttribute("data-date") === date); }
    };
}

test("UMD exports both agreed names without mounting or making a request", () => {
    assert.equal(calendarApi.createCalendar, calendarApi.createHistoryCalendar);
    const source = fs.readFileSync(path.resolve(__dirname, "../../../client_web/js/simrs_history_calendar.js"), "utf8");
    const browser = {}; vm.runInNewContext(source, { window:browser });
    assert.equal(browser.ArsitaSimrsHistoryCalendar, browser.SimrsHistoryCalendar);
    assert.equal(typeof browser.SimrsHistoryCalendar.createCalendar, "function");
});

test("calendar initializes to Jakarta date while staying read-only until opened", () => {
    const h = harness();
    assert.equal(h.calls.length, 0); assert.equal(h.card.getState().month, "2026-10");
    assert.equal(h.day("2026-10-22").getAttribute("aria-current"), "date");
    assert.equal(h.day("2026-10-21").getAttribute("aria-current"), null);
    const rollover = harness({ now:Date.parse("2026-10-31T18:30:00Z") });
    assert.equal(rollover.card.getState().month, "2026-11");
    assert.equal(rollover.day("2026-11-01").getAttribute("aria-current"), "date");
});

test("opening requests only safe month pagination filters and renders matching data", async () => {
    const h = harness(); assert.equal(await h.card.open(), true);
    assert.equal(h.calls[0].url, "history?month=2026-10&page=1&page_size=20");
    assert.equal(h.calls[0].body, undefined); assert.equal(h.calls[0].signal.aborted, false);
    assert.deepEqual(h.busy, [true, false]); assert.equal(h.items.length, 1);
    assert.equal(h.nodes.historyMonthLabel.textContent, "Oktober 2026");
    assert.equal(h.nodes.historyMonthTotal.textContent, "3 akses SIMRS pada bulan ini");
    assert.match(h.nodes.historySelectedDate.textContent, /Semua tanggal · 3 akses/);
    assert.equal(h.nodes.previousSimrsHistory.disabled, true); assert.equal(h.nodes.nextSimrsHistory.disabled, true);
    await h.card.open(); assert.equal(h.calls.length, 1);
});

test("day counts describe access history rather than attendance or fake absences", async () => {
    const h = harness(); await h.card.open();
    const day = h.day("2026-10-22");
    assert.equal(day.getAttribute("data-count"), "3"); assert.match(day.className, /has-access/);
    assert.equal(day.children[1].className, "calendar-day-count"); assert.equal(day.children[1].textContent, "3");
    assert.match(day.getAttribute("aria-label"), /Kamis, 22 Oktober 2026, 3 akses SIMRS/);
    const grid = h.nodes.simrsCalendar.children[1];
    const blanks = grid.children.filter(node => node.className.includes("is-outside"));
    assert.equal(blanks.length, 4); assert.equal(h.buttons().length, 31);
    for (const blank of blanks) {
        assert.equal(blank.tagName, "SPAN"); assert.equal(blank.textContent, "");
        assert.equal(blank.getAttribute("data-count"), null); assert.equal(blank.getAttribute("aria-hidden"), "true");
    }
    assert.doesNotMatch(h.nodes.simrsCalendar.textContent, /hadir|absen|alpa/i);
});

test("date selection filters cards and all-dates button resets to the month", async () => {
    const h = harness(); await h.card.open(); await h.day("2026-10-22").fire();
    assert.equal(h.calls[1].url, "history?month=2026-10&page=1&page_size=20&date=2026-10-22");
    assert.equal(h.card.getState().selectedDate, "2026-10-22");
    assert.equal(h.day("2026-10-22").getAttribute("aria-pressed"), "true");
    assert.equal(h.nodes.historyAllDates.getAttribute("aria-pressed"), "false");
    assert.match(h.nodes.historySelectedDate.textContent, /22 Oktober 2026 · 3 akses/);
    await h.nodes.historyAllDates.fire();
    assert.equal(h.card.getState().selectedDate, null); assert.equal(h.card.getState().page, 1);
    assert.equal(h.calls[2].url, "history?month=2026-10&page=1&page_size=20");
    assert.equal(h.nodes.historyAllDates.getAttribute("aria-pressed"), "true");
});

test("days without accesses remain selectable and show an accurate empty list", async () => {
    const h = harness(); await h.card.open(); await h.day("2026-10-21").fire();
    assert.equal(h.card.getState().selectedDate, "2026-10-21");
    assert.deepEqual(h.items.at(-1).value, []); assert.equal(h.card.getState().total, 0);
    assert.equal(h.nodes.historyMonthTotal.textContent, "3 akses SIMRS pada bulan ini");
    assert.match(h.nodes.historySelectedDate.textContent, /21 Oktober 2026 · 0 akses/);
});

test("pagination preserves selected month and date and never double-increments", async () => {
    const h = harness({ api:call => Promise.resolve(dataFor(call.url, { total:45, has_more:Number(new URL(call.url, "https://fixture.invalid").searchParams.get("page")) < 3 })) });
    await h.card.open(); await h.day("2026-10-22").fire();
    await h.card.nextPage(); assert.equal(h.card.getState().page, 2);
    assert.equal(h.calls.at(-1).url, "history?month=2026-10&page=2&page_size=20&date=2026-10-22");
    await h.card.previousPage(); assert.equal(h.card.getState().page, 1);
    assert.equal(h.calls.at(-1).url, "history?month=2026-10&page=1&page_size=20&date=2026-10-22");
    const count = h.calls.length; await h.card.previousPage(); assert.equal(h.calls.length, count);
});

test("pagination nav becomes visible beyond one page and stays visible for a final page with previous access", async () => {
    const h = harness({ api:call => {
        const page = Number(new URL(call.url, "https://fixture.invalid").searchParams.get("page"));
        return Promise.resolve(dataFor(call.url, { total:21, has_more:page === 1 }));
    } });
    assert.equal(h.nodes.historyPagination.hidden, true);
    await h.card.open(); assert.equal(h.nodes.historyPagination.hidden, false);
    await h.card.nextPage(); assert.equal(h.card.getState().page, 2);
    assert.equal(h.nodes.historyPagination.hidden, false); assert.equal(h.nodes.nextSimrsHistory.disabled, true);
    assert.equal(h.nodes.previousSimrsHistory.disabled, false);
    const single = harness(); await single.card.open(); assert.equal(single.nodes.historyPagination.hidden, true);
});

test("month movement resets date and pagination including a year boundary", async () => {
    const h = harness({ now:Date.parse("2026-12-22T00:00:00Z") }); await h.card.open();
    await h.day("2026-12-22").fire(); await h.nodes.historyNextMonth.fire();
    assert.equal(h.calls.at(-1).url, "history?month=2027-01&page=1&page_size=20");
    assert.equal(h.card.getState().month, "2027-01"); assert.equal(h.card.getState().selectedDate, null);
    await h.nodes.historyPreviousMonth.fire(); assert.equal(h.card.getState().month, "2026-12");
});

test("month picker has strict 2000 through 2100 bounds and cannot inject query fields", async () => {
    const h = harness(); await h.card.open();
    assert.equal(h.nodes.historyMonthPicker.min, "2000-01"); assert.equal(h.nodes.historyMonthPicker.max, "2100-12");
    for (const invalid of ["", "2026-1", "2026-13", "1999-12", "2101-01", "2026-10&karyawan_id=999", " 2026-10 "]) {
        const before = h.calls.length; h.nodes.historyMonthPicker.value = invalid; await h.nodes.historyMonthPicker.fire("change");
        assert.equal(h.calls.length, before); assert.equal(h.nodes.historyMonthPicker.value, "2026-10");
        assert.equal(h.notices.at(-1).kind, "error");
    }
});

test("February handles leap years and century boundaries using date-only UTC math", async () => {
    const h = harness(); await h.card.open();
    for (const [month, days] of [["2024-02", 29], ["2023-02", 28], ["2000-02", 29], ["2100-02", 28]]) {
        h.nodes.historyMonthPicker.value = month; await h.nodes.historyMonthPicker.fire("change");
        assert.equal(h.buttons().length, days); assert.ok(h.day(month + "-" + days));
    }
    h.nodes.historyMonthPicker.value = "2000-01"; await h.nodes.historyMonthPicker.fire("change");
    assert.equal(h.nodes.historyPreviousMonth.disabled, true); const lower = h.calls.length; await h.nodes.historyPreviousMonth.fire(); assert.equal(h.calls.length, lower);
    h.nodes.historyMonthPicker.value = "2100-12"; await h.nodes.historyMonthPicker.fire("change");
    assert.equal(h.nodes.historyNextMonth.disabled, true); const upper = h.calls.length; await h.nodes.historyNextMonth.fire(); assert.equal(h.calls.length, upper);
});

test("loading disables month picker dates refresh and pagination without parallel UI calls", async () => {
    let finish;
    const h = harness({ api:call => new Promise(resolve => { finish = () => resolve(dataFor(call.url, { total:45, has_more:true })); }) });
    const request = h.card.open();
    for (const id of ["historyPreviousMonth", "historyNextMonth", "historyMonthPicker", "historyAllDates", "refreshSimrsHistory", "previousSimrsHistory", "nextSimrsHistory"]) assert.equal(h.nodes[id].disabled, true);
    assert.ok(h.buttons().every(button => button.disabled)); assert.equal(h.nodes.simrsCalendar.getAttribute("aria-busy"), "true");
    await h.nodes.historyNextMonth.fire(); await h.nodes.refreshSimrsHistory.fire(); await h.card.nextPage(); await h.day("2026-10-22").fire();
    assert.equal(h.calls.length, 1); finish(); await request;
    assert.equal(h.nodes.historyMonthPicker.disabled, false); assert.equal(h.nodes.refreshSimrsHistory.disabled, false); assert.equal(h.nodes.nextSimrsHistory.disabled, false);
});

test("programmatic reload aborts old request and ignores its late response", async () => {
    const deferred = [];
    const h = harness({ api:call => new Promise((resolve, reject) => deferred.push({ call, resolve, reject })) });
    const old = h.card.open(), latest = h.card.reload();
    assert.equal(deferred[0].call.signal.aborted, true); assert.equal(deferred[1].call.signal.aborted, false);
    deferred[1].resolve(dataFor(deferred[1].call.url, { items:[{ id:"new" }] })); await latest;
    deferred[0].resolve(dataFor(deferred[0].call.url, { items:[{ id:"stale" }] })); assert.equal(await old, false);
    assert.equal(h.items.length, 1); assert.deepEqual(h.items[0].value, [{ id:"new" }]);
    assert.deepEqual(h.busy, [true, false]); assert.equal(h.card.getState().loading, false);
});

test("close aborts pending request and late rejection cannot update the hidden overlay", async () => {
    let reject;
    const h = harness({ api:() => new Promise((resolve, failure) => { reject = failure; }) });
    const pending = h.card.open(); const before = h.notices.length; h.card.close();
    assert.equal(h.calls[0].signal.aborted, true); assert.equal(h.card.getState().opened, false);
    reject(new Error("Late private error")); await pending;
    assert.equal(h.items.length, 0); assert.equal(h.notices.length, before); assert.deepEqual(h.busy, [true, false]);
});

test("reopening requests fresh data while preserving the last successful filter", async () => {
    const h = harness(); await h.card.open(); await h.day("2026-10-22").fire(); h.card.close();
    const before = h.calls.length; await h.card.open();
    assert.equal(h.calls.length, before + 1); assert.equal(h.calls.at(-1).url, "history?month=2026-10&page=1&page_size=20&date=2026-10-22");
});

test("server month or date mismatch cannot replace displayed matching history", async () => {
    let wrong = false;
    const h = harness({ api:call => Promise.resolve(wrong ? dataFor(call.url, { calendar:{ month:"2026-09", total_access:999, days:[] } }) : dataFor(call.url)) });
    await h.card.open(); wrong = true; await h.nodes.historyNextMonth.fire();
    assert.equal(h.card.getState().month, "2026-10"); assert.equal(h.items.length, 1);
    assert.equal(h.nodes.historyMonthPicker.value, "2026-10"); assert.equal(h.notices.at(-1).kind, "error");
    assert.equal(h.card.getState().loading, false);
});

test("invalid dates and counts never create badges or injected markup", async () => {
    const h = harness({ api:call => Promise.resolve(dataFor(call.url, { calendar:{ month:"2026-10", total_access:2, days:[
        { date:"2026-10-22", count:2 }, { date:"2026-10-32", count:99 }, { date:"2026-09-22", count:99 },
        { date:"<img src=x>", count:99 }, { date:"2026-10-21", count:"<script>" }, { date:"2026-10-20", count:-1 }
    ] } })) });
    await h.card.open(); assert.equal(h.day("2026-10-22").getAttribute("data-count"), "2");
    assert.equal(h.day("2026-10-21").getAttribute("data-count"), "0"); assert.equal(h.day("2026-10-20").children.length, 1);
    assert.equal(h.nodes.simrsCalendar.querySelectorAll("img").length, 0); assert.equal(h.nodes.simrsCalendar.querySelectorAll("script").length, 0);
    assert.doesNotMatch(h.nodes.simrsCalendar.textContent, /<img|<script>/);
});

test("API failure keeps prior data and refresh control can recover", async () => {
    let fail = false;
    const h = harness({ api:call => fail ? Promise.reject(new Error("Sesi admin tidak berlaku.")) : Promise.resolve(dataFor(call.url)) });
    await h.card.open(); fail = true; await h.card.reload();
    assert.equal(h.items.length, 1); assert.equal(h.notices.at(-1).message, "Sesi admin tidak berlaku."); assert.equal(h.card.getState().loading, false);
    fail = false; await h.nodes.refreshSimrsHistory.fire();
    assert.equal(h.items.length, 2); assert.equal(h.notices.at(-1).message, "");
});

test("getState returns independent calendar counts and destroy makes all controls inert", async () => {
    const h = harness(); await h.card.open();
    const snapshot = h.card.getState(); snapshot.days["2026-10-22"] = 999;
    assert.equal(h.card.getState().days["2026-10-22"], 3);
    h.card.destroy(); const before = h.calls.length;
    await h.nodes.historyNextMonth.fire(); await h.nodes.refreshSimrsHistory.fire(); await h.card.open(); await h.card.reload();
    assert.equal(h.calls.length, before); assert.equal(h.card.getState().destroyed, true);
});

test("missing calendar markup returns null so caller can retain legacy history fallback", () => {
    assert.equal(calendarApi.createCalendar({ document:{ getElementById:() => null }, api() { throw new Error("must not request"); } }), null);
});
