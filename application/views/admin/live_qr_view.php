<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Live QR Presensi</title>
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">

    <style>
        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #f1f5f9;

            background:
                linear-gradient(rgba(255, 255, 255, 0.15),
                    rgba(255, 255, 255, 0.15)),
                url('../../assets/image/bg-liveqr.webp');

            background-repeat: repeat;
        }

        /* ===== HEADER ===== */
        .header {
            /* background: #2563eb; */
            background: #653a22;
            color: #fff;
            padding: 14px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header h1 {
            margin: 0;
            font-size: 20px;
        }

        .header .admin {
            font-size: 14px;
        }

        /* ===== MAIN ===== */
        .container {
            display: flex;
            justify-content: center;
            margin-top: 40px;
        }

        .card {
            background: #fff;
            padding: 24px 30px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, .1);
            text-align: center;
            width: 380px;
        }

        .card h2 {
            margin-top: 0;
            margin-bottom: 14px;
        }

        /* ===== SELECT ===== */
        select {
            width: 100%;
            padding: 10px;
            border-radius: 8px;
            border: 1px solid #ccc;
            font-size: 15px;
            margin-bottom: 18px;
        }

        /* ===== QR ===== */
        /* #qrimg {
            width: 280px;
            height: 280px;
            border: 6px solid #e5e7eb;
            border-radius: 12px;
        } */

        #qrimg {
            width: 100%;
            height: 100%;
            border-radius: 8px;
            object-fit: contain;
        }

        #info {
            margin-top: 12px;
            font-weight: bold;
            color: #dc2626;
        }

        /* ===== FOOTER BTN ===== */
        .footer {
            margin-top: 18px;
        }

        .footer a {
            color: #2563eb;
            text-decoration: none;
            font-weight: bold;
        }

        .footer a:hover {
            text-decoration: underline;
        }

        /* ===== LOADER QR ===== */
        .qr-wrapper {
            width: 280px;
            height: 280px;
            border: 6px solid #e5e7eb;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f9fafb;
            margin: 0 auto;
        }

        .qr-loader {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            color: #9ca3af;
            animation: pulse 1.4s ease-in-out infinite;
        }

        .qr-loader i {
            font-size: 48px;
        }

        .qr-loader span {
            font-size: 14px;
            font-weight: bold;
        }

        @keyframes pulse {
            0% {
                opacity: .4;
            }

            50% {
                opacity: 1;
            }

            100% {
                opacity: .4;
            }
        }
        .menu-btn {
            background: none;
            border: 0;
            padding: 0;
            color: #fff;
            font: inherit;
            text-decoration: underline;
            cursor: pointer;
        }

        #pwModal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 50;
            background: rgba(15, 23, 42, .6);
            align-items: center;
            justify-content: center;
        }

        #pwModal form {
            background: #fff;
            border-radius: 12px;
            padding: 22px;
            width: min(92vw, 340px);
            box-sizing: border-box;
        }

        #pwModal h3 {
            margin: 0 0 6px;
        }

        #pwModal p {
            margin: 0 0 12px;
            font-size: 13px;
            color: #475569;
        }

        #pwModal input {
            width: 100%;
            box-sizing: border-box;
            padding: 10px 12px;
            margin-bottom: 10px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
        }

        #pwModal .row {
            display: flex;
            gap: 8px;
            justify-content: flex-end;
        }

        #pwModal button {
            padding: 9px 14px;
            border: 0;
            border-radius: 8px;
            background: #653a22;
            color: #fff;
            font-weight: bold;
            cursor: pointer;
        }

        #pwModal button[type=button] {
            background: #e2e8f0;
            color: #334155;
        }

        #pwError {
            color: #b91c1c;
            font-size: 13px;
            min-height: 18px;
            margin-bottom: 6px;
        }
    </style>
</head>

