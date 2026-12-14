<table class="rekap-bulanan-table">
    <thead>
        <!-- BARIS 1 : NAMA BULAN -->
        <tr>
            <th rowspan="2" style="white-space:nowrap;">No</th>
            <th rowspan="2" style="white-space:nowrap;">Nama Pegawai</th>
            <th rowspan="2" style="white-space:nowrap;">Status Pegawai</th>

            <?php
            $groupedMonths = [];
            foreach ($dates as $dt) {
                $key = date('Y-m', strtotime($dt));
                $groupedMonths[$key][] = $dt;
            }

            foreach ($groupedMonths as $ym => $list):
                $monthName = date('F Y', strtotime($ym . '-01'));
            ?>
                <th colspan="<?= count($list) ?>" style="text-align:center;">
                    <?= $monthName ?>
                </th>
            <?php endforeach; ?>

            <th rowspan="2">Hadir (hari)</th>
            <th rowspan="2">Telat (H:i)</th>
            <th rowspan="2">Lembur (H:i)</th>
        </tr>

        <!-- BARIS 2 : TANGGAL -->
        <tr>
            <?php foreach ($dates as $date):
                $day = date('w', strtotime($date));
                $cls = $day == 6 ? 'sabtu' : ($day == 0 ? 'minggu' : '');
            ?>
                <th class="date-cell <?= $cls ?>" style="text-align:center;">
                    <?= date('d', strtotime($date)) ?>
                </th>
            <?php endforeach; ?>
        </tr>
    </thead>

    <tbody>
        <?php $no = $offset + 1;
        foreach ($users as $u): ?>
            <tr>
                <td style="white-space: nowrap;"><?= $no++ ?></td>
                <td style="white-space: nowrap;" class="name">
                    <?= htmlspecialchars(!empty($u->nama_asli) ? $u->nama_asli : $u->nama) ?>
                </td>
                <td style="white-space: nowrap; text-align:center;">
                    <?php
                    if (isset($u->status_pegawai) && $u->status_pegawai !== '') {
                        echo htmlspecialchars($u->status_pegawai);
                    } else {
                        echo '-';
                    }
                    ?>
                </td>
                <?php foreach ($dates as $date):

                    $day = date('w', strtotime($date));
                    $cls = $day == 6 ? 'sabtu' : ($day == 0 ? 'minggu' : '');
                    $content = '';

                    // Data cuti untuk tampilan.
                    // cutiStatus berisi Menunggu / Disetujui / Ditolak / Dibatalkan.
                    // Fallback ke $cuti lama supaya view tetap aman.
                    $cutiInfo = null;
                    if (isset($cutiStatus[$u->karyawanid][$date])) {
                        $cutiInfo = $cutiStatus[$u->karyawanid][$date];
                    } elseif (isset($cuti[$u->karyawanid][$date])) {
                        $cutiInfo = array(
                            'kode' => $cuti[$u->karyawanid][$date],
                            'tipe' => '',
                            'status' => 'Disetujui'
                        );
                    }

                    $cutiBadge = '';
                    if ($cutiInfo) {
                        $kodeCuti = strtoupper(isset($cutiInfo['kode']) ? $cutiInfo['kode'] : 'C');
                        $kodeClass = strtolower(preg_replace('/[^a-z0-9]/i', '', $kodeCuti));
                        $tipeCuti = isset($cutiInfo['tipe']) ? trim($cutiInfo['tipe']) : '';
                        $statusCuti = isset($cutiInfo['status']) ? trim($cutiInfo['status']) : 'Menunggu';

                        $statusKey = strtolower($statusCuti);
                        if ($statusKey === 'disetujui') {
                            $statusClass = 'disetujui';
                            $statusLabel = 'Disetujui';
                            $statusIcon = '✓';
                        } elseif ($statusKey === 'ditolak') {
                            $statusClass = 'ditolak';
                            $statusLabel = 'Ditolak';
                            $statusIcon = '✕';
                        } elseif ($statusKey === 'dibatalkan') {
                            $statusClass = 'dibatalkan';
                            $statusLabel = 'Dibatalkan';
                            $statusIcon = '—';
                        } else {
                            $statusClass = 'menunggu';
                            $statusLabel = 'Menunggu';
                            $statusIcon = '⏳';
                        }

                        $titleCuti = trim(($tipeCuti !== '' ? $tipeCuti . ' - ' : '') . $statusLabel);

                        /*
                         * Tampilan dibuat 2 lapis agar tidak membingungkan:
                         * - kode/warna atas = JENIS pengajuan (CT/CS/CI/DL/dll)
                         * - badge bawah = STATUS persetujuan (Menunggu/Disetujui/Ditolak)
                         */
                        $cutiBadge = '<span class="cuti-wrap cuti-' . htmlspecialchars($statusClass, ENT_QUOTES, 'UTF-8') . '" title="'
                            . htmlspecialchars($titleCuti, ENT_QUOTES, 'UTF-8') . '">'
                            . '<span class="cuti-type-row">'
                            . '<span class="status ' . htmlspecialchars($kodeClass, ENT_QUOTES, 'UTF-8') . '">'
                            . htmlspecialchars($kodeCuti, ENT_QUOTES, 'UTF-8')
                            . '</span>'
                            . '</span>'
                            . '<span class="cuti-status-mini ' . htmlspecialchars($statusClass, ENT_QUOTES, 'UTF-8') . '">'
                            . '<span class="cuti-status-icon">' . htmlspecialchars($statusIcon, ENT_QUOTES, 'UTF-8') . '</span>'
                            . htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8')
                            . '</span>'
                            . '</span>';
                    }

                    if (isset($absen[$u->karyawanid][$date])) {

                        $detail = isset($absenDetail[$u->karyawanid][$date]) ? $absenDetail[$u->karyawanid][$date] : array();
                        $jamMasukDetail = !empty($detail['jam_masuk']) ? date('H:i:s', strtotime($detail['jam_masuk'])) : '-';
                        $jamPulangDetail = !empty($detail['jam_pulang']) ? date('H:i:s', strtotime($detail['jam_pulang'])) : '-';
                        $tanggalDetail = date('d-m-Y', strtotime($date));
                        $namaDetail = !empty($u->nama_asli) ? $u->nama_asli : $u->nama;
                        $isTelatDetail = !empty($telatHarian[$u->karyawanid][$date]) ? 'Ya' : 'Tidak';

                        $content = '<button type="button" class="btn-absen-detail"'
                            . ' data-nama="' . htmlspecialchars($namaDetail, ENT_QUOTES, 'UTF-8') . '"'
                            . ' data-tanggal="' . htmlspecialchars($tanggalDetail, ENT_QUOTES, 'UTF-8') . '"'
                            . ' data-jam-masuk="' . htmlspecialchars($jamMasukDetail, ENT_QUOTES, 'UTF-8') . '"'
                            . ' data-jam-pulang="' . htmlspecialchars($jamPulangDetail, ENT_QUOTES, 'UTF-8') . '"'
                            . ' data-telat="' . htmlspecialchars($isTelatDetail, ENT_QUOTES, 'UTF-8') . '">'
                            . '<span class="status hadir">✔</span>';

                        // TELAT → tampil di tanggal yang sama
                        if (!empty($telatHarian[$u->karyawanid][$date])) {
                            $content .= '<br><span class="status telat">T</span>';
                        }

                        // PRIORITAS TAMPILAN:
                        // Kalau tanggal ini sudah ada presensi, tampilkan PRESENSI saja.
                        // Pengajuan cuti pada tanggal yang sama tidak ditampilkan di rekap.
                        $content .= '</button>';
                    } elseif ($cutiBadge !== '') {
                        // Cuti/pengajuan hanya tampil kalau pada tanggal tersebut TIDAK ada presensi.
                        $content = $cutiBadge;
                    }
                ?>
                    <td class="date-cell <?= $cls ?>" style="text-align:center;">
                        <?= $content ?>
                    </td>
                <?php endforeach; ?>

                <td style="text-align:center"><?= $totalHadir[$u->karyawanid] ?? 0 ?></td>
                <td style="text-align:center">
                    <?php
                    $sec = isset($totalTelat[$u->karyawanid]) ? $totalTelat[$u->karyawanid] : '0:00';
                    echo $sec;
                    ?>
                </td>
                <td style="text-align:center">
                    <?php
                    $sec = isset($totalLembur[$u->karyawanid]) ? $totalLembur[$u->karyawanid] : '0:00';
                    echo $sec;
                    ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<!-- LEGEND - dipisah agar JENIS CUTI dan STATUS PERSETUJUAN tidak tertukar -->
