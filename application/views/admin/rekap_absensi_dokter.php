<?php
defined('BASEPATH') or exit('No direct script access allowed');
$escape = function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$mode = isset($mode) && $mode === 'bulanan' ? 'bulanan' : 'harian';
$title = 'Absensi Dokter ' . ($mode === 'bulanan' ? 'Bulanan' : 'Harian');
// UI only: preserve historical assistance data and backend calculations.
$show_assistance = false;
$only = function ($source, $fields) { $result = array(); foreach ($fields as $field) { $result[$field] = isset($source[$field]) ? $source[$field] : null; } return $result; };
$source = isset($initial) && is_array($initial) ? $initial : array();
$page_data = $only($source, array('ready', 'setup_message', 'server_time', 'roster_available'));
$page_data['mode'] = $mode;
$page_data['summary'] = $only(isset($source['summary']) ? $source['summary'] : array(), array('total_doctors', 'present_doctors', 'attendance_days', 'total_sessions', 'unfinished_days'));
$page_data['filters'] = $only(isset($source['filters']) ? $source['filters'] : array(), array('date', 'date_from', 'date_to', 'month', 'q', 'page', 'per_page'));
$page_data['pagination'] = $only(isset($source['pagination']) ? $source['pagination'] : array(), array('page', 'per_page', 'total', 'total_pages', 'has_previous', 'has_next'));
$page_data['rows'] = array(); $page_data['days'] = array();
$tolerance_fields = array('available', 'limit_days', 'used_days', 'remaining_days', 'usage_percent', 'period', 'today_used', 'manual_allowed', 'dates', 'over_limit_days', 'violation_days', 'date_ordinals', 'date_statuses', 'qr_dates', 'today_qr', 'prospective_day_ordinal');
foreach (isset($source['rows']) && is_array($source['rows']) ? $source['rows'] : array() as $row) {
    $clean = $only($row, array('pegawai_id_simrs', 'nama_dokter', 'attendance_days', 'total_sessions', 'qr_days', 'tolerance_days', 'violation_days')); $clean['days'] = array();
    $clean['tolerance'] = $only(isset($row['tolerance']) && is_array($row['tolerance']) ? $row['tolerance'] : array(), $tolerance_fields);
    $clean['tolerance_by_month'] = array();
    foreach (isset($row['tolerance_by_month']) && is_array($row['tolerance_by_month']) ? $row['tolerance_by_month'] : array() as $period => $usage) {
        if (preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $period) && is_array($usage)) $clean['tolerance_by_month'][$period] = $only($usage, $tolerance_fields);
    }
    foreach (isset($row['days']) && is_array($row['days']) ? $row['days'] : array() as $date => $day) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || !is_array($day)) { continue; }
        $clean['days'][$date] = $only($day, array('date', 'first_login_at', 'last_logout_at', 'departure_at', 'session_count', 'attendance_status', 'has_active_session', 'has_unrecorded_logout', 'latest_session_missing', 'manual_session_count', 'qr_session_count', 'password_session_count', 'tolerance_used', 'attendance_method_status', 'assistance_day_number', 'manual_over_limit'));
    }
    $page_data['rows'][] = $clean;
}
foreach (isset($source['days']) && is_array($source['days']) ? $source['days'] : array() as $day) { $page_data['days'][] = $only($day, array('date', 'day', 'weekday', 'is_future')); }
$config = array('initial' => $page_data, 'mode' => $mode, 'data_url' => site_url('admin/rekap_absensi_dokter/data'), 'detail_url' => site_url('admin/rekap_absensi_dokter/detail'), 'export_url' => site_url('admin/rekap_absensi_dokter/export_excel'), 'login_url' => site_url('admin/login'));
$config['show_assistance'] = $show_assistance;
$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($title) ?> - ARSITA</title>
    <link rel="icon" href="<?= $escape(base_url('assets/image/favicon.ico')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= $escape(base_url('assets/vendor/fontawesome-6.5.2/css/all.min.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(base_url('assets/css/doctor_attendance.css?v=20261030-hide-assistance-ui')) ?>">
