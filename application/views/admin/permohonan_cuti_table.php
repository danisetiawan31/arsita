<?php
if (!function_exists('e_cuti_table')) {
    function e_cuti_table($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('status_class_cuti')) {
    function status_class_cuti($status)
    {
        if ($status === 'Disetujui') {
            return 'status-approved';
        }

        if ($status === 'Ditolak') {
            return 'status-rejected';
        }

        return 'status-waiting';
    }
}
?>

<style>
    .cuti-table-responsive {
        width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    .cuti-table {
        width: 100%;
        min-width: 1280px;
        border-collapse: separate;
        border-spacing: 0;
    }

    .cuti-table thead {
        color: #fff;
        background: #783515;
    }

    .cuti-table th,
    .cuti-table td {
        padding: 12px 13px;
        font-size: 12.5px;
        border-bottom: 1px solid #efdfd0;
        vertical-align: middle;
    }

    .cuti-table th {
        font-size: 12px;
        font-weight: 900;
        text-align: left;
        white-space: nowrap;
    }

    .cuti-table th i {
        margin-right: 5px;
        opacity: .92;
    }

    .cuti-table tbody tr:nth-child(even) {
        background: #fff9f4;
    }

    .cuti-table tbody tr:hover {
        background: #f8eadc;
    }

    .cuti-table .name-cell {
        min-width: 175px;
        color: #32180c;
        font-weight: 800;
    }

    .cuti-table .wrap-cell {
        min-width: 170px;
        white-space: normal;
        line-height: 1.35;
    }

    .cuti-chip {
        min-height: 25px;
        padding: 5px 9px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        font-size: 11.5px;
        font-weight: 900;
        white-space: nowrap;
        border: 1px solid transparent;
        border-radius: 999px;
    }

    .chip-neutral {
        color: #6f2f10;
        background: #fff6ec;
        border-color: #e7cbb5;
    }

    .status-waiting {
        color: #9a6700;
        background: #fff7e6;
        border-color: #f1d18a;
    }

    .status-approved {
        color: #0f7a3b;
        background: #e9f8ef;
        border-color: #bae8cb;
    }

    .status-rejected {
        color: #b42318;
        background: #fff0ed;
        border-color: #ffc8bd;
    }

    .btn-edit-cuti {
        min-height: 34px;
        padding: 8px 11px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        color: #6f2f10;
        font-size: 12px;
        font-weight: 900;
        border: 1px solid #dfc6b1;
        border-radius: 10px;
        background: #fffaf5;
        cursor: pointer;
        transition: .18s ease;
    }

    .btn-edit-cuti:hover {
        transform: translateY(-1px);
        background: #f2dfcc;
    }

    .cuti-empty {
        padding: 32px !important;
        color: #7a6254;
        font-weight: 800;
        text-align: center;
    }

    .cuti-pagination {
        padding: 15px 18px 18px;
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 6px;
        flex-wrap: wrap;
    }

    .page-btn {
        min-width: 34px;
        height: 34px;
        padding: 7px 10px;
        color: #6f2f10;
        font-size: 12.5px;
        font-weight: 900;
        border: 1px solid #dcc5b3;
        border-radius: 10px;
        background: #fffaf5;
        cursor: pointer;
    }

    .page-btn:hover {
        background: #f2dfcc;
    }

    .page-btn.is-active {
        color: #fff;
        border-color: #8a3f1b;
        background: #8a3f1b;
    }

    .pagination-dots {
        padding: 0 2px;
        color: #7a6254;
        font-weight: 900;
    }
</style>

<div class="cuti-table-responsive">
    <table class="cuti-table">
        <thead>
            <tr>
                <th><i class="fa-solid fa-hashtag"></i>No</th>
                <th><i class="fa-solid fa-user"></i>Pegawai</th>
                <th><i class="fa-solid fa-building"></i>Divisi</th>
                <th><i class="fa-solid fa-calendar-minus"></i>Tipe Cuti</th>
                <th><i class="fa-regular fa-calendar"></i>Tanggal Pengajuan</th>
                <th><i class="fa-regular fa-calendar"></i>Tanggal Mulai</th>
                <th><i class="fa-regular fa-calendar-check"></i>Tanggal Selesai</th>
                <th><i class="fa-solid fa-align-left"></i>Alasan</th>
                <th><i class="fa-solid fa-circle-check"></i>Status</th>
                <th><i class="fa-solid fa-circle-xmark"></i>Alasan Ditolak</th>
                <th><i class="fa-solid fa-gears"></i>Aksi</th>
            </tr>
        </thead>

        <tbody>
            <?php if (!empty($rows)): ?>
                <?php
                $no = ($currentPage - 1) * $perPage + 1;
                foreach ($rows as $row):
                ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td class="name-cell"><?= e_cuti_table($row->nama) ?></td>
                        <td class="wrap-cell"><?= e_cuti_table($row->namadiv) ?></td>
                        <td>
                            <span class="cuti-chip chip-neutral">
                                <i class="fa-solid fa-calendar-minus"></i>
                                <?= e_cuti_table($row->tipe_cuti) ?>
                            </span>
                        </td>
                        <td>
                            <?= $row->created_at ? date('d-m-Y', strtotime($row->created_at)) : '-' ?>
                        </td>
                        <td>
                            <?= $row->tgl_mulai ? date('d-m-Y', strtotime($row->tgl_mulai)) : '-' ?>
                        </td>
                        <td>
                            <?= $row->tgl_selesai ? date('d-m-Y', strtotime($row->tgl_selesai)) : '-' ?>
                        </td>
                        <td class="wrap-cell"><?= e_cuti_table($row->alasan) ?></td>
                        <td>
                            <span class="cuti-chip <?= status_class_cuti($row->status) ?>">
                                <?php if ($row->status === 'Disetujui'): ?>
                                    <i class="fa-solid fa-circle-check"></i>
                                <?php elseif ($row->status === 'Ditolak'): ?>
                                    <i class="fa-solid fa-circle-xmark"></i>
                                <?php else: ?>
                                    <i class="fa-solid fa-clock"></i>
                                <?php endif; ?>

                                <?= e_cuti_table($row->status) ?>
                            </span>
                        </td>
                        <td class="wrap-cell">
                            <?= !empty($row->alasan_ditolak) ? e_cuti_table($row->alasan_ditolak) : '-' ?>
                        </td>
                        <td>
                            <button type="button"
                                class="btn-edit-cuti"
                                data-id="<?= (int) $row->id ?>"
                                data-pegawai-id="<?= (int) $row->karyawan_id ?>"
                                data-nama="<?= e_cuti_table($row->nama) ?>"
                                data-tgl-mulai="<?= e_cuti_table($row->tgl_mulai) ?>"
                                data-tgl-selesai="<?= e_cuti_table($row->tgl_selesai) ?>"
                                data-tipe="<?= e_cuti_table($row->tipe_cuti) ?>"
                                data-alasan="<?= e_cuti_table($row->alasan) ?>"
                                data-status="<?= e_cuti_table($row->status) ?>"
                                data-alasan-ditolak="<?= e_cuti_table($row->alasan_ditolak ?? '') ?>">
                                <i class="fa-solid fa-pen"></i> Edit
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="11" class="cuti-empty">
                        <i class="fa-regular fa-folder-open"></i>
                        Data permohonan cuti tidak ditemukan
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php
$totalPage = (int) ceil($total / $perPage);
$startPage = max(1, $currentPage - 2);
$endPage = min($totalPage, $currentPage + 2);
?>

<?php if ($totalPage > 1): ?>
    <div class="cuti-pagination">
        <?php if ($currentPage > 1): ?>
            <button type="button" class="page-btn" data-page="<?= $currentPage - 1 ?>">
                <i class="fa-solid fa-chevron-left"></i>
            </button>
        <?php endif; ?>

        <?php if ($startPage > 1): ?>
            <button type="button" class="page-btn" data-page="1">1</button>
            <span class="pagination-dots">…</span>
        <?php endif; ?>

        <?php for ($pageNo = $startPage; $pageNo <= $endPage; $pageNo++): ?>
            <button type="button"
                class="page-btn <?= $pageNo == $currentPage ? 'is-active' : '' ?>"
                data-page="<?= $pageNo ?>">
                <?= $pageNo ?>
            </button>
        <?php endfor; ?>

        <?php if ($endPage < $totalPage): ?>
            <span class="pagination-dots">…</span>
            <button type="button" class="page-btn" data-page="<?= $totalPage ?>">
                <?= $totalPage ?>
            </button>
        <?php endif; ?>

        <?php if ($currentPage < $totalPage): ?>
            <button type="button" class="page-btn" data-page="<?= $currentPage + 1 ?>">
                <i class="fa-solid fa-chevron-right"></i>
            </button>
        <?php endif; ?>
    </div>
<?php endif; ?>
