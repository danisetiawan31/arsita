<?php

defined('BASEPATH') or exit('No direct script access allowed');

$escape = function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };

$session_role = $this->session->userdata('role');
$admin_role = is_string($session_role) && trim($session_role) !== '' ? ucfirst(strtolower(trim($session_role))) : 'Admin';

$source = isset($initial) && is_array($initial) ? $initial : array();

$page_data = array('ready' => !empty($source['ready']),

    'setup_message' => isset($source['setup_message']) ? (string) $source['setup_message'] : '',

    'csrf_token' => isset($source['csrf_token']) ? (string) $source['csrf_token'] : '',

    'rows' => array(), 'pagination' => isset($source['pagination']) ? $source['pagination'] : array(),

    'summary' => isset($source['summary']) ? $source['summary'] : array());

// Serialize only the fields used by this page. Full NIK and matching candidates are not needed in the browser.

foreach (isset($source['rows']) && is_array($source['rows']) ? $source['rows'] : array() as $source_row) {

    $row = array();

    foreach (array('karyawan_id', 'nama', 'nik_masked', 'pegawai_id_simrs', 'status', 'status_label', 'message', 'can_verify', 'qr_required', 'policy_version', 'policy_available', 'can_update_policy') as $field) {

        $row[$field] = isset($source_row[$field]) ? $source_row[$field] : null;

    }

    $page_data['rows'][] = $row;

}

$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;

?>

<!doctype html>

<html lang="id">

<head>

    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Verifikasi Akun SIMRS - ARSITA</title>

    <link rel="icon" href="<?= $escape(base_url('assets/image/favicon.ico')) ?>" type="image/x-icon">

    <link rel="stylesheet" href="<?= $escape(base_url('assets/vendor/fontawesome-6.5.2/css/all.min.css')) ?>">

    <style>

        :root { --brown-dark:#5f260d; --brown:#8a3f1b; --brown-light:#b87345; --cream:#fff8f1; --cream-soft:#f5e8dc; --border:#ead5c3; --text:#2e1b12; --muted:#7a6254; --success:#0f7a3b; --success-soft:#e9f8ef; --danger:#b42318; --danger-soft:#fff0ed; --shadow:0 18px 45px rgba(78,38,13,.10); }

        * { box-sizing:border-box; } [hidden] { display:none!important; }

        body { margin:0; min-height:100vh; font-family:Arial,sans-serif; color:var(--text); background:radial-gradient(circle at top right,rgba(184,115,69,.24),transparent 390px),linear-gradient(180deg,#f7efe6 0%,#fffaf5 48%,#f5eadf 100%); }

        button,input,select { font:inherit; } button,a,input,select { -webkit-tap-highlight-color:transparent; }

        button:focus-visible,a:focus-visible,input:focus-visible,select:focus-visible { outline:3px solid #ce8b5c; outline-offset:3px; }

        .header { position:relative; min-height:125px; padding:22px 28px; display:flex; align-items:center; justify-content:space-between; gap:24px; overflow:hidden; color:#fff; background:linear-gradient(135deg,#542008 0%,#7c3516 48%,#9b542d 100%); border-radius:0 0 28px 28px; box-shadow:0 18px 45px rgba(83,37,12,.25); }

        .header::before,.header::after { content:""; position:absolute; border-radius:50%; pointer-events:none; background:rgba(255,255,255,.10); }

        .header::before { width:320px; height:320px; top:-220px; right:-65px; } .header::after { width:210px; height:210px; left:-110px; bottom:-150px; }

        .header-brand,.header-title,.header-actions { position:relative; z-index:1; }

        .header-brand { flex:0 0 170px; } .header-brand img { display:block; width:auto; max-width:125px; max-height:65px; object-fit:contain; }

        .header-title { text-align:center; flex:1; } .header-title h1 { margin:0; font-size:25px; line-height:1.25; font-weight:900; letter-spacing:-.4px; }

        .header-title p { margin:8px 0 0; font-size:12px; line-height:1.5; color:#f2dfd2; }

        .header-role { display:inline-flex; align-items:center; gap:5px; margin-left:6px; padding:4px 9px; border-radius:99px; color:#fff; background:rgba(255,255,255,.13); border:1px solid rgba(255,255,255,.2); font-size:10px; font-weight:800; }

        .header-actions { flex:0 0 170px; display:flex; justify-content:flex-end; }

        .back-link { display:inline-flex; align-items:center; gap:8px; padding:12px 14px; border-radius:13px; color:#fff; background:rgba(255,255,255,.13); border:1px solid rgba(255,255,255,.24); text-decoration:none; font-size:12px; font-weight:700; transition:*background* .2s,transform .2s; }

        .back-link:hover { color:var(--brown-dark); background:#fff; transform:translateY(-2px); }

        svg { width:18px; height:18px; flex-shrink:0; vertical-align:middle; }

        .container { width:min(1320px,100%); margin:28px auto 0; padding:0 28px 36px; }

        .intro { margin:0 0 22px; color:var(--muted); font-size:14px; line-height:1.7; }

        .summary { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:17px; margin-bottom:22px; }

        .summary-card { display:flex; align-items:center; gap:15px; padding:22px; border:1px solid var(--border); border-radius:20px; background:#fff; box-shadow:0 8px 24px rgba(78,38,13,.05); }

        .summary-icon { width:48px; height:48px; flex-shrink:0; display:grid; place-items:center; border-radius:15px; background:var(--cream-soft); color:var(--brown); }

        .summary-icon svg { width:23px; height:23px; } .summary-icon.success { color:var(--success); background:var(--success-soft); }

        .summary-value { font-size:27px; font-weight:800; line-height:1.15; } .summary-label { margin-top:6px; color:var(--muted); font-size:12px; line-height:1.5; }

        .panel { background:#fff; border:1px solid var(--border); border-radius:20px; box-shadow:var(--shadow); }

        .filter-panel { padding:22px; margin-bottom:22px; }

        .filter-grid { display:grid; grid-template-columns:minmax(220px,1.7fr) minmax(190px,1fr) auto; align-items:end; gap:18px; }

        .field label { display:block; margin-bottom:8px; font-size:12px; font-weight:700; color:var(--brown-dark); }

        .field input,.field select { width:100%; min-height:44px; padding:11px 13px; border:1px solid var(--border); border-radius:11px; background:#fff; color:var(--text); font-size:13px; }

        .field input::placeholder { color:#a28a7b; } .filter-actions { display:flex; gap:9px; }

        .btn { display:inline-flex; align-items:center; justify-content:center; gap:7px; min-height:42px; padding:11px 15px; border:1px solid var(--border); border-radius:11px; color:var(--brown-dark); background:var(--cream); cursor:pointer; text-decoration:none; font-size:12px; font-weight:700; white-space:nowrap; transition:*background* .15s,box-shadow .15s; }

        .btn:hover { background:var(--cream-soft); } .btn-primary { border-color:var(--brown); background:linear-gradient(135deg,#8a3f1b,#a05730); color:#fff; box-shadow:0 5px 12px rgba(138,63,27,.15); }

        .btn-primary:hover { background:var(--brown-dark); } .btn:disabled { opacity:.5; cursor:not-allowed; box-shadow:none; }

        .notice { display:flex; align-items:flex-start; gap:11px; padding:16px 19px; margin:0 0 20px; border:1px solid #ebce9d; border-radius:14px; color:#82551c; background:#fff7e7; font-size:13px; line-height:1.7; overflow-wrap:anywhere; }

        .notice svg { margin-top:2px; } .notice.success { color:#23633c; background:var(--success-soft); border-color:#bdddc8; } .notice.error { color:#942c22; background:var(--danger-soft); border-color:#ebc0b8; }

        .table-heading { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px; padding:20px 22px; }

        h2 { margin:0; font-size:17px; color:var(--brown-dark); } .table-heading p { margin:7px 0 0; color:var(--muted); font-size:12px; line-height:1.6; }

        .table-wrap { width:100%; overflow-x:auto; border-top:1px solid var(--border); }

        table { width:100%; border-collapse:collapse; text-align:left; font-size:13px; } th,td { padding:16px 20px; border-bottom:1px solid #f0e4d9; vertical-align:middle; }

        th { color:var(--brown-dark); background:var(--cream); font-size:11px; letter-spacing:.03em; text-transform:uppercase; white-space:nowrap; }

        tbody tr:last-child td { border-bottom:none; } tbody tr:hover { background:#fffdf9; } .number { width:58px; color:var(--muted); }

        .doctor-name { min-width:190px; max-width:300px; font-weight:700; line-height:1.6; overflow-wrap:anywhere; } .nik { font-family:Consolas,monospace; font-size:13px; letter-spacing:.04em; white-space:nowrap; }

        .mapping { white-space:nowrap; } .subtext { margin:5px 0 0; max-width:280px; color:var(--muted); font-size:11px; font-weight:400; line-height:1.6; }

        .badge { display:inline-flex; align-items:center; gap:5px; padding:6px 9px; border-radius:8px; font-size:11px; font-weight:700; white-space:nowrap; background:var(--cream-soft); color:var(--brown-dark); }

        .badge.mapped { color:var(--success); background:var(--success-soft); } .badge.problem { color:#9d3b25; background:var(--danger-soft); }

        .action-cell { min-width:150px; } .verify-button { min-height:36px; padding:9px 12px; font-size:11px; } .verify-button svg { width:15px; height:15px; }

        .policy-cell { min-width:230px; max-width:270px; } .policy-cell .btn { margin-top:10px; } .policy-label { font-weight:700; line-height:1.5; }

        .policy-choice { margin:18px 0 0; } .policy-choice select { width:100%; min-height:44px; padding:11px 13px; border:1px solid var(--border); border-radius:11px; background:#fff; color:var(--text); font-size:13px; }

        .policy-choice label { display:block; margin-bottom:9px; color:var(--brown-dark); font-size:13px; font-weight:700; line-height:1.5; } .policy-explanation { min-height:48px; }

        .empty { padding:48px 20px; text-align:center; color:var(--muted); line-height:1.8; }

        .pagination { display:flex; align-items:center; justify-content:space-between; gap:15px; flex-wrap:wrap; padding:17px 22px; border-top:1px solid var(--border); }

        .page-info { color:var(--muted); font-size:12px; line-height:1.6; } .page-controls { display:flex; align-items:center; gap:8px; } .page-number { min-width:88px; text-align:center; color:var(--brown-dark); font-size:12px; font-weight:700; }

        .footnote { margin:18px 3px 0; color:var(--muted); font-size:12px; line-height:1.7; }

        .overlay { position:fixed; inset:0; z-index:100; display:flex; align-items:center; justify-content:center; padding:20px; background:rgba(42,23,12,.55); }

        .dialog { width:min(480px,100%); padding:27px; max-height:calc(100vh - 40px); overflow:auto; border-radius:22px; background:#fff; box-shadow:0 25px 65px #2a170c40; }

        .dialog-icon { display:grid; place-items:center; width:50px; height:50px; margin-bottom:17px; border-radius:16px; background:var(--cream-soft); color:var(--brown); } .dialog-icon svg { width:26px; height:26px; }

        .dialog h2 { font-size:21px; } .dialog p { color:var(--muted); font-size:13px; line-height:1.8; } .selected-doctor { margin:17px 0; padding:14px 16px; border:1px solid var(--border); border-radius:12px; background:var(--cream); font-size:14px; font-weight:700; overflow-wrap:anywhere; }

        .dialog-actions { display:flex; justify-content:flex-end; gap:9px; margin-top:24px; } .dialog-error { padding:12px 14px; margin-top:15px; border-radius:10px; background:var(--danger-soft); color:var(--danger); font-size:12px; line-height:1.7; }

        @media(max-width:900px) { .header-brand,.header-actions { flex-basis:130px; } .header-title h1 { font-size:22px; } .filter-grid { grid-template-columns:1fr 1fr; } .filter-actions { grid-column:1 / -1; } .summary-card { padding:18px 15px; gap:11px; } }

        @media(max-width:600px) { .header { padding:19px 17px; min-height:115px; gap:10px; flex-wrap:wrap; } .header-brand { flex:0 0 65px; } .header-brand img { max-width:64px; max-height:45px; } .header-title { text-align:left; } .header-title h1 { font-size:20px; } .header-title p { font-size:10px; } .header-actions { flex:0 0 auto; } .back-link { padding:10px; } .back-link span { display:none; } .container { margin-top:22px; padding:0 15px 28px; } .intro { font-size:13px; } .summary { gap:8px; margin-bottom:17px; } .summary-card { padding:15px 10px; display:block; border-radius:15px; } .summary-icon { width:33px; height:33px; border-radius:10px; margin-bottom:10px; } .summary-icon svg { width:19px; height:19px; } .summary-value { font-size:23px; } .summary-label { font-size:10px; } .filter-grid { grid-template-columns:1fr; gap:14px; } .filter-panel,.table-heading { padding:18px; } .table-heading { gap:10px; } .table-heading .btn { padding:9px 12px; min-height:37px; } th,td { padding:14px 16px; } .pagination { padding:16px; } .page-controls { width:100%; justify-content:space-between; } .dialog { padding:23px; } }

        .btn i,.back-link i { width:16px; text-align:center; font-size:13px; flex-shrink:0; }

        .header { min-height:106px; max-width:1440px; margin:24px auto 0; padding:22px 27px; background:#fff; color:var(--brown-dark); border:1px solid var(--border); border-radius:21px; box-shadow:0 8px 24px rgba(78,38,13,.05); overflow:visible; }

        .header::before,.header::after { display:none; }

        .header-brand { flex-basis:145px; }

        .header-brand img { width:112px; max-height:54px; object-fit:contain; }

        .header-title { text-align:left; }

        .header-title h1 { font-size:24px; font-weight:800; }

        .header-title p { color:var(--muted); }

        .header-role { color:var(--brown); background:var(--cream); border-color:var(--border); }

        .header-actions { flex-basis:auto; gap:8px; }

        .back-link { color:var(--brown); background:var(--cream); border-color:var(--border); }

        .back-link:hover { background:var(--cream-soft); transform:none; }

        .btn:active:not(:disabled) { transform:translateY(1px); }

        .btn:disabled { opacity:.55; }

        .header-title h1 i { margin-right:9px; color:var(--brown); font-size:22px; }

        .header-role i { font-size:9px; }

        .intro { display:flex; align-items:center; gap:10px; }

        .intro i { color:var(--brown-light); font-size:16px; }

        .summary-icon i { font-size:22px; }

        .field label i { color:var(--brown-light); margin-right:6px; }

        .table-title { display:flex; align-items:center; gap:13px; }

        .table-title-icon { display:grid; place-items:center; width:42px; height:42px; border-radius:13px; background:var(--cream-soft); color:var(--brown); flex-shrink:0; }

        .table-heading p { margin-top:5px; }

        .doctor-identity { display:flex; align-items:center; gap:11px; }

        .doctor-avatar { width:36px; height:36px; flex:0 0 36px; border-radius:12px; display:grid; place-items:center; background:var(--cream); color:var(--brown); font-size:15px; }

        .doctor-identity span { overflow-wrap:anywhere; }

        .badge { border-radius:99px; padding:7px 10px; }

        .badge i { font-size:11px; }

        .policy-toggle {
            width:100%; max-width:230px; min-height:44px; padding:9px 12px;
            display:flex; align-items:center; gap:10px; text-align:left;
            border:1px solid #e5ccb9; border-radius:12px; background:#fffaf5;
            color:var(--brown-dark); cursor:pointer; transition:.18s ease;
        }

        .policy-toggle:hover:not(:disabled) { background:#f8ecdf; transform:translateY(-1px); box-shadow:0 6px 14px rgba(138,63,27,.10); }

        .policy-toggle:disabled { opacity:.58; cursor:not-allowed; transform:none; box-shadow:none; }

        .policy-toggle i { width:26px; flex:0 0 26px; text-align:center; font-size:25px; line-height:1; }

        .policy-toggle .policy-toggle-copy { display:flex; flex-direction:column; gap:2px; min-width:0; }

        .policy-toggle .policy-toggle-title { font-size:12px; font-weight:800; line-height:1.25; }

        .policy-toggle .policy-toggle-hint { color:var(--muted); font-size:10px; font-weight:500; line-height:1.35; }

        .policy-toggle.is-on { color:#176b3a; border-color:#cce3d4; background:#eef8f1; }

        .policy-toggle.is-on i { color:#218c50; }

        .policy-toggle.is-off { color:#6f4a35; background:#fffaf5; }

        .policy-toggle.is-off i { color:#a56b43; }

        .policy-toggle.is-unavailable { color:var(--muted); background:#f4f1ee; border-color:#e7e1db; }

        .policy-toggle.is-unavailable i { color:#a9a19a; }

        .policy-cell .subtext { margin-top:8px; }

        .verify-button { min-height:38px; font-size:12px; }

        .btn-muted { background:#f7f5f2; color:var(--muted); border-color:#e9e3dc; }

        .empty i { display:block; width:52px; height:52px; line-height:52px; margin:0 auto 12px; border-radius:16px; background:var(--cream); color:var(--brown-light); font-size:24px; }

        .footnote i { margin-right:6px; color:var(--brown-light); }

        .overlay { backdrop-filter:blur(5px); padding:24px; background:rgba(46,27,18,.5); }

        .dialog { width:min(540px,100%); padding:0; border:1px solid #f1dfcf; border-radius:25px; overflow:auto; }

        .dialog-header { padding:27px 28px 20px; background:linear-gradient(140deg,#fffbf7,#f8ecdf); border-bottom:1px solid #f0e2d5; }

        .dialog-icon { width:48px; height:48px; margin-bottom:14px; border:1px solid #ecd2ba; background:#fff; font-size:22px; box-shadow:0 5px 12px #8a3f1b0a; }

        .dialog h2 { font-size:23px; letter-spacing:-.4px; line-height:1.35; }

        .dialog-header p { margin:9px 0 0; font-size:13px; line-height:1.75; }

        .dialog-body { padding:22px 28px 27px; }

        .selected-doctor-wrap { display:flex; align-items:center; gap:11px; padding:13px 15px; background:var(--cream); border:1px solid var(--border); border-radius:13px; }

        .selected-doctor-wrap > i { color:var(--brown); font-size:19px; }

        .selected-doctor-wrap .selected-doctor { margin:0; border:0; padding:0; background:none; line-height:1.6; }

        .policy-choice { margin-top:23px; }

        .policy-choice label { margin-bottom:10px; }

        .policy-choice select { min-height:49px; padding:12px 14px; border-radius:12px; font-size:13px; }

        .policy-help { margin-top:15px; display:flex; align-items:flex-start; gap:10px; padding:14px; border:1px solid #eddcc9; border-radius:13px; background:#fff9f2; }

        .policy-help > i { margin-top:3px; color:#aa7039; font-size:15px; }

        .dialog .policy-explanation { margin:0; min-height:0; color:#78583f; line-height:1.75; font-size:12px; }

        .dialog-actions { margin-top:23px; padding-top:20px; border-top:1px solid #f1e6dc; }

        .dialog-actions .btn { min-height:44px; }

        .dialog-actions .btn-primary { min-width:174px; }

        .dialog-error { margin-top:16px; }

        @media(min-width:1100px) { .container { width:min(1480px,100%); } th,td { padding:17px 19px; } .doctor-name { min-width:210px; } }

        @media(max-width:700px) {

            .header { margin:15px 15px 0; padding:18px; gap:14px; }

            .header-brand { flex:0 0 67px; } .header-brand img { max-width:67px; }

            .header-title { flex:1; text-align:left; } .header-title h1 { font-size:19px; } .header-title h1 i { display:none; }

            .header-actions { flex:0 0 100%; justify-content:flex-start; } .back-link { flex:1; justify-content:center; padding:10px; font-size:11px; } .back-link span { display:inline; }

            .table-wrap { overflow-x:visible; padding:0 14px 14px; border-top:0; }

            table,tbody { display:block; width:100%; } thead { display:none; }

            tbody tr { display:grid; grid-template-columns:1fr 1fr; gap:0 14px; padding:16px; margin-top:12px; border:1px solid #edddcf; border-radius:17px; background:#fff; box-shadow:0 4px 12px #5f260d05; }

            tbody tr:hover { background:#fff; } td { display:block; padding:9px 0; border:0; min-width:0!important; max-width:none!important; overflow-wrap:anywhere; }

            td[data-label]::before { display:block; content:attr(data-label); margin-bottom:7px; color:#8a7160; font-size:10px; font-weight:700; letter-spacing:.04em; text-transform:uppercase; }

            td.number { grid-column:1/-1; width:auto; padding:0 0 5px; color:#a48a78; font-size:10px; }

            td.number::before { content:'DOKTER '; }

            td.doctor-name { grid-column:1/-1; padding:5px 0 13px; margin-bottom:6px; border-bottom:1px solid #f3e8dd; font-size:14px; }

            td.doctor-name::before { display:none; }

            td.policy-cell { grid-column:1/-1; margin-top:4px; padding-top:15px; border-top:1px solid #f3e8dd; }

            td.policy-cell .subtext { max-width:none; }

            td.policy-cell .btn { width:100%; margin-top:12px; }

            td.action-cell { grid-column:1/-1; padding-bottom:0; }

            td.action-cell::before { display:none; } td.action-cell .btn { width:100%; }

            td.empty { grid-column:1/-1; padding:24px 8px; }

            .nik { font-size:12px; letter-spacing:0; }

            .table-title-icon { width:36px; height:36px; border-radius:11px; }

            .table-heading h2 { font-size:16px; }

            .overlay { padding:15px; }

            .dialog { max-height:calc(100dvh - 30px); border-radius:21px; }

            .dialog-header { padding:23px 22px 19px; }

            .dialog-body { padding:20px 22px 23px; }

            .dialog h2 { font-size:21px; }

            .dialog-actions { gap:9px; } .dialog-actions .btn { flex:1; padding:11px 12px; } .dialog-actions .btn-primary { min-width:0; flex:2; }

        }

        @media(prefers-reduced-motion:reduce) { * { transition:none!important; } }

    </style>


<style id="verify-access-look">
    /* Visual baseline shared with Persetujuan Akses. Logic/data rendering remains unchanged. */
    body {
        background:#fbf6f0 !important;
        color:#3f1d0e;
    }
    .verify-page-shell { min-height:100vh; }
    .verify-topbar {
        width:100%;
        min-height:72px;
        background:linear-gradient(100deg,#5d260c 0%,#7b3614 55%,#9a551d 100%);
        color:#fff;
        box-shadow:0 7px 20px rgba(74,34,13,.12);
    }
    .verify-topbar-inner {
        width:min(1320px,calc(100% - 32px));
        min-height:72px;
        margin:0 auto;
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:20px;
    }
    .verify-brand { display:flex; align-items:center; gap:10px; min-width:0; }
    .verify-brand-logo {
        width:44px; height:44px; flex:0 0 44px; display:block; object-fit:contain;
        filter:drop-shadow(0 2px 4px rgba(0,0,0,.12));
    }
    .verify-brand-copy { display:flex; flex-direction:column; font-size:16px; line-height:1.05; font-weight:900; letter-spacing:.01em; }
    .verify-brand-copy small { margin-top:5px; color:#f3ded0; font-size:9px; font-weight:700; }
    .verify-admin-tools { display:flex; align-items:center; justify-content:flex-end; gap:13px; }
    .verify-admin-name { display:grid; grid-template-columns:auto auto; align-items:center; column-gap:6px; color:#fff; font-size:12px; font-weight:800; line-height:1.2; }
    .verify-admin-name i { grid-row:1 / span 2; }
    .verify-admin-name small { grid-column:2; margin-top:2px; color:#efd9ca; font-size:9px; font-weight:600; }
    .verify-dashboard-link {
        min-height:38px; padding:0 13px; display:inline-flex; align-items:center; justify-content:center; gap:7px;
        border:1px solid rgba(255,255,255,.44); border-radius:10px; color:#fff; background:rgba(255,255,255,.08);
        text-decoration:none; font-size:11px; font-weight:800; transition:background .15s,border-color .15s;
    }
    .verify-dashboard-link:hover { color:#fff; background:rgba(255,255,255,.16); border-color:rgba(255,255,255,.7); }

    .container {
        width:min(1320px,calc(100% - 32px)) !important;
        margin:0 auto !important;
        padding:31px 0 38px !important;
    }
    .verify-page-heading { display:flex; align-items:flex-end; justify-content:space-between; gap:18px; margin-bottom:21px; }
    .verify-eyebrow { display:block; margin-bottom:9px; color:#7f3a15; font-size:10px; font-weight:900; letter-spacing:.14em; }
    .verify-page-heading h1 { margin:0; color:#57250e; font-size:28px; line-height:1.15; font-weight:900; letter-spacing:-.6px; }
    .verify-page-heading p { margin:8px 0 0; color:#80695a; font-size:12px; line-height:1.6; }
    .verify-page-nav {
        display:flex; align-items:center; gap:3px; margin-bottom:18px; padding:5px;
        border:1px solid #e6d1bf; border-radius:12px; background:#f3e8dd;
    }
    .verify-page-nav a {
        min-height:36px; padding:0 13px; display:inline-flex; align-items:center; justify-content:center; gap:7px;
        border:1px solid transparent; border-radius:9px; color:#6d4a36; text-decoration:none; font-size:11px; font-weight:800;
    }
    .verify-page-nav a:hover { color:#5c260d; background:#fbf6f0; }
    .verify-page-nav a.active { color:#57250e; background:#fff; border-color:#ead5c3; box-shadow:0 2px 7px rgba(83,37,12,.07); }

    .summary { gap:12px !important; margin-bottom:18px !important; }
    .summary-card { padding:17px 19px !important; border-radius:14px !important; box-shadow:0 3px 11px rgba(78,38,13,.035) !important; }
    .summary-icon { width:41px !important; height:41px !important; border-radius:11px !important; }
    .summary-value { font-size:23px !important; }
    .summary-label { margin-top:3px !important; font-size:11px !important; }
    .panel { border-radius:14px !important; box-shadow:0 5px 16px rgba(78,38,13,.045) !important; }
    .filter-panel { padding:18px !important; margin-bottom:18px !important; }
    .table-heading { padding:17px 20px !important; }
    .table-title-icon { width:38px !important; height:38px !important; border-radius:10px !important; }

    @media (max-width:700px) {
        .verify-topbar-inner { width:calc(100% - 28px); min-height:68px; }
        .verify-brand-logo { width:38px; height:38px; flex-basis:38px; }
        .verify-brand-copy { font-size:14px; }
        .verify-admin-name { display:none; }
        .verify-dashboard-link span { display:none; }
        .verify-dashboard-link { width:38px; padding:0; }
        .container { width:calc(100% - 28px) !important; padding-top:23px !important; }
        .verify-page-heading h1 { font-size:23px; }
        .verify-page-heading p { font-size:11px; }
        .verify-page-nav { display:grid; grid-template-columns:1fr 1fr; }
        .verify-page-nav a { padding:0 9px; font-size:10px; }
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

    <style id="mapping-dropdown-filter-style">
        .filter-grid {
            grid-template-columns:minmax(260px,1.35fr) minmax(260px,.8fr) auto !important;
        }

        .status-dropdown-field { min-width:0; }
        .status-dropdown-field select {
            width:100%;
            min-height:44px;
            padding:10px 42px 10px 13px;
            border:1px solid #dfc6b1;
            border-radius:12px;
            background:#fffdfb;
            color:#2e1b12;
            font-size:13px;
            cursor:pointer;
        }
        .status-dropdown-field select:focus {
            border-color:#8a3f1b;
            outline:none;
            box-shadow:0 0 0 4px rgba(138,63,27,.11);
        }

        @media(max-width:980px) {
            .filter-grid {
                grid-template-columns:1fr 1fr !important;
            }
            .filter-actions {
                grid-column:1 / -1;
                justify-content:flex-start;
            }
        }

        @media(max-width:700px) {
            .filter-grid {
                grid-template-columns:1fr !important;
            }
            .filter-actions {
                grid-column:1;
            }
        }
    </style>

</head>

<body>
<div class="verify-page-shell">
    <header class="arsita-admin-header">
        <div class="arsita-header-brand"><img src="<?= $escape(base_url('assets/image/logo-arsita.png')) ?>" alt="Logo ARSITA"></div>
        <div class="arsita-header-title">
            <h1>Verifikasi Akun SIMRS</h1>
            <h5>Halo, <?= $escape(isset($admin_name) ? $admin_name : 'Admin') ?><span class="arsita-header-role"><i class="fa-solid fa-user-shield" aria-hidden="true"></i><?= $escape($admin_role) ?></span></h5>
        </div>
        <div class="arsita-header-actions">
            <a class="arsita-header-btn dashboard" href="<?= $escape(site_url('admin/dashboard')) ?>" title="Dashboard"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>Dashboard</span></a>
            <a class="arsita-header-btn logout" href="<?= $escape(site_url('admin/login/logout')) ?>" title="Logout"><i class="fa-solid fa-power-off" aria-hidden="true"></i><span>Logout</span></a>
        </div>
    </header>
    <main class="container arsita-content">
        <nav class="verify-page-nav arsita-tabs" aria-label="Menu akses SIMRS">
            <a href="<?= $escape(site_url('admin/simrs_access')) ?>" hidden style="display:none!important"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Persetujuan akses</a>
            <a class="active" aria-current="page" href="<?= $escape(site_url('admin/simrs_account_verification')) ?>"><i class="fa-solid fa-user-check" aria-hidden="true"></i> Verifikasi akun</a>
        </nav>

<section class="summary" aria-label="Ringkasan mapping dokter">

        <article class="summary-card"><div class="summary-icon"><i class="fa-solid fa-user-doctor" aria-hidden="true"></i></div><div><div id="summaryTotal" class="summary-value">—</div><div class="summary-label">Dokter aktif</div></div></article>

        <article class="summary-card"><div class="summary-icon success"><i class="fa-solid fa-link" aria-hidden="true"></i></div><div><div id="summaryMapped" class="summary-value">—</div><div class="summary-label">Mapping terisi</div></div></article>

        <article class="summary-card"><div class="summary-icon"><i class="fa-solid fa-link-slash" aria-hidden="true"></i></div><div><div id="summaryUnmapped" class="summary-value">—</div><div class="summary-label">Belum dipetakan</div></div></article>

    </section>

    <div id="schemaNotice" class="notice" role="status" <?= $page_data['ready'] ? 'hidden' : '' ?>><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m12 3 10 18H2zM12 9v5m0 3v1"/></svg><span id="schemaMessage"><?= $escape($page_data['setup_message'] ?: 'Verifikasi akun belum siap. Hubungi IT untuk menyiapkan data NIK.') ?></span></div>

    <div id="notice" class="notice" role="status" aria-live="polite" hidden></div>

    <section class="panel filter-panel" aria-label="Pencarian dokter">

        <form id="filterForm" class="filter-grid">

            <div class="field"><label for="searchName"><i class="fa-solid fa-user-doctor" aria-hidden="true"></i>Nama dokter</label><input id="searchName" name="q" type="search" maxlength="100" placeholder="Cari nama dokter…" autocomplete="off"></div>

            <div class="field status-dropdown-field">
                <label for="mappingStatus"><i class="fa-solid fa-link" aria-hidden="true"></i>Status koneksi akun</label>
                <select id="mappingStatus" name="status">
                    <option value="all">Semua akun</option>
                    <option value="unmapped">Belum terhubung</option>
                    <option value="mapped">Sudah terhubung</option>
                </select>
            </div>

            <div class="filter-actions"><button id="searchButton" type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>Cari</button><button id="resetButton" type="button" class="btn"><i class="fa-solid fa-arrow-rotate-left" aria-hidden="true"></i>Reset</button></div>

        </form>

    </section>

    <section class="panel" aria-labelledby="doctorsTitle">

        <div class="table-heading"><div class="table-title"><span class="table-title-icon"><i class="fa-solid fa-address-card" aria-hidden="true"></i></span><div><h2 id="doctorsTitle">Daftar dokter aktif</h2><p id="listStatus" role="status" aria-live="polite">Verifikasi akun dokter satu per satu.</p></div></div><button id="refreshButton" class="btn" type="button"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i>Perbarui</button></div>

        <div id="tableWrap" class="table-wrap"><table><thead><tr><th class="number" scope="col">No.</th><th scope="col">Nama dokter</th><th scope="col">NIK</th><th scope="col">ID Pegawai SIMRS</th><th scope="col">Status</th><th scope="col">Scan QR saat login</th><th scope="col">Tindakan</th></tr></thead><tbody id="doctorRows"></tbody></table></div>

        <nav class="pagination" aria-label="Halaman daftar dokter"><div id="pageInfo" class="page-info"></div><div class="page-controls"><button id="previousPage" class="btn" type="button"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>Sebelumnya</button><span id="pageNumber" class="page-number"></span><button id="nextPage" class="btn" type="button">Berikutnya<i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button></div></nav>

    </section>

    <p class="footnote"><i class="fa-solid fa-lock" aria-hidden="true"></i>NIK ditampilkan tersamarkan. Jika data tidak cocok atau ditemukan lebih dari satu kecocokan, hubungi IT.</p>

    <noscript><p class="notice">Aktifkan JavaScript untuk menampilkan daftar dan melakukan verifikasi akun.</p></noscript>

</main>
</div>

<div id="verifyOverlay" class="overlay" hidden><section class="dialog" role="dialog" aria-modal="true" aria-labelledby="verifyTitle" aria-describedby="verifyDescription">

    <div class="dialog-header"><div class="dialog-icon"><i class="fa-solid fa-user-check" aria-hidden="true"></i></div>

    <h2 id="verifyTitle">Verifikasi akun dokter</h2><p id="verifyDescription">NIK dokter dicocokkan dengan pegawai aktif SIMRS. Akun dihubungkan jika ditemukan satu kecocokan.</p></div>

    <div class="dialog-body"><div class="selected-doctor-wrap"><i class="fa-solid fa-user-doctor" aria-hidden="true"></i><div id="selectedDoctor" class="selected-doctor"></div></div>

    <div id="dialogError" class="dialog-error" role="alert" hidden></div>

    <form id="verifyForm"><div class="dialog-actions"><button id="cancelVerify" class="btn" type="button"><i class="fa-solid fa-xmark" aria-hidden="true"></i>Batal</button><button id="confirmVerify" class="btn btn-primary" type="submit"><i class="fa-solid fa-user-check" aria-hidden="true"></i>Verifikasi sekarang</button></div></form></div>

</section></div>

<div id="policyOverlay" class="overlay" hidden><section class="dialog" role="dialog" aria-modal="true" aria-labelledby="policyTitle" aria-describedby="policyDescription">

    <div class="dialog-header"><div class="dialog-icon"><i class="fa-solid fa-sliders" aria-hidden="true"></i></div><h2 id="policyTitle">Pengaturan login SIMRS</h2><p id="policyDescription">Akun SIMRS dokter tetap perlu terverifikasi. Perubahan cara login berlaku pada login berikutnya.</p></div>

    <div class="dialog-body"><div class="selected-doctor-wrap"><i class="fa-solid fa-user-doctor" aria-hidden="true"></i><div id="policyDoctor" class="selected-doctor"></div></div>

    <form id="policyForm">

        <div class="policy-choice"><label for="policyChoice">Wajib scan QR ARSITA saat login SIMRS?</label><select id="policyChoice" aria-describedby="policyExplanation"><option value="yes">Ya — wajib scan QR ARSITA</option><option value="no">Tidak — login dengan username dan password</option></select></div>

        <div class="policy-help"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><p id="policyExplanation" class="policy-explanation" aria-live="polite"></p></div>

        <div id="policyError" class="dialog-error" role="alert" hidden></div>

        <div class="dialog-actions"><button id="cancelPolicy" class="btn" type="button"><i class="fa-solid fa-xmark" aria-hidden="true"></i>Batal</button><button id="savePolicy" class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>Simpan pengaturan</button></div>

    </form></div>

</section></div>

<script id="simrs-account-verification-script">

(function () {

    'use strict';

    var initial = <?= json_encode($page_data, $json_flags) ?: '{}' ?>;

    var dataUrl = <?= json_encode(site_url('admin/simrs_account_verification/data'), $json_flags) ?>;

    var verifyUrl = <?= json_encode(site_url('admin/simrs_account_verification/verify'), $json_flags) ?>;

    var policyUrl = <?= json_encode(site_url('admin/simrs_account_verification/policy'), $json_flags) ?>;

    var state = initial, selected = null, selectedPolicy = null, busy = false, refreshing = false, lastFocus = null, lastPolicyFocus = null, accessDenied = false, verificationUncertain = false;

    var filters = { q: '', status: 'all' }, nodes = {};

    ['summaryTotal','summaryMapped','summaryUnmapped','schemaNotice','schemaMessage','notice','filterForm','searchName','mappingStatus','searchButton','resetButton','refreshButton','listStatus','doctorRows','tableWrap','previousPage','nextPage','pageInfo','pageNumber','verifyOverlay','selectedDoctor','verifyForm','dialogError','cancelVerify','confirmVerify','policyOverlay','policyDoctor','policyForm','policyChoice','policyExplanation','policyError','cancelPolicy','savePolicy'].forEach(function (id) { nodes[id] = document.getElementById(id); });
    function element(tag, text, className) { var item = document.createElement(tag); if (text !== undefined) item.textContent = text; if (className) item.className = className; return item; }

    function icon(name) { var item=element('i',undefined,'fa-solid '+name);item.setAttribute('aria-hidden','true');return item; }

    function iconText(node,name,text) { node.textContent='';node.appendChild(icon(name));node.appendChild(element('span',text));return node; }

    function label(value, fallback) { return value === null || value === undefined || value === '' ? (fallback || '—') : String(value); }

    function number(value, fallback) { var parsed = Number(value); return Number.isFinite(parsed) && parsed >= 0 ? Math.floor(parsed) : fallback; }

    function page() { var p = state.pagination || {}; return { current:Math.max(1,number(p.page,1)), size:Math.max(1,number(p.per_page,20)), total:number(p.total,0), more:p.has_more === true || p.has_more === 1 }; }

    function rows() { return Array.isArray(state.rows) ? state.rows : []; }

    function canVerify(row) { return state.ready === true && row.can_verify === true && /^[1-9][0-9]*$/.test(String(row.karyawan_id)) && !busy && !refreshing && !accessDenied && !verificationUncertain; }

    function knownPolicy(row) { return row.policy_available === true && ((row.policy_version === 'required' && row.qr_required === true) || (row.policy_version === 'bypass' && row.qr_required === false)); }

    function canPolicy(row) { return knownPolicy(row) && row.can_update_policy === true && /^[1-9][0-9]*$/.test(String(row.karyawan_id)) && !busy && !refreshing && !accessDenied && !verificationUncertain; }

    function policyExplanation(choice) { return choice === 'no' ? 'Tidak: dokter login dengan username dan password SIMRS, tanpa scan QR ARSITA dan tanpa pemeriksaan lokasi.' : 'Ya: dokter wajib scan QR ARSITA dan lolos pemeriksaan lokasi saat login SIMRS.'; }

    function policyChanged() { return selectedPolicy && (nodes.policyChoice.value === 'yes' || nodes.policyChoice.value === 'no') && nodes.policyChoice.value !== (selectedPolicy.expected_policy === 'required' ? 'yes' : 'no'); }

    function showNotice(message, kind) { nodes.notice.textContent = message || ''; nodes.notice.className = 'notice' + (kind ? ' ' + kind : ''); nodes.notice.hidden = !message; }

    function mask(value) { var text=label(value); if(text==='—' || text.indexOf('*')!==-1)return text; var tail=text.length>4?text.slice(-4):''; return new Array(Math.min(56,text.length-tail.length)+1).join('*')+tail; }

    function badgeClass(row) { if (row.status === 'mapped' || row.status === 'verified' || row.status === 'already_mapped') return 'mapped'; return row.status === 'ready' || row.status === 'unmapped' || row.status === 'unverified' ? '' : 'problem'; }

    function updateControls() {

        var locked=busy || refreshing, paging=page();

        ['searchButton','resetButton','refreshButton','searchName','mappingStatus'].forEach(function(id){nodes[id].disabled=locked;});

        nodes.previousPage.disabled=locked || paging.current<=1;

        nodes.nextPage.disabled=locked || !(paging.more || paging.current*paging.size<paging.total);

        nodes.cancelVerify.disabled=busy; nodes.confirmVerify.disabled=busy || accessDenied || verificationUncertain;

        iconText(nodes.confirmVerify,busy?'fa-spinner fa-spin':'fa-user-check',busy?'Memverifikasi…':'Verifikasi sekarang');

        nodes.cancelPolicy.disabled=busy; nodes.policyChoice.disabled=locked || accessDenied || verificationUncertain;

        nodes.savePolicy.disabled=locked || accessDenied || verificationUncertain || !policyChanged();

        iconText(nodes.savePolicy,busy?'fa-spinner fa-spin':'fa-floppy-disk',busy?'Menyimpan…':'Simpan pengaturan');

        nodes.tableWrap.setAttribute('aria-busy',locked?'true':'false');

        Array.prototype.forEach.call(nodes.doctorRows.querySelectorAll('button'),function(button){var row=rows()[Number(button.dataset.row)];button.disabled=!row || !(button.dataset.action === 'policy' ? canPolicy(row) : canVerify(row));});

    }

    function render() {

        var summary=state.summary || {}, paging=page();

        nodes.summaryTotal.textContent=number(summary.total,0).toLocaleString('id-ID'); nodes.summaryMapped.textContent=number(summary.mapped,0).toLocaleString('id-ID'); nodes.summaryUnmapped.textContent=number(summary.unmapped,0).toLocaleString('id-ID');

        nodes.schemaNotice.hidden=state.ready===true; nodes.schemaMessage.textContent=state.setup_message || 'Verifikasi akun belum siap. Hubungi IT untuk menyiapkan data NIK.';

        nodes.doctorRows.textContent='';

        rows().forEach(function(row,index){

            var tr=element('tr'), name=element('td',undefined,'doctor-name'), identity=element('div',undefined,'doctor-identity'), avatar=element('div',undefined,'doctor-avatar');

            var nameText=element('div'), arsitaLabel=element('div',label(row.nama));
            nameText.appendChild(arsitaLabel);
            if(row.candidate_nama){
                var simrsLabel=element('div','SIMRS: '+label(row.candidate_nama),'subtext');
                nameText.appendChild(simrsLabel);
                if(row.name_mismatch===true){
                    var mismatchWarn=element('span','Nama berbeda (ARSITA vs SIMRS)','badge problem');
                    mismatchWarn.style.marginTop='4px';
                    nameText.appendChild(mismatchWarn);
                }
            }
            avatar.appendChild(icon('fa-user-doctor'));identity.appendChild(avatar);identity.appendChild(nameText);name.appendChild(identity);

            tr.appendChild(element('td',String((paging.current-1)*paging.size+index+1),'number')); tr.appendChild(name);

            tr.appendChild(element('td',mask(row.nik_masked),'nik')); tr.appendChild(element('td',label(row.pegawai_id_simrs,'Belum terisi'),'mapping'));

            var status=element('td'), badge=element('span',undefined,'badge '+badgeClass(row));iconText(badge,badgeClass(row)==='mapped'?'fa-circle-check':(badgeClass(row)==='problem'?'fa-circle-exclamation':'fa-link'),label(row.status_label,'Belum diverifikasi'));status.appendChild(badge);

            if(row.message)status.appendChild(element('p',String(row.message),'subtext')); tr.appendChild(status);

            var policy=element('td',undefined,'policy-cell'), available=knownPolicy(row);

            var policyButton=element('button',undefined,'policy-toggle '+(!available?'is-unavailable':(row.qr_required?'is-on':'is-off')));
            policyButton.type='button';
            policyButton.dataset.row=String(index);
            policyButton.dataset.action='policy';
            policyButton.disabled=!canPolicy(row);
            policyButton.setAttribute('aria-label',(available?(row.qr_required?'Wajib scan QR ARSITA':'Login tanpa scan QR'):'Pengaturan login belum tersedia')+' untuk '+label(row.nama));
            policyButton.title=available?'Klik untuk mengatur cara login SIMRS':'Hubungi IT untuk memeriksa pengaturan akun.';

            var toggleIcon=icon(!available?'fa-toggle-off':(row.qr_required?'fa-toggle-on':'fa-toggle-off'));
            var toggleCopy=element('span',undefined,'policy-toggle-copy');
            toggleCopy.appendChild(element('span',available?(row.qr_required?'Wajib scan QR':'Tanpa scan QR'):'Belum tersedia','policy-toggle-title'));
            toggleCopy.appendChild(element('span',available?(row.qr_required?'QR ARSITA + lokasi':'Username + password'):'Periksa pengaturan akun','policy-toggle-hint'));
            policyButton.appendChild(toggleIcon);
            policyButton.appendChild(toggleCopy);
            policyButton.addEventListener('click',function(){openPolicy(row);});
            policy.appendChild(policyButton);
            tr.appendChild(policy);

            var action=element('td',undefined,'action-cell'), button=element('button',row.can_verify===true?'Verifikasi akun':(badgeClass(row)==='mapped'?'Sudah terhubung':'Verifikasi akun'),'btn '+(row.can_verify===true?'btn-primary ':'')+'verify-button');

            button.type='button';button.dataset.row=String(index);button.dataset.action='verify';button.disabled=!canVerify(row);button.setAttribute('aria-label','Verifikasi akun '+label(row.nama));

            iconText(button,badgeClass(row)==='mapped'?'fa-circle-check':'fa-user-check',button.textContent);if(!row.can_verify)button.className+=' btn-muted';

            if(!state.ready)button.title='Data verifikasi belum siap.';else if(!row.can_verify)button.title=row.message || 'Akun ini belum dapat diverifikasi.';

            button.addEventListener('click',function(){openVerification(row);}); action.appendChild(button);tr.appendChild(action);

            ['','Nama dokter','NIK','ID Pegawai SIMRS','Status akun','Cara login SIMRS','Tindakan'].forEach(function(title,cell){if(title)tr.children[cell].setAttribute('data-label',title);});nodes.doctorRows.appendChild(tr);

        });

        if(!rows().length){var tr=element('tr'),empty=element('td',undefined,'empty');iconText(empty,'fa-magnifying-glass',state.ready?'Tidak ada dokter yang sesuai dengan pencarian.':'Daftar dokter belum tersedia.');empty.colSpan=7;tr.appendChild(empty);nodes.doctorRows.appendChild(tr);}

        var start=rows().length?(paging.current-1)*paging.size+1:0,end=rows().length?start+rows().length-1:0;

        nodes.pageInfo.textContent='Menampilkan '+start+'–'+end+' dari '+paging.total.toLocaleString('id-ID')+' dokter';nodes.pageNumber.textContent='Halaman '+paging.current;

        nodes.listStatus.textContent=state.ready?'Verifikasi akun dokter satu per satu.':'Verifikasi dinonaktifkan sampai data siap.';

        updateControls();

    }

    async function request(url, options) {

        var settings=Object.assign({credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}},options || {});

        var controller=typeof AbortController==='function'?new AbortController():null, timer, timedOut=false;

        if(controller)settings.signal=controller.signal;

        var deadline=new Promise(function(resolve,reject){timer=setTimeout(function(){timedOut=true;if(controller)controller.abort();reject(new Error('REQUEST_TIMEOUT'));},20000);});

        try {

            var response=await Promise.race([fetch(url,settings),deadline]);

            var result;try{result=await Promise.race([response.json(),deadline]);}catch(error){throw new Error('Layanan atau sesi admin tidak tersedia. Muat ulang halaman dan login admin bila diperlukan.');}

            if ((response.status===401 || response.status===403) && result && ['AUTH_REQUIRED','AUTH_CHANGED','FORBIDDEN'].indexOf(result.code)!==-1) {
                var loginValue=result.data && result.data.login_url || dataUrl.replace(/\/simrs_account_verification\/data(?:\?.*)?$/, '/login');
                try { var login=new URL(loginValue,window.location.href); if(login.origin===window.location.origin && /\/admin\/login\/?$/.test(login.pathname))window.location.assign(login.href); } catch(ignore) {}
            }

            if(!response.ok || result.status!==true){var failure=new Error(result.message || 'Permintaan gagal. Silakan coba kembali.');failure.code=result.code;failure.httpStatus=response.status;if(response.status===401 || response.status===403)accessDenied=true;throw failure;}

            return result;

        } catch(error) {

            if(timedOut){var timeout=new Error(settings.method==='POST'

                ? 'Waktu permintaan habis. Hasilnya belum dapat dipastikan. Tutup dialog dan perbarui daftar sebelum mencoba lagi.'

                : 'Waktu memuat daftar habis. Silakan perbarui daftar kembali.');timeout.code='REQUEST_TIMEOUT';timeout.uncertainWrite=settings.method==='POST';throw timeout;}

            if(settings.method==='POST' && !error.httpStatus){var uncertain=new Error((error.message && /login admin/.test(error.message)?error.message+' ':'')+'Hasilnya belum dapat dipastikan. Tutup dialog dan perbarui daftar sebelum mencoba lagi.');uncertain.uncertainWrite=true;throw uncertain;}

            throw error;

        } finally { clearTimeout(timer); }

    }

    async function refresh(targetPage) {

        if(refreshing || busy)return;refreshing=true;nodes.listStatus.textContent='Memuat daftar dokter…';updateControls();

        var query=new URLSearchParams();query.set('q',filters.q);query.set('status',filters.status);query.set('page',String(targetPage || page().current));query.set('per_page','20');

        try{var result=await request(dataUrl+'?'+query.toString());state=result.data || {};accessDenied=false;

            if(verificationUncertain){verificationUncertain=false;showNotice('Daftar diperbarui. Periksa status mapping dan pengaturan login dokter sebelum mencoba lagi.');}

            render();}

        catch(error){showNotice(error.message,'error');nodes.listStatus.textContent='Daftar belum dapat diperbarui.';}

        finally{refreshing=false;updateControls();}

    }

    function openVerification(row) {

        if(!canVerify(row) || !nodes.policyOverlay.hidden)return;selected={karyawan_id:String(row.karyawan_id),nama:label(row.nama),candidate_nama:row.candidate_nama?label(row.candidate_nama):null,name_mismatch:row.name_mismatch===true};lastFocus=document.activeElement;

        nodes.selectedDoctor.textContent='ARSITA: '+selected.nama+(selected.candidate_nama?' | SIMRS: '+selected.candidate_nama:'');
        if(selected.name_mismatch){
            nodes.dialogError.textContent='Peringatan: Nama di ARSITA berbeda dengan nama dokter SIMRS. Pastikan identitas benar sebelum memverifikasi.';
            nodes.dialogError.hidden=false;
        } else {
            nodes.dialogError.hidden=true;nodes.dialogError.textContent='';
        }
        nodes.verifyOverlay.hidden=false;nodes.confirmVerify.focus();

    }

    function closeVerification() { if(busy)return;nodes.verifyOverlay.hidden=true;selected=null;if(lastFocus && typeof lastFocus.focus==='function')lastFocus.focus(); }

    function openPolicy(row) {

        if(!canPolicy(row) || !nodes.verifyOverlay.hidden)return;

        selectedPolicy={karyawan_id:String(row.karyawan_id),expected_policy:row.policy_version};lastPolicyFocus=document.activeElement;

        nodes.policyDoctor.textContent=label(row.nama);nodes.policyChoice.value=row.qr_required?'yes':'no';nodes.policyExplanation.textContent=policyExplanation(nodes.policyChoice.value);

        nodes.policyError.hidden=true;nodes.policyError.textContent='';nodes.policyOverlay.hidden=false;updateControls();nodes.policyChoice.focus();

    }

    function closePolicy() { if(busy)return;nodes.policyOverlay.hidden=true;selectedPolicy=null;if(lastPolicyFocus && typeof lastPolicyFocus.focus==='function')lastPolicyFocus.focus(); }

    nodes.filterForm.addEventListener('submit',function(event){event.preventDefault();if(busy || refreshing)return;filters.q=nodes.searchName.value.trim();filters.status=nodes.mappingStatus.value;showNotice('');refresh(1);});

    nodes.resetButton.addEventListener('click',function(){if(busy || refreshing)return;nodes.searchName.value='';nodes.mappingStatus.value='all';filters={q:'',status:'all'};showNotice('');refresh(1);});

    nodes.refreshButton.addEventListener('click',function(){refresh();});nodes.previousPage.addEventListener('click',function(){if(page().current>1)refresh(page().current-1);});nodes.nextPage.addEventListener('click',function(){if(page().more || page().current*page().size<page().total)refresh(page().current+1);});

    nodes.cancelVerify.addEventListener('click',closeVerification);

    nodes.cancelPolicy.addEventListener('click',closePolicy);

    nodes.policyChoice.addEventListener('change',function(){nodes.policyExplanation.textContent=policyExplanation(nodes.policyChoice.value);updateControls();});

    nodes.policyForm.addEventListener('submit',async function(event){

        event.preventDefault();if(busy || refreshing || !selectedPolicy || !policyChanged() || accessDenied || verificationUncertain)return;

        var body=new URLSearchParams();body.set('csrf_token',state.csrf_token || '');<?php if (isset($this->security)): ?>body.set(<?= json_encode($this->security->get_csrf_token_name(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,<?= json_encode($this->security->get_csrf_hash(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>);<?php endif; ?>body.set('karyawan_id',selectedPolicy.karyawan_id);body.set('qr_required',nodes.policyChoice.value);body.set('expected_policy',selectedPolicy.expected_policy);

        busy=true;nodes.policyError.hidden=true;updateControls();

        try{var result=await request(policyUrl,{method:'POST',body:body});

            var item=result.data && result.data.item;

            if(item && String(item.karyawan_id)===selectedPolicy.karyawan_id){state.rows=rows().map(function(row){return String(row.karyawan_id)===String(item.karyawan_id)?Object.assign({},row,item):row;});}

            busy=false;closePolicy();render();showNotice(result.message || 'Pengaturan login SIMRS berhasil disimpan.','success');await refresh();}

        catch(error){if(error.uncertainWrite || error.code==='DATA_CHANGED'){verificationUncertain=true;showNotice(error.message,'error');}nodes.policyError.textContent=error.message;nodes.policyError.hidden=false;}

        finally{busy=false;updateControls();}

    });

    nodes.verifyForm.addEventListener('submit',async function(event){

        event.preventDefault();if(busy || refreshing || !selected || !state.ready || accessDenied || verificationUncertain)return;

        var body=new URLSearchParams();body.set('csrf_token',state.csrf_token || '');<?php if (isset($this->security)): ?>body.set(<?= json_encode($this->security->get_csrf_token_name(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,<?= json_encode($this->security->get_csrf_hash(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>);<?php endif; ?>body.set('karyawan_id',selected.karyawan_id);

        busy=true;nodes.dialogError.hidden=true;updateControls();

        try{var result=await request(verifyUrl,{method:'POST',body:body});busy=false;closeVerification();showNotice(result.message || (result.data && result.data.message) || 'Akun dokter berhasil diverifikasi.','success');await refresh();}

        catch(error){if(error.uncertainWrite){verificationUncertain=true;showNotice(error.message,'error');}nodes.dialogError.textContent=error.message;nodes.dialogError.hidden=false;}

        finally{busy=false;updateControls();}

    });

    document.addEventListener('keydown',function(event){

        if(!nodes.policyOverlay.hidden){

            if(event.key==='Escape'){event.preventDefault();closePolicy();}

            if(event.key==='Tab'){

                if(busy){event.preventDefault();return;}

                var policyFirst=nodes.policyChoice.disabled?nodes.cancelPolicy:nodes.policyChoice,policyLast=nodes.savePolicy.disabled?nodes.cancelPolicy:nodes.savePolicy;

                if(event.shiftKey && document.activeElement===policyFirst){event.preventDefault();policyLast.focus();}else if(!event.shiftKey && document.activeElement===policyLast){event.preventDefault();policyFirst.focus();}

            }

            return;

        }

        if(nodes.verifyOverlay.hidden)return;

        if(event.key==='Escape'){event.preventDefault();closeVerification();}

        if(event.key==='Tab'){var first=nodes.cancelVerify,last=nodes.confirmVerify;if(event.shiftKey && document.activeElement===first){event.preventDefault();last.focus();}else if(!event.shiftKey && document.activeElement===last){event.preventDefault();first.focus();}}

    });

    if (typeof syncMappingSegments === 'function') syncMappingSegments();
    render();

}());

</script>

</body>

</html>
