<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Permohonan Cuti</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">

    <!-- Select2 -->
    <link href="<?= base_url('assets/vendor/select2/select2.min.css') ?>" rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha384-PPIZEGYM1v8zp5Py7UjFb79S58UeqCL9pYVnVPURKEqvioPROaVAJKKLzvH2rDnI" crossorigin="anonymous">

    <script src="<?= base_url('assets/vendor/jquery/jquery-3.7.1.min.js') ?>"></script>
    <script src="<?= base_url('assets/vendor/select2/select2.min.js') ?>"></script>
    <script src="<?= base_url('assets/vendor/sweetalert2/sweetalert2.all.min.js') ?>"></script>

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
            min-height: 100vh;
            font-family: Arial, sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at top right, rgba(184, 115, 69, .22), transparent 360px),
                linear-gradient(180deg, #f7efe6 0%, #fffaf5 48%, #f5eadf 100%);
        }

        button,
        input,
        select,
        textarea {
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
            margin-bottom: 20px;
            padding: 18px;
            backdrop-filter: blur(10px);
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(6, minmax(145px, 1fr));
            gap: 14px;
            align-items: end;
        }

        .form-group {
            min-width: 0;
        }

        .form-group label {
            display: block;
            margin-bottom: 7px;
            color: #4b240f;
            font-size: 12px;
            font-weight: 800;
        }

        .form-group label i {
            margin-right: 6px;
            color: var(--coklat);
        }

        .form-control,
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            min-width: 0;
            padding: 8px 12px;
            color: var(--text);
            font-size: 13px;
            border: 1px solid #dfc6b1;
            border-radius: 11px;
            outline: none;
            background: #fffdfb;
            transition: .18s ease;
        }

        .form-group input,
        .form-group select {
            height: 40px;
        }

        .form-group textarea {
            min-height: 90px;
            resize: vertical;
        }

        .form-control:focus,
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: var(--coklat);
            box-shadow: 0 0 0 4px rgba(138, 63, 27, .11);
        }

        .toolbar {
            margin-top: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .toolbar-left,
        .toolbar-right {
            display: flex;
            gap: 9px;
            flex-wrap: wrap;
        }

        .btn {
            min-height: 40px;
            padding: 10px 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            color: #6f2f10;
            font-size: 13px;
            font-weight: 800;
            text-decoration: none;
            border: 1px solid transparent;
            border-radius: 11px;
            cursor: pointer;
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

        .btn-excel {
            color: #fff;
            background: linear-gradient(135deg, #176b3a, #218c50);
            box-shadow: 0 8px 18px rgba(23, 107, 58, .20);
        }

        .btn-excel:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 23px rgba(23, 107, 58, .28);
        }

        /* ================= TABLE CARD ================= */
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
            display: flex;
            align-items: center;
            gap: 10px;
            color: #4b240f;
            font-size: 15px;
        }

        .table-title h3 i {
            width: 31px;
            height: 31px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 13px;
            border-radius: 10px;
            background: var(--coklat);
        }

        .table-title .hint {
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
        }

        #tableArea {
            min-height: 120px;
        }

        /* ================= MODAL ================= */
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 10000;
            align-items: center;
            justify-content: center;
            padding: 18px;
            background: rgba(24, 12, 7, .58);
        }

        .modal-box {
            width: min(660px, 96vw);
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
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            color: #fff;
            background: linear-gradient(135deg, #6f2f10, #8a3f1b);
        }

        .modal-header h3 {
            margin: 0;
            display: flex;
            align-items: center;
            gap: 9px;
            font-size: 16px;
        }

        .modal-close {
            width: 34px;
            height: 34px;
            color: #fff;
            border: 1px solid rgba(255, 255, 255, .28);
            border-radius: 11px;
            background: rgba(255, 255, 255, .14);
            cursor: pointer;
        }

        .modal-body {
            padding: 18px;
            overflow-y: auto;
        }

        .modal-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 13px 16px;
        }

        .modal-grid .full {
            grid-column: 1 / -1;
        }

        .modal-actions {
            margin-top: 18px;
            padding-top: 15px;
            display: flex;
            justify-content: flex-end;
            gap: 9px;
            border-top: 1px solid var(--border);
        }

        .readonly-input {
            color: #6c584c !important;
            background: #f5eee7 !important;
        }

        #alasanDitolakGroup {
            padding: 12px;
            border: 1px solid #ffc8bd;
            border-radius: 13px;
            background: var(--danger-bg);
        }

        /* ================= LOADING ================= */
        #loadingOverlay {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 12000;
            align-items: center;
            justify-content: center;
            background: rgba(255, 250, 245, .78);
            backdrop-filter: blur(3px);
        }

        .loading-box {
            min-width: 190px;
            padding: 18px 22px;
            color: #6f2f10;
            font-size: 14px;
            font-weight: 900;
            text-align: center;
            border: 1px solid #ead5c3;
            border-radius: 16px;
            background: #fffaf5;
            box-shadow: var(--shadow);
        }

        .loading-box i {
            margin-right: 8px;
            color: var(--coklat);
        }

        .swal2-container {
            z-index: 13000 !important;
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

        @media (max-width: 1100px) {
            .filter-grid {
                grid-template-columns: repeat(3, minmax(160px, 1fr));
            }
        }

        @media (max-width: 700px) {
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

            .container {
                padding: 16px 12px 30px;
            }

            .filter-grid,
            .modal-grid {
                grid-template-columns: 1fr;
            }

            .modal-grid .full {
                grid-column: auto;
            }

            .toolbar,
            .toolbar-left,
            .toolbar-right {
                align-items: stretch;
                flex-direction: column;
            }

            .btn {
                width: 100%;
            }

            .table-title {
                align-items: flex-start;
                flex-direction: column;
            }

            .modal {
                padding: 8px;
                align-items: flex-end;
            }

            .modal-box {
                width: 100%;
                max-height: 94vh;
                border-radius: 18px 18px 0 0;
            }

            .modal-actions {
                flex-direction: column-reverse;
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
            <h1>Permohonan Cuti, Izin, dan Sakit</h1>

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

    <div id="loadingOverlay">
        <div class="loading-box">
            <i class="fa-solid fa-spinner fa-spin"></i> Memuat data...
        </div>
    </div>

    <main class="container">
        <!-- FILTER -->
        <section class="panel filter-box">
            <div class="filter-grid">
                <div class="form-group">
                    <label for="tgl_awal"><i class="fa-regular fa-calendar"></i> Dari Tanggal</label>
                    <input type="date" id="tgl_awal">
                </div>

                <div class="form-group">
                    <label for="tgl_akhir"><i class="fa-regular fa-calendar-check"></i> Sampai Tanggal</label>
                    <input type="date" id="tgl_akhir">
                </div>

                <div class="form-group">
                    <label for="pegawai"><i class="fa-solid fa-user"></i> Pegawai</label>
                    <select id="pegawai"></select>
                </div>

                <div class="form-group">
                    <label for="divisi"><i class="fa-solid fa-building"></i> Divisi</label>
                    <select id="divisi"></select>
                </div>

                <div class="form-group">
                    <label for="tipe_cuti"><i class="fa-solid fa-calendar-minus"></i> Tipe Cuti</label>
                    <select id="tipe_cuti">
                        <option value="">-- Semua Tipe --</option>
                        <option value="Tahunan">Tahunan</option>
                        <option value="Melahirkan">Melahirkan</option>
                        <option value="Sakit">Sakit</option>
                        <option value="Izin">Izin</option>
                        <option value="Haji">Haji</option>
                        <option value="Umroh">Umroh</option>
                        <option value="Dinas Luar">Dinas Luar</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="status"><i class="fa-solid fa-circle-check"></i> Status Pengajuan</label>
                    <select id="status">
                        <option value="">-- Semua Status --</option>
                        <option value="Menunggu" selected>Menunggu</option>
                        <option value="Disetujui">Disetujui</option>
                        <option value="Ditolak">Ditolak</option>
                    </select>
                </div>
            </div>

            <div class="toolbar">
                <div class="toolbar-left">
                    <button type="button" id="btnCari" class="btn btn-primary">
                        <i class="fa-solid fa-magnifying-glass"></i> Cari
                    </button>

                    <button type="button" id="btnReset" class="btn btn-light">
                        <i class="fa-solid fa-rotate-left"></i> Reset
                    </button>
                </div>

                <div class="toolbar-right">
                    <button type="button" id="btnExportExcel" class="btn btn-excel">
                        <i class="fa-solid fa-file-excel"></i> Export Excel
                    </button>

                    <button type="button" id="btnTambah" class="btn btn-primary">
                        <i class="fa-solid fa-plus"></i> Tambah Pengajuan
                    </button>
                </div>
            </div>
        </section>

        <!-- TABLE -->
        <section class="panel table-card">
            <div class="table-title">
                <h3><i class="fa-solid fa-list-check"></i> Daftar Permohonan Cuti</h3>
                <!-- <span class="hint">
                    <i class="fa-solid fa-circle-info"></i>
                    Filter tanggal mengikuti tanggal pengajuan
                </span> -->
            </div>

            <div id="tableArea"></div>
        </section>
    </main>

    <!-- MODAL TAMBAH -->
    <div class="modal" id="modalTambah" onclick="handleModalOverlay(event, 'modalTambah')">
        <div class="modal-box" onclick="event.stopPropagation()">
            <div class="modal-header">
                <h3><i class="fa-solid fa-calendar-plus"></i> Tambah Pengajuan Cuti</h3>
                <button type="button" class="modal-close" onclick="closeTambahModal()">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="modal-grid">
                    <div class="form-group full">
                        <label for="m_pegawai"><i class="fa-solid fa-user"></i> Pegawai</label>
                        <select id="m_pegawai"></select>
                    </div>

                    <div class="form-group">
                        <label for="m_tipe"><i class="fa-solid fa-calendar-minus"></i> Tipe Cuti</label>
                        <select id="m_tipe">
                            <option value="">-- Pilih Tipe --</option>
                            <option value="Tahunan">Tahunan</option>
                            <option value="Melahirkan">Melahirkan</option>
                            <option value="Sakit">Sakit</option>
                            <option value="Izin">Izin</option>
                            <option value="Haji">Haji</option>
                            <option value="Umroh">Umroh</option>
                            <option value="Dinas Luar">Dinas Luar</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="m_tgl_mulai"><i class="fa-regular fa-calendar"></i> Tanggal Mulai</label>
                        <input type="date" id="m_tgl_mulai">
                    </div>

                    <div class="form-group">
                        <label for="m_tgl_selesai"><i class="fa-regular fa-calendar-check"></i> Tanggal Selesai</label>
                        <input type="date" id="m_tgl_selesai">
                    </div>

                    <div class="form-group full">
                        <label for="m_alasan"><i class="fa-solid fa-align-left"></i> Alasan</label>
                        <textarea id="m_alasan" placeholder="Tuliskan alasan pengajuan..."></textarea>
                    </div>
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeTambahModal()">
                        <i class="fa-solid fa-xmark"></i> Batal
                    </button>

                    <button type="button" class="btn btn-primary" onclick="simpanCuti()">
                        <i class="fa-solid fa-floppy-disk"></i> Simpan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL EDIT -->
    <div class="modal" id="modalEditCuti" onclick="handleModalOverlay(event, 'modalEditCuti')">
        <div class="modal-box" onclick="event.stopPropagation()">
            <div class="modal-header">
                <h3><i class="fa-solid fa-pen-to-square"></i> Edit Pengajuan Cuti</h3>
                <button type="button" class="modal-close" onclick="closeEditModal()">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="e_pegawai_id">
                <input type="hidden" id="e_id">

                <div class="modal-grid">
                    <div class="form-group full">
                        <label for="e_nama_pegawai"><i class="fa-solid fa-user"></i> Pegawai</label>
                        <input type="text" id="e_nama_pegawai" class="readonly-input" readonly>
                    </div>

                    <div class="form-group">
                        <label for="e_tgl_mulai"><i class="fa-regular fa-calendar"></i> Tanggal Mulai</label>
                        <input type="date" id="e_tgl_mulai">
                    </div>

                    <div class="form-group">
                        <label for="e_tgl_selesai"><i class="fa-regular fa-calendar-check"></i> Tanggal Selesai</label>
                        <input type="date" id="e_tgl_selesai">
                    </div>

                    <div class="form-group">
                        <label for="e_tipe_cuti"><i class="fa-solid fa-calendar-minus"></i> Tipe Cuti</label>
                        <select id="e_tipe_cuti">
                            <option value="Tahunan">Tahunan</option>
                            <option value="Melahirkan">Melahirkan</option>
                            <option value="Sakit">Sakit</option>
                            <option value="Izin">Izin</option>
                            <option value="Haji">Haji</option>
                            <option value="Umroh">Umroh</option>
                            <option value="Dinas Luar">Dinas Luar</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="e_status"><i class="fa-solid fa-circle-check"></i> Status</label>
                        <select id="e_status">
                            <option value="Menunggu">Menunggu</option>
                            <option value="Disetujui">Disetujui</option>
                            <option value="Ditolak">Ditolak</option>
                        </select>
                    </div>

                    <div class="form-group full">
                        <label for="e_alasan"><i class="fa-solid fa-align-left"></i> Alasan</label>
                        <textarea id="e_alasan" placeholder="Alasan cuti..."></textarea>
                    </div>

                    <div id="alasanDitolakGroup" class="form-group full" style="display:none;">
                        <label for="e_alasan_ditolak">
                            <i class="fa-solid fa-circle-xmark"></i> Alasan Penolakan
                        </label>
                        <textarea id="e_alasan_ditolak" placeholder="Masukkan alasan penolakan..."></textarea>
                    </div>
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeEditModal()">
                        <i class="fa-solid fa-xmark"></i> Batal
                    </button>

                    <button type="button" id="btnUpdateCuti" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function showLoading() {
            $('#loadingOverlay').css('display', 'flex').hide().fadeIn(120);
        }

        function hideLoading() {
            $('#loadingOverlay').fadeOut(120);
        }

        function openModal(id) {
            $('#' + id).css('display', 'flex').hide().fadeIn(180);
            document.body.style.overflow = 'hidden';
        }

        function closeModal(id) {
            $('#' + id).fadeOut(180);
            document.body.style.overflow = '';
        }

        function handleModalOverlay(event, id) {
            if (event.target && event.target.id === id) {
                closeModal(id);
            }
        }

        function closeTambahModal() {
            closeModal('modalTambah');

            if ($('#m_pegawai').hasClass('select2-hidden-accessible')) {
                $('#m_pegawai').select2('destroy');
            }
        }

        function closeEditModal() {
            closeModal('modalEditCuti');
        }

        function loadData(page) {
            page = page || 1;
            showLoading();

            $.get('<?= base_url("admin/cuti/search") ?>', {
                tgl_awal: $('#tgl_awal').val(),
                tgl_akhir: $('#tgl_akhir').val(),
                divisi: $('#divisi').val(),
                pegawai: $('#pegawai').val(),
                status: $('#status').val(),
                tipe_cuti: $('#tipe_cuti').val(),
                page: page
            }, function(res) {
                $('#tableArea').html(res);
            }).fail(function() {
                Swal.fire('Gagal', 'Data permohonan cuti tidak dapat dimuat.', 'error');
            }).always(function() {
                hideLoading();
            });
        }

        function initPegawaiSelect(selector, dropdownParent) {
            if ($(selector).hasClass('select2-hidden-accessible')) {
                $(selector).select2('destroy');
            }

            $(selector).select2({
                placeholder: '-- Pilih Pegawai --',
                allowClear: true,
                minimumInputLength: 0,
                dropdownParent: dropdownParent || $(document.body),
                ajax: {
                    url: '<?= base_url("admin/cuti/search_pegawai") ?>',
                    dataType: 'json',
                    delay: 250,
                    data: function(params) {
                        return {
                            q: params.term || '',
                            page: params.page || 1
                        };
                    },
                    processResults: function(data) {
                        return {
                            results: data.results,
                            pagination: data.pagination
                        };
                    }
                }
            });
        }

        function simpanCuti() {
            var data = {
                pegawai: $('#m_pegawai').val(),
                tipe: $('#m_tipe').val(),
                tgl_mulai: $('#m_tgl_mulai').val(),
                tgl_selesai: $('#m_tgl_selesai').val(),
                alasan: $('#m_alasan').val().trim()
            };

            if (!data.pegawai || !data.tipe || !data.tgl_mulai || !data.tgl_selesai || !data.alasan) {
                Swal.fire('Data belum lengkap', 'Semua field wajib diisi.', 'warning');
                return;
            }

            if (data.tgl_selesai < data.tgl_mulai) {
                Swal.fire('Tanggal tidak sesuai', 'Tanggal selesai harus sama atau setelah tanggal mulai.', 'warning');
                return;
            }

            showLoading();

            <?php if (isset($this->security)): ?>
            data[<?= json_encode($this->security->get_csrf_token_name()) ?>] = <?= json_encode($this->security->get_csrf_hash()) ?>;
            <?php endif; ?>

            $.post('<?= base_url("admin/cuti/store") ?>', data, function(res) {
                if (!res.status) {
                    Swal.fire('Gagal', res.msg || 'Pengajuan cuti gagal disimpan.', 'error');
                    return;
                }

                closeTambahModal();

                $('#m_tipe').val('');
                $('#m_tgl_mulai').val('');
                $('#m_tgl_selesai').val('');
                $('#m_alasan').val('');

                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: 'Pengajuan cuti berhasil disimpan.',
                    timer: 1800,
                    showConfirmButton: false
                });

                loadData();
            }, 'json').fail(function() {
                Swal.fire('Gagal', 'Terjadi kesalahan saat menyimpan data.', 'error');
            }).always(function() {
                hideLoading();
            });
        }

        function toggleAlasanDitolak(status, alasan) {
            alasan = alasan || '';

            if (status === 'Ditolak') {
                $('#alasanDitolakGroup').show();
                $('#e_alasan_ditolak').val(alasan);
            } else {
                $('#alasanDitolakGroup').hide();
                $('#e_alasan_ditolak').val('');
            }
        }

        $(document).on('click', '.btn-edit-cuti', function() {
            var button = $(this);

            $('#e_id').val(button.data('id'));
            $('#e_pegawai_id').val(button.data('pegawai-id'));
            $('#e_nama_pegawai').val(button.data('nama'));
            $('#e_tgl_mulai').val(button.data('tgl-mulai'));
            $('#e_tgl_selesai').val(button.data('tgl-selesai'));
            $('#e_tipe_cuti').val(button.data('tipe'));
            $('#e_alasan').val(button.data('alasan'));
            $('#e_status').val(button.data('status'));

            toggleAlasanDitolak(button.data('status'), button.data('alasan-ditolak'));
            openModal('modalEditCuti');
        });

        $(document).on('click', '.page-btn', function() {
            loadData($(this).data('page'));
        });

        $('#e_status').on('change', function() {
            toggleAlasanDitolak($(this).val());
        });

        $('#btnUpdateCuti').on('click', function() {
            var data = {
                id: $('#e_id').val(),
                tipe: $('#e_tipe_cuti').val(),
                tgl_mulai: $('#e_tgl_mulai').val(),
                tgl_selesai: $('#e_tgl_selesai').val(),
                alasan: $('#e_alasan').val().trim(),
                status: $('#e_status').val(),
                alasan_ditolak: $('#e_alasan_ditolak').val().trim()
            };

            if (!data.id || !data.tgl_mulai || !data.tgl_selesai || !data.tipe || !data.alasan || !data.status) {
                Swal.fire('Data belum lengkap', 'Semua field wajib diisi.', 'warning');
                return;
            }

            if (data.tgl_selesai < data.tgl_mulai) {
                Swal.fire('Tanggal tidak sesuai', 'Tanggal selesai harus sama atau setelah tanggal mulai.', 'warning');
                return;
            }

            if (data.status === 'Ditolak' && !data.alasan_ditolak) {
                Swal.fire('Alasan dibutuhkan', 'Alasan penolakan wajib diisi.', 'warning');
                return;
            }

            showLoading();

            <?php if (isset($this->security)): ?>
            data[<?= json_encode($this->security->get_csrf_token_name()) ?>] = <?= json_encode($this->security->get_csrf_hash()) ?>;
            <?php endif; ?>

            $.post('<?= base_url("admin/cuti/update") ?>', data, function(res) {
                if (!res.status) {
                    Swal.fire('Gagal', res.msg || 'Data cuti gagal diperbarui.', 'error');
                    return;
                }

                closeEditModal();
                loadData();

                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: 'Data cuti berhasil diperbarui.',
                    timer: 1800,
                    showConfirmButton: false
                });
            }, 'json').fail(function() {
                Swal.fire('Gagal', 'Terjadi kesalahan saat memperbarui data.', 'error');
            }).always(function() {
                hideLoading();
            });
        });

        $('#btnCari').on('click', function() {
            loadData();
        });

        $('#btnReset').on('click', function() {
            $('#tgl_awal').val('');
            $('#tgl_akhir').val('');
            $('#divisi').val(null).trigger('change');
            $('#pegawai').val(null).trigger('change');
            $('#tipe_cuti').val('');
            $('#status').val('Menunggu');
            loadData();
        });

        $('#btnExportExcel').on('click', function() {
            var query = $.param({
                tgl_awal: $('#tgl_awal').val(),
                tgl_akhir: $('#tgl_akhir').val(),
                divisi: $('#divisi').val(),
                pegawai: $('#pegawai').val(),
                status: $('#status').val(),
                tipe_cuti: $('#tipe_cuti').val()
            });

            window.location.href =
                '<?= base_url("admin/cuti/export_excel") ?>?' + query;
        });

        $('#btnTambah').on('click', function() {
            openModal('modalTambah');
            initPegawaiSelect('#m_pegawai', $('#modalTambah'));
            $('#m_pegawai').val(null).trigger('change');
        });

        $(document).ready(function() {
            $('#divisi').select2({
                placeholder: '-- Semua Divisi --',
                allowClear: true,
                ajax: {
                    url: '<?= base_url("admin/cuti/search_divisi") ?>',
                    dataType: 'json',
                    delay: 250,
                    processResults: function(data) {
                        return {
                            results: data
                        };
                    }
                }
            });

            initPegawaiSelect('#pegawai');

            $('#tipe_cuti, #status').select2({
                width: '100%',
                minimumResultsForSearch: Infinity
            });

            loadData();
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeTambahModal();
                closeEditModal();
            }
        });
    </script>
</body>

</html>