<div class="legend legend-modern" style="margin-top:10px;">
    <div class="legend-section">
        <span class="legend-title">Presensi</span>
        <div class="legend-items">
            <span class="badge badge-sabtu">Sabtu</span>
            <span class="badge badge-minggu">Minggu</span>
            <span class="badge badge-hadir">✔ Hadir</span>
            <span class="badge badge-telat">T = Telat</span>
        </div>
    </div>

    <div class="legend-section">
        <span class="legend-title">Jenis Pengajuan</span>
        <div class="legend-items">
            <span class="badge badge-cuti ct">CT = Tahunan</span>
            <span class="badge badge-cuti cm">CM = Melahirkan</span>
            <span class="badge badge-cuti cs">CS = Sakit</span>
            <span class="badge badge-cuti ci">CI = Izin</span>
            <span class="badge badge-cuti ch">CH = Haji</span>
            <span class="badge badge-cuti cu">CU = Umroh</span>
            <span class="badge badge-cuti dl">DL = Dinas Luar</span>
        </div>
    </div>

    <div class="legend-section legend-status-section">
        <span class="legend-title">Status Pengajuan</span>
        <div class="legend-items">
            <span class="badge badge-cuti-status menunggu"><b>⏳</b> Menunggu</span>
            <span class="badge badge-cuti-status disetujui"><b>✓</b> Disetujui</span>
            <span class="badge badge-cuti-status ditolak"><b>✕</b> Ditolak</span>
            <span class="badge badge-cuti-status dibatalkan"><b>—</b> Dibatalkan</span>
        </div>
    </div>
