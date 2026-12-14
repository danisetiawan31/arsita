<?php
// =====================================================
// RINGKASAN VIEW-ONLY
// Tidak ubah alur/query/controller.
// Count diambil dari $rows yang sedang tampil di halaman rekap ini.
// =====================================================
if (!function_exists('menit_telat_rekap_absen')) {
    function menit_telat_rekap_absen($durasi)
    {
        $durasi = trim((string) $durasi);
        if ($durasi === '' || $durasi === '-' || $durasi === '00:00' || $durasi === '0:00') {
            return 0;
        }

        if (preg_match('/^(\d{1,3}):(\d{2})$/', $durasi, $m)) {
            return ((int) $m[1] * 60) + (int) $m[2];
        }

        return (int) preg_replace('/[^0-9]/', '', $durasi);
    }
}

if (!function_exists('format_telat_rekap_absen')) {
    function format_telat_rekap_absen($durasi)
    {
        $durasi = trim((string) $durasi);
        if ($durasi === '' || $durasi === '-' || $durasi === '00:00' || $durasi === '0:00') {
            return '0 menit';
        }

        $jam = 0;
        $menit = 0;

        // Format umum: HH:MM atau H:MM
        if (preg_match('/^(\d{1,3}):(\d{2})$/', $durasi, $m)) {
            $jam = (int) $m[1];
            $menit = (int) $m[2];
        } else {
            $menit = (int) preg_replace('/[^0-9]/', '', $durasi);
        }

        $parts = array();

        if ($jam > 0) {
            $parts[] = $jam . ' jam';
        }

        if ($menit > 0) {
            $parts[] = $menit . ' menit';
        }

        return !empty($parts) ? implode(' ', $parts) : '0 menit';
    }
}

// Total riwayat = jumlah baris presensi semua hasil filter.
// Total pegawai = jumlah pegawai unik dari karyawan_id.
// rows_all dikirim dari controller sebelum data dipotong pagination.
// Kalau controller lama belum ada rows_all, fallback ke rows supaya tetap tidak error.
$rekap_source_rows         = (!empty($rows_all) && is_array($rows_all)) ? $rows_all : ((is_array($rows ?? null)) ? $rows : array());
$rekap_total_presensi     = count($rekap_source_rows);
$rekap_total_pegawai_map  = array();
$rekap_telat_orang_map    = array();
$rekap_telat_detail_by_date = array();

if (!empty($rekap_source_rows)) {
    foreach ($rekap_source_rows as $rr) {
        $kid = isset($rr['karyawan_id']) ? $rr['karyawan_id'] : null;
        if (!$kid) {
            continue;
        }

        $rekap_total_pegawai_map[$kid] = true;

        // Dalam periode panjang, 1 pegawai bisa tepat di beberapa hari dan telat di hari lain.
        // Supaya tidak dobel hitung, pegawai yang pernah telat masuk kelompok "Pegawai Telat".
        if (!empty($rr['telat'])) {
            $rekap_telat_orang_map[$kid] = true;

            $tgl_telat = !empty($rr['tanggal']) ? $rr['tanggal'] : '-';
            if (!isset($rekap_telat_detail_by_date[$tgl_telat])) {
                $rekap_telat_detail_by_date[$tgl_telat] = array();
            }

            $rekap_telat_detail_by_date[$tgl_telat][] = array(
                'nama'        => isset($rr['nama']) ? $rr['nama'] : '-',
                'jam_masuk'   => !empty($rr['jam_masuk']) ? date('H:i', strtotime($rr['jam_masuk'])) : '-',
                'total_telat' => isset($rr['total_telat']) ? $rr['total_telat'] : '00:00'
            );
        }
    }
}

ksort($rekap_telat_detail_by_date);

$rekap_telat_summary_by_date = array();
$rekap_telat_modal_rows = array();

foreach ($rekap_telat_detail_by_date as $tgl_telat => $list_telat) {
    $pegawai_unik = array();
    $total_menit_telat = 0;

    foreach ($list_telat as $lt) {
        $pegawai_unik[$lt['nama']] = true;
        $total_menit_telat += menit_telat_rekap_absen($lt['total_telat']);

        $rekap_telat_modal_rows[] = array(
            'tanggal'     => $tgl_telat,
            'nama'        => isset($lt['nama']) ? $lt['nama'] : '-',
            'jam_masuk'   => isset($lt['jam_masuk']) ? $lt['jam_masuk'] : '-',
            'total_telat' => isset($lt['total_telat']) ? $lt['total_telat'] : '00:00'
        );
    }

    $rekap_telat_summary_by_date[$tgl_telat] = array(
        'jumlah_presensi' => count($list_telat),
        'jumlah_pegawai'  => count($pegawai_unik),
        'total_menit'     => $total_menit_telat
    );
}

$rekap_total_pegawai = count($rekap_total_pegawai_map);
$rekap_telat_orang   = count($rekap_telat_orang_map);
$rekap_tepat_orang   = max(0, $rekap_total_pegawai - $rekap_telat_orang);

/*
|--------------------------------------------------------------------------
| Judul periode rekap
|--------------------------------------------------------------------------
| - Jika dari = sampai = hari ini  => Rekap Absen Hari Ini
| - Jika dari = sampai bukan hari ini => Periode 01 Juli 2026
| - Jika tanggal beda => Periode 06 Juni s/d 02 Juli 2026
*/
if (!function_exists('tgl_indo_rekap_absen')) {
    function tgl_indo_rekap_absen($tanggal, $pakai_tahun = true)
    {
        if (empty($tanggal) || $tanggal == '0000-00-00') {
            return '-';
        }

        $bulan = array(
            1  => 'Januari',
            2  => 'Februari',
            3  => 'Maret',
            4  => 'April',
            5  => 'Mei',
            6  => 'Juni',
            7  => 'Juli',
            8  => 'Agustus',
            9  => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember'
        );

        $ts = strtotime($tanggal);
        if (!$ts) {
            return htmlspecialchars($tanggal);
        }

        $tgl = date('d', $ts);
        $bln = $bulan[(int) date('n', $ts)];
        $thn = date('Y', $ts);

        return $pakai_tahun ? ($tgl . ' ' . $bln . ' ' . $thn) : ($tgl . ' ' . $bln);
    }
}