</head>
<body>
<header class="header arsita-header">
    <a class="header-brand" href="<?= $escape(site_url('admin/dashboard')) ?>" aria-label="Dashboard ARSITA"><img src="<?= $escape(base_url('assets/image/logo-arsita.png')) ?>" alt="Logo ARSITA"></a>
    <div class="title header-title"><h1><?= $escape($title) ?></h1><h5>Halo, <?= $escape(isset($admin_name) ? $admin_name : 'Admin') ?> <span class="header-role"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> Admin</span></h5></div>
    <div class="header-actions"><a class="btn-dashboard" href="<?= $escape(site_url('admin/dashboard')) ?>" title="Kembali ke dashboard" aria-label="Kembali ke dashboard"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>Kembali</span></a><a class="btn-power" href="<?= $escape(site_url('admin/login/logout')) ?>" title="Logout" aria-label="Logout"><i class="fa-solid fa-power-off" aria-hidden="true"></i><span>Logout</span></a></div>
</header>
<main class="container <?= $mode === 'bulanan' ? 'monthly-container' : 'daily-container' ?>">
    <nav class="page-nav" aria-label="Menu absensi dokter">
        <a class="<?= $mode === 'harian' ? 'active' : '' ?>" <?= $mode === 'harian' ? 'aria-current="page"' : '' ?> href="<?= $escape(site_url('admin/rekap_absensi_dokter/harian')) ?>"><i class="fa-solid fa-calendar-day" aria-hidden="true"></i>Absensi dokter harian</a>
        <a class="<?= $mode === 'bulanan' ? 'active' : '' ?>" <?= $mode === 'bulanan' ? 'aria-current="page"' : '' ?> href="<?= $escape(site_url('admin/rekap_absensi_dokter/bulanan')) ?>"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i>Absensi dokter bulanan</a>
        <a href="<?= $escape(site_url('admin/simrs_access_monitor')) ?>" hidden style="display:none!important"><i class="fa-solid fa-display" aria-hidden="true"></i>Monitoring akses</a>
    </nav>
    <div id="setupNotice" class="notice" role="status" hidden><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span id="setupMessage"></span></div>
    <div id="errorNotice" class="notice error" role="alert" hidden><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span id="errorMessage"></span><button id="retryButton" class="btn" type="button"><i class="fa-solid fa-rotate-right" aria-hidden="true"></i>Coba lagi</button></div>
    <form id="filterForm" class="filter-box filter-panel" autocomplete="off">
        <div class="filter-row filter-grid">
            <div class="field"><label for="periodInput"><i class="fa-regular fa-calendar-days" aria-hidden="true"></i><?= $mode === 'bulanan' ? 'Bulan absensi' : 'Dari tanggal' ?></label><input id="periodInput" type="<?= $mode === 'bulanan' ? 'month' : 'date' ?>" required></div>
            <?php if ($mode === 'harian'): ?><div class="field"><label for="periodToInput"><i class="fa-regular fa-calendar-check" aria-hidden="true"></i>Sampai tanggal</label><input id="periodToInput" type="date" required></div><?php endif; ?>
            <div class="field search-field"><label for="searchQuery"><i class="fa-solid fa-user-doctor" aria-hidden="true"></i>Nama dokter</label><input id="searchQuery" type="search" maxlength="100" placeholder="Cari nama dokter..."></div>
            <div class="field"><label for="perPage"><i class="fa-solid fa-list" aria-hidden="true"></i>Baris per halaman</label><select id="perPage"><option value="10">10 dokter</option><option value="20">20 dokter</option><option value="50">50 dokter</option></select></div>
            <div class="filter-btn filter-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>Cari</button><button id="resetButton" class="btn reset" type="button" title="Reset filter"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>Reset</button></div>
            <div class="export-wrap"><button id="exportButton" class="btn-export" type="button" title="Semua dokter sesuai filter"><i id="exportIcon" class="fa-solid fa-file-excel" aria-hidden="true"></i><span id="exportLabel">Export Excel</span></button></div>
        </div>
        <p class="filter-help"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><?= $mode === 'harian' ? 'Pilih rentang hingga 92 hari. Riwayat ditampilkan per dokter dan tanggal.' : 'Klik ceklis pada tanggal untuk melihat seluruh riwayat login dan logout.' ?></p>
    </form>
    <div id="exportNotice" class="notice export-notice" role="status" hidden><i id="exportNoticeIcon" class="fa-solid fa-circle-check" aria-hidden="true"></i><span id="exportMessage"></span><button id="exportRetry" class="btn" type="button" hidden><i class="fa-solid fa-rotate-right" aria-hidden="true"></i>Coba lagi</button></div>
    <section class="summary summary-grid" aria-label="Ringkasan absensi sesuai filter">
        <article class="summary-card"><span class="summary-icon success"><i class="fa-solid fa-user-check" aria-hidden="true"></i></span><div><span class="summary-label">Dokter hadir</span><strong id="summaryPresent">—</strong></div></article>
        <article class="summary-card"><span class="summary-icon"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i></span><div><span class="summary-label">Jumlah hari hadir</span><strong id="summaryDays">—</strong></div></article>
        <article class="summary-card"><span class="summary-icon"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i></span><div><span class="summary-label">Jumlah login</span><strong id="summarySessions">—</strong></div></article>
        <article class="summary-card"><span class="summary-icon pending"><i class="fa-regular fa-clock" aria-hidden="true"></i></span><div><span class="summary-label">Jam pulang belum lengkap</span><strong id="summaryUnfinished">—</strong></div></article>
    </section>
    <section class="access-guide<?= $show_assistance ? '' : ' qr-only' ?>" aria-label="Keterangan status akses">
        <article class="guide-qr"><span class="guide-check"><i class="fa-solid fa-check" aria-hidden="true"></i></span><div><strong>QR ARSITA</strong><p>Ada login QR pada tanggal tersebut.</p></div></article>
        <?php if ($show_assistance): ?>
        <article class="guide-tolerance"><span class="guide-check"><i class="fa-solid fa-check" aria-hidden="true"></i></span><div><strong>Toleransi</strong><p>Bantuan tanpa QR pada hari ke-1–7 bulan ini.</p></div></article>
        <article class="guide-violation"><span class="guide-check"><i class="fa-solid fa-check" aria-hidden="true"></i></span><div><strong>Pelanggaran</strong><p>Bantuan tanpa QR mulai hari ke-8. Login tetap diizinkan.</p></div></article>
        <?php endif; ?>
    </section>
    <section class="table-card panel results-panel" aria-labelledby="resultHeading">
        <div class="table-title panel-heading"><div><h2><i class="fa-solid fa-table-list" aria-hidden="true"></i><span id="resultHeading">Data rekap absensi dokter</span></h2><p id="periodLabel"></p><p id="lastUpdated" class="small" aria-live="polite"></p></div><button id="refreshButton" class="btn" type="button"><i class="fa-solid fa-rotate-right" aria-hidden="true"></i>Perbarui</button></div>
        <div id="loadingState" class="loading" role="status" hidden><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>Memperbarui rekap absensi…</div>
        <div id="resultRegion" class="table-wrapper table-wrap <?= $mode === 'bulanan' ? 'monthly-wrap' : 'daily-wrap' ?>" aria-busy="false" tabindex="0" role="region" aria-label="<?= $mode === 'bulanan' ? 'Rekap bulanan, geser untuk melihat seluruh tanggal' : 'Rekap harian, geser untuk melihat seluruh kolom' ?>"><table id="attendanceTable" class="<?= $mode === 'bulanan' ? 'rekap-bulanan-table monthly-table' : 'daily-table' ?>"><thead id="attendanceHead"></thead><tbody id="attendanceRows"></tbody></table></div>
        <div id="monthlyLegend" class="legend" <?= $mode === 'harian' ? 'hidden' : '' ?>><span class="legend-qr"><i class="fa-solid fa-check" aria-hidden="true"></i> QR ARSITA</span><?php if ($show_assistance): ?><span class="legend-tolerance"><i class="fa-solid fa-check" aria-hidden="true"></i> Toleransi</span><span class="legend-violation"><i class="fa-solid fa-check" aria-hidden="true"></i> Pelanggaran</span><?php else: ?><span class="legend-historical"><i class="fa-solid fa-check" aria-hidden="true"></i> Login SIMRS</span><?php endif; ?><span><i class="fa-regular fa-clock" aria-hidden="true"></i> Jam pulang belum lengkap</span><span><i class="fa-solid fa-key" aria-hidden="true"></i> Login langsung</span><span>— Tidak ada login</span><span class="scroll-hint"><i class="fa-solid fa-arrows-left-right" aria-hidden="true"></i> Geser untuk melihat tanggal</span></div>
        <div class="pagination"><span id="pageInfo" class="page-info" aria-live="polite"></span><div class="page-controls"><button id="previousPage" class="btn" type="button"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>Sebelumnya</button><span id="pageNumber"></span><button id="nextPage" class="btn" type="button">Berikutnya<i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button></div></div>
    </section>
    <p class="footnote"><i class="fa-solid fa-circle-info" aria-hidden="true"></i>Sumber: catatan login/logout SIMRS. Satu dokter dihitung satu kali hadir per tanggal. Tanggal tanpa login belum dinilai sebagai alpa. <?php if ($show_assistance): ?>Bantuan tanpa QR dihitung satu kali per tanggal dalam bulan yang sama: tujuh hari pertama toleransi, hari berikutnya pelanggaran. Jika pada tanggal tersebut ada login QR, status menjadi hijau dan tidak mengurangi toleransi. <?php endif; ?>Riwayat bulan sebelumnya tetap tersimpan.</p>
