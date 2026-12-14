<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Manajemen Device Karyawan</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">

    <!-- SELECT2 -->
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
            --danger: #b42318;
            --danger-bg: #fff0ed;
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

        .container {
            padding: 22px 20px 36px;
            max-width: 1200px;
            margin: auto;
        }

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
            grid-template-columns: repeat(4, minmax(185px, 1fr));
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

        .filter-row label::before {
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            color: var(--coklat);
            margin-right: 6px;
        }

        .filter-row>div:nth-child(1) label::before {
            content: "\f1ad";
        }

        .filter-row>div:nth-child(2) label::before {
            content: "\f007";
        }

        .filter-row>div:nth-child(3) label::before {
            content: "\f3cd";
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
        .btn-back {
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
            margin-left: 0;
        }

        .filter-btn button:first-child {
            background: linear-gradient(135deg, #7b3515, #9b4b21);
            color: white;
            box-shadow: 0 8px 18px rgba(138, 63, 27, .22);
        }

        .filter-btn button:first-child:hover {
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
            content: "\f233  Daftar Device Pegawai";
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
        }

        #deviceContainer {
            min-height: 220px;
        }

        table {
            width: 100%;
            min-width: 980px;
            border-collapse: separate;
            border-spacing: 0;
            box-shadow: none;
            border-radius: 0;
            overflow: hidden;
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
            border: 0;
            border-bottom: 1px solid #efdfd0;
            vertical-align: middle;
            text-align: left;
        }

        th {
            font-size: 12px;
            letter-spacing: .1px;
            font-weight: 900;
            color: #fff;
        }

        th:first-child,
        td:first-child {
            text-align: center;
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
            background: transparent;
        }

        td code {
            display: inline-block;
            max-width: 420px;
            padding: 6px 9px;
            border-radius: 999px;
            background: #fff6ec;
            color: #5a2d12;
            border: 1px solid #e7cbb5;
            font-family: Consolas, "Courier New", monospace;
            font-size: 11.5px;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: middle;
        }

        td:nth-child(5) code {
            max-width: 520px;
            border-radius: 11px;
        }

        .btn-reset {
            background: var(--danger-bg);
            color: var(--danger);
            border: 1px solid #ffc8bd;
            padding: 7px 11px;
            border-radius: 999px;
            text-decoration: none;
            font-size: 12px;
            font-weight: 900;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: .18s ease;
        }

        .btn-reset::before {
            content: "\f2f1";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
        }

        .btn-reset:hover {
            background: #ffe4df;
            transform: translateY(-1px);
        }

        tbody td[colspan] {
            padding: 28px !important;
            text-align: center;
            color: var(--muted);
            font-weight: 800;
        }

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
            animation: deviceSpin 1s linear infinite;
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
            text-shadow: 0 2px 8px rgba(0, 0, 0, .25);
        }

        @keyframes deviceSpin {
            to {
                transform: rotate(360deg);
            }
        }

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

        .pagination {
            margin: 18px 0 20px;
            text-align: center;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            padding: 0 14px;
        }

        .pagination a,
        .pagination .page-gap {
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

        .pagination a.disabled {
            pointer-events: none;
            opacity: .45;
        }

        .pagination .page-gap {
            color: #9a7a67;
            background: #f7eadf;
            border-color: #ead5c3;
        }

        @media (max-width: 1100px) {
            .filter-row {
                grid-template-columns: repeat(2, minmax(180px, 1fr));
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

            .filter-btn button,
            .btn-back {
                width: 100%;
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

            th,
            td {
                padding: 11px 12px;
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
            <h1>Manajemen Device Pegawai</h1>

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

    <div id="loadingOverlay">🔄 Memuat data...</div>

    <!-- CONTAINER -->
    <div class="container">

        <!-- FILTER -->
        <div class="filter-box">
            <div class="filter-row">

                <div>
                    <label>Pegawai</label>
                    <select id="selectKaryawan" style="width:250px"></select>
                </div>

                <div>
                    <label>Divisi</label>
                    <select id="selectDivisi" style="width:250px"></select>
                </div>

                <div>
                    <label>Status Device</label>
                    <select id="selectStatus" style="width:250px">
                        <option value="">Semua</option>
                        <option value="registered">Sudah Terdaftar</option>
                        <option value="unregistered">Belum Terdaftar</option>
                    </select>
                </div>

                <div class="filter-btn">
                    <button type="button" id="btnFilter"><i class="fa-solid fa-magnifying-glass"></i> Tampilkan</button>
                </div>

            </div>
        </div>

        <!-- TABLE -->
        <div class="table-wrapper" id="deviceContainer"></div>

    </div>

    <script>
        $(document).ready(function() {

            // ================= SELECT2 DIVISI =================
            $('#selectDivisi').select2({
                placeholder: 'Pilih divisi...',
                allowClear: true,
                ajax: {
                    url: '<?= base_url("index.php/admin/device/search_divisi") ?>',
                    dataType: 'json',
                    delay: 250,
                    data: params => ({
                        q: params.term
                    }),
                    processResults: data => ({
                        results: data.results
                    })
                }
            });

            // ================= SELECT2 KARYAWAN =================
            $('#selectKaryawan').select2({
                placeholder: 'Cari karyawan...',
                allowClear: true,
                minimumInputLength: 1,
                ajax: {
                    url: '<?= base_url("index.php/admin/device/search_karyawan") ?>',
                    dataType: 'json',
                    delay: 250,
                    data: params => ({
                        q: params.term
                    }),
                    processResults: data => ({
                        results: data.results
                    })
                }
            });

            // ================= LOAD DATA =================
            function loadData(page = 1) {
                $('#loadingOverlay').show();

                $.get('<?= base_url("index.php/admin/device/filter") ?>', {
                    divisi: $('#selectDivisi').val(),
                    karyawan: $('#selectKaryawan').val(),
                    status: $('#selectStatus').val(),
                    page: page
                }, function(res) {
                    $('#deviceContainer').html(res);
                }).always(() => $('#loadingOverlay').hide());
            }

            // ================= FILTER =================
            $('#btnFilter').on('click', function() {
                loadData(1);
            });

            // ================= PAGINATION =================
            $(document).on('click', '.page-link', function(e) {
                e.preventDefault();

                if ($(this).hasClass('disabled') || $(this).hasClass('active')) {
                    return;
                }

                loadData($(this).data('page'));
            });

            // FIRST LOAD
            loadData(1);
        });
    </script>

</body>

</html>