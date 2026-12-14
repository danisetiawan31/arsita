<?php
function mapCutiByTanggal($cutiList)
{
    $map = [];
    foreach ($cutiList as $c) {
        $start = strtotime($c->tgl_mulai);
        $end   = strtotime($c->tgl_selesai);
        while ($start <= $end) {
            $tgl = date('Y-m-d', $start);
            $map[$tgl] = $c;
            $start = strtotime('+1 day', $start);
        }
    }
    return $map;
}

function kodeCuti($tipe)
{
    switch ($tipe) {
        case 'Izin':
            return 'CI';
        case 'Sakit':
            return 'CS';
        case 'Tahunan':
            return 'CT';
        case 'Melahirkan':
            return 'CM';
        default:
            return 'C';
    }
}
?>
<table>
    <thead>
        <tr>
            <th class="name">No</th>
            <th class="name">Nama Pegawai</th>
            <?php
            $days_in_month = cal_days_in_month(CAL_GREGORIAN, $bulan, $tahun);
            for ($d = 1; $d <= $days_in_month; $d++):
                $tgl = sprintf('%04d-%02d-%02d', $tahun, $bulan, $d);
                $day_name = date('D', strtotime($tgl));
                $class = ($day_name == 'Sat') ? 'sabtu' : (($day_name == 'Sun') ? 'minggu' : '');
            ?>
                <th class="name <?= $class ?>"><?= $d ?></th>
            <?php endfor; ?>
            <th class="name" style="text-align: center;">Jumlah Hari</th>
        </tr>

    </thead>
    <tbody>
        <?php
        $start_no = ($page - 1) * $limit + 1;
        for ($i = 0; $i < count($karyawan); $i++):
            $k = $karyawan[$i];
            $cutiByDate = mapCutiByTanggal($k->cuti ?? []);

            // Ambil semua jadwal karyawan dalam bulan ini
            $jadwalByDate = [];
            for ($d = 1; $d <= $days_in_month; $d++) {
                $tgl = sprintf('%04d-%02d-%02d', $tahun, $bulan, $d);
                $jadwal_hari = $this->Jadwal_model->get_jadwal_harian($k->karyawanid, $tgl);
                if ($jadwal_hari) {
                    $jadwalByDate[$tgl] = $jadwal_hari;
                }
            }
        ?>
            <tr>
                <td class="name"><?= $start_no++ ?></td>
                <td class="name"><?= html_escape($k->nama_asli) ?></td>
                <?php
                for ($d = 1; $d <= $days_in_month; $d++):
                    $tgl = sprintf('%04d-%02d-%02d', $tahun, $bulan, $d);
                    $jadwal_hari = $jadwalByDate[$tgl] ?? null;
                    $shift_class = $jadwal_hari ? 'shift' . $jadwal_hari->shift : '';
                ?>
                    <td class="status <?= $shift_class ?>">
                        <?php if (isset($cutiByDate[$tgl])):
                            $c = $cutiByDate[$tgl];
                        ?>
                            <span class="badge-cuti badge-<?= strtolower(kodeCuti($c->tipe_cuti)) ?>"
                                title="<?= html_escape(($c->tipe_cuti ?? '') . ' | ' . ($c->alasan ?? '')) ?>">
                                <?= html_escape(kodeCuti($c->tipe_cuti)) ?>
                            </span>

                        <?php elseif ($jadwal_hari): ?>
                            <span class="jadwal-check">✓</span>
                            <button class="btnEditJadwal"
                                data-id="<?= (int) $jadwal_hari->id ?>"
                                title="Edit jadwal"
                                aria-label="Edit jadwal"
                                style="border:none;background:none;cursor:pointer;">
                                ✏️
                            </button>

                        <?php else: ?>
                            <span class="jadwal-empty">-</span>
                        <?php endif; ?>
                    </td>
                <?php endfor; ?>
                <td class="text-center jumlah-hari"
                    data-karyawan-id="<?= (int) $k->karyawanid ?>">
                    <span class="loading">...</span>
                </td>
            </tr>
        <?php endfor; ?>
    </tbody>
</table>

<div class="pagination">
    <?php
    $total_page = ceil($total_karyawan / $limit);
    $page_range = 2;

    // Prev
    if ($page > 1):
    ?>
        <a href="#" data-page="<?= $page - 1 ?>">« Prev</a>
    <?php endif; ?>

    <!-- Halaman pertama -->
    <?php if ($page > $page_range + 1): ?>
        <a href="#" data-page="1">1</a>
        <?php if ($page > $page_range + 2): ?><span>…</span><?php endif; ?>
    <?php endif; ?>

    <!-- Range tengah -->
    <?php
    $start = max($page - $page_range, 1);
    $end = min($page + $page_range, $total_page);
    for ($p = $start; $p <= $end; $p++):
    ?>
        <a href="#" data-page="<?= $p ?>" class="<?= $p == $page ? 'active' : '' ?>"><?= $p ?></a>
    <?php endfor; ?>

    <!-- Halaman terakhir -->
    <?php if ($page + $page_range < $total_page): ?>
        <?php if ($page + $page_range + 1 < $total_page): ?><span>…</span><?php endif; ?>
        <a href="#" data-page="<?= $total_page ?>"><?= $total_page ?></a>
    <?php endif; ?>

    <!-- Next -->
    <?php if ($page < $total_page): ?>
        <a href="#" data-page="<?= $page + 1 ?>">Next »</a>
    <?php endif; ?>
</div>
