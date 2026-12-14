<!DOCTYPE html>
<html>

<head>
    <title>Fake GPS Logs</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="<?= base_url('assets/vendor/select2/select2.min.css') ?>" rel="stylesheet" />
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">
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
            content: "\f3c5";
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
            padding: 22px 20px 36px;
            max-width: 1220px;
            margin: auto;
        }

        /* ================= FILTER ================= */
        .filter-box {
            background: rgba(255, 252, 248, .92);
            padding: 18px;
            border-radius: 18px;
            margin-bottom: 18px;
            border: 1px solid rgba(138, 63, 27, .15);
            box-shadow: var(--shadow);
            backdrop-filter: blur(10px);
        }

        .filter-form {
            margin: 0;
        }

        .filter-row {
            display: grid;
            grid-template-columns: repeat(5, minmax(150px, 1fr));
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

        .filter-row > div:nth-child(1) label::before { content: "\f1ad"; }
        .filter-row > div:nth-child(2) label::before { content: "\f007"; }
        .filter-row > div:nth-child(3) label::before { content: "\f3ed"; }
        .filter-row > div:nth-child(4) label::before { content: "\f0ae"; }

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
            margin-top: 0;
            flex-wrap: wrap;
        }

        .filter-btn button,
        .btn-back {
            min-height: 39px;
            padding: 10px 14px;
            border-radius: 11px !important;
            border: 1px solid transparent !important;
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

        #btnFilter {
            background: linear-gradient(135deg, #7b3515, #9b4b21) !important;
            color: white !important;
            box-shadow: 0 8px 18px rgba(138, 63, 27, .22);
        }

        #btnFilter:hover {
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

        /* ================= TABS ================= */
        .tabs {
            margin-top: 0;
        }

        .tab-header {
            display: flex;
            gap: 10px;
            margin-bottom: 16px;
            flex-wrap: wrap;
        }

        .tab-btn {
            min-height: 42px;
            padding: 10px 16px;
            border: 1px solid #ead0bd;
            background: rgba(255, 252, 248, .92);
            cursor: pointer;
            border-radius: 999px;
            font-weight: 900;
            color: #6f2f10;
            box-shadow: 0 8px 20px rgba(78, 38, 13, .08);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .tab-btn.active {
            background: linear-gradient(135deg, #7b3515, #9b4b21);
            color: white;
            border-color: #8a3f1b;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        /* ================= TABLE WRAPPER ================= */
        .table-wrapper {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            background: rgba(255, 252, 248, .94);
            padding: 0;
            border-radius: 18px;
            box-shadow: var(--shadow);
            border: 1px solid rgba(138, 63, 27, .14);
        }

        .table-wrapper h3 {
            margin: 0;
            min-height: 63px;
            padding: 0 18px;
            display: flex;
            align-items: center;
            color: #4b240f;
            border-bottom: 1px solid #ead5c3;
            font-size: 15px;
            font-weight: 900;
            background: rgba(255, 252, 248, .94);
        }

        .table-wrapper h3::before {
            content: "\f233";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            width: 31px;
            height: 31px;
            border-radius: 10px;
            background: #8a3f1b;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            margin-right: 10px;
        }

        #tab-blacklist .table-wrapper h3::before {
            content: "\f05e";
            background: #b42318;
        }

        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            min-width: 1120px;
            box-shadow: none;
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
            padding: 12px 13px;
            border: 0;
            border-bottom: 1px solid #efdfd0;
            font-size: 12.5px;
            text-align: left;
            vertical-align: middle;
            white-space: nowrap;
        }

        th {
            color: #fff;
            font-size: 12px;
            font-weight: 900;
            letter-spacing: .1px;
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

        td.name,
        .fake-name {
            text-align: left;
            font-weight: 900;
            color: #32180c;
        }

        th.name {
            background: #783515;
            color: white;
        }

        .fake-chip,
        .fake-code,
        .fake-provider,
        .fake-score,
        .fake-date,
        .fake-status {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 24px;
            padding: 5px 9px;
            border-radius: 999px;
            border: 1px solid #e7cbb5;
            background: #fff6ec;
            color: #4b240f;
            font-weight: 900;
            font-size: 12px;
            line-height: 1.25;
        }

        .fake-code {
            font-family: Consolas, "Courier New", monospace;
            max-width: 240px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .fake-provider {
            background: #e9f8ef;
            color: #0f7a3b;
            border-color: #bae8cb;
        }

        .fake-score {
            background: #fff7e6;
            color: #8a3f1b;
            border-color: #f3c98b;
        }

        .fake-score.score-danger {
            background: #fff0ed;
            color: #b42318;
            border-color: #ffc8bd;
        }

        .fake-reason {
            display: inline-block;
            max-width: 300px;
            white-space: normal;
            line-height: 1.35;
            padding: 6px 9px;
            border-radius: 11px;
            background: #fff6ec;
            color: #4b240f;
            border: 1px solid #e7cbb5;
            font-weight: 800;
        }

        .fake-coordinate {
            font-family: Consolas, "Courier New", monospace;
            color: #5a2d12;
            font-weight: 800;
        }

        .fake-status.active {
            background: #fff0ed;
            color: #b42318;
            border-color: #ffc8bd;
        }

        .btn-unblock {
            background: #e9f8ef;
            color: #0f7a3b;
            border: 1px solid #bae8cb;
            padding: 7px 11px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 900;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: .18s ease;
        }

        .btn-unblock::before {
            content: "\f09c";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
        }

        .btn-unblock:hover {
            background: #d8f5e3;
            transform: translateY(-1px);
        }

        .empty-box {
            background: rgba(255, 252, 248, .94);
            border: 1px solid rgba(138, 63, 27, .14);
            border-radius: 18px;
            box-shadow: var(--shadow);
            padding: 28px;
            text-align: center;
            color: var(--muted);
            font-weight: 900;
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

        /* ================= PAGINATION ================= */
        .pagination-container {
            text-align: center;
            margin: 18px 0 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            padding: 0 14px;
        }

        .pagination-container span,
        .pagination-container a {
            display: inline-flex;
            min-width: 34px;
            height: 34px;
            align-items: center;
            justify-content: center;
            margin: 0 !important;
            padding: 8px 12px !important;
            border-radius: 11px !important;
            text-decoration: none;
            color: #6f2f10;
            border: 1px solid #dcc5b3 !important;
            background: #fffaf5;
            font-weight: 900;
        }

        .pagination-container span.current {
            background: #8a3f1b !important;
            color: white !important;
            border-color: #8a3f1b !important;
        }

        .pagination-container a.prev,
        .pagination-container a.next {
            font-weight: 900;
        }

        .pagination-container a:hover {
            background: #f2dfcc;
        }

        .pagination-container span:not(.current) {
            color: #9a7a67;
            background: #f7eadf;
            border-color: #ead5c3 !important;
        }

        @media (max-width: 1100px) {
            .filter-row {
                grid-template-columns: repeat(2, minmax(180px, 1fr));
            }

            .filter-btn {
                grid-column: 1 / -1;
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
            .btn-back {
                width: 100%;
            }

            .tab-btn {
                width: 100%;
            }

            table {
                min-width: 1020px;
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
    <div class="header">
        <h2>Fake GPS Logs & Blacklist</h2>
        <div class="nav">
            <i class="fa-solid fa-user-shield"></i> Admin: <b><?= htmlspecialchars($this->session->userdata('admin_name')) ?></b> |
            <a href="<?= base_url('index.php/admin/dashboard') ?>"><i class="fa-solid fa-chart-line"></i> Dashboard</a> |
            <a href="<?= base_url('index.php/admin/login/logout') ?>"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
        </div>
    </div>

    <div class="container">
        <!-- ================= FILTER ================= -->
        <div class="filter-box">
            <form class="filter-form">
                <div class="filter-row">

                    <!-- Divisi -->
                    <div>
                        <label for="divisi_id">Divisi</label>
                        <select id="selectDivisi" style="width:220px">
                            <option value="">-- Semua Divisi --</option>
                        </select>
                    </div>

                    <!-- Karyawan -->
                    <div>
                        <label for="karyawan_id">Karyawan</label>
                        <select id="selectKaryawan" style="width:220px">
                            <option value="">-- Semua Karyawan --</option>
                        </select>
                    </div>

                    <!-- Provider -->
                    <div>
                        <label for="provider">Provider</label>
                        <select id="provider" style="width:150px">
                            <option value="">-- Semua Provider --</option>
                            <option value="gps">GPS</option>
                            <option value="network">Network</option>
                        </select>
                    </div>

                    <!-- Score -->
                    <div>
                        <label for="score">Score</label>
                        <select id="score" style="width:100px">
                            <option value="">-- Semua --</option>
                            <option value="1">1</option>
                            <option value="2">2</option>
                            <option value="3">3</option>
                            <option value="4">4</option>
                            <option value="5">5</option>
                        </select>
                    </div>

                    <div class="filter-btn">
                        <button type="button" id="btnFilter"><i class="fa-solid fa-magnifying-glass"></i> Filter</button>
                        <button type="button" class="btn-back" onclick="window.location.href='<?= base_url("index.php/admin/dashboard") ?>'"><i class="fa-solid fa-arrow-left"></i> Kembali</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- ================= TABS ================= -->
        <div class="tabs">

            <div class="tab-header">
                <button class="tab-btn active" data-tab="logs"><i class="fa-solid fa-location-dot"></i> Fake GPS Logs</button>
                <button class="tab-btn" data-tab="blacklist"><i class="fa-solid fa-ban"></i> Blacklist Aktif</button>
            </div>

            <div class="tab-body">

                <!-- TAB LOGS -->
                <div class="tab-content active" id="tab-logs">
                    <div id="logsContainer">
                        <?php $this->load->view('admin/fake_gps_logs_table'); ?>
                    </div>
                </div>

                <!-- TAB BLACKLIST -->
                <div class="tab-content" id="tab-blacklist">
                    <?php if (!empty($blacklist)): ?>
                        <div class="table-wrapper">
                            <h3>Blacklist Aktif</h3>
                            <table>
                                <thead>
                                    <tr>
                                        <th>No</th>
                                        <th>Nama Karyawan</th>
                                        <th>Device</th>
                                        <th>Reason</th>
                                        <th>Provider</th>
                                        <th>Status</th>
                                        <th>Created At</th>
                                        <th>Expired At</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $no = 1; ?>
                                    <?php foreach ($blacklist as $b): ?>
                                        <?php if (!$b->is_active) continue; ?>
                                        <tr>
                                            <td><?= $no++ ?></td>
                                            <td><span class="fake-name"><?= html_escape($blacklist_map[$b->karyawan_id] ?? '-') ?></span></td>
                                            <td><span class="fake-code"><?= html_escape($b->device_id) ?></span></td>
                                            <td><span class="fake-reason"><?= html_escape($b->reason) ?></span></td>
                                            <td><span class="fake-provider"><?= html_escape(strtoupper((string) $b->provider)) ?></span></td>
                                            <td><span class="fake-status active">Aktif</span></td>
                                            <td><?= date('d-m-Y H:i', strtotime($b->created_at)) ?></td>
                                            <td><?= $b->expired_at ? date('d-m-Y H:i', strtotime($b->expired_at)) : '-' ?></td>
                                            <td>
                                                <button class="btn-unblock" data-id="<?= (int) $b->id ?>">Buka</button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-box"><i class="fa-regular fa-folder-open"></i> Tidak ada blacklist aktif</div>
                    <?php endif; ?>
                </div>

            </div>
        </div>

        <!-- ================= SCRIPTS ================= -->
        <script src="<?= base_url('assets/vendor/jquery/jquery-3.7.1.min.js') ?>"></script>
        <script src="<?= base_url('assets/vendor/select2/select2.min.js') ?>"></script>
        <script>
            $(document).ready(function() {

                // ============ INIT DIVISI ============
                $('#selectDivisi').select2({
                    placeholder: '-- Semua Divisi --',
                    allowClear: true,
                    ajax: {
                        url: '<?= site_url("admin/fake_gps_logs/search_divisi") ?>',
                        dataType: 'json',
                        delay: 250,
                        processResults: function(data) {
                            return {
                                results: data
                            };
                        }
                    }
                });

                // ============ INIT KARYAWAN ============
                function initKaryawan(divisiId = null) {
                    $('#selectKaryawan').select2({
                        placeholder: '-- Semua Karyawan --',
                        allowClear: true,
                        minimumInputLength: 0,
                        ajax: {
                            url: '<?= site_url("admin/fake_gps_logs/get_karyawan_by_divisi") ?>',
                            dataType: 'json',
                            delay: 250,
                            data: function(params) {
                                return {
                                    q: params.term,
                                    divisi_id: divisiId
                                };
                            },
                            processResults: function(data) {
                                return {
                                    results: data.map(function(k) {
                                        return {
                                            id: k.karyawanid,
                                            text: k.nama_asli
                                        };
                                    })
                                };
                            }
                        }
                    });
                }

                initKaryawan();

                // ============ DIVISI CHANGE ============
                $('#selectDivisi').on('change', function() {
                    var divisiId = $(this).val() || null;
                    $('#selectKaryawan').val(null).trigger('change');
                    $('#selectKaryawan').select2('destroy');
                    initKaryawan(divisiId);
                });

                // ============ FILTER BUTTON ============
                $('#btnFilter').on('click', function() {
                    loadLogs(1);
                });

                function loadLogs(page = 1) {
                    var divisi = $('#selectDivisi').val();
                    var karyawan = $('#selectKaryawan').val();
                    var provider = $('#provider').val();
                    var score = $('#score').val();

                    $.ajax({
                        url: '<?= site_url("admin/fake_gps_logs/ajax_list") ?>',
                        data: {
                            divisi_id: divisi,
                            karyawan_id: karyawan,
                            provider: provider,
                            score: score,
                            page: page
                        },
                        dataType: 'html',
                        beforeSend: function() {
                            $('#logsContainer').html('Loading...');
                        },
                        success: function(res) {
                            $('#logsContainer').html(res);
                        }
                    });
                }

                // ===================== UNBLOCK BLACKLIST =====================
                <?php if (isset($this->security)): ?>
                $.ajaxPrefilter(function(options) {
                    if (String(options.type || 'GET').toUpperCase() === 'POST') {
                        var pair = encodeURIComponent(<?= json_encode($this->security->get_csrf_token_name()) ?>) + '=' + encodeURIComponent(<?= json_encode($this->security->get_csrf_hash()) ?>);
                        if (!options.data) options.data = pair;
                        else if (typeof options.data === 'string' && options.data.indexOf(encodeURIComponent(<?= json_encode($this->security->get_csrf_token_name()) ?>) + '=') === -1) options.data += '&' + pair;
                    }
                });
                <?php endif; ?>
                $(document).on('click', '.btn-unblock', function() {
                    if (!confirm('Yakin ingin membuka blokir?')) return;

                    var btn = $(this);
                    var id = btn.data('id');

                    $.ajax({
                        url: '<?= site_url("admin/fake_gps_logs/unblock") ?>/' + id,
                        type: 'POST',
                        dataType: 'json',
                        success: function(res) {
                            if (res.status) {
                                alert(res.message);
                                // Hapus row dari tabel
                                btn.closest('tr').fadeOut(function() {
                                    $(this).remove();
                                });
                            } else {
                                alert(res.message);
                            }
                        },
                        error: function() {
                            alert('Terjadi kesalahan server');
                        }
                    });
                });

                // Pagination AJAX
                $(document).on('click', '.pagination-container a', function(e) {
                    e.preventDefault();
                    var url = new URL($(this).attr('href'));
                    var page = url.searchParams.get('page') || 1;
                    loadLogs(page);
                });

            });
        </script>
        <script>
            $(document).on('click', '.tab-btn', function() {
                const tab = $(this).data('tab');

                $('.tab-btn').removeClass('active');
                $(this).addClass('active');

                $('.tab-content').removeClass('active');
                $('#tab-' + tab).addClass('active');
            });
            if ($('#tab-blacklist tbody tr').length === 1) {
                $('.tab-btn[data-tab="logs"]').click();
            }
        </script>

</body>

</html>