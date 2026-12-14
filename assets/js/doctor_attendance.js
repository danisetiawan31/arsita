(function () {
    'use strict';
    var months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    function text(value, fallback) { return value === null || value === undefined || value === '' ? (fallback || '') : String(value); }
    function count(value) { var n = Number(value); return Number.isFinite(n) && n >= 0 ? Math.floor(n) : 0; }
    function number(value) { return count(value).toLocaleString('id-ID'); }
    function validDate(value) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(text(value))) { return false; }
        var parts = value.split('-').map(Number), d = new Date(0); d.setUTCFullYear(parts[0], parts[1] - 1, parts[2]); d.setUTCHours(0, 0, 0, 0);
        return parts[0] >= 1000 && d.getUTCFullYear() === parts[0] && d.getUTCMonth() + 1 === parts[1] && d.getUTCDate() === parts[2];
    }
    function validMonth(value) { return /^\d{4}-(0[1-9]|1[0-2])$/.test(text(value)) && validDate(value + '-01'); }
    function dateLabel(value) {
        var match = text(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
        return match && validDate(match[0]) ? Number(match[3]) + ' ' + months[Number(match[2]) - 1] + ' ' + match[1] : text(value, 'Belum tercatat');
    }
    function monthLabel(value) { return validMonth(value) ? months[Number(value.slice(5, 7)) - 1] + ' ' + value.slice(0, 4) : text(value); }
    function clock(value) { var match = text(value).match(/^\d{4}-\d{2}-\d{2}[ T](\d{2}):(\d{2})(?::(\d{2}))?/); return match ? match[1] + '.' + match[2] : text(value, 'Belum tercatat'); }
    function timestamp(value) { return value ? dateLabel(value) + ' · ' + clock(value) + ' WIB' : 'Belum tercatat'; }
    function departure(day) {
        if (!day || !count(day.session_count)) { return { label: '—', pending: false, value: null }; }
        if (day.has_active_session || day.attendance_status === 'active') { return { label: 'Belum logout', pending: true, value: null }; }
        if (day.attendance_status === 'unrecorded' || !day.departure_at) { return { label: 'Belum tercatat', pending: true, value: null }; }
        return { label: clock(day.departure_at), pending: false, value: day.departure_at };
    }
    function method(value, showAssistance) { if (value === 'manual' && showAssistance === false) { return ['Login SIMRS', 'fa-right-to-bracket']; } var known = { qr: ['QR ARSITA', 'fa-qrcode'], manual: ['Bantuan petugas', 'fa-user-check'], password: ['Username & password', 'fa-key'] }; return Object.prototype.hasOwnProperty.call(known, value) ? known[value] : ['Belum tercatat', 'fa-circle-question']; }
    function reason(value) { var known = { logout_manual: 'Logout dari SIMRS', pindah_pc: 'Pindah perangkat', kedaluwarsa: 'Batas sesi berakhir', timeout: 'Batas tidak aktif', akses_diubah: 'Pengaturan akses berubah', expired: 'Batas sesi berakhir', session_expired: 'Batas sesi berakhir', idle_timeout: 'Batas tidak aktif', password_changed: 'Kredensial berubah', account_changed: 'Akun berubah' }; return Object.prototype.hasOwnProperty.call(known, value) ? known[value] : text(value); }
    function endpoint(value, origin) { try { var url = new URL(value, origin); return url.origin === new URL(origin).origin && !url.username && !url.password && /^https?:$/.test(url.protocol) ? url : null; } catch (error) { return null; } }
    function dayFor(row, date) { return row && row.days && Object.prototype.hasOwnProperty.call(row.days, date) && row.days[date] && typeof row.days[date] === 'object' ? row.days[date] : null; }
    function rangeValues(filters) { var f = filters || {}, from = text(f.date_from || f.date), to = text(f.date_to || from); return { date_from: from, date_to: to }; }
    function rangeLabel(filters) { var range = rangeValues(filters); return dateLabel(range.date_from) + (range.date_to !== range.date_from ? ' – ' + dateLabel(range.date_to) : ''); }
    function validRange(filters) { var range = rangeValues(filters); return validDate(range.date_from) && validDate(range.date_to) && range.date_from <= range.date_to && (Date.parse(range.date_to + 'T00:00:00Z') - Date.parse(range.date_from + 'T00:00:00Z')) / 86400000 < 92; }
    function attendanceMark(day, showAssistance) {
        var status = day && day.attendance_method_status, ordinal = count(day && day.assistance_day_number);
        if (showAssistance === false && (status === 'manual_within' || status === 'manual_over')) { return { status: 'manual', className: 'historical', label: 'Login SIMRS', icon: 'fa-check', ordinal: 0 }; }
        var known = { qr: ['qr', 'QR ARSITA', 'fa-check'], manual_within: ['manual-within', 'Toleransi', 'fa-check'], manual_over: ['manual-over', 'Pelanggaran', 'fa-check'], password: ['direct', 'Login langsung', 'fa-key'] };
        var mark = Object.prototype.hasOwnProperty.call(known, status) ? known[status] : ['unknown', 'Metode belum tercatat', 'fa-question'];
        return { status: status || 'unknown', className: mark[0], label: mark[1] + (ordinal && /^manual_/.test(status) ? ' · hari ke-' + ordinal : ''), icon: mark[2], ordinal: ordinal };
    }
    function reportDates(row, filters) { var range = rangeValues(filters); return Object.keys(row && row.days || {}).filter(function (date) { return validDate(date) && date >= range.date_from && date <= range.date_to; }).sort(); }
    function authLoginTarget(payload, fallback, origin) {
        var code = payload && payload.code;
        if (code && ['AUTH_REQUIRED','AUTH_CHANGED','FORBIDDEN'].indexOf(code) < 0) { return null; }
        return endpoint(payload && payload.data && payload.data.login_url || payload && payload.login_url || fallback, origin) || endpoint(fallback, origin);
    }
    function exportFilters(filters, selectedMode) { var result = { mode: selectedMode === 'bulanan' ? 'bulanan' : 'harian', q: text(filters && filters.q) }; if (result.mode === 'bulanan') { result.month = text(filters && filters.month); } else { Object.assign(result, rangeValues(filters)); } return result; }
    function exportFilename(filters) { var selectedMode = filters.mode === 'bulanan' ? 'bulanan' : 'harian', range = rangeValues(filters), period = selectedMode === 'bulanan' ? text(filters.month) : range.date_from + (range.date_to !== range.date_from ? '_sd_' + range.date_to : ''); return 'Absensi_Dokter_' + selectedMode + '_' + period.replace(/[^0-9_a-z-]/g, '') + '.xlsx'; }
    var helpers = { text: text, count: count, validDate: validDate, validMonth: validMonth, dateLabel: dateLabel, monthLabel: monthLabel, clock: clock, timestamp: timestamp, departure: departure, method: method, reason: reason, endpoint: endpoint, dayFor: dayFor, exportFilters: exportFilters, exportFilename: exportFilename, rangeValues: rangeValues, rangeLabel: rangeLabel, validRange: validRange, attendanceMark: attendanceMark, reportDates: reportDates, authLoginTarget: authLoginTarget };
    if (typeof module === 'object' && module.exports) { module.exports = helpers; }
    if (typeof document === 'undefined') { return; }
    var configNode = document.getElementById('doctor-attendance-config'); if (!configNode) { return; }
    var config; try { config = JSON.parse(configNode.textContent); } catch (error) { return; }
    var mode = config.mode === 'bulanan' ? 'bulanan' : 'harian', showAssistance = config.show_assistance === true, nodes = {}, state = { data: config.initial || {}, listSequence: 0, detailSequence: 0, exportSequence: 0, listController: null, detailController: null, exportController: null, busy: false, detailBusy: false, exportBusy: false, filters: null, lastAttempt: null, exportAttempt: null, detailQuery: null, detailData: null, detailOpener: null, background: [], downloads: [] };
    ['summaryPresent','summaryDays','summarySessions','summaryUnfinished','setupNotice','setupMessage','errorNotice','errorMessage','retryButton','filterForm','periodInput','periodToInput','searchQuery','perPage','resetButton','exportButton','exportIcon','exportLabel','exportNotice','exportNoticeIcon','exportMessage','exportRetry','resultHeading','periodLabel','lastUpdated','refreshButton','loadingState','resultRegion','attendanceHead','attendanceRows','pageInfo','pageNumber','previousPage','nextPage','detailOverlay','detailDialog','detailClose','detailDone','detailTitle','detailDate','detailError','detailErrorMessage','detailRetry','detailLoading','detailRecap','detailRows','detailPageInfo','detailPageNumber','detailPrevious','detailNext'].forEach(function (id) { nodes[id] = document.getElementById(id); });
    var listEndpoint = endpoint(config.data_url, location.href), detailEndpoint = endpoint(config.detail_url, location.href), exportEndpoint = endpoint(config.export_url, location.href);
    function element(tag, className, value) { var item = document.createElement(tag); if (className) { item.className = className; } if (value !== undefined) { item.textContent = String(value); } return item; }
    function icon(name) { var item = element('i', 'fa-solid ' + name); item.setAttribute('aria-hidden', 'true'); return item; }
    function sub(parent, value) { if (value) { parent.appendChild(element('div', 'subtext', value)); } }
    function cell(label, className) { var item = element('td', className); item.setAttribute('data-label', label); return item; }
    function badge(label, className, iconName) { var item = element('span', 'badge ' + (className || '')); if (iconName) { item.appendChild(icon(iconName)); } item.appendChild(element('span', '', label)); return item; }
    function usesTolerance(day) { return window.SimrsTolerance ? window.SimrsTolerance.dayUsed(day) : false; }
    function toleranceCell(value) {
        var td = cell('Penggunaan bantuan login', 'tolerance-column'), info = window.SimrsTolerance ? window.SimrsTolerance.presentation(value) : { available: false, label: 'Informasi toleransi belum tersedia' };
        td.appendChild(element('strong', 'tolerance-total', info.label));
        if (info.available) {
            sub(td, info.periodLabel); sub(td, 'Toleransi ' + Math.min(7, info.used) + ' hari · Pelanggaran ' + info.violations + ' hari'); td.classList.add(info.violations ? 'over-limit' : 'within-limit');
            var progress = element('progress', 'tolerance-progress'); progress.max = 100; progress.value = info.percent; progress.setAttribute('aria-label', 'Penggunaan toleransi ' + info.percent + '%'); td.appendChild(progress);
        }
        return td;
    }
    function setError(message) { nodes.errorMessage.textContent = message; nodes.errorNotice.hidden = !message; }
    function setDetailError(message) { nodes.detailErrorMessage.textContent = message; nodes.detailError.hidden = !message; }
    function filtersFrom(data) {
        var f = data.filters || {}, today = text(data.server_time).slice(0, 10);
        return { mode: mode, date: text(f.date_from || f.date, today), date_from: text(f.date_from || f.date, today), date_to: text(f.date_to || f.date_from || f.date, today), month: text(f.month, today.slice(0, 7)), q: text(f.q), page: Math.max(1, count(f.page || (data.pagination || {}).page || 1)), per_page: [10, 20, 50].indexOf(Number(f.per_page || (data.pagination || {}).per_page)) >= 0 ? Number(f.per_page || data.pagination.per_page) : 20 };
    }
    function queryFilters(values) { var result = { mode: mode, q: values.q, page: values.page, per_page: values.per_page }; if (mode === 'bulanan') { result.month = values.month; } else { Object.assign(result, rangeValues(values)); } return result; }
    function collect(page) { var result = { mode: mode, q: nodes.searchQuery.value.trim(), page: Math.max(1, count(page || 1)), per_page: Number(nodes.perPage.value) || 20 }; if (mode === 'bulanan') { result.month = nodes.periodInput.value; } else { result.date_from = nodes.periodInput.value; result.date_to = nodes.periodToInput.value; } return result; }
    function fillFilters(data) { var f = filtersFrom(data); nodes.periodInput.value = f[mode === 'bulanan' ? 'month' : 'date_from']; if (nodes.periodToInput) { nodes.periodToInput.value = f.date_to; } nodes.searchQuery.value = f.q; nodes.perPage.value = String(f.per_page); state.filters = queryFilters(f); }
    function setBusy(value) { state.busy = value; nodes.loadingState.hidden = !value; nodes.refreshButton.disabled = value; nodes.retryButton.disabled = value; nodes.resultRegion.setAttribute('aria-busy', value ? 'true' : 'false'); setExportBusy(state.exportBusy); renderPagination(); }
    function setExportBusy(value) { state.exportBusy = value; nodes.exportButton.disabled = value || state.busy || !state.data.ready; nodes.exportRetry.disabled = value || state.busy; nodes.exportButton.setAttribute('aria-busy', value ? 'true' : 'false'); nodes.exportIcon.className = value ? 'fa-solid fa-spinner fa-spin' : 'fa-solid fa-file-excel'; nodes.exportLabel.textContent = value ? 'Menyiapkan Excel…' : 'Export Excel'; }
    function setExportNotice(message, error) { nodes.exportMessage.textContent = message; nodes.exportNotice.hidden = !message; nodes.exportNotice.classList.toggle('error', !!error); nodes.exportNotice.setAttribute('role', error ? 'alert' : 'status'); nodes.exportNoticeIcon.className = error ? 'fa-solid fa-triangle-exclamation' : 'fa-solid fa-circle-check'; nodes.exportRetry.hidden = !error; }
    function setDetailBusy(value) { state.detailBusy = value; nodes.detailLoading.hidden = !value; nodes.detailRetry.disabled = value; nodes.detailRows.setAttribute('aria-busy', value ? 'true' : 'false'); renderDetailPagination(); }
    function paginationText(p, noun) { var page = Math.max(1, count(p.page || 1)), per = Math.max(1, count(p.per_page || 20)), total = count(p.total); return total ? number((page - 1) * per + 1) + '–' + number(Math.min(page * per, total)) + ' dari ' + number(total) + ' ' + noun : '0 ' + noun; }
    function renderPagination() { var p = state.data.pagination || {}; nodes.pageInfo.textContent = paginationText(p, 'dokter'); nodes.pageNumber.textContent = 'Halaman ' + Math.max(1, count(p.page || 1)); nodes.previousPage.disabled = state.busy || !p.has_previous; nodes.nextPage.disabled = state.busy || !p.has_next; }
    function renderDetailPagination() { var p = (state.detailData || {}).pagination || {}; nodes.detailPageInfo.textContent = paginationText(p, 'sesi'); nodes.detailPageNumber.textContent = 'Halaman ' + Math.max(1, count(p.page || 1)); nodes.detailPrevious.disabled = state.detailBusy || !p.has_previous; nodes.detailNext.disabled = state.detailBusy || !p.has_next; }
    function detailButton(row, day, date, label, className) {
        var button = element('button', className || 'btn', label); button.type = 'button'; button.setAttribute('aria-label', 'Rincian absensi ' + text(row.nama_dokter, 'dokter') + ', ' + dateLabel(date));
        button.addEventListener('click', function () { openDetail(row, day, date, button); }); return button;
    }
    function timeCell(label, value, pending, date) { var td = cell(label), content = element('div'), time = element('span', 'time-text' + (pending ? ' pending' : ''), value); content.appendChild(time); if (date && validDate(date.slice(0, 10))) { sub(content, dateLabel(date)); } td.appendChild(content); return td; }
    function renderDaily(data) {
        var header = element('tr'); ['No.', 'Nama dokter', 'Tanggal', 'Status akses', 'Jam masuk', 'Jam pulang', 'Jumlah login', 'Rincian'].forEach(function (label) { var th = element('th', '', label); th.setAttribute('scope', 'col'); header.appendChild(th); }); nodes.attendanceHead.appendChild(header);
        var filters = data.filters || {}, range = rangeValues(filters), page = data.pagination || {}, start = (Math.max(1, count(page.page || 1)) - 1) * Math.max(1, count(page.per_page || 20));
        (data.rows || []).forEach(function (row, index) {
            var dates = reportDates(row, filters); if (!dates.length) { dates = [null]; }
            dates.forEach(function (date, dayIndex) {
                var day = date ? dayFor(row, date) : null, has = day && count(day.session_count) > 0, tr = element('tr', dayIndex ? 'doctor-continuation' : 'doctor-start'), no = cell('No.', 'number-cell'); no.textContent = dayIndex ? '' : String(start + index + 1); tr.appendChild(no);
                var doctor = cell('Dokter'); doctor.appendChild(element('div', 'doctor-name', text(row.nama_dokter, 'Nama belum tercatat')));
                if (!dayIndex) { sub(doctor, 'QR ' + number(row.qr_days) + (showAssistance ? ' · Toleransi ' + number(row.tolerance_days) + ' · Pelanggaran ' + number(row.violation_days) : '')); } tr.appendChild(doctor);
                var dateCell = cell('Tanggal', 'attendance-date'); dateCell.textContent = date ? dateLabel(date) : rangeLabel(filters); tr.appendChild(dateCell);
                var mark = attendanceMark(day, showAssistance), present = cell('Status akses'); present.appendChild(has ? badge(mark.label, 'access-' + mark.className, mark.icon) : element('span', 'subtext', 'Belum ada catatan')); tr.appendChild(present);
                tr.appendChild(timeCell('Jam masuk', has ? clock(day.first_login_at) : '—', false));
                var ending = departure(day), outDate = ending.value && ending.value.slice(0, 10) !== date ? ending.value : null; tr.appendChild(timeCell('Jam pulang', ending.label, ending.pending, outDate));
                var amount = cell('Jumlah login'); amount.appendChild(element('span', '', has ? number(day.session_count) + ' kali' : '—')); tr.appendChild(amount);
                var detail = cell('Rincian'); if (has) { var button = detailButton(row, day, date, 'Lihat riwayat'); button.insertBefore(icon('fa-clock-rotate-left'), button.firstChild); detail.appendChild(button); } else { detail.textContent = '—'; } tr.appendChild(detail); nodes.attendanceRows.appendChild(tr);
            });
        });
    }
    function renderMonthly(data) {
        var header = element('tr'), dateHeader = element('tr'), noHead = element('th', 'number-cell', 'No.'), doctorHead = element('th', 'doctor-column', 'Nama dokter'); noHead.rowSpan = 2; noHead.setAttribute('scope', 'col'); header.appendChild(noHead); doctorHead.rowSpan = 2; doctorHead.setAttribute('scope', 'col'); header.appendChild(doctorHead);
        var days = (Array.isArray(data.days) ? data.days : []).filter(function (d) { return d && validDate(text(d.date)); });
        if (days.length) { var monthHead = element('th', 'month-group', monthLabel(text((data.filters || {}).month))); monthHead.colSpan = days.length; monthHead.setAttribute('scope', 'colgroup'); header.appendChild(monthHead); }
        days.forEach(function (day) { var weekday = new Date(day.date + 'T00:00:00Z').getUTCDay(), th = element('th', 'day-head date-cell' + (weekday === 0 ? ' sunday' : (weekday === 6 ? ' saturday' : '')), text(day.day, Number(day.date.slice(8, 10)))); th.setAttribute('scope', 'col'); th.setAttribute('title', dateLabel(day.date)); th.appendChild(element('span', '', ['Min','Sen','Sel','Rab','Kam','Jum','Sab'][weekday])); dateHeader.appendChild(th); });
        var total = element('th', 'total-column', 'Hadir (hari)'); total.rowSpan = 2; total.setAttribute('scope', 'col'); header.appendChild(total); if (showAssistance) { var toleranceHead = element('th', 'tolerance-column', 'Bantuan login bulan ini'); toleranceHead.rowSpan = 2; toleranceHead.setAttribute('scope', 'col'); header.appendChild(toleranceHead); } nodes.attendanceHead.appendChild(header); nodes.attendanceHead.appendChild(dateHeader);
        var pagination = data.pagination || {}, start = (Math.max(1, count(pagination.page || 1)) - 1) * Math.max(1, count(pagination.per_page || 20));
        (data.rows || []).forEach(function (row, index) {
            var tr = element('tr'), no = cell('No.', 'number-cell'); no.textContent = String(start + index + 1); tr.appendChild(no); var doctor = cell('Dokter', 'doctor-column'); doctor.appendChild(element('div', 'doctor-name', text(row.nama_dokter, 'Nama belum tercatat'))); tr.appendChild(doctor);
            sub(doctor, 'QR ' + number(row.qr_days) + (showAssistance ? ' · Toleransi ' + number(row.tolerance_days) + ' · Pelanggaran ' + number(row.violation_days) : ''));
            days.forEach(function (entry) {
                var weekday = new Date(entry.date + 'T00:00:00Z').getUTCDay(), day = dayFor(row, entry.date), td = cell(dateLabel(entry.date), 'date-cell' + (weekday === 0 ? ' sunday' : (weekday === 6 ? ' saturday' : '')));
                if (day && count(day.session_count)) {
                    var out = departure(day), mark = attendanceMark(day, showAssistance), button = detailButton(row, day, entry.date, undefined, 'day-button access-' + mark.className + (out.pending ? ' pending' : ''));
                    button.appendChild(icon(mark.icon)); if (/^manual_/.test(mark.status) && mark.ordinal) { button.appendChild(element('span', 'day-ordinal', String(mark.ordinal))); }
                    button.title = dateLabel(entry.date) + ' · ' + mark.label + ' · Masuk ' + clock(day.first_login_at) + ' · Pulang ' + out.label + ' · ' + number(day.session_count) + ' login';
                    button.setAttribute('aria-label', text(row.nama_dokter, 'Dokter') + ', ' + button.title + '. Lihat riwayat.'); td.appendChild(button);
                } else { var dash = element('span', entry.is_future ? 'future-day' : 'no-access', '—'); dash.title = dateLabel(entry.date) + ' · Tidak ada login'; dash.setAttribute('aria-label', dash.title); td.appendChild(dash); }
                tr.appendChild(td);
            });
            var totalCell = cell('Hari hadir', 'total-column'); totalCell.textContent = number(row.attendance_days); tr.appendChild(totalCell); if (showAssistance) { tr.appendChild(toleranceCell(row.tolerance)); } nodes.attendanceRows.appendChild(tr);
        });
    }
    function render(data, updateFilters) {
        state.data = data; if (updateFilters) { fillFilters(data); }
        var s = data.summary || {}; [['summaryPresent','present_doctors'],['summaryDays','attendance_days'],['summarySessions','total_sessions'],['summaryUnfinished','unfinished_days']].forEach(function (entry) { nodes[entry[0]].textContent = data.ready ? number(s[entry[1]]) : '—'; });
        nodes.setupNotice.hidden = !!data.ready && data.roster_available !== false; nodes.setupMessage.textContent = !data.ready ? text(data.setup_message, 'Rekap absensi belum tersedia. Silakan hubungi IT.') : 'Daftar dokter aktif belum dapat dimuat. Rekap menampilkan dokter yang memiliki catatan akses pada periode ini.';
        var filters = filtersFrom(data); nodes.resultHeading.textContent = mode === 'bulanan' ? 'Data Rekap Absensi Dokter Bulanan' : 'Data Rekap Absensi Dokter Harian'; nodes.periodLabel.textContent = mode === 'bulanan' ? monthLabel(filters.month) : rangeLabel(filters); nodes.lastUpdated.textContent = data.server_time ? 'Diperbarui ' + timestamp(data.server_time) : '';
        nodes.attendanceHead.textContent = ''; nodes.attendanceRows.textContent = ''; if (mode === 'bulanan') { renderMonthly(data); } else { renderDaily(data); }
        if (!Array.isArray(data.rows) || !data.rows.length) { var tr = element('tr'), td = cell('', 'empty'); td.colSpan = mode === 'bulanan' ? (data.days || []).length + (showAssistance ? 4 : 3) : 8; td.appendChild(icon('fa-calendar-check')); td.appendChild(element('div', '', data.ready ? 'Belum ada dokter yang sesuai dengan filter.' : 'Rekap absensi belum tersedia.')); tr.appendChild(td); nodes.attendanceRows.appendChild(tr); }
        renderPagination(); setExportBusy(state.exportBusy);
    }
    function validate(values) { return mode === 'bulanan' ? (validMonth(values.month) ? '' : 'Pilih bulan absensi yang valid.') : (validRange(values) ? '' : 'Pilih tanggal awal dan akhir yang valid, berurutan, maksimal 92 hari.'); }
    function redirectAuthentication(payload) {
        var fallback = config.login_url || (listEndpoint && listEndpoint.href.replace(/\/rekap_absensi_dokter\/data(?:[?#].*)?$/, '/login'));
        var target = authLoginTarget(payload, fallback, location.href);
        if (target) { window.location.replace(target.href); return true; }
        return false;
    }
    async function request(url, values, controller, isCurrent) {
        if (!url) { throw Error('Alamat rekap tidak valid. Muat ulang halaman.'); }
        var target = new URL(url.href); Object.keys(values).forEach(function (key) { target.searchParams.set(key, String(values[key])); });
        var response = await fetch(target.href, { method: 'GET', credentials: 'same-origin', cache: 'no-store', redirect: 'error', headers: { Accept: 'application/json' }, signal: controller.signal });
        if (!isCurrent()) { return null; }
        var payload; try { payload = await response.json(); } catch (error) { if (response.status === 401 || response.status === 403) { redirectAuthentication(null); } throw Error('Respons server belum dapat dibaca. Silakan coba lagi.'); }
        if (response.status === 401 || response.status === 403) { redirectAuthentication(payload); throw Error('Sesi berakhir. Mengarahkan ke halaman login…'); }
        if (!isCurrent()) { return null; }
        if (!response.ok || !payload || payload.status !== true || !payload.data || typeof payload.data !== 'object') { throw Error(text(payload && payload.message, 'Data belum dapat dimuat. Silakan coba lagi.')); }
        if (payload.data.ready !== true) { throw Error(text(payload.data.setup_message, 'Data absensi belum tersedia. Silakan hubungi IT.')); }
        return payload.data;
    }
    async function reload(values) {
        values = values || state.filters || collect(1); var invalid = validate(values); if (invalid) { setError(invalid); return; }
        state.lastAttempt = Object.assign({}, values); var sequence = ++state.listSequence; if (state.listController) { state.listController.abort(); } var controller = state.listController = new AbortController(), timedOut = false;
        var timeout = setTimeout(function () { timedOut = true; controller.abort(); }, 15000); setBusy(true); setError('');
        try { var data = await request(listEndpoint, values, controller, function () { return sequence === state.listSequence; }); if (!data || sequence !== state.listSequence) { return; } if (data.mode && data.mode !== mode) { throw Error('Periode rekap berubah. Silakan muat ulang halaman.'); } render(data, true); }
        catch (error) { if (sequence !== state.listSequence) { return; } if (timedOut) { setError('Waktu memuat rekap habis. Silakan coba lagi.'); } else if (error.name !== 'AbortError') { setError(error instanceof TypeError ? 'Koneksi terputus. Data sebelumnya tetap ditampilkan. Silakan coba lagi.' : text(error.message, 'Rekap belum dapat dimuat.')); } }
        finally { clearTimeout(timeout); if (sequence === state.listSequence) { state.listController = null; setBusy(false); } }
    }
    function revokeDownload(entry) { clearTimeout(entry.timer); URL.revokeObjectURL(entry.url); state.downloads = state.downloads.filter(function (item) { return item !== entry; }); }
    async function exportExcel(values) {
        if (!state.data.ready || state.exportBusy || state.busy) { return; }
        var filters = exportFilters(values || state.filters || {}, mode), invalid = validate(filters); if (invalid) { setExportNotice(invalid, true); return; }
        if (!exportEndpoint) { setExportNotice('Alamat export belum valid. Silakan muat ulang halaman.', true); return; }
        state.exportAttempt = Object.assign({}, filters); var sequence = ++state.exportSequence; if (state.exportController) { state.exportController.abort(); } var controller = state.exportController = new AbortController(), timedOut = false;
        var timeout = setTimeout(function () { timedOut = true; controller.abort(); }, 60000); setExportBusy(true); setExportNotice('Menyiapkan file Excel untuk semua dokter sesuai filter…', false);
        try {
            var target = new URL(exportEndpoint.href); Object.keys(filters).forEach(function (key) { target.searchParams.set(key, String(filters[key])); });
            var response = await fetch(target.href, { method: 'GET', credentials: 'same-origin', cache: 'no-store', redirect: 'error', headers: { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json' }, signal: controller.signal });
            if (sequence !== state.exportSequence) { return; } if (controller.signal.aborted) { throw new DOMException('Aborted', 'AbortError'); }
            if (response.status === 401 || response.status === 403) { var authPayload = null; try { authPayload = await response.json(); } catch (ignored) {} redirectAuthentication(authPayload); throw Error('Sesi berakhir. Mengarahkan ke halaman login…'); }
            var contentType = text(response.headers.get('Content-Type')).split(';')[0].trim().toLowerCase();
            if (!response.ok || contentType !== 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') {
                var message = 'File Excel belum dapat dibuat. Silakan coba lagi.';
                if (contentType === 'application/json') { var payload = await response.json(); message = text(payload && payload.message, message); }
                throw Error(message);
            }
            var blob = await response.blob(); if (sequence !== state.exportSequence) { return; } if (controller.signal.aborted) { throw new DOMException('Aborted', 'AbortError'); }
            var signature = new Uint8Array(await blob.slice(0, 4).arrayBuffer());
            if (blob.size < 4 || signature[0] !== 80 || signature[1] !== 75 || signature[2] !== 3 || signature[3] !== 4) { throw Error('File Excel dari server belum valid. Silakan coba lagi.'); }
            if (sequence !== state.exportSequence) { return; } if (controller.signal.aborted) { throw new DOMException('Aborted', 'AbortError'); }
            var entry = { url: URL.createObjectURL(blob), timer: null }, link = element('a'); state.downloads.push(entry); link.href = entry.url; link.download = exportFilename(filters); link.hidden = true; document.body.appendChild(link);
            try { link.click(); } finally { link.remove(); entry.timer = setTimeout(function () { revokeDownload(entry); }, 60000); }
            setExportNotice('File Excel siap diunduh. Seluruh dokter sesuai filter disertakan.', false);
        } catch (error) {
            if (sequence !== state.exportSequence) { return; }
            if (timedOut) { setExportNotice('Waktu menyiapkan Excel habis. Silakan coba lagi.', true); } else if (error.name !== 'AbortError') { setExportNotice(error instanceof TypeError ? 'Koneksi terputus saat menyiapkan Excel. Silakan coba lagi.' : text(error.message, 'File Excel belum dapat dibuat.'), true); }
        } finally { clearTimeout(timeout); if (sequence === state.exportSequence) { state.exportController = null; setExportBusy(false); } }
    }
    function recapItem(label, value, pending, fullDate) { var item = element('div', 'recap-item'); item.appendChild(element('span', '', label)); item.appendChild(element('strong', pending ? 'pending' : '', value)); if (fullDate) { sub(item, fullDate); } return item; }
    function renderRecap(day, date) { nodes.detailRecap.textContent = ''; var out = departure(day); nodes.detailRecap.appendChild(recapItem('Jam masuk', day && count(day.session_count) ? clock(day.first_login_at) : '—', false)); nodes.detailRecap.appendChild(recapItem('Jam pulang', out.label, out.pending, out.value && out.value.slice(0, 10) !== date ? dateLabel(out.value) : '')); nodes.detailRecap.appendChild(recapItem('Jumlah login', number(day && day.session_count) + ' kali', false)); }
    function sessionField(label, value) { var item = element('div', 'session-field'); item.appendChild(element('span', '', label)); item.appendChild(element('strong', '', text(value, '—'))); return item; }
    function renderDetail(data) {
        state.detailData = data; nodes.detailTitle.textContent = text(data.nama_dokter, 'Riwayat dokter'); nodes.detailDate.textContent = dateLabel(data.date); renderRecap(data.attendance, data.date); nodes.detailRows.textContent = '';
        var rows = Array.isArray(data.rows) ? data.rows : [], p = data.pagination || {}, start = (Math.max(1, count(p.page || 1)) - 1) * Math.max(1, count(p.per_page || 20));
        rows.forEach(function (row, index) {
            var card = element('article', 'session-card'), heading = element('div', 'session-heading'), title = element('div', 'session-title', 'Login ' + (start + index + 1) + ' · ' + text(row.nama_modul, 'Modul belum tercatat')); sub(title, row.nama_unit ? 'Poli / unit: ' + row.nama_unit + (row.nama_ruang ? ' · Ruang: ' + row.nama_ruang : '') : (row.nama_ruang ? 'Ruang: ' + row.nama_ruang : '')); heading.appendChild(title);
            var entry = method(row.login_method, showAssistance); heading.appendChild(badge(entry[0], '', entry[1])); card.appendChild(heading); var body = element('div', 'session-body');
            body.appendChild(sessionField('Waktu login', timestamp(row.logged_in_at))); var logout = sessionField('Waktu logout', row.logout_at ? timestamp(row.logout_at) : ((row.effective_status || row.status) === 'active' ? 'Belum logout' : 'Belum tercatat')); if (row.logout_reason) { sub(logout, reason(row.logout_reason)); } body.appendChild(logout);
            var account = sessionField('Akun SIMRS', text(row.nama_user, 'Belum tercatat')); if (showAssistance && row.login_method === 'manual' && row.decided_by_name) { sub(account, 'Disetujui petugas: ' + row.decided_by_name); } body.appendChild(account);
            if (showAssistance && row.login_method === 'manual') { if (row.reason) { body.appendChild(sessionField('Alasan bantuan login', row.reason)); } if (row.decision_note) { body.appendChild(sessionField('Catatan petugas', row.decision_note)); } }
            var device = sessionField('Perangkat / IP', text(row.client_ip, 'Belum tercatat')); if (row.client_user_agent) { var detail = element('details', 'device-detail'); detail.appendChild(element('summary', '', 'Detail perangkat')); detail.appendChild(element('p', '', text(row.client_user_agent))); device.appendChild(detail); } body.appendChild(device); card.appendChild(body); nodes.detailRows.appendChild(card);
        });
        if (!rows.length) { var empty = element('div', 'empty'); empty.appendChild(icon('fa-clock-rotate-left')); empty.appendChild(element('div', '', 'Tidak ada login SIMRS pada tanggal ini.')); nodes.detailRows.appendChild(empty); }
        renderDetailPagination();
    }
    async function loadDetail(page) {
        if (!state.detailQuery || nodes.detailOverlay.hidden) { return; } var query = Object.assign({}, state.detailQuery, { page: Math.max(1, count(page || 1)), per_page: 20 }); state.detailQuery = query;
        var sequence = ++state.detailSequence; if (state.detailController) { state.detailController.abort(); } var controller = state.detailController = new AbortController(), timedOut = false;
        var timeout = setTimeout(function () { timedOut = true; controller.abort(); }, 15000); setDetailBusy(true); setDetailError('');
        try { var data = await request(detailEndpoint, query, controller, function () { return sequence === state.detailSequence && !nodes.detailOverlay.hidden; }); if (!data || sequence !== state.detailSequence || nodes.detailOverlay.hidden) { return; } if (text(data.pegawai_id_simrs) !== query.pegawai_id_simrs || data.date !== query.date) { throw Error('Rincian dokter berubah. Tutup dan buka kembali rincian absensi.'); } renderDetail(data); }
        catch (error) { if (sequence !== state.detailSequence || nodes.detailOverlay.hidden) { return; } if (timedOut) { setDetailError('Waktu memuat rincian habis. Silakan coba lagi.'); } else if (error.name !== 'AbortError') { setDetailError(error instanceof TypeError ? 'Koneksi terputus. Silakan coba lagi.' : text(error.message, 'Rincian belum dapat dimuat.')); } }
        finally { clearTimeout(timeout); if (sequence === state.detailSequence) { state.detailController = null; setDetailBusy(false); } }
    }
    function openDetail(row, day, date, opener) {
        var id = text(row.pegawai_id_simrs); if (!/^[1-9]\d*$/.test(id) || !validDate(date)) { setError('Identitas dokter atau tanggal belum valid. Silakan perbarui rekap.'); return; }
        state.detailOpener = opener; state.detailQuery = { pegawai_id_simrs: id, date: date, page: 1, per_page: 20 }; state.detailData = null; nodes.detailTitle.textContent = text(row.nama_dokter, 'Riwayat dokter'); nodes.detailDate.textContent = dateLabel(date); nodes.detailRows.textContent = ''; renderRecap(day, date); setDetailError(''); renderDetailPagination();
        nodes.detailOverlay.hidden = false; document.body.classList.add('modal-open'); nodes.detailClose.focus();
        state.background = Array.prototype.map.call(document.querySelectorAll('body > header, body > main'), function (node) { var previous = { node: node, inert: node.inert, aria: node.getAttribute('aria-hidden') }; node.inert = true; node.setAttribute('aria-hidden', 'true'); return previous; });
        loadDetail(1);
    }
    function closeDetail() {
        if (nodes.detailOverlay.hidden) { return; } ++state.detailSequence; if (state.detailController) { state.detailController.abort(); state.detailController = null; } nodes.detailOverlay.hidden = true; document.body.classList.remove('modal-open');
        state.background.forEach(function (entry) { entry.node.inert = entry.inert; if (entry.aria === null) { entry.node.removeAttribute('aria-hidden'); } else { entry.node.setAttribute('aria-hidden', entry.aria); } }); state.background = []; state.detailQuery = null; state.detailBusy = false;
        if (state.detailOpener && state.detailOpener.isConnected) { state.detailOpener.focus(); } else { nodes.refreshButton.focus(); } state.detailOpener = null;
    }
    document.addEventListener('keydown', function (event) {
        if (nodes.detailOverlay.hidden) { return; } if (event.key === 'Escape') { event.preventDefault(); closeDetail(); return; } if (event.key !== 'Tab') { return; }
        var focusable = Array.prototype.filter.call(nodes.detailDialog.querySelectorAll('button:not(:disabled),a[href],input:not(:disabled),select:not(:disabled),summary,[tabindex="0"]'), function (node) { return node.getClientRects().length > 0 && !node.closest('[hidden]'); }), first = focusable[0], last = focusable[focusable.length - 1];
        if (!first) { event.preventDefault(); nodes.detailDialog.focus(); } else if (event.shiftKey && (document.activeElement === first || !nodes.detailDialog.contains(document.activeElement))) { event.preventDefault(); last.focus(); } else if (!event.shiftKey && (document.activeElement === last || !nodes.detailDialog.contains(document.activeElement))) { event.preventDefault(); first.focus(); }
    });
    nodes.detailClose.addEventListener('click', closeDetail); nodes.detailDone.addEventListener('click', closeDetail); nodes.detailOverlay.addEventListener('click', function (event) { if (event.target === nodes.detailOverlay) { closeDetail(); } });
    nodes.resultRegion.addEventListener('focusin', function (event) {
        if (mode !== 'bulanan' || !event.target.matches('.day-button')) { return; } var button = event.target;
        window.requestAnimationFrame(function () {
            if (!button.isConnected || document.activeElement !== button) { return; }
            var region = nodes.resultRegion.getBoundingClientRect(), doctor = nodes.resultRegion.querySelector('.doctor-column'), bounds = button.getBoundingClientRect(), left = region.left + (doctor ? doctor.getBoundingClientRect().width : 0) + 6, right = region.right - 6;
            if (bounds.left < left) { nodes.resultRegion.scrollLeft -= left - bounds.left; } else if (bounds.right > right) { nodes.resultRegion.scrollLeft += bounds.right - right; }
        });
    });
    nodes.detailRetry.addEventListener('click', function () { loadDetail((state.detailQuery || {}).page || 1); }); nodes.detailPrevious.addEventListener('click', function () { loadDetail(Math.max(1, count(((state.detailData || {}).pagination || {}).page || 1) - 1)); }); nodes.detailNext.addEventListener('click', function () { loadDetail(count(((state.detailData || {}).pagination || {}).page || 1) + 1); });
    nodes.filterForm.addEventListener('submit', function (event) { event.preventDefault(); if (nodes.filterForm.reportValidity()) { reload(collect(1)); } }); nodes.refreshButton.addEventListener('click', function () { reload(state.filters || collect(1)); }); nodes.retryButton.addEventListener('click', function () { reload(state.lastAttempt || state.filters || collect(1)); });
    nodes.exportButton.addEventListener('click', function () { exportExcel(state.filters); }); nodes.exportRetry.addEventListener('click', function () { exportExcel(state.exportAttempt || state.filters); });
    nodes.previousPage.addEventListener('click', function () { reload(Object.assign({}, state.filters, { page: Math.max(1, count((state.data.pagination || {}).page || 1) - 1) })); }); nodes.nextPage.addEventListener('click', function () { reload(Object.assign({}, state.filters, { page: count((state.data.pagination || {}).page || 1) + 1 })); });
    nodes.resetButton.addEventListener('click', function () { var today = text(state.data.server_time).slice(0, 10) || text(config.initial && config.initial.server_time).slice(0, 10); nodes.periodInput.value = mode === 'bulanan' ? today.slice(0, 7) : today; if (nodes.periodToInput) { nodes.periodToInput.value = today; } nodes.searchQuery.value = ''; nodes.perPage.value = '20'; reload(collect(1)); });
    function stopRequests() { ++state.listSequence; ++state.detailSequence; ++state.exportSequence; if (state.listController) { state.listController.abort(); state.listController = null; } if (state.detailController) { state.detailController.abort(); state.detailController = null; } if (state.exportController) { state.exportController.abort(); state.exportController = null; } if (state.exportBusy) { setExportNotice('', false); } state.downloads.slice().forEach(revokeDownload); setBusy(false); setDetailBusy(false); setExportBusy(false); }
    window.addEventListener('pagehide', stopRequests);
    window.addEventListener('pageshow', function (event) { if (event.persisted) { stopRequests(); } });
    render(state.data, true);
}());
