<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Master Data Pegawai - ARSITA</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link rel="icon"
        href="<?= base_url('assets/image/favicon.ico') ?>"
        type="image/x-icon">
    <link rel="shortcut icon"
        href="<?= base_url('assets/image/favicon.ico') ?>">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
        integrity="sha384-PPIZEGYM1v8zp5Py7UjFb79S58UeqCL9pYVnVPURKEqvioPROaVAJKKLzvH2rDnI"
        crossorigin="anonymous">

    <style>
        :root {
            --brown-dark: #5f260d;
            --brown: #8a3f1b;
            --brown-light: #b87345;
            --cream: #fff8f1;
            --cream-soft: #f5e8dc;
            --border: #ead5c3;
            --text: #2e1b12;
            --muted: #7a6254;
            --success: #0f7a3b;
            --success-soft: #e9f8ef;
            --danger: #b42318;
            --danger-soft: #fff0ed;
            --shadow: 0 18px 45px rgba(78, 38, 13, .14);
            --shadow-hover: 0 25px 60px rgba(78, 38, 13, .21);
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: Arial, sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at top right, rgba(184, 115, 69, .24), transparent 390px),
                linear-gradient(180deg, #f7efe6 0%, #fffaf5 48%, #f5eadf 100%);
        }

        /* ================= HEADER ARSITA ================= */
        .header {
            position: relative;
            min-height: 125px;
            padding: 22px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            overflow: hidden;
            color: #fff;
            background: linear-gradient(135deg, #542008 0%, #7c3516 48%, #9b542d 100%);
            border-bottom-left-radius: 28px;
            border-bottom-right-radius: 28px;
            box-shadow: 0 18px 45px rgba(83, 37, 12, .25);
        }

        /* DEKORASI BACKGROUND */
        .header::before,
        .header::after {
            content: "";
            position: absolute;
            border-radius: 50%;
            pointer-events: none;
        }

        .header::before {
            width: 320px;
            height: 320px;
            top: -220px;
            right: -65px;
            background: rgba(255, 255, 255, .12);
        }

        .header::after {
            width: 210px;
            height: 210px;
            left: -110px;
            bottom: -150px;
            background: rgba(255, 255, 255, .08);
        }

        /* ================= LOGO ================= */
        .header-brand {
            position: relative;
            z-index: 2;
            width: 170px;
            display: flex;
            align-items: center;
            justify-content: flex-start;
        }

        .header-brand img {
            display: block;
            width: auto;
            max-width: 125px;
            max-height: 65px;
            object-fit: contain;
            animation: floatingLogo 3s ease-in-out infinite;
        }

        @keyframes floatingLogo {

            0%,
            100% {
                transform: translateY(0);
                filter: drop-shadow(0 5px 8px rgba(0, 0, 0, .15));
            }

            50% {
                transform: translateY(-8px);
                filter: drop-shadow(0 12px 12px rgba(0, 0, 0, .22));
            }
        }

        /* ================= TITLE ================= */
        .title {
            position: absolute;
            z-index: 2;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            text-align: center;
            white-space: nowrap;
        }

        .title h1 {
            margin: 0;
            color: #fff;
            font-size: 25px;
            line-height: 1.2;
            font-weight: 900;
            letter-spacing: -.4px;
        }

        .title h5 {
            margin: 8px 0 0;
            color: rgba(255, 255, 255, .82);
            font-size: 12px;
            line-height: 1.4;
            font-weight: 500;
        }

        /* ROLE ADMIN */
        .header-role {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-left: 6px;
            padding: 5px 9px;
            border-radius: 999px;
            color: #fff;
            background: rgba(255, 255, 255, .13);
            border: 1px solid rgba(255, 255, 255, .20);
            font-size: 10px;
            font-weight: 800;
        }

        /* ================= ACTION KANAN ================= */
        .header-actions {
            position: relative;
            z-index: 3;
            margin-left: auto;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 9px;
        }

        /* BUTTON DASHBOARD */
        .btn-dashboard {
            width: 40px;
            height: 40px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0;
            overflow: hidden;
            white-space: nowrap;
            border-radius: 13px;
            color: #fff;
            background: rgba(255, 255, 255, .13);
            border: 1px solid rgba(255, 255, 255, .24);
            text-decoration: none;
            font-size: 11.5px;
            font-weight: 800;
            box-shadow: 0 8px 20px rgba(53, 21, 7, .12);
            transition:
                width .3s ease,
                padding .3s ease,
                gap .3s ease,
                background .2s ease,
                color .2s ease,
                transform .2s ease;
        }

        .btn-dashboard span {
            max-width: 0;
            opacity: 0;
            overflow: hidden;
            transform: translateX(-6px);
            transition:
                max-width .3s ease,
                opacity .2s ease,
                transform .3s ease;
        }

        .btn-dashboard:hover {
            width: 105px;
            padding: 0 14px;
            gap: 7px;
            color: #713012;
            background: #fff;
            transform: translateY(-2px);
        }

        .btn-dashboard:hover span {
            max-width: 60px;
            opacity: 1;
            transform: translateX(0);
        }

        /* BUTTON LOGOUT */
        .btn-power {
            width: 40px;
            height: 40px;
            padding: 0;
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0;
            overflow: hidden;
            white-space: nowrap;
            border-radius: 13px;
            color: #fff;
            background: rgba(255, 255, 255, .13);
            border: 1px solid rgba(255, 255, 255, .24);
            text-decoration: none;
            font-size: 11.5px;
            font-weight: 800;
            box-shadow: 0 8px 20px rgba(53, 21, 7, .12);
            transition:
                width .3s ease,
                padding .3s ease,
                gap .3s ease,
                background .2s ease,
                color .2s ease,
                transform .2s ease;
        }

        .btn-power span {
            max-width: 0;
            opacity: 0;
            overflow: hidden;
            transform: translateX(-6px);
            transition:
                max-width .3s ease,
                opacity .2s ease,
                transform .3s ease;
        }

        .btn-power:hover {
            width: 100px;
            padding: 0 14px;
            gap: 7px;
            color: #fff;
            background: var(--danger);
            transform: translateY(-2px);
            box-shadow: 0 12px 24px rgba(120, 26, 18, .28);
        }

        .btn-power:hover span {
            max-width: 55px;
            opacity: 1;
            transform: translateX(0);
        }

        .btn-power:active,
        .btn-dashboard:active {
            transform: scale(.96);
        }

        /* ================= CONTENT ================= */
        .container {
            width: 100%;
            max-width: 1280px;
            margin: auto;
            padding: 30px 20px 44px;
        }

        /* ================= MAIN CARD ================= */
        .menu-grid {
            display: flex;
            justify-content: center;
        }

        .card {
            position: relative;
            width: 100%;
            max-width: 1060px;
            margin: auto;
            padding: 30px 20px 44px;
            overflow: hidden;
            border-radius: 24px;
            background: linear-gradient(180deg, rgba(255, 253, 251, .99), rgba(255, 248, 241, .97));
            border: 1px solid rgba(138, 63, 27, .15);
            box-shadow: var(--shadow);
            transition: .24s ease;
        }

        .card::before {
            content: "";
            position: absolute;
            width: 210px;
            height: 210px;
            right: -105px;
            bottom: -120px;
            border-radius: 50%;
            background: rgba(184, 115, 69, .09);
            transition: transform .25s ease;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-hover);
            border-color: rgba(138, 63, 27, .27);
        }

        .card:hover::before {
            transform: scale(1.18);
        }

        .card-link {
            position: relative;
            z-index: 2;
            min-height: 295px;
            padding: 26px;
            display: flex;
            flex-direction: column;
            color: var(--text);
            text-decoration: none;
        }

        .card-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 18px;
        }

        .card-info {
            display: flex;
            align-items: center;
            gap: 15px;
            min-width: 0;
        }

        .card-icon {
            width: 58px;
            height: 58px;
            flex: 0 0 auto;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 18px;
            color: #fff;
            font-size: 22px;
            background: linear-gradient(135deg, #713012, #9b4b21);
            box-shadow: 0 11px 26px rgba(23, 101, 111, .24);
            transition: .22s ease;
        }

        .card:hover .card-icon {
            transform: scale(1.06);
        }

        .card-arrow {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 7px 11px;
            border-radius: 999px;
            color: #6f2f10;
            background: #f7e7d7;
            border: 1px solid #e7cbb5;
            font-size: 11.5px;
            font-weight: 900;
            white-space: nowrap;
            transition: .2s ease;
        }

        .card:hover .card-arrow {
            color: #5f260d;
            background: #efd5bd;
            border-color: #ddb896;
            transform: translateX(3px);
        }

        .card-title {
            margin: 0 0 5px;
            color: #35190c;
            font-size: 19px;
            line-height: 1.3;
            font-weight: 900;
        }

        .card-desc {
            max-width: 650px;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.5;
        }

        /* ================= STATISTICS ================= */
        .employee-stats {
            margin-top: 24px;
        }

        /* STATUS KEPEGAWAIAN */
        .status-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
        }

        .stat-box {
            min-height: 78px;
            padding: 12px;
            display: flex;
            align-items: center;
            gap: 10px;
            border-radius: 15px;
            border: 1px solid rgba(138, 63, 27, .12);
            background: #fff;
            transition: .2s ease;
        }

        .stat-box:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(78, 38, 13, .10);
        }

        .stat-icon {
            width: 38px;
            height: 38px;
            flex: 0 0 auto;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            font-size: 14px;
            background: rgba(255, 255, 255, .75);
        }

        .stat-label {
            display: block;
            margin-top: 5px;
            color: var(--muted);
            font-size: 10.5px;
            font-weight: 800;
        }

        /* =========================================
       STATUS KEPEGAWAIAN - UNIFORM STYLE
       ========================================= */
        .stat-pns,
        .stat-pppk,
        .stat-blu,
        .stat-thl,
        .stat-outsourcing,
        .stat-mou,
        .stat-magang,
        .stat-empty {
            color: #35190c;
            background: #ffffff;
            border-color: #eadfd7;
        }

        /* ICON STATUS PEGAWAI */
        .stat-pns .stat-icon,
        .stat-pppk .stat-icon,
        .stat-blu .stat-icon,
        .stat-thl .stat-icon,
        .stat-outsourcing .stat-icon,
        .stat-mou .stat-icon,
        .stat-magang .stat-icon,
        .stat-empty .stat-icon {
            color: #ffffff;
            background: linear-gradient(135deg, #713012, #9b4b21);
            border: none;
            box-shadow: 0 5px 12px rgba(113, 48, 18, .16);
        }

        /* ANGKA */
        .stat-pns .stat-value,
        .stat-pppk .stat-value,
        .stat-blu .stat-value,
        .stat-thl .stat-value,
        .stat-outsourcing .stat-value,
        .stat-mou .stat-value,
        .stat-magang .stat-value,
        .stat-empty .stat-value {
            color: #35190c;
        }

        /* LABEL */
        .stat-pns .stat-label,
        .stat-pppk .stat-label,
        .stat-blu .stat-label,
        .stat-thl .stat-label,
        .stat-outsourcing .stat-label,
        .stat-mou .stat-label,
        .stat-magang .stat-label,
        .stat-empty .stat-label {
            color: #8a6d5c;
        }

        /* PEMBATAS */
        .stat-divider {
            height: 1px;
            margin: 18px 0;
            background: linear-gradient(90deg, transparent, rgba(138, 63, 27, .20), transparent);
        }

        /* REKAP TOTAL */
        .total-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 10px;
        }

        .stat-active {
            color: var(--success);
            background: var(--success-soft);
            border-color: #bae8cb;
        }

        .stat-inactive {
            color: var(--danger);
            background: var(--danger-soft);
            border-color: #ffc8bd;
        }

        .stat-total {
            color: #5f260d;
            background: #f7e7d7;
            border-color: #e7cbb5;
        }

        .stat-value {
            display: block;
            font-size: 20px;
            line-height: 1;
            font-weight: 900;
            font-variant-numeric: tabular-nums;
        }

        /* ================= RESPONSIVE ================= */
        @media (max-width: 640px) {

            /* HEADER MOBILE */
            .header {
                min-height: 105px;
                padding: 16px 14px;
                justify-content: space-between;
                border-bottom-left-radius: 22px;
                border-bottom-right-radius: 22px;
            }

            .header-brand {
                width: 60px;
            }

            .header-brand img {
                max-width: 58px;
                max-height: 48px;
            }

            .title {
                left: 50%;
                top: 50%;
                max-width: calc(100% - 160px);
                transform: translate(-50%, -50%);
            }

            .title h1 {
                font-size: 16px;
            }

            .title h5 {
                margin-top: 5px;
                font-size: 9px;
            }

            .header-role {
                margin-left: 3px;
                padding: 3px 6px;
                font-size: 8px;
            }

            .header-actions {
                gap: 5px;
            }

            .btn-dashboard {
                width: 35px;
                height: 35px;
                padding: 0;
                border-radius: 11px;
            }

            .btn-dashboard span {
                display: none;
            }

            .btn-power {
                width: 35px;
                height: 35px;
                border-radius: 11px;
                font-size: 13px;
            }

            /* CONTENT MOBILE */
            .container {
                padding: 20px 12px 32px;
            }

            .card {
                border-radius: 20px;
            }

            .card-link {
                min-height: 0;
                padding: 20px;
            }

            .card-icon {
                width: 50px;
                height: 50px;
                border-radius: 16px;
                font-size: 19px;
            }

            .card-title {
                font-size: 18px;
            }

            .status-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .total-grid {
                grid-template-columns: 1fr;
            }

            .employee-stats {
                margin-top: 20px;
            }

            .stat-box {
                min-height: 70px;
                padding: 11px;
            }

            .stat-value {
                font-size: 18px;
            }

            .stat-label {
                font-size: 10px;
            }
        }
    </style>
