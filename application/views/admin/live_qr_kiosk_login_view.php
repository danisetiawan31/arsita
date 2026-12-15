<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Aktivasi Layar Live QR</title>
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <style>
        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #f1f5f9;
            display: flex;
            min-height: 100vh;
            align-items: center;
            justify-content: center;
        }
        .card {
            background: #fff;
            padding: 28px 32px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, .1);
            width: 360px;
            max-width: 90vw;
        }
        h1 {
            margin: 0 0 8px;
            font-size: 20px;
            color: #653a22;
        }
        p {
            margin: 0 0 18px;
            font-size: 13px;
            color: #475569;
            line-height: 1.5;
        }
        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 10px 12px;
            border-radius: 8px;
            margin-bottom: 14px;
            font-size: 13px;
        }
        .key-input {
            width: 100%;
            box-sizing: border-box;
            padding: 14px 12px;
            border: 2px solid #cbd5e1;
            border-radius: 10px;
            font-family: "Courier New", Courier, monospace;
            font-size: 26px;
            font-weight: bold;
            letter-spacing: .18em;
            text-align: center;
            text-transform: uppercase;
            color: #653a22;
            margin-bottom: 6px;
        }
        .key-input:focus {
            outline: none;
            border-color: #653a22;
            box-shadow: 0 0 0 3px rgba(101, 58, 34, .15);
        }
        .key-input::placeholder {
            color: #94a3b8;
            font-weight: normal;
        }
        .hint {
            margin: 0 0 16px;
            font-size: 12px;
            color: #64748b;
            text-align: center;
        }
        button:disabled {
            opacity: .5;
            cursor: not-allowed;
        }
        input[type="password"] {
            width: 100%;
            box-sizing: border-box;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
            margin-bottom: 14px;
        }
        button {
            width: 100%;
            padding: 11px 14px;
            background: #653a22;
            color: #fff;
            border: 0;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }
        .links {
            margin-top: 14px;
            text-align: center;
            font-size: 13px;
        }
        .links a {
            color: #653a22;
            text-decoration: none;
        }
    </style>
</head>

<body>
    <div class="card">
        <h1>Aktivasi Layar Live QR</h1>
        <p>Masukkan kunci perangkat kiosk untuk menampilkan QR presensi, atau masuk menggunakan akun admin.</p>

        <?php if (!empty($error)): ?>
            <div class="error"><?= html_escape($error) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= base_url('index.php/admin/liveqr/kiosk_login') ?>">
            <?php if (isset($this->security)): ?>
                <input type="hidden" name="<?= htmlspecialchars($this->security->get_csrf_token_name(), ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($this->security->get_csrf_hash(), ENT_QUOTES, 'UTF-8') ?>">
            <?php endif; ?>
            <input type="text" name="kiosk_key" id="kioskKey" class="key-input" placeholder="XXXX-XXXX" maxlength="12" required autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false" enterkeyhint="go" aria-label="Kunci layar, 8 karakter" autofocus>
            <p class="hint">8 huruf atau angka, tanpa 0, 1, I, L, O.</p>
            <button type="submit" id="kioskSubmit">Aktifkan Layar</button>
        </form>

        <div class="links">
            <p>Belum punya kunci? Admin membuatnya di dashboard, menu <strong>Kunci Layar QR</strong>.</p>
            <a href="<?= base_url('index.php/admin/login?next=liveqr') ?>">Masuk sebagai Admin</a>
        </div>
    </div>
    <script>
        // Types the key the way it is shown: capitals, a dash after 4 characters. The button
        // stays off until all 8 are there. The server accepts any spelling, so this is only help.
        (function () {
            var input = document.getElementById('kioskKey');
            var button = document.getElementById('kioskSubmit');
            function format() {
                var v = input.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 8);
                var shown = v.length > 4 ? v.slice(0, 4) + '-' + v.slice(4) : v;
                if (input.value !== shown) { input.value = shown; }
                button.disabled = v.length !== 8;
            }
            input.addEventListener('input', format);
            format();
        })();
    </script>
</body>

</html>
