<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Rekap Presensi Bulanan</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">

    <!-- Select2 & jQuery -->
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
            --warning: #d35400;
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
            max-width: 1240px;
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

        .filter-form {
            margin: 0;
        }

        .filter-group.time-mode {
            margin-bottom: 14px;
        }

        .filter-group.time-mode>label {
            color: #4b240f;
            font-size: 12px;
            font-weight: 900;
            margin-bottom: 8px;
            display: block;
        }

        .time-toggle {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 4px;
        }

        .time-toggle label {
            min-height: 38px;
            padding: 9px 13px;
            border-radius: 999px;
            background: #fffaf5;
            border: 1px solid #ead0bd;
            cursor: pointer;
            font-size: 13px;
            font-weight: 800;
            color: #6f2f10;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: .18s ease;
        }

        .time-toggle label:hover {
            background: #f7e9dc;
        }

        .time-toggle input {
            accent-color: #8a3f1b;
            margin: 0;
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

        .time-selection {
            grid-column: span 2;
            display: flex;
            gap: 14px !important;
            align-items: end !important;
            flex-wrap: wrap;
        }

        #filter-bulanan,
        #filter-periode {
            display: flex;
            gap: 14px !important;
            align-items: end;
            flex-wrap: wrap;
        }

        .filter-row label {
            color: #4b240f;
            font-size: 12px;
            font-weight: 900;
            margin-bottom: 7px;
            display: block;
        }

        .filter-row input,
        .filter-row select {
            width: 100%;
            min-width: 0;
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

        .filter-row select[style],
        .filter-row .select2-container {
            width: 100% !important;
        }

        /* ================= BUTTON ================= */
        .filter-btn {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: end;
        }

        .filter-btn button,
        .btn-export {
            min-height: 39px;
            padding: 10px 14px;
            border-radius: 11px;
            border: 1px solid transparent;
            font-weight: 900;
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
            background: linear-gradient(135deg, #7b3515, #9b4b21) !important;
            color: white !important;
            box-shadow: 0 8px 18px rgba(138, 63, 27, .22);
        }

        .filter-btn button[type="submit"]:hover,
        .btn-export:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 23px rgba(138, 63, 27, .28);
        }

        .filter-btn .btn-back {
            background: #f5e8db !important;
            color: #6f2f10 !important;
            border-color: #ead0bd !important;
            box-shadow: none;
        }

        .filter-btn .btn-back:hover {
            background: #ead8c6 !important;
        }

        #btnExportExcel {
            margin-top: auto;
        }

        /* ================= TABLE CARD ================= */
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
            background: rgba(255, 250, 245, .94);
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
            font-weight: 800;
        }

        .table-wrapper {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            background: rgba(255, 252, 248, .94);
            padding: 0;
            border-radius: 0;
            box-shadow: none;
        }

        table {
            width: 100%;
            min-width: 980px;
            border-collapse: separate;
            border-spacing: 0;
            box-shadow: none;
        }

        /* =========================================================
           FIX LEBAR KOLOM TANGGAL
           Isi badge cuti / presensi tidak boleh melebarkan satu tanggal.
           Semua kolom tanggal dibuat sama persis.
           ========================================================= */
        table.rekap-bulanan-table {
            table-layout: fixed;
            width: auto;
            min-width: 100%;
        }

        table.rekap-bulanan-table th.date-cell,
        table.rekap-bulanan-table td.date-cell {
            width: 68px !important;
            min-width: 68px !important;
            max-width: 68px !important;
            padding-left: 4px !important;
            padding-right: 4px !important;
            box-sizing: border-box;
            overflow: hidden;
        }

        table.rekap-bulanan-table td.date-cell .cuti-wrap {
            max-width: 60px;
            min-width: 58px;
            margin-left: auto;
            margin-right: auto;
            box-sizing: border-box;
        }

        table.rekap-bulanan-table td.date-cell .btn-absen-detail {
            max-width: 60px;
            margin-left: auto;
            margin-right: auto;
        }

        thead {
            background: #783515;
            color: white;
            position: sticky;
            top: 0;
            z-index: 2;
        }

        th,
        td {
            padding: 11px 10px;
            font-size: 12.5px;
            white-space: nowrap;
            border-right: 1px solid #efdfd0;
            border-bottom: 1px solid #efdfd0;
            text-align: center;
            vertical-align: middle;
        }

        th {
            font-size: 12px;
            letter-spacing: .1px;
            font-weight: 900;
            background: #783515;
            color: white;
        }

        tbody tr:nth-child(even) {
            background: #fff9f4;
        }

        tbody tr:hover {
            background: #f8eadc;
        }

        td.name {
            text-align: left;
            font-weight: 900;
            color: #32180c;
            background: #fffaf5;
            position: sticky;
            left: 0;
            z-index: 1;
            min-width: 210px;
            box-shadow: 8px 0 14px rgba(78, 38, 13, .06);
        }

        tbody tr:nth-child(even) td.name {
            background: #fff5ed;
        }

        thead tr:first-child th:nth-child(2),
        thead tr:nth-child(2) th.name {
            position: sticky;
            left: 0;
            z-index: 3;
            background: #783515;
            min-width: 210px;
        }

        table thead th.sabtu {
            background-color: #fff0e3 !important;
            color: #c2410c !important;
        }

        table thead th.minggu {
            background-color: #ffe2df !important;
            color: #b42318 !important;
        }

        table tbody td.sabtu {
            background-color: #fff8f1;
        }

        table tbody td.minggu {
            background-color: #fff1ef;
        }

        .status.hadir {
            color: var(--success);
            font-weight: 900;
            font-size: 15px;
        }

        .status.telat {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-top: 3px;
            min-width: 18px;
            height: 18px;
            border-radius: 999px;
            background: var(--warning-bg);
            color: var(--warning);
            border: 1px solid #ffd8a8;
            font-size: 10px;
            font-weight: 900;
            line-height: 1;
        }

        .status.ct,
        .status.cm,
        .status.cs,
        .status.ci,
        .status.ch,
        .status.cu,
        .status.dl,
        .status.c {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 30px;
            min-height: 22px;
            padding: 4px 7px;
            border-radius: 999px;
            font-weight: 900;
            font-size: 11px;
        }

        .status.ct {
            background: #fff7d6;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        .status.cm {
            background: #ffe4ef;
            color: #9d174d;
            border: 1px solid #fbcfe8;
        }

        .status.cs {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .status.ci {
            background: #e9f2ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }

        .status.ch {
            background: #ecfdf5;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .status.cu {
            background: #f3e8ff;
            color: #7e22ce;
            border: 1px solid #e9d5ff;
        }

        .status.dl {
            background: #ecfeff;
            color: #0f766e;
            border: 1px solid #a5f3fc;
        }

        .status.c {
            background: #f3f4f6;
            color: #374151;
            border: 1px solid #d1d5db;
        }

        /* =========================================================
           CUTI / IZIN: BEDAKAN JENIS DAN STATUS DENGAN JELAS
           - Warna kode (CT/CS/CI/DL...) = jenis pengajuan
           - Warna badge bawah = status approval
           ========================================================= */
        .cuti-wrap {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 4px;
            min-width: 58px;
            padding: 5px 6px;
            margin-top: 3px;
            line-height: 1;
            border-radius: 10px;
            background: #fff;
            border: 1px solid #e5e7eb;
            box-shadow: 0 2px 5px rgba(31, 41, 55, .05);
        }

        .cuti-wrap.cuti-menunggu {
            background: #fffbeb;
            border-color: #f59e0b;
            border-style: dashed;
        }

        .cuti-wrap.cuti-disetujui {
            background: #f0fdf4;
            border-color: #22c55e;
        }

        .cuti-wrap.cuti-ditolak {
            background: #fef2f2;
            border-color: #ef4444;
        }

        .cuti-wrap.cuti-dibatalkan {
            background: #f8fafc;
            border-color: #94a3b8;
        }

        .cuti-type-row {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .cuti-wrap .status.ct,
        .cuti-wrap .status.cm,
        .cuti-wrap .status.cs,
        .cuti-wrap .status.ci,
        .cuti-wrap .status.ch,
        .cuti-wrap .status.cu,
        .cuti-wrap .status.dl,
        .cuti-wrap .status.c {
            min-width: 34px;
            min-height: 24px;
            padding: 4px 8px;
            font-size: 11px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, .04);
        }

        .cuti-status-mini {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 3px;
            min-width: 48px;
            padding: 3px 5px;
            border-radius: 999px;
            font-size: 7.5px;
            line-height: 1;
            font-weight: 900;
            white-space: nowrap;
            border: 1px solid transparent;
            letter-spacing: -.1px;
        }

        .cuti-status-icon {
            font-size: 8px;
            line-height: 1;
            font-weight: 900;
        }

        .cuti-status-mini.menunggu {
            background: #f59e0b;
            color: #fff;
            border-color: #d97706;
        }

        .cuti-status-mini.disetujui {
            background: #16a34a;
            color: #fff;
            border-color: #15803d;
        }

        .cuti-status-mini.ditolak {
            background: #dc2626;
            color: #fff;
            border-color: #b91c1c;
        }

        .cuti-status-mini.dibatalkan {
            background: #64748b;
            color: #fff;
            border-color: #475569;
        }

        /* ================= LEGEND ================= */
        .legend {
            padding: 13px 16px 16px;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            background: #fffaf5;
        }

        .legend-modern {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            padding: 12px 14px 14px;
            align-items: stretch;
        }

        .legend-section {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 8px 10px;
            border: 1px solid #ead5c3;
            border-radius: 12px;
            background: #fffdfb;
        }

        .legend-title {
            flex: 0 0 105px;
            min-width: 105px;
            padding-top: 6px;
            color: #6f2f10;
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: .35px;
        }

        .legend-items {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            min-width: 0;
        }

        .legend-status-section {
            background: #fafafa;
        }

        @media (max-width: 700px) {
            .legend-section {
                flex-direction: column;
                gap: 5px;
            }

            .legend-title {
                flex-basis: auto;
                min-width: 0;
                padding-top: 0;
            }
        }

        .badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 25px;
            padding: 6px 10px;
            border-radius: 999px;
            border: 1px solid transparent;
            font-weight: 900;
            font-size: 12px;
            line-height: 1;
            margin-right: 0;
        }

        .badge-sabtu {
            background: #fff0e3;
            color: #c2410c;
            border-color: #fed7aa;
        }

        .badge-minggu {
            background: #ffe2df;
            color: #b42318;
            border-color: #fecaca;
        }

        .badge-hadir {
            background: var(--success-bg);
            color: var(--success);
            border-color: #bae8cb;
        }

        .badge-telat {
            background: var(--warning-bg);
            color: var(--warning);
            border-color: #ffd8a8;
        }

        .badge-cuti.ct {
            background: #fff7d6;
            color: #92400e;
            border-color: #fde68a;
        }

        .badge-cuti.cm {
            background: #ffe4ef;
            color: #9d174d;
            border-color: #fbcfe8;
        }

        .badge-cuti.cs {
            background: #fee2e2;
            color: #991b1b;
            border-color: #fecaca;
        }

        .badge-cuti.ci {
            background: #e9f2ff;
            color: #1e40af;
            border-color: #bfdbfe;
        }

        .badge-cuti.ch {
            background: #ecfdf5;
            color: #166534;
            border-color: #bbf7d0;
        }

        .badge-cuti.cu {
            background: #f3e8ff;
            color: #7e22ce;
            border-color: #e9d5ff;
        }

        .badge-cuti.dl {
            background: #ecfeff;
            color: #0f766e;
            border-color: #a5f3fc;
        }

        .badge-cuti-status.menunggu {
            background: #f59e0b;
            color: #fff;
            border-color: #d97706;
        }

        .badge-cuti-status.disetujui {
            background: #16a34a;
            color: #fff;
            border-color: #15803d;
        }

        .badge-cuti-status.ditolak {
            background: #dc2626;
            color: #fff;
            border-color: #b91c1c;
        }

        .badge-cuti-status.dibatalkan {
            background: #64748b;
            color: #fff;
            border-color: #475569;
        }

        /* ================= PAGINATION ================= */
        .pagination {
            margin: 15px 0 18px;
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 5px;
        }

        .pagination a,
        .pagination span {
            display: inline-flex;
            min-width: 34px;
            height: 34px;
            align-items: center;
            justify-content: center;
            padding: 8px 12px;
            border-radius: 11px;
            border: 1px solid #dcc5b3;
            text-decoration: none;
            font-weight: 900;
            color: #6f2f10;
            background: #fffaf5;
        }

        .pagination .active {
            background: #8a3f1b;
            color: white;
            border-color: #8a3f1b;
        }

        .pagination a:hover {
            background: #f2dfcc;
        }

        .pagination .disabled {
            opacity: .45;
            cursor: not-allowed;
            pointer-events: none;
        }

        /* ================= SELECT2 ================= */
        .select2-container {
            width: 100% !important;
        }

        .select2-container--default .select2-selection--single,
        .select2-container--default .select2-selection--multiple {
            min-height: 39px;
            border-radius: 11px;
            border: 1px solid #dfc6b1;
            background: #fffdfb;
        }

        .select2-container--default .select2-selection--single {
            height: 39px;
            padding: 4px 9px;
        }

        .select2-container--default .select2-selection--multiple {
            padding: 3px 7px;
        }

        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 29px;
            color: var(--text);
            font-size: 13px;
        }

        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background: #f5e8db;
            color: #6f2f10;
            border: 1px solid #ead0bd;
            border-radius: 999px;
            padding: 3px 8px;
            font-size: 12px;
            font-weight: 800;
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

        /* ================= LOADING ================= */
        #loadingOverlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(255, 250, 245, .74);
            z-index: 9999;
            text-align: center;
            padding-top: 210px;
            font-size: 22px;
            color: #8a3f1b;
            font-weight: 900;
            backdrop-filter: blur(3px);
        }

        #loadingOverlay::before {
            content: "\f110";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            display: block;
            font-size: 34px;
            margin-bottom: 10px;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }

        @media (max-width: 1100px) {
            .filter-row {
                grid-template-columns: repeat(3, minmax(160px, 1fr));
            }

            .time-selection {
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

            .time-selection,
            #filter-bulanan,
            #filter-periode,
            .filter-btn {
                grid-column: span 1;
                flex-direction: column;
                align-items: stretch !important;
                width: 100%;
            }

            .filter-btn button,
            .btn-export {
                width: 100%;
            }

            .table-title {
                align-items: flex-start;
                flex-direction: column;
            }

            table {
                min-width: 860px;
            }

            th,
            td {
                padding: 10px 8px;
                font-size: 12px;
            }
        }
    </style>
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
            <h1>Rekap Presensi Bulanan</h1>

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

    <div id="loadingOverlay">Memuat data...</div>

    <div class="container">

        <!-- FILTER -->
        <div class="filter-box">
            <form class="filter-form">
                <div class="filter-group time-mode">
                    <label><i class="fa-solid fa-clock"></i> Mode Waktu</label>
                    <div class="time-toggle">
                        <label>
                            <input type="radio" name="mode_waktu" value="bulan" checked>
                            <span><i class="fa-regular fa-calendar"></i> Bulanan</span>
                        </label>
                        <label>
                            <input type="radio" name="mode_waktu" value="tanggal">
                            <span><i class="fa-regular fa-calendar-check"></i> Periode Tanggal</span>
                        </label>
                    </div>
                </div>

                <div class="filter-row">
                    <div class="time-selection">
                        <!-- Bulan & Tahun -->
                        <div id="filter-bulanan" class="time-bulan">
                            <div>
                                <label><i class="fa-regular fa-calendar-days"></i> Bulan</label>
                                <select id="bulan">
                                    <?php for ($m = 1; $m <= 12; $m++): ?>
                                        <option value="<?= sprintf('%02d', $m) ?>" <?= $bulan == $m ? 'selected' : '' ?>>
                                            <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>

                            <div>
                                <label><i class="fa-solid fa-calendar-week"></i> Tahun</label>
                                <select id="tahun">
                                    <?php for ($y = date('Y') - 5; $y <= date('Y'); $y++): ?>
                                        <option value="<?= $y ?>" <?= $tahun == $y ? 'selected' : '' ?>><?= $y ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>

                        <!-- Periode Tanggal -->
                        <div id="filter-periode" class="time-tanggal">
                            <div>
                                <label><i class="fa-regular fa-calendar-days"></i> Dari Tanggal</label>
                                <input type="date" id="tanggal_dari" value="<?= htmlspecialchars($tanggal_dari ?? '') ?>">
                            </div>

                            <div>
                                <label><i class="fa-regular fa-calendar-check"></i> Sampai Tanggal</label>
                                <input type="date" id="tanggal_sampai" value="<?= htmlspecialchars($tanggal_sampai ?? '') ?>">
                            </div>
                        </div>
                    </div>

                    <div>
                        <label><i class="fa-solid fa-user"></i> Nama Pegawai</label>
                        <select id="selectPegawai">
                            <option value="">-- Semua Pegawai --</option>
                        </select>
                    </div>

                    <div>
                        <label><i class="fa-solid fa-building-user"></i> Divisi</label>
                        <select id="selectDivisi" multiple="multiple">
                            <option value="">-- Semua Divisi --</option>
                        </select>
                    </div>

                    <div>
                        <label><i class="fa-solid fa-id-card"></i> Status Pegawai</label>
                        <select id="statusPegawai" multiple="multiple">
                            <option value="">-- Semua Status --</option>
                            <?php
                            $selectedStatus = is_array($status_pegawai) ? $status_pegawai : [];
                            ?>

                            <?php foreach ($status_list as $s): ?>
                                <option value="<?= htmlspecialchars($s) ?>"
                                    <?= in_array($s, $selectedStatus) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label><i class="fa-solid fa-user-doctor"></i> Tipe Pegawai</label>
                        <select id="tipePegawai">
                            <option value="">-- Semua Tipe --</option>
                            <?php foreach (($tipe_pegawai_list ?? array()) as $item_tipe): ?>
                                <option
                                    value="<?= htmlspecialchars($item_tipe->tipe_pegawai_id) ?>"
                                    <?= ((string) ($tipe_pegawai_id ?? '') === (string) $item_tipe->tipe_pegawai_id)
                                        ? 'selected'
                                        : '' ?>>
                                    <?= htmlspecialchars($item_tipe->ket_tipe_pegawai) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="filter-btn">
                        <button type="submit"><i class="fa-solid fa-magnifying-glass"></i> Cari</button>
                    </div>

                    <button type="button"
                        id="btnExportExcel"
                        class="btn-export">
                        <i class="fa-solid fa-file-excel"></i> Export Excel
                    </button>
                </div>
            </form>
        </div>

        <!-- TABEL -->
        <div class="table-card">
            <div class="table-title">
                <h3><i class="fa-solid fa-table-list"></i> Data Rekap Bulanan</h3>
                <!-- <div class="hint"><i class="fa-solid fa-circle-info"></i> Tampilan UI diperbarui, alur data tetap sama</div> -->
            </div>

            <div class="table-wrapper" id="rekapContainer">
                <?php $this->load->view('admin/rekap_bulanan_table'); ?>
            </div>
        </div>

    </div>

    <script>
        $(document).ready(function() {

            function showLoading() {
                $('#loadingOverlay').fadeIn(100);
            }

            function hideLoading() {
                $('#loadingOverlay').fadeOut(100);
            }

            function loadData(page = 1) {
                showLoading();

                $.get('<?= base_url("index.php/admin/rekap_bulanan/search") ?>', {
                    bulan: $('#bulan').val(),
                    tahun: $('#tahun').val(),
                    tanggal_dari: $('#tanggal_dari').val(),
                    tanggal_sampai: $('#tanggal_sampai').val(),
                    pegawai: $('#selectPegawai').val(),
                    divisi: $('#selectDivisi').val() || [],
                    tipe_pegawai_id: $('#tipePegawai').val(),
                    status_pegawai: $('#statusPegawai').val() || [],
                    page: page
                }, function(res) {
                    $('#rekapContainer').html(res);
                }).always(() => hideLoading());
            }

            $('.filter-form').on('submit', function(e) {
                e.preventDefault();
                loadData(1);
            });

            // SELECT2 DIVISI
            $('#selectDivisi').select2({
                placeholder: '-- Semua Divisi --',
                allowClear: true,
                closeOnSelect: false,
                width: '100%',
                ajax: {
                    url: '<?= base_url("index.php/admin/rekap_bulanan/search_divisi") ?>',
                    dataType: 'json',
                    delay: 250,
                    data: function(params) {
                        return {
                            q: params.term
                        };
                    },
                    processResults: function(d) {
                        return {
                            results: d
                        };
                    }
                }
            });

            function initPegawai(divisi_id = []) {
                $('#selectPegawai').select2({
                    placeholder: 'Cari pegawai...',
                    allowClear: true,
                    minimumInputLength: 0,
                    ajax: {
                        url: '<?= base_url("index.php/admin/rekap_bulanan/search_pegawai") ?>',
                        dataType: 'json',
                        delay: 250,
                        data: params => ({
                            q: params.term,
                            divisi: divisi_id || [],
                            tipe_pegawai_id: $('#tipePegawai').val(),
                            page: params.page || 1
                        }),
                        processResults: data => ({
                            results: data.results,
                            pagination: {
                                more: data.pagination?.more
                            }
                        })
                    }
                });
            }
            initPegawai();

            // CHANGE FILTER
            $('#bulan,#tahun').on('change', () => loadData(1));
            $('#statusPegawai').on('change', () => loadData(1));
            $('#tanggal_dari, #tanggal_sampai').on('change', () => loadData(1));

            $('#tipePegawai').on('change', function() {
                const divisi_id = $('#selectDivisi').val() || null;
                $('#selectPegawai').val(null).trigger('change');
                $('#selectPegawai').select2('destroy');
                initPegawai(divisi_id);
                loadData(1);
            });

            $('#selectDivisi').on('change', function() {
                const divisi_id = $(this).val() || [];

                $('#selectPegawai').val(null).trigger('change');

                $('#selectPegawai').select2('destroy');

                initPegawai(divisi_id);

                loadData(1);
            });

            $('#selectPegawai').on('change', () => loadData(1));

            // PAGINATION AJAX
            $(document).on('click', '.pagination a', function(e) {
                e.preventDefault();
                if ($(this).hasClass('disabled') || $(this).hasClass('active')) return;
                const page = $(this).data('page');
                if (!page) return;
                loadData(page);
            });

            $('#statusPegawai').select2({
                placeholder: '-- Semua Status --',
                allowClear: true
            });

            $('#tipePegawai').select2({
                placeholder: '-- Semua Tipe --',
                allowClear: true
            });

        });

        $('input[name="mode_waktu"]').on('change', function() {
            if (this.value === 'bulan') {
                $('.time-bulan').show();
                $('.time-tanggal').hide();
                $('#tanggal_dari,#tanggal_sampai').val('');
            } else {
                $('.time-bulan').hide();
                $('.time-tanggal').show();
            }
        });
    </script>

    <script>
        function toggleMode() {
            const mode = document.querySelector('input[name="mode_waktu"]:checked').value;
            if (mode === 'bulan') {
                document.getElementById('filter-bulanan').style.display = 'flex';
                document.getElementById('filter-periode').style.display = 'none';
                document.getElementById('tanggal_dari').value = '';
                document.getElementById('tanggal_sampai').value = '';
            } else {
                document.getElementById('filter-bulanan').style.display = 'none';
                document.getElementById('filter-periode').style.display = 'flex';
            }
        }

        // Jalankan saat load
        document.addEventListener('DOMContentLoaded', toggleMode);

        // Jalankan saat ganti radio
        document.querySelectorAll('input[name="mode_waktu"]').forEach(el => {
            el.addEventListener('change', toggleMode);
        });

        $(document).on('click', '#btnExportExcel', function(e) {

            e.preventDefault();

            const mode = $('input[name="mode_waktu"]:checked').val();

            const bulan = $('#bulan').val();
            const tahun = $('#tahun').val();

            const tanggal_dari = $('#tanggal_dari').val();
            const tanggal_sampai = $('#tanggal_sampai').val();

            const pegawai = $('#selectPegawai').val();
            const divisi = $('#selectDivisi').val();
            const tipePegawai = $('#tipePegawai').val();

            const statusPegawai = $('#statusPegawai').val() || [];

            let params = new URLSearchParams();

            params.append('mode_waktu', mode);
            params.append('bulan', bulan);
            params.append('tahun', tahun);

            params.append('tanggal_dari', tanggal_dari);
            params.append('tanggal_sampai', tanggal_sampai);

            params.append('pegawai', pegawai || '');
            if (Array.isArray(divisi)) {
                divisi.forEach(function(item) {
                    params.append('divisi[]', item);
                });
            }
            params.append('tipe_pegawai_id', tipePegawai || '');

            statusPegawai.forEach(function(item) {
                params.append('status_pegawai[]', item);
            });

            const url =
                '<?= base_url("index.php/admin/rekap_bulanan/export_excel") ?>?' +
                params.toString();

            window.open(url, '_blank');
        });
    </script>


</body>

</html>