</div>

<?php if ($pagination['total'] > 1): ?>
    <div class="pagination">
        <?php
        $c = $pagination['current'];
        $t = $pagination['total'];
        $r = 2;
        $start = max(1, $c - $r);
        $end   = min($t, $c + $r);
        ?>
        <a href="#" data-page="<?= max(1, $c - 1) ?>" class="<?= $c == 1 ? 'disabled' : '' ?>">‹</a>
        <?php if ($start > 1): ?>
            <a href="#" data-page="1">1</a>
            <?php if ($start > 2): ?><span>…</span><?php endif ?>
        <?php endif ?>
        <?php for ($i = $start; $i <= $end; $i++): ?>
            <a href="#" data-page="<?= $i ?>" class="<?= $i == $c ? 'active' : '' ?>"><?= $i ?></a>
        <?php endfor ?>
        <?php if ($end < $t): ?>
            <?php if ($end < $t - 1): ?><span>…</span><?php endif ?>
            <a href="#" data-page="<?= $t ?>"><?= $t ?></a>
        <?php endif ?>
        <a href="#" data-page="<?= min($t, $c + 1) ?>" class="<?= $c == $t ? 'disabled' : '' ?>">›</a>
    </div>
<?php endif ?>


<style>
    .btn-absen-detail {
        appearance: none;
        border: 0;
        background: transparent;
        cursor: pointer;
        padding: 3px 5px;
        border-radius: 10px;
        min-width: 28px;
        transition: .15s ease;
    }

    .btn-absen-detail:hover {
        background: #e9f8ef;
        box-shadow: 0 0 0 3px rgba(15, 122, 59, .10);
        transform: translateY(-1px);
    }

    .absen-detail-overlay {
        position: fixed;
        inset: 0;
        background: rgba(24, 12, 7, .55);
        z-index: 99999;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 18px;
    }

    .absen-detail-overlay.show {
        display: flex;
    }

    .absen-detail-modal {
        width: min(460px, 96vw);
        background: #fffaf5;
        border-radius: 18px;
        box-shadow: 0 28px 80px rgba(24, 12, 7, .35);
        overflow: hidden;
        border: 1px solid #ead5c3;
    }

    .absen-detail-header {
        padding: 15px 18px;
        background: linear-gradient(135deg, #6f2f10, #8a3f1b);
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .absen-detail-header h3 {
        margin: 0;
        font-size: 15px;
        display: flex;
        align-items: center;
        gap: 9px;
    }

    .absen-detail-close {
        width: 34px;
        height: 34px;
        border-radius: 11px;
        border: 1px solid rgba(255, 255, 255, .28);
        background: rgba(255, 255, 255, .14);
        color: #fff;
        cursor: pointer;
        font-weight: 900;
    }

    .absen-detail-body {
        padding: 18px;
    }

    .absen-detail-name {
        margin: 0 0 4px;
        font-size: 16px;
        color: #32180c;
        font-weight: 900;
        line-height: 1.35;
    }

    .absen-detail-date {
        margin: 0 0 14px;
        color: #7a6254;
        font-size: 12px;
        font-weight: 800;
    }

    .absen-detail-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
        margin-bottom: 10px;
    }

    .absen-detail-card {
        border: 1px solid #ead5c3;
        background: #fff;
        border-radius: 14px;
        padding: 12px;
    }

    .absen-detail-card span {
        display: block;
        color: #7a6254;
        font-size: 11px;
        font-weight: 900;
        margin-bottom: 6px;
    }

    .absen-detail-card b {
        color: #4b240f;
        font-size: 18px;
        font-weight: 900;
    }

    .absen-detail-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 10px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 900;
        border: 1px solid #ead5c3;
        background: #fff6ec;
        color: #4b240f;
    }

    .absen-detail-chip.telat {
        background: #fff7e6;
        color: #d35400;
        border-color: #ffd8a8;
    }

    .absen-detail-chip.tepat {
        background: #e9f8ef;
        color: #0f7a3b;
        border-color: #bae8cb;
    }

    @media (max-width: 520px) {
        .absen-detail-grid {
            grid-template-columns: 1fr;
        }

        .absen-detail-overlay {
            align-items: flex-end;
            padding: 10px;
        }

        .absen-detail-modal {
            border-radius: 18px 18px 0 0;
        }
    }
