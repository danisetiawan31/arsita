<?php
$current_page = $current_page ?? 1;
$per_page     = $per_page ?? 10;
$total_pages  = $total_pages ?? 1;

$start_no = ($current_page - 1) * $per_page + 1;
$no = $start_no;
$params = $_GET;
?>

<div class="table-wrapper">
    <h3>Fake GPS Logs</h3>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Karyawan</th>
                <th>Device</th>
                <th>Score</th>
                <th>Reasons</th>
                <th>Lat</th>
                <th>Lng</th>
                <th>Accuracy</th>
                <th>Provider</th>
                <th>IP</th>
                <th>Created At</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($logs)): ?>
                <tr>
                    <td colspan="11" align="center">Data tidak ditemukan</td>
                </tr>
            <?php else: ?>
                <?php foreach ($logs as $row): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td>
                            <span class="fake-name">
                                <?= isset($karyawan_map[$row->karyawan_id]) ? htmlspecialchars($karyawan_map[$row->karyawan_id]) : '-' ?>
                            </span>
                        </td>
                        <td>
                            <span class="fake-code"><?= htmlspecialchars($row->device_id) ?></span>
                        </td>
                        <td>
                            <span class="fake-score <?= ((int) $row->score >= 4) ? 'score-danger' : '' ?>">
                                <?= htmlspecialchars($row->score) ?>
                            </span>
                        </td>
                        <td>
                            <span class="fake-reason"><?= htmlspecialchars($row->reasons) ?></span>
                        </td>
                        <td>
                            <span class="fake-coordinate"><?= htmlspecialchars($row->lat) ?></span>
                        </td>
                        <td>
                            <span class="fake-coordinate"><?= htmlspecialchars($row->lng) ?></span>
                        </td>
                        <td>
                            <span class="fake-chip"><?= htmlspecialchars($row->accuracy) ?></span>
                        </td>
                        <td>
                            <span class="fake-provider"><?= htmlspecialchars(strtoupper($row->provider)) ?></span>
                        </td>
                        <td>
                            <span class="fake-code"><?= htmlspecialchars($row->ip_address) ?></span>
                        </td>
                        <td>
                            <span class="fake-date"><?= date('d-m-Y H:i', strtotime($row->created_at)) ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
    <div class="pagination-container" style="text-align:center; margin-top:15px;">
        <?php if ($current_page > 1):
            $params['page'] = $current_page - 1; ?>
            <a class="prev" href="<?= site_url('admin/fake_gps_logs/index?' . http_build_query($params)) ?>">‹ Prev</a>
        <?php endif; ?>

        <?php
        $start = max(1, $current_page - 2);
        $end   = min($total_pages, $current_page + 2);

        if ($start > 1) {
            $params['page'] = 1;
            echo '<a href="' . site_url('admin/fake_gps_logs/index?' . http_build_query($params)) . '">1</a>';
            if ($start > 2) echo '<span>...</span>';
        }

        for ($i = $start; $i <= $end; $i++) {
            $params['page'] = $i;
            if ($i == $current_page) {
                echo '<span class="current" style="padding:6px 12px; background:#2563eb; color:white; border-radius:4px;">' . $i . '</span>';
            } else {
                echo '<a href="' . site_url('admin/fake_gps_logs/index?' . http_build_query($params)) . '" style="padding:6px 12px; margin:2px; border:1px solid #ccc; border-radius:4px;">' . $i . '</a>';
            }
        }

        if ($end < $total_pages) {
            $params['page'] = $total_pages;
            if ($end < $total_pages - 1) echo '<span>...</span>';
            echo '<a href="' . site_url('admin/fake_gps_logs/index?' . http_build_query($params)) . '" style="padding:6px 12px; margin:2px; border:1px solid #ccc; border-radius:4px;">' . $total_pages . '</a>';
        }

        if ($current_page < $total_pages) {
            $params['page'] = $current_page + 1;
            echo '<a class="next" href="' . site_url('admin/fake_gps_logs/index?' . http_build_query($params)) . '">Next ›</a>';
        }
        ?>
    </div>
<?php endif; ?>
