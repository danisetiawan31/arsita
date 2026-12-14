<table>
    <thead>
        <tr>
            <th width="50">No</th>
            <th>Nama Pegawai</th>
            <th>Divisi</th>
            <th>Device ID</th>
            <th>User Agent</th>
            <th width="120">Aksi</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($devices)): ?>
            <?php $no = 1 + (($pagination['current'] - 1) * 10);
            foreach ($devices as $d): ?>
                <tr>
                    <td><?= $no++ ?></td>
                    <td class="name"><?= htmlspecialchars($d->nama) ?></td>
                    <td><?= htmlspecialchars($d->namadiv) ?></td>
                    <td><code><?= htmlspecialchars($d->device_id) ?></code></td>
                    <td><code><?= htmlspecialchars($d->user_agent) ?></code></td>
                    <td>
                        <?php if ($d->device_id === '-'): ?>
                            -
                        <?php else: ?>
                            <form method="post" action="<?= site_url('admin/device/reset/' . (int) $d->karyawan_id) ?>" style="display:inline;" onsubmit="return confirm('Reset device karyawan ini?')">
                                <?php if (isset($this->security)): ?>
                                    <input type="hidden" name="<?= htmlspecialchars($this->security->get_csrf_token_name(), ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($this->security->get_csrf_hash(), ENT_QUOTES, 'UTF-8') ?>">
                                <?php endif; ?>
                                <button type="submit" class="btn-reset" style="border:none; cursor:pointer;">Reset</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach ?>
        <?php else: ?>
            <tr>
                <td colspan="6">Tidak ada device terdaftar</td>
            </tr>
        <?php endif ?>
    </tbody>
</table>
<?php if ($pagination['total'] > 1): ?>
    <div class="pagination">

        <?php
        $current = $pagination['current'];
        $total   = $pagination['total'];
        $range   = 5;

        $start = max(1, $current - $range);
        $end   = min($total, $current + $range);
        ?>

        <a href="#"
            class="page-link <?= $current == 1 ? 'disabled' : '' ?>"
            data-page="<?= $current - 1 ?>">« Prev</a>

        <?php if ($start > 1): ?>
            <a href="#" class="page-link" data-page="1">1</a>
            <?php if ($start > 2): ?>
                <span class="page-gap">…</span>
            <?php endif; ?>
        <?php endif; ?>

        <?php for ($i = $start; $i <= $end; $i++): ?>
            <a href="#"
                class="page-link <?= $i == $current ? 'active' : '' ?>"
                data-page="<?= $i ?>"><?= $i ?></a>
        <?php endfor; ?>

        <?php if ($end < $total): ?>
            <?php if ($end < $total - 1): ?>
                <span class="page-gap">…</span>
            <?php endif; ?>
            <a href="#" class="page-link" data-page="<?= $total ?>"><?= $total ?></a>
        <?php endif; ?>

        <a href="#"
            class="page-link <?= $current == $total ? 'disabled' : '' ?>"
            data-page="<?= $current + 1 ?>">Next »</a>

    </div>
<?php endif; ?>
