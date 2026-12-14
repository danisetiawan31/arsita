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
    </style>
</head>

<body>

    <!-- ===== HEADER ===== -->
    <div class="header">
        <h1>📡 Live QR Presensi</h1>
        <div class="admin">
            👤 <?= html_escape($display_name ?? ($this->session->userdata('admin_name') ?: 'Live QR')) ?> |
            <?php if (($auth_mode ?? 'admin') === 'kiosk'): ?>
                <a href="<?= base_url('index.php/admin/liveqr/kiosk_logout') ?>" style="color:#fff;">Keluar Kiosk</a>
            <?php else: ?>
                <a href="<?= base_url('index.php/admin/login/logout') ?>" style="color:#fff;">Logout</a>
            <?php endif; ?>
        </div>
    </div>

    <!-- ===== CONTENT ===== -->
    <div class="container">
        <div class="card">

            <h2>Pilih Lokasi</h2>

            <select id="locationSelect">
                <option value="">-- Pilih Lokasi --</option>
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

    <script src="<?= base_url('assets/vendor/qrcode/qrcode.min.js') ?>"></script>
    <script>
        let currentNonce = null;
        let currentExp = 0;
        let isGenerating = false;

        async function generateQR(force = false) {

            if (isGenerating && !force) return;
            isGenerating = true;

            const img = document.getElementById('qrimg');
            const info = document.getElementById('info');
            const locationId = document.getElementById('locationSelect').value;

            // 🔹 sebelum pilih lokasi
            if (!locationId) {
                img.style.display = 'none';
                info.innerText = 'Memuat QR...';
                isGenerating = false;
                return;
            }

            info.innerText = 'Memuat QR...';

            try {
                const r = await fetch(
                    '<?= base_url("index.php/admin/liveqr/token/") ?>' + locationId, {
                        cache: 'no-store'
                    }
                );

                if (r.status === 401) {
                    location.reload();
                    return;
                }

                const j = await r.json();
                if (!j.status) {
                    info.innerText = 'Gagal generate QR';
                    return;
                }

                currentNonce = j.nonce;
                currentExp = j.exp * 1000;

                var qr = qrcode(0, 'M');
                qr.addData(String(j.qr_url));
                qr.make();
                img.src = qr.createDataURL(8, 2);

                img.style.display = 'block';

                info.innerText =
                    'Kadaluarsa: ' + new Date(currentExp).toLocaleTimeString();

            } catch (e) {
                console.error(e);
                info.innerText = 'Error generate QR';
            } finally {
                isGenerating = false;
            }
        }

        async function checkCurrent() {
            if (!currentNonce || isGenerating) return;

            try {
                const r = await fetch(
                    '<?= base_url("index.php/admin/liveqr/check_nonce/") ?>' + currentNonce, {
                        cache: 'no-store'
                    }
                );

                if (r.status === 401) {
                    location.reload();
                    return;
                }

                const j = await r.json();

                if (j.used) {
                    console.log('QR USED → regenerate');
                    generateQR(true);
                } else if (j.expired) {
                    console.log('QR EXPIRED → regenerate');
                    generateQR(true);
                }

            } catch (e) {
                console.error(e);
            }
        }

        // 🔹 ganti lokasi → QR baru
        document.getElementById('locationSelect')
            .addEventListener('change', () => generateQR(true));

        // 🔹 cek expired lokal (lebih responsif)
        setInterval(() => {
            if (currentExp && Date.now() >= currentExp) {
                console.log('LOCAL TTL EXPIRED');
                generateQR(true);
            }
        }, 500);

        // 🔹 cek nonce dipakai
        setInterval(checkCurrent, 1000);
    </script>

</body>

</html>