<body>

    <!-- ===== HEADER ===== -->
    <div class="header">
        <h1>📡 Live QR Presensi</h1>
        <div class="admin">
            👤 <?= html_escape($display_name ?? ($this->session->userdata('admin_name') ?: 'Live QR')) ?> |
            <?php if (($auth_mode ?? 'admin') === 'kiosk'): ?>
                <button type="button" class="menu-btn" onclick="askPassword('leave', 'Keluar dari mode layar')">Keluar Kiosk</button>
            <?php elseif (($auth_mode ?? 'admin') === 'admin'): ?>
                <button type="button" class="menu-btn" onclick="askPassword('keys', 'Buka Kelola Kunci')">Kelola Kunci</button> |
                <button type="button" class="menu-btn" onclick="askPassword('logout', 'Logout')">Logout</button>
            <?php endif; ?>
        </div>
    </div>

    <!-- ===== CONTENT ===== -->
    <div class="container">
        <div class="card">

            <h2>Pilih Lokasi</h2>

            <select id="locationSelect">
                <?php if (($auth_mode ?? 'admin') !== 'kiosk'): ?>
                    <option value="">-- Pilih Lokasi --</option>
                <?php endif; ?>
                <?php foreach ($locations as $l): ?>
                    <option value="<?= $l->id ?>">
                        <?= htmlspecialchars($l->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <!-- <img id="qrimg" src="" alt="QR Code"> -->
            <div class="qr-wrapper">
                <img id="qrimg"
                    src=""
                    alt="QR Code"
                    style="width:100%;height:100%;border-radius:8px;display:none;">
            </div>

            <div id="info">Memuat QR...</div>


        </div>
    </div>

    <!-- ===== PASSWORD PROMPT for the buttons in the header ===== -->
    <div id="pwModal">
        <form id="pwForm" autocomplete="off">
            <h3 id="pwTitle"></h3>
            <p><?= ($auth_mode ?? 'admin') === 'kiosk'
                    ? 'Masukkan username dan password admin.'
                    : 'Masukkan kembali password akun Anda.' ?></p>
            <?php if (($auth_mode ?? 'admin') === 'kiosk'): ?>
                <input type="text" id="pwUser" placeholder="Username admin" autocomplete="off">
            <?php endif; ?>
            <input type="password" id="pwPass" placeholder="Password" autocomplete="off" required>
            <div id="pwError"></div>
            <div class="row">
                <button type="button" onclick="closePassword()">Batal</button>
                <button type="submit">Lanjut</button>
            </div>
        </form>
    </div>

    <script src="<?= base_url('assets/vendor/qrcode/qrcode.min.js') ?>"></script>
    <script>
        // This screen runs unattended: it must come back by itself after a network
        // outage, a server restart, a page reload or a PC restart.
        const TOKEN_URL = '<?= base_url("index.php/admin/liveqr/token/") ?>';
        const CHECK_URL = '<?= base_url("index.php/admin/liveqr/check_nonce/") ?>';
        const LOCATION_KEY = 'arsita_liveqr_location';
        const RETRY_MS = 3000;
        const TIMEOUT_MS = 8000;

        const select = document.getElementById('locationSelect');
        const img = document.getElementById('qrimg');
        const info = document.getElementById('info');

        let currentNonce = null;
        let currentExp = 0;
        let retryAt = 0;
        let isGenerating = false;
        let isChecking = false;

        async function request(url) {
            const abort = new AbortController();
            const timer = setTimeout(() => abort.abort(), TIMEOUT_MS);
            try {
                const r = await fetch(url, { cache: 'no-store', signal: abort.signal });
                if (r.status === 401) {
                    location.reload();
                }
                return await r.json();
            } finally {
                clearTimeout(timer);
            }
        }

        // never leave an expired code on screen for staff to scan
        function showProblem(text) {
            retryAt = Date.now() + RETRY_MS;
            if (!currentExp || Date.now() >= currentExp) {
                img.style.display = 'none';
            }
            info.innerText = text;
        }

        async function generateQR() {
            const locationId = select.value;

            // 🔹 sebelum pilih lokasi
            if (!locationId) {
                img.style.display = 'none';
                info.innerText = 'Pilih lokasi untuk menampilkan QR';
                return;
            }
            if (isGenerating) return;
            isGenerating = true;

            try {
                const j = await request(TOKEN_URL + locationId);
                if (locationId !== select.value) return;   // changed meanwhile: the next tick redoes it
                if (!j.status) {
                    showProblem('Gagal generate QR, mencoba lagi...');
                    return;
                }

                var qr = qrcode(0, 'M');
                qr.addData(String(j.qr_url));
                qr.make();
                img.src = qr.createDataURL(8, 2);
                img.style.display = 'block';

                currentNonce = j.nonce;
                currentExp = j.exp * 1000;
                info.innerText = 'Kadaluarsa: ' + new Date(currentExp).toLocaleTimeString();

            } catch (e) {
                console.error(e);
                showProblem('Koneksi terputus. Menyambung kembali...');
            } finally {
                isGenerating = false;
            }
        }

        // drop the current code and ask for a new one now
        function renew() {
            currentNonce = null;
            currentExp = 0;
            retryAt = 0;
            generateQR();
        }

        async function checkCurrent() {
            if (!currentNonce || isGenerating || isChecking) return;
            isChecking = true;

            try {
                const j = await request(CHECK_URL + currentNonce);
                if (j.used || j.expired) {
                    console.log(j.used ? 'QR USED → regenerate' : 'QR EXPIRED → regenerate');
                    renew();
                }
            } catch (e) {
                console.error(e);
            } finally {
                isChecking = false;
            }
        }

        // 🔹 ganti lokasi → QR baru, dan diingat untuk berikutnya
        select.addEventListener('change', () => {
            localStorage.setItem(LOCATION_KEY, select.value);
            img.style.display = 'none';
            renew();
        });

        // 🔹 pulihkan lokasi terakhir; jika hanya ada satu lokasi, pakai itu
        const saved = localStorage.getItem(LOCATION_KEY);
        if (saved && [...select.options].some(o => o.value === saved)) {
            select.value = saved;
        } else if (select.options.length === 2) {
            select.selectedIndex = 1;
        }
        generateQR();

        // 🔹 tidak ada QR yang masih berlaku → minta lagi sampai berhasil
        setInterval(() => {
            if (select.value && Date.now() >= retryAt && (!currentExp || Date.now() >= currentExp)) {
                generateQR();
            }
        }, 500);

        // 🔹 cek nonce dipakai
        setInterval(checkCurrent, 1000);

        window.addEventListener('online', () => { retryAt = 0; });

        // 🔹 tombol di header meminta password dulu (kecuali pilihan lokasi)
        let pendingAction = '';
        const pwModal = document.getElementById('pwModal');

        function askPassword(action, title) {
            pendingAction = action;
            document.getElementById('pwTitle').innerText = title;
            document.getElementById('pwError').innerText = '';
            document.getElementById('pwPass').value = '';
            pwModal.style.display = 'flex';
            (document.getElementById('pwUser') || document.getElementById('pwPass')).focus();
        }

        function closePassword() {
            pwModal.style.display = 'none';
            pendingAction = '';
        }

        document.getElementById('pwForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const error = document.getElementById('pwError');
            error.innerText = '';
            try {
                // the page can stay open for days, so ask for a current CSRF token
                const t = await request('<?= base_url("index.php/admin/liveqr/csrf") ?>');
                const body = new FormData();
                body.append(t.name, t.hash);
                body.append('action', pendingAction);
                body.append('password', document.getElementById('pwPass').value);
                const user = document.getElementById('pwUser');
                if (user) body.append('username', user.value);
                const r = await fetch('<?= base_url("index.php/admin/liveqr/confirm") ?>', { method: 'POST', body: body, cache: 'no-store' });
                const j = await r.json();
                if (j.ok) {
                    location.href = j.redirect;
                    return;
                }
                error.innerText = j.message || 'Gagal.';
                document.getElementById('pwPass').value = '';
            } catch (err) {
                error.innerText = 'Tidak bisa terhubung. Coba lagi.';
            }
        });

        // 🔹 reload saat offline / server mati: halaman tunggu yang mencoba lagi sendiri
        if ('serviceWorker' in navigator) {
            const scope = location.pathname.replace(/(\/index)?\/?$/, '');
            navigator.serviceWorker.register(scope + '/sw', { scope: scope }).catch(e => console.warn(e));
        }
    </script>

</body>

</html>