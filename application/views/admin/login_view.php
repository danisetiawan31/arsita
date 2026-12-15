<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>ARSITA | Login Page</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" integrity="sha384-tViUnnbYAV00FLIhhi3v/dWt3Jxw4gZQcNoSCxCIFNJVCx7/D55/wXsrNIRANwdD" crossorigin="anonymous">

    <style>
        * {
            box-sizing: border-box;
            font-family: Arial, Helvetica, sans-serif;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background:
                url("<?= base_url('assets/image/bg-login.webp') ?>") no-repeat center center;
            /* url("<?= base_url('assets/image/background.png') ?>") no-repeat center center; */
            background-size: cover;

            display: flex;
            align-items: center;
        }

        /* === WRAPPER KANAN (KUNCI POSISI DESKTOP) === */
        .login-wrapper {
            flex: 1;
            display: flex;
            justify-content: flex-end;
            padding-right: 10%;

            animation: fadeIn 0.4s ease-out;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(12px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* === LOGIN BOX === */
        .login-btn {
            display: block;
            width: 100%;
            padding: 12px;
            background: #f5874f;
            /* background: #653a22; */
            border: none;
            color: white;
            font-size: 15px;
            font-weight: bold;
            border-radius: 8px;
            text-align: center;
            text-decoration: none;
            margin-top: 10px;
        }

        .login-btn-qr {
            display: block;
            width: 100%;
            padding: 12px;
            background: rgba(255, 255, 255, .85);
            border: 1px solid rgba(255, 255, 255, .4);
            color: #333;
            font-size: 15px;
            font-weight: bold;
            border-radius: 8px;
            text-align: center;
            text-decoration: none;
            margin-top: 10px;
            transition: .2s;
        }

        .login-btn-qr:hover {
            background: rgba(255, 255, 255, .95);
            transform: translateY(-1px);
        }

        .login-box {
            width: 100%;
            max-width: 360px;
            background: rgba(255, 255, 255, 0.15);
            /* background: #653a22; */
            padding: 30px 25px;
            border-radius: 16px;
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.35);
            text-align: center;

            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(10px);

            border: 1px solid rgba(255, 255, 255, 0.25);
        }

        .login-box h2 {
            margin-bottom: 15px;
            color: #ffffff;
            text-shadow: 0 2px 5px rgba(0, 0, 0, 0.65);
        }

        .login-box p.subtitle {
            margin-top: 0;
            margin-bottom: 20px;
            color: rgba(255, 255, 255, .85);
            font-size: 14px;
            text-shadow: 0 1px 4px rgba(0, 0, 0, 0.7);
        }

        .login-box input {
            width: 100%;
            padding: 12px 14px;
            margin-bottom: 15px;
            border-radius: 8px;
            border: 1px solid rgba(255, 255, 255, .4);
            font-size: 14px;
            background: rgba(255, 255, 255, .85);
            color: #333;
        }

        .login-box input:focus {
            /* border-color: #2563eb; */
            /* border-color: #f5874f; */
            border-color: #653a22;
            outline: none;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, .15);
        }

        .login-box button {
            width: 100%;
            padding: 12px;
            /* background: #ab9574; */
            /* background: #f5874f; */
            background: #653a22;
            border: none;
            color: white;
            font-size: 15px;
            font-weight: bold;
            border-radius: 8px;
            cursor: pointer;
            transition: .2s;
        }

        .login-box button:hover {
            /* background: #f5874f; */
            background: #653a22;
            transform: translateY(-1px);
        }

        .login-box img {
            cursor: pointer;
        }

        .login-logo {
            margin-bottom: 14px;
        }

        .login-logo img {
            width: 100px;
            max-width: 100%;
            height: auto;

            animation: floatingLogo 3s ease-in-out infinite;
            will-change: transform;
        }

        @keyframes floatingLogo {
            0% {
                transform: translateY(0);
            }

            50% {
                transform: translateY(-8px);
            }

            100% {
                transform: translateY(0);
            }
        }

        .captcha-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
        }

        .captcha-row img {
            height: 42px;
            width: 120px;
            /* border-radius: 6px; */
            cursor: pointer;
            flex-shrink: 0;

            border-radius: 8px;
            background: rgba(255, 255, 255, .6);
            border: 1px solid #e5e7eb;
        }

        .captcha-row input {
            flex: 1;
            margin-bottom: 0;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 10px;
            border-radius: 6px;
            font-size: 13px;
            margin-bottom: 15px;
        }

        .footer {
            margin-top: 20px;
            font-size: 12px;
            color: rgba(255, 255, 255, .7);
        }

        /* === MOBILE MODE === */
        @media (max-width: 991px) {
            body {
                justify-content: center;
                padding: 16px;
            }

            .login-wrapper {
                justify-content: center;
                padding-right: 0;
            }
        }
    </style>
</head>

<body>

    <div class="login-wrapper">
        <div class="login-box">
            <div class="login-logo">
                <img src="<?= base_url('assets/image/logo-arsita.png') ?>" alt="Logo Arsita">
            </div>
            <p class="subtitle">Absensi Pegawai RSUP Dr. Sitanala</p>
            <h2>Login Akun</h2>

            <?php if ($this->session->flashdata('error')): ?>
                <div class="error">
                    <?= $this->session->flashdata('error') ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= base_url('index.php/admin/login/proses') ?>">
                <?php if (isset($this->security)): ?>
                    <input type="hidden" name="<?= htmlspecialchars($this->security->get_csrf_token_name(), ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($this->security->get_csrf_hash(), ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <input type="text" name="username" placeholder="Username" required autofocus>
                <input type="password" name="password" placeholder="Password" required>
                <div class="captcha-row">
                    <img src="<?= base_url('captcha/image') ?>?<?= time() ?>" alt="Captcha" title="Klik untuk refresh"
                        onclick="this.src='<?= base_url('captcha/image') ?>?'+Math.random()">
                    <input type="text" name="captcha" id="captcha" placeholder="Masukkan Kode" maxlength="5" autocomplete="off" required>
                </div>
                <button type="submit">Masuk</button>
                <!-- <a href="https://rsup-drsitanala.net/absen_qr/index.php/admin/liveqr" class="login-btn">LiveQRI</a> -->
                <a href="https://rsup-drsitanala.net/absen_qr/index.php/admin/liveqr" class="login-btn-qr">
                    <i class="bi bi-qr-code"></i> Live QR Presensi
                </a>
            </form>

            <div class="footer">
                © <?= date('Y') ?> ISIRS - ARSITA V1.1.0
            </div>
        </div>
    </div>

    <script>
        // CAPTCHA otomatis menjadi UPPERCASE
        document.getElementById('captcha').addEventListener('input', function() {
            this.value = this.value.toUpperCase();
        });
    </script>

</body>

</html>