$rekap_dari   = !empty($dari) ? $dari : date('Y-m-d');
$rekap_sampai = !empty($sampai) ? $sampai : $rekap_dari;
$rekap_hari_ini = date('Y-m-d');

if ($rekap_dari == $rekap_sampai) {
    if ($rekap_dari == $rekap_hari_ini) {
        $judul_card_rekap = 'Rekap Absen Hari Ini';
        $subjudul_card_rekap = 'tanggal hari ini';
    } else {
        $judul_card_rekap = 'Rekap Absen';
        $subjudul_card_rekap = 'Periode ' . tgl_indo_rekap_absen($rekap_dari);
    }
} else {
    $tahun_dari   = date('Y', strtotime($rekap_dari));
    $tahun_sampai = date('Y', strtotime($rekap_sampai));

    $judul_card_rekap = 'Rekap Absen';
    if ($tahun_dari == $tahun_sampai) {
        $subjudul_card_rekap = 'Periode ' . tgl_indo_rekap_absen($rekap_dari, false) . ' s/d ' . tgl_indo_rekap_absen($rekap_sampai, true);
    } else {
        $subjudul_card_rekap = 'Periode ' . tgl_indo_rekap_absen($rekap_dari, true) . ' s/d ' . tgl_indo_rekap_absen($rekap_sampai, true);
    }
}

?>
<!doctype html>
<html>

