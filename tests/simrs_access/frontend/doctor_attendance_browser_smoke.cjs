'use strict';
// Actual protected PHP view; all report requests return synthetic data. No login, approval or employee writes.
const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path');
const clone = value => JSON.parse(JSON.stringify(value));
function fixtures() {
    const date = '2026-10-25', first = { date, first_login_at: date + ' 07:15:00', last_logout_at: date + ' 16:05:00', departure_at: date + ' 16:05:00', session_count: 5, manual_session_count: 1, tolerance_used: true, attendance_status: 'present', has_active_session: false, has_unrecorded_logout: true };
    const active = { date, first_login_at: date + ' 08:05:00', last_logout_at: date + ' 10:00:00', departure_at: null, session_count: 1, attendance_status: 'active', has_active_session: true, has_unrecorded_logout: false };
    const rows = [{ pegawai_id_simrs: '91', nama_dokter: 'dr. Fixture <img src=x onerror=alert(1)>', attendance_days: 1, total_sessions: 5, days: { [date]: first }, session_token_hash: 'SECRET_SHOULD_NOT_RENDER' }, { pegawai_id_simrs: '92', nama_dokter: 'dr. Fixture Sesi Aktif', attendance_days: 1, total_sessions: 1, days: { [date]: active } }, { pegawai_id_simrs: '93', nama_dokter: 'dr. Fixture Belum Ada Catatan', attendance_days: 0, total_sessions: 0, days: {} }];
    rows[0].tolerance = { available: true, limit_days: 7, used_days: 5, remaining_days: 2, usage_percent: 71, period: '2026-10', today_used: true, manual_allowed: true, dates: [date] };
    rows[1].tolerance = { available: true, limit_days: 7, used_days: 0, remaining_days: 7, usage_percent: 0, period: '2026-10', today_used: false, manual_allowed: true, dates: [] };
    rows[2].tolerance = { available: false };
    const pagination = { page: 1, per_page: 20, total: 21, total_pages: 2, has_previous: false, has_next: true };
    const daily = { ready: true, setup_message: '', roster_available: true, mode: 'harian', filters: { date, q: '', page: 1, per_page: 20 }, summary: { total_doctors: 21, present_doctors: 2, attendance_days: 2, total_sessions: 6, unfinished_days: 1 }, rows, pagination, server_time: date + ' 16:10:00', days: [{ date, day: 25, weekday: 0, is_future: false }] };
    const monthly = clone(daily); monthly.mode = 'bulanan'; monthly.filters = { month: '2026-10', q: '', page: 1, per_page: 20 }; monthly.days = Array.from({ length: 31 }, (_, index) => { const date = '2026-10-' + String(index + 1).padStart(2, '0'); return { date, day: index + 1, weekday: new Date(date + 'T00:00:00Z').getUTCDay(), is_future: index + 1 > 25 }; });
    const detail = { ready: true, setup_message: '', pegawai_id_simrs: '91', nama_dokter: rows[0].nama_dokter, date, attendance: first, pagination, rows: [
        { id: '1', nama_user: 'fixture_klinik', nama_modul: 'Klinik', nama_unit: 'Poli Penyakit Dalam', nama_ruang: '', login_method: 'qr', client_ip: '192.0.2.11', client_user_agent: 'Fixture Browser <script>alert(1)</script>', logged_in_at: date + ' 07:15:00', logout_at: date + ' 09:00:00', logout_reason: 'pindah_pc', effective_status: 'closed' },
        { id: '2', nama_user: 'fixture_ranap', nama_modul: 'Rawat Inap', nama_unit: 'Anggrek', nama_ruang: 'Ruang 1', login_method: 'manual', decided_by_name: 'Admin SDM Fixture', reason: 'HP tertinggal di rumah', decision_note: 'Identitas diperiksa langsung', client_ip: '192.0.2.12', logged_in_at: date + ' 09:10:00', logout_at: date + ' 12:00:00', logout_reason: 'logout_manual', effective_status: 'closed' },
        { id: '3', nama_user: 'fixture_operasi', nama_modul: 'Kamar Operasi', login_method: 'password', client_ip: '192.0.2.13', logged_in_at: date + ' 13:00:00', logout_at: date + ' 16:05:00', logout_reason: 'logout_manual', effective_status: 'closed' }
    ] };
    return { daily, monthly, detail };
}
module.exports = { fixtures };
function installBrowserMocks(fixture) {
    window.__attendanceFixture = fixture; window.__attendanceCalls = []; window.__attendanceFail = false; window.__attendanceHold = false; window.__attendancePending = []; window.__attendanceExportMode = 'success'; window.__attendanceExportPending = []; window.__attendanceDownloads = [];
    const anchorClick = HTMLAnchorElement.prototype.click;
    HTMLAnchorElement.prototype.click = function () { if (this.download) { window.__attendanceDownloads.push({ filename: this.download, href: this.href }); return; } return anchorClick.call(this); };
    window.fetch = async function (url, options) {
        const method = options && options.method || 'GET'; window.__attendanceCalls.push({ method, url: String(url) }); if (method !== 'GET') throw Error('Unexpected write'); if (window.__attendanceFail) throw TypeError('Offline synthetic fixture');
        const u = new URL(url, location.href);
        if (u.pathname.endsWith('/export_excel')) {
            const mode = window.__attendanceExportMode, mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
            if (mode === 'auth') return new Response(JSON.stringify({ status: false, message: 'Session ended fixture' }), { status: 401, headers: { 'Content-Type': 'application/json' } });
            if (mode === 'unavailable') return new Response(JSON.stringify({ status: false, message: 'Export fixture belum tersedia.' }), { status: 503, headers: { 'Content-Type': 'application/json' } });
            if (mode === 'html') return new Response('<html>Not an Excel file</html>', { status: 200, headers: { 'Content-Type': 'text/html' } });
            if (mode === 'invalid') return new Response('Not a ZIP workbook', { status: 200, headers: { 'Content-Type': mime } });
            const response = new Response(new Uint8Array([80, 75, 3, 4, 0, 0, 0, 0]), { status: 200, headers: { 'Content-Type': mime } });
            if (mode === 'hold') return await new Promise(resolve => window.__attendanceExportPending.push(() => resolve(response)));
            return response;
        }
        const isDetail = u.pathname.endsWith('/detail'), data = JSON.parse(JSON.stringify(isDetail ? window.__attendanceFixture.detail : (u.searchParams.get('mode') === 'bulanan' ? window.__attendanceFixture.monthly : window.__attendanceFixture.daily))), page = Number(u.searchParams.get('page') || 1);
        if (!isDetail) data.filters = Object.assign({}, data.filters, Object.fromEntries(u.searchParams), { page });
        data.pagination = Object.assign({}, data.pagination, { page, has_previous: page > 1, has_next: page === 1 });
        if (page > 1) data.rows = [Object.assign({}, data.rows[0], isDetail ? { nama_modul: 'Modul Halaman Dua Fixture' } : { nama_dokter: 'Dokter Halaman Dua Fixture' })];
        const response = new Response(JSON.stringify({ status: true, data }), { status: 200, headers: { 'Content-Type': 'application/json' } });
        if (window.__attendanceHold) return await new Promise(resolve => window.__attendancePending.push(() => resolve(response)));
        return response;
    };
}
async function run() {
    const context = JSON.parse(process.env.DOCTOR_ATTENDANCE_SMOKE_PROBE || '{}'), fallback = fixtures();
    assert.ok(context.url_daily && context.url_monthly && context.guard, 'Protected synthetic daily/monthly PHP templates required');
    const fixture = { daily: context.daily || fallback.daily, monthly: context.monthly || fallback.monthly, detail: context.detail || fallback.detail };
    const port = Number(process.argv[2] || 19338), pause = ms => new Promise(resolve => setTimeout(resolve, ms));
    let target;
    for (let i = 0; i < 50; i++) { try { target = await (await fetch('http://127.0.0.1:' + port + '/json/new?about:blank', { method: 'PUT' })).json(); break; } catch (error) { if (i === 49) throw error; await pause(200); } }
    const ws = new WebSocket(target.webSocketDebuggerUrl); await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });
    let serial = 0; const pending = new Map(), exceptions = [];
    ws.onmessage = event => { const message = JSON.parse(event.data); if (message.id) { const p = pending.get(message.id); if (p) { pending.delete(message.id); message.error ? p.reject(message.error) : p.resolve(message.result); } } else if (message.method === 'Runtime.exceptionThrown') { exceptions.push(message.params.exceptionDetails.text); } };
    function send(method, params = {}) { const id = ++serial; return new Promise((resolve, reject) => { pending.set(id, { resolve, reject }); ws.send(JSON.stringify({ id, method, params })); }); }
    async function evaluate(expression) { const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }); if (result.exceptionDetails) { throw Error(JSON.stringify(result.exceptionDetails)); } return result.result.value; }
    async function until(expression) { for (let i = 0; i < 100; i++) { if (await evaluate(expression)) { return; } await pause(100); } throw Error('Browser condition timed out: ' + expression); }
    async function screenshot(filename) { const result = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }); fs.writeFileSync(path.join(__dirname, filename), Buffer.from(result.data, 'base64')); }
    let requestCount = 0, stage = 'start';
    try {
        await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable');
        await send('Network.setExtraHTTPHeaders', { headers: { 'X-Simrs-Probe': context.guard } });
        await send('Page.addScriptToEvaluateOnNewDocument', { source: '(' + installBrowserMocks.toString() + ')(' + JSON.stringify(fixture) + ');' });
        await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1050, deviceScaleFactor: 1, mobile: false });
        await send('Page.navigate', { url: context.url_daily });
        await until("document.readyState==='complete' && document.getElementById('attendanceRows') && document.getElementById('attendanceRows').children.length>0"); await evaluate('document.fonts.ready');
        assert.equal(await evaluate("document.fonts.check('900 14px \"Font Awesome 6 Free\"')"), true);
        assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true);
        assert.equal(await evaluate('window.__attendanceCalls.length'), 0);
        assert.equal(await evaluate("document.getElementById('summaryDays').textContent"), String(fixture.daily.summary.attendance_days));
        let body = await evaluate('document.body.textContent');
        for (const expected of ['07.15','16.05','5 kali','Belum logout','Belum ada catatan','Dengan toleransi SDM']) assert.ok(body.includes(expected), expected);
        assert.ok(!body.includes('SECRET_SHOULD_NOT_RENDER'));
        assert.equal(await evaluate("document.querySelectorAll('#attendanceRows img,#attendanceRows script').length"), 0);
        await screenshot('doctor-attendance-daily-desktop.png');
        await evaluate("document.querySelector('#attendanceRows button').click()");
        await until("document.getElementById('detailRows').children.length>0 && document.getElementById('detailLoading').hidden");
        assert.equal(await evaluate("document.activeElement.id"), 'detailClose');
        assert.equal(await evaluate("document.querySelector('main').inert"), true);
        body = await evaluate("document.getElementById('detailDialog').textContent");
        for (const expected of ['QR ARSITA','Persetujuan SDM','Username & password','Admin SDM Fixture','Pindah perangkat','Poli Penyakit Dalam','192.0.2.11','HP tertinggal di rumah','Identitas diperiksa langsung']) assert.ok(body.includes(expected), expected);
        assert.equal(await evaluate("document.querySelectorAll('#detailRows script,#detailRows img').length"), 0);
        await evaluate("document.querySelector('#detailRows details summary').click()"); assert.equal(await evaluate("document.querySelector('#detailRows details').open"), true);
        await evaluate("document.getElementById('detailNext').click()"); await until("document.getElementById('detailPageNumber').textContent==='Halaman 2'");
        assert.match(await evaluate("document.getElementById('detailRows').textContent"), /Modul Halaman Dua Fixture/);
        await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape' });
        assert.equal(await evaluate("document.getElementById('detailOverlay').hidden"), true);
        assert.equal(await evaluate("document.activeElement===document.querySelector('#attendanceRows button')"), true);
        assert.equal(await evaluate("document.querySelector('main').inert"), false);
        await evaluate("document.getElementById('searchQuery').value='Dokter & Fixture';document.getElementById('filterForm').requestSubmit()");
        await until("document.getElementById('loadingState').hidden");
        let calls = await evaluate('window.__attendanceCalls'); assert.equal(new URL(calls.at(-1).url).searchParams.get('q'), 'Dokter & Fixture');
        stage = 'daily Excel download';
        await evaluate("document.getElementById('searchQuery').value='Unapplied input';document.getElementById('exportButton').click()");
        await until("window.__attendanceDownloads.length===1 && document.getElementById('exportButton').getAttribute('aria-busy')==='false'");
        calls = await evaluate('window.__attendanceCalls'); const exportQuery = new URL(calls.at(-1).url).searchParams;
        assert.equal(exportQuery.get('q'), 'Dokter & Fixture'); assert.equal(exportQuery.get('date'), fixture.daily.filters.date); assert.equal(exportQuery.get('mode'), 'harian'); assert.equal(exportQuery.has('page'), false); assert.equal(exportQuery.has('per_page'), false);
        assert.match(await evaluate('window.__attendanceDownloads[0].filename'), /^Absensi_Dokter_harian_\d{4}-\d{2}-\d{2}\.xlsx$/);
        await evaluate("window.__attendanceExportMode='hold';document.getElementById('exportButton').click()"); await until('window.__attendanceExportPending.length===1');
        assert.equal(await evaluate("document.getElementById('exportButton').disabled"), true); assert.match(await evaluate("document.getElementById('exportLabel').textContent"), /Menyiapkan/);
        await evaluate('window.__attendanceExportPending.shift()()'); await until('window.__attendanceDownloads.length===2');
        await evaluate("window.__attendanceExportMode='auth';document.getElementById('exportButton').click()"); await until("document.getElementById('exportNotice').classList.contains('error')");
        assert.match(await evaluate("document.getElementById('exportMessage').textContent"), /Sesi admin berakhir/); assert.equal(await evaluate('window.__attendanceDownloads.length'), 2);
        for (const exportMode of ['unavailable', 'html', 'invalid']) {
            await evaluate("window.__attendanceExportMode='" + exportMode + "';document.getElementById('exportRetry').click()"); await until("document.getElementById('exportButton').getAttribute('aria-busy')==='false'");
            assert.equal(await evaluate("document.getElementById('exportNotice').classList.contains('error')"), true); assert.equal(await evaluate('window.__attendanceDownloads.length'), 2);
        }
        await evaluate("window.__attendanceExportMode='success';document.getElementById('exportRetry').click()"); await until('window.__attendanceDownloads.length===3');
        assert.equal(await evaluate("document.getElementById('exportNotice').classList.contains('error')"), false);
        // A report download abandoned by navigation must not appear after restoring the page.
        await evaluate("window.__attendanceExportMode='hold';document.getElementById('exportButton').click()"); await until('window.__attendanceExportPending.length===1');
        await evaluate('window.dispatchEvent(new PageTransitionEvent("pagehide"));window.dispatchEvent(new PageTransitionEvent("pageshow",{persisted:true}));window.__attendanceExportPending.shift()()'); await pause(100);
        assert.equal(await evaluate('window.__attendanceDownloads.length'), 3); assert.equal(await evaluate("document.getElementById('exportButton').disabled"), false); assert.equal(await evaluate("document.getElementById('exportNotice').hidden"), true);
        await evaluate("window.__attendanceExportMode='success'");
        await evaluate("document.getElementById('nextPage').click()"); await until("document.getElementById('pageNumber').textContent==='Halaman 2'");
        await evaluate("window.__attendanceFail=true;document.getElementById('refreshButton').click()"); await until("!document.getElementById('errorNotice').hidden");
        assert.match(await evaluate("document.getElementById('attendanceRows').textContent"), /Dokter Halaman Dua Fixture/);
        await evaluate("window.__attendanceFail=false;document.getElementById('retryButton').click()"); await until("document.getElementById('errorNotice').hidden && document.getElementById('loadingState').hidden");
        await evaluate("document.getElementById('resetButton').click()"); await until("document.getElementById('pageNumber').textContent==='Halaman 1'");
        // Reverse two concurrent responses: only the newest chosen filter may render.
        await evaluate("window.__attendanceHold=true;document.getElementById('searchQuery').value='Old filter';document.getElementById('filterForm').requestSubmit();document.getElementById('searchQuery').value='Newest filter';document.getElementById('filterForm').requestSubmit()");
        await until('window.__attendancePending.length===2'); await evaluate('window.__attendancePending[1]()'); await until("document.getElementById('loadingState').hidden"); await evaluate('window.__attendancePending[0]()'); await pause(100);
        assert.equal(await evaluate("document.getElementById('searchQuery').value"), 'Newest filter');
        await evaluate('window.__attendanceHold=false;window.dispatchEvent(new PageTransitionEvent("pagehide"));window.dispatchEvent(new PageTransitionEvent("pageshow",{persisted:true}))');
        assert.equal(await evaluate("document.getElementById('refreshButton').disabled"), false);
        requestCount += (await evaluate('window.__attendanceCalls')).length;
        await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
        await evaluate("document.getElementById('resetButton').click()"); await until("document.getElementById('loadingState').hidden");
        assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true);
        assert.equal(await evaluate("getComputedStyle(document.querySelector('#attendanceRows tr')).display"), 'table-row');
        assert.equal(await evaluate("document.getElementById('resultRegion').scrollWidth>document.getElementById('resultRegion').clientWidth"), true);
        await evaluate("document.querySelector('.results-panel').scrollIntoView({block:'start'})"); await screenshot('doctor-attendance-daily-mobile.png');
        await evaluate("document.querySelector('#attendanceRows button').click()"); await until("document.getElementById('detailRows').children.length>0");
        assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true); await screenshot('doctor-attendance-detail-mobile.png');
        await evaluate("document.getElementById('detailDone').click()");
        await send('Page.navigate', { url: context.url_monthly }); await until("document.readyState==='complete' && document.querySelector('.monthly-table') && document.getElementById('attendanceRows').children.length>0");
        assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true);
        assert.equal(await evaluate("document.getElementById('resultRegion').scrollWidth>document.getElementById('resultRegion').clientWidth"), true);
        assert.equal(await evaluate("getComputedStyle(document.querySelector('.doctor-column')).position"), 'sticky');
        assert.equal(await evaluate("document.querySelector('#attendanceHead tr').children.length"), 5);
        assert.equal(await evaluate("document.querySelectorAll('#attendanceRows .sdm-marker').length"), 1);
        assert.ok((await evaluate("document.querySelector('#attendanceRows .tolerance-column').textContent")).includes('5/7 hari · 71%'));
        assert.equal(await evaluate("document.querySelector('#attendanceHead tr:last-child').children.length"), fixture.monthly.days.length);
        assert.equal(await evaluate("getComputedStyle(document.querySelector('#attendanceHead .day-head')).width"), '68px');
        assert.equal(await evaluate('window.__attendanceCalls.length'), 0);
        await evaluate("document.getElementById('periodInput').value='2026-11';document.getElementById('exportButton').click()"); await until('window.__attendanceDownloads.length===1');
        const monthlyQuery = new URL((await evaluate('window.__attendanceCalls')).at(-1).url).searchParams;
        assert.equal(monthlyQuery.get('mode'), 'bulanan'); assert.equal(monthlyQuery.get('month'), fixture.monthly.filters.month); assert.equal(monthlyQuery.has('page'), false); assert.equal(monthlyQuery.has('date'), false);
        assert.match(await evaluate('window.__attendanceDownloads[0].filename'), /^Absensi_Dokter_bulanan_\d{4}-\d{2}\.xlsx$/);
        await evaluate("document.getElementById('periodInput').value=window.__attendanceFixture.monthly.filters.month;document.getElementById('exportNotice').hidden=true");
        const aria = await evaluate("document.querySelector('#attendanceRows button').getAttribute('aria-label')"); assert.match(aria, /Lihat riwayat/);
        await evaluate("document.querySelector('.results-panel').scrollIntoView({block:'start'});document.querySelector('#attendanceRows button').focus();document.querySelector('#attendanceRows button').scrollIntoView({block:'nearest',inline:'center'})"); await screenshot('doctor-attendance-monthly-mobile.png');
        await until("(()=>{const b=document.querySelector('#attendanceRows button').getBoundingClientRect(),r=document.getElementById('resultRegion').getBoundingClientRect(),d=document.querySelector('.doctor-column').getBoundingClientRect();return b.left>=r.left+d.width && b.right<=r.right})()");
        await screenshot('doctor-attendance-monthly-mobile.png');
        stage = 'monthly keyboard activation';
        // CDP must include Enter's text to synthesize its native keypress/default button activation.
        await evaluate("document.querySelector('#attendanceRows button').focus()"); await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13, nativeVirtualKeyCode: 13, text: '\r', unmodifiedText: '\r' }); await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13, nativeVirtualKeyCode: 13 });
        await until("!document.getElementById('detailOverlay').hidden && document.getElementById('detailRows').children.length>0");
        await evaluate("document.getElementById('detailDone').focus()"); await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
        assert.equal(await evaluate('document.activeElement.id'), 'detailClose');
        await evaluate("document.getElementById('detailClose').click()");
        requestCount += (await evaluate('window.__attendanceCalls')).length;
        await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1050, deviceScaleFactor: 1, mobile: false }); await evaluate("window.scrollTo(0,0);document.getElementById('resultRegion').scrollLeft=0"); await screenshot('doctor-attendance-monthly-desktop.png');
        assert.deepEqual(exceptions, []);
        console.log(JSON.stringify({ passed: true, actual_php_template: true, daily: true, monthly: true, detail: true, regular_recap_style: true, mobile_table_scroll: true, monthly_sticky_scroll: true, local_fontawesome: true, keyboard_focus: true, filters: true, pagination: true, network_error_preserves_data: true, reverse_response_guard: true, bfcache_restore: true, daily_excel: true, monthly_excel: true, export_applied_filters_all_pages: true, export_progress: true, export_auth_503_invalid_file_no_download: true, export_navigation_abort: true, synthetic_read_only_gets: requestCount, actual_employee_writes: false, real_download_file_writes: false, console_exceptions: exceptions.length }));
    } catch (error) {
        try { await screenshot('doctor-attendance-browser-failure.png'); console.error(JSON.stringify({stage,diagnostics:await evaluate("({ready:document.readyState,focused:document.hasFocus(),visibility:document.visibilityState,active:{tag:document.activeElement&&document.activeElement.tagName,id:document.activeElement&&document.activeElement.id,disabled:document.activeElement&&document.activeElement.disabled},button:(()=>{const b=document.querySelector('#attendanceRows button');return b?{tag:b.tagName,type:b.type,disabled:b.disabled,label:b.getAttribute('aria-label'),rect:b.getBoundingClientRect().toJSON(),focused:document.activeElement===b}:null})(),overlayHidden:document.getElementById('detailOverlay')&&document.getElementById('detailOverlay').hidden,detailError:document.getElementById('detailErrorMessage')&&document.getElementById('detailErrorMessage').textContent,listError:document.getElementById('errorMessage')&&document.getElementById('errorMessage').textContent,calls:window.__attendanceCalls})") })); } catch (diagnosticError) { console.error('Synthetic browser diagnostics unavailable: ' + diagnosticError.message); }
        throw error;
    } finally { try { await send('Page.close'); } catch (error) {} ws.close(); }
}
if (require.main === module) run().catch(error => { console.error(error); process.exitCode = 1; });
