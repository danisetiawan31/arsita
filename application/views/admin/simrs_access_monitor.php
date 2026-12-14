<?php
defined('BASEPATH') or exit('No direct script access allowed');

$escape = function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$session_role = $this->session->userdata('role');
$admin_role = is_string($session_role) && trim($session_role) !== '' ? ucfirst(strtolower(trim($session_role))) : 'Admin';
$source = isset($initial) && is_array($initial) ? $initial : array();
$page_data = array('ready' => !empty($source['ready']), 'setup_message' => isset($source['setup_message']) ? (string) $source['setup_message'] : '',
    'summary' => array(), 'filters' => array(), 'rows' => array(), 'pagination' => array(), 'options' => array('modules' => array()),
    'server_time' => isset($source['server_time']) ? (string) $source['server_time'] : '');
foreach (array('summary' => array('total_logins', 'active_sessions', 'closed_sessions', 'expired_sessions'),
    'filters' => array('date_from', 'date_to', 'q', 'method', 'status', 'module_id', 'page', 'per_page'),
    'pagination' => array('page', 'per_page', 'total', 'total_pages', 'has_more', 'has_next', 'has_previous')) as $group => $fields) {
    foreach ($fields as $field) { $page_data[$group][$field] = isset($source[$group][$field]) ? $source[$group][$field] : null; }
}
// Keep credentials, full employee data and session secrets out of this read-only page.
foreach (isset($source['rows']) && is_array($source['rows']) ? $source['rows'] : array() as $source_row) {
    $row = array();
    foreach (array('id', 'nama_dokter', 'nama_user', 'nama_modul', 'nama_unit', 'nama_ruang', 'login_method', 'client_ip',
        'client_user_agent', 'logged_in_at', 'last_seen_at', 'expires_at', 'logout_at', 'logout_reason', 'effective_status', 'decided_by_name') as $field) {
        $row[$field] = isset($source_row[$field]) ? (string) $source_row[$field] : null;
    }
    $page_data['rows'][] = $row;
}
foreach (isset($source['options']['modules']) && is_array($source['options']['modules']) ? $source['options']['modules'] : array() as $module) {
    $page_data['options']['modules'][] = array('id' => isset($module['id']) ? (string) $module['id'] : '', 'name' => isset($module['name']) ? (string) $module['name'] : '');
}
$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Monitoring Akses SIMRS - ARSITA</title>
    <link rel="icon" href="<?= $escape(base_url('assets/image/favicon.ico')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= $escape(base_url('assets/vendor/fontawesome-6.5.2/css/all.min.css')) ?>">
    <style>
        :root{--brown:#8a3f1b;--brown-dark:#5f260d;--cream:#fff8f1;--border:#ead5c3;--text:#2e1b12;--muted:#7a6254;--success:#137446;--success-soft:#e9f8ef;--shadow:0 18px 45px rgba(78,38,13,.10)}
        *{box-sizing:border-box}[hidden]{display:none!important}body{margin:0;min-height:100vh;font-family:Arial,sans-serif;color:var(--text);background:radial-gradient(circle at top right,rgba(184,115,69,.22),transparent 360px),linear-gradient(180deg,#f7efe6,#fffaf5 48%,#f5eadf)}
        button,input,select{font:inherit}button,a,input,select{-webkit-tap-highlight-color:transparent}button:focus-visible,a:focus-visible,input:focus-visible,select:focus-visible,summary:focus-visible{outline:3px solid #ce8b5c;outline-offset:3px}
        .arsita-admin-header{position:relative;min-height:125px;padding:22px 28px;display:flex;align-items:center;justify-content:space-between;gap:20px;overflow:hidden;color:#fff;background:linear-gradient(135deg,#542008,#7c3516 48%,#9b542d);border-radius:0 0 28px 28px;box-shadow:0 18px 45px rgba(83,37,12,.25)}
        .arsita-admin-header:before,.arsita-admin-header:after{content:"";position:absolute;border-radius:50%;pointer-events:none;background:rgba(255,255,255,.10)}.arsita-admin-header:before{width:320px;height:320px;top:-220px;right:-65px}.arsita-admin-header:after{width:210px;height:210px;left:-110px;bottom:-150px}
        .arsita-header-brand,.arsita-header-title,.arsita-header-actions{position:relative;z-index:1}.arsita-header-brand{width:170px;flex-shrink:0}.arsita-header-brand img{display:block;max-width:125px;max-height:65px;object-fit:contain}
        .arsita-header-title{flex:1;text-align:center}.arsita-header-title h1{margin:0;color:#fff;font-size:25px;line-height:1.25;font-weight:900;letter-spacing:-.4px}.arsita-header-title p{margin:8px 0 0;color:#f2dfd2;font-size:12px;line-height:1.6}
        .arsita-header-role{display:inline-flex;align-items:center;gap:5px;margin-left:6px;padding:4px 9px;border-radius:99px;color:#fff;background:#ffffff20;border:1px solid #ffffff33;font-size:10px;font-weight:800}
        .arsita-header-actions{display:flex;justify-content:flex-end;gap:9px;flex:0 0 170px}.arsita-header-btn{width:40px;height:40px;display:inline-flex;align-items:center;justify-content:center;border-radius:13px;color:#fff;background:#ffffff20;border:1px solid #ffffff3d;text-decoration:none}.arsita-header-btn:hover{background:#fff;color:var(--brown)}
        .container{width:min(1380px,calc(100% - 40px));margin:0 auto;padding:22px 0 36px}.intro{margin:0 0 20px;color:var(--muted);font-size:13px;line-height:1.8}.page-nav{display:flex;gap:6px;flex-wrap:wrap;padding:6px;margin:0 0 20px;border:1px solid #8a3f1b24;border-radius:16px;background:#fffcf8f0;box-shadow:0 10px 28px #4e260d0f}.page-nav a{display:inline-flex;align-items:center;gap:8px;padding:12px 16px;border-radius:11px;color:var(--muted);font-size:12px;font-weight:700;text-decoration:none}.page-nav a:hover{background:var(--cream)}.page-nav .active{color:#fff;background:linear-gradient(135deg,#8a3f1b,#a05730)}
        .summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:21px}.summary-card{display:flex;align-items:center;gap:14px;padding:22px 18px;border:1px solid #8a3f1b24;border-radius:18px;background:#fffcf8f0;box-shadow:0 10px 28px #4e260d12}.summary-icon{width:46px;height:46px;flex-shrink:0;display:grid;place-items:center;border-radius:15px;color:var(--brown);background:#f5e8dc;font-size:20px}.summary-icon.success{color:var(--success);background:var(--success-soft)}.summary-icon.expired{color:#966520;background:#fff0d7}.summary-value{font-size:27px;font-weight:800;line-height:1.15}.summary-label{margin-top:6px;color:var(--muted);font-size:12px;line-height:1.5}
        .panel{background:#fffcf8f0;border:1px solid #8a3f1b24;border-radius:18px;box-shadow:var(--shadow)}.filter-panel{padding:22px;margin-bottom:21px}.filter-grid{display:grid;grid-template-columns:1fr 1fr minmax(250px,1.6fr) 1fr;gap:17px;align-items:end}.field{min-width:0}.field label{display:block;margin-bottom:8px;color:var(--brown-dark);font-size:12px;font-weight:700}.field input,.field select{width:100%;min-height:44px;padding:10px 12px;border:1px solid var(--border);border-radius:11px;background:#fff;color:var(--text);font-size:13px}.field input::placeholder{color:#a28a7b}.filter-actions{display:flex;align-items:center;gap:9px}.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:42px;padding:11px 15px;border:1px solid var(--border);border-radius:11px;color:var(--brown-dark);background:var(--cream);cursor:pointer;text-decoration:none;font-size:12px;font-weight:700;white-space:nowrap}.btn:hover{background:#f5e8dc}.btn-primary{color:#fff;border-color:var(--brown);background:linear-gradient(135deg,#8a3f1b,#a05730);box-shadow:0 5px 12px #8a3f1b26}.btn-primary:hover{background:var(--brown-dark)}.btn:disabled{opacity:.5;cursor:not-allowed;box-shadow:none}.btn i{width:14px;text-align:center}.filter-hint{margin:15px 0 0;color:var(--muted);font-size:11px;line-height:1.6}
        .notice{display:flex;gap:10px;align-items:flex-start;margin-bottom:20px;padding:16px 18px;border:1px solid #ebce9d;border-radius:14px;background:#fff7e7;color:#82551c;font-size:13px;line-height:1.7;overflow-wrap:anywhere}.notice i{margin-top:4px;flex-shrink:0}.notice.error{color:#942c22;background:#fff0ed;border-color:#ebc0b8}.notice .btn{margin-left:auto;flex-shrink:0;min-height:34px;padding:6px 10px}
        .table-heading{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:15px;padding:22px}.table-heading h2{margin:0;font-size:17px;color:var(--brown-dark)}.table-heading p{margin:7px 0 0;font-size:12px;line-height:1.7;color:var(--muted)}.refresh-tools{display:flex;align-items:center;gap:14px;flex-wrap:wrap}.auto-refresh{display:inline-flex;align-items:center;gap:7px;color:var(--muted);font-size:11px;cursor:pointer}.auto-refresh input{width:15px;height:15px;accent-color:var(--brown)}.loading-state{display:flex;align-items:center;gap:8px;padding:0 22px 15px;color:var(--brown);font-size:12px}
        .table-wrap{width:100%;overflow-x:auto;border-top:1px solid var(--border)}table{width:100%;border-collapse:collapse;text-align:left;font-size:12px}th,td{padding:16px;border-bottom:1px solid #f0e4d9;vertical-align:top}th{color:var(--brown-dark);background:var(--cream);font-size:10px;letter-spacing:.04em;text-transform:uppercase;white-space:nowrap}tbody tr:last-child td{border-bottom:none}tbody tr:hover{background:#fffdf9}.number{width:48px;color:var(--muted)}.doctor-name{min-width:180px;font-weight:700;line-height:1.7;overflow-wrap:anywhere}.module-name{min-width:145px;font-weight:700;line-height:1.7}.subtext{margin-top:5px;color:var(--muted);font-size:11px;font-weight:400;line-height:1.7;overflow-wrap:anywhere}.device-cell{min-width:155px;max-width:240px}.ip{font-family:Consolas,monospace;line-height:1.7;overflow-wrap:anywhere}.device-detail{margin-top:6px;font-size:11px;color:var(--muted)}.device-detail summary{cursor:pointer;line-height:1.7}.device-detail p{max-width:230px;margin:7px 0 0;line-height:1.7;overflow-wrap:anywhere}.time{min-width:155px;font-size:11px;line-height:1.8;white-space:nowrap}.badge{display:inline-flex;align-items:center;gap:6px;max-width:220px;padding:6px 9px;border-radius:8px;background:#eee6df;color:#695749;font-size:10px;font-weight:700;line-height:1.6}.badge.active{color:var(--success);background:var(--success-soft)}.badge.expired{color:#8b5f19;background:#fff1da}.badge.qr{color:#7e3e1b;background:#f7e7da}.badge.manual{color:#59518c;background:#eeebfc}.logout-cell{min-width:190px}.empty{padding:44px 22px;text-align:center;color:var(--muted);font-size:13px;line-height:1.8}.empty i{display:block;margin:0 0 12px;font-size:29px;color:#b99478}.pagination{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:18px 22px;border-top:1px solid var(--border)}.page-info{color:var(--muted);font-size:12px;line-height:1.7}.page-controls{display:flex;align-items:center;gap:9px}.page-number{min-width:90px;text-align:center;color:var(--brown-dark);font-size:12px;font-weight:700}.footnote{margin:17px 3px 0;color:var(--muted);font-size:11px;line-height:1.8}.footnote i{margin-right:5px}.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
        @media(max-width:1100px){.filter-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.summary-card{padding:18px 13px;gap:10px}.summary-icon{width:38px;height:38px;font-size:17px}.summary-label{font-size:11px}.summary-value{font-size:24px}}
        @media(max-width:760px){.arsita-admin-header{min-height:105px;padding:16px 14px;gap:10px;border-radius:0 0 22px 22px}.arsita-header-brand{width:55px}.arsita-header-brand img{max-width:55px;max-height:48px}.arsita-header-title h1{font-size:17px}.arsita-header-title p{font-size:9px}.arsita-header-role{font-size:8px;margin-left:3px;padding:3px 6px}.arsita-header-actions{flex:0 0 auto;gap:5px}.arsita-header-btn{width:33px;height:35px;border-radius:11px}.container{width:calc(100% - 24px);padding-top:17px}.page-nav{gap:3px}.page-nav a{padding:10px;font-size:11px;flex:1;justify-content:center}.summary{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.summary-card{padding:16px 12px}.filter-grid{grid-template-columns:1fr 1fr;gap:14px}.search-field{grid-column:1/-1}.filter-panel,.table-heading{padding:18px}.table-heading p{font-size:11px}.refresh-tools{width:100%;justify-content:space-between}.notice{flex-wrap:wrap}.notice .btn{margin-left:25px}.pagination{padding:16px}.page-controls{width:100%;justify-content:space-between}}
        @media(max-width:540px){.page-nav a{flex-basis:100%;justify-content:flex-start}.arsita-header-title{text-align:left}.arsita-header-title h1{font-size:15px}.arsita-header-title p{line-height:1.7}.arsita-header-role{margin-left:0}.intro{font-size:12px}.filter-grid{grid-template-columns:1fr 1fr}.filter-actions{grid-column:1/-1}.filter-actions .btn{flex:1}.summary-label{font-size:10px}.summary-icon{width:32px;height:35px;font-size:15px}.summary-value{font-size:22px}.table-wrap{overflow:visible}table,tbody{display:block}thead{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}tbody tr{display:block;padding:8px 16px;border-bottom:1px solid var(--border)}tbody tr:last-child{border-bottom:0}td{display:grid;grid-template-columns:75px minmax(0,1fr);gap:12px;padding:9px 0;border:0;min-width:0!important;max-width:none!important}td:before{content:attr(data-label);font-size:10px;color:var(--muted);font-weight:400;line-height:1.8}.number{display:none}.doctor-name,.module-name{min-width:0}.device-cell .device-content,.time,.logout-cell{white-space:normal}.empty{display:block;padding:34px 18px}.empty:before{display:none}.loading-state{padding-left:18px}}
        @media(prefers-reduced-motion:reduce){*,*:before,*:after{animation:none!important;transition:none!important}}
    </style>
</head>
<body>
<header class="arsita-admin-header">
    <div class="arsita-header-brand"><img src="<?= $escape(base_url('assets/image/logo-arsita.png')) ?>" alt="Logo ARSITA"></div>
    <div class="arsita-header-title"><h1>Monitoring Akses SIMRS</h1><p>Halo, <?= $escape(isset($admin_name) ? $admin_name : 'Admin') ?> <span class="arsita-header-role"><i class="fa-solid fa-user-shield" aria-hidden="true"></i><?= $escape($admin_role) ?></span></p></div>
    <div class="arsita-header-actions"><a class="arsita-header-btn" href="<?= $escape(site_url('admin/dashboard')) ?>" title="Kembali ke dashboard" aria-label="Kembali ke dashboard"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></a><a class="arsita-header-btn" href="<?= $escape(site_url('admin/login/logout')) ?>" title="Logout" aria-label="Logout"><i class="fa-solid fa-power-off" aria-hidden="true"></i></a></div>
</header>
<main class="container">
    <nav class="page-nav" aria-label="Menu akses SIMRS"><a href="<?= $escape(site_url('admin/simrs_access')) ?>" hidden style="display:none!important"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i>Persetujuan akses</a><a href="<?= $escape(site_url('admin/simrs_account_verification')) ?>"><i class="fa-solid fa-user-check" aria-hidden="true"></i>Verifikasi akun</a><a class="active" aria-current="page" href="<?= $escape(site_url('admin/simrs_access_monitor')) ?>"><i class="fa-solid fa-display" aria-hidden="true"></i>Monitoring akses</a></nav>
    <p class="intro">Pantau login dokter melalui QR ARSITA dan persetujuan SDM, beserta modul, perangkat, serta waktu masuk dan keluar.</p>
    <section class="summary" aria-label="Ringkasan login sesuai filter">
        <article class="summary-card"><div class="summary-icon"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i></div><div><div id="summaryTotal" class="summary-value">—</div><div class="summary-label">Login berhasil</div></div></article>
        <article class="summary-card"><div class="summary-icon success"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div><div><div id="summaryActive" class="summary-value">—</div><div class="summary-label">Sesi aktif</div></div></article>
        <article class="summary-card"><div class="summary-icon"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i></div><div><div id="summaryClosed" class="summary-value">—</div><div class="summary-label">Sesi ditutup</div></div></article>
        <article class="summary-card"><div class="summary-icon expired"><i class="fa-solid fa-hourglass-end" aria-hidden="true"></i></div><div><div id="summaryExpired" class="summary-value">—</div><div class="summary-label">Batas sesi terlewati</div></div></article>
    </section>
    <div id="setupNotice" class="notice" role="status" <?= $page_data['ready'] ? 'hidden' : '' ?>><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span id="setupMessage"><?= $escape($page_data['setup_message']) ?></span></div>
    <div id="errorNotice" class="notice error" role="alert" hidden><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span id="errorMessage"></span><button id="retryButton" type="button" class="btn"><i class="fa-solid fa-rotate-right" aria-hidden="true"></i>Coba lagi</button></div>
    <form id="filterForm" class="panel filter-panel" autocomplete="off">
        <div class="filter-grid">
            <div class="field"><label for="dateFrom">Tanggal masuk dari</label><input id="dateFrom" name="date_from" type="date" required></div>
            <div class="field"><label for="dateTo">Sampai tanggal</label><input id="dateTo" name="date_to" type="date" required></div>
            <div class="field search-field"><label for="searchQuery">Dokter, akun atau IP perangkat</label><input id="searchQuery" name="q" type="search" maxlength="100" placeholder="Cari nama dokter, akun atau IP..."></div>
            <div class="field"><label for="methodFilter">Cara masuk</label><select id="methodFilter" name="method"><option value="all">Semua cara masuk</option value="qr">QR ARSITA</option><option value="manual">Persetujuan SDM</option><option value="password">Username &amp; password</option></select></div>
            <div class="field"><label for="statusFilter">Status sesi</label><select id="statusFilter" name="status"><option value="all">Semua status</option><option value="active">Aktif</option><option value="closed">Ditutup</option><option value="expired">Batas sesi terlewati</option></select></div>
            <div class="field"><label for="moduleFilter">Modul SIMRS</label><select id="moduleFilter" name="module_id"><option value="all">Semua modul</option></select></div>
            <div class="field"><label for="perPage">Baris per halaman</label><select id="perPage" name="per_page"><option value="10">10 baris</option><option value="20">20 baris</option><option value="50">50 baris</option></select></div>
            <div class="filter-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>Tampilkan</button><button id="resetButton" class="btn" type="button"><i class="fa-solid fa-arrow-rotate-left" aria-hidden="true"></i>Reset</button></div>
        </div><p class="filter-hint"><i class="fa-regular fa-calendar" aria-hidden="true"></i> Rentang tanggal mengikuti waktu login, maksimal 366 hari. Ringkasan mengikuti filter yang ditampilkan.</p>
    </form>
    <section class="panel" aria-labelledby="historyHeading">
        <div class="table-heading"><div><h2 id="historyHeading">Riwayat login dokter</h2><p id="lastUpdated" aria-live="polite">Menyiapkan riwayat akses.</p></div><div class="refresh-tools"><label class="auto-refresh"><input id="autoRefresh" type="checkbox">Otomatis setiap 30 detik</label><button id="refreshButton" class="btn" type="button"><i class="fa-solid fa-rotate-right" aria-hidden="true"></i>Perbarui</button></div></div>
        <div id="loadingState" class="loading-state" role="status" hidden><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>Memperbarui riwayat akses…</div>
        <div class="table-wrap" id="resultRegion" aria-busy="false"><table><thead><tr><th scope="col">No.</th><th scope="col">Dokter &amp; akun</th><th scope="col">Modul &amp; poli / unit</th><th scope="col">Cara masuk</th><th scope="col">Perangkat</th><th scope="col">Waktu masuk</th><th scope="col">Status &amp; waktu keluar</th></tr></thead><tbody id="loginRows"></tbody></table></div>
        <div class="pagination"><span id="pageInfo" class="page-info" aria-live="polite"></span><div class="page-controls"><button id="previousPage" class="btn" type="button"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>Sebelumnya</button><span id="pageNumber" class="page-number"></span><button id="nextPage" class="btn" type="button">Berikutnya<i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button></div></div>
    </section>
    <p class="footnote"><i class="fa-solid fa-circle-info" aria-hidden="true"></i>Riwayat ini menampilkan login SIMRS yang berhasil tercatat. Persetujuan atau scan yang belum menghasilkan login tidak dihitung. Status aktif mengikuti catatan sesi aplikasi; lihat waktu terakhir aktif untuk memantau aktivitasnya. “Batas sesi terlewati” tidak berarti logout sudah tercatat; waktu keluar hanya ditampilkan jika tersedia.</p>
</main>
<script id="simrs-monitoring-script">
(function () {
    'use strict';
    var initial = <?= json_encode($page_data, $json_flags) ?>;
    var endpointValue = <?= json_encode(base_url('index.php/admin/simrs_access_monitor/data'), $json_flags) ?>;
    var loginValue = <?= json_encode(site_url('admin/login'), $json_flags) ?>;
    var nodes = {}, state = { data: initial, sequence: 0, controller: null, busy: false, timer: null, endpoint: null, lastFilters: null, lastAttempt: null };
    ['summaryTotal','summaryActive','summaryClosed','summaryExpired','setupNotice','setupMessage','errorNotice','errorMessage','retryButton','filterForm','dateFrom','dateTo','searchQuery','methodFilter','statusFilter','moduleFilter','perPage','resetButton','lastUpdated','autoRefresh','refreshButton','loadingState','resultRegion','loginRows','pageInfo','pageNumber','previousPage','nextPage'].forEach(function (id) { nodes[id] = document.getElementById(id); });
    function text(value, fallback) { return value === null || value === undefined || value === '' ? (fallback || '') : String(value); }
    function count(value) { var n = Number(value); return Number.isFinite(n) && n >= 0 ? Math.floor(n) : 0; }
    function number(value) { return count(value).toLocaleString('id-ID'); }
    function element(tag, className, value) { var item = document.createElement(tag); if (className) { item.className = className; } if (value !== undefined) { item.textContent = value; } return item; }
    function icon(name) { var item = element('i', 'fa-solid ' + name); item.setAttribute('aria-hidden', 'true'); return item; }
    function detail(parent, value) { if (value) { parent.appendChild(element('div', 'subtext', text(value))); } }
    function dateLabel(value) {
        var raw = text(value), match = raw.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/);
        if (!raw) { return 'Belum tercatat'; } if (!match) { return raw; }
        var months = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
        return Number(match[3]) + ' ' + (months[Number(match[2]) - 1] || match[2]) + ' ' + match[1] + ' · ' + match[4] + '.' + match[5] + (match[6] ? '.' + match[6] : '') + ' WIB';
    }
    function setNotice(message) { nodes.errorMessage.textContent = message; nodes.errorNotice.hidden = !message; }
    function busy(value) { state.busy = value; nodes.loadingState.hidden = !value; nodes.refreshButton.disabled = value; nodes.retryButton.disabled = value; nodes.resultRegion.setAttribute('aria-busy', value ? 'true' : 'false'); pagination(); }
    function filtersFrom(data) {
        var f = data.filters || {}, date = text(data.server_time).slice(0, 10);
        return { date_from: text(f.date_from, date), date_to: text(f.date_to, date), q: text(f.q), method: text(f.method, 'all'), status: text(f.status, 'all'), module_id: text(f.module_id, 'all'), page: Math.max(1, count(f.page || (data.pagination || {}).page || 1)), per_page: [10,20,50].indexOf(Number(f.per_page || (data.pagination || {}).per_page)) >= 0 ? Number(f.per_page || data.pagination.per_page) : 20 };
    }
    function populateFilters(data) {
        var values = filtersFrom(data), selected = values.module_id;
        nodes.dateFrom.value = values.date_from; nodes.dateTo.value = values.date_to; nodes.searchQuery.value = values.q;
        nodes.methodFilter.value = values.method; nodes.statusFilter.value = values.status; nodes.perPage.value = String(values.per_page);
        nodes.moduleFilter.textContent = ''; var all = element('option', '', 'Semua modul'); all.value = 'all'; nodes.moduleFilter.appendChild(all);
        ((data.options || {}).modules || []).forEach(function (module) { if (!/^[1-9]\d*$/.test(text(module.id))) { return; } var option = element('option', '', text(module.name, 'Modul ' + module.id)); option.value = String(module.id); nodes.moduleFilter.appendChild(option); });
        nodes.moduleFilter.value = selected; state.lastFilters = values;
    }
    function collect(page) { return { date_from: nodes.dateFrom.value, date_to: nodes.dateTo.value, q: nodes.searchQuery.value.trim(), method: nodes.methodFilter.value || 'all', status: nodes.statusFilter.value || 'all', module_id: nodes.moduleFilter.value || 'all', page: Math.max(1, count(page || 1)), per_page: Number(nodes.perPage.value) || 20 }; }
    function cell(label, className) { var item = element('td', className); item.setAttribute('data-label', label); return item; }
    function renderRows(data) {
        nodes.loginRows.textContent = ''; var rows = Array.isArray(data.rows) ? data.rows : [], p = data.pagination || {}, start = (Math.max(1, count(p.page || 1)) - 1) * Math.max(1, count(p.per_page || 20));
        if (!rows.length) { var emptyRow = element('tr'), emptyCell = cell('', 'empty'); emptyCell.setAttribute('colspan', '7'); emptyCell.appendChild(icon(data.ready ? 'fa-clock-rotate-left' : 'fa-circle-info')); emptyCell.appendChild(element('div', '', data.ready ? 'Belum ada login dokter yang sesuai dengan filter.' : 'Riwayat login belum tersedia.')); emptyRow.appendChild(emptyCell); nodes.loginRows.appendChild(emptyRow); return; }
        rows.forEach(function (row, index) {
            var tr = element('tr'), no = cell('No.', 'number'); no.textContent = String(start + index + 1); tr.appendChild(no);
            var doctor = cell('Dokter', ''), doctorContent = element('div', 'doctor-name', text(row.nama_dokter, 'Nama belum tercatat')); detail(doctorContent, 'Akun: ' + text(row.nama_user, 'Belum tercatat')); doctor.appendChild(doctorContent); tr.appendChild(doctor);
            var module = cell('Modul', ''), moduleContent = element('div', 'module-name', text(row.nama_modul, 'Modul belum tercatat')); detail(moduleContent, row.nama_unit ? 'Poli / unit: ' + row.nama_unit : 'Poli / unit: —'); if (row.nama_ruang) { detail(moduleContent, 'Ruang: ' + row.nama_ruang); } module.appendChild(moduleContent); tr.appendChild(module);
            var method = cell('Cara masuk', ''), methodContent = element('div'), known = { qr: ['QR ARSITA','fa-qrcode'], manual: ['Persetujuan SDM','fa-user-check'], password: ['Username & password','fa-key'] }, entry = Object.prototype.hasOwnProperty.call(known, row.login_method) ? known[row.login_method] : ['Belum tercatat','fa-circle-question'];
            var methodBadge = element('span', 'badge ' + (row.login_method === 'manual' ? 'manual' : 'qr')); methodBadge.appendChild(icon(entry[1])); methodBadge.appendChild(element('span', '', entry[0])); methodContent.appendChild(methodBadge); if (row.login_method === 'manual' && row.decided_by_name) { detail(methodContent, 'Disetujui: ' + row.decided_by_name); } method.appendChild(methodContent); tr.appendChild(method);
            var device = cell('Perangkat', 'device-cell'), deviceContent = element('div', 'device-content'); deviceContent.appendChild(element('div', 'ip', text(row.client_ip, 'IP belum tercatat')));
            if (row.client_user_agent) { var browser = element('details', 'device-detail'); browser.appendChild(element('summary', '', 'Detail perangkat')); browser.appendChild(element('p', '', text(row.client_user_agent))); deviceContent.appendChild(browser); } device.appendChild(deviceContent); tr.appendChild(device);
            var login = cell('Masuk', 'time'), loginContent = element('div', '', dateLabel(row.logged_in_at)); detail(loginContent, 'Terakhir aktif: ' + dateLabel(row.last_seen_at)); login.appendChild(loginContent); tr.appendChild(login);
            var logout = cell('Status / keluar', 'logout-cell'), logoutContent = element('div'), status = text(row.effective_status), labels = { active: ['Aktif','fa-circle-check'], closed: ['Ditutup','fa-right-from-bracket'], expired: ['Batas sesi terlewati','fa-hourglass-end'] }, statusEntry = Object.prototype.hasOwnProperty.call(labels, status) ? labels[status] : ['Status belum tercatat','fa-circle-question'];
            var statusBadge = element('span', 'badge ' + (Object.prototype.hasOwnProperty.call(labels, status) ? status : '')); statusBadge.appendChild(icon(statusEntry[1])); statusBadge.appendChild(element('span', '', statusEntry[0])); logoutContent.appendChild(statusBadge); detail(logoutContent, 'Keluar: ' + dateLabel(row.logout_at));
            var reasons = { logout_manual: 'Logout dari SIMRS', pindah_pc: 'Pindah perangkat', kedaluwarsa: 'Batas sesi berakhir', timeout: 'Batas tidak aktif', akses_diubah: 'Pengaturan akses berubah', expired: 'Batas sesi berakhir', session_expired: 'Batas sesi berakhir', idle_timeout: 'Batas tidak aktif', password_changed: 'Kredensial berubah', account_changed: 'Akun berubah' };
            if (row.logout_reason) { detail(logoutContent, 'Alasan: ' + (Object.prototype.hasOwnProperty.call(reasons, row.logout_reason) ? reasons[row.logout_reason] : text(row.logout_reason))); }
            if (status === 'expired' && row.expires_at) { detail(logoutContent, 'Batas sesi: ' + dateLabel(row.expires_at)); }
            logout.appendChild(logoutContent); tr.appendChild(logout); nodes.loginRows.appendChild(tr);
        });
    }
    function pagination() {
        var p = (state.data || {}).pagination || {}, page = Math.max(1, count(p.page || 1)), per = Math.max(1, count(p.per_page || 20)), total = count(p.total), end = Math.min(page * per, total), start = total ? (page - 1) * per + 1 : 0;
        nodes.pageInfo.textContent = total ? number(start) + '–' + number(end) + ' dari ' + number(total) + ' login' : '0 login'; nodes.pageNumber.textContent = 'Halaman ' + page;
        nodes.previousPage.disabled = state.busy || page <= 1; nodes.nextPage.disabled = state.busy || !(p.has_next || p.has_more);
    }
    function render(data, updateFilters) {
        state.data = data; var summary = data.summary || {};
        [['summaryTotal','total_logins'],['summaryActive','active_sessions'],['summaryClosed','closed_sessions'],['summaryExpired','expired_sessions']].forEach(function (entry) { nodes[entry[0]].textContent = data.ready ? number(summary[entry[1]]) : '—'; });
        nodes.setupNotice.hidden = !!data.ready; nodes.setupMessage.textContent = text(data.setup_message, 'Data monitoring belum tersedia. Hubungi IT untuk memeriksa konfigurasi SIMRS.');
        if (updateFilters) { populateFilters(data); } renderRows(data); pagination();
        nodes.lastUpdated.textContent = data.server_time ? 'Diperbarui ' + dateLabel(data.server_time) + ' · seluruh ringkasan mengikuti filter.' : 'Ringkasan mengikuti filter yang ditampilkan.';
    }
    function validate(values) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(values.date_from) || !/^\d{4}-\d{2}-\d{2}$/.test(values.date_to)) { return 'Isi tanggal awal dan tanggal akhir.'; }
        if (values.date_from > values.date_to) { return 'Tanggal akhir harus sama atau setelah tanggal awal.'; }
        var span = (Date.parse(values.date_to + 'T00:00:00Z') - Date.parse(values.date_from + 'T00:00:00Z')) / 86400000;
        if (!Number.isFinite(span) || span > 365) { return 'Pilih rentang maksimal 366 hari.'; }
        return '';
    }
    async function reload(values) {
        values = values || state.lastFilters || collect(1); var error = validate(values); if (error) { setNotice(error); return; }
        if (!state.endpoint) { setNotice('Alamat monitoring tidak valid. Muat ulang halaman.'); return; }
        state.lastAttempt = Object.assign({}, values);
        var sequence = ++state.sequence; if (state.controller) { state.controller.abort(); } state.controller = new AbortController(); var controller = state.controller, timedOut = false;
        var timeout = setTimeout(function () { timedOut = true; controller.abort(); }, 15000); busy(true); setNotice('');
        try {
            var url = new URL(state.endpoint.href); Object.keys(values).forEach(function (key) { url.searchParams.set(key, String(values[key])); });
            var response = await fetch(url.href, { method: 'GET', credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: controller.signal, redirect: 'error' });
            if (sequence !== state.sequence) { return; }
            if (response.status === 401) { var login = new URL(loginValue, window.location.href); if (login.origin === window.location.origin) { window.location.assign(login.href); } throw new Error('Sesi admin berakhir. Silakan login kembali.'); }
            var body; try { body = await response.json(); } catch (parseError) { throw new Error('Respons monitoring tidak dapat dibaca. Muat ulang halaman atau login admin kembali.'); }
            if (sequence !== state.sequence) { return; }
            if (response.status===403 && body && body.code==='FORBIDDEN') { var deniedLogin=new URL(body.data && body.data.login_url || loginValue,window.location.href); if(deniedLogin.origin===window.location.origin && /\/admin\/login\/?$/.test(deniedLogin.pathname))window.location.assign(deniedLogin.href); }
            if (!response.ok || !body || body.status !== true || !body.data || typeof body.data !== 'object' || !Array.isArray(body.data.rows)) { throw new Error(response.status === 403 ? 'Anda tidak memiliki akses ke monitoring SIMRS.' : text(body && body.message, 'Riwayat akses belum dapat dimuat. Coba lagi.')); }
            state.lastFilters = Object.assign({}, values); render(body.data, false);
        } catch (requestError) {
            if (sequence !== state.sequence) { return; }
            if (requestError.name === 'AbortError' && !timedOut) { return; }
            setNotice(timedOut ? 'Permintaan terlalu lama. Data sebelumnya tetap ditampilkan. Coba lagi.' : requestError.name === 'TypeError' ? 'Koneksi gagal. Data sebelumnya tetap ditampilkan. Coba lagi.' : text(requestError.message, 'Koneksi gagal. Data sebelumnya tetap ditampilkan. Coba lagi.'));
        } finally { clearTimeout(timeout); if (sequence === state.sequence) { state.controller = null; busy(false); } }
    }
    function autoSchedule() { if (state.timer) { clearTimeout(state.timer); state.timer = null; } if (!nodes.autoRefresh.checked) { return; } state.timer = setTimeout(async function () { state.timer = null; if (!document.hidden && !state.busy) { await reload(state.lastFilters); } autoSchedule(); }, 30000); }
    nodes.filterForm.addEventListener('submit', function (event) { event.preventDefault(); return reload(collect(1)); });
    nodes.resetButton.addEventListener('click', function () { var today = text(state.data.server_time || initial.server_time).slice(0, 10); nodes.dateFrom.value = today; nodes.dateTo.value = today; nodes.searchQuery.value = ''; nodes.methodFilter.value = 'all'; nodes.statusFilter.value = 'all'; nodes.moduleFilter.value = 'all'; nodes.perPage.value = '20'; return reload(collect(1)); });
    nodes.refreshButton.addEventListener('click', function () { return reload(state.lastFilters); }); nodes.retryButton.addEventListener('click', function () { return reload(state.lastAttempt || state.lastFilters); });
    nodes.previousPage.addEventListener('click', function () { if (!nodes.previousPage.disabled) { return reload(Object.assign({}, state.lastFilters, { page: Math.max(1, count(state.data.pagination.page) - 1) })); } });
    nodes.nextPage.addEventListener('click', function () { if (!nodes.nextPage.disabled) { return reload(Object.assign({}, state.lastFilters, { page: count(state.data.pagination.page) + 1 })); } });
    nodes.autoRefresh.addEventListener('change', autoSchedule); window.addEventListener('pagehide', function () { ++state.sequence; if (state.controller) { state.controller.abort(); } if (state.timer) { clearTimeout(state.timer); } });
    try { var endpoint = new URL(endpointValue, window.location.href); if (endpoint.origin === window.location.origin && /^https?:$/.test(endpoint.protocol)) { state.endpoint = endpoint; } } catch (urlError) {}
    render(initial, true); if (!state.endpoint) { setNotice('Alamat monitoring tidak valid. Muat ulang halaman.'); }
}());
</script>
</body>
</html>
