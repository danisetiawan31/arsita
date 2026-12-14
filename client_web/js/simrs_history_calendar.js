(function (root, factory) {
    "use strict";
    var exported = factory();
    if (typeof module === "object" && module.exports) module.exports = exported;
    else {
        root.ArsitaSimrsHistoryCalendar = exported;
        root.SimrsHistoryCalendar = exported;
    }
})(typeof window === "undefined" ? (typeof globalThis === "undefined" ? this : globalThis) : window, function () {
    "use strict";
    var monthNames = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"];
    var weekdays = ["Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu", "Minggu"];
    function pad(value) { return value < 10 ? "0" + value : String(value); }
    function validMonth(value) { return typeof value === "string" && /^(20[0-9]{2}|2100)-(0[1-9]|1[0-2])$/.test(value); }
    function monthSize(month) { return new Date(Date.UTC(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0)).getUTCDate(); }
    function validDate(value) {
        return typeof value === "string" && /^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(value) && validMonth(value.slice(0, 7)) &&
            Number(value.slice(8)) >= 1 && Number(value.slice(8)) <= monthSize(value.slice(0, 7));
    }
    function jakartaDate(now) {
        var date = new Date(Number(now()) + 7 * 60 * 60 * 1000);
        if (!isFinite(date.getTime())) date = new Date(Date.now() + 7 * 60 * 60 * 1000);
        return date.getUTCFullYear() + "-" + pad(date.getUTCMonth() + 1) + "-" + pad(date.getUTCDate());
    }
    function monthLabel(month) { return monthNames[Number(month.slice(5, 7)) - 1] + " " + month.slice(0, 4); }
    function dateLabel(date) { return Number(date.slice(8)) + " " + monthLabel(date.slice(0, 7)); }
    function adjacentMonth(month, direction) {
        var date = new Date(Date.UTC(Number(month.slice(0, 4)), Number(month.slice(5, 7)) - 1 + direction, 1));
        return date.getUTCFullYear() + "-" + pad(date.getUTCMonth() + 1);
    }
    function count(value, fallback) {
        if (typeof value !== "number" && (typeof value !== "string" || !/^(0|[1-9][0-9]*)$/.test(value))) return fallback;
        var number = Number(value);
        return isFinite(number) && number >= 0 && Math.floor(number) === number && number <= 9007199254740991 ? number : fallback;
    }
    function createCalendar(options) {
        options = options || {};
        var doc = options.document, calendar = doc && doc.getElementById("simrsCalendar");
        if (!calendar) return null;
        if (typeof options.api !== "function") throw new TypeError("Calendar requires an API collaborator");
        var now = typeof options.now === "function" ? options.now : Date.now;
        var firstMonth = jakartaDate(now).slice(0, 7);
        if (!validMonth(firstMonth)) firstMonth = firstMonth < "2000-01" ? "2000-01" : "2100-12";
        var state = { opened:false, destroyed:false, loading:false, month:firstMonth, selectedDate:null, page:1,
            pageSize:20, total:0, hasMore:false, totalAccess:0, dayCounts:Object.create(null), loaded:false };
        var nodes = {}, listeners = [], generation = 0, controller = null, pending = null, pendingTarget = null;
        ["historyMonthLabel", "historyPreviousMonth", "historyNextMonth", "historyMonthPicker", "historyMonthTotal",
            "historySelectedDate", "historyAllDates", "refreshSimrsHistory", "historyPagination", "previousSimrsHistory", "nextSimrsHistory", "simrsHistoryPage"].forEach(function (id) { nodes[id] = doc.getElementById(id); });
        function element(tag, text, className) {
            var node = doc.createElement(tag); if (text !== undefined) node.textContent = text; if (className) node.className = className; return node;
        }
        function text(node, value) { if (node) node.textContent = value; }
        function disabled(node, value) { if (node) node.disabled = Boolean(value); }
        function attribute(node, name, value) { if (node) node.setAttribute(name, String(value)); }
        function notice(message, kind) { if (typeof options.onNotice === "function") options.onNotice(message, kind || "info"); }
        function busy(value) {
            if (state.loading === value) return;
            state.loading = value;
            if (typeof options.onBusy === "function") options.onBusy(value);
        }
        function snapshot() {
            var days = {}; Object.keys(state.dayCounts).forEach(function (date) { days[date] = state.dayCounts[date]; });
            return { opened:state.opened, destroyed:state.destroyed, loading:state.loading, month:state.month,
                selectedDate:state.selectedDate, page:state.page, pageSize:state.pageSize, total:state.total,
                hasMore:state.hasMore, totalAccess:state.totalAccess, days:days };
        }
        function renderControls() {
            disabled(nodes.historyPreviousMonth, state.loading || state.month === "2000-01");
            disabled(nodes.historyNextMonth, state.loading || state.month === "2100-12");
            disabled(nodes.historyMonthPicker, state.loading); disabled(nodes.historyAllDates, state.loading);
            disabled(nodes.refreshSimrsHistory, state.loading);
            disabled(nodes.previousSimrsHistory, state.loading || state.page <= 1);
            disabled(nodes.nextSimrsHistory, state.loading || !state.hasMore);
            if (nodes.historyPagination) nodes.historyPagination.hidden = !state.loaded || (state.page <= 1 && !state.hasMore);
            attribute(nodes.historyAllDates, "aria-pressed", state.selectedDate === null ? "true" : "false");
            attribute(calendar, "aria-busy", state.loading ? "true" : "false");
            Array.prototype.forEach.call(calendar.querySelectorAll("button"), function (button) { button.disabled = state.loading; });
            if (nodes.historyMonthPicker && !state.loading) nodes.historyMonthPicker.value = state.month;
        }
        function formattedDate(date) {
            if (typeof options.formatDate === "function") {
                try { return String(options.formatDate(date)); } catch (error) { /* Use the local date label. */ }
            }
            return dateLabel(date);
        }
        function render() {
            text(nodes.historyMonthLabel, monthLabel(state.month));
            text(nodes.historyMonthTotal, state.loaded ? state.totalAccess.toLocaleString("id-ID") + " akses SIMRS pada bulan ini" : "Jumlah akses belum dimuat");
            text(nodes.historySelectedDate, (state.selectedDate ? formattedDate(state.selectedDate) : "Semua tanggal") +
                (state.loaded ? " · " + state.total.toLocaleString("id-ID") + " akses" : ""));
            text(nodes.simrsHistoryPage, "Halaman " + state.page + (state.loaded ? " · " + state.total.toLocaleString("id-ID") + " akses" : ""));
            if (nodes.historyMonthPicker) { nodes.historyMonthPicker.min = "2000-01"; nodes.historyMonthPicker.max = "2100-12"; }
            calendar.textContent = "";
            var heading = element("div", undefined, "calendar-weekdays"); heading.setAttribute("aria-hidden", "true");
            weekdays.forEach(function (day) { var label = element("span", day.slice(0, 3)); label.title = day; heading.appendChild(label); });
            calendar.appendChild(heading);
            var grid = element("div", undefined, "calendar-grid"); grid.setAttribute("role", "group"); grid.setAttribute("aria-label", "Riwayat akses SIMRS " + monthLabel(state.month));
            var weekday = new Date(Date.UTC(Number(state.month.slice(0, 4)), Number(state.month.slice(5, 7)) - 1, 1)).getUTCDay();
            var offset = (weekday + 6) % 7, size = monthSize(state.month), cells = Math.ceil((offset + size) / 7) * 7, today = jakartaDate(now);
            for (var index = 0; index < cells; index++) {
                var day = index - offset + 1;
                if (day < 1 || day > size) {
                    var blank = element("span", "", "calendar-day is-outside"); blank.setAttribute("aria-hidden", "true"); grid.appendChild(blank); continue;
                }
                var date = state.month + "-" + pad(day), total = state.dayCounts[date] || 0;
                var className = "calendar-day" + (date === today ? " is-today" : "") + (date === state.selectedDate ? " is-selected" : "") + (total > 0 ? " has-access" : "");
                var button = element("button", undefined, className); button.type = "button"; button.setAttribute("data-date", date); button.setAttribute("data-count", String(total));
                button.setAttribute("aria-pressed", date === state.selectedDate ? "true" : "false");
                if (date === today) button.setAttribute("aria-current", "date");
                button.setAttribute("aria-label", weekdays[index % 7] + ", " + formattedDate(date) + (state.loaded ? ", " + total.toLocaleString("id-ID") + " akses SIMRS" : ""));
                button.appendChild(element("span", String(day), "calendar-day-number"));
                if (total > 0) button.appendChild(element("span", total.toLocaleString("id-ID"), "calendar-day-count"));
                button.addEventListener("click", selectDay(date)); grid.appendChild(button);
            }
            calendar.appendChild(grid); renderControls();
        }
        function selectDay(date) {
            return function () {
                if (!state.opened || state.loading || state.destroyed || state.selectedDate === date) return;
                void load({ month:state.month, date:date, page:1 });
            };
        }
        function cancelRequest() {
            generation++;
            if (controller) { try { controller.abort(); } catch (error) { /* Generation checks also cancel stale work. */ } }
            controller = null; pending = null; pendingTarget = null;
        }
        function apply(data, target) {
            if (!data || !data.calendar || data.calendar.month !== target.month || !Array.isArray(data.calendar.days) || !Array.isArray(data.items) ||
                (data.selected_date !== undefined && data.selected_date !== target.date)) throw new Error("Data kalender riwayat belum dapat dibaca. Silakan muat ulang.");
            var days = Object.create(null);
            data.calendar.days.forEach(function (day) {
                if (!day || !validDate(day.date) || day.date.slice(0, 7) !== target.month) return;
                var value = count(day.count, null); if (value !== null) days[day.date] = value;
            });
            var sum = Object.keys(days).reduce(function (total, date) { return total + days[date]; }, 0);
            state.month = target.month; state.selectedDate = target.date; state.page = Math.max(1, count(data.page, target.page));
            state.total = count(data.total, data.items.length); state.hasMore = data.has_more === true || data.has_more === 1;
            state.totalAccess = count(data.calendar.total_access, sum); state.dayCounts = days; state.loaded = true;
            render();
            if (typeof options.onItems === "function") options.onItems(data.items, data);
            if (typeof options.onPage === "function") options.onPage(snapshot());
            if (typeof options.onSelectedDate === "function") options.onSelectedDate(state.selectedDate, snapshot());
        }
        function load(target) {
            if (!state.opened || state.destroyed) return Promise.resolve(false);
            if (!validMonth(target.month) || (target.date !== null && (!validDate(target.date) || target.date.slice(0, 7) !== target.month))) return Promise.resolve(false);
            cancelRequest(); var ticket = generation;
            controller = typeof AbortController === "function" ? new AbortController() : null;
            var signal = controller ? controller.signal : undefined;
            pendingTarget = { month:target.month, date:target.date, page:target.page }; busy(true); renderControls(); notice("");
            var path = "history?month=" + target.month + "&page=" + target.page + "&page_size=20" + (target.date ? "&date=" + target.date : "");
            pending = (async function () {
                try {
                    var data = await options.api(path, undefined, signal);
                    if (ticket !== generation || !state.opened || state.destroyed) return false;
                    apply(data, target); notice(""); return true;
                } catch (error) {
                    if (ticket !== generation || !state.opened || state.destroyed) return false;
                    if (!error || error.name !== "AbortError") notice(error && error.message ? error.message : "Riwayat akses SIMRS belum dapat dimuat. Silakan coba lagi.", "error");
                    return false;
                } finally {
                    if (ticket === generation && state.opened && !state.destroyed) { controller = null; pending = null; pendingTarget = null; busy(false); renderControls(); }
                }
            })();
            return pending;
        }
        function open() {
            if (state.destroyed) return Promise.resolve(false);
            if (state.opened) return pending || Promise.resolve(true);
            state.opened = true; return load({ month:state.month, date:state.selectedDate, page:state.page });
        }
        function reload() {
            var target = pendingTarget || { month:state.month, date:state.selectedDate, page:state.page };
            return load({ month:target.month, date:target.date, page:target.page });
        }
        function nextPage() { return !state.loading && state.hasMore ? load({ month:state.month, date:state.selectedDate, page:state.page + 1 }) : Promise.resolve(false); }
        function previousPage() { return !state.loading && state.page > 1 ? load({ month:state.month, date:state.selectedDate, page:state.page - 1 }) : Promise.resolve(false); }
        function close() { state.opened = false; cancelRequest(); busy(false); renderControls(); }
        function listen(node, event, handler) { if (node) { node.addEventListener(event, handler); listeners.push([node, event, handler]); } }
        function moveMonth(direction) {
            if (!state.opened || state.loading || state.destroyed) return;
            var month = adjacentMonth(state.month, direction); if (validMonth(month)) void load({ month:month, date:null, page:1 });
        }
        listen(nodes.historyPreviousMonth, "click", function () { moveMonth(-1); });
        listen(nodes.historyNextMonth, "click", function () { moveMonth(1); });
        listen(nodes.historyMonthPicker, "change", function () {
            if (!state.opened || state.loading || state.destroyed) return;
            var month = nodes.historyMonthPicker.value;
            if (!validMonth(month)) { nodes.historyMonthPicker.value = state.month; notice("Pilih bulan antara Januari 2000 dan Desember 2100.", "error"); return; }
            if (month !== state.month) void load({ month:month, date:null, page:1 });
        });
        listen(nodes.historyAllDates, "click", function () { if (state.selectedDate && !state.loading) void load({ month:state.month, date:null, page:1 }); });
        listen(nodes.previousSimrsHistory, "click", function () { void previousPage(); });
        listen(nodes.nextSimrsHistory, "click", function () { void nextPage(); });
        listen(nodes.refreshSimrsHistory, "click", function () { if (!state.loading) void reload(); });
        render();
        return { open:open, reload:reload, nextPage:nextPage, previousPage:previousPage, close:close,
            destroy:function () { close(); state.destroyed = true; listeners.forEach(function (entry) { entry[0].removeEventListener(entry[1], entry[2]); }); listeners = []; },
            getState:snapshot };
    }
    return { createCalendar:createCalendar, createHistoryCalendar:createCalendar };
});
