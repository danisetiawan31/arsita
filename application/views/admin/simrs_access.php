<?php
defined('BASEPATH') or exit('No direct script access allowed');
$escape = function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$session_role = $this->session->userdata('role');
$approval_only = $session_role === 'approver_simrs';
$admin_role = $approval_only ? 'Penyetuju Akses SIMRS' : (is_string($session_role) && trim($session_role) !== '' ? ucfirst(strtolower(trim($session_role))) : 'Admin');
$initial = array('ready' => (bool) $ready, 'requests' => $requests, 'history' => $history,
    'csrf_token' => $csrf_token, 'server_time' => $server_time);
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if (isset($this->security)): ?>
    <meta name="ci-csrf-name" content="<?= $escape($this->security->get_csrf_token_name()) ?>">
    <meta name="ci-csrf-hash" content="<?= $escape($this->security->get_csrf_hash()) ?>">
    <?php endif; ?>
    <title>Persetujuan Akses SIMRS - ARSITA</title>
    <link rel="icon" href="<?= $escape(base_url('assets/image/favicon.ico')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= $escape(base_url('assets/vendor/fontawesome-6.5.2/css/all.min.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(base_url('client_web/css/simrs_admin_access.css?v=20261026_assistance_status')) ?>">
    <style id="simrs-access-pending-grid-fix">
        /* Override layout pending: 1 request = 1 kolom, 2 = 2 kolom, 3+ = 3 kolom pada desktop lebar. */
        .pending-grid {
            display: grid !important;
            grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
            gap: 14px !important;
            align-items: stretch;
        }

        .pending-grid > .request {
            min-width: 0;
            width: 100%;
            height: 100%;
        }

        .pending-grid > .request .request-body,
        .pending-grid > .request .request-reason,
        .pending-grid > .request dl,
        .pending-grid > .request dd {
            min-width: 0;
        }

        .pending-grid > .request .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .pending-grid > .request .actions button {
            min-width: 0;
        }

        /* Kalau cuma satu request, jangan dibuat 1/3 halaman. */
        .pending-grid:has(> .request:only-child) {
            grid-template-columns: 1fr !important;
        }

        /* Kalau tepat dua request, tetap dua kolom seperti sebelumnya. */
        .pending-grid:has(> .request:nth-child(2):last-child) {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        }

        /* Samakan lebar dan posisi konten dengan halaman Verifikasi Akun. */
        main {
            width: min(1320px, calc(100% - 32px)) !important;
            max-width: none !important;
            margin-left: auto !important;
            margin-right: auto !important;
            padding-top: 31px !important;
            padding-bottom: 38px !important;
        }

        @media (max-width: 1100px) {
            .pending-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            }
        }

        @media (max-width: 720px) {
            .pending-grid,
            .pending-grid:has(> .request:nth-child(2):last-child) {
                grid-template-columns: 1fr !important;
            }

            main {
                width: calc(100% - 28px) !important;
                padding-top: 23px !important;
            }
        }
    </style>

    <style id="simrs-access-brand-logo-fix">
        .brand-logo {
            width: 42px;
            height: 42px;
            flex: 0 0 42px;
            object-fit: contain;
            display: block;
            border-radius: 50%;
            background: #fff;
        }

        @media (max-width: 700px) {
            .brand-logo {
                width: 38px;
                height: 38px;
                flex-basis: 38px;
            }
        }
    </style>

    <style id="arsita-cuti-theme">
        :root {
            --arsita-coklat-tua:#6f2f10;
            --arsita-coklat:#8a3f1b;
            --arsita-coklat-muda:#b87345;
            --arsita-cream:#fff8f1;
            --arsita-cream-2:#f4eadf;
            --arsita-border:#ead5c3;
            --arsita-text:#2e1b12;
            --arsita-muted:#7a6254;
            --arsita-shadow:0 18px 45px rgba(78,38,13,.14);
        }

        body {
            background:radial-gradient(circle at top right,rgba(184,115,69,.22),transparent 360px),linear-gradient(180deg,#f7efe6 0%,#fffaf5 48%,#f5eadf 100%) !important;
            color:var(--arsita-text) !important;
        }

        .arsita-admin-header {
            position:relative;
            min-height:125px;
            padding:22px 28px;
            display:flex;
            align-items:center;
            justify-content:space-between;
            overflow:hidden;
            color:#fff;
            background:linear-gradient(135deg,#542008 0%,#7c3516 48%,#9b542d 100%);
            border-radius:0 0 28px 28px;
            box-shadow:0 18px 45px rgba(83,37,12,.25);
        }
        .arsita-admin-header::before,.arsita-admin-header::after {
            content:"";position:absolute;border-radius:50%;pointer-events:none;background:rgba(255,255,255,.10);
        }
        .arsita-admin-header::before { width:320px;height:320px;top:-220px;right:-65px; }
        .arsita-admin-header::after { width:210px;height:210px;left:-110px;bottom:-150px; }

        .arsita-header-brand { position:relative;z-index:2;width:170px;display:flex;align-items:center;justify-content:flex-start; }
        .arsita-header-brand img {
            display:block;width:auto;max-width:125px;max-height:65px;object-fit:contain;
            animation:arsitaFloatingLogo 3s ease-in-out infinite;
        }
        @keyframes arsitaFloatingLogo {
            0%,100% { transform:translateY(0);filter:drop-shadow(0 5px 8px rgba(0,0,0,.15)); }
            50% { transform:translateY(-8px);filter:drop-shadow(0 12px 12px rgba(0,0,0,.22)); }
        }

        .arsita-header-title {
            position:absolute;z-index:2;left:50%;top:50%;transform:translate(-50%,-50%);text-align:center;white-space:nowrap;
        }
        .arsita-header-title h1 { margin:0;color:#fff;font-size:25px;line-height:1.2;font-weight:900;letter-spacing:-.4px; }
        .arsita-header-title h5 { margin:8px 0 0;color:rgba(255,255,255,.82);font-size:12px;line-height:1.4;font-weight:500; }
        .arsita-header-role {
            display:inline-flex;align-items:center;gap:5px;margin-left:6px;padding:5px 9px;border-radius:999px;
            color:#fff;background:rgba(255,255,255,.13);border:1px solid rgba(255,255,255,.20);font-size:10px;font-weight:800;
        }

        .arsita-header-actions { position:relative;z-index:3;margin-left:auto;display:flex;align-items:center;justify-content:flex-end;gap:9px; }
        .arsita-header-btn {
            width:40px;height:40px;padding:0;display:inline-flex;align-items:center;justify-content:center;gap:0;overflow:hidden;white-space:nowrap;
            border-radius:13px;color:#fff;background:rgba(255,255,255,.13);border:1px solid rgba(255,255,255,.24);text-decoration:none;
            font-size:11.5px;font-weight:800;box-shadow:0 8px 20px rgba(53,21,7,.12);
            transition:width .3s ease,padding .3s ease,gap .3s ease,background .2s ease,color .2s ease,transform .2s ease;
        }
        .arsita-header-btn span { max-width:0;opacity:0;overflow:hidden;transform:translateX(-6px);transition:max-width .3s ease,opacity .2s ease,transform .3s ease; }
        .arsita-header-btn.dashboard:hover { width:108px;padding:0 14px;gap:7px;color:#713012;background:#fff;transform:translateY(-2px); }
        .arsita-header-btn.logout:hover { width:100px;padding:0 14px;gap:7px;color:#fff;background:#b42318;transform:translateY(-2px); }
        .arsita-header-btn:hover span { max-width:65px;opacity:1;transform:translateX(0); }
        .arsita-header-btn:active { transform:scale(.96); }

        .arsita-content {
            width:min(1240px,calc(100% - 40px)) !important;
            max-width:1240px !important;
            margin:0 auto !important;
            padding:22px 0 36px !important;
        }
        .arsita-tabs {
            margin:0 0 20px !important;padding:6px !important;border:1px solid rgba(138,63,27,.14) !important;
            border-radius:16px !important;background:rgba(255,252,248,.94) !important;box-shadow:0 10px 28px rgba(78,38,13,.06) !important;
        }
        .arsita-tabs a { border-radius:11px !important; }
        .arsita-context-row { display:flex;justify-content:flex-end;align-items:center;margin:0 0 14px; }

        .panel,.summary-card,.filter-panel {
            border-color:rgba(138,63,27,.14) !important;
            background:rgba(255,252,248,.94) !important;
        }
        .panel { border-radius:18px !important;box-shadow:var(--arsita-shadow) !important; }
        .summary-card { border-radius:18px !important;box-shadow:0 10px 28px rgba(78,38,13,.07) !important; }

        @media (max-width:700px) {
            .arsita-admin-header { min-height:105px;padding:16px 14px;border-radius:0 0 22px 22px; }
            .arsita-header-brand { width:60px; }
            .arsita-header-brand img { max-width:58px;max-height:48px; }
            .arsita-header-title { max-width:calc(100% - 160px); }
            .arsita-header-title h1 { font-size:16px; }
            .arsita-header-title h5 { margin-top:5px;font-size:9px; }
            .arsita-header-role { margin-left:3px;padding:3px 6px;font-size:8px; }
            .arsita-header-actions { gap:5px; }
            .arsita-header-btn,.arsita-header-btn.dashboard:hover,.arsita-header-btn.logout:hover { width:35px;height:35px;padding:0;gap:0;border-radius:11px; }
            .arsita-header-btn span { display:none; }
            .arsita-content { width:calc(100% - 24px) !important;padding:16px 0 30px !important; }
        }
    </style>

</head>
<body>
<!-- UI only: retain the existing approval DOM and handlers for later reactivation. -->
<main class="arsita-content">
    <section class="panel" style="padding:28px;margin-top:24px">
        <span class="heading-icon"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i></span>
        <h1>Akses SIMRS melalui ARSITA</h1>
        <p>Buka menu Akses SIMRS di ARSITA pada ponsel, lalu pindai QR di komputer.</p>
        <a class="secondary" href="<?= $escape(site_url('admin/dashboard')) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Kembali ke dashboard</a>
    </section>
</main>
<div id="simrs-manual-ui" hidden style="display:none !important">
<div class="page-shell">
    <header class="arsita-admin-header">
        <div class="arsita-header-brand"><img src="<?= $escape(base_url('assets/image/logo-arsita.png')) ?>" alt="Logo ARSITA"></div>
        <div class="arsita-header-title">
            <h1>Persetujuan Akses SIMRS</h1>
            <h5>Halo, <?= $escape($admin_name) ?><span class="arsita-header-role"><i class="fa-solid fa-user-shield" aria-hidden="true"></i><?= $escape($admin_role) ?></span></h5>
        </div>
        <div class="arsita-header-actions">
            <a class="arsita-header-btn dashboard" href="<?= $escape(site_url('admin/dashboard')) ?>" title="Dashboard"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>Dashboard</span></a>
            <a class="arsita-header-btn logout" href="<?= $escape(site_url('admin/login/logout')) ?>" title="Logout"><i class="fa-solid fa-power-off" aria-hidden="true"></i><span>Logout</span></a>
        </div>
    </header>
    <main class="arsita-content">
        <div class="arsita-context-row"><span class="duration-chip"><i class="fa-regular fa-clock" aria-hidden="true"></i> Akses maksimal 1 jam</span></div>
        <nav class="page-nav arsita-tabs" aria-label="Menu akses SIMRS"><a class="active" aria-current="page" href="<?= $escape(site_url('admin/simrs_access')) ?>"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Persetujuan akses</a><?php if (!$approval_only): ?><a href="<?= $escape(site_url('admin/simrs_account_verification')) ?>"><i class="fa-solid fa-user-check" aria-hidden="true"></i> Verifikasi akun</a><?php endif; ?></nav>
        <section class="summary" aria-label="Ringkasan daftar permintaan">
            <article class="summary-card"><span class="summary-icon waiting"><i class="fa-regular fa-hourglass-half" aria-hidden="true"></i></span><div><strong id="summaryPending">0</strong><span><?= $approval_only ? 'Menunggu keputusan petugas' : 'Menunggu keputusan SDM' ?></span></div></article>
            <article class="summary-card"><span class="summary-icon approved"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span><div><strong id="summaryApproved">0</strong><span>Disetujui, menunggu login</span></div></article>
            <article class="summary-card"><span class="summary-icon consumed"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i></span><div><strong id="summaryConsumed">0</strong><span>Sudah digunakan · dalam riwayat</span></div></article>
        </section>
        <div id="schemaNotice" class="notice error" <?= $ready ? 'hidden' : '' ?>><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><div>Layanan persetujuan belum siap. Hubungi pengelola sistem untuk memeriksa pengaturan.<details><summary>Petunjuk penyiapan</summary><p>Periksa tabel permintaan manual. Berkas SQL: <code>database/simrs_access_manual_requests.sql</code>.</p></details></div></div>
        <div id="notice" class="notice" role="status" aria-live="polite" hidden></div>
        <section class="panel pending-panel" aria-labelledby="pendingTitle">
            <div class="panel-heading"><div class="heading-copy"><span class="heading-icon"><i class="fa-regular fa-hourglass-half" aria-hidden="true"></i></span><div><h2 id="pendingTitle">Menunggu keputusan <span id="pendingCount" class="count">0</span></h2><small id="refreshStatus">Daftar diperbarui otomatis setiap 10 detik.</small></div></div><button id="refreshButton" type="button" class="secondary"><i class="fa-solid fa-rotate-right" aria-hidden="true"></i> Perbarui daftar</button></div>
            <div id="pending" class="pending-grid"></div>
            <div id="emptyPending" class="empty" hidden><span class="empty-icon"><i class="fa-regular fa-circle-check" aria-hidden="true"></i></span><strong>Semua permintaan sudah ditangani</strong><p>Permintaan baru dari dokter akan muncul otomatis di sini.</p></div>
        </section>
        <section class="panel history-panel" aria-labelledby="historyTitle">
            <div class="panel-heading"><div class="heading-copy"><span class="heading-icon"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span><div><h2 id="historyTitle">Riwayat permintaan</h2><small>50 permintaan terakhir. Izin yang sudah dipakai ditandai “Sudah digunakan”.</small></div></div><span id="historyCount" class="count"></span></div>
            <div class="history-filters"><label class="search-field"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="sr-only">Cari di riwayat</span><input id="historySearch" type="search" placeholder="Cari dokter, akun, atau modul…" autocomplete="off"></label><label class="status-field"><i class="fa-solid fa-filter" aria-hidden="true"></i><span class="sr-only">Status riwayat</span><select id="historyStatus"><option value="all">Semua status</option><option value="approved">Disetujui</option><option value="consumed">Sudah digunakan</option><option value="rejected">Ditolak</option><option value="cancelled">Dibatalkan</option><option value="expired">Kedaluwarsa</option></select></label></div>
            <div class="table-wrap"><table><thead><tr><th scope="col"><i class="fa-solid fa-user-doctor" aria-hidden="true"></i> Dokter &amp; akun</th><th scope="col"><i class="fa-solid fa-layer-group" aria-hidden="true"></i> Modul &amp; unit</th><th scope="col"><i class="fa-solid fa-circle-half-stroke" aria-hidden="true"></i> Status</th><th id="decisionColumn" scope="col"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> <?= $approval_only ? 'Keputusan petugas' : 'Keputusan SDM' ?></th><th scope="col"><i class="fa-regular fa-clock" aria-hidden="true"></i> Waktu</th></tr></thead><tbody id="history"></tbody></table></div>
        </section>
        <p class="footnote"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Persetujuan diberikan setelah identitas dokter diperiksa langsung. Akses SIMRS terpisah dari presensi pegawai.</p>
    </main>
</div>
<div id="decisionOverlay" class="overlay" hidden>
    <section class="dialog" role="dialog" aria-modal="true" aria-labelledby="decisionTitle" aria-describedby="decisionContext">
        <button id="dialogClose" class="dialog-close" type="button" aria-label="Tutup dialog"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        <div class="dialog-icon"><i id="decisionIcon" class="fa-solid fa-user-check" aria-hidden="true"></i></div><span id="decisionEyebrow" class="eyebrow"><?= $approval_only ? 'PERSETUJUAN AKSES' : 'PERSETUJUAN SDM' ?></span>
        <h2 id="decisionTitle"></h2><p id="decisionContext" class="dialog-context"></p><p id="decisionRequest" class="reason"></p>
        <div id="decisionTolerance" class="tolerance-summary" hidden></div>
        <form id="decisionForm">
            <label for="decisionNote" class="field-label">Catatan keputusan <small>Wajib · maksimal 500 karakter</small></label>
            <textarea id="decisionNote" name="decision_note" maxlength="500" required placeholder="Tulis hasil pemeriksaan identitas atau alasan penolakan…"></textarea>
            <label id="identityLabel" class="identity"><input id="identityConfirmed" type="checkbox" value="1"><span><strong>Identitas dokter sudah diperiksa</strong>Saya memastikan identitas dokter secara langsung dan permintaan sesuai dengan akunnya.</span></label>
            <p id="doctorSessionNotice" class="notice" hidden>Jika ada sesi aktif di perangkat lain, dokter yang mengonfirmasi pemindahan akses di halaman SIMRS setelah persetujuan ini.</p>
            <div id="dialogError" class="dialog-error" role="alert" hidden></div>
            <div class="dialog-actions"><button id="cancelDecision" type="button" class="secondary"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal</button><button id="submitDecision" class="primary" type="submit"><i class="fa-solid fa-check" aria-hidden="true"></i> Simpan keputusan</button></div>
        </form>
    </section>
</div>
</div>
<script src="<?= $escape(base_url('assets/js/simrs_tolerance.js?v=20261026_assistance_status')) ?>"></script>
<script>
(function () {
    'use strict';
    var state = <?= json_encode($initial, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?: '{}' ?>;
    var dataUrl = <?= json_encode(site_url('admin/simrs_access/data'), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    var decisionUrl = <?= json_encode(site_url('admin/simrs_access/decide'), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    var selected = null, busy = false, refreshing = false, lastFocus = null, offset = state.server_time * 1000 - Date.now();
    var nodes = {};
    ['schemaNotice','notice','pending','pendingCount','emptyPending','history','refreshStatus','refreshButton','decisionOverlay','decisionTitle','decisionContext','decisionForm','decisionNote','identityLabel','identityConfirmed','doctorSessionNotice','dialogError','cancelDecision','submitDecision','summaryPending','summaryApproved','summaryConsumed','historySearch','historyStatus','historyCount','decisionIcon','decisionEyebrow','decisionRequest','dialogClose','decisionColumn'].forEach(function (id) { nodes[id] = document.getElementById(id); });
    var decisionColumnLabel = nodes.decisionColumn.textContent.trim() || 'Keputusan SDM';
    var approvalEyebrow = nodes.decisionEyebrow.textContent.trim() || 'PERSETUJUAN SDM';
    function element(tag, text, className) { var item = document.createElement(tag); if (text !== undefined) item.textContent = text; if (className) item.className = className; return item; }
    function icon(name) { var item = element('i', undefined, 'fa-solid ' + name); item.setAttribute('aria-hidden','true'); return item; }
    function iconText(node, name, text) { node.textContent=''; node.appendChild(icon(name)); node.appendChild(document.createTextNode(' '+text)); return node; }
    function label(value) { return value === null || value === undefined || value === '' ? '—' : String(value); }
    function timestamp(value) { return label(value); }
    function statusLabel(status) { return ({pending:'Menunggu',approved:'Disetujui',rejected:'Ditolak',cancelled:'Dibatalkan',consumed:'Sudah digunakan',expired:'Kedaluwarsa'})[status] || label(status); }
    function showNotice(message, kind) { iconText(nodes.notice,kind==='error'?'fa-circle-exclamation':kind==='success'?'fa-circle-check':'fa-circle-info',message); nodes.notice.className = 'notice' + (kind ? ' ' + kind : ''); nodes.notice.hidden = !message; }
    function addPair(list, term, value, symbol) { var pair=element('div'); var name=element('dt'); iconText(name,symbol,term); pair.appendChild(name); pair.appendChild(element('dd',label(value))); list.appendChild(pair); }
    function displayStatus(row) {
        var status=row.display_status || row.status;
        if ((row.status==='pending' || row.status==='approved') && row.request_expires_epoch && row.request_expires_epoch*1000<=Date.now()+offset) return 'expired';
        return status;
    }
    function validPending(row) { return state.ready && row.status === 'pending' && row.request_expires_epoch * 1000 > Date.now() + offset; }
    function toleranceInfo(row) { return window.SimrsTolerance ? window.SimrsTolerance.presentation(row.tolerance) : {available:false,label:'Informasi toleransi belum tersedia',detail:'Muat ulang untuk memeriksa penggunaan toleransi.'}; }
    function canApprove(row) { return !Object.prototype.hasOwnProperty.call(row,'tolerance') || (toleranceInfo(row).available && toleranceInfo(row).allowed === true); }
    function toleranceContent(container,row) {
        container.textContent=''; container.hidden=!Object.prototype.hasOwnProperty.call(row,'tolerance'); if(container.hidden)return;
        var info=toleranceInfo(row); container.appendChild(iconText(element('strong'),'fa-mobile-screen-button','Penggunaan Bantuan Login'));
        container.appendChild(element('p',info.available?info.periodLabel+' · '+info.label:info.label,'tolerance-usage')); container.classList.toggle('has-violations',info.available && info.violations>0);
        if(info.available){container.appendChild(element('p','Toleransi '+Math.min(7,info.used)+' hari · Pelanggaran '+info.violations+' hari','tolerance-usage'));}
        if(info.available){var meter=element('progress');meter.max=100;meter.value=info.percent;meter.setAttribute('aria-label','Penggunaan toleransi '+info.percent+'%');container.appendChild(meter);}
        container.appendChild(element('p',info.detail,'meta'));
    }
    function render() {
        nodes.schemaNotice.hidden = Boolean(state.ready); nodes.pending.textContent = ''; nodes.history.textContent = '';
        var pending = Array.isArray(state.requests) ? state.requests : []; var history = Array.isArray(state.history) ? state.history : [];
        nodes.pendingCount.textContent = String(pending.length); nodes.emptyPending.hidden = pending.length > 0;
        nodes.summaryPending.textContent=String(pending.length);
        nodes.summaryApproved.textContent=String(history.filter(function(row){return displayStatus(row)==='approved';}).length);
        nodes.summaryConsumed.textContent=String(history.filter(function(row){return row.status==='consumed';}).length);
        pending.forEach(function (row) {
            var card = element('article', undefined, 'request');
            var heading=element('div',undefined,'request-heading'), avatar=element('span',undefined,'request-avatar'), copy=element('div'); avatar.appendChild(icon('fa-user-doctor'));
            copy.appendChild(element('h3',label(row.nama_dokter))); copy.appendChild(iconText(element('p',undefined,'meta'),'fa-user',label(row.nama_user)));
            heading.appendChild(avatar);heading.appendChild(copy);card.appendChild(heading);
            var body=element('div',undefined,'request-body'), description=element('div',undefined,'request-reason');
            var details = element('dl'); addPair(details,'Modul',row.nama_modul || ('ID ' + row.modul_id),'fa-layer-group'); addPair(details,'Unit',row.nama_unit,'fa-hospital'); addPair(details,'Ruang',row.nama_ruang,'fa-door-open'); body.appendChild(details);
            description.appendChild(iconText(element('strong'),'fa-comment-dots','Alasan permintaan')); description.appendChild(element('div',label(row.reason),'reason'));
            description.appendChild(iconText(element('p',undefined,'meta'),'fa-clock','Diajukan: ' + timestamp(row.requested_at)));
            description.appendChild(iconText(element('p',undefined,'deadline'),'fa-hourglass-half','Batas keputusan: ' + timestamp(row.request_expires_at)));
            body.appendChild(description);var tolerance=element('div',undefined,'tolerance-summary');toleranceContent(tolerance,row);body.appendChild(tolerance);card.appendChild(body);
            var actions = element('div',undefined,'actions');
            [['approve','Periksa & setujui','primary','fa-user-check'],['reject','Tolak permintaan','reject','fa-xmark']].forEach(function (action) {
                var button = iconText(element('button',undefined,action[2]),action[3],action[1]); button.type='button'; button.disabled=!validPending(row) || (action[0]==='approve' && !canApprove(row));
                if(action[0]==='approve' && !canApprove(row)){button.title=toleranceInfo(row).detail;}
                button.setAttribute('data-action',action[0]);button.setAttribute('data-request-id',String(row.id));
                button.addEventListener('click',function () { openDecision(row,action[0]); }); actions.appendChild(button);
            }); card.appendChild(actions); nodes.pending.appendChild(card);
        });
        var search=nodes.historySearch.value.trim().toLocaleLowerCase('id-ID'), statusFilter=nodes.historyStatus.value || 'all';
        var visibleHistory=history.filter(function(row){return (statusFilter==='all' || displayStatus(row)===statusFilter) && (!search || [row.nama_dokter,row.nama_user,row.nama_modul,row.nama_unit,row.nama_ruang].join(' ').toLocaleLowerCase('id-ID').indexOf(search)!==-1);});
        nodes.historyCount.textContent=String(visibleHistory.length)+' permintaan';
        visibleHistory.forEach(function (row) {
            var tr = element('tr'); var doctor = element('td',label(row.nama_dokter)); doctor.appendChild(element('p',label(row.nama_user),'meta')); tr.appendChild(doctor);
            var module = element('td',label(row.nama_modul || ('ID ' + row.modul_id))); module.appendChild(element('p',label(row.nama_unit) + ' / ' + label(row.nama_ruang),'meta')); tr.appendChild(module);
            var status = element('td'), effective=displayStatus(row); status.appendChild(iconText(element('span',undefined,'badge '+effective),({approved:'fa-circle-check',consumed:'fa-right-to-bracket',rejected:'fa-circle-xmark',cancelled:'fa-ban',expired:'fa-clock'})[effective] || 'fa-hourglass-half',statusLabel(effective))); tr.appendChild(status);
            var decision = element('td',label(row.decided_by_name)); decision.appendChild(element('p',label(row.decision_note),'meta')); tr.appendChild(decision);
            var time = element('td',timestamp(row.requested_at)); if (row.access_expires_at) time.appendChild(element('p','Akses hingga ' + timestamp(row.access_expires_at),'meta')); if (row.consumed_at) time.appendChild(element('p','Digunakan ' + timestamp(row.consumed_at),'meta')); tr.appendChild(time); nodes.history.appendChild(tr);
            [doctor,module,status,decision,time].forEach(function(cell,index){cell.setAttribute('data-label',['Dokter & akun','Modul & unit','Status',decisionColumnLabel,'Waktu'][index]);});
        });
        if (!visibleHistory.length) { var tr=element('tr'), td=element('td',history.length?'Tidak ada permintaan sesuai pencarian.':'Belum ada riwayat.','muted history-empty'); td.colSpan=5; tr.appendChild(td); nodes.history.appendChild(tr); }
    }
    function openDecision(row,decision) {
        if (!validPending(row)) return;
        if(decision==='approve' && !canApprove(row))return;
        selected={row:row,decision:decision}; lastFocus=document.activeElement; nodes.decisionForm.reset(); nodes.dialogError.hidden=true;
        nodes.decisionTitle.textContent=decision==='approve'?'Setujui akses selama satu jam':'Tolak permintaan akses';
        nodes.decisionIcon.className='fa-solid '+(decision==='approve'?'fa-user-check':'fa-user-xmark');
        nodes.decisionEyebrow.textContent=decision==='approve'?approvalEyebrow:'PENOLAKAN AKSES';
        nodes.decisionRequest.textContent='Alasan: '+label(row.reason);
        nodes.decisionContext.textContent=label(row.nama_dokter)+' · '+label(row.nama_user)+' · '+label(row.nama_modul || ('Modul ' + row.modul_id));
        toleranceContent(document.getElementById('decisionTolerance'),row);
        nodes.identityLabel.hidden=decision!=='approve'; nodes.identityConfirmed.required=decision==='approve';
        nodes.doctorSessionNotice.hidden=decision!=='approve';
        iconText(nodes.submitDecision,decision==='approve'?'fa-check':'fa-xmark',decision==='approve'?'Setujui akses':'Tolak permintaan'); nodes.decisionOverlay.hidden=false; document.body.style.overflow='hidden'; nodes.decisionNote.focus();
    }
    function closeDecision() { if(busy)return; nodes.decisionOverlay.hidden=true;document.body.style.overflow=''; selected=null; if(lastFocus)lastFocus.focus(); }
    async function request(url,options) {
        var response=await fetch(url,Object.assign({credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}},options||{}));
        var result; try { result=await response.json(); } catch(error) { throw new Error('Sesi atau layanan tidak tersedia. Muat ulang halaman dan login admin bila diperlukan.'); }
        if((response.status===401 || response.status===403) && ['AUTH_REQUIRED','AUTH_CHANGED','FORBIDDEN'].indexOf(result.code)>=0){
            var proposed=result.data && result.data.login_url || result.login_url;
            try{var base=new URL(dataUrl,window.location.href),fallback=base.href.replace(/\/simrs_access\/data(?:[?#].*)?$/,'/login'),target=new URL(proposed || fallback,window.location.href);if(target.origin===window.location.origin && !target.username && !target.password && /^https?:$/.test(target.protocol)){window.location.replace(target.href);}}catch(ignored){}
        }
        if(!response.ok || !result.status){var failure=new Error(result.message || 'Permintaan gagal. Silakan coba kembali.');failure.data=result.data;throw failure;} return result.data;
    }
    async function refresh() {
        if(refreshing || busy)return; refreshing=true; nodes.refreshButton.disabled=true;
        try { state=await request(dataUrl); offset=state.server_time*1000-Date.now(); render(); nodes.refreshStatus.textContent='Terakhir diperbarui '+new Date().toLocaleTimeString('id-ID')+' · otomatis setiap 10 detik'; }
        catch(error) { nodes.refreshStatus.textContent='Daftar belum dapat diperbarui.'; showNotice(error.message,'error'); }
        finally { refreshing=false; nodes.refreshButton.disabled=false; }
    }
    nodes.decisionForm.addEventListener('submit',async function(event) {
        event.preventDefault(); if(busy || !selected)return;
        if(!validPending(selected.row)){nodes.dialogError.textContent='Permintaan telah kedaluwarsa. Tutup dan perbarui daftar.';nodes.dialogError.hidden=false;return;}
        if(selected.decision==='approve' && !canApprove(selected.row)){nodes.dialogError.textContent=toleranceInfo(selected.row).detail;nodes.dialogError.hidden=false;return;}
        if(!nodes.decisionForm.reportValidity())return;
        var body=new URLSearchParams(); body.set('csrf_token',state.csrf_token); if(typeof document.querySelector==='function'){var csrfNameMeta=document.querySelector('meta[name="ci-csrf-name"]'), csrfHashMeta=document.querySelector('meta[name="ci-csrf-hash"]'); if(csrfNameMeta && csrfHashMeta && csrfNameMeta.content) body.set(csrfNameMeta.content, csrfHashMeta.content);} body.set('request_id',selected.row.id);body.set('decision',selected.decision);body.set('decision_note',nodes.decisionNote.value.trim());body.set('identity_confirmed',nodes.identityConfirmed.checked?'1':'0');
        busy=true;nodes.submitDecision.disabled=true;nodes.cancelDecision.disabled=true;nodes.dialogClose.disabled=true;nodes.dialogError.hidden=true;
        try { await request(decisionUrl,{method:'POST',body:body}); busy=false;closeDecision();showNotice('Keputusan berhasil disimpan. Dokter dapat memeriksa halaman login SIMRS.','success');await refresh(); }
        catch(error) { nodes.dialogError.textContent=error.message;nodes.dialogError.hidden=false; }
        finally { busy=false;nodes.submitDecision.disabled=false;nodes.cancelDecision.disabled=false;nodes.dialogClose.disabled=false; }
    });
    nodes.cancelDecision.addEventListener('click',closeDecision);nodes.refreshButton.addEventListener('click',refresh);
    nodes.dialogClose.addEventListener('click',closeDecision);
    nodes.decisionOverlay.addEventListener('click',function(event){if(event.target===nodes.decisionOverlay)closeDecision();});
    nodes.historySearch.addEventListener('input',render);nodes.historyStatus.addEventListener('change',render);
    document.addEventListener('keydown',function(event){if(nodes.decisionOverlay.hidden)return;if(event.key==='Escape'){event.preventDefault();closeDecision();}if(event.key==='Tab'){var controls=Array.prototype.filter.call(nodes.decisionOverlay.querySelectorAll('button,textarea,input'),function(item){return !item.disabled && item.offsetParent!==null;});var first=controls[0],last=controls[controls.length-1];if(event.shiftKey && document.activeElement===first){event.preventDefault();last.focus();}else if(!event.shiftKey && document.activeElement===last){event.preventDefault();first.focus();}}});
    document.addEventListener('visibilitychange',function(){if(!document.hidden)refresh();});
    setInterval(function(){if(!document.hidden && nodes.decisionOverlay.hidden)refresh();},10000);render();
})();
</script>
</body>
</html>
