<!doctype html>
<html>

<head>
    <meta charset="utf-8">
    <title>Verifikasi OTP - ARSITA</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" integrity="sha384-/o6I2CkkWC//PSjvWC/eYN7l3xM3tJm8ZzVkCOfp//W05QcE3mlGskpoHB6XqI+B" crossorigin="anonymous">

    <style>
        body {
            margin: 0;
            font-family: "Inter", Arial, sans-serif;
            background: #f4f7fb;
        }

        .header {
            /* background: linear-gradient(135deg, #c85a1a, #653a22); */
            background: linear-gradient(135deg, #793b02ff, #653a22);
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
            height: 75vh;
        }

        .card {
            background: white;
            padding: 35px;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, .1);
            width: 100%;
            max-width: 400px;
            text-align: center;
        }

        .card h3 {
            margin-bottom: 10px;
        }

        .card p {
            font-size: 14px;
            color: #666;
            margin-bottom: 25px;
        }

        .otp-input {
            width: 100%;
            padding: 12px;
            font-size: 20px;
            text-align: center;
            letter-spacing: 5px;
            border-radius: 10px;
            border: 1px solid #ddd;
            outline: none;
            margin-bottom: 20px;
        }

        .otp-input:focus {
            border-color: #653a22;
            box-shadow: 0 0 5px rgba(245, 135, 79, 0.5);
        }

        .btn-submit {
            width: 100%;
            padding: 12px;
            background: #653a22;
            border: none;
            border-radius: 10px;
            color: white;
            font-size: 16px;
            cursor: pointer;
            transition: .3s;
        }

        .btn-submit:hover {
            background: #e86b2d;
        }

        .error {
            background: #ffe5e5;
            color: #d90429;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 14px;
        }

        .icon-lock {
            font-size: 40px;
            color: #653a22;
            margin-bottom: 15px;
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
            border: 2px solid #653a22;
            outline: none;
            padding: 0;
            box-sizing: border-box;
            transition: 0.3s ease;
        }

        .otp-input:focus {
            border-color: #e86b2d;
            box-shadow: 0 0 10px rgba(245, 135, 79, 0.4);
        }

        .timer-wrapper {
            display: flex;
            justify-content: center;
            margin-bottom: 20px;
        }

        .timer-container {
            position: relative;
            width: 70px;
            height: 70px;
        }

        .timer-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 16px;
            font-weight: bold;
            color: #653a22;
        }
    </style>
</head>

<body>

    <div class="header">
        <h1>🔐 Verifikasi Keamanan - ARSITA V1</h1>
        <p>Masukkan kode OTP dari Google Authenticator</p>
    </div>

    <div class="container">
        <div class="card">

            <div class="icon-lock">
                <i class="fa-solid fa-shield-halved"></i>
            </div>

            <h3>Verifikasi OTP</h3>

            <?php if ($this->session->flashdata('error')): ?>
                <div class="error">
                    <?= $this->session->flashdata('error') ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= site_url('admin/login/mfa_proses') ?>">
                <?php if (isset($this->security)): ?>
                    <input type="hidden" name="<?= htmlspecialchars($this->security->get_csrf_token_name(), ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($this->security->get_csrf_hash(), ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <input type="text"
                    name="otp"
                    maxlength="6"
                    pattern="\d{6}"
                    class="otp-input"
                    autofocus
                    required>
                <div class="timer-wrapper">
                    <div class="timer-container">
                        <svg width="70" height="70">
                            <circle cx="35" cy="35" r="28"
                                stroke="#eee"
                                stroke-width="6"
                                fill="none" />
                            <circle id="progress-bar"
                                cx="35"
                                cy="35"
                                r="28"
                                stroke="#653a22"
                                stroke-width="6"
                                fill="none"
                                stroke-linecap="round"
                                transform="rotate(-90 35 35)" />
                        </svg>
                        <div class="timer-text">
                            <span id="countdown">30</span>s
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn-submit">
                    <i class="fa-solid fa-check"></i> Verifikasi
                </button>
            </form>

            <a href="<?= site_url('admin/login') ?>" class="btn-back">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Login
            </a>
        </div>
    </div>
    <script>
        const SERVER_TIME = <?= $server_time ?>;
    </script>
    <script>
        document.addEventListener("DOMContentLoaded", function() {

            const FULL_TIME = 30;
            const radius = 28;
            const circumference = 2 * Math.PI * radius;

            const progressBar = document.getElementById('progress-bar');
            const countdownEl = document.getElementById('countdown');
            const otpInput = document.querySelector('input[name="otp"]');

            if (!progressBar || !countdownEl || !otpInput) return;

            progressBar.style.strokeDasharray = circumference;

            const clientStart = Date.now();
            const serverStart = SERVER_TIME * 1000;

            function getRemainingSeconds() {
                const now = serverStart + (Date.now() - clientStart);
                const seconds = Math.floor(now / 1000);
                return FULL_TIME - (seconds % FULL_TIME);
            }

            function updateTimer() {
                let remaining = getRemainingSeconds();

                countdownEl.textContent = remaining;

                let offset = circumference - (remaining / FULL_TIME) * circumference;
                progressBar.style.strokeDashoffset = offset;

                // merah 5 detik terakhir
                progressBar.style.stroke = remaining <= 5 ? "#d90429" : "#653a22";

                // reset input saat periode baru mulai
                if (remaining === FULL_TIME) {
                    otpInput.value = "";
                }
            }

            setInterval(updateTimer, 1000);
            updateTimer();

            otpInput.addEventListener('input', function() {
                this.value = this.value.replace(/[^0-9]/g, '');
                if (this.value.length === 6) {
                    this.form.submit();
                }
            });

        });
    </script>

</body>

</html>