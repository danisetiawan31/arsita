<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Jadwal Kerja Bulanan</title>
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Select2 & jQuery -->
    <link href="<?= base_url('assets/vendor/select2/select2.min.css') ?>" rel="stylesheet" />
    <script src="<?= base_url('assets/vendor/jquery/jquery-3.7.1.min.js') ?>"></script>
    <script src="<?= base_url('assets/vendor/select2/select2.min.js') ?>"></script>
    <script src="<?= base_url('assets/vendor/sweetalert2/sweetalert2.all.min.js') ?>"></script>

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
            font-family: Arial, sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at top right, rgba(184, 115, 69, .22), transparent 360px),
                linear-gradient(180deg, #f7efe6 0%, #fffaf5 48%, #f5eadf 100%);
            margin: 0;
            min-height: 100vh;
        }

        /* ================= HEADER ================= */
        .header {
            position: relative;
            overflow: hidden;
            background: linear-gradient(135deg, #5f260d 0%, #8a3f1b 52%, #9b542d 100%);
            color: #fff;
            padding: 22px 24px;
            border-bottom-left-radius: 18px;
            border-bottom-right-radius: 18px;
            box-shadow: 0 12px 32px rgba(83, 37, 12, .22);
            margin-bottom: 0;
        }

        .header::after {
            content: "";
            position: absolute;
            right: -70px;
            top: -120px;
            width: 280px;
            height: 280px;
            background: rgba(255, 255, 255, .13);
            border-radius: 50%;
        }

        .header h2 {
            position: relative;
            z-index: 1;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 22px;
            letter-spacing: -.3px;
            font-weight: 900;
        }

        .header h2::before {
            content: "\f073";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            width: 40px;
            height: 40px;
            border-radius: 13px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, .15);
            border: 1px solid rgba(255, 255, 255, .24);
            font-size: 17px;
        }

        .header .nav {
            position: relative;
            z-index: 1;
            margin-top: 13px;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            color: #fff4ea;
            font-weight: 700;
        }

        .header .nav a {
            color: #fff4ea;
            text-decoration: none;
            margin-right: 3px;
            font-weight: 700;
            padding: 7px 11px;
            border-radius: 999px;
            background: rgba(255, 255, 255, .1);
            border: 1px solid rgba(255, 255, 255, .2);
        }

        .header .nav a:hover {
            background: rgba(255, 255, 255, .18);
            text-decoration: none;
        }

        .header .nav i {
            margin-right: 5px;
        }

        /* ================= CONTAINER ================= */
        .container {
            max-width: 1220px;
            margin: auto;
            padding: 22px 20px 36px;
        }

        /* ================= FILTER ================= */
        .filter-box {
            background: rgba(255, 252, 248, .92);
            padding: 18px;
            border-radius: 18px;
            margin-bottom: 16px;
            border: 1px solid rgba(138, 63, 27, .15);
            box-shadow: var(--shadow);
            backdrop-filter: blur(10px);
        }

        .filter-form {
            margin: 0;
        }

        .filter-row {
            display: grid;
            grid-template-columns: repeat(6, minmax(145px, 1fr));
            gap: 14px;
            align-items: end;
        }

        .filter-row > div {
            min-width: 0;
        }

        .filter-row label {
            color: #4b240f;
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 7px;
            display: block;
        }

        .filter-row label::before {
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            color: var(--coklat);
            margin-right: 6px;
        }

        .filter-row > div:nth-child(1) label::before { content: "\f073"; }
        .filter-row > div:nth-child(2) label::before { content: "\f133"; }
        .filter-row > div:nth-child(3) label::before { content: "\f1ad"; }
        .filter-row > div:nth-child(4) label::before { content: "\f007"; }
        .filter-row > div:nth-child(5) label::before { content: "\f017"; }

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
            min-width: 0;
        }

        .filter-row input:focus,
        .filter-row select:focus {
            border-color: var(--coklat);
            box-shadow: 0 0 0 4px rgba(138, 63, 27, .11);
            outline: none;
        }

        .filter-btn {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .filter-btn button,
        .btn-back,
        #btnAddJadwal {
            min-height: 39px;
            padding: 10px 14px;
            border-radius: 11px !important;
            border: 1px solid transparent !important;
            font-weight: 800 !important;
            cursor: pointer;
            white-space: nowrap;
            text-decoration: none;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            transition: .18s ease;
            margin-left: 0;
        }

        .filter-btn button[type="submit"],
        #btnAddJadwal {
            background: linear-gradient(135deg, #7b3515, #9b4b21) !important;
            color: white !important;
            box-shadow: 0 8px 18px rgba(138, 63, 27, .22);
        }

        .filter-btn button[type="submit"]:hover,
        #btnAddJadwal:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 23px rgba(138, 63, 27, .28);
        }

        .btn-back {
            background: #f5e8db !important;
            color: #6f2f10 !important;
            border-color: #ead0bd !important;
        }

        .btn-back:hover {
            background: #ead8c6 !important;
        }

        .add-jadwal-wrap {
            margin-bottom: 16px;
            text-align: right;
        }

        /* ================= TABLE WRAPPER ================= */
        .table-wrapper {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            background: rgba(255, 252, 248, .94);
            border: 1px solid rgba(138, 63, 27, .14);
            border-radius: 18px;
            box-shadow: var(--shadow);
            padding-top: 63px;
            position: relative;
        }

        .table-wrapper::before {
            content: "\f073  Daftar Jadwal Kerja Bulanan";
            font-family: "Font Awesome 6 Free", Arial, sans-serif;
            font-weight: 900;
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 63px;
            padding: 0 18px;
            display: flex;
            align-items: center;
            color: #4b240f;
            border-bottom: 1px solid #ead5c3;
            background: rgba(255, 252, 248, .94);
            border-radius: 18px 18px 0 0;
            white-space: pre;
            font-size: 15px;
        }

        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            min-width: 1120px;
            box-shadow: none;
        }

        th,
        td {
            padding: 11px 9px;
            border: 0;
            border-bottom: 1px solid #efdfd0;
            border-right: 1px solid #f1dfce;
            font-size: 12.5px;
            text-align: center;
            vertical-align: middle;
            white-space: nowrap;
        }

        th {
            background: #783515;
            color: #fff;
            font-size: 12px;
            letter-spacing: .1px;
            font-weight: 900;
        }

        th.name,
        td.name {
            position: sticky;
            background: #783515;
            color: white;
            z-index: 3;
            font-weight: 900;
            text-align: left;
        }

        th.name:first-child,
        td.name:first-child {
            left: 0;
            width: 54px;
            min-width: 54px;
            text-align: center;
            z-index: 4;
        }

        th.name:nth-child(2),
        td.name:nth-child(2) {
            left: 54px;
            min-width: 220px;
            max-width: 260px;
            z-index: 4;
        }

        td.name {
            background: #fffaf5;
            color: #32180c;
        }

        tbody tr:nth-child(even) td:not(.name) {
            background: #fff9f4;
        }

        tbody tr:hover td:not(.name) {
            background: #f8eadc;
        }

        tbody tr:hover td.name {
            background: #f7eadf;
        }

        .status {
            font-weight: 900;
            min-width: 43px;
            height: 40px;
        }

        .status.shift1 {
            color: #0f7a3b;
            background: #e9f8ef;
        }

        .status.shift2 {
            color: #8a3f1b;
            background: #fff7e6;
        }

        .status.shift3 {
            color: #b42318;
            background: #fff0ed;
        }

        .btnEditJadwal {
            border: 1px solid #ead0bd !important;
            background: #fffaf5 !important;
            color: #6f2f10;
            cursor: pointer;
            width: 24px;
            height: 24px;
            border-radius: 8px;
            font-size: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-left: 3px;
            vertical-align: middle;
        }

        .btnEditJadwal::before {
            content: "\f304";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            font-size: 11px;
        }

        .btnEditJadwal:hover {
            background: #f1dfce !important;
        }

        .loading {
            color: #7a6254;
            font-weight: 800;
        }

        .text-center {
            text-align: center;
        }

        .jumlah-hari {
            font-weight: 900;
            color: #4b240f;
            background: #fff7e6;
        }

        th.sabtu {
            background: #d97706 !important;
            color: white;
        }

        th.minggu {
            background: #b42318 !important;
            color: white;
        }

        /* ================= CUTI BADGE ================= */
        .badge-cuti {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 30px;
            min-height: 24px;
            padding: 4px 7px;
            font-size: 11px;
            font-weight: 900;
            border-radius: 999px;
            text-align: center;
            border: 1px solid transparent;
            box-shadow: 0 3px 8px rgba(80, 40, 15, .08);
        }

        .badge-ct {
            background: #fff7bf;
            color: #7c4a03;
            border-color: #fde68a;
        }

        .badge-cm {
            background: #ffe1f0;
            color: #831843;
            border-color: #f9a8d4;
        }

        .badge-cs {
            background: #ffe2e2;
            color: #7f1d1d;
            border-color: #fca5a5;
        }

        .badge-ci {
            background: #dbeafe;
            color: #1e3a8a;
            border-color: #93c5fd;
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
            line-height: 29px !important;
            color: var(--text);
            font-size: 13px;
        }

        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 37px !important;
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
            background: rgba(35, 20, 12, .38);
            backdrop-filter: blur(3px);
            z-index: 9999;
            text-align: center;
            padding-top: 0;
            font-size: 0;
            color: transparent;
        }

        #loadingOverlay::before {
            content: "\f110";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            animation: jadwalSpin 1s linear infinite;
            position: absolute;
            top: calc(50% - 34px);
            left: calc(50% - 34px);
            width: 68px;
            height: 68px;
            border-radius: 22px;
            background: #fffaf5;
            color: var(--coklat);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            box-shadow: 0 22px 60px rgba(24, 12, 7, .35);
            border: 1px solid #ead5c3;
        }

        #loadingOverlay::after {
            content: "Memuat data...";
            position: absolute;
            top: calc(50% + 48px);
            left: 0;
            right: 0;
            color: #fffaf5;
            font-size: 14px;
            font-weight: 900;
            text-shadow: 0 2px 8px rgba(0,0,0,.25);
        }

        @keyframes jadwalSpin {
            to { transform: rotate(360deg); }
        }

        /* ================= PAGINATION ================= */
        .pagination {
            margin: 18px 0 20px;
            text-align: center;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            padding: 0 14px;
            font-size: 14px;
        }

        .pagination a,
        .pagination span {
            display: inline-flex;
            min-width: 34px;
            height: 34px;
            align-items: center;
            justify-content: center;
            padding: 8px 12px;
            margin: 0;
            border-radius: 11px;
            border: 1px solid #dcc5b3;
            text-decoration: none;
            font-weight: 900;
            color: #6f2f10;
            background: #fffaf5;
        }

        .pagination a.active {
            background: #8a3f1b;
            color: white;
            border-color: #8a3f1b;
        }

        .pagination a:hover {
            background: #f2dfcc;
        }

        .pagination span {
            color: #9a7a67;
            background: #f7eadf;
            border-color: #ead5c3;
        }

        /* ================= MODAL ================= */
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(24, 12, 7, .55);
            z-index: 9999;
            justify-content: center;
            align-items: center;
            padding: 18px;
        }

        .modal-content {
            background: #fffaf5;
            border-radius: 18px;
            width: 430px;
            max-width: 94%;
            padding: 0;
            position: relative;
            box-shadow: 0 28px 80px rgba(24, 12, 7, .35);
            border: 1px solid #ead5c3;
            overflow: hidden;
        }

        .modal-content h3 {
            margin: 0 0 15px;
            padding: 15px 18px;
            background: linear-gradient(135deg, #6f2f10, #8a3f1b);
            color: #fff;
            font-size: 16px;
            font-weight: 900;
        }

        .modal-content form {
            padding: 0 18px 18px;
        }

        .modal-content label,
        .form-group label {
            display: block;
            font-weight: 900;
            color: #4b240f;
            margin-bottom: 6px;
            font-size: 12.5px;
        }

        .form-group,
        .modal-content form > div {
            margin-bottom: 12px !important;
        }

        .form-group input,
        .form-group select,
        .modal-content input,
        .modal-content select {
            width: 100% !important;
            padding: 9px 11px !important;
            border-radius: 11px !important;
            border: 1px solid #dfc6b1 !important;
            background: #fffdfb;
            color: var(--text);
            box-sizing: border-box;
            min-height: 39px;
        }

        .modal-actions,
        .modal-content form > div[style*="text-align:right"] {
            text-align: right !important;
            margin-top: 15px !important;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            flex-wrap: wrap;
        }

        .modal-content button {
            cursor: pointer;
            border: 1px solid transparent !important;
            border-radius: 11px !important;
            padding: 9px 13px !important;
            font-weight: 900 !important;
            min-height: 38px;
        }

        #btnCloseModal,
        #btnCloseEditModal,
        .btn-cancel {
            background: #f5e8db !important;
            color: #6f2f10 !important;
            border-color: #ead0bd !important;
        }

        #btnDeleteJadwal,
        .btn-delete {
            background: #fff0ed !important;
            color: #b42318 !important;
            border-color: #ffc8bd !important;
        }

        #formJadwal button[type="submit"],
        #formEditJadwal button[type="submit"],
        .btn-save {
            background: linear-gradient(135deg, #7b3515, #9b4b21) !important;
            color: #fff !important;
        }

        .swal2-container {
            z-index: 20000 !important;
        }

        @media (max-width: 1100px) {
            .filter-row {
                grid-template-columns: repeat(3, minmax(150px, 1fr));
            }
        }

        @media(max-width:768px) {
            .container {
                padding: 16px 12px 30px;
            }

            .header {
                padding: 18px 16px;
                border-bottom-left-radius: 14px;
                border-bottom-right-radius: 14px;
            }

            .header h2 {
                font-size: 18px;
                align-items: flex-start;
            }

            .header h2::before {
                width: 36px;
                height: 36px;
                border-radius: 12px;
                flex: 0 0 auto;
            }

            .filter-box {
                padding: 14px;
                border-radius: 15px;
            }

            .filter-row {
                grid-template-columns: 1fr;
                gap: 13px;
            }

            .filter-btn button,
            .btn-back,
            #btnAddJadwal {
                width: 100%;
            }

            .add-jadwal-wrap {
                text-align: stretch;
            }

            .table-wrapper {
                border-radius: 15px;
                padding-top: 56px;
            }

            .table-wrapper::before {
                height: 56px;
                border-radius: 15px 15px 0 0;
                font-size: 14px;
            }

            table {
                min-width: 900px;
            }

            th,
            td {
                padding: 10px 8px;
                font-size: 12px;
            }
        }
    
        .jadwal-check {
            display: inline-flex;
            width: 22px;
            height: 22px;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            background: #e9f8ef;
            color: #0f7a3b;
            border: 1px solid #bae8cb;
            font-weight: 900;
            font-size: 12px;
        }

        .jadwal-empty {
            color: #9a7a67;
            font-weight: 900;
        }

    
        /* ================= SWEETALERT JADWAL ================= */
        .swal-jadwal {
            border-radius: 22px !important;
            border: 1px solid #ead5c3 !important;
            background: linear-gradient(180deg, #fffdfb, #fff7ef) !important;
            color: #2e1b12 !important;
            box-shadow: 0 24px 60px rgba(78, 38, 13, .24) !important;
        }

        .swal-jadwal .swal2-title {
            color: #6f2f10 !important;
            font-weight: 900 !important;
        }

        .swal-jadwal .swal2-html-container {
            color: #7a6254 !important;
            line-height: 1.5 !important;
        }

        .swal-jadwal .swal2-confirm,
        .swal-jadwal .swal2-cancel {
            border-radius: 11px !important;
            padding: 10px 16px !important;
            font-weight: 800 !important;
        }

        .swal-jadwal .swal2-timer-progress-bar {
            background: #8a3f1b !important;
        }

    </style>
</head>

<body>

    <div class="header">
        <h2>Jadwal Kerja Bulanan</h2>
        <div class="nav">
            <i class="fa-solid fa-user-shield"></i> Admin: <b><?= htmlspecialchars($this->session->userdata('admin_name')) ?></b> |
            <a href="<?= base_url('index.php/admin/dashboard') ?>"><i class="fa-solid fa-chart-line"></i> Dashboard</a>|
            <a href="<?= base_url('index.php/admin/login/logout') ?>"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
        </div>
    </div>

    <div id="loadingOverlay">Memuat data...</div>

    <div class="container">

        <!-- FILTER -->
        <div class="filter-box">
            <form class="filter-form">
                <div class="filter-row">
                    <div>
                        <label>Bulan</label>
                        <select id="bulan">
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?= sprintf('%02d', $m) ?>" <?= $bulan == $m ? 'selected' : '' ?>>
                                    <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label>Tahun</label>
                        <select id="tahun">
                            <?php for ($y = date('Y') - 5; $y <= date('Y'); $y++): ?>
                                <option value="<?= $y ?>" <?= $tahun == $y ? 'selected' : '' ?>><?= $y ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label>Pegawai</label>
                        <select id="selectPegawai" style="width:220px">
                            <option value="">-- Semua Pegawai --</option>
                        </select>
                    </div>
                    <div>
                        <label>Divisi</label>
                        <select id="selectDivisi" style="width:220px">
                            <option value="">-- Semua Divisi --</option>
                        </select>
                    </div>                    
                    <div>
                        <label>Shift</label>
                        <select id="selectShift" style="width:150px">
                            <option value="">-- Semua Shift --</option>
                            <option value="1">Shift 1</option>
                            <option value="2">Shift 2</option>
                            <option value="3">Shift 3</option>
                        </select>
                    </div>

                    <div class="filter-btn">
                        <button type="submit"><i class="fa-solid fa-rotate-right"></i> Reload</button>
                        <!-- <button type="button" class="btn-back" onclick="window.location.href='<?= base_url("index.php/admin/dashboard") ?>'"><i class="fa-solid fa-arrow-left"></i> Kembali</button> -->
                    </div>
                </div>
            </form>
        </div>
        <div class="add-jadwal-wrap" style="margin-bottom: 15px; text-align:right;">
            <button id="btnAddJadwal" style="
                background: #8a3301;
                color: white;
                padding: 8px 14px;
                border-radius: 6px;
                font-weight: 600;
                border: none;
                cursor: pointer;
            "><i class="fa-solid fa-plus"></i> Tambah Jadwal</button>
        </div>

        <div class="table-wrapper" id="jadwalContainer">
            <!-- Tabel akan dimuat AJAX -->
        </div>
    </div>

    <!-- MODAL TAMBAH -->
    <div id="modalJadwal" class="modal">
        <div class="modal-content">
            <h3 style="margin-top:0;">Tambah Jadwal</h3>
            <form id="formJadwal">
                <div style="margin-bottom:10px;">
                    <label>Tanggal</label>
                    <input type="date" name="tanggal" required style="width:100%; padding:8px; border-radius:6px; border:1px solid #cbd5e1;">
                </div>
                <div style="margin-bottom:10px;">
                    <label>Divisi</label>
                    <select name="divisi" id="modalDivisi" style="width:100%;" required></select>
                </div>
                <div style="margin-bottom:10px;">
                    <label>Pegawai</label>
                    <select name="karyawan_id" id="modalPegawai" style="width:100%;" required></select>
                </div>
                <div style="margin-bottom:10px;">
                    <label>Shift</label>
                    <select name="shift" required>
                        <option value="1">Shift 1</option>
                        <option value="2">Shift 2</option>
                        <option value="3">Shift 3</option>
                    </select>
                </div>
                <div style="text-align:right; margin-top:15px;">
                    <button type="button" id="btnCloseModal" style="margin-right:8px; background:#6b7280;color:white;padding:6px 12px;border-radius:6px;border:none;cursor:pointer;">Batal</button>
                    <button type="submit" style="background:#8a3301;color:white;padding:6px 12px;border-radius:6px;border:none;cursor:pointer;">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL EDIT -->
    <div id="modalEditJadwal" class="modal">
        <div class="modal-content">
            <h3>Edit Jadwal</h3>
            <form id="formEditJadwal">
                <input type="hidden" name="id">
                <div style="margin-bottom:10px;">
                    <label>Tanggal</label>
                    <input type="text" name="tanggal" readonly style="width:100%;padding:8px;border-radius:6px;border:1px solid #cbd5e1;">
                </div>
                <div style="margin-bottom:10px;">
                    <label>Divisi</label>
                    <input type="text" name="divisi" readonly style="width:100%;padding:8px;border-radius:6px;border:1px solid #cbd5e1;">
                </div>
                <div style="margin-bottom:10px;">
                    <label>Pegawai</label>
                    <input type="text" name="pegawai" readonly style="width:100%;padding:8px;border-radius:6px;border:1px solid #cbd5e1;">
                </div>
                <div style="margin-bottom:10px;">
                    <label>Shift</label>
                    <select name="shift" required></select>
                </div>
                <div style="text-align:right; margin-top:15px;">
                    <button type="button" id="btnCloseEditModal" style="
                        margin-right:8px;
                        background:#6b7280;color:white;padding:6px 12px;border-radius:6px;border:none;
                        cursor:pointer;
                    ">Batal</button>

                    <button type="button" id="btnDeleteJadwal" style="
                        margin-right:8px;
                        background:#dc2626;color:white;padding:6px 12px;border-radius:6px;border:none;
                        cursor:pointer;
                    "><i class="fa-solid fa-trash-can"></i> Hapus</button>

                    <button type="submit" style="
                        background:#8a3301;color:white;padding:6px 12px;border-radius:6px;border:none;
                        cursor:pointer;
                    ">Simpan</button>
                </div>

            </form>
        </div>
    </div>

    <!-- ================= JS ================= -->
    <script>
        const JadwalSwal = Swal.mixin({
            customClass: {
                popup: 'swal-jadwal'
            },
            confirmButtonColor: '#8a3f1b',
            cancelButtonColor: '#7a6254',
            buttonsStyling: true
        });

        $(document).ready(function() {

            // ================= LOADING =================
            function showLoading() {
                $('#loadingOverlay').fadeIn(100);
            }

            function hideLoading() {
                $('#loadingOverlay').fadeOut(100);
            }

            // ================= LOAD DATA TABEL =================
            function loadData(page = 1) {
                JadwalSwal.fire({
                    title: 'Memuat Jadwal...',
                    text: 'Mohon tunggu sebentar.',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    didOpen: () => Swal.showLoading()
                });
                $.get('<?= base_url("index.php/admin/jadwal/ajax_list") ?>', {
                    bulan: $('#bulan').val(),
                    tahun: $('#tahun').val(),
                    divisi: $('#selectDivisi').val(),
                    pegawai: $('#selectPegawai').val(),
                    shift: $('#selectShift').val(),
                    page: page
                }, function(res) {
                    Swal.close();
                    $('#jadwalContainer').html(res);
                    loadJumlahHari(); // ✅ PANGGIL DI SINI
                }).always(() => hideLoading());
            }

            function loadJumlahHari() {
                $('.jumlah-hari').each(function() {
                    const el = $(this);
                    const karyawanId = el.data('karyawan-id');

                    $.get('<?= base_url("index.php/admin/jadwal/ajax_jumlah_hari") ?>', {
                        karyawan_id: karyawanId,
                        bulan: $('#bulan').val(),
                        tahun: $('#tahun').val(),
                        shift: $('#selectShift').val()
                    }, function(res) {
                        if (res.status) {
                            el.text(res.total);
                        } else {
                            el.text('-');
                        }
                    }, 'json');
                });
            }

            // ================= INIT FILTER DIVISI / PEGAWAI =================
            function initDivisi(selected_id = null) {
                $('#selectDivisi').select2({
                    placeholder: '-- Semua Divisi --',
                    allowClear: true,
                    ajax: {
                        url: '<?= base_url("index.php/admin/jadwal/search_divisi") ?>',
                        dataType: 'json',
                        delay: 250,
                        processResults: d => ({
                            results: d
                        })
                    }
                });

                if (selected_id) {
                    JadwalSwal.fire({
                        title: 'Memproses...',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });
                    $.getJSON('<?= base_url("index.php/admin/jadwal/get_divisi/") ?>' + selected_id, function(data) {
                        Swal.close();
                        var option = new Option(data.text, data.id, true, true);
                        $('#selectDivisi').append(option).trigger('change');
                    });
                }

                $('#selectDivisi').off('change').on('change', function() {
                    const divisi_id = $(this).val() || null;
                    $('#selectPegawai').val(null).trigger('change');
                    initPegawai(divisi_id);
                    loadData(1);
                });
            }

            function initPegawai(divisi_id = null, selected_id = null) {
                $('#selectPegawai').select2({
                    placeholder: '-- Semua Pegawai --',
                    allowClear: true,
                    minimumInputLength: 0,
                    ajax: {
                        url: '<?= base_url("index.php/admin/jadwal/search_pegawai") ?>',
                        dataType: 'json',
                        delay: 250,
                        data: params => ({
                            q: params.term,
                            divisi: divisi_id,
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

                if (selected_id) {
                    JadwalSwal.fire({
                        title: 'Memproses...',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });
                    $.getJSON('<?= base_url("index.php/admin/jadwal/get_pegawai/") ?>' + selected_id, function(data) {
                        Swal.close();
                        var option = new Option(data.text, data.id, true, true);
                        $('#selectPegawai').append(option).trigger('change');
                    });
                }

                $('#selectPegawai').off('change').on('change', function() {
                    loadData(1);
                });
            }

            // Init filter
            <?php
            $safe_selected_divisi = isset($selected_divisi) && (is_int($selected_divisi) || (is_string($selected_divisi) && ctype_digit($selected_divisi))) && (int) $selected_divisi > 0 ? (int) $selected_divisi : null;
            $safe_selected_pegawai = isset($selected_pegawai) && (is_int($selected_pegawai) || (is_string($selected_pegawai) && ctype_digit($selected_pegawai))) && (int) $selected_pegawai > 0 ? (int) $selected_pegawai : null;
            ?>
            initDivisi(<?= json_encode($safe_selected_divisi) ?>);
            initPegawai(<?= json_encode($safe_selected_divisi) ?>, <?= json_encode($safe_selected_pegawai) ?>);
            $('#bulan,#tahun,#selectShift').change(() => loadData(1));

            // Pagination
            $(document).on('click', '.pagination a', function(e) {
                e.preventDefault();
                const page = $(this).data('page');
                if (!page || $(this).hasClass('active')) return;
                loadData(page);
            });

            // Load awal
            loadData(1);

            // ================= MODAL TAMBAH =================
            const $modalTambah = $('#modalJadwal');

            // Center modal secara fleksibel
            function centerModal($modal) {
                $modal.css('display', 'flex');
                $modal.find('> div').css({
                    'margin-top': Math.max(($(window).height() - $modal.find('> div').outerHeight()) / 2, 20) + 'px'
                });
            }

            $('#btnAddJadwal').click(() => centerModal($modalTambah));
            $('#btnCloseModal').click(() => {
                $('#formJadwal')[0].reset(); // reset form
                $modalTambah.fadeOut(200);
            });

            function initModalDivisi() {
                $('#modalDivisi').select2({
                    placeholder: '-- Pilih Divisi --',
                    allowClear: true,
                    dropdownParent: $modalTambah,
                    ajax: {
                        url: '<?= base_url("index.php/admin/jadwal/search_divisi") ?>',
                        dataType: 'json',
                        delay: 250,
                        processResults: d => ({
                            results: d
                        })
                    }
                });
            }

            function initModalPegawai(divisi_id = null) {
                $('#modalPegawai').select2({
                    placeholder: '-- Pilih Pegawai --',
                    allowClear: true,
                    minimumInputLength: 0,
                    dropdownParent: $modalTambah,
                    ajax: {
                        url: '<?= base_url("index.php/admin/jadwal/search_pegawai") ?>',
                        dataType: 'json',
                        delay: 250,
                        data: params => ({
                            q: params.term,
                            divisi: divisi_id,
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

            initModalDivisi();
            initModalPegawai();

            $('#modalDivisi').on('change', function() {
                const divisi_id = $(this).val();
                $('#modalPegawai').val(null).trigger('change');
                $('#modalPegawai').select2('destroy');
                initModalPegawai(divisi_id);
                JadwalSwal.fire({
                    title: 'Memproses...',
                    allowOutsideClick: false,
                    didOpen: () => Swal.showLoading()
                });
                // update shift
                $.getJSON('<?= base_url("index.php/admin/jadwal/get_shift_by_divisi/") ?>' + divisi_id, function(res) {
                    Swal.close();
                    let $shift = $('#formJadwal select[name="shift"]');
                    $shift.empty();
                    if (res.shift1) $shift.append('<option value="1">Shift 1 (' + res.shift1 + ')</option>');
                    if (res.shift2) $shift.append('<option value="2">Shift 2 (' + res.shift2 + ')</option>');
                    if (res.shift3) $shift.append('<option value="3">Shift 3 (' + res.shift3 + ')</option>');
                });
            });

            <?php if (isset($this->security)): ?>
            $.ajaxPrefilter(function(options) {
                if (String(options.type || 'GET').toUpperCase() === 'POST') {
                    var pair = encodeURIComponent(<?= json_encode($this->security->get_csrf_token_name()) ?>) + '=' + encodeURIComponent(<?= json_encode($this->security->get_csrf_hash()) ?>);
                    if (!options.data) options.data = pair;
                    else if (typeof options.data === 'string' && options.data.indexOf(encodeURIComponent(<?= json_encode($this->security->get_csrf_token_name()) ?>) + '=') === -1) options.data += '&' + pair;
                }
            });
            <?php endif; ?>

            $('#formJadwal').submit(function(e) {
                e.preventDefault();
                const formData = $(this).serializeArray();
                const tanggalInput = formData.find(f => f.name === 'tanggal').value;
                const [tahunBaru, bulanBaru] = tanggalInput.split('-');
                JadwalSwal.fire({
                    title: 'Menyimpan Jadwal...',
                    text: 'Data jadwal sedang disimpan.',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    didOpen: () => Swal.showLoading()
                });
                $.post('<?= base_url("index.php/admin/jadwal/save") ?>', formData, function(res) {
                    Swal.close();

                    if (res.success) {
                        $modalTambah.fadeOut(200); // tutup dulu modal

                        JadwalSwal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: 'Jadwal berhasil ditambahkan',
                            timer: 1800,
                            timerProgressBar: true,
                            showConfirmButton: false
                        });

                        $('#formJadwal')[0].reset();
                        $('#bulan').val(bulanBaru).trigger('change');
                        $('#tahun').val(tahunBaru).trigger('change');
                        loadData(1);

                    } else {
                        JadwalSwal.fire({
                            icon: 'error',
                            title: 'Gagal',
                            text: res.message || 'Terjadi kesalahan saat menyimpan jadwal',
                            confirmButtonText: 'OK'
                        });
                    }
                }, 'json').fail(() => {
                    JadwalSwal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Terjadi kesalahan server!'
                    });
                });
            });

            $('#formJadwal input[name="tanggal"]').val(new Date().toISOString().split('T')[0]);

            // ================= MODAL EDIT =================
            const $modalEdit = $('#modalEditJadwal');

            function openEditModal(res) {
                $('#formEditJadwal')[0].reset();
                $('#formEditJadwal [name="id"]').val(res.id);
                $('#formEditJadwal [name="tanggal"]').val(res.tanggal);
                $('#formEditJadwal [name="divisi"]').val(res.namadiv);
                $('#formEditJadwal [name="pegawai"]').val(res.nama_asli);
                JadwalSwal.fire({
                    title: 'Memproses...',
                    allowOutsideClick: false,
                    didOpen: () => Swal.showLoading()
                });
                // ambil shift
                $.getJSON('<?= base_url("index.php/admin/jadwal/get_shift_by_divisi/") ?>' + res.divisi_id, function(shifts) {
                    Swal.close();
                    const $shiftSelect = $('#formEditJadwal select[name="shift"]');
                    $shiftSelect.empty();
                    if (shifts.shift1) $shiftSelect.append('<option value="1">Shift 1 (' + shifts.shift1 + ')</option>');
                    if (shifts.shift2) $shiftSelect.append('<option value="2">Shift 2 (' + shifts.shift2 + ')</option>');
                    if (shifts.shift3) $shiftSelect.append('<option value="3">Shift 3 (' + shifts.shift3 + ')</option>');
                    $shiftSelect.val(res.shift);
                });

                centerModal($modalEdit);
            }

            $(document).on('click', '.btnEditJadwal', function() {
                const id = $(this).data('id');
                if (!id) return;
                JadwalSwal.fire({
                    title: 'Memproses...',
                    allowOutsideClick: false,
                    didOpen: () => Swal.showLoading()
                });
                $.getJSON('<?= base_url("index.php/admin/jadwal/get_by_id/") ?>' + id, function(res) {
                    Swal.close();
                    if (!res) {
                        JadwalSwal.fire({
                            icon: 'error',
                            title: 'Data tidak ditemukan',
                            text: 'Jadwal tidak ditemukan!'
                        });
                        return;
                    }

                    openEditModal(res);
                }).fail(function() {
                    JadwalSwal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Gagal mengambil data jadwal!'
                    });
                });
            });

            $('#btnCloseEditModal').click(() => $modalEdit.fadeOut(200));

            $('#formEditJadwal').submit(function(e) {
                e.preventDefault();
                JadwalSwal.fire({
                    title: 'Memperbarui Jadwal...',
                    text: 'Perubahan jadwal sedang disimpan.',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    didOpen: () => Swal.showLoading()
                });
                $.post('<?= base_url("index.php/admin/jadwal/update") ?>', $(this).serialize(), function(res) {
                    Swal.close();
                    if (res.success) {
                        JadwalSwal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: res.message,
                            timer: 1800,
                            timerProgressBar: true,
                            showConfirmButton: false
                        });
                        $modalEdit.fadeOut(200);
                        loadData(1);
                    } else {
                        JadwalSwal.fire({
                            icon: 'error',
                            title: 'Gagal',
                            text: res.message
                        });
                    }
                }, 'json').fail(() => {
                    JadwalSwal.fire({
                        icon: 'error',
                        title: 'Gagal',
                        text: 'Terjadi kesalahan server saat memperbarui jadwal.',
                        confirmButtonText: 'Tutup'
                    });
                });
            });

            // ================= HAPUS JADWAL =================
            $('#btnDeleteJadwal').click(function() {
                const id = $('#formEditJadwal [name="id"]').val();
                if (!id) return;

                JadwalSwal.fire({
                    title: 'Hapus Jadwal?',
                    html: 'Data jadwal yang dipilih akan <b>dihapus permanen</b>.',
                    icon: 'warning',
                    showCancelButton: true,
                    reverseButtons: true,
                    focusCancel: true,
                    confirmButtonColor: '#b42318',
                    cancelButtonColor: '#7a6254',
                    confirmButtonText: '<i class="fa-solid fa-trash-can"></i> Ya, Hapus',
                    cancelButtonText: 'Batal'
                }).then((result) => {
                    if (result.isConfirmed) {
                        JadwalSwal.fire({
                            title: 'Menghapus Jadwal...',
                            text: 'Mohon tunggu sebentar.',
                            allowOutsideClick: false,
                            allowEscapeKey: false,
                            didOpen: () => Swal.showLoading()
                        });
                        $.post('<?= base_url("index.php/admin/jadwal/delete") ?>', {
                            id
                        }, function(res) {
                            Swal.close();
                            if (res.success) {
                                JadwalSwal.fire({
                                    icon: 'success',
                                    title: 'Dihapus',
                                    text: res.message,
                                    timer: 1800,
                                    timerProgressBar: true,
                                    showConfirmButton: false
                                });

                                $('#modalEditJadwal').fadeOut(200);
                                if (typeof loadData === 'function') loadData(1);
                            } else {
                                JadwalSwal.fire({
                                    icon: 'error',
                                    title: 'Gagal',
                                    text: res.message
                                });
                            }
                        }, 'json').fail(() => {
                            JadwalSwal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: 'Terjadi kesalahan server!'
                            });
                        });
                    }
                });
            });

            // ================= PENTING =================
            // Modal selalu hidden saat load
            $modalTambah.hide();
            $modalEdit.hide();
        });
    </script>


</html>