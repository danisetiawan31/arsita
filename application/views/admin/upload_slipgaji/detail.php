<?php
$success_message = $this->session->flashdata('success') ?: $this->session->flashdata('success_message');
$error_message   = $this->session->flashdata('error') ?: $this->session->flashdata('error_message');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Slip Gaji</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">

    <!-- CSS Libraries -->
    <link href="<?= base_url('assets/vendor/bootstrap/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/vendor/select2/select2.min.css') ?>" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha384-PPIZEGYM1v8zp5Py7UjFb79S58UeqCL9pYVnVPURKEqvioPROaVAJKKLzvH2rDnI" crossorigin="anonymous">
    <link rel="stylesheet" href="<?= base_url('assets/vendor/datatables/dataTables.bootstrap5.min.css') ?>">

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

        body.bg-light,
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at top right, rgba(184, 115, 69, .22), transparent 360px),
                linear-gradient(180deg, #f7efe6 0%, #fffaf5 48%, #f5eadf 100%) !important;
            min-height: 100vh;
            font-size: 14px;
        }

        /* HEADER */
        .header {
            position: relative;
            overflow: hidden;
            background: linear-gradient(135deg, #5f260d 0%, #8a3f1b 52%, #9b542d 100%) !important;
            color: white;
            padding: 22px 24px;
            border-bottom-left-radius: 18px;
            border-bottom-right-radius: 18px;
            box-shadow: 0 12px 32px rgba(83, 37, 12, .22);
            position: sticky;
            top: 0;
            z-index: 1000;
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

        .header .container {
            position: relative;
            z-index: 1;
            max-width: 1220px;
            padding-left: 0;
            padding-right: 0;
        }

        .header h6 {
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 22px;
            letter-spacing: -.3px;
            font-weight: 900;
        }

        .header h6::before {
            content: "\f0c0";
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
            text-decoration: none !important;
            font-weight: 700;
            padding: 7px 11px;
            border-radius: 999px;
            background: rgba(255, 255, 255, .1);
            border: 1px solid rgba(255, 255, 255, .2);
        }

        .header .nav a:hover {
            background: rgba(255, 255, 255, .18);
        }

        .header .nav i {
            margin-right: 5px;
        }

        /* MAIN CONTAINER */
        body > .container.mt-3 {
            max-width: 1220px;
            padding: 22px 20px 36px;
            margin-top: 0 !important;
        }

        /* TOP ACTION CARD */
        body > .container.mt-3 > .d-flex.justify-content-between {
            background: rgba(255, 252, 248, .92);
            padding: 18px;
            border-radius: 18px;
            margin-bottom: 12px !important;
            border: 1px solid rgba(138, 63, 27, .15);
            box-shadow: var(--shadow);
            backdrop-filter: blur(10px);
        }

        body > .container.mt-3 > .d-flex.justify-content-between > .d-flex {
            width: 100%;
            align-items: center;
            gap: 10px !important;
        }

        /* BUTTONS */
        .btn {
            border-radius: 11px !important;
            min-height: 39px;
            padding: 9px 13px !important;
            font-weight: 800 !important;
            font-size: 13px !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            transition: .18s ease;
            border: 1px solid transparent !important;
            white-space: nowrap;
        }

        .btn-primary,
        .btn-secondary,
        .btn-success {
            background: linear-gradient(135deg, #7b3515, #9b4b21) !important;
            color: white !important;
            box-shadow: 0 8px 18px rgba(138, 63, 27, .20);
        }

        .btn-primary:hover,
        .btn-secondary:hover,
        .btn-success:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 23px rgba(138, 63, 27, .28);
        }

        .btn-outline-dark {
            background: #f5e8db !important;
            color: #6f2f10 !important;
            border-color: #ead0bd !important;
        }

        .btn-outline-dark:hover {
            background: #ead8c6 !important;
        }

        .btn-sm {
            min-height: 34px;
            padding: 7px 11px !important;
            font-size: 12px !important;
        }

        .btn-back-user::before {
            content: "\f060";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
        }

        /* SUBTITLE */
        .mb-2.text-muted.small {
            background: rgba(255, 252, 248, .70);
            color: var(--muted) !important;
            border: 1px solid rgba(138, 63, 27, .11);
            border-radius: 14px;
            padding: 10px 13px;
            margin-bottom: 16px !important;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .mb-2.text-muted.small::before {
            content: "\f05a";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            color: var(--coklat);
        }

        /* CARD / TABLE */
        .card.shadow-sm {
            border: 1px solid rgba(138, 63, 27, .14) !important;
            border-radius: 18px !important;
            box-shadow: var(--shadow) !important;
            background: rgba(255, 252, 248, .94);
            overflow: hidden;
            padding: 18px;
        }

        .card.shadow-sm::before {
            content: "\f0c0   List Detail Slip Gaji";
            font-family: "Font Awesome 6 Free", Arial;
            font-weight: 900;
            min-height: 63px;
            margin: -18px -18px 18px -18px;
            padding: 0 18px;
            display: flex;
            align-items: center;
            color: #4b240f;
            border-bottom: 1px solid #ead5c3;
            background: rgba(255, 252, 248, .94);
            white-space: pre;
            font-size: 15px;
            letter-spacing: 1px;
        }

        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .table {
            margin-bottom: 0 !important;
            width: 100% !important;
        }

        .table th,
        .table td {
            padding: 12px 13px;
            font-size: 12.5px;
            white-space: nowrap;
            vertical-align: middle;
            color: var(--text);
        }

        .table thead th {
            background: #783515 !important;
            color: white !important;
            font-size: 12px;
            font-weight: 900;
            border: none;
        }

        .table-striped > tbody > tr:nth-of-type(odd) > * {
            --bs-table-bg-type: #fffaf5;
        }

        .table-striped > tbody > tr:nth-of-type(even) > * {
            --bs-table-bg-type: #fff9f4;
        }

        .table tbody tr:hover > * {
            background: #f8eadc !important;
        }

        /* DataTables Pagination */
        .dataTables_wrapper .pagination .page-item .page-link {
            border-radius: 99px !important;
            margin: 0 2px;
            color: #6f2f10;
            background: #fffaf5;
            border: 1px solid #dcc5b3;
        }

        .dataTables_wrapper .pagination .page-item.active .page-link {
            background: #8a3f1b !important;
            color: white !important;
            border-color: #8a3f1b !important;
        }

        /* MODAL */
        .modal-content {
            border-radius: 18px !important;
            border: 1px solid #ead5c3 !important;
            box-shadow: 0 28px 80px rgba(24, 12, 7, .35);
            background: #fffaf5;
            overflow: hidden;
        }

        .modal-header {
            background: linear-gradient(135deg, #6f2f10, #8a3f1b);
            color: white;
            border-bottom: 0 !important;
            padding: 15px 18px;
        }

        .modal-title {
            font-weight: 900;
            font-size: 16px;
        }

        .btn-close {
            filter: invert(1);
            opacity: .9;
        }

        .modal-body {
            padding: 18px;
        }

        .modal-footer {
            border-top: 1px solid #ead5c3 !important;
            padding: 14px 18px;
            background: #fff7ef;
        }

        .form-label {
            color: #4b240f;
            font-size: 12.5px;
            font-weight: 900;
            margin-bottom: 6px;
        }

        /* SWEETALERT STYLING */
        .swal-user-management {
            border-radius: 22px !important;
            border: 1px solid #ead5c3 !important;
            background: linear-gradient(180deg, #fffdfb, #fff7ef) !important;
            color: #2e1b12 !important;
            box-shadow: 0 24px 60px rgba(78, 38, 13, .24) !important;
        }

        .swal-user-management .swal2-title {
            color: #6f2f10 !important;
            font-weight: 900 !important;
        }

        .swal-user-management .swal2-html-container {
            color: #7a6254 !important;
            line-height: 1.5 !important;
        }
    </style>
</head>

<body class="bg-light">
    <div class="header shadow-sm">
        <div class="container d-flex justify-content-between align-items-center flex-wrap">
            <h6 class="mb-0 text-white">Slip Gaji</h6>
            <div class="nav text-white small">
                <i class="fa-solid fa-user-shield"></i> <b><?= htmlspecialchars($this->session->userdata('admin_name') ?? 'Admin') ?></b> |
                <a href="<?= site_url('admin/dashboard') ?>"><i class="fa-solid fa-chart-line"></i> Dashboard</a> |
                <a href="<?= site_url('admin/login/logout') ?>"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
            </div>
        </div>
    </div>

    <div class="container mt-3">
        <!-- HEADER ACTIONS -->
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
            <div class="d-flex flex-wrap gap-2">
                <!-- <button class="btn btn-primary btn-sm btn-add-slipgaji" data-bs-toggle="modal" data-bs-target="#addModal">
                    <i class="fa fa-upload"></i> Upload
                </button> -->
                <a href="<?= site_url('admin/upload_slipgaji') ?>" class="btn btn-sm btn-outline-dark btn-back-user">
                    Kembali
                </a>
            </div>
        </div>

        <div class="mb-2 text-muted small">
            Upload Slip Gaji
        </div>

        <!-- CARD & DATATABLES -->
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table id="tableSlipGaji" class="table table-sm table-striped mb-0">
                    <thead>
                        <tr>
                            <th class="text-center">No</th>
                            <th>Nama Pegawai</th>
                            <th>Jabatan</th>
                            <th>NIP</th>
                            <th>Pendidikan</th>
                            <th>TMT</th>
                            <th>TGL PERHITUNGAN</th>
                            <th>Tahun</th>
                            <th>Bulan</th>
                            <th>Gol</th>
                            <th>Koding</th>
                            <th>Grade</th>
                            <th>Insentif</th>
                            <th>Gapok P3K PP 11/2024</th>
                            <th>Uang Makan</th>
                            <th>Tunjangan Beras</th>
                            <th>Tunjangan BPJS Kesehatan</th>
                            <th>Tunjangan BPJS TK</th>
                            <th>Bruto</th>
                            <th>Pembayaran BPJS TK</th>
                            <th>Pembayaran BPJS Kesehatan</th>
                            <th>Pendapatan BPJS</th>
                            <th>Potongan UMK</th>
                            <th>Total Potongan</th>
                            <th>PDP Setelah Potongan</th>
                            <th>Pajak</th>
                            <th>Netto</th>
                            <th>DPLK BRI</th>
                            <th>Sewa Lahan (ASSETS)</th>
                            <th>THP</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Data diisi via AJAX -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL UPLOAD -->
    <div class="modal fade" id="addModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post" action="<?= site_url('admin/upload_slipgaji/upload') ?>" enctype="multipart/form-data">
                    <input type="hidden" name="<?= $this->security->get_csrf_token_name(); ?>" value="<?= $this->security->get_csrf_hash(); ?>">
                    
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fa fa-upload me-2"></i>Upload Slip Gaji</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-2">
                            <label class="form-label">File Excel</label>
                            <input name="file_excel" class="form-control" type="file" accept=".xls,.xlsx" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- JS Libraries -->
    <script src="<?= base_url('assets/vendor/jquery/jquery-3.7.1.min.js') ?>"></script>
    <script src="<?= base_url('assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
    <script src="<?= base_url('assets/vendor/select2/select2.min.js') ?>"></script>
    <script src="<?= base_url('assets/vendor/sweetalert2/sweetalert2.all.min.js') ?>"></script>
    <script src="<?= base_url('assets/vendor/datatables/dataTables.min.js') ?>"></script>
    <script src="<?= base_url('assets/vendor/datatables/dataTables.bootstrap5.min.js') ?>"></script>

    <script>
        $(document).ready(function() {
            var idData = <?= json_encode((string) (isset($iddata) ? $iddata : $this->uri->segment(4)), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

        function escapeHtmlText(str) {
            return String(str).replace(/[&<>"']/g, function(ch) {
                return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch];
            });
        }

        // Helper fungsi untuk format rupiah/angka agar rapi
        function formatRupiah(val) {
            if (val === null || val === undefined || val === '') return 'Rp 0';
            var num = parseFloat(val);
            if (isNaN(num)) return escapeHtmlText(val);
            return 'Rp ' + num.toLocaleString('id-ID');
        }

        $('#tableSlipGaji').DataTable({
            "processing": true,
            "serverSide": false,
            "scrollX": true,
            "order": [], 
            "ajax": {
                "url": "<?= site_url('admin/upload_slipgaji/get_ajax_detail/'); ?>" + idData,
                "type": "POST",
                "dataSrc": "data",
                "data": function (d) {
                    d["<?= $this->security->get_csrf_token_name(); ?>"] = "<?= $this->security->get_csrf_hash(); ?>";
                },
                "error": function (xhr, error, thrown) {
                    console.log("Error Response:", xhr.responseText);
                    alert("Gagal memuat data dari server. Silakan cek koneksi/Console log.");
                }
            },
            // TOTAL PAS 30 KOLOM (Sesuai Th Table Header)
            "columns": [
                { 
                    "data": null,
                    "className": "text-center",
                    "render": function (data, type, row, meta) {
                        return meta.row + 1; // 1. No
                    }
                },
                { "data": "nama_asli", "defaultContent": "-", "render": $.fn.dataTable.render.text() },             // 2. Nama Pegawai
                { "data": "jabatan", "defaultContent": "-", "render": $.fn.dataTable.render.text() },          // 3. Jabatan
                { "data": "nip", "defaultContent": "-", "render": $.fn.dataTable.render.text() },              // 4. NIP
                { "data": "pendidikan", "defaultContent": "-", "render": $.fn.dataTable.render.text() },       // 5. Pendidikan
                { "data": "tmt", "defaultContent": "-", "render": $.fn.dataTable.render.text() },       // 6. Keterangan
                { "data": "tgl_perhitungan", "defaultContent": "-", "render": $.fn.dataTable.render.text() },              // 7. TMT
                { "data": "tahun", "defaultContent": "-", "render": $.fn.dataTable.render.text() },            // 8. Tahun
                { "data": "bulan", "defaultContent": "-", "render": $.fn.dataTable.render.text() },            // 9. Bulan
                { "data": "golongan", "defaultContent": "-", "render": $.fn.dataTable.render.text() },              // 10. Gol
                { "data": "koding", "defaultContent": "-", "render": $.fn.dataTable.render.text() },           // 11. Koding
                { "data": "grade", "defaultContent": "-", "render": $.fn.dataTable.render.text() },            // 12. Grade
                { "data": "insentif", "render": formatRupiah },        // 13. Insentif
                { "data": "gapok_p3k", "render": formatRupiah },       // 14. Gapok P3K
                { "data": "uang_makan", "render": formatRupiah },      // 15. Uang Makan
                { "data": "tunjangan_beras", "render": formatRupiah },      // 16. Tunjangan Beras
                { "data": "tunjangan_bpjs_kesehatan", "render": formatRupiah },        // 17. Tunjangan BPJS Kes
                { "data": "tunjangan_bpjs_tk", "render": formatRupiah },         // 18. Tunjangan BPJS TK
                { "data": "bruto", "render": formatRupiah },           // 19. Bruto
                { "data": "pembayaran_bpjs_kesehatan", "render": formatRupiah },   // 20. Bayar BPJS TK
                { "data": "pembayaran_bpjs_tk", "render": formatRupiah },  // 21. Bayar BPJS Kes
                { "data": "pendapatan_bpjs", "render": formatRupiah }, // 22. Pendapatan BPJS
                { "data": "potongan_uang_makan", "render": formatRupiah },    // 23. Potongan UMK
                { "data": "total_potongan", "render": formatRupiah },  // 24. Total Potongan
                { "data": "pendapatan_setelah_potongan", "render": formatRupiah },             // 25. PDP
                { "data": "pajak", "render": formatRupiah },           // 26. Pajak
                { "data": "netto", "render": formatRupiah },           // 27. Netto
                { "data": "dplk_bri", "render": formatRupiah },        // 28. DPLK BRI
                { "data": "sewa_lahan_asset", "render": formatRupiah },      // 29. Sewa Lahan
                { "data": "take_home_pay", "render": formatRupiah },             // 30. THP
                {
                    "data": null,                                      // 31. Aksi
                    "className": "text-center",
                    "orderable": false,
                    "render": function (data, type, row) {
                        var safeId = parseInt(row.id, 10) || 0;
                        return '<a href="<?= site_url('admin/upload_slipgaji/delete/'); ?>' + safeId + '" class="btn btn-sm btn-danger btn-delete-slip"><i class="fa-solid fa-trash"></i></a> <a href="<?= site_url('admin/upload_slipgaji/pdf/'); ?>' + safeId + '" class="btn btn-sm btn-danger btn-pdf-slip" target="_blank"><i class="fa-solid fa-file-pdf"></i></a>';
                    }
                }
            ],
            "language": {
                "url": "<?= base_url('assets/vendor/datatables/id.json') ?>"
            }
        });    
        
            // ALERT FLASH DATA
            var successMessage = <?= json_encode($success_message ?? '', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
            var errorMessage   = <?= json_encode($error_message ?? '', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

            if (successMessage) {
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: successMessage,
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#8a3f1b',
                    timer: 2400,
                    timerProgressBar: true,
                    customClass: { popup: 'swal-user-management' }
                });
            } else if (errorMessage) {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: errorMessage,
                    confirmButtonText: 'Tutup',
                    confirmButtonColor: '#8a3f1b',
                    customClass: { popup: 'swal-user-management' }
                });
            }

            // KONFIRMASI HAPUS
            $(document).on('click', '.btn-delete-slip', function(e) {
                e.preventDefault();
                var deleteUrl = $(this).attr('href');

                Swal.fire({
                    icon: 'warning',
                    title: 'Hapus Slip Gaji?',
                    text: 'Data slip gaji periode ini akan dihapus dari sistem.',
                    showCancelButton: true,
                    confirmButtonText: '<i class="fa-solid fa-trash-can"></i> Ya, Hapus',
                    cancelButtonText: 'Batal',
                    reverseButtons: true,
                    focusCancel: true,
                    confirmButtonColor: '#b42318',
                    cancelButtonColor: '#7a6254',
                    customClass: { popup: 'swal-user-management' }
                }).then(function(result) {
                    if (result.isConfirmed) {
                        Swal.fire({
                            title: 'Menghapus...',
                            text: 'Mohon tunggu sebentar.',
                            allowOutsideClick: false,
                            allowEscapeKey: false,
                            customClass: { popup: 'swal-user-management' },
                            didOpen: function() { Swal.showLoading(); }
                        });
                        var form = document.createElement('form');
                        form.method = 'POST';
                        form.action = deleteUrl;
                        var csrf = document.createElement('input');
                        csrf.type = 'hidden';
                        csrf.name = "<?= $this->security->get_csrf_token_name(); ?>";
                        csrf.value = "<?= $this->security->get_csrf_hash(); ?>";
                        form.appendChild(csrf);
                        document.body.appendChild(form);
                        form.submit();
                    }
                });
            });

            // LOADING SAAT UPLOAD
            $('#addModal form').on('submit', function() {
                Swal.fire({
                    title: 'Mengunggah...',
                    text: 'Data slip gaji sedang diproses.',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    customClass: { popup: 'swal-user-management' },
                    didOpen: function() { Swal.showLoading(); }
                });
            });
        });
    </script>
</body>

</html>