</head>

<body>

    <!-- ================= HEADER ================= -->
    <header class="header">

        <!-- KIRI : LOGO ARSITA -->
        <div class="header-brand">
            <img src="<?= base_url('assets/image/logo-arsita.png') ?>"
                alt="Logo ARSITA">
        </div>

        <!-- TENGAH : JUDUL -->
        <div class="title">
            <h1>Master Data Pegawai</h1>

            <h5>
                Halo, <?= htmlspecialchars(
                            $this->session->userdata('admin_name')
                        ) ?>

                <span class="header-role">
                    <i class="fa-solid fa-user-shield"></i>
                    Admin
                </span>
            </h5>
        </div>

        <!-- KANAN : ACTION -->
        <div class="header-actions">

            <a href="<?= base_url('index.php/admin/dashboard') ?>"
                class="btn-dashboard">

                <i class="fa-solid fa-arrow-left"></i>
                <span>Kembali</span>
            </a>

            <a href="<?= base_url('index.php/admin/login/logout') ?>"
                class="btn-power"
                title="Logout">

                <i class="fa-solid fa-power-off"></i>
                <span>Logout</span>
            </a>

        </div>

    </header>

    <main class="container">

        <div class="menu-grid">
            <article class="card">
                <a href="<?= base_url('index.php/admin/master_karyawan') ?>" class="card-link">

                    <div class="card-top">

                        <div class="card-info">
                            <div class="card-icon">
                                <i class="fa-solid fa-address-card"></i>
                            </div>
                            <div>
                                <h3 class="card-title">Data Kepegawaian</h3>
                                <div class="card-desc">Kelola data dan status keaktifan pegawai yang terdaftar di sistem ARSITA.</div>
                            </div>
                        </div>

                        <span class="card-arrow">
                            Lihat Data
                            <i class="fa-solid fa-arrow-right"></i>
                        </span>

                    </div>

                    <div class="employee-stats">

                        <!-- ==============================
                            STATUS KEPEGAWAIAN
                        =============================== -->
                        <div class="status-grid">

                            <!-- PNS -->
                            <div class="stat-box stat-pns">
                                <span class="stat-icon">
                                    <i class="fa-solid fa-user-tie"></i>
                                </span>
                                <span>
                                    <span class="stat-label">PNS</span>
                                    <strong class="stat-value count-up"
                                        data-count="<?= (int) $count_pns ?>">0</strong>
                                </span>
                            </div>

                            <!-- PPPK -->
                            <div class="stat-box stat-pppk">
                                <span class="stat-icon">
                                    <i class="fa-solid fa-id-badge"></i>
                                </span>
                                <span>
                                    <span class="stat-label">PPPK</span>
                                    <strong class="stat-value count-up"
                                        data-count="<?= (int) $count_pppk ?>">0</strong>
                                </span>
                            </div>

                            <!-- BLU -->
                            <div class="stat-box stat-blu">
                                <span class="stat-icon">
                                    <i class="fa-solid fa-user-gear"></i>
                                </span>
                                <span>
                                    <span class="stat-label">BLU</span>
                                    <strong class="stat-value count-up"
                                        data-count="<?= (int) $count_blu ?>">0</strong>
                                </span>
                            </div>

                            <!-- THL -->
                            <div class="stat-box stat-thl">
                                <span class="stat-icon">
                                    <i class="fa-solid fa-briefcase"></i>
                                </span>
                                <span>
                                    <span class="stat-label">THL</span>
                                    <strong class="stat-value count-up"
                                        data-count="<?= (int) $count_thl ?>">0</strong>
                                </span>
                            </div>

                            <!-- OUTSOURCING -->
                            <div class="stat-box stat-outsourcing">
                                <span class="stat-icon">
                                    <i class="fa-solid fa-users"></i>
                                </span>
                                <span>
                                    <span class="stat-label">OUTSOURCING</span>
                                    <strong class="stat-value count-up"
                                        data-count="<?= (int) $count_outsourcing ?>">0</strong>
                                </span>
                            </div>

                            <!-- MOU -->
                            <div class="stat-box stat-mou">
                                <span class="stat-icon">
                                    <i class="fa-solid fa-handshake"></i>
                                </span>
                                <span>
                                    <span class="stat-label">MOU</span>
                                    <strong class="stat-value count-up"
                                        data-count="<?= (int) $count_mou ?>">0</strong>
                                </span>
                            </div>

                            <!-- MAGANG -->
                            <div class="stat-box stat-magang">
                                <span class="stat-icon">
                                    <i class="fa-solid fa-user-clock"></i>
                                </span>
                                <span>
                                    <span class="stat-label">MAGANG</span>
                                    <strong class="stat-value count-up"
                                        data-count="<?= (int) $count_magang ?>">0</strong>
                                </span>
                            </div>

                            <!-- BELUM ADA STATUS -->
                            <div class="stat-box stat-empty">
                                <span class="stat-icon">
                                    <i class="fa-solid fa-circle-question"></i>
                                </span>
                                <span>
                                    <span class="stat-label">BELUM ADA STATUS</span>
                                    <strong class="stat-value count-up"
                                        data-count="<?= (int) $count_zro ?>">0</strong>
                                </span>
                            </div>

                        </div>

                        <div class="stat-divider"></div>

                        <!-- ==============================
                            REKAP PEGAWAI
                        =============================== -->
                        <div class="total-grid">

                            <div class="stat-box stat-active">
                                <span class="stat-icon">
                                    <i class="fa-solid fa-user-check"></i>
                                </span>
                                <span>
                                    <span class="stat-label">PEGAWAI AKTIF</span>
                                    <strong class="stat-value">
                                        <?= number_format((int) $total_karyawan, 0, ',', '.') ?>
                                    </strong>
                                </span>
                            </div>

                            <div class="stat-box stat-inactive">
                                <span class="stat-icon">
                                    <i class="fa-solid fa-user-slash"></i>
                                </span>
                                <span>
                                    <span class="stat-label">PEGAWAI NONAKTIF</span>
                                    <strong class="stat-value count-up"
                                        data-count="<?= (int) $total_karyawan_non_aktif ?>">0</strong>
                                </span>
                            </div>

                            <div class="stat-box stat-total">
                                <span class="stat-icon">
                                    <i class="fa-solid fa-users"></i>
                                </span>
                                <span>
                                    <span class="stat-label">TOTAL PEGAWAI</span>
                                    <strong class="stat-value count-up"
                                        data-count="<?= (int) $total_semua_karyawan ?>">0</strong>
                                </span>
                            </div>

                        </div>

                    </div>
                </a>
            </article>
        </div>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const counters = document.querySelectorAll('.count-up');

            counters.forEach(function(counter) {
                const target = parseInt(counter.dataset.count) || 0;
                const duration = 1400;
                const startTime = performance.now();

                function updateCounter(currentTime) {
                    const elapsed = currentTime - startTime;
                    let progress = elapsed / duration;

                    if (progress > 1) progress = 1;

                    // Cepat di awal, melambat menjelang angka akhir
                    const easeOut = 1 - Math.pow(1 - progress, 3);
                    const current = Math.floor(target * easeOut);

                    counter.textContent = current.toLocaleString('id-ID');

                    if (progress < 1) {
                        requestAnimationFrame(updateCounter);
                    } else {
                        counter.textContent = target.toLocaleString('id-ID');
                    }
                }

                requestAnimationFrame(updateCounter);
            });
        });
    </script>

</body>

</html>