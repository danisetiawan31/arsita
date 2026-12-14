<div class="table-responsive">
    <table class="min-w-full border">
        <thead>
            <tr>
                <th>No</th>
                <th>Karyawan</th>
                <th>Divisi</th>
                <th>Tanggal</th>
                <th>Jam Masuk</th>
                <th>Jam Pulang</th>
                <th>Keterangan</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($rows)):
                $no = ($currentPage - 1) * $perPage + 1;
                foreach ($rows as $r): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td class="manual-name">
                            <?= htmlspecialchars(!empty($r->nama_asli) ? $r->nama_asli : $r->nama) ?>
                        </td>
                        <td><?= htmlspecialchars($r->namadiv) ?></td>
                        <td>
                            <span class="manual-date">
                                <?= $r->tanggal ? date('d-m-Y', strtotime($r->tanggal)) : '-' ?>
                            </span>
                        </td>
                        <td>
                            <span class="manual-time">
                                <?= $r->jam_masuk ? date('H:i', strtotime($r->jam_masuk)) : '-' ?>
                            </span>
                        </td>
                        <td>
                            <span class="manual-time">
                                <?= $r->jam_pulang ? date('H:i', strtotime($r->jam_pulang)) : '-' ?>
                            </span>
                        </td>
                        <td>
                            <span class="manual-note">
                                <?= htmlspecialchars($r->keterangan) ?>
                            </span>
                        </td>
                        <td>
                            <button class="btn-edit px-2 py-1 bg-yellow-400 hover:bg-yellow-500 text-white rounded"
                                data-karyawan-id="<?= $r->karyawan_id ?>"
                                data-nama="<?= htmlspecialchars($r->nama) ?>"
                                data-tanggal="<?= $r->tanggal ?>"
                                data-jam-masuk="<?= $r->jam_masuk ? date('H:i', strtotime($r->jam_masuk)) : '' ?>"
                                data-jam-pulang="<?= $r->jam_pulang ? date('H:i', strtotime($r->jam_pulang)) : '' ?>"
                                data-keterangan="<?= htmlspecialchars($r->keterangan) ?>">
                                Edit
                            </button>
                        </td>
                    </tr>
                <?php endforeach;
            else: ?>
                <tr>
                    <td colspan="8" class="text-center">Data tidak ditemukan</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>
<!-- PAGINATION -->
<?php
$totalPage = ceil($total / $perPage);
$currentPage = $currentPage ?? 1;
$range = 2; // jumlah tombol sebelum & sesudah halaman aktif
?>

<div class="manual-pagination mt-4 flex flex-wrap justify-end items-center space-x-1">
    <!-- Prev -->
    <button class="page-btn <?= $currentPage == 1 ? 'disabled' : '' ?>"
        data-page="<?= max(1, $currentPage - 1) ?>" <?= $currentPage == 1 ? 'disabled' : '' ?>>
        Prev
    </button>

    <!-- Tombol 1 dan ellipsis awal -->
    <?php if ($currentPage > $range + 2): ?>
        <button class="page-btn" data-page="1">1</button>
        <span>…</span>
    <?php endif; ?>

    <!-- Tombol di sekitar halaman aktif -->
    <?php
    $start = max(1, $currentPage - $range);
    $end   = min($totalPage, $currentPage + $range);
    for ($i = $start; $i <= $end; $i++):
        $activeClass = $i == $currentPage ? 'active' : '';
    ?>
        <button class="page-btn <?= $activeClass ?>" data-page="<?= $i ?>">
            <?= $i ?>
        </button>
    <?php endfor; ?>

    <!-- Ellipsis akhir dan tombol terakhir -->
    <?php if ($currentPage < $totalPage - $range - 1): ?>
        <span>…</span>
        <button class="page-btn" data-page="<?= $totalPage ?>"><?= $totalPage ?></button>
    <?php endif; ?>

    <!-- Next -->
    <button class="page-btn <?= $currentPage == $totalPage ? 'disabled' : '' ?>"
        data-page="<?= min($totalPage, $currentPage + 1) ?>" <?= $currentPage == $totalPage ? 'disabled' : '' ?>>
        Next
    </button>
</div>

<script>
    $('.page-btn').on('click', function() {
        let page = $(this).data('page');

        // ===== Highlight halaman aktif secara dinamis =====
        $('.page-btn').removeClass('active');
        $(this).addClass('active');

        showLoading();
        $.get('<?= base_url("admin/presensi_manual/search") ?>', {
            tgl_awal: $('#tgl_awal').val(),
            tgl_akhir: $('#tgl_akhir').val(),
            divisi: $('#divisi').val(),
            pegawai: $('#pegawai').val(),
            page: page
        }, function(res) {
            $('#tableArea').html(res);
        }).always(function() {
            hideLoading();
        });
    });
</script>