<head>
    <meta charset="utf-8">
    <title>Rekap Presensi Pegawai</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">

    <!-- Select2 -->
    <link href="<?= base_url('assets/vendor/select2/select2.min.css') ?>" rel="stylesheet" />
    <script src="<?= base_url('assets/vendor/jquery/jquery-3.7.1.min.js') ?>"></script>
    <script src="<?= base_url('assets/vendor/select2/select2.min.js') ?>"></script>

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha384-PPIZEGYM1v8zp5Py7UjFb79S58UeqCL9pYVnVPURKEqvioPROaVAJKKLzvH2rDnI" crossorigin="anonymous">

    <style>
        :root {
            --coklat-tua: #6f2f10;
            --coklat: #8a3f1b;
            --coklat-muda: #b87345;
            --cream: #fff8f1;
            --cream-2: #f4eadf;
            --border: #ead5c3;
            --text: #2e1b12;
            --muted: #7a6254;
            --success: #0f7a3b;
            --success-bg: #e9f8ef;
            --danger: #b42318;
            --danger-bg: #fff0ed;
            --warning-bg: #fff7e6;
            --shadow: 0 18px 45px rgba(78, 38, 13, .14);
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at top right, rgba(184, 115, 69, .22), transparent 360px),
                linear-gradient(180deg, #f7efe6 0%, #fffaf5 48%, #f5eadf 100%);
            min-height: 100vh;
        }

        /* ================= HEADER ARSITA ================= */
        .header {
            position: relative;
            min-height: 125px;
            padding: 22px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            overflow: hidden;
            color: #fff;
            background: linear-gradient(135deg, #542008 0%, #7c3516 48%, #9b542d 100%);
            border-bottom-left-radius: 28px;
            border-bottom-right-radius: 28px;
            box-shadow: 0 18px 45px rgba(83, 37, 12, .25);
        }

        /* DEKORASI BACKGROUND */
        .header::before,
        .header::after {
            content: "";
            position: absolute;
            border-radius: 50%;
            pointer-events: none;
        }

        .header::before {
            width: 320px;
            height: 320px;
            top: -220px;
            right: -65px;
            background: rgba(255, 255, 255, .12);
        }

        .header::after {
            width: 210px;
            height: 210px;
            left: -110px;
            bottom: -150px;
            background: rgba(255, 255, 255, .08);
        }

        /* ================= LOGO ================= */
        .header-brand {
            position: relative;
            z-index: 2;
            width: 170px;
            display: flex;
            align-items: center;
            justify-content: flex-start;
        }

        .header-brand img {
            display: block;
            width: auto;
            max-width: 125px;
            max-height: 65px;
            object-fit: contain;
            animation: floatingLogo 3s ease-in-out infinite;
        }

        @keyframes floatingLogo {

            0%,
            100% {
                transform: translateY(0);
                filter: drop-shadow(0 5px 8px rgba(0, 0, 0, .15));
            }

            50% {
                transform: translateY(-8px);
                filter: drop-shadow(0 12px 12px rgba(0, 0, 0, .22));
            }
        }

        /* ================= TITLE ================= */
        .title {
            position: absolute;
            z-index: 2;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            text-align: center;
            white-space: nowrap;
        }

        .title h1 {
            margin: 0;
            color: #fff;
            font-size: 25px;
            line-height: 1.2;
            font-weight: 900;
            letter-spacing: -.4px;
        }

        .title h5 {
            margin: 8px 0 0;
            color: rgba(255, 255, 255, .82);
            font-size: 12px;
            line-height: 1.4;
            font-weight: 500;
        }

        /* ================= ROLE ADMIN ================= */
        .header-role {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-left: 6px;
            padding: 5px 9px;
            border-radius: 999px;
            color: #fff;
            background: rgba(255, 255, 255, .13);
            border: 1px solid rgba(255, 255, 255, .20);
            font-size: 10px;
            font-weight: 800;
        }

        /* ================= ACTION KANAN ================= */
        .header-actions {
            position: relative;
            z-index: 3;
            margin-left: auto;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 9px;
        }

        /* ================= BUTTON KEMBALI ================= */
        .btn-dashboard {
            width: 40px;
            height: 40px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0;
            overflow: hidden;
            white-space: nowrap;
            border-radius: 13px;
            color: #fff;
            background: rgba(255, 255, 255, .13);
            border: 1px solid rgba(255, 255, 255, .24);
            text-decoration: none;
            font-size: 11.5px;
            font-weight: 800;
            box-shadow: 0 8px 20px rgba(53, 21, 7, .12);
            transition:
                width .3s ease,
                padding .3s ease,
                gap .3s ease,
                background .2s ease,
                color .2s ease,
                transform .2s ease;
        }

        .btn-dashboard span {
            max-width: 0;
            opacity: 0;
            overflow: hidden;
            transform: translateX(-6px);
            transition:
                max-width .3s ease,
                opacity .2s ease,
                transform .3s ease;
        }

        .btn-dashboard:hover {
            width: 105px;
            padding: 0 14px;
            gap: 7px;
            color: #713012;
            background: #fff;
            transform: translateY(-2px);
        }

        .btn-dashboard:hover span {
            max-width: 60px;
            opacity: 1;
            transform: translateX(0);
        }

        /* ================= BUTTON LOGOUT ================= */
        .btn-power {
            width: 40px;
            height: 40px;
            padding: 0;
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0;
            overflow: hidden;
            white-space: nowrap;
            border-radius: 13px;
            color: #fff;
            background: rgba(255, 255, 255, .13);
            border: 1px solid rgba(255, 255, 255, .24);
            text-decoration: none;
            font-size: 11.5px;
            font-weight: 800;
            box-shadow: 0 8px 20px rgba(53, 21, 7, .12);
            transition:
                width .3s ease,
                padding .3s ease,
                gap .3s ease,
                background .2s ease,
                color .2s ease,
                transform .2s ease;
        }

        .btn-power span {
            max-width: 0;
            opacity: 0;
            overflow: hidden;
            transform: translateX(-6px);
            transition:
                max-width .3s ease,
                opacity .2s ease,
                transform .3s ease;
        }

        .btn-power:hover {
            width: 100px;
            padding: 0 14px;
            gap: 7px;
            color: #fff;
            background: var(--danger);
            transform: translateY(-2px);
            box-shadow: 0 12px 24px rgba(120, 26, 18, .28);
        }

        .btn-power:hover span {
            max-width: 55px;
            opacity: 1;
            transform: translateX(0);
        }

        .btn-power:active,
        .btn-dashboard:active {
            transform: scale(.96);
        }

        /* ================= CONTAINER ================= */
        .container {
            padding: 22px 20px 36px;
            max-width: 1160px;
            margin: auto;
        }

        /* ================= FILTER ================= */
        .filter-box {
            background: rgba(255, 252, 248, .92);
            padding: 18px;
            border-radius: 18px;
            margin-bottom: 20px;
            border: 1px solid rgba(138, 63, 27, .15);
            box-shadow: var(--shadow);
            backdrop-filter: blur(10px);
        }

        .filter-row {
            display: grid;
            grid-template-columns: repeat(6, minmax(145px, 1fr));
            gap: 14px;
            align-items: end;
        }

        .filter-row>div {
            min-width: 0;
        }

        .filter-row label {
            color: #4b240f;
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 7px;
            display: block;
        }

        .filter-row label i {
            color: var(--coklat);
            margin-right: 5px;
        }

        .filter-row input,
        .filter-row select {
            width: 100%;
            height: 39px;
            padding: 8px 12px;
            border-radius: 11px;
            border: 1px solid #dfc6b1;
            font-size: 13px;
            background: #fffdfb;
            color: var(--text);
            transition: .18s ease;
        }

        .filter-row input[type="date"] {
            appearance: none;
            -webkit-appearance: none;
        }

        .filter-row input:focus,
        .filter-row select:focus {
            border-color: var(--coklat);
            box-shadow: 0 0 0 4px rgba(138, 63, 27, .11);
            outline: none;
        }

        /* ================= BUTTON ================= */
        .filter-btn {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            grid-column: span 2;
        }

        .filter-btn button,
        .filter-btn a,
        .btn-export {
            min-height: 39px;
            padding: 10px 14px;
            border-radius: 11px;
            border: 1px solid transparent;
            font-weight: 800;
            cursor: pointer;
            white-space: nowrap;
            text-decoration: none;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            transition: .18s ease;
        }

        .filter-btn button[type="submit"],
        .btn-export {
            background: linear-gradient(135deg, #7b3515, #9b4b21);
            color: white;
            box-shadow: 0 8px 18px rgba(138, 63, 27, .22);
        }

        .filter-btn button[type="submit"]:hover,
        .btn-export:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 23px rgba(138, 63, 27, .28);
        }

        .filter-btn .btn-back {
            background: #f5e8db;
            color: #6f2f10;
            border-color: #ead0bd;
        }

        .filter-btn .btn-back:hover {
            background: #ead8c6;
        }

        .filter-btn .reset {
            color: #6f2f10;
            background: #fffaf5;
            border-color: #ead0bd;
        }

        .filter-btn .reset:hover {
            background: #f7e9dc;
        }

        .export-wrap {
            display: flex;
            align-items: end;
        }

        /* ================= SUMMARY ================= */
        .summary-grid {
            display: grid;
            grid-template-columns: minmax(265px, 1.25fr) repeat(3, minmax(170px, .85fr));
            gap: 14px;
            margin-bottom: 20px;
        }

        .summary-card {
            background: rgba(255, 252, 248, .94);
            border: 1px solid rgba(138, 63, 27, .14);
            border-radius: 17px;
            padding: 16px;
            box-shadow: 0 13px 34px rgba(78, 38, 13, .11);
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }

        .summary-content {
            min-width: 0;
            flex: 1;
        }

        .summary-icon {
            width: 42px;
            height: 42px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #f5e4d5;
            color: #7b3515;
            font-size: 17px;
            flex: 0 0 auto;
        }

        .summary-card.danger .summary-icon {
            background: var(--danger-bg);
            color: var(--danger);
        }

        .summary-card.success .summary-icon {
            background: var(--success-bg);
            color: var(--success);
        }

        .summary-label {
            color: var(--muted);
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 3px;
        }

        .period-label {
            color: #5b2a12;
            font-size: 13px;
            line-height: 1.25;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .summary-value {
            color: var(--text);
            font-size: 22px;
            font-weight: 900;
            line-height: 1;
        }

        .value-with-unit {
            display: flex;
            align-items: baseline;
            gap: 6px;
            flex-wrap: wrap;
        }

        .value-with-unit span {
            font-size: 12px;
            font-weight: 900;
            color: #7a4c31;
            text-transform: lowercase;
        }

        .summary-note {
            margin-top: 4px;
            color: #9a7a67;
            font-size: 11px;
            font-weight: 700;
            line-height: 1.25;
            white-space: normal;
        }

        .period-note {
            color: #7a4c31;
            font-weight: 800;
            overflow-wrap: anywhere;
        }

        /* ================= TABLE ================= */
        .table-card {
            background: rgba(255, 252, 248, .94);
            border: 1px solid rgba(138, 63, 27, .14);
            border-radius: 18px;
            box-shadow: var(--shadow);
            overflow: hidden;
        }

        .table-title {
            padding: 16px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            border-bottom: 1px solid #ead5c3;
        }

        .table-title h3 {
            margin: 0;
            font-size: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
            color: #4b240f;
        }

        .table-title h3 i {
            width: 31px;
            height: 31px;
            border-radius: 10px;
            background: #8a3f1b;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
        }

        .table-title .hint {
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
        }

        .table-wrapper {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        table {
            width: 100%;
            min-width: 980px;
            border-collapse: separate;
            border-spacing: 0;
            box-shadow: none;
        }

        thead {
            background: #783515;
            color: white;
        }

        th,
        td {
            padding: 12px 13px;
            font-size: 12.5px;
            white-space: nowrap;
            border-bottom: 1px solid #efdfd0;
            vertical-align: middle;
        }

        th {
            font-size: 12px;
            letter-spacing: .1px;
            font-weight: 900;
            text-align: left;
        }

        th i {
            margin-right: 6px;
            opacity: .92;
        }

        tbody tr:nth-child(even) {
            background: #fff9f4;
        }

        tbody tr:hover {
            background: #f8eadc;
        }

        tfoot tr {
            background: #f1dfce !important;
            font-weight: 900;
            color: #4b240f;
        }

        .nama-cell {
            font-weight: 800;
            color: #32180c;
        }

        .muted-cell {
            color: #7a6254;
            font-weight: 700;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 24px;
            padding: 5px 9px;
            border-radius: 999px;
            border: 1px solid transparent;
            font-weight: 900;
            font-size: 12px;
            line-height: 1;
        }

        .badge-date,
        .badge-shift,
        .badge-time {
            background: #fff6ec;
            color: #4b240f;
            border-color: #e7cbb5;
        }

        .badge-telat {
            background: var(--danger-bg);
            color: var(--danger);
            border-color: #ffc8bd;
        }

        .badge-lembur {
            background: var(--success-bg);
            color: var(--success);
            border-color: #bae8cb;
        }

        .badge-muted {
            background: #f1ede9;
            color: #8a7a70;
            border-color: #ddd2ca;
        }

        .status-ok {
            background: var(--success-bg);
            color: var(--success);
            border-color: #bae8cb;
        }

        .status-bad {
            background: var(--danger-bg);
            color: var(--danger);
            border-color: #ffc8bd;
        }

        .empty-row {
            padding: 28px !important;
            text-align: center;
            color: var(--muted);
            font-weight: 800;
        }

        /* ================= DETAIL TELAT MODAL ================= */
        .late-action-card {
            background: rgba(255, 252, 248, .94);
            border: 1px solid rgba(138, 63, 27, .14);
            border-radius: 18px;
            box-shadow: 0 13px 34px rgba(78, 38, 13, .11);
            margin: -4px 0 20px;
            padding: 15px 17px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
        }

        .late-action-info {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }

        .late-action-icon {
            width: 39px;
            height: 39px;
            border-radius: 13px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--danger-bg);
            color: var(--danger);
            flex: 0 0 auto;
        }

        .late-action-title {
            margin: 0 0 3px;
            font-size: 14px;
            font-weight: 900;
            color: #4b240f;
        }

        .late-action-subtitle {
            margin: 0;
            font-size: 12px;
            font-weight: 800;
            color: #7a6254;
            line-height: 1.35;
        }

        .btn-late-modal {
            border: 0;
            background: linear-gradient(135deg, #b42318, #d24b38);
            color: #fff;
            border-radius: 12px;
            padding: 11px 14px;
            font-size: 12.5px;
            font-weight: 900;
            cursor: pointer;
            box-shadow: 0 10px 22px rgba(180, 35, 24, .20);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
        }

        .btn-late-modal:hover {
            transform: translateY(-1px);
            box-shadow: 0 14px 26px rgba(180, 35, 24, .26);
        }

        .late-modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(24, 12, 7, .55);
            z-index: 9999;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 18px;
        }

        .late-modal-overlay.show {
            display: flex;
        }

        .late-modal {
            width: min(980px, 96vw);
            max-height: 88vh;
            background: #fffaf5;
            border-radius: 18px;
            box-shadow: 0 28px 80px rgba(24, 12, 7, .35);
            overflow: hidden;
            border: 1px solid #ead5c3;
            display: flex;
            flex-direction: column;
        }

        .late-modal-header {
            padding: 15px 18px;
            background: linear-gradient(135deg, #6f2f10, #8a3f1b);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .late-modal-header h3 {
            margin: 0;
            font-size: 15px;
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .late-modal-close {
            width: 34px;
            height: 34px;
            border-radius: 11px;
            border: 1px solid rgba(255, 255, 255, .28);
            background: rgba(255, 255, 255, .14);
            color: #fff;
            cursor: pointer;
            font-weight: 900;
        }

        .late-modal-body {
            padding: 15px 18px 17px;
            overflow: auto;
        }

        .late-modal-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(150px, 1fr));
            gap: 10px;
            margin-bottom: 12px;
        }

        .late-modal-stat {
            border: 1px solid #ead5c3;
            background: #fff;
            border-radius: 14px;
            padding: 10px 12px;
        }

        .late-modal-stat span {
            display: block;
            color: #7a6254;
            font-size: 11px;
            font-weight: 900;
            margin-bottom: 4px;
        }

        .late-modal-stat b {
            color: #4b240f;
            font-size: 18px;
            font-weight: 900;
        }

        .late-modal-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            flex-wrap: wrap;
        }

        .late-modal-search {
            width: min(360px, 100%);
            height: 38px;
            border-radius: 11px;
            border: 1px solid #dfc6b1;
            padding: 8px 12px;
            background: #fff;
            color: var(--text);
            font-size: 13px;
            outline: none;
        }

        .late-modal-search:focus {
            border-color: var(--coklat);
            box-shadow: 0 0 0 4px rgba(138, 63, 27, .11);
        }

        .late-modal-note {
            font-size: 12px;
            color: #7a6254;
            font-weight: 800;
        }

        .late-modal-table-wrap {
            overflow-x: auto;
            border: 1px solid #ead5c3;
            border-radius: 14px;
            background: #fff;
        }

        .late-modal-table {
            width: 100%;
            min-width: 720px;
            border-collapse: collapse;
        }

        .late-modal-table th {
            background: #783515;
            color: #fff;
            font-size: 12px;
            padding: 11px 12px;
            text-align: left;
            white-space: nowrap;
        }

        .late-modal-table td {
            padding: 11px 12px;
            border-bottom: 1px solid #efdfd0;
            font-size: 12.5px;
            white-space: nowrap;
        }

        .late-modal-table tr:nth-child(even) td {
            background: #fff9f4;
        }

        .late-modal-table tr.is-hidden {
            display: none;
        }

        .late-pagination {
            margin-top: 12px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .late-pagination button {
            min-width: 34px;
            height: 34px;
            border-radius: 10px;
            border: 1px solid #dcc5b3;
            background: #fff;
            color: #6f2f10;
            font-weight: 900;
            cursor: pointer;
        }

        .late-pagination button.active {
            background: #8a3f1b;
            color: #fff;
            border-color: #8a3f1b;
        }

        .late-pagination button:disabled {
            opacity: .45;
            cursor: not-allowed;
        }

        .late-empty {
            text-align: center;
            padding: 22px !important;
            color: #7a6254;
            font-weight: 800;
        }

        .late-chip-danger {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 9px;
            border-radius: 999px;
            background: var(--danger-bg);
            color: var(--danger);
            border: 1px solid #ffc8bd;
            font-weight: 900;
        }

        .late-chip-neutral {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 9px;
            border-radius: 999px;
            background: #fff6ec;
            color: #4b240f;
            border: 1px solid #e7cbb5;
            font-weight: 900;
        }

        /* ================= PAGINATION ================= */
        .pagination {
            margin-top: 20px;
            text-align: center;
        }

        .pagination a,
        .pagination b {
            display: inline-flex;
            min-width: 34px;
            height: 34px;
            align-items: center;
            justify-content: center;
            padding: 8px 12px;
            margin: 2px;
            border-radius: 11px;
            border: 1px solid #dcc5b3;
            text-decoration: none;
            font-weight: 900;
            color: #6f2f10;
            background: #fffaf5;
        }

        .pagination b {
            background: #8a3f1b;
            color: white;
            border-color: #8a3f1b;
        }

        .pagination a:hover {
            background: #f2dfcc;
        }

        /* ================= SELECT2 ================= */
        .select2-container {
            width: 100% !important;
        }

        .select2-container--default .select2-selection--single {
            height: 39px;
            padding: 4px 9px;
            border-radius: 11px;
            border: 1px solid #dfc6b1;
            background: #fffdfb;
        }

        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 29px;
            color: var(--text);
            font-size: 13px;
        }

        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 37px;
        }

        .select2-dropdown {
            border: 1px solid #dfc6b1;
            border-radius: 11px;
            overflow: hidden;
        }

        .select2-container--default .select2-results__option--highlighted[aria-selected] {
            background: #8a3f1b;
        }

        @media (max-width: 1100px) {
            .filter-row {
                grid-template-columns: repeat(3, minmax(160px, 1fr));
            }

            .summary-grid {
                grid-template-columns: repeat(2, minmax(220px, 1fr));
            }

            .period-card {
                grid-column: 1 / -1;
            }
        }

        @media (max-width: 768px) {
            .container {
                padding: 16px 12px 30px;
            }

            /* ================= HEADER RESPONSIVE ================= */
            @media (max-width: 640px) {

                .header {
                    min-height: 105px;
                    padding: 16px 14px;
                    justify-content: space-between;
                    border-bottom-left-radius: 22px;
                    border-bottom-right-radius: 22px;
                }

                .header-brand {
                    width: 60px;
                }

                .header-brand img {
                    max-width: 58px;
                    max-height: 48px;
                }

                .title {
                    left: 50%;
                    top: 50%;
                    max-width: calc(100% - 160px);
                    transform: translate(-50%, -50%);
                }

                .title h1 {
                    font-size: 16px;
                }

                .title h5 {
                    margin-top: 5px;
                    font-size: 9px;
                }

                .header-role {
                    margin-left: 3px;
                    padding: 3px 6px;
                    font-size: 8px;
                }

                .header-actions {
                    gap: 5px;
                }

                .btn-dashboard,
                .btn-power {
                    width: 35px;
                    height: 35px;
                    padding: 0;
                    border-radius: 11px;
                }

                .btn-dashboard span,
                .btn-power span {
                    display: none;
                }

                .btn-dashboard:hover,
                .btn-power:hover {
                    width: 35px;
                    padding: 0;
                    gap: 0;
                }
            }

            .filter-box {
                padding: 14px;
                border-radius: 15px;
            }

            .filter-row {
                grid-template-columns: 1fr;
                gap: 13px;
            }

            .filter-btn,
            .export-wrap {
                grid-column: span 1;
            }

            .summary-grid {
                grid-template-columns: 1fr;
            }

            .period-card {
                grid-column: auto;
            }

            .summary-card {
                padding: 14px;
            }

            .summary-value {
                font-size: 24px;
            }

            .period-label {
                font-size: 12.5px;
            }

            .filter-btn button,
            .filter-btn a,
            .btn-export {
                width: 100%;
            }

            .table-title {
                align-items: flex-start;
                flex-direction: column;
            }

            .late-detail-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .late-day summary {
                grid-template-columns: 1fr;
                align-items: flex-start;
            }

            .late-mini-badge {
                justify-content: flex-start;
                width: fit-content;
            }

            .late-person {
                width: 100%;
                border-radius: 12px;
                justify-content: space-between;
            }

            .late-person .late-name {
                max-width: none;
                white-space: normal;
            }
        }

        @media (max-width: 768px) {
            .late-action-card {
                align-items: stretch;
                flex-direction: column;
            }

            .btn-late-modal {
                width: 100%;
                justify-content: center;
            }

            .late-modal-overlay {
                padding: 10px;
                align-items: flex-end;
            }

            .late-modal {
                width: 100%;
                max-height: 92vh;
                border-radius: 18px 18px 0 0;
            }

            .late-modal-summary {
                grid-template-columns: 1fr;
            }
        }
    </style>
    <script>
        $(document).ready(function() {
            $('select[name="divisi_id"]').select2({
                placeholder: "-- Semua Divisi --",
                allowClear: true,
                width: 'resolve'
            });

            $('select[name="user_id"]').select2({
                placeholder: "-- Semua Pegawai --",
                allowClear: true,
                width: 'resolve'
            });

            $('select[name="tipe_pegawai_id"]').select2({
                placeholder: "-- Semua Tipe --",
                allowClear: true,
                width: 'resolve'
            });
        });
    </script>
