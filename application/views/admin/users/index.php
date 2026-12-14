<?php
$success_message = $this->session->flashdata('success');

if (empty($success_message)) {
    $success_message = $this->session->flashdata('success_message');
}

$error_message = $this->session->flashdata('error');

if (empty($error_message)) {
    $error_message = $this->session->flashdata('error_message');
}
?>
<!DOCTYPE html>
<html>

<head>
    <title>User Management</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">

    <link href="<?= base_url('assets/vendor/bootstrap/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/vendor/select2/select2.min.css') ?>" rel="stylesheet" />

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha384-PPIZEGYM1v8zp5Py7UjFb79S58UeqCL9pYVnVPURKEqvioPROaVAJKKLzvH2rDnI" crossorigin="anonymous">
</head>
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

    /* ================= HEADER ================= */
    .header {
        position: relative;
        overflow: hidden;
        background: linear-gradient(135deg, #5f260d 0%, #8a3f1b 52%, #9b542d 100%) !important;
        color: white;
        padding: 22px 24px;
        border-bottom-left-radius: 18px;
        border-bottom-right-radius: 18px;
        box-shadow: 0 12px 32px rgba(83, 37, 12, .22);
        margin-bottom: 0;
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
        margin-top: 0;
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
        margin-left: 0;
        margin-right: 0;
        font-weight: 700;
        padding: 7px 11px;
        border-radius: 999px;
        background: rgba(255, 255, 255, .1);
        border: 1px solid rgba(255, 255, 255, .2);
    }

    .header .nav a:hover {
        background: rgba(255, 255, 255, .18);
        text-decoration: none !important;
    }

    .header .nav i {
        margin-right: 5px;
    }

    /* ================= MAIN CONTAINER ================= */
    body > .container.mt-3 {
        max-width: 1220px;
        padding: 22px 20px 36px;
        margin-top: 0 !important;
    }

    /* ================= TOP ACTION / FILTER CARD ================= */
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

    form.d-flex {
        min-width: 280px;
        flex: 1;
        max-width: 420px;
    }

    .form-control,
    .form-select,
    .select2-container--default .select2-selection--single {
        border-radius: 11px !important;
        border: 1px solid #dfc6b1 !important;
        background: #fffdfb !important;
        color: var(--text) !important;
        min-height: 39px;
        font-size: 13px;
        box-shadow: none !important;
    }

    .form-control:focus,
    .form-select:focus {
        border-color: var(--coklat) !important;
        box-shadow: 0 0 0 4px rgba(138, 63, 27, .11) !important;
    }

    .form-control-sm {
        min-height: 39px;
        padding: 8px 12px;
    }

    /* ================= BUTTONS ================= */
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

    .btn-outline-secondary,
    .btn-outline-dark {
        background: #f5e8db !important;
        color: #6f2f10 !important;
        border-color: #ead0bd !important;
    }

    .btn-outline-secondary:hover,
    .btn-outline-dark:hover {
        background: #ead8c6 !important;
    }

    .btn-warning {
        background: #fff7e6 !important;
        color: #8a3f1b !important;
        border-color: #f3c98b !important;
        box-shadow: none !important;
    }

    .btn-warning:hover {
        background: #ffefd0 !important;
        color: #6f2f10 !important;
    }

    .btn-danger {
        background: var(--danger-bg) !important;
        color: var(--danger) !important;
        border-color: #ffc8bd !important;
        box-shadow: none !important;
    }

    .btn-danger:hover {
        background: #ffe4df !important;
        color: #991b1b !important;
    }

    .btn-sm {
        min-height: 34px;
        padding: 7px 11px !important;
        font-size: 12px !important;
    }

    /* Ikon khusus toolbar agar tidak dobel dan tidak masuk ke tombol modal */
    .btn-search-user::before {
        content: "\f002";
        font-family: "Font Awesome 6 Free";
        font-weight: 900;
    }

    .btn-reset-user::before {
        content: "\f2f1";
        font-family: "Font Awesome 6 Free";
        font-weight: 900;
    }

    .btn-add-user::before {
        content: "\2b";
        font-family: "Font Awesome 6 Free";
        font-weight: 900;
    }

    .btn-back-user::before {
        content: "\f060";
        font-family: "Font Awesome 6 Free";
        font-weight: 900;
    }

.btn-edit::before {
        content: "\f304";
        font-family: "Font Awesome 6 Free";
        font-weight: 900;
    }

    .btn-danger::before {
        content: "\f2ed";
        font-family: "Font Awesome 6 Free";
        font-weight: 900;
    }

    /* ================= SUBTITLE ================= */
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

    /* ================= CARD / TABLE ================= */
    .card.shadow-sm {
        border: 1px solid rgba(138, 63, 27, .14) !important;
        border-radius: 18px !important;
        box-shadow: var(--shadow) !important;
        background: rgba(255, 252, 248, .94);
        overflow: hidden;
    }

    .card.shadow-sm::before {
        content: "\f0c0  Daftar User Sistem";
        font-family: "Font Awesome 6 Free", Arial, sans-serif;
        font-weight: 900;
        min-height: 63px;
        padding: 0 18px;
        display: flex;
        align-items: center;
        color: #4b240f;
        border-bottom: 1px solid #ead5c3;
        background: rgba(255, 252, 248, .94);
        white-space: pre;
        font-size: 15px;
    }

    .table-responsive {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    .table {
        margin-bottom: 0 !important;
        min-width: 760px;
        border-collapse: separate;
        border-spacing: 0;
    }

    .table-dark {
        --bs-table-bg: #783515;
        --bs-table-color: #fff;
        --bs-table-border-color: #783515;
    }

    .table th,
    .table td {
        padding: 12px 13px;
        font-size: 12.5px;
        white-space: nowrap;
        border: 0;
        border-bottom: 1px solid #efdfd0;
        vertical-align: middle;
        color: var(--text);
        background: transparent;
    }

    .table thead th {
        background: #783515 !important;
        color: white !important;
        font-size: 12px;
        font-weight: 900;
        letter-spacing: .1px;
    }

    .table td:first-child,
    .table th:first-child {
        text-align: center;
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

    .table td:nth-child(2),
    .table td:nth-child(3) {
        font-weight: 900;
        color: #32180c;
    }

    .badge {
        border-radius: 999px;
        padding: 6px 10px;
        font-weight: 900;
        letter-spacing: .1px;
        text-transform: capitalize;
    }

    .badge.bg-danger {
        background: #fff0ed !important;
        color: #b42318 !important;
        border: 1px solid #ffc8bd;
    }

    .badge.bg-primary {
        background: #e9f8ef !important;
        color: #0f7a3b !important;
        border: 1px solid #bae8cb;
    }

    .table td[colspan] {
        padding: 28px !important;
        color: var(--muted) !important;
        font-weight: 800;
    }

    .d-flex.gap-1 {
        gap: 7px !important;
        justify-content: center;
    }

    /* ================= PAGINATION ================= */
    .mt-3 {
        margin-top: 18px !important;
    }

    .pagination {
        gap: 6px;
        flex-wrap: wrap;
    }

    .pagination .page-link,
    .pagination span,
    .pagination a {
        min-width: 34px;
        height: 34px;
        border-radius: 11px !important;
        border: 1px solid #dcc5b3 !important;
        color: #6f2f10 !important;
        background: #fffaf5 !important;
        font-weight: 900;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .pagination .active .page-link,
    .pagination .page-item.active .page-link {
        background: #8a3f1b !important;
        color: white !important;
        border-color: #8a3f1b !important;
    }

    .pagination .page-link:hover {
        background: #f2dfcc !important;
    }

    /* ================= MODAL ================= */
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

    .modal-title::before {
        font-family: "Font Awesome 6 Free";
        font-weight: 900;
        margin-right: 8px;
    }

    #addModal .modal-title::before {
        content: "\2b";
    }

    #editModal .modal-title::before {
        content: "\f304";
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

    .select2-container--default .select2-selection--single {
        height: 39px;
        padding: 4px 9px;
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

    @media (max-width: 768px) {
        .header {
            padding: 18px 16px;
            border-bottom-left-radius: 14px;
            border-bottom-right-radius: 14px;
        }

        .header .container {
            justify-content: flex-start !important;
            gap: 12px;
        }

        .header h6 {
            font-size: 18px;
            align-items: flex-start;
        }

        .header h6::before {
            width: 36px;
            height: 36px;
            border-radius: 12px;
            flex: 0 0 auto;
        }

        body > .container.mt-3 {
            padding: 16px 12px 30px;
        }

        body > .container.mt-3 > .d-flex.justify-content-between {
            padding: 14px;
            border-radius: 15px;
        }

        form.d-flex {
            min-width: 100%;
            max-width: 100%;
        }

        body > .container.mt-3 > .d-flex.justify-content-between > .d-flex {
            flex-direction: column;
            align-items: stretch;
        }

        .btn {
            width: 100%;
        }

        .card.shadow-sm {
            border-radius: 15px !important;
        }

        .card.shadow-sm::before {
            min-height: 56px;
            font-size: 14px;
        }

        .table th,
        .table td {
            padding: 11px 12px;
            font-size: 12px;
        }

        .d-flex.gap-1 {
            flex-direction: column;
        }
    }

    /* ================= SWEETALERT USER MANAGEMENT ================= */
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

    .swal-user-management .swal2-confirm,
    .swal-user-management .swal2-cancel {
        border-radius: 11px !important;
        padding: 10px 16px !important;
        font-weight: 800 !important;
    }

    .swal-user-management .swal2-timer-progress-bar {
        background: #8a3f1b !important;
    }

</style>

<body class="bg-light">
    <div class="header shadow-sm">
        <div class="container d-flex justify-content-between align-items-center flex-wrap">

            <h6 class="mb-0 text-white">
                User Management
            </h6>

            <div class="nav text-white small">
                <i class="fa-solid fa-user-shield"></i> <b><?= htmlspecialchars($this->session->userdata('admin_name')) ?></b> |
                <a href="<?= base_url('index.php/admin/dashboard') ?>" class="text-white text-decoration-none"><i class="fa-solid fa-chart-line"></i> Dashboard</a> |
                <a href="<?= base_url('index.php/admin/login/logout') ?>" class="text-white text-decoration-none"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
            </div>

        </div>
    </div>
    <div class="container mt-3">

        <!-- HEADER + SEARCH -->
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">

            <div class="d-flex flex-wrap gap-2">

                <!-- SEARCH -->
                <form method="get" class="d-flex">
                    <input
                        type="text"
                        name="q"
                        value="<?= htmlspecialchars($keyword ?? '') ?>"
                        class="form-control form-control-sm"
                        placeholder="Cari user...">
                    <button class="btn btn-sm btn-secondary ms-1 btn-search-user">Cari</button>
                </form>

                <!-- RESET -->
                <a href="<?= base_url('index.php/admin/users') ?>" class="btn btn-sm btn-outline-secondary btn-reset-user">
                    Reset
                </a>

                <!-- TAMBAH -->
                <button class="btn btn-primary btn-sm btn-add-user" data-bs-toggle="modal" data-bs-target="#addModal">
                    Tambah
                </button>
                <!-- KEMBALI -->
                <a href="<?= base_url('index.php/admin/dashboard') ?>" class="btn btn-sm btn-outline-dark btn-back-user">
                    Kembali
                </a>
            </div>
        </div>
        <div class="mb-2 text-muted small">
            Kelola data user, role, dan akses sistem
        </div>

        <!-- CARD -->
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm table-striped mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>No</th>
                            <th>Username</th>
                            <th>Fullname</th>
                            <th>Role</th>
                            <th width="140">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (!empty($users)): ?>
                            <?php foreach ($users as $u): ?>
                                <tr>
                                    <td><?= $u['id'] ?></td>
                                    <td><?= htmlspecialchars($u['username']) ?></td>
                                    <td><?= htmlspecialchars($u['fullname']) ?></td>
                                    <td>
                                        <span class="badge 
                                            <?= $u['role'] == 'admin' ? 'bg-danger' : ($u['role'] === 'approver_simrs' ? 'bg-success' : 'bg-primary') ?>">
                                            <?= htmlspecialchars($u['role'] === 'approver_simrs' ? 'Penyetuju Akses SIMRS' : $u['role']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <?php if ($u['id'] != 1): ?>
                                                <button
                                                    class="btn btn-warning btn-sm btn-edit"
                                                    data-id="<?= (int) $u['id'] ?>"
                                                    data-karyawan_id="<?= (int) $u['karyawan_id'] ?>"
                                                    data-username="<?= htmlspecialchars((string) $u['username'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-fullname="<?= htmlspecialchars((string) $u['fullname'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-role="<?= htmlspecialchars((string) $u['role'], ENT_QUOTES, 'UTF-8') ?>">
                                                    Edit
                                                </button>

                                                <a href="<?= base_url('index.php/admin/users/delete/' . (int) $u['id']) ?>"
                                                    class="btn btn-danger btn-sm btn-delete-user"
                                                    data-username="<?= htmlspecialchars($u['username']) ?>">
                                                    Hapus
                                                </a>

                                                <form method="post" action="<?= base_url('index.php/admin/users/issue_mfa/' . (int) $u['id']) ?>" class="d-inline" onsubmit="return confirm('Terbitkan ulang kode aktivasi MFA untuk user ini? MFA lama akan direset.');">
                                                    <?php if (isset($this->security)): ?>
                                                        <input type="hidden" name="<?= htmlspecialchars($this->security->get_csrf_token_name(), ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($this->security->get_csrf_hash(), ENT_QUOTES, 'UTF-8') ?>">
                                                    <?php endif; ?>
                                                    <button type="submit" class="btn btn-outline-secondary btn-sm">Reset MFA</button>
                                                </form>
                                            <?php endif ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted">
                                    Tidak ada data ditemukan
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- PAGINATION -->
        <div class="mt-3">
            <?= $pagination ?>
        </div>

    </div>

    <!-- MODAL TAMBAH -->
    <div class="modal fade" id="addModal">
        <div class="modal-dialog">
            <div class="modal-content">

                <form method="post" action="<?= base_url('index.php/admin/users/add') ?>">
                    <?php if (isset($this->security)): ?>
                        <input type="hidden" name="<?= htmlspecialchars($this->security->get_csrf_token_name(), ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($this->security->get_csrf_hash(), ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <div class="modal-header">
                        <h5 class="modal-title">Tambah User</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">

                        <div class="mb-2">
                            <label class="form-label">Username</label>
                            <input name="username" class="form-control" required>
                        </div>

                        <div class="mb-2">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>

                        <div class="mb-2">
                            <label class="form-label">Nama Pegawai</label>
                            <select name="karyawan_id" class="form-control select2" required>
                                <option value="">-- Pilih Pegawai --</option>
                                <?php foreach ($karyawan as $k): ?>
                                    <option value="<?= $k['karyawanid'] ?>">
                                        <?= htmlspecialchars($k['nama']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-2">
                            <label class="form-label">Role</label>
                            <select name="role" class="form-control" required>
                                <option value="">-- Pilih Role --</option>
                                <option value="admin">Admin</option>
                                <option value="user">User</option>
                                <option value="approver_simrs">Penyetuju Akses SIMRS</option>
                            </select>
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

    <!-- MODAL EDIT -->
    <div class="modal fade" id="editModal">
        <div class="modal-dialog">
            <div class="modal-content">

                <form method="post" id="editForm">
                    <?php if (isset($this->security)): ?>
                        <input type="hidden" name="<?= htmlspecialchars($this->security->get_csrf_token_name(), ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($this->security->get_csrf_hash(), ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <div class="modal-header">
                        <h5 class="modal-title">Edit User</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">

                        <input type="hidden" name="id" id="edit_id">

                        <div class="mb-2">
                            <label class="form-label">Username</label>
                            <input name="username" id="edit_username" class="form-control">
                        </div>

                        <div class="mb-2">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" placeholder="Kosongkan jika tidak diubah">
                        </div>

                        <div class="mb-2">
                            <label class="form-label">Nama Pegawai</label>
                            <select name="karyawan_id" id="edit_karyawan_id" class="form-control select2" required>
                                <option value="">-- Pilih Pegawai --</option>
                                <?php foreach ($karyawan as $k): ?>
                                    <option value="<?= $k['karyawanid'] ?>">
                                        <?= htmlspecialchars($k['nama']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-2">
                            <label class="form-label">Role</label>
                            <select name="role" id="edit_role" class="form-control" required>
                                <option value="admin">Admin</option>
                                <option value="user">User</option>
                                <option value="approver_simrs">Penyetuju Akses SIMRS</option>
                            </select>
                        </div>

                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success">Update</button>
                    </div>
                </form>

            </div>
        </div>
    </div>

    <script src="<?= base_url('assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>

    <script>
        $(document).ready(function() {

            var successMessage = <?= json_encode(
                $success_message ?? '',
                JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
            ) ?>;

            var errorMessage = <?= json_encode(
                $error_message ?? '',
                JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
            ) ?>;

            var mfaNotice = <?= json_encode(
                $this->session->flashdata('mfa_enroll_notice') ?: null,
                JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
            ) ?>;

            // Notifikasi hasil proses dari controller.
            if (mfaNotice && mfaNotice.token) {
                Swal.fire({
                    icon: 'info',
                    title: 'Kode Aktivasi MFA (Sekali Pakai)',
                    text: 'Username: ' + String(mfaNotice.username || '') + ' | Kode Aktivasi (24 jam): ' + String(mfaNotice.token),
                    confirmButtonText: 'Sudah Dicatat',
                    confirmButtonColor: '#8a3f1b',
                    customClass: {
                        popup: 'swal-user-management'
                    }
                });
            } else if (successMessage) {
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: successMessage,
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#8a3f1b',
                    timer: 2400,
                    timerProgressBar: true,
                    customClass: {
                        popup: 'swal-user-management'
                    }
                });
            } else if (errorMessage) {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: errorMessage,
                    confirmButtonText: 'Tutup',
                    confirmButtonColor: '#8a3f1b',
                    customClass: {
                        popup: 'swal-user-management'
                    }
                });
            }

            // Konfirmasi hapus user.
            $(document).on('click', '.btn-delete-user', function(e) {
                e.preventDefault();

                var deleteUrl = $(this).attr('href');
                var username = $(this).data('username') || 'user ini';

                Swal.fire({
                    icon: 'warning',
                    title: 'Hapus User?',
                    html:
                        'User <b>' + $('<div>').text(username).html() +
                        '</b> akan dihapus dari sistem.',
                    showCancelButton: true,
                    confirmButtonText:
                        '<i class="fa-solid fa-trash-can"></i> Ya, Hapus',
                    cancelButtonText: 'Batal',
                    reverseButtons: true,
                    focusCancel: true,
                    confirmButtonColor: '#b42318',
                    cancelButtonColor: '#7a6254',
                    customClass: {
                        popup: 'swal-user-management'
                    }
                }).then(function(result) {
                    if (!result.isConfirmed) {
                        return;
                    }

                    Swal.fire({
                        title: 'Menghapus...',
                        text: 'Mohon tunggu sebentar.',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        customClass: {
                            popup: 'swal-user-management'
                        },
                        didOpen: function() {
                            Swal.showLoading();
                        }
                    });

                    var form = document.createElement('form');
                    form.method = 'POST';
                    form.action = deleteUrl;
                    <?php if (isset($this->security)): ?>
                    var csrfInput = document.createElement('input');
                    csrfInput.type = 'hidden';
                    csrfInput.name = <?= json_encode($this->security->get_csrf_token_name(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
                    csrfInput.value = <?= json_encode($this->security->get_csrf_hash(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
                    form.appendChild(csrfInput);
                    <?php endif; ?>
                    document.body.appendChild(form);
                    form.submit();
                });
            });

            // Loading saat tambah user.
            $('#addModal form').on('submit', function() {
                Swal.fire({
                    title: 'Menyimpan...',
                    text: 'Data user sedang disimpan.',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    customClass: {
                        popup: 'swal-user-management'
                    },
                    didOpen: function() {
                        Swal.showLoading();
                    }
                });
            });

            // Loading saat memperbarui user.
            $('#editForm').on('submit', function() {
                Swal.fire({
                    title: 'Memperbarui...',
                    text: 'Data user sedang diperbarui.',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    customClass: {
                        popup: 'swal-user-management'
                    },
                    didOpen: function() {
                        Swal.showLoading();
                    }
                });
            });

            // INIT ADD MODAL
            $('#addModal').on('shown.bs.modal', function() {
                $(this).find('.select2').select2({
                    dropdownParent: $('#addModal'),
                    placeholder: "Pilih pegawai...",
                    allowClear: true,
                    width: '100%'
                });
            });

            // INIT EDIT MODAL
            $('#editModal').on('shown.bs.modal', function() {
                $(this).find('.select2').select2({
                    dropdownParent: $('#editModal'),
                    placeholder: "Pilih pegawai...",
                    allowClear: true,
                    width: '100%'
                });
            });

            // BUTTON EDIT CLICK
            $('.btn-edit').on('click', function() {

                let id = $(this).data('id');
                let username = $(this).data('username');
                let fullname = $(this).data('fullname');
                let role = $(this).data('role');
                let karyawan_id = $(this).data('karyawan_id');

                // set select2
                $('#edit_karyawan_id').val(karyawan_id).trigger('change');
                $('#edit_id').val(id);
                $('#edit_username').val(username);
                $('#edit_role').val(role);

                // SET SELECT2 VALUE (WAJIB pakai trigger)
                $('#edit_fullname').val(fullname).trigger('change');

                $('#editForm').attr('action',
                    "<?= base_url('index.php/admin/users/edit/') ?>" + id
                );

                $('#editModal').modal('show');
            });

        });
    </script>
</body>

</html>
