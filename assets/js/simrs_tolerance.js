(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) { module.exports = api; }
    else { root.SimrsTolerance = api; }
}(typeof window === 'undefined' ? globalThis : window, function () {
    'use strict';
    var months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    function presentation(value) {
        var unknown = { available: false, label: 'Informasi toleransi belum tersedia', periodLabel: '', detail: 'Muat ulang untuk memeriksa penggunaan toleransi.', percent: null, allowed: null };
        if (!value || value.available !== true || !/^\d{4}-(0[1-9]|1[0-2])$/.test(String(value.period || '')) || Number(value.period.slice(0, 4)) < 1000) { return unknown; }
        var used = value.used_days, limit = value.limit_days, remaining = value.remaining_days;
        if (!Number.isInteger(used) || used < 0 || limit !== 7 || !Number.isInteger(remaining) || remaining !== Math.max(0, limit - used) || typeof value.today_used !== 'boolean' || typeof value.manual_allowed !== 'boolean') { return unknown; }
        var percent = Math.min(100, Math.round(used / limit * 100)), allowed = value.manual_allowed, violations = Math.max(0, used - limit);
        var ordinal = value.today_qr === true ? null : (Number.isInteger(value.prospective_day_ordinal) && value.prospective_day_ordinal > 0 ? value.prospective_day_ordinal : (value.today_used ? Math.max(1, used) : used + 1));
        var detail = value.today_qr === true ? 'Hari ini sudah tercatat melalui QR ARSITA: hijau dan tidak mengurangi toleransi.' :
            (violations ? 'Pelanggaran: ' + violations + ' hari bulan ini. Bantuan login tetap dapat digunakan; hari bantuan setelah hari ke-7 ditandai merah.' :
            (ordinal > limit ? 'Bantuan login tetap dapat digunakan. Tanggal bantuan berikutnya menjadi hari ke-' + ordinal + ' dan dicatat sebagai pelanggaran (merah).' :
            'Toleransi: ' + used + ' dari 7 hari. Bantuan login pada tujuh tanggal pertama ditandai kuning.'));
        if (value.today_qr === true && violations) { detail += ' Total pelanggaran bulan ini: ' + violations + ' hari.'; }
        detail += ' Login berulang pada tanggal yang sama dihitung satu hari. Bila ada login QR pada tanggal itu, status menjadi hijau. Perhitungan dimulai lagi setiap bulan.';
        return { available: true, label: used + '/' + limit + ' hari · ' + percent + '%', periodLabel: months[Number(value.period.slice(5, 7)) - 1] + ' ' + value.period.slice(0, 4), detail: detail, percent: percent, allowed: allowed, used: used, remaining: remaining, violations: violations, nextOrdinal: ordinal, todayUsed: value.today_used, todayQr: value.today_qr === true };
    }
    function dayUsed(day) { return Boolean(day && day.attendance_method_status !== 'qr' && !(Number(day.qr_session_count) > 0) && (day.tolerance_used === true || Number(day.manual_session_count) > 0)); }
    return { presentation: presentation, dayUsed: dayUsed };
}));
