<!doctype html>
<html>

<head>
    <meta charset="utf-8">
    <title>Aktivasi MFA - ARSITA</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        body {
            margin: 0;
            font-family: "Inter", Arial, sans-serif;
            background: #f4f7fb;
        }

        .header {
            background: linear-gradient(135deg, #c85a1a, #f5874f);
            color: white;
            padding: 20px;
            text-align: center;
        }

        .header h1 {
            margin: 0;
            font-size: 22px;
        }

        .header p {
            margin: 5px 0 0;
            opacity: .9;
        }

        .container {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 40px 20px;
        }

        .card {
            background: white;
            padding: 35px;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, .1);
            width: 100%;
            max-width: 420px;
            text-align: center;
        }

        .icon-lock {
            font-size: 42px;
            color: #f5874f;
            margin-bottom: 15px;
        }

        .qr-box {
            margin: 20px 0;
        }

        .qr-box img {
            width: 200px;
            height: 200px;
            border-radius: 12px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, .1);
        }

        .otp-input {
            width: 100%;
            padding: 14px;
            font-size: 20px;
            text-align: center;
            letter-spacing: 6px;
            border-radius: 12px;
            border: 1px solid #ddd;
            outline: none;
            margin-top: 15px;
            transition: .3s;
        }

        .otp-input:focus {
            border-color: #f5874f;
            box-shadow: 0 0 8px rgba(245, 135, 79, 0.5);
        }

        .btn-submit {
            width: 100%;
            padding: 12px;
            margin-top: 15px;
            background: #f5874f;
            border: none;
            border-radius: 12px;
            color: white;
            font-size: 16px;
            cursor: pointer;
            transition: .3s;
        }

        .btn-submit:hover {
            background: #e86b2d;
            transform: translateY(-2px);
        }

        .error {
            background: #ffe5e5;
            color: #d90429;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 14px;
        }

        .steps {
            font-size: 14px;
            text-align: left;
            margin-top: 10px;
            color: #555;
        }

        .steps li {
            margin-bottom: 6px;
        }

        .btn-back {
            display: block;
            width: 100%;
            margin-top: 15px;
            padding: 14px;
            border-radius: 14px;
            background: #dcdcdc;
            color: #333;
            text-decoration: none;
            font-size: 15px;
            text-align: center;
            transition: 0.3s ease;
            box-sizing: border-box;
        }

        .btn-back:hover {
            background: #cfcfcf;
            transform: translateY(-2px);
        }

        .otp-input {
            width: 100%;
            height: 55px;
            font-size: 24px;
            text-align: center;
            letter-spacing: 10px;
            border-radius: 14px;
            border: 2px solid #f5874f;
            outline: none;
            padding: 0;
            box-sizing: border-box;
            transition: 0.3s ease;
        }

        .otp-input:focus {
            border-color: #e86b2d;
            box-shadow: 0 0 10px rgba(245, 135, 79, 0.4);
        }
    </style>
</head>

<body>

    <div class="header">
        <h1>🔐 Aktivasi Keamanan Akun - ARSITA V1</h1>
        <p>Multi-Factor Authentication (Wajib)</p>
    </div>

    <div class="container">
        <div class="card">

            <div class="icon-lock">
                <i class="fa-solid fa-qrcode"></i>
            </div>

            <h3>Aktifkan MFA</h3>

            <div class="steps">
                <ol>
                    <li>Buka aplikasi <b>Authy</b> atau <b>Google Authenticator</b></li>
                    <li>Pilih <b>Tambah Akun</b></li>
                    <li>Scan QR Code di bawah ini</li>
                    <li>Masukkan kode OTP yang muncul</li>
                </ol>
            </div>

            <div class="qr-box">
                <img src="<?= $qrCodeUrl ?>" alt="QR Code MFA">
            </div>

            <?php if ($this->session->flashdata('error')): ?>
                <div class="error">
                    <?= $this->session->flashdata('error') ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= site_url('admin/mfa/verify_force_setup') ?>">
                <input type="text"
                    name="otp"
                    maxlength="6"
                    pattern="\d{6}"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    class="otp-input"
                    autofocus
                    required>

                <button type="submit" class="btn-submit">
                    <i class="fa-solid fa-check"></i> Aktifkan & Masuk
                </button>
            </form>
            <a href="<?= site_url('admin/login') ?>" class="btn-back">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Login
            </a>
        </div>
    </div>
    <script>
        window.onload = function() {
            let otpInput = document.querySelector('input[name="otp"]');

            otpInput.focus();
            otpInput.select();

            // Hanya angka
            otpInput.addEventListener('input', function() {
                this.value = this.value.replace(/[^0-9]/g, '');

                // Auto submit saat 6 digit
                if (this.value.length === 6) {
                    this.form.submit();
                }
            });
        };
    </script>

</body>

</html>