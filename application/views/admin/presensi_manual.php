<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Presensi Manual</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">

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
            margin: 0;
            font-family: Arial, sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at top right, rgba(184, 115, 69, .22), transparent 360px),
                linear-gradient(180deg, #f7efe6 0%, #fffaf5 48%, #f5eadf 100%);
            min-height: 100vh;
        }

        /* ================= HEADER ================= */
        .header {
            position: relative;
            overflow: hidden;
            background: linear-gradient(135deg, #5f260d 0%, #8a3f1b 52%, #9b542d 100%);
            color: white;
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
            content: "\f017";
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
            color: #fff4ea !important;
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
            padding: 22px 20px 36px;
            max-width: 1180px;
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
            grid-template-columns: repeat(5, minmax(155px, 1fr));
            gap: 14px;
            align-items: end;
        }

        .filter-row > div {
            min-width: 0;
        }

        label {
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
        .filter-row > div:nth-child(2) label::before { content: "\f274"; }
        .filter-row > div:nth-child(3) label::before { content: "\f1ad"; }
        .filter-row > div:nth-child(4) label::before { content: "\f007"; }

        input,
        select,
        textarea {
            width: 100%;
            min-width: 0;
            padding: 8px 12px;
            border-radius: 11px;
            border: 1px solid #dfc6b1;
            font-size: 13px;
            background: #fffdfb;
            color: var(--text);
            transition: .18s ease;
        }

        input,
        select {
            height: 39px;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color: var(--coklat);
            box-shadow: 0 0 0 4px rgba(138, 63, 27, .11);
            outline: none;
        }

        textarea {
            min-height: 74px;
            resize: vertical;
        }

        .filter-btn {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: end;
        }

        .filter-btn button,
        .btn-back,
        .btn-back-link,
        .btn-save,
        .btn-close {
            min-height: 39px;
            padding: 10px 14px;
            border-radius: 11px !important;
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

        #btnCari,
        #btnTambah,
        .btn-save {
            background: linear-gradient(135deg, #7b3515, #9b4b21) !important;
            color: white !important;
            box-shadow: 0 8px 18px rgba(138, 63, 27, .22);
        }

        #btnCari:hover,
        #btnTambah:hover,
        .btn-save:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 23px rgba(138, 63, 27, .28);
        }

        .btn-back,
        .btn-back-link,
        .btn-close {
            background: #f5e8db !important;
            color: #6f2f10 !important;
            border-color: #ead0bd !important;
        }

        .btn-back:hover,
        .btn-back-link:hover,
        .btn-close:hover {
            background: #ead8c6 !important;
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
            color: #4b240f;
            font-weight: 900;
        }

        .table-title span {
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }

        .table-title i {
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

        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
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

        tbody td[colspan] {
            padding: 28px !important;
            text-align: center;
            color: var(--muted);
            font-weight: 800;
        }

        .manual-name {
            font-weight: 900;
            color: #32180c;
        }

        .manual-date,
        .manual-time,
        .manual-note {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 24px;
            padding: 5px 9px;
            border-radius: 999px;
            border: 1px solid #e7cbb5;
            background: #fff6ec;
            color: #4b240f;
            font-weight: 800;
            font-size: 12px;
        }

        .manual-note {
            border-radius: 11px;
            max-width: 260px;
            white-space: normal;
            line-height: 1.35;
        }

        .btn-edit {
            background: #fff7e6 !important;
            color: #8a3f1b !important;
            border: 1px solid #f3c98b !important;
            padding: 7px 11px !important;
            border-radius: 999px !important;
            text-decoration: none;
            font-size: 12px !important;
            font-weight: 900 !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            gap: 6px;
            transition: .18s ease;
            min-width: 84px;
            cursor: pointer;
        }

        .btn-edit:hover {
            background: #ffefd0 !important;
            transform: translateY(-1px);
        }

        .btn-edit::before {
            content: "\f304";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
        }

        /* ================= PAGINATION ================= */
        .manual-pagination {
            margin: 18px 0 20px;
            text-align: center;
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            padding: 0 14px;
        }

        .manual-pagination .page-btn,
        .manual-pagination span {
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
            cursor: pointer;
        }

        .manual-pagination .page-btn.active {
            background: #8a3f1b !important;
            color: white !important;
            border-color: #8a3f1b !important;
        }

        .manual-pagination .page-btn:hover:not(:disabled) {
            background: #f2dfcc;
        }

        .manual-pagination .page-btn:disabled {
            opacity: .45;
            cursor: not-allowed;
        }

        .manual-pagination span {
            color: #9a7a67;
            background: #f7eadf;
            border-color: #ead5c3;
        }

        /* Fallback untuk class pagination lama */
        .page-btn {
            font-family: inherit;
        }

        /* ================= MODAL ================= */
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(24, 12, 7, .55);
            z-index: 9999;
            overflow-y: auto;
            padding: 24px 18px;
        }

        .modal-box {
            background: #fffaf5;
            width: 100%;
            max-width: 470px;
            margin: auto;
            padding: 0;
            border-radius: 18px;
            box-shadow: 0 28px 80px rgba(24, 12, 7, .35);
            border: 1px solid #ead5c3;
            font-family: Arial, sans-serif;
            overflow: hidden;
        }

        .modal-box h4 {
            margin: 0 0 15px;
            padding: 15px 18px;
            background: linear-gradient(135deg, #6f2f10, #8a3f1b);
            color: #fff;
            font-size: 16px;
            font-weight: 900;
        }

        .modal-box > label,
        .modal-box > input,
        .modal-box > select,
        .modal-box > textarea,
        .modal-actions {
            margin-left: 18px;
            margin-right: 18px;
        }

        .modal-box .select2-container {
            margin-left: 18px;
            margin-right: 18px;
            width: calc(100% - 36px) !important;
        }

        .modal-box label {
            display: block;
            margin-bottom: 6px;
            font-weight: 900;
            font-size: 12.5px;
            color: #4b240f;
        }

        .modal-box input,
        .modal-box select,
        .modal-box textarea {
            width: calc(100% - 36px);
            margin-bottom: 12px;
            box-sizing: border-box;
        }

        .modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 14px;
            margin-bottom: 18px;
            flex-wrap: wrap;
        }

        #modal {
            z-index: 9999;
            position: fixed;
        }

        .swal2-container {
            z-index: 11000 !important;
        }

        /* ================= LOADING ================= */
        #loadingOverlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(35, 20, 12, .38) !important;
            backdrop-filter: blur(3px);
            z-index: 9999;
            text-align: center;
            padding-top: 0 !important;
            font-size: 0 !important;
            color: transparent !important;
        }

        #loadingOverlay::before {
            content: "\f110";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            animation: manualSpin 1s linear infinite;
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

        @keyframes manualSpin {
            to { transform: rotate(360deg); }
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

        @media (max-width: 1100px) {
            .filter-row {
                grid-template-columns: repeat(2, minmax(180px, 1fr));
            }

            .filter-btn {
                grid-column: 1 / -1;
            }
        }

        @media (max-width: 768px) {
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
            .btn-back {
                width: 100%;
            }

            .table-title {
                font-size: 14px;
            }

            th,
            td {
                padding: 11px 12px;
                font-size: 12px;
            }
        }

        @media (max-width: 640px) {
            .modal {
                padding: 0;
            }

            .modal-box {
                min-height: 100%;
                max-width: none;
                border-radius: 0;
            }
        }
    </style>
</head>

<body>

    <!-- HEADER -->
    <div class="header">
        <h2>Presensi Manual</h2>
        <div class="nav">
            <i class="fa-solid fa-user-shield"></i> Admin: <b><?= htmlspecialchars($this->session->userdata('admin_name')) ?></b> |
            <a href="<?= base_url('index.php/admin/dashboard') ?>" style="color: white;"><i class="fa-solid fa-chart-line"></i> Dashboard</a>|
            <a href="<?= base_url('index.php/admin/login/logout') ?>" style="color: white;"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
        </div>
    </div>
    <!-- LOADING OVERLAY -->
    <div id="loadingOverlay" style="
            display:none;
            position:fixed;
            top:0;
            left:0;
            width:100%;
            height:100%;
            background:rgba(255,255,255,0.7);
            z-index:9999;
            text-align:center;
            padding-top:200px;
            font-size:24px;
            color:#8a3301;
            font-weight:bold;
        ">
        Memuat data...
    </div>

    <div class="container">

        <!-- FILTER -->
        <div class="filter-box">
            <div class="filter-row">
                <div>
                    <label>Dari Tanggal</label>
                    <input type="date" id="tgl_awal">
                </div>

                <div>
                    <label>Sampai Tanggal</label>
                    <input type="date" id="tgl_akhir">
                </div>

                <div>
                    <label>Divisi</label>
                    <select id="divisi" style="width:200px"></select>
                </div>

                <div>
                    <label>Pegawai</label>
                    <select id="pegawai" style="width:200px"></select>
                </div>

                <div class="filter-btn">
                    <button id="btnCari"><i class="fa-solid fa-magnifying-glass"></i> Tampilkan</button>
                    <button id="btnTambah"><i class="fa-solid fa-plus"></i> Tambah</button>
                    <button type="button" onclick="window.location.href='<?= base_url("index.php/admin/dashboard") ?>'" class="btn-back">
                        <i class="fa-solid fa-arrow-left"></i> Kembali
                    </button>
                </div>
            </div>
        </div>

        <!-- TABLE -->
        <div class="table-card">
            <div class="table-title">
                <span><i class="fa-solid fa-list-check"></i> Data Presensi Manual</span>
            </div>
            <div id="tableArea"></div>
        </div>

    </div>

    <!-- MODAL -->
    <div class="modal" id="modal">
        <div class="modal-box">
            <h4><i class="fa-solid fa-plus"></i> Tambah Presensi Manual</h4>

            <label for="m_pegawai">Pegawai</label>
            <select id="m_pegawai"></select>

            <label for="m_tgl">Tanggal</label>
            <input type="date" id="m_tgl" placeholder="dd/mm/yyyy">

            <label for="m_jam_masuk">Jam Masuk</label>
            <input type="time" id="m_jam_masuk">

            <label for="m_jam_pulang">Jam Pulang</label>
            <input type="time" id="m_jam_pulang">

            <label for="m_ket">Keterangan</label>
            <textarea id="m_ket" placeholder="Keterangan tambahan..."></textarea>

            <div class="modal-actions">
                <!-- <button class="btn-close" onclick="$('#modal').hide()">Batal</button> -->
                <button class="btn-close btn-close-add" onclick="$('#modal').hide()">Batal</button>
                <button class="btn-save" onclick="simpan()">Simpan</button>
            </div>
        </div>
    </div>

    <!-- MODAL EDIT -->
    <div class="modal" id="modalEdit" style="display:none;">
        <div class="modal-box">
            <h4 class="text-lg font-bold mb-2">Edit Presensi Manual</h4>

            <!-- Nama Pegawai (readonly) -->
            <label>Pegawai</label>
            <input type="text" id="e_nama_pegawai" class="w-full border px-2 py-1 mb-2" readonly>

            <!-- ID Pegawai (hidden) -->
            <input type="hidden" id="e_pegawai_id">

            <!-- Tanggal (readonly) -->
            <label>Tanggal</label>
            <input type="date" id="e_tgl" class="w-full border px-2 py-1 mb-2" readonly>

            <!-- Jam Masuk -->
            <label>Jam Masuk</label>
            <input type="time" id="e_jam_masuk" class="w-full border px-2 py-1 mb-2">

            <!-- Jam Pulang -->
            <label>Jam Pulang</label>
            <input type="time" id="e_jam_pulang" class="w-full border px-2 py-1 mb-2">

            <!-- Keterangan -->
            <label>Keterangan</label>
            <textarea id="e_ket" class="w-full border px-2 py-1 mb-2" placeholder="Keterangan..."></textarea>

            <!-- Actions -->
            <div class="modal-actions mt-2 flex justify-end space-x-2">
                <!-- <button class="btn-close px-3 py-1 bg-gray-400 hover:bg-gray-500 text-white rounded">Batal</button> -->
                <button class="btn-close btn-close-edit">Batal</button>
                <button id="btnUpdate" class="btn-save px-3 py-1 bg-blue-500 hover:bg-blue-600 text-white rounded">Simpan</button>
            </div>
        </div>
    </div>

    <script>
        function showLoading() {
            $('#loadingOverlay').fadeIn(150);
        }

        function hideLoading() {
            $('#loadingOverlay').fadeOut(150);
        }

        function loadData() {
            showLoading();

            $.get('<?= base_url("admin/presensi_manual/search") ?>', {
                tgl_awal: $('#tgl_awal').val(),
                tgl_akhir: $('#tgl_akhir').val(),
                divisi: $('#divisi').val(),
                pegawai: $('#pegawai').val()
            }, function(res) {
                $('#tableArea').html(res);
            }).always(function() {
                hideLoading();
            });
        }

        $('#btnCari').on('click', function(e) {
            e.preventDefault();
            loadData();
        });

        /* ========== SELECT2 DIVISI ========== */
        $('#divisi').select2({
            placeholder: '-- Semua Divisi --',
            allowClear: true,
            ajax: {
                url: '<?= base_url("admin/presensi_manual/search_divisi") ?>',
                dataType: 'json',
                delay: 250,
                processResults: function(data) {
                    return {
                        results: data
                    };
                }
            }
        });

        /* ========== SELECT2 PEGAWAI ========== */
        // INIT SELECT2 DI FILTER LUAR
        $('#pegawai').select2({
            placeholder: 'Pilih pegawai',
            allowClear: true,
            minimumInputLength: 0,
            ajax: {
                url: '<?= base_url("admin/presensi_manual/search_pegawai") ?>',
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

        // INIT SELECT2 DI MODAL TAMBAH
        // ================== MODAL TAMBAH ==================
        $('#btnTambah').on('click', function() {
            $('#modal').fadeIn(200);

            if ($('#m_pegawai').hasClass("select2-hidden-accessible")) {
                $('#m_pegawai').select2('destroy');
            }

            $('#m_pegawai').select2({
                placeholder: 'Pilih pegawai',
                allowClear: true,
                minimumInputLength: 0,
                dropdownParent: $('#modal'),
                ajax: {
                    url: '<?= base_url("admin/presensi_manual/search_pegawai") ?>',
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

            $('#m_pegawai').val(null).trigger('change');
        });

        // ================== TUTUP MODAL ==================
        $('.btn-close').on('click', function() {
            $('#modal').fadeOut(200);

            // Optional: destroy select2 agar tidak error saat modal dibuka lagi
            if ($('#m_pegawai').hasClass("select2-hidden-accessible")) {
                $('#m_pegawai').select2('destroy');
            }
        });
    </script>

    <script>
        function simpan() {
            let pegawai = $('#m_pegawai').val();
            let tanggal = $('#m_tgl').val();
            let jamMasuk = $('#m_jam_masuk').val();
            let jamPulang = $('#m_jam_pulang').val();
            let keterangan = $('#m_ket').val();

            // ===== VALIDASI FIELD KOSONG =====
            if (!pegawai) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Oops...',
                    text: 'Pegawai harus dipilih!'
                });
                return;
            }
            if (!tanggal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Oops...',
                    text: 'Tanggal harus diisi!'
                });
                return;
            }
            if (!jamMasuk) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Oops...',
                    text: 'Jam Masuk harus diisi!'
                });
                return;
            }

            // ===== VALIDASI JAM PULANG =====
            // if (jamPulang && jamPulang <= jamMasuk) {
            //     Swal.fire({
            //         icon: 'warning',
            //         title: 'Oops...',
            //         text: 'Jam Pulang harus lebih besar dari Jam Masuk!'
            //     });
            //     return;
            // }

            if (jamPulang) {
                let masuk = new Date(tanggal + ' ' + jamMasuk);
                let pulang = new Date(tanggal + ' ' + jamPulang);

                // jika jam pulang lebih kecil → anggap besok (shift malam)
                if (pulang <= masuk) {
                    pulang.setDate(pulang.getDate() + 1);
                }

                // validasi tambahan (opsional, biar tidak aneh)
                let selisihJam = (pulang - masuk) / (1000 * 60 * 60);

                if (selisihJam > 24) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Oops...',
                        text: 'Durasi kerja tidak masuk akal (>24 jam)!'
                    });
                    return;
                }
            }

            showLoading();

            // ===== VALIDASI DUPLIKAT PEGAWAI DI TANGGAL SAMA =====
            $.get('<?= base_url("admin/presensi_manual/check_duplicate") ?>', {
                pegawai: pegawai,
                tanggal: tanggal
            }, function(res) {
                hideLoading();

                if (res.exists) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Duplikasi!',
                        text: 'Pegawai ini sudah memiliki presensi di tanggal yang sama.'
                    });
                    return;
                }

                // ===== JIKA TIDAK DUPLIKAT, LANJUT SIMPAN =====
                showLoading();
                $.post('<?= base_url("admin/presensi_manual/store") ?>', {
                    <?php if (isset($this->security)): ?>
                    <?= json_encode($this->security->get_csrf_token_name()) ?>: <?= json_encode($this->security->get_csrf_hash()) ?>,
                    <?php endif; ?>
                    pegawai: pegawai,
                    tanggal: tanggal,
                    jam_masuk: jamMasuk,
                    jam_pulang: jamPulang,
                    keterangan: keterangan
                }, function(res) {
                    $('#modal').fadeOut(200);
                    loadData();

                    // ===== RESET FIELD MODAL =====
                    $('#m_pegawai').val(null).trigger('change');
                    $('#m_tgl').val('');
                    $('#m_jam_masuk').val('');
                    $('#m_jam_pulang').val('');
                    $('#m_ket').val('');

                    // ===== NOTIFIKASI SUKSES =====
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil!',
                        text: 'Data presensi berhasil disimpan!',
                        timer: 2000,
                        showConfirmButton: false
                    });
                }).fail(function() {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal!',
                        text: 'Terjadi kesalahan saat menyimpan data.'
                    });
                }).always(function() {
                    hideLoading();
                });
            }, 'json');
        }
    </script>
    <script>
        // Buka modal edit saat klik tombol edit
        $(document).on('click', '.btn-edit', function() {
            let pegawaiId = $(this).data('karyawan-id');
            let nama = $(this).data('nama');
            let tanggal = $(this).data('tanggal');
            let jamMasuk = $(this).data('jam-masuk');
            let jamPulang = $(this).data('jam-pulang');
            let keterangan = $(this).data('keterangan');

            $('#e_pegawai_id').val(pegawaiId); // hidden
            $('#e_nama_pegawai').val(nama); // readonly
            $('#e_tgl').val(tanggal);
            $('#e_jam_masuk').val(jamMasuk);
            $('#e_jam_pulang').val(jamPulang);
            $('#e_ket').val(keterangan);

            $('#modalEdit').fadeIn(200);
        });

        // Tutup modal
        $('.btn-close-edit').on('click', function() {
            $('#modalEdit').fadeOut(200);
        });

        // Update data
        $('#btnUpdate').on('click', function() {
            let karyawan = $('#e_pegawai_id').val(); // pakai ID
            let tanggal = $('#e_tgl').val();
            let jamMasuk = $('#e_jam_masuk').val();
            let jamPulang = $('#e_jam_pulang').val();
            let keterangan = $('#e_ket').val();

            if (!jamMasuk) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Oops...',
                    text: 'Jam Masuk harus diisi!'
                });
                return;
            }
            // if (jamPulang && jamPulang <= jamMasuk) {
            //     Swal.fire({
            //         icon: 'warning',
            //         title: 'Oops...',
            //         text: 'Jam Pulang harus lebih besar dari Jam Masuk!'
            //     });
            //     return;
            // }

            if (jamPulang) {
                let masuk = new Date(tanggal + ' ' + jamMasuk);
                let pulang = new Date(tanggal + ' ' + jamPulang);

                if (pulang <= masuk) {
                    pulang.setDate(pulang.getDate() + 1);
                }

                let selisihJam = (pulang - masuk) / (1000 * 60 * 60);

                if (selisihJam > 24) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Oops...',
                        text: 'Durasi kerja tidak masuk akal (>24 jam)!'
                    });
                    return;
                }
            }
            showLoading();
            $.post('<?= base_url("admin/presensi_manual/update") ?>', {
                <?php if (isset($this->security)): ?>
                <?= json_encode($this->security->get_csrf_token_name()) ?>: <?= json_encode($this->security->get_csrf_hash()) ?>,
                <?php endif; ?>
                karyawan_id: karyawan,
                tanggal: tanggal,
                jam_masuk: jamMasuk,
                jam_pulang: jamPulang,
                keterangan: keterangan
            }, function(res) {
                $('#modalEdit').fadeOut(200);
                loadData();
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil!',
                    text: 'Data presensi berhasil diupdate!',
                    timer: 2000,
                    showConfirmButton: false
                });
            }).fail(function() {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal!',
                    text: 'Terjadi kesalahan saat update.'
                });
            }).always(function() {
                hideLoading();
            });
        });
    </script>


</body>

</html>