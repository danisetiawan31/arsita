'use strict';
const assert = require('node:assert/strict');
const test = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const helpers = require('../../../assets/js/doctor_attendance.js');
const script = fs.readFileSync(path.join(__dirname, '../../../assets/js/doctor_attendance.js'), 'utf8');
const view = fs.readFileSync(path.join(__dirname, '../../../application/views/admin/rekap_absensi_dokter.php'), 'utf8');
test('first login time uses WIB SQL value without browser timezone conversion', () => {
    assert.equal(helpers.clock('2026-10-25 07:15:00'), '07.15');
    assert.equal(helpers.timestamp('2026-10-25 07:15:00'), '25 Oktober 2026 · 07.15 WIB');
});
test('latest completed logout is displayed as departure', () => {
    assert.deepEqual(helpers.departure({ session_count: 5, departure_at: '2026-10-25 16:05:00', attendance_status: 'present' }), { label: '16.05', pending: false, value: '2026-10-25 16:05:00' });
});
test('active final session hides an earlier completed logout', () => {
    assert.deepEqual(helpers.departure({ session_count: 5, departure_at: '2026-10-25 10:00:00', has_active_session: true }), { label: 'Belum logout', pending: true, value: null });
});
test('active attendance status is respected even without diagnostic flag', () => {
    assert.equal(helpers.departure({ session_count: 1, attendance_status: 'active' }).label, 'Belum logout');
});
test('missing last logout never fabricates a departure', () => {
    assert.equal(helpers.departure({ session_count: 5, departure_at: null, attendance_status: 'unrecorded' }).label, 'Belum tercatat');
    assert.equal(helpers.departure({ session_count: 1, departure_at: null }).value, null);
});
test('earlier missing logout does not hide a valid final logout', () => {
    assert.equal(helpers.departure({ session_count: 5, has_unrecorded_logout: true, departure_at: '2026-10-25 16:05:00', attendance_status: 'present' }).label, '16.05');
});
test('no access has a dash and does not become absent', () => {
    assert.deepEqual(helpers.departure(null), { label: '—', pending: false, value: null });
    assert.equal(helpers.departure({ session_count: 0 }).label, '—');
    assert.ok(script.includes('Belum ada catatan'));
    assert.ok(view.includes('Tanggal tanpa login belum dinilai sebagai alpa.'));
});
test('overnight departure preserves actual next date', () => {
    assert.equal(helpers.departure({ session_count: 1, departure_at: '2026-10-26 01:05:00' }).value, '2026-10-26 01:05:00');
});
test('leap day and invalid calendar dates are checked', () => {
    assert.equal(helpers.validDate('2028-02-29'), true);
    for (const value of ['2026-02-29','2026-04-31','2026-13-01','2026-00-01','2026-01-00','2026-1-1','0001-01-01','2026-10-25<script>']) assert.equal(helpers.validDate(value), false, value);
});
test('month validation rejects overflow', () => {
    assert.equal(helpers.validMonth('2026-10'), true);
    assert.equal(helpers.monthLabel('2026-10'), 'Oktober 2026');
    for (const value of ['2026-13','2026-00','2026-1','2026-10-01','0001-01']) assert.equal(helpers.validMonth(value), false);
});
test('endpoint rejects different origin, credential URLs and unsafe schemes', () => {
    const base = 'https://arsita.test/absen_qr_dev/';
    assert.equal(helpers.endpoint('/admin/rekap_absensi_dokter/data', base).origin, 'https://arsita.test');
    for (const value of ['https://evil.test/data','http://arsita.test/data','javascript:alert(1)','data:text/html,hi','https://name:pass@arsita.test/data']) assert.equal(helpers.endpoint(value, base), null);
});
test('method labels handle QR, approval and password', () => {
    assert.deepEqual(helpers.method('qr'), ['QR ARSITA','fa-qrcode']);
    assert.deepEqual(helpers.method('manual'), ['Bantuan petugas','fa-user-check']);
    assert.deepEqual(helpers.method('password'), ['Username & password','fa-key']);
    assert.deepEqual(helpers.method('__proto__'), ['Belum tercatat','fa-circle-question']);
});
test('logout reasons use understandable SDM wording', () => {
    assert.equal(helpers.reason('pindah_pc'), 'Pindah perangkat');
    assert.equal(helpers.reason('logout_manual'), 'Logout dari SIMRS');
    assert.equal(helpers.reason('akses_diubah'), 'Pengaturan akses berubah');
    assert.equal(helpers.reason('new_reason'), 'new_reason');
});
test('day lookup accepts only own day records', () => {
    const days = Object.create({ '2026-10-24': { session_count: 5 } }); days['2026-10-25'] = { session_count: 1 };
    assert.equal(helpers.dayFor({ days }, '2026-10-24'), null);
    assert.equal(helpers.dayFor({ days }, '2026-10-25').session_count, 1);
});
test('counts are nonnegative finite integers', () => {
    for (const value of [undefined, null, '', -1, Infinity, 'NaN']) assert.equal(helpers.count(value), 0);
    assert.equal(helpers.count('5'), 5); assert.equal(helpers.count(5.9), 5);
});
test('rendering uses textContent and no raw HTML injection', () => {
    assert.ok(!/\.innerHTML\s*=|insertAdjacentHTML|document\.write\(/.test(script));
    assert.ok(script.includes('item.textContent = String(value)'));
    assert.ok(view.includes('JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT'));
});
test('all requests are same-origin read-only GET and no background refresh', () => {
    assert.ok(script.includes("method: 'GET'")); assert.ok(!/method:\s*['"](?:POST|PUT|PATCH|DELETE)['"]/.test(script));
    assert.ok(script.includes("credentials: 'same-origin'")); assert.ok(script.includes("redirect: 'error'"));
    assert.ok(!script.includes('setInterval('));
});
test('listing and detail have independent stale response and abort guards', () => {
    assert.ok(script.includes('++state.listSequence')); assert.ok(script.includes('++state.detailSequence'));
    assert.ok(script.includes('sequence !== state.listSequence')); assert.ok(script.includes('sequence !== state.detailSequence'));
    assert.ok(script.includes('15000')); assert.ok(script.includes("error.name !== 'AbortError'"));
});
test('modal closes on Escape and restores focus without background navigation', () => {
    assert.ok(script.includes("event.key === 'Escape'")); assert.ok(script.includes("event.key !== 'Tab'"));
    assert.ok(script.includes('state.detailOpener.focus()')); assert.ok(script.includes('node.inert = true'));
    assert.ok(view.includes('role="dialog" aria-modal="true"'));
});
test('view exposes separate daily and monthly routes and strips secrets', () => {
    assert.ok(view.includes("admin/rekap_absensi_dokter/harian")); assert.ok(view.includes("admin/rekap_absensi_dokter/bulanan"));
    for (const key of ['session_token_hash','browser_token_hash','nonce','pin_sha256']) assert.ok(!view.includes("'" + key + "'"));
});
test('Excel exports only applied report filters and never the current page', () => {
    assert.deepEqual(helpers.exportFilters({ date: '2026-10-25', q: 'dr. A & B', page: 2, per_page: 10, csrf: 'private' }, 'harian'), { mode: 'harian', q: 'dr. A & B', date_from: '2026-10-25', date_to: '2026-10-25' });
    assert.deepEqual(helpers.exportFilters({ month: '2026-10', date: '2026-10-25', q: '', page: 8 }, 'bulanan'), { mode: 'bulanan', q: '', month: '2026-10' });
});
test('Excel filename is generated locally without unsafe response filenames', () => {
    assert.equal(helpers.exportFilename({ mode: 'harian', date: '2026-10-25' }), 'Absensi_Dokter_harian_2026-10-25.xlsx');
    assert.equal(helpers.exportFilename({ mode: 'bulanan', month: '2026-10' }), 'Absensi_Dokter_bulanan_2026-10.xlsx');
    assert.ok(!helpers.exportFilename({ mode: 'harian', date: '../unsafe<script>2026-10-25' }).includes('/'));
});
test('both pages expose the Excel endpoint and accessible progress button', () => {
    assert.ok(view.includes("'export_url' => site_url('admin/rekap_absensi_dokter/export_excel')"));
    assert.ok(view.includes('id="exportButton"')); assert.ok(view.includes('fa-solid fa-file-excel'));
    assert.ok(script.includes("nodes.exportButton.setAttribute('aria-busy'"));
});
test('Excel validates response type and ZIP header before downloading', () => {
    assert.ok(script.includes("contentType !== 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'"));
    assert.ok(script.includes('signature[0] !== 80')); assert.ok(script.includes('signature[1] !== 75'));
    assert.ok(script.indexOf('response.status === 401', script.indexOf('async function exportExcel')) < script.indexOf('URL.createObjectURL(blob)'));
    assert.ok(script.includes('URL.revokeObjectURL(entry.url)'));
});
test('regular recap header, filter dimensions and two-row monthly heading are retained', () => {
    const css = fs.readFileSync(path.join(__dirname, '../../../assets/css/doctor_attendance.css'), 'utf8');
    assert.ok(view.includes('class="btn-dashboard"')); assert.ok(view.includes('class="btn-power"'));
    for (const token of ['min-height:125px','max-width:1240px','max-width:1160px','height:39px','background:#783515','width:68px!important']) assert.ok(css.includes(token), token);
    assert.ok(script.includes('monthHead.colSpan = days.length')); assert.ok(script.includes('doctorHead.rowSpan = 2'));
});

test('daily ranges preserve both inclusive dates in requests and exports', () => {
    assert.deepEqual(helpers.exportFilters({ date_from:'2026-10-01', date_to:'2026-10-26', date:'2026-10-01', page:5, q:'Dokter' },'harian'), { mode:'harian', q:'Dokter', date_from:'2026-10-01', date_to:'2026-10-26' });
    assert.equal(helpers.rangeLabel({date_from:'2026-10-01',date_to:'2026-10-26'}),'1 Oktober 2026 – 26 Oktober 2026');
    assert.equal(helpers.exportFilename({mode:'harian',date_from:'2026-10-01',date_to:'2026-10-26'}),'Absensi_Dokter_harian_2026-10-01_sd_2026-10-26.xlsx');
    assert.ok(view.includes('id="periodToInput"')); assert.ok(view.includes('Sampai tanggal'));
});
test('range checks reject reversed and oversized date spans without altering leap dates', () => {
    assert.equal(helpers.validRange({date_from:'2026-10-01',date_to:'2026-12-31'}),true);
    for(const range of [{date_from:'2026-10-02',date_to:'2026-10-01'},{date_from:'2026-10-01',date_to:'2027-01-01'},{date_from:'2026-02-29',date_to:'2026-03-01'}])assert.equal(helpers.validRange(range),false);
    assert.equal(helpers.validRange({date:'2028-02-29'}),true);
});
test('calendar marks prioritize the server QR classification even on mixed days', () => {
    assert.equal(helpers.attendanceMark({attendance_method_status:'qr',manual_session_count:3,assistance_day_number:8}).className,'qr');
    assert.equal(helpers.attendanceMark({attendance_method_status:'manual_within',assistance_day_number:7}).className,'manual-within');
    assert.match(helpers.attendanceMark({attendance_method_status:'manual_within',assistance_day_number:7}).label,/Toleransi · hari ke-7/);
    assert.equal(helpers.attendanceMark({attendance_method_status:'manual_over',assistance_day_number:8}).className,'manual-over');
    assert.match(helpers.attendanceMark({attendance_method_status:'manual_over',assistance_day_number:8}).label,/Pelanggaran · hari ke-8/);
    assert.equal(helpers.attendanceMark({attendance_method_status:'password'}).className,'direct');
    assert.equal(helpers.attendanceMark({session_count:1}).className,'unknown');
    assert.equal(helpers.attendanceMark({attendance_method_status:'__proto__'}).className,'unknown');
});
test('daily row dates are sorted, own properties only and bounded by applied filter', () => {
    const days=Object.create({'2026-10-23':{session_count:1}}); Object.assign(days,{'2026-10-24':{},'2026-10-25':{},'2026-10-26':{},'invalid':{}});
    assert.deepEqual(helpers.reportDates({days},{date_from:'2026-10-25',date_to:'2026-10-26'}),['2026-10-25','2026-10-26']);
    assert.deepEqual(helpers.reportDates({days:{}},{date:'2026-10-25'}),[]);
});
test('session errors redirect only to a safe same-origin login without granting menu access', () => {
    const origin='https://arsita.test/absen_qr_dev/',fallback=origin+'index.php/admin/login';
    assert.equal(helpers.authLoginTarget({code:'AUTH_REQUIRED',data:{login_url:'/login'}},fallback,origin).href,'https://arsita.test/login');
    assert.equal(helpers.authLoginTarget({code:'AUTH_CHANGED',data:{login_url:'https://evil.test/login'}},fallback,origin).href,fallback);
    assert.equal(helpers.authLoginTarget({code:'FORBIDDEN',data:{login_url:'javascript:alert(1)'}},fallback,origin).href,fallback);
    assert.equal(helpers.authLoginTarget({code:'CSRF_INVALID'},fallback,origin),null);
});
test('report legend states the three colors and no financial decision is presented', () => {
    for(const name of ['guide-qr','guide-tolerance','guide-violation'])assert.ok(view.includes(name));
    assert.ok(view.includes('Login tetap diizinkan')); assert.ok(view.includes('status menjadi hijau dan tidak mengurangi toleransi'));
    assert.ok(!/remunerasi|tidak dibayar|pemotongan/i.test(view));
});
