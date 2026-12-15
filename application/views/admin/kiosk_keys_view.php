<?php defined('BASEPATH') or exit('No direct script access allowed');
$csrf = '<input type="hidden" name="' . html_escape($this->security->get_csrf_token_name())
    . '" value="' . html_escape($this->security->get_csrf_hash()) . '">';
$time = function ($value) { return $value ? date('d-m-Y H:i', strtotime($value)) : '-'; };
$rows = function (array $kiosks) use ($csrf, $time) {
    foreach ($kiosks as $k) {
        $on = (int) $k->is_active === 1; ?>
        <tr class="<?= $on ? '' : 'off' ?>">
            <td><?= html_escape($k->name) ?></td>
            <td><?= $on ? 'Aktif' : 'Nonaktif' ?></td>
            <td><?= $time($k->created_at) ?></td>
            <td><?= $time($k->last_used_at) ?></td>
            <td>
                <?php if ($on && !empty($k->location_id)): ?>
                    <form method="post" action="<?= base_url('index.php/admin/kiosk_keys/activate_here/' . (int) $k->id) ?>"
                          onsubmit="return confirm('Jadikan browser ini layar QR? Anda akan keluar dari akun admin di PC ini.');">
                        <?= $csrf ?>
                        <button type="submit" class="light">Pakai PC ini sebagai layar</button>
                    </form>
                <?php endif; ?>
                <form method="post" action="<?= base_url('index.php/admin/kiosk_keys/set_active/' . (int) $k->id) ?>"
                      <?php if ($on): ?>onsubmit="return confirm('Cabut kunci ini? Layar yang memakainya kembali ke Aktivasi Layar.');"<?php endif; ?>>
                    <?= $csrf ?>
                    <input type="hidden" name="active" value="<?= $on ? '0' : '1' ?>">
                    <button type="submit" class="<?= $on ? 'danger' : '' ?>"><?= $on ? 'Cabut' : 'Aktifkan' ?></button>
                </form>
            </td>
        </tr>
    <?php }
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kunci Layar Live QR</title>
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <style>
        body { margin: 0; font-family: system-ui, Arial, sans-serif; background: #f7efe7; color: #35190c; }
        header { background: #653a22; color: #fff; padding: 16px 24px; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px; }
        header h1 { margin: 0; font-size: 19px; }
        header a { color: #fff; margin-left: 16px; }
        main { max-width: 900px; margin: 24px auto; padding: 0 16px; }
        section { background: #fff; border-radius: 12px; padding: 18px 20px; margin-bottom: 18px; box-shadow: 0 4px 16px rgba(78, 38, 13, .08); }
        h2 { margin: 0 0 10px; font-size: 16px; }
        .bar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        p, li { font-size: 14px; line-height: 1.55; }
        input[type=text], input[type=number] { padding: 9px 12px; border: 1px solid #d9c3b0; border-radius: 8px; min-width: 150px; }
        button { padding: 8px 14px; border: 0; border-radius: 8px; background: #653a22; color: #fff; font-weight: bold; cursor: pointer; }
        button.light { background: #f2dfcc; color: #653a22; }
        button.danger { background: #b23b2e; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; margin-bottom: 12px; }
        th, td { text-align: left; padding: 9px 6px; border-bottom: 1px solid #efe2d6; vertical-align: middle; }
        td form { display: inline; }
        .off { color: #9a8578; }
        .tag { font-size: 12px; background: #efe2d6; border-radius: 6px; padding: 2px 8px; margin-left: 8px; font-weight: normal; }
        .note { background: #fff4d6; border: 1px solid #f0d48a; }
        .key { display: block; font: 600 26px monospace; letter-spacing: 3px; background: #f7efe7; padding: 12px; border-radius: 8px; user-select: all; }
        .scroll { overflow-x: auto; }
        #newLocation { display: none; margin-top: 14px; }
        #newLocation label { display: inline-block; margin: 0 10px 8px 0; font-size: 13px; }
        #newLocation input { display: block; margin-top: 3px; }
    </style>
</head>
<body>
    <header>
        <h1>Kunci Layar Live QR</h1>
        <div>
            <a href="<?= base_url('index.php/admin/dashboard') ?>">Dashboard</a>
            <a href="<?= base_url('index.php/admin/liveqr') ?>">Live QR</a>
        </div>
    </header>
    <main>
        <?php if (!$ready): ?>
            <section class="note"><p><strong>Database belum diperbarui.</strong> Jalankan <code>php index.php migrate run</code> di folder aplikasi, lalu muat ulang halaman ini.</p></section>
        <?php endif; ?>

        <?php if (!$require_key): ?>
            <section class="note">
                <p><strong>Kunci belum diwajibkan.</strong> Siapa pun yang mengetahui alamat layar dapat menampilkan QR,
                    dan mencabut kunci belum menghentikan layar. Untuk mewajibkan kunci: pasang kunci di setiap layar,
                    lalu hapus baris <code>$config['liveqr_require_key'] = false;</code> di
                    <code>application/config/qr_config.php</code>.</p>
            </section>
        <?php endif; ?>

        <?php if ($message): ?>
            <section><p><?= html_escape($message) ?></p></section>
        <?php endif; ?>

        <?php if ($new_key): ?>
            <section class="note">
                <h2>Kunci untuk "<?= html_escape($new_key['name']) ?>" di <?= html_escape($new_key['location']) ?></h2>
                <span class="key"><?= html_escape($new_key['key']) ?></span>
                <p>Salin sekarang: kunci ini <strong>hanya ditampilkan sekali</strong>. Kunci hanya berlaku untuk lokasi ini.</p>
            </section>
        <?php endif; ?>

        <section>
            <div class="bar">
                <h2 style="margin:0">Lokasi presensi</h2>
                <button type="button" onclick="var f = document.getElementById('newLocation'); f.style.display = f.style.display === 'block' ? 'none' : 'block';">Tambah lokasi baru</button>
            </div>
            <form id="newLocation" method="post" action="<?= base_url('index.php/admin/kiosk_keys/add_location') ?>">
                <?= $csrf ?>
                <label>Nama lokasi<input type="text" name="name" maxlength="150" required></label>
                <label>Latitude<input type="number" name="lat" step="any" min="-90" max="90" required></label>
                <label>Longitude<input type="number" name="lng" step="any" min="-180" max="180" required></label>
                <label>Radius (meter)<input type="number" name="radius" min="1" max="5000" value="100" required></label>
                <button type="submit">Simpan lokasi</button>
            </form>
        </section>

        <?php foreach ($locations as $loc): $own = isset($by_location[(int) $loc->id]) ? $by_location[(int) $loc->id] : []; $active = (int) $loc->is_active === 1; ?>
            <section>
                <h2><?= html_escape($loc->name) ?><?php if (!$active): ?><span class="tag">lokasi nonaktif</span><?php endif; ?></h2>
                <div class="scroll">
                    <table>
                        <tr><th>Layar</th><th>Status</th><th>Dibuat</th><th>Terakhir diaktifkan</th><th>Tindakan</th></tr>
                        <?php if (!$own): ?><tr><td colspan="5" class="off">Belum ada kunci untuk lokasi ini.</td></tr><?php endif; ?>
                        <?php $rows($own); ?>
                    </table>
                </div>
                <?php if ($active): ?>
                    <form method="post" action="<?= base_url('index.php/admin/kiosk_keys/create') ?>">
                        <?= $csrf ?>
                        <input type="hidden" name="location_id" value="<?= (int) $loc->id ?>">
                        <input type="text" name="name" maxlength="100" placeholder="Nama layar, mis. Layar 1" required>
                        <button type="submit">Buat kunci</button>
                    </form>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

        <?php if ($orphans): ?>
            <section>
                <h2>Tanpa lokasi <span class="tag">kunci lama</span></h2>
                <p>Kunci ini tidak terikat ke lokasi yang ada sehingga tidak bisa dipakai. Cabut, lalu buat kunci baru di lokasinya.</p>
                <div class="scroll">
                    <table>
                        <tr><th>Layar</th><th>Status</th><th>Dibuat</th><th>Terakhir diaktifkan</th><th>Tindakan</th></tr>
                        <?php $rows($orphans); ?>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <section>
            <h2>Cara mengaktifkan layar</h2>
            <ol>
                <li>Pilih lokasinya, beri nama layar, lalu <strong>Buat kunci</strong>. Salin kunci 8 karakter itu.</li>
                <li>Di PC layar, buka alamat Live QR dan ketik kuncinya. Atau masuk sebagai admin di PC itu dan pilih <strong>Pakai PC ini sebagai layar</strong>.</li>
                <li>Layar hanya menampilkan QR untuk lokasi kuncinya. Jika kunci dicabut, layar kembali ke <strong>Aktivasi Layar</strong>.</li>
            </ol>
            <p>Layar meminta kunci lagi setelah 30 hari, atau jika data browser dihapus. Mengubah <code>qr_secret</code> membuat semua kunci tidak berlaku.</p>
        </section>
    </main>
</body>
</html>
