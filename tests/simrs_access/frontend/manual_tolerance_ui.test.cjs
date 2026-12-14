'use strict';
const test = require('node:test'), assert = require('node:assert/strict');
const helper = require('../../../assets/js/simrs_tolerance.js');
const value = overrides => ({ available: true, limit_days: 7, used_days: 5, remaining_days: 2, usage_percent: 71, period: '2026-10', today_used: false, manual_allowed: true, dates: [], ...overrides });
test('monthly assistance gives usage, named period and tolerance notification', () => {
    const result = helper.presentation(value());
    assert.equal(result.label, '5/7 hari · 71%'); assert.equal(result.periodLabel, 'Oktober 2026');
    assert.equal(result.percent, 71); assert.equal(result.remaining, 2); assert.equal(result.violations, 0); assert.match(result.detail, /Toleransi: 5 dari 7 hari/);
});
test('the seventh assistance day remains yellow and allowed', () => {
    const result = helper.presentation(value({ used_days: 7, remaining_days: 0, today_used: true, prospective_day_ordinal: 7 }));
    assert.equal(result.allowed, true); assert.equal(result.percent, 100); assert.equal(result.violations, 0); assert.match(result.detail, /tujuh tanggal pertama/);
});
test('a new eighth assistance date remains allowed with a violation notice', () => {
    const result = helper.presentation(value({ used_days: 7, remaining_days: 0, prospective_day_ordinal: 8 }));
    assert.equal(result.allowed, true); assert.match(result.detail, /hari ke-8.*pelanggaran \(merah\)/);
});
test('over-limit usage displays actual violation days without blocking login', () => {
    const result = helper.presentation(value({ used_days: 10, remaining_days: 0 }));
    assert.equal(result.label, '10/7 hari · 100%'); assert.equal(result.percent, 100); assert.equal(result.violations, 3); assert.equal(result.allowed, true);
    assert.match(result.detail, /Pelanggaran: 3 hari/); assert.match(result.detail, /tetap dapat digunakan/);
});
test('QR today is green and does not consume tolerance despite other manual logins', () => {
    const result = helper.presentation(value({ today_qr: true, today_used: false }));
    assert.match(result.detail, /hijau dan tidak mengurangi toleransi/); assert.equal(result.todayQr, true);
    assert.equal(helper.dayUsed({ session_count: 5, qr_session_count: 1, manual_session_count: 4 }), false);
    assert.equal(helper.dayUsed({ attendance_method_status: 'qr', manual_session_count: 4 }), false);
});
test('new month displays zero while preserving its named period', () => {
    const result = helper.presentation(value({ period: '2026-11', used_days: 0, remaining_days: 7 }));
    assert.equal(result.label, '0/7 hari · 0%'); assert.equal(result.periodLabel, 'November 2026'); assert.equal(result.violations, 0);
});
test('unknown or inconsistent service data never fabricates zero usage or approval', () => {
    for (const data of [undefined, null, {}, { available: false }, value({ used_days: null }), value({ remaining_days: null }), value({ manual_allowed: undefined }), value({ period: '2026-13' })]) {
        const result = helper.presentation(data); assert.equal(result.available, false); assert.equal(result.percent, null); assert.equal(result.allowed, null); assert.ok(!result.label.includes('0/7'));
    }
});
test('manual-only daily flags retain usage while QR-only and empty days do not', () => {
    assert.equal(helper.dayUsed({ session_count: 5, manual_session_count: 1 }), true);
    assert.equal(helper.dayUsed({ tolerance_used: true }), true);
    assert.equal(helper.dayUsed({ session_count: 5, manual_session_count: 0 }), false);
    assert.equal(helper.dayUsed(null), false);
});