</style>

<div class="absen-detail-overlay" id="absenDetailOverlay" onclick="closeAbsenDetail(event)">
    <div class="absen-detail-modal" onclick="event.stopPropagation()">
        <div class="absen-detail-header">
            <h3>Detail Absen</h3>
            <button type="button" class="absen-detail-close" onclick="closeAbsenDetail()">
                ×
            </button>
        </div>
        <div class="absen-detail-body">
            <p class="absen-detail-name" id="detailNama">-</p>
            <p class="absen-detail-date" id="detailTanggal">-</p>

            <div class="absen-detail-grid">
                <div class="absen-detail-card">
                    <span>Jam Masuk</span>
                    <b id="detailJamMasuk">-</b>
                </div>
                <div class="absen-detail-card">
                    <span>Jam Pulang</span>
                    <b id="detailJamPulang">-</b>
                </div>
            </div>

            <span class="absen-detail-chip" id="detailStatusTelat">-</span>
        </div>
    </div>
</div>

<script>
    if (typeof window.rekapBulananDetailBound === 'undefined') {
        window.rekapBulananDetailBound = true;

        $(document).on('click', '.btn-absen-detail', function(e) {
            e.preventDefault();

            const nama = $(this).data('nama') || '-';
            const tanggal = $(this).data('tanggal') || '-';
            const jamMasuk = $(this).data('jam-masuk') || '-';
            const jamPulang = $(this).data('jam-pulang') || '-';
            const telat = $(this).data('telat') || 'Tidak';

            $('#detailNama').text(nama);
            $('#detailTanggal').text('Tanggal: ' + tanggal);
            $('#detailJamMasuk').text(jamMasuk);
            $('#detailJamPulang').text(jamPulang);

            if (telat === 'Ya') {
                $('#detailStatusTelat')
                    .removeClass('tepat')
                    .addClass('telat')
                    .text('Terlambat');
            } else {
                $('#detailStatusTelat')
                    .removeClass('telat')
                    .addClass('tepat')
                    .text('Tepat waktu / tidak telat');
            }

            $('#absenDetailOverlay').addClass('show');
        });
    }

    function closeAbsenDetail(event) {
        if (event && event.target && event.target.id !== 'absenDetailOverlay') {
            return;
        }
        $('#absenDetailOverlay').removeClass('show');
    }
</script>