</main>
<div id="detailOverlay" class="modal-overlay" hidden>
    <section id="detailDialog" class="detail-dialog" role="dialog" aria-modal="true" aria-labelledby="detailTitle" aria-describedby="detailDate" tabindex="-1">
        <header class="modal-heading"><div><span class="eyebrow">RINCIAN ABSENSI</span><h2 id="detailTitle">Riwayat dokter</h2><p id="detailDate"></p></div><button id="detailClose" class="icon-btn" type="button" aria-label="Tutup rincian absensi"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>
        <div class="modal-content">
            <div id="detailError" class="notice error" role="alert" hidden><span id="detailErrorMessage"></span><button id="detailRetry" class="btn" type="button"><i class="fa-solid fa-rotate-right" aria-hidden="true"></i>Coba lagi</button></div>
            <div id="detailLoading" class="loading" role="status" hidden><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>Memuat rincian absensi…</div>
            <div id="detailRecap" class="detail-recap"></div>
            <div id="detailRows" class="session-list" aria-busy="false"></div>
            <div class="pagination detail-pagination"><span id="detailPageInfo" class="page-info" aria-live="polite"></span><div class="page-controls"><button id="detailPrevious" class="btn" type="button" aria-label="Sesi sebelumnya"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>Sebelumnya</button><span id="detailPageNumber"></span><button id="detailNext" class="btn" type="button" aria-label="Sesi berikutnya">Berikutnya<i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button></div></div>
        </div>
        <footer class="modal-footer"><span>Satu tanggal tetap dihitung satu hari hadir.</span><button id="detailDone" class="btn btn-primary" type="button"><i class="fa-solid fa-check" aria-hidden="true"></i>Selesai</button></footer>
    </section>
</div>
<script type="application/json" id="doctor-attendance-config"><?= json_encode($config, $json_flags) ?></script>
<script src="<?= $escape(base_url('assets/js/simrs_tolerance.js?v=20261026-assistance-status')) ?>" defer></script>
<script src="<?= $escape(base_url('assets/js/doctor_attendance.js?v=20261030-hide-assistance-ui')) ?>" defer></script>
</body>
</html>
