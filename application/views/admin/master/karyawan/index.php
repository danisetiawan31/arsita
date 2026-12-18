<?php
$error_message = $this->session->flashdata('error');
$success_message = $this->session->flashdata('success');

if (!function_exists('e_master_karyawan')) {
    function e_master_karyawan($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
?>
<!doctype html>
<html>

<head>
    <meta charset="utf-8">
    <title>Data Master Pegawai</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">

    <!-- Select2 -->
    <link href="<?= base_url('assets/vendor/select2/select2.min.css') ?>" rel="stylesheet">
    <script src="<?= base_url('assets/vendor/jquery/jquery-3.7.1.min.js') ?>"></script>
    <script src="<?= base_url('assets/vendor/select2/select2.min.js') ?>"></script>

    <!-- SweetAlert2 -->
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
            --warning: #9a6700;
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

        button,
        input,
        select {
            font-family: inherit;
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
            background: linear-gradient(135deg,
                    #542008 0%,
                    #7c3516 48%,
                    #9b542d 100%);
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

        /* ================= LAYOUT ================= */
        .container {
            max-width: 1240px;
            margin: auto;
            padding: 22px 20px 36px;
        }

        .panel {
            background: rgba(255, 252, 248, .94);
            border: 1px solid rgba(138, 63, 27, .14);
            border-radius: 18px;
            box-shadow: var(--shadow);
        }

        /* ================= FILTER ================= */
        .filter-box {
            padding: 18px;
            margin-bottom: 20px;
            backdrop-filter: blur(10px);
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(165px, 1fr));
            gap: 14px;
            align-items: end;
        }

        .form-group {
            min-width: 0;
        }

        .form-group label {
            display: block;
            color: #4b240f;
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 7px;
        }

        .form-group label i {
            color: var(--coklat);
            margin-right: 6px;
        }

        .form-control,
        .form-group input,
        .form-group select {
            width: 100%;
            height: 40px;
            padding: 8px 12px;
            border: 1px solid #dfc6b1;
            border-radius: 11px;
            background: #fffdfb;
            color: var(--text);
            font-size: 13px;
            outline: none;
            transition: .18s ease;
        }

        .form-control:focus,
        .form-group input:focus,
        .form-group select:focus {
            border-color: var(--coklat);
            box-shadow: 0 0 0 4px rgba(138, 63, 27, .11);
        }

        .toolbar {
            margin-top: 15px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .toolbar-left,
        .toolbar-right {
            display: flex;
            align-items: center;
            gap: 9px;
            flex-wrap: wrap;
        }

        .btn {
            min-height: 40px;
            padding: 10px 14px;
            border-radius: 11px;
            border: 1px solid transparent;
            font-size: 13px;
            font-weight: 800;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            transition: .18s ease;
        }

        .btn-primary {
            color: #fff;
            background: linear-gradient(135deg, #7b3515, #9b4b21);
            box-shadow: 0 8px 18px rgba(138, 63, 27, .22);
        }

        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 23px rgba(138, 63, 27, .28);
        }

        .btn-secondary {
            color: #6f2f10;
            background: #f5e8db;
            border-color: #ead0bd;
        }

        .btn-secondary:hover {
            background: #ead8c6;
        }

        .btn-light {
            color: #6f2f10;
            background: #fffaf5;
            border-color: #ead0bd;
        }

        .btn-light:hover {
            background: #f7e9dc;
        }

        /* ================= INFO BAR ================= */
        .info-bar {
            margin-bottom: 16px;
            padding: 13px 16px;
            display: flex;
            align-items: center;
            gap: 11px;
            color: #5b2a12;
            font-size: 13px;
            font-weight: 700;
        }

        .info-icon {
            width: 36px;
            height: 36px;
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            color: #fff;
            background: var(--coklat);
        }

        /* ================= TABLE ================= */
        .table-card {
            overflow: hidden;
        }

        .table-title {
            padding: 16px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            border-bottom: 1px solid var(--border);
        }

        .table-title h3 {
            margin: 0;
            color: #4b240f;
            font-size: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .table-title h3 i {
            width: 31px;
            height: 31px;
            border-radius: 10px;
            background: var(--coklat);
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

        .table-scroll {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        table {
            width: 100%;
            min-width: 1120px;
            border-collapse: separate;
            border-spacing: 0;
        }

        thead {
            background: #783515;
            color: #fff;
        }

        th,
        td {
            padding: 12px 13px;
            font-size: 12.5px;
            border-bottom: 1px solid #efdfd0;
            vertical-align: middle;
        }

        th {
            text-align: left;
            font-size: 12px;
            font-weight: 900;
            white-space: nowrap;
        }

        th i {
            margin-right: 5px;
            opacity: .92;
        }

        tbody tr:nth-child(even) {
            background: #fff9f4;
        }

        tbody tr:hover {
            background: #f8eadc;
        }

        .name-cell {
            color: #32180c;
            font-weight: 800;
            min-width: 180px;
        }

        .muted {
            color: var(--muted);
        }

        .text-wrap {
            white-space: normal;
            min-width: 165px;
            line-height: 1.35;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 25px;
            padding: 5px 9px;
            border-radius: 999px;
            border: 1px solid transparent;
            font-size: 11.5px;
            font-weight: 900;
            white-space: nowrap;
        }

        .badge-status {
            color: #6f2f10;
            background: #fff6ec;
            border-color: #e7cbb5;
        }

        .badge-active {
            color: var(--success);
            background: var(--success-bg);
            border-color: #bae8cb;
        }

        .badge-inactive {
            color: var(--danger);
            background: var(--danger-bg);
            border-color: #ffc8bd;
        }

        .action-group {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .btn-icon {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            border: 1px solid #dfc6b1;
            background: #fffaf5;
            color: #6f2f10;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            cursor: pointer;
            transition: .18s ease;
        }

        .btn-icon:hover {
            transform: translateY(-1px);
            background: #f2dfcc;
        }

        .btn-icon.danger {
            color: var(--danger);
            background: var(--danger-bg);
            border-color: #ffc8bd;
        }

        .empty-row {
            padding: 30px !important;
            text-align: center;
            color: var(--muted);
            font-weight: 800;
        }

        /* ================= PAGINATION ================= */
        .pagination-wrap {
            padding: 15px 18px 18px;
        }

        .pagination {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .pagination a,
        .pagination span {
            min-width: 34px;
            height: 34px;
            padding: 8px 12px;
            border-radius: 11px;
            border: 1px solid #dcc5b3;
            color: #6f2f10;
            background: #fffaf5;
            text-decoration: none;
            font-size: 13px;
            font-weight: 900;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .pagination a:hover {
            background: #f2dfcc;
        }

        .page-active {
            color: #fff !important;
            background: var(--coklat) !important;
            border-color: var(--coklat) !important;
        }

        /* ================= MODAL ================= */
        #modalKaryawan {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 20000;
            align-items: center;
            justify-content: center;
            padding: 18px;
            background: rgba(24, 12, 7, .58);
        }

        .modal-box {
            width: min(820px, 96vw);
            max-height: 92vh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            border: 1px solid var(--border);
            border-radius: 19px;
            background: #fffaf5;
            box-shadow: 0 28px 80px rgba(24, 12, 7, .35);
            animation: modalPop .18s ease;
        }

        @keyframes modalPop {
            from {
                opacity: 0;
                transform: translateY(12px) scale(.98);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .modal-header {
            padding: 15px 18px;
            color: #fff;
            background: linear-gradient(135deg, #6f2f10, #8a3f1b);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .modal-header h3 {
            margin: 0;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .modal-close {
            width: 34px;
            height: 34px;
            border-radius: 11px;
            border: 1px solid rgba(255, 255, 255, .28);
            color: #fff;
            background: rgba(255, 255, 255, .14);
            cursor: pointer;
        }

        .modal-body {
            padding: 18px;
            overflow-y: auto;
        }

        .alert-danger {
            margin-bottom: 14px;
            padding: 11px 13px;
            border: 1px solid #ffc8bd;
            border-radius: 12px;
            color: var(--danger);
            background: var(--danger-bg);
            font-size: 13px;
            font-weight: 800;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 13px 16px;
        }

        .form-grid .full {
            grid-column: 1 / -1;
        }

        .modal-body .form-group label {
            margin-bottom: 6px;
        }

        .modal-body input,
        .modal-body select {
            width: 100%;
            height: 41px;
            padding: 8px 11px;
            border: 1px solid #dfc6b1;
            border-radius: 11px;
            color: var(--text);
            background: #fff;
            font-size: 13px;
            outline: none;
        }

        .modal-body input:focus,
        .modal-body select:focus {
            border-color: var(--coklat);
            box-shadow: 0 0 0 4px rgba(138, 63, 27, .11);
        }

        .helper {
            display: block;
            margin-top: 6px;
            color: var(--muted);
            font-size: 11.5px;
            line-height: 1.35;
        }

        #mpin_error {
            color: var(--danger);
            font-weight: 800;
        }

        #nonAktifSection {
            padding: 13px;
            border: 1px solid #ffc8bd;
            border-radius: 13px;
            background: var(--danger-bg);
        }

        .modal-actions {
            margin-top: 18px;
            padding-top: 15px;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: flex-end;
            gap: 9px;
        }

        /* ================= SELECT2 ================= */
        .select2-container {
            width: 100% !important;
        }

        .select2-container--default .select2-selection--single {
            height: 40px;
            padding: 4px 9px;
            border: 1px solid #dfc6b1;
            border-radius: 11px;
            background: #fffdfb;
        }

        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 29px;
            color: var(--text);
            font-size: 13px;
        }

        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 38px;
        }

        .select2-dropdown {
            overflow: hidden;
            border: 1px solid #dfc6b1;
            border-radius: 11px;
        }

        .select2-container--default .select2-results__option--highlighted[aria-selected] {
            background: var(--coklat);
        }

        @media (max-width: 900px) {
            .filter-grid {
                grid-template-columns: repeat(2, minmax(180px, 1fr));
            }
        }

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

        /* ================= SWEETALERT MASTER KARYAWAN ================= */
        .swal-master-karyawan {
            border-radius: 22px !important;
            border: 1px solid var(--border) !important;
            background: linear-gradient(180deg, #fffdfb, #fff7ef) !important;
            color: var(--text) !important;
            box-shadow: 0 24px 60px rgba(78, 38, 13, .24) !important;
        }

        .swal-master-karyawan .swal2-title {
            color: var(--coklat-tua) !important;
            font-weight: 800 !important;
        }

        .swal-master-karyawan .swal2-html-container {
            color: var(--muted) !important;
            line-height: 1.5 !important;
        }

        .swal-master-karyawan .swal2-confirm,
        .swal-master-karyawan .swal2-cancel {
            border-radius: 11px !important;
            padding: 10px 16px !important;
            font-weight: 700 !important;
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
            <h1>Data Kepegawaian</h1>

            <h5>
                Halo, <?= e_master_karyawan(
                            $admin_name ?? $this->session->userdata('admin_name')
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

    <main class="container">
        <!-- FILTER -->
        <section class="panel filter-box">
            <form method="get" action="<?= site_url('admin/master_karyawan') ?>">
                <div class="filter-grid">
                    <div class="form-group">
                        <label><i class="fa-solid fa-user"></i> Nama Pegawai</label>
                        <select name="nama" class="select2-filter">
                            <option value="">-- Semua Nama --</option>
                            <?php foreach (($list_nama ?? array()) as $item_nama): ?>
                                <option value="<?= e_master_karyawan($item_nama->nama) ?>"
                                    <?= ((string) $nama === (string) $item_nama->nama) ? 'selected' : '' ?>>
                                    <?= e_master_karyawan($item_nama->nama) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label><i class="fa-solid fa-building"></i> Divisi</label>
                        <select name="divisi" class="select2-filter">
                            <option value="">-- Semua Divisi --</option>
                            <?php foreach (($divisi ?? array()) as $item_divisi): ?>
                                <option value="<?= e_master_karyawan($item_divisi->divisiid) ?>"
                                    <?= ((string) $divisiid_filter === (string) $item_divisi->divisiid) ? 'selected' : '' ?>>
                                    <?= e_master_karyawan($item_divisi->namadiv) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label><i class="fa-solid fa-id-card"></i> Status Pegawai</label>
                        <select name="status_pegawai" class="select2-filter">
                            <option value="">-- Semua Status --</option>
                            <?php foreach (($status_list ?? array()) as $item_status): ?>
                                <option value="<?= e_master_karyawan($item_status->status_pegawai) ?>"
                                    <?= ((string) $status_pegawai === (string) $item_status->status_pegawai) ? 'selected' : '' ?>>
                                    <?= e_master_karyawan($item_status->status_pegawai) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label><i class="fa-solid fa-user-tag"></i> Tipe Pegawai</label>
                        <select name="tipe_pegawai_id" class="select2-filter">
                            <option value="">-- Semua Tipe --</option>
                            <?php foreach (($tipe_pegawai_list ?? array()) as $item_tipe): ?>
                                <option value="<?= e_master_karyawan($item_tipe->tipe_pegawai_id) ?>"
                                    <?= ((string) ($tipe_pegawai_id ?? '') === (string) $item_tipe->tipe_pegawai_id) ? 'selected' : '' ?>>
                                    <?= e_master_karyawan($item_tipe->ket_tipe_pegawai) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label><i class="fa-solid fa-toggle-on"></i> Status Data</label>
                        <select name="st_aktif" class="select2-filter">
                            <option value="">-- Semua Status --</option>
                            <option value="1" <?= ((string) $st_aktif === '1') ? 'selected' : '' ?>>Aktif</option>
                            <option value="0" <?= ((string) $st_aktif === '0') ? 'selected' : '' ?>>Tidak Aktif</option>
                        </select>
                    </div>
                </div>

                <div class="toolbar">
                    <div class="toolbar-left">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-magnifying-glass"></i> Cari
                        </button>

                        <a href="<?= site_url('admin/master_karyawan') ?>" class="btn btn-light">
                            <i class="fa-solid fa-rotate-left"></i> Reset
                        </a>
                    </div>

                    <div class="toolbar-right">
                        <button type="button" class="btn btn-primary" onclick="openAddModal()">
                            <i class="fa-solid fa-user-plus"></i> Tambah Pegawai
                        </button>
                    </div>
                </div>
            </form>
        </section>

        <!-- <section class="panel info-bar">
            <span class="info-icon"><i class="fa-solid fa-circle-info"></i></span>
            <span>
                Menampilkan <?= count($karyawan ?? array()) ?> data pada halaman ini.
                Gunakan filter untuk mempersempit daftar pegawai.
            </span>
        </section> -->

        <!-- TABLE -->
        <section class="panel table-card">
            <div class="table-title">
                <h3><i class="fa-solid fa-users"></i> Daftar Pegawai</h3>
                <!-- <span class="hint"><i class="fa-solid fa-shield-halved"></i> MPIN disamarkan untuk keamanan</span> -->
            </div>

            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th><i class="fa-solid fa-hashtag"></i>No</th>
                            <th><i class="fa-solid fa-user"></i>Nama</th>
                            <th><i class="fa-solid fa-key"></i>MPIN</th>
                            <th><i class="fa-solid fa-envelope"></i>Email</th>
                            <th><i class="fa-solid fa-phone"></i>Telepon</th>
                            <th><i class="fa-solid fa-building"></i>Divisi</th>
                            <th><i class="fa-solid fa-briefcase"></i>Jabatan</th>
                            <th><i class="fa-solid fa-id-card"></i>Status Pegawai</th>
                            <th><i class="fa-solid fa-user-tag"></i>Tipe Pegawai</th>
                            <th><i class="fa-solid fa-toggle-on"></i>Status Data</th>

                            <?php if ((string) $st_aktif === '0'): ?>
                                <th><i class="fa-solid fa-note-sticky"></i>Keterangan</th>
                                <th><i class="fa-solid fa-calendar-xmark"></i>Tanggal Nonaktif</th>
                            <?php endif; ?>

                            <th><i class="fa-solid fa-gears"></i>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (empty($karyawan)): ?>
                            <tr>
                                <td colspan="<?= ((string) $st_aktif === '0') ? '13' : '11' ?>" class="empty-row">
                                    <i class="fa-regular fa-folder-open"></i> Data pegawai tidak ditemukan
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $no = (int) $start + 1; ?>

                            <?php foreach ($karyawan as $pegawai): ?>
                                <tr>
                                    <td class="muted"><?= $no++ ?></td>
                                    <td class="name-cell"><?= e_master_karyawan($pegawai->nama) ?></td>
                                    <td>
                                        <span class="badge badge-status">
                                            <i class="fa-solid fa-lock"></i>
                                            <?php
                                            echo !empty($pegawai->has_pin) ? 'Tersimpan' : '-';
                                            ?>
                                        </span>
                                    </td>
                                    <td><?= !empty($pegawai->email) ? e_master_karyawan($pegawai->email) : '-' ?></td>
                                    <td><?= !empty($pegawai->telpon) ? e_master_karyawan($pegawai->telpon) : '-' ?></td>
                                    <td class="text-wrap"><?= !empty($pegawai->namadiv) ? e_master_karyawan($pegawai->namadiv) : '-' ?></td>
                                    <td class="text-wrap"><?= !empty($pegawai->jabatan) ? e_master_karyawan($pegawai->jabatan) : '-' ?></td>
                                    <td>
                                        <span class="badge badge-status">
                                            <i class="fa-solid fa-id-badge"></i>
                                            <?= !empty($pegawai->status_pegawai) ? e_master_karyawan($pegawai->status_pegawai) : '-' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-status">
                                            <i class="fa-solid fa-user-tag"></i>
                                            <?= !empty($pegawai->ket_tipe_pegawai)
                                                ? e_master_karyawan($pegawai->ket_tipe_pegawai)
                                                : '-' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ((int) $pegawai->st_aktif === 1): ?>
                                            <span class="badge badge-active">
                                                <i class="fa-solid fa-circle-check"></i> Aktif
                                            </span>
                                        <?php else: ?>
                                            <span class="badge badge-inactive">
                                                <i class="fa-solid fa-circle-xmark"></i> Nonaktif
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <?php if ((string) $st_aktif === '0'): ?>
                                        <td class="text-wrap">
                                            <?= !empty($pegawai->keterangan_nonaktif) ? e_master_karyawan($pegawai->keterangan_nonaktif) : '-' ?>
                                        </td>
                                        <td>
                                            <?= !empty($pegawai->tgl_nonaktif)
                                                ? date('d-m-Y', strtotime($pegawai->tgl_nonaktif))
                                                : '-' ?>
                                        </td>
                                    <?php endif; ?>

                                    <td>
                                        <div class="action-group">
                                            <button type="button"
                                                class="btn-icon"
                                                title="Edit pegawai"
                                                onclick='openEditModal(<?= json_encode(
                                                                            $pegawai,
                                                                            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                                                                        ) ?>)'>
                                                <i class="fa-solid fa-pen"></i>
                                            </button>

                                            <?php if (isset($pegawai->slip_verified) && (int) $pegawai->slip_verified !== 1): ?>
                                                <button type="button"
                                                    class="btn-icon"
                                                    title="Verifikasi identitas slip gaji"
                                                    onclick="verifySlipKaryawan(<?= (int) $pegawai->karyawanid ?>)">
                                                    <i class="fa-solid fa-file-circle-check"></i>
                                                </button>
                                            <?php endif; ?>

                                            <?php if ((int) $pegawai->st_aktif === 0): ?>
                                                <button type="button"
                                                    class="btn-icon danger"
                                                    title="Hapus permanen"
                                                    onclick="deletePermanent(<?= (int) $pegawai->karyawanid ?>)">
                                                    <i class="fa-solid fa-trash-can"></i>
                                                </button>
                                            <?php else: ?>
                                                <button type="button"
                                                    class="btn-icon danger"
                                                    title="Nonaktifkan pegawai"
                                                    onclick="hapusKaryawan(<?= (int) $pegawai->karyawanid ?>)">
                                                    <i class="fa-solid fa-user-slash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="pagination-wrap">
                <?= $pagination ?>
            </div>
        </section>
    </main>

    <!-- MODAL TAMBAH / EDIT -->
    <div id="modalKaryawan" onclick="handleOverlayClick(event)">
        <div class="modal-box" onclick="event.stopPropagation()">
            <div class="modal-header">
                <h3 id="modalTitle">
                    <i class="fa-solid fa-user-plus"></i> Tambah Pegawai
                </h3>

                <button type="button" class="modal-close" onclick="closeModal()" title="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <?php if (!empty($error_message)): ?>
                    <div class="alert-danger">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <?= e_master_karyawan($error_message) ?>
                    </div>
                <?php endif; ?>

                <form method="post" id="formKaryawan">
                    <?php if (isset($this->security)): ?>
                        <input type="hidden" name="<?= htmlspecialchars($this->security->get_csrf_token_name(), ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($this->security->get_csrf_hash(), ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <input type="hidden" name="karyawanid" id="karyawanid">

                    <div class="form-grid">
                        <div class="form-group">
                            <label for="nama"><i class="fa-solid fa-user"></i> Nama</label>
                            <input type="text" name="nama" id="nama">
                        </div>

                        <div class="form-group">
                            <label for="nama_asli"><i class="fa-solid fa-signature"></i> Nama Asli</label>
                            <input type="text" name="nama_asli" id="nama_asli">
                        </div>

                        <div class="form-group">
                            <label for="tgllahir"><i class="fa-solid fa-cake-candles"></i> Tanggal Lahir</label>
                            <input type="date" name="tgllahir" id="tgllahir" max="<?= date('Y-m-d') ?>">
                        </div>

                        <div class="form-group">
                            <label for="jeniskelamin"><i class="fa-solid fa-venus-mars"></i> Jenis Kelamin</label>
                            <select name="jeniskelamin" id="jeniskelamin" class="select2-modal">
                                <option value="">-- Pilih Jenis Kelamin --</option>
                                <option value="L">Laki-laki</option>
                                <option value="P">Perempuan</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="email"><i class="fa-solid fa-envelope"></i> Email</label>
                            <input type="email" name="email" id="email">
                        </div>

                        <div class="form-group">
                            <label for="telpon"><i class="fa-solid fa-phone"></i> Telepon</label>
                            <input type="text" name="telpon" id="telpon">
                        </div>

                        <div class="form-group">
                            <label for="jabatan"><i class="fa-solid fa-briefcase"></i> Jabatan</label>
                            <input type="text" name="jabatan" id="jabatan">
                        </div>

                        <div class="form-group">
                            <label for="nip"><i class="fa-solid fa-address-card"></i> NIP</label>
                            <input type="text" name="nip" id="nip">
                        </div>

                        <div class="form-group">
                            <label for="divisiid"><i class="fa-solid fa-building"></i> Divisi</label>
                            <select name="divisiid" id="divisiid" class="select2-modal">
                                <option value="">-- Pilih Divisi --</option>
                                <?php foreach (($divisi ?? array()) as $item_divisi): ?>
                                    <option value="<?= e_master_karyawan($item_divisi->divisiid) ?>">
                                        <?= e_master_karyawan($item_divisi->namadiv) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="status_pegawai"><i class="fa-solid fa-id-card"></i> Status Pegawai</label>
                            <select name="status_pegawai" id="status_pegawai" class="select2-modal">
                                <option value="">-- Pilih Status --</option>
                                <?php foreach (($status_list ?? array()) as $item_status): ?>
                                    <option value="<?= e_master_karyawan($item_status->status_pegawai) ?>">
                                        <?= e_master_karyawan($item_status->status_pegawai) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group full">
                            <label for="tipe_pegawai_id">
                                <i class="fa-solid fa-user-tag"></i> Tipe Pegawai
                            </label>
                            <select
                                name="tipe_pegawai_id"
                                id="tipe_pegawai_id"
                                class="select2-modal">
                                <option value="">-- Pilih Tipe Pegawai --</option>
                                <?php foreach (($tipe_pegawai_list ?? array()) as $item_tipe): ?>
                                    <option value="<?= e_master_karyawan($item_tipe->tipe_pegawai_id) ?>">
                                        <?= e_master_karyawan($item_tipe->ket_tipe_pegawai) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group full">
                            <label for="mpin"><i class="fa-solid fa-key"></i> MPIN</label>
                            <input type="number"
                                name="mpin"
                                id="mpin"
                                inputmode="numeric"
                                oninput="this.value=this.value.slice(0,<?= (int) (isset($pin_max_length) ? $pin_max_length : 6) ?>)">

                            <small id="mpin_info" class="helper"></small>
                            <small id="mpin_hint" class="helper" style="display:none;">
                                Kosongkan MPIN jika tidak ingin mengubah MPIN lama.
                            </small>
                            <small id="mpin_error" class="helper">
                                <?= !empty($error_message) ? e_master_karyawan($error_message) : '' ?>
                            </small>
                        </div>

                        <div id="wrapStatusAktif" class="form-group full">
                            <label for="st_aktif"><i class="fa-solid fa-toggle-on"></i> Status Aktif</label>
                            <select name="st_aktif" id="st_aktif">
                                <option value="1">Aktif</option>
                                <option value="0">Tidak Aktif</option>
                            </select>
                        </div>

                        <div id="nonAktifSection" class="form-group full" style="display:none;">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="keterangan_nonaktif">
                                        <i class="fa-solid fa-note-sticky"></i> Keterangan Nonaktif
                                    </label>
                                    <select name="keterangan_nonaktif" id="keterangan_nonaktif">
                                        <option value="">-- Pilih Keterangan --</option>
                                        <option value="Berpindah Tugas">Berpindah Tugas</option>
                                        <option value="Pensiun">Pensiun</option>
                                        <option value="Mengundurkan Diri">Mengundurkan Diri</option>
                                        <option value="Dikeluarkan">Dikeluarkan</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="tgl_nonaktif">
                                        <i class="fa-solid fa-calendar-xmark"></i> Tanggal Tidak Aktif
                                    </label>
                                    <input type="date"
                                        name="tgl_nonaktif"
                                        id="tgl_nonaktif"
                                        max="<?= date('Y-m-d') ?>">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">
                            <i class="fa-solid fa-xmark"></i> Batal
                        </button>

                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-floppy-disk"></i> Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        var oldData = <?= json_encode(
                            $old ?? array(),
                            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                        ) ?>;

        var successMessage = <?= json_encode(
                                    $success_message ?? '',
                                    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                                ) ?>;

        var errorMessage = <?= json_encode(
                                $error_message ?? '',
                                JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                            ) ?>;

        function valueOrEmpty(value) {
            return value === null || typeof value === 'undefined' ? '' : value;
        }

        function toggleNonAktif() {
            var statusAktif = document.getElementById('st_aktif');
            var section = document.getElementById('nonAktifSection');

            if (!statusAktif || !section) {
                return;
            }

            section.style.display = statusAktif.value === '0' ? 'block' : 'none';
        }

        function openAddModal() {
            $('#modalTitle').html('<i class="fa-solid fa-user-plus"></i> Tambah Pegawai');
            $('#formKaryawan').attr('action', "<?= site_url('admin/master_karyawan/tambah') ?>");

            document.getElementById('formKaryawan').reset();

            $('#karyawanid').val('');
            $('#divisiid').val(null).trigger('change');
            $('#status_pegawai').val(null).trigger('change');
            $('#tipe_pegawai_id').val(null).trigger('change');
            $('#jeniskelamin').val(null).trigger('change');
            $('#tgllahir').val('');
            $('#mpin_info').text('');
            $('#mpin_hint').hide();
            $('#st_aktif').val('1');

            $('#wrapStatusAktif').hide();
            $('#nonAktifSection').hide();
            $('#keterangan_nonaktif').val('');
            $('#tgl_nonaktif').val('');

            $('#modalKaryawan').css('display', 'flex');
            document.body.style.overflow = 'hidden';
        }

        function openEditModal(data) {
            $('#modalTitle').html('<i class="fa-solid fa-user-pen"></i> Edit Pegawai');
            $('#formKaryawan').attr(
                'action',
                "<?= site_url('admin/master_karyawan/edit/') ?>" + valueOrEmpty(data.karyawanid)
            );

            $('#karyawanid').val(valueOrEmpty(data.karyawanid));
            $('#nama').val(valueOrEmpty(data.nama));
            $('#nama_asli').val(valueOrEmpty(data.nama_asli));
            $('#tgllahir').val(valueOrEmpty(data.tgllahir));
            $('#jeniskelamin').val(valueOrEmpty(data.jeniskelamin)).trigger('change');
            $('#email').val(valueOrEmpty(data.email));
            $('#telpon').val(valueOrEmpty(data.telpon));
            $('#jabatan').val(valueOrEmpty(data.jabatan));
            $('#nip').val(valueOrEmpty(data.nip));
            $('#divisiid').val(valueOrEmpty(data.divisiid)).trigger('change');
            $('#status_pegawai').val(valueOrEmpty(data.status_pegawai)).trigger('change');
            $('#tipe_pegawai_id').val(valueOrEmpty(data.tipe_pegawai_id)).trigger('change');

            $('#mpin').val('');
            $('#mpin_hint').show();

            if (Number(data.has_pin) === 1) {
                $('#mpin_info').text('PIN saat ini: Tersimpan');
            } else {
                $('#mpin_info').text('');
            }

            $('#wrapStatusAktif').show();
            $('#st_aktif').val(String(valueOrEmpty(data.st_aktif) || '1'));
            $('#keterangan_nonaktif').val(valueOrEmpty(data.keterangan_nonaktif));
            $('#tgl_nonaktif').val(valueOrEmpty(data.tgl_nonaktif));
            toggleNonAktif();

            $('#modalKaryawan').css('display', 'flex');
            document.body.style.overflow = 'hidden';
        }

        function closeModal() {
            $('#modalKaryawan').hide();
            document.body.style.overflow = '';
        }

        function handleOverlayClick(event) {
            if (event.target && event.target.id === 'modalKaryawan') {
                closeModal();
            }
        }

        function submitKaryawanPostAction(url) {
            var form = document.createElement('form');
            form.method = 'POST';
            form.action = url;
            <?php if (isset($this->security)): ?>
            var csrfInput = document.createElement('input');
            csrfInput.type = 'hidden';
            csrfInput.name = <?= json_encode($this->security->get_csrf_token_name(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
            csrfInput.value = <?= json_encode($this->security->get_csrf_hash(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
            form.appendChild(csrfInput);
            <?php endif; ?>
            document.body.appendChild(form);
            form.submit();
        }

        function hapusKaryawan(id) {
            Swal.fire({
                icon: 'warning',
                title: 'Nonaktifkan Pegawai?',
                text: 'Data pegawai tetap tersimpan, tetapi tidak lagi tampil sebagai pegawai aktif.',
                showCancelButton: true,
                confirmButtonText: '<i class="fa-solid fa-user-slash"></i> Ya, Nonaktifkan',
                cancelButtonText: 'Batal',
                reverseButtons: true,
                focusCancel: true,
                confirmButtonColor: '#b42318',
                cancelButtonColor: '#7a6254',
                customClass: {
                    popup: 'swal-master-karyawan'
                }
            }).then(function(result) {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Memproses...',
                        text: 'Sedang menonaktifkan pegawai.',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: function() {
                            Swal.showLoading();
                        }
                    });

                    submitKaryawanPostAction("<?= site_url('admin/master_karyawan/hapus/') ?>" + id);
                }
            });
        }

        function verifySlipKaryawan(id) {
            submitKaryawanPostAction("<?= site_url('admin/master_karyawan/verify_slip/') ?>" + id);
        }

        function deletePermanent(id) {
            Swal.fire({
                icon: 'error',
                title: 'Hapus Permanen?',
                html: 'Data pegawai akan <b>dihapus permanen</b> dan tidak dapat dikembalikan.',
                showCancelButton: true,
                confirmButtonText: '<i class="fa-solid fa-trash-can"></i> Ya, Hapus',
                cancelButtonText: 'Batal',
                reverseButtons: true,
                focusCancel: true,
                confirmButtonColor: '#b42318',
                cancelButtonColor: '#7a6254',
                customClass: {
                    popup: 'swal-master-karyawan'
                }
            }).then(function(result) {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Menghapus...',
                        text: 'Mohon tunggu sebentar.',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: function() {
                            Swal.showLoading();
                        }
                    });

                    submitKaryawanPostAction("<?= site_url('admin/master_karyawan/delete_permanent/') ?>" + id);
                }
            });
        }

        $(document).ready(function() {
            if (successMessage) {
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: successMessage,
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#8a3f1b',
                    timer: 2400,
                    timerProgressBar: true,
                    customClass: {
                        popup: 'swal-master-karyawan'
                    }
                });
            } else if (errorMessage && (!oldData || Object.keys(oldData).length === 0)) {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: errorMessage,
                    confirmButtonText: 'Tutup',
                    confirmButtonColor: '#8a3f1b',
                    customClass: {
                        popup: 'swal-master-karyawan'
                    }
                });
            }

            $('.select2-filter').select2({
                width: '100%',
                placeholder: 'Pilih opsi',
                allowClear: true
            });

            $('.select2-modal').select2({
                width: '100%',
                placeholder: 'Pilih opsi',
                allowClear: true,
                dropdownParent: $('#modalKaryawan')
            });

            $('#st_aktif').on('change', function() {
                toggleNonAktif();

                if (this.value === '1') {
                    $('#keterangan_nonaktif').val('');
                    $('#tgl_nonaktif').val('');
                }
            });

            var params = new URLSearchParams(window.location.search);
            var openMode = params.get('open');

            if (oldData && Object.keys(oldData).length > 0) {
                if (openMode === 'edit') {
                    openEditModal(oldData);
                } else {
                    openAddModal();
                }

                $('#karyawanid').val(valueOrEmpty(oldData.karyawanid));
                $('#nama').val(valueOrEmpty(oldData.nama));
                $('#nama_asli').val(valueOrEmpty(oldData.nama_asli));
                $('#tgllahir').val(valueOrEmpty(oldData.tgllahir));
                $('#jeniskelamin').val(valueOrEmpty(oldData.jeniskelamin)).trigger('change');
                $('#email').val(valueOrEmpty(oldData.email));
                $('#telpon').val(valueOrEmpty(oldData.telpon));
                $('#jabatan').val(valueOrEmpty(oldData.jabatan));
                $('#nip').val(valueOrEmpty(oldData.nip));
                $('#mpin').val(valueOrEmpty(oldData.mpin));
                $('#divisiid').val(valueOrEmpty(oldData.divisiid)).trigger('change');
                $('#status_pegawai').val(valueOrEmpty(oldData.status_pegawai)).trigger('change');
                $('#tipe_pegawai_id').val(valueOrEmpty(oldData.tipe_pegawai_id)).trigger('change');

                if (typeof oldData.st_aktif !== 'undefined') {
                    $('#st_aktif').val(String(oldData.st_aktif));
                    toggleNonAktif();
                }

                $('#keterangan_nonaktif').val(valueOrEmpty(oldData.keterangan_nonaktif));
                $('#tgl_nonaktif').val(valueOrEmpty(oldData.tgl_nonaktif));

                if ($('#mpin_error').text().trim() !== '') {
                    setTimeout(function() {
                        $('#mpin').focus();
                    }, 200);
                }
            }
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeModal();
            }
        });
    </script>
</body>

</html>