</head>

<body>
    <!-- ================= HEADER ================= -->
    <header class="header">

        <!-- KIRI : LOGO ARSITA -->
        <div class="header-brand">
            <img src="<?= base_url('assets/image/logo-arsita.png') ?>"
                alt="Logo ARSITA">
        </div>

        <!-- TENGAH : JUDUL -->
        <div class="title">
            <h1>Rekap Presensi Pegawai</h1>

            <h5>
                Halo, <?= htmlspecialchars(
                            $this->session->userdata('admin_name')
                        ) ?>

                <span class="header-role">
                    <i class="fa-solid fa-user-shield"></i>
                    Admin
                </span>
            </h5>
        </div>

        <!-- KANAN : ACTION -->
        <div class="header-actions">

            <a href="<?= base_url('index.php/admin/dashboard') ?>"
                class="btn-dashboard"
                title="Kembali">

                <i class="fa-solid fa-arrow-left"></i>
                <span>Kembali</span>
            </a>

            <a href="<?= base_url('index.php/admin/login/logout') ?>"
                class="btn-power"
                title="Logout">

                <i class="fa-solid fa-power-off"></i>
                <span>Logout</span>
            </a>

        </div>

    </header>

    <div class="container">
        <!-- FILTER -->
        <div class="filter-box">
            <form method="get">
                <div class="filter-row">
                    <div>
                        <label><i class="fa-regular fa-calendar-days"></i> Dari Tanggal</label>
                        <input type="date" name="dari" value="<?= htmlspecialchars($dari) ?>">
                    </div>
                    <div>
                        <label><i class="fa-regular fa-calendar-check"></i> Sampai Tanggal</label>
                        <input type="date" name="sampai" value="<?= htmlspecialchars($sampai) ?>">
                    </div>
                    <div>
                        <label><i class="fa-solid fa-user"></i> Pegawai</label>
                        <select name="user_id">
                            <option value="">-- Semua Pegawai --</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?= $u->karyawanid ?>" <?= ($user_id == $u->karyawanid ? 'selected' : '') ?>>
                                    <?= htmlspecialchars(!empty($u->nama_asli) ? $u->nama_asli : $u->nama) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label><i class="fa-solid fa-building-user"></i> Divisi</label>
                        <select name="divisi_id">
                            <option value="">-- Semua Divisi --</option>
                            <?php foreach (($divisi_list ?? []) as $d): ?>
                                <option value="<?= $d->divisiid ?>" <?= ($divisi_id == $d->divisiid ? 'selected' : '') ?>>
                                    <?= htmlspecialchars($d->namadiv) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label><i class="fa-solid fa-id-card"></i> Status Pegawai</label>
                        <select name="status_pegawai">
                            <option value="">-- Semua Status --</option>
                            <?php foreach ($status_list as $s): ?>
                                <option value="<?= htmlspecialchars($s) ?>"
                                    <?= ($status_pegawai === $s ? 'selected' : '') ?>>
                                    <?= htmlspecialchars($s) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label><i class="fa-solid fa-user-doctor"></i> Tipe Pegawai</label>
                        <select name="tipe_pegawai_id">
                            <option value="">-- Semua Tipe --</option>
                            <option value="1" <?= (($tipe_pegawai_id ?? '') === '1' ? 'selected' : '') ?>>Dokter</option>
                            <option value="2" <?= (($tipe_pegawai_id ?? '') === '2' ? 'selected' : '') ?>>Perawat</option>
                        </select>
                    </div>
                    <div>
                        <label><i class="fa-solid fa-clock"></i> Status</label>
                        <select name="telat">
                            <option value="">-- Semua --</option>
                            <option value="1" <?= ($telat === '1' ? 'selected' : '') ?>>Telat</option>
                            <option value="0" <?= ($telat === '0' ? 'selected' : '') ?>>Tidak Telat</option>
                        </select>
                    </div>
                    <div class="filter-btn">
                        <button type="submit"><i class="fa-solid fa-magnifying-glass"></i> Cari</button>
                        <a href="<?= base_url('index.php/admin/rekap') ?>" class="reset"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                    </div>
                    <div class="export-wrap">
                        <a href="<?= base_url('index.php/admin/rekap/export_excel?' . $_SERVER['QUERY_STRING']) ?>"
                            class="btn-export">
                            <i class="fa-solid fa-file-excel"></i> Export Excel
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- RINGKASAN: count dari $rows yang sedang tampil -->
        <div class="summary-grid summary-grid-4">
            <div class="summary-card period-card">
                <span class="summary-icon"><i class="fa-solid fa-users"></i></span>
                <div class="summary-content">
                    <div class="summary-label period-label"><?= htmlspecialchars($judul_card_rekap) ?></div>
                    <div class="summary-value value-with-unit">
                        <?= $rekap_total_pegawai ?> <span>pegawai</span>
                    </div>
                    <div class="summary-note period-note"><?= htmlspecialchars($subjudul_card_rekap) ?></div>
                </div>
            </div>
            <div class="summary-card">
                <span class="summary-icon"><i class="fa-solid fa-clipboard-list"></i></span>
                <div>
                    <div class="summary-label">Riwayat Absen</div>
                    <div class="summary-value value-with-unit">
                        <?= $rekap_total_presensi ?> <span>baris</span>
                    </div>
                    <div class="summary-note">semua hasil filter</div>
                </div>
            </div>
            <div class="summary-card danger">
                <span class="summary-icon"><i class="fa-solid fa-user-clock"></i></span>
                <div>
                    <div class="summary-label">Pegawai Telat</div>
                    <div class="summary-value value-with-unit">
                        <?= $rekap_telat_orang ?> <span>pegawai</span>
                    </div>
                    <div class="summary-note">pernah telat</div>
                </div>
            </div>
            <div class="summary-card success">
                <span class="summary-icon"><i class="fa-solid fa-user-check"></i></span>
                <div>
                    <div class="summary-label">Pegawai Tepat Waktu</div>
                    <div class="summary-value value-with-unit">
                        <?= $rekap_tepat_orang ?> <span>pegawai</span>
                    </div>
                    <div class="summary-note">tidak telat</div>
                </div>
            </div>
        </div>

        <?php if (!empty($rekap_telat_modal_rows)): ?>
            <!-- RINGKASAN TELAT + MODAL -->
            <div class="late-action-card">
                <div class="late-action-info">
                    <span class="late-action-icon"><i class="fa-solid fa-user-clock"></i></span>
                    <div>
                        <p class="late-action-title">Rincian Pegawai Telat</p>
                        <p class="late-action-subtitle">
                            Ada <?= $rekap_telat_orang ?> pegawai pernah telat dari semua hasil filter.
                            Klik tombol untuk lihat daftar lengkap tanpa memenuhi halaman rekap.
                        </p>
                    </div>
                </div>
                <button type="button" class="btn-late-modal" onclick="openLateModal()">
                    <i class="fa-solid fa-eye"></i> Lihat Pegawai Telat
                </button>
            </div>

            <div class="late-modal-overlay" id="lateModalOverlay" onclick="closeLateModal(event)">
                <div class="late-modal" onclick="event.stopPropagation()">
                    <div class="late-modal-header">
                        <h3><i class="fa-solid fa-user-clock"></i> Daftar Pegawai Telat</h3>
                        <button type="button" class="late-modal-close" onclick="closeLateModal()">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>

                    <div class="late-modal-body">
                        <div class="late-modal-summary">
                            <div class="late-modal-stat">
                                <span>Pegawai Telat</span>
                                <b><?= $rekap_telat_orang ?></b>
                            </div>
                            <div class="late-modal-stat">
                                <span>Kejadian Telat</span>
                                <b><?= count($rekap_telat_modal_rows) ?></b>
                            </div>
                            <div class="late-modal-stat">
                                <span>Periode</span>
                                <b style="font-size:13px;"><?= htmlspecialchars($subjudul_card_rekap) ?></b>
                            </div>
                        </div>

                        <div class="late-modal-toolbar">
                            <input type="text" id="lateSearchInput" class="late-modal-search" placeholder="Cari nama / tanggal / jam..." onkeyup="filterLateRows()">
                            <div class="late-modal-note">
                                <i class="fa-solid fa-circle-info"></i> Tampil 5 data per halaman
                            </div>
                        </div>

                        <div class="late-modal-table-wrap">
                            <table class="late-modal-table">
                                <thead>
                                    <tr>
                                        <th style="width:60px;">No</th>
                                        <th>Tanggal</th>
                                        <th>Nama Pegawai</th>
                                        <th>Jam Masuk</th>
                                        <th>Durasi Telat</th>
                                    </tr>
                                </thead>
                                <tbody id="lateTableBody">
                                    <?php foreach ($rekap_telat_modal_rows as $idx_lt => $lt): ?>
                                        <tr class="late-row">
                                            <td><?= $idx_lt + 1 ?></td>
                                            <td>
                                                <span class="late-chip-neutral">
                                                    <i class="fa-regular fa-calendar"></i>
                                                    <?= !empty($lt['tanggal']) && $lt['tanggal'] != '-' ? tgl_indo_rekap_absen($lt['tanggal']) : '-' ?>
                                                </span>
                                            </td>
                                            <td><b><?= htmlspecialchars($lt['nama']) ?></b></td>
                                            <td>
                                                <span class="late-chip-neutral">
                                                    <i class="fa-solid fa-right-to-bracket"></i>
                                                    <?= htmlspecialchars($lt['jam_masuk']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="late-chip-danger">
                                                    <i class="fa-solid fa-stopwatch"></i>
                                                    <?= htmlspecialchars(format_telat_rekap_absen($lt['total_telat'])) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr id="lateEmptyRow" style="display:none;">
                                        <td colspan="5" class="late-empty">
                                            <i class="fa-regular fa-folder-open"></i> Data tidak ditemukan
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="late-pagination" id="latePagination"></div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- TABLE -->
        <div class="table-card">
            <div class="table-title">
                <h3><i class="fa-solid fa-list-check"></i> Data Rekap Harian</h3>
                <div class="hint"><i class="fa-solid fa-circle-info"></i> Tanggal tetap tampil per baris sesuai data presensi</div>
            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th><i class="fa-solid fa-hashtag"></i>No</th>
                            <th><i class="fa-solid fa-user"></i>Nama</th>
                            <th><i class="fa-solid fa-building"></i>Divisi</th>
                            <th><i class="fa-solid fa-id-badge"></i>Status Pegawai</th>
                            <th><i class="fa-regular fa-calendar"></i>Tanggal</th>
                            <th><i class="fa-solid fa-layer-group"></i>Shift</th>
                            <th><i class="fa-regular fa-clock"></i>Jadwal Masuk</th>
                            <th><i class="fa-solid fa-right-to-bracket"></i>Jam Masuk</th>
                            <th><i class="fa-solid fa-right-from-bracket"></i>Jam Pulang</th>
                            <th><i class="fa-solid fa-stopwatch"></i>Telat</th>
                            <th><i class="fa-solid fa-hourglass-half"></i>Lembur</th>
                            <th><i class="fa-solid fa-circle-check"></i>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="12" class="empty-row">
                                    <i class="fa-regular fa-folder-open"></i> Tidak ada data
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php
                            // var_dump($rows);
                            foreach ($rows as $i => $r): ?>
                                <tr>
                                    <td class="muted-cell"><?= $offset + $i + 1 ?></td>
                                    <td class="nama-cell"><?= htmlspecialchars($r['nama']) ?></td>
                                    <td>
                                        <?= isset($karyawan_map[$r['karyawan_id']]->namadiv) && $karyawan_map[$r['karyawan_id']]->namadiv !== ''
                                            ? htmlspecialchars($karyawan_map[$r['karyawan_id']]->namadiv)
                                            : '-' ?>
                                    </td>
                                    <td>
                                        <?= isset($karyawan_map[$r['karyawan_id']]->status_pegawai)
                                            ? htmlspecialchars($karyawan_map[$r['karyawan_id']]->status_pegawai)
                                            : '-' ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-date">
                                            <i class="fa-regular fa-calendar"></i>
                                            <?= $r['tanggal'] ? date('d-m-Y', strtotime($r['tanggal'])) : '-' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-shift">
                                            <i class="fa-solid fa-layer-group"></i>
                                            <?= htmlspecialchars($r['shift']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-time">
                                            <i class="fa-regular fa-clock"></i>
                                            <?= $r['jadwal_masuk'] ? date('H:i', strtotime($r['jadwal_masuk'])) : '-' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-time">
                                            <i class="fa-solid fa-right-to-bracket"></i>
                                            <?= $r['jam_masuk'] ? date('H:i', strtotime($r['jam_masuk'])) : '-' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-time">
                                            <i class="fa-solid fa-right-from-bracket"></i>
                                            <?= $r['jam_pulang'] ? date('H:i', strtotime($r['jam_pulang'])) : '-' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?= !empty($r['telat']) ? 'badge-telat' : 'badge-muted' ?>">
                                            <i class="fa-solid fa-stopwatch"></i>
                                            <?= $r['total_telat'] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?= !empty($r['lembur']) ? 'badge-lembur' : 'badge-muted' ?>">
                                            <i class="fa-solid fa-hourglass-half"></i>
                                            <?= $r['total_lembur'] ?? '00:00' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($r['telat'])): ?>
                                            <span class="badge status-bad">
                                                <i class="fa-solid fa-triangle-exclamation"></i> Telat
                                            </span>
                                        <?php else: ?>
                                            <span class="badge status-ok">
                                                <i class="fa-solid fa-circle-check"></i> Tepat
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="9" style="text-align:right">TOTAL</td>
                            <td style="text-align:center">
                                <span class="badge badge-telat">
                                    <i class="fa-solid fa-stopwatch"></i> <?= $totalTelat ?>
                                </span>
                            </td>
                            <td style="text-align:center">
                                <span class="badge badge-lembur">
                                    <i class="fa-solid fa-hourglass-half"></i> <?= $totalLembur ?>
                                </span>
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="pagination"><?= $pagination ?></div>
    </div>


    <script>
        var lateCurrentPage = 1;
        var latePerPage = 5;

        function openLateModal() {
            var modal = document.getElementById('lateModalOverlay');
            if (modal) {
                modal.classList.add('show');
                document.body.style.overflow = 'hidden';
                lateCurrentPage = 1;
                renderLateRows();
            }
        }

        function closeLateModal(event) {
            if (event && event.target && event.target.id !== 'lateModalOverlay') {
                return;
            }

            var modal = document.getElementById('lateModalOverlay');
            if (modal) {
                modal.classList.remove('show');
                document.body.style.overflow = '';
            }
        }

        function getLateMatchedRows() {
            var input = document.getElementById('lateSearchInput');
            var keyword = input ? input.value.toLowerCase().trim() : '';
            var rows = Array.prototype.slice.call(document.querySelectorAll('#lateTableBody tr.late-row'));

            return rows.filter(function(row) {
                if (!keyword) return true;
                return row.innerText.toLowerCase().indexOf(keyword) !== -1;
            });
        }

        function filterLateRows() {
            lateCurrentPage = 1;
            renderLateRows();
        }

        function renderLateRows() {
            var allRows = Array.prototype.slice.call(document.querySelectorAll('#lateTableBody tr.late-row'));
            var matchedRows = getLateMatchedRows();
            var emptyRow = document.getElementById('lateEmptyRow');
            var totalPages = Math.max(1, Math.ceil(matchedRows.length / latePerPage));

            if (lateCurrentPage > totalPages) lateCurrentPage = totalPages;
            if (lateCurrentPage < 1) lateCurrentPage = 1;

            allRows.forEach(function(row) {
                row.classList.add('is-hidden');
            });

            var start = (lateCurrentPage - 1) * latePerPage;
            var end = start + latePerPage;

            matchedRows.slice(start, end).forEach(function(row) {
                row.classList.remove('is-hidden');
            });

            if (emptyRow) {
                emptyRow.style.display = matchedRows.length === 0 ? '' : 'none';
            }

            renderLatePagination(totalPages, matchedRows.length);
        }

        function renderLatePagination(totalPages, totalData) {
            var box = document.getElementById('latePagination');
            if (!box) return;

            if (totalData === 0) {
                box.innerHTML = '';
                return;
            }

            var html = '';

            html += '<button type="button" onclick="changeLatePage(' + (lateCurrentPage - 1) + ')" ' + (lateCurrentPage === 1 ? 'disabled' : '') + '><i class="fa-solid fa-chevron-left"></i></button>';

            for (var i = 1; i <= totalPages; i++) {
                if (
                    i === 1 ||
                    i === totalPages ||
                    (i >= lateCurrentPage - 1 && i <= lateCurrentPage + 1)
                ) {
                    html += '<button type="button" class="' + (i === lateCurrentPage ? 'active' : '') + '" onclick="changeLatePage(' + i + ')">' + i + '</button>';
                } else if (i === lateCurrentPage - 2 || i === lateCurrentPage + 2) {
                    html += '<button type="button" disabled>…</button>';
                }
            }

            html += '<button type="button" onclick="changeLatePage(' + (lateCurrentPage + 1) + ')" ' + (lateCurrentPage === totalPages ? 'disabled' : '') + '><i class="fa-solid fa-chevron-right"></i></button>';

            box.innerHTML = html;
        }

        function changeLatePage(page) {
            lateCurrentPage = page;
            renderLateRows();
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                var modal = document.getElementById('lateModalOverlay');
                if (modal && modal.classList.contains('show')) {
                    closeLateModal();
                }
            }
        });

        document.addEventListener('DOMContentLoaded', function() {
            renderLateRows();
        });
    </script>

</body>

</html>