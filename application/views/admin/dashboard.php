<!doctype html>
<html>

<head>
    <meta charset="utf-8">
    <title>Dashboard Admin - ARSITA</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="<?= base_url('assets/image/favicon.ico') ?>" type="image/x-icon">
    <link rel="shortcut icon" href="<?= base_url('assets/image/favicon.ico') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha384-PPIZEGYM1v8zp5Py7UjFb79S58UeqCL9pYVnVPURKEqvioPROaVAJKKLzvH2rDnI" crossorigin="anonymous">

    <script src="<?= base_url('assets/vendor/jquery/jquery-3.7.1.min.js') ?>"></script>

    <style>
        :root {
            --brown-dark: #5f260d;
            --brown: #8a3f1b;
            --cream: #fff8f1;
            --border: #ead5c3;
            --text: #2e1b12;
            --muted: #7a6254;
            --danger: #b42318;
            --shadow: 0 18px 45px rgba(78, 38, 13, .13);
        }

        * {
            box-sizing: border-box
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: Arial, sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at top right, rgba(184, 115, 69, .24), transparent 380px),
                linear-gradient(180deg, #f7efe6 0%, #fffaf5 48%, #f5eadf 100%);
        }

        .header {
            position: relative;
            min-height: 135px;
            padding: 20px 78px 20px 24px;

            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;

            color: #fff;
            background: linear-gradient(135deg, #542008, #7c3516 48%, #9b542d);
            border-radius: 0 0 24px 24px;
            box-shadow: 0 14px 35px rgba(83, 37, 12, .22);
        }

        .header:before,
        .header:after {
            content: "";
            position: absolute;
            border-radius: 50%;
            background: rgba(255, 255, 255, .1);
        }

        .header:before {
            width: 330px;
            height: 330px;
            right: -70px;
            top: -225px
        }

        .header:after {
            width: 220px;
            height: 220px;
            left: -110px;
            bottom: -155px
        }

        .header .title {
            position: relative;
            z-index: 2;
            text-align: center
        }

        .header .title:before {
            /* content: "\f0e4"; */
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            width: 52px;
            height: 52px;
            margin: 0 auto 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 17px;
            background: rgba(255, 255, 255, .15);
            border: 1px solid rgba(255, 255, 255, .25);
            font-size: 20px;
        }

        .header h1 {
            margin: 0;
            font-size: 28px;
            font-weight: 900;
            letter-spacing: -.5px
        }

        .header h5 {
            margin: 10px 0 0;
            font-size: 13px;
            color: #fff5ed
        }

        .header-role {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-left: 5px;
            padding: 4px 9px;
            border-radius: 999px;
            background: rgba(255, 255, 255, .14);
            border: 1px solid rgba(255, 255, 255, .22);
            text-transform: capitalize;
        }

        .header-actions {
            position: absolute;
            z-index: 3;
            top: 24px;
            right: 24px;

            display: flex;
            align-items: center;
            gap: 12px;
        }

        .header-logo {
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .header-logo img {
            max-height: 44px;
            width: auto;
            object-fit: contain;
        }

        .header-brand {
            position: absolute;
            z-index: 3;
            left: 28px;
            top: 50%;
            transform: translateY(-50%);

            display: flex;
            align-items: center;
        }

        .header-brand img {
            width: auto;
            max-width: 160px;
            max-height: 68px;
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

        .logout {
            position: absolute;
            z-index: 3;
            right: 28px;
            top: 50%;
            transform: translateY(-50%);
        }

        .btn-power {
            width: 44px;
            height: 44px;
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

        .container {
            max-width: 1180px;
            margin: auto;
            padding: 28px 20px 42px
        }

        .section-heading {
            margin-bottom: 19px;
            padding: 17px 19px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            border-radius: 18px;
            background: rgba(255, 252, 248, .9);
            border: 1px solid rgba(138, 63, 27, .14);
            box-shadow: var(--shadow);
        }

        .section-main {
            display: flex;
            align-items: center;
            gap: 13px
        }

        .section-icon {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 13px;
            color: #fff;
            background: linear-gradient(135deg, #713012, #9b4b21);
        }

        .section-heading h2 {
            margin: 0;
            font-size: 16px;
            color: #4b240f
        }

        .section-heading p {
            margin: 4px 0 0;
            color: var(--muted);
            font-size: 12.5px
        }

        .section-status {
            padding: 7px 11px;
            border-radius: 999px;
            color: #6f2f10;
            background: #f7e7d7;
            border: 1px solid #e7cbb5;
            font-size: 11.5px;
            font-weight: 900;
            white-space: nowrap;
        }

        .menu-grid {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 18px;
            margin-top: 0;
        }

        .menu-grid>.card {
            flex: 0 0 calc((100% - 54px) / 4);
            max-width: calc((100% - 54px) / 4);
        }

        .card {
            position: relative;
            min-height: 188px;
            padding: 0;
            overflow: hidden;
            border-radius: 20px;
            background: linear-gradient(180deg, #fffdfb, #fff8f1);
            border: 1px solid rgba(138, 63, 27, .14);
            box-shadow: var(--shadow);
            transition: .22s;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 24px 56px rgba(78, 38, 13, .19);
        }

        .card a {
            position: relative;
            width: 100%;
            min-height: 188px;
            padding: 22px 21px 20px;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            color: var(--text);
            text-decoration: none;
        }

        .card a:after {
            content: "\f061";
            position: absolute;
            right: 18px;
            bottom: 18px;
            width: 29px;
            height: 29px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            color: #7a3a19;
            background: #f2dfcc;
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            font-size: 11px;
        }

        .icon {
            width: 48px;
            height: 48px;
            margin-bottom: 17px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 15px;
            color: #fff;
            font-size: 19px;
            background: linear-gradient(135deg, #713012, #9b4b21);
            box-shadow: 0 9px 22px rgba(138, 63, 27, .22);
        }

        .card-title {
            margin: 0 0 7px;
            padding-right: 28px;
            color: #35190c;
            font-size: 16px;
            font-weight: 900;
            text-align: left;
        }

        .card-desc {
            max-width: 90%;
            color: var(--muted);
            font-size: 12.5px;
            line-height: 1.55;
            text-align: left;
        }

        .card-live .icon {
            background: linear-gradient(135deg, #475569, #64748b);
        }

        .card-master .icon {
            background: linear-gradient(135deg, #713012, #9b4b21);
        }

        .card-harian .icon {
            background: linear-gradient(135deg, #0e7490, #22a6b3);
        }

        .card-bulanan .icon {
            background: linear-gradient(135deg, #6d28d9, #8b5cf6);
        }

        .card-jadwal .icon {
            background: linear-gradient(135deg, #15803d, #22a45d);
        }

        .card-device .icon {
            background: linear-gradient(135deg, #334e68, #627d98);
        }

        .card-cuti .icon {
            background: linear-gradient(135deg, #c05a0a, #e58a20);
        }

        .card-fake .icon {
            background: linear-gradient(135deg, #b91c1c, #dc4545);
        }

        .card-manual .icon {
            background: linear-gradient(135deg, #4f46a5, #7069c9);
        }

        .card-users .icon {
            background: linear-gradient(135deg, #0f766e, #2a9d8f);
        }

        .card-tracking .icon {
            background: linear-gradient(135deg, #4b5563, #788493);
        }

        @keyframes badgePulse {
            0% {
                transform: scale(1);
                box-shadow: 0 0 0 0 rgba(180, 35, 24, .35)
            }

            70% {
                transform: scale(1.05);
                box-shadow: 0 0 0 9px rgba(180, 35, 24, 0)
            }

            100% {
                transform: scale(1);
                box-shadow: 0 0 0 0 rgba(180, 35, 24, 0)
            }
        }

        .badge {
            position: absolute;
            z-index: 10;
            top: 16px;
            right: 16px;
            min-width: 28px;
            height: 28px;
            padding: 0 7px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            color: #fff;
            background: var(--danger);
            border: 2px solid #fff8f1;
            font-size: 11px;
            font-weight: 900;
            animation: badgePulse 1.8s infinite;
        }

        .text-danger {
            color: #fff !important
        }

        @media(max-width:1100px) {
            .menu-grid>.card {
                flex-basis: calc((100% - 36px) / 3);
                max-width: calc((100% - 36px) / 3);
            }
        }

        @media(max-width:820px) {
            .menu-grid>.card {
                flex-basis: calc((100% - 18px) / 2);
                max-width: calc((100% - 18px) / 2);
            }
        }

        @media(max-width:640px) {
            .header {
                min-height: 162px;
                padding: 25px 64px 28px 18px;
                justify-content: center;
            }

            .header .title {
                text-align: center;
            }

            .header .title:before {
                margin: 0 auto 12px;
            }

            .header h1 {
                font-size: 22px;
            }

            .header-brand {
                left: 16px;
                top: 18px;
                transform: none;
            }

            .header-brand img {
                max-width: 90px;
                max-height: 45px;
            }

            .logout {
                top: 18px;
                right: 17px;
                transform: none;
            }

            .container {
                padding: 20px 12px 32px
            }

            .section-status {
                display: none
            }

            .menu-grid {
                gap: 14px
            }

            .menu-grid>.card {
                flex-basis: 100%;
                max-width: 100%;
            }

            .card,
            .card a {
                min-height: 158px
            }

            .card a {
                padding: 18px
            }

            .icon {
                width: 44px;
                height: 44px;
                margin-bottom: 13px
            }

            .card-title {
                font-size: 15px
            }
        }

        .menu-grid>.card-full {
            flex: 0 0 100%;
            max-width: 100%;
        }

        .card-full {
            min-height: 150px;
        }

        .card-full a {
            min-height: 150px;
            flex-direction: row;
            align-items: center;
            gap: 18px;
            padding: 22px 25px;
        }

        .card-full .icon {
            flex: 0 0 48px;
            margin-bottom: 0;
        }

        .card-full .card-title {
            margin: 0 0 5px;
        }

        .card-full .card-desc {
            max-width: none;
        }

        @media(max-width:640px) {
            .menu-grid>.card-full {
                flex-basis: 100%;
                max-width: 100%;
            }

            .card-full,
            .card-full a {
                min-height: 120px;
            }

            .card-full a {
                padding: 18px;
            }
        }

        .menu-grid>.card-karyawan {
            flex: 0 0 100%;
            max-width: 100%;
        }

        .card-karyawan {
            min-height: auto;
            padding: 0;
            transition: transform .25s ease,
                box-shadow .25s ease,
                border-color .25s ease;
        }

        .card-karyawan:hover {
            transform: translateY(-5px);
            box-shadow: 0 25px 60px rgba(78, 38, 13, .21);
            border-color: rgba(138, 63, 27, .27);
        }

        .employee-summary {
            padding: 22px 24px;
        }

        .employee-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }

        .employee-header .icon {
            flex: 0 0 48px;
            margin: 0;
        }

        .employee-header .card-title {
            margin-bottom: 5px;
        }

        .employee-stats {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 12px;
        }

        .employee-stat {
            min-height: 82px;
            padding: 14px 16px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-radius: 15px;
            border: 1px solid rgba(138, 63, 27, .12);
            background: #fff;
        }

        .employee-stat .stat-icon {
            width: 38px;
            height: 38px;
            flex: 0 0 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            color: #fff;
        }

        .employee-stat .stat-label {
            display: block;
            margin-bottom: 4px;
            color: var(--muted);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .4px;
        }

        .employee-stat strong {
            display: block;
            color: #35190c;
            font-size: 24px;
            line-height: 1;
        }

        .employee-stat strong {
            display: block;
            color: #35190c;
            font-size: 24px;
            line-height: 1;

            font-variant-numeric: tabular-nums;
        }

        /* Icon masing-masing */
        .stat-pns .stat-icon {
            background: linear-gradient(135deg, #295a87, #4385bd);
        }

        .stat-blu .stat-icon {
            background: linear-gradient(135deg, #176b3a, #31915b);
        }

        .stat-thl .stat-icon {
            background: linear-gradient(135deg, #a15a10, #d28728);
        }

        .stat-outsourcing .stat-icon {
            background: linear-gradient(135deg, #6b4a87, #9271ad);
        }

        .stat-total .stat-icon {
            background: linear-gradient(135deg, #713012, #9b4b21);
        }

        .stat-total {
            background: linear-gradient(135deg, #fff8f1, #f7eadc);
        }


        /* Tablet */
        @media(max-width:900px) {
            .employee-stats {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        /* Mobile */
        @media(max-width:640px) {

            /* =========================
                HEADER MOBILE
            ========================== */
            .header {
                min-height: 185px;
                padding: 65px 20px 25px;
                display: flex;
                align-items: center;
                justify-content: center;
                border-radius: 0 0 24px 24px;
            }

            /* Logo kiri atas */
            .header-brand {
                position: absolute;
                top: 16px;
                left: 18px;
                transform: none;
            }

            .header-brand img {
                width: auto;
                max-width: 105px;
                max-height: 42px;
                object-fit: contain;
            }

            /* Judul tengah */
            .header .title {
                width: 100%;
                text-align: center;
            }

            /* Hilangkan icon dashboard di mobile */
            .header .title:before {
                display: none;
            }

            .header h1 {
                margin: 0;
                font-size: 21px;
                line-height: 1.25;
                letter-spacing: -.3px;
            }

            .header h5 {
                margin-top: 9px;
                font-size: 11px;
                line-height: 1.6;
            }

            /* Role admin turun agar lebih rapi */
            .header-role {
                display: flex;
                width: fit-content;
                margin: 7px auto 0;
                padding: 4px 10px;
            }

            /* Power kanan atas */
            .logout {
                top: 16px;
                right: 18px;
                transform: none;
            }

            .btn-power {
                width: 40px;
                height: 40px;
                border-radius: 12px;
            }


            /* =========================
            CONTENT MOBILE
            ========================== */

            .container {
                padding: 20px 12px 32px;
            }

            .section-status {
                display: none;
            }

            .menu-grid {
                gap: 14px;
            }

            .menu-grid>.card {
                flex-basis: 100%;
                max-width: 100%;
            }


            /* =========================
            KARYAWAN
            ========================== */

            .card-karyawan {
                min-height: auto;
            }

            .employee-summary {
                padding: 18px;
            }

            .employee-header {
                margin-bottom: 17px;
            }

            .employee-stats {
                grid-template-columns: repeat(2, 1fr);
                gap: 10px;
            }

            .employee-stat {
                min-height: 72px;
                padding: 11px;
            }

            .employee-stat strong {
                font-size: 20px;
            }

            .employee-stat .stat-icon {
                width: 34px;
                height: 34px;
                flex-basis: 34px;
            }

            .stat-total {
                grid-column: 1 / -1;
            }
        }
    </style>
</head>

<body>
    <?php
    $role = $this->session->userdata('role');
    $role_label = $role === 'approver_simrs' ? 'Penyetuju Akses SIMRS' : $role;
    ?>

    <!-- HEADER -->
    <div class="header">

        <!-- KIRI : LOGO ARSITA -->
        <div class="header-brand">
            <img src="<?= base_url('assets/image/logo-arsita.png') ?>" alt="Logo ARSITA">
        </div>

        <!-- TENGAH : JUDUL -->
        <div class="title">
            <h1>Dashboard Admin ARSITA</h1>
            <h5>
                Halo, <?= htmlspecialchars($user_name) ?>
                <span class="header-role">
                    <i class="fa-solid fa-user-shield"></i>
                    <?= htmlspecialchars($role_label) ?>
                </span>
            </h5>
        </div>

        <!-- KANAN : LOGOUT -->
        <div class="logout">
            <a href="<?= base_url('index.php/admin/login/logout') ?>"
                class="btn-power">
                <i class="fas fa-power-off"></i>
                <span>Logout</span>
            </a>
        </div>

    </div>

    <!-- CONTENT -->
    <div class="container">
        <div class="section-heading">
            <div class="section-main">
                <div class="section-icon">
                    <i class="fa-solid fa-circle-info"></i>
                </div>
                <div>
                    <h2>Pusat Informasi</h2>
                    <p><?= $role === 'approver_simrs' ? 'Gunakan ARSITA pada ponsel untuk mengakses SIMRS melalui QR.' : 'Kelola presensi, jadwal kerja, data pegawai, perangkat, dan akses sistem.' ?></p>
                </div>
            </div>
            <div class="section-status">
                <i class="fa-solid fa-circle-check"></i>
                Sistem Presensi Digital
            </div>
        </div>

        <!-- MENU GRID -->
        <div class="menu-grid">

            <?php if ($role === 'approver_simrs'): ?>
                <!-- Akses tanpa HP disembunyikan sementara; proses backend dan riwayat tetap dipertahankan. -->
                <div class="card card-manual" hidden style="display:none!important">
                    <a href="<?= base_url('index.php/admin/simrs_access') ?>">
                        <div class="icon"><i class="fa-solid fa-user-check"></i></div>
                        <div class="card-title">Persetujuan Akses SIMRS</div>
                        <div class="card-desc">
                            Tinjau permintaan dokter yang tidak membawa HP
                        </div>
                    </a>
                </div>
            <?php endif; ?>

            <?php if ($role == 'admin'): ?>

                <!-- === KPI JUMLAH KARYAWAN === -->
                <div class="card card-karyawan">
                    <div class="employee-summary">

                        <div class="employee-header">
                            <div class="icon">
                                <i class="fa-solid fa-layer-group"></i>
                            </div>
                            <div>
                                <div class="card-title">Data Pegawai</div>
                                <div class="card-desc">Rekap jumlah pegawai berdasarkan status kepegawaian</div>
                            </div>
                        </div>

                        <div class="employee-stats">

                            <!-- PNS -->
                            <div class="employee-stat stat-pns">
                                <div class="stat-icon">
                                    <i class="fa-solid fa-user-tie"></i>
                                </div>
                                <div>
                                    <span class="stat-label">PNS</span>
                                    <strong class="count-up" data-count="<?= (int) $count_pns ?>">0</strong>
                                </div>
                            </div>

                            <!-- BLU -->
                            <div class="employee-stat stat-blu">
                                <div class="stat-icon">
                                    <i class="fa-solid fa-building"></i>
                                </div>
                                <div>
                                    <span class="stat-label">BLU</span>
                                    <strong class="count-up" data-count="<?= (int) $count_blu ?>">0</strong>
                                </div>
                            </div>

                            <!-- THL -->
                            <div class="employee-stat stat-thl">
                                <div class="stat-icon">
                                    <i class="fa-solid fa-user"></i>
                                </div>
                                <div>
                                    <span class="stat-label">THL</span>
                                    <strong class="count-up" data-count="<?= (int) $count_thl ?>">0</strong>
                                </div>
                            </div>

                            <!-- OUTSOURCING -->
                            <div class="employee-stat stat-outsourcing">
                                <div class="stat-icon">
                                    <i class="fa-solid fa-people-group"></i>
                                </div>
                                <div>
                                    <span class="stat-label">OUTSOURCING</span>
                                    <strong class="count-up" data-count="<?= (int) $count_outsourcing ?>">0</strong>
                                </div>
                            </div>

                            <?php if ($count_zro > 0) { ?>
                                <!-- STATUS BELUM ADA -->
                                <div class="employee-stat stat-outsourcing">
                                    <div class="stat-icon">
                                        <i class="fa-solid fa-people-group"></i>
                                    </div>
                                    <div>
                                        <span class="stat-label">BELUM ADA STS</span>
                                        <strong class="count-up" data-count="<?= (int) $count_zro ?>">0</strong>
                                    </div>
                                </div>
                            <?php } ?>

                            <!-- TOTAL -->
                            <div class="employee-stat stat-total">
                                <div class="stat-icon">
                                    <i class="fa-solid fa-users"></i>
                                </div>
                                <div>
                                    <span class="stat-label">TOTAL PEGAWAI</span>
                                    <strong class="count-up" data-count="<?= (int) $count_total_karyawan ?>">0</strong>
                                </div>
                            </div>

                        </div>

                    </div>
                </div>

                <!-- === LIVE QR === -->
                <div class="card card-live">
                    <a href="<?= base_url('index.php/admin/liveqr') ?>">
                        <div class="icon"><i class="fa-solid fa-qrcode"></i></div>
                        <div class="card-title">Live QR</div>
                        <div class="card-desc">
                            Generate QR presensi real-time
                        </div>
                    </a>
                </div>

                <!-- === KUNCI LAYAR QR === -->
                <?php if (!empty($liveqr_keys_required)): ?>
                <div class="card card-live">
                    <a href="<?= base_url('index.php/admin/kiosk_keys') ?>">
                        <div class="icon"><i class="fa-solid fa-key"></i></div>
                        <div class="card-title">Kunci Layar QR</div>
                        <div class="card-desc">
                            Buat, nonaktifkan, dan pasang kunci layar presensi
                        </div>
                    </a>
                </div>
                <?php endif; ?>

                <!-- === MASTER ==== -->
                <div class="card card-master">
                    <a href="<?= base_url('index.php/admin/master') ?>">
                        <div class="icon"><i class="fa-solid fa-database"></i></div>
                        <div class="card-title">Master Data</div>
                        <div class="card-desc">
                            Lihat dan menambahkan data master
                        </div>
                    </a>
                </div>

            <?php endif; ?>

            <!-- === REKAP HARIAN ==== -->
            <?php if ($role == 'admin'): ?>
                <div class="card card-harian">
                    <a href="<?= base_url('index.php/admin/rekap') ?>">
                        <div class="icon"><i class="fa-solid fa-calendar-week"></i></div>
                        <div class="card-title">Presensi Harian</div>
                        <div class="card-desc">
                            Lihat data kehadiran pegawai per hari
                        </div>
                    </a>
                </div>

                <!-- === REKAP BULANAN === -->
                <div class="card card-bulanan">
                    <a href="<?= base_url('index.php/admin/rekap_bulanan') ?>">
                        <div class="icon"><i class="fa-solid fa-calendar-days"></i></div>
                        <div class="card-title">Presensi Bulanan</div>
                        <div class="card-desc">
                            Lihat data kehadiran pegawai dalam satu bulan
                        </div>
                    </a>
                </div>

                <!-- === JADWAL KERJA === -->
                <?php if ($role == 'admin' || $role == 'user'): ?>
                    <div class="card card-jadwal">
                        <a href="<?= base_url('index.php/admin/jadwal') ?>">
                            <div class="icon"><i class="fa-solid fa-calendar-check"></i></div>
                            <div class="card-title">Jadwal Kerja</div>
                            <div class="card-desc">
                                Lihat dan buat jadwal kerja pegawai
                            </div>
                        </a>
                    </div>
                <?php endif; ?>

                <!-- === RESET DEVICE === -->
                <div class="card card-device">
                    <a href="<?= base_url('index.php/admin/device') ?>">
                        <div class="icon"><i class="fa-solid fa-laptop"></i></div>
                        <div class="card-title">Perangkat</div>
                        <div class="card-desc">
                            Lihat dan reset perangkat yang terdaftar
                        </div>
                    </a>
                </div>

                <!-- === ABSEN MANUAL === -->
                <!-- <div class="card">
                    <a href="<?= base_url('index.php/admin/absen_manual') ?>">
                        <div class="icon">📱✏️</div>
                        <div class="card-title">Absen Manual</div>
                        <div class="card-desc">
                            Input absensi pegawai secara manual
                        </div>
                    </a>
                </div> -->

                <!-- === PERMOHONAN CUTI === -->
                <div class="card card-cuti">
                    <a href="<?= base_url('index.php/admin/cuti') ?>">
                        <div class="icon"><i class="fa-solid fa-file-signature"></i></div>
                        <div class="card-title">Permohonan Cuti, Izin, Sakit</div>
                        <div class="card-desc">Lihat dan setujui permohonan cuti, ijin dan sakit pegawai</div>

                        <!-- Badge jumlah cuti menunggu -->
                        <span id="badgeCuti"
                            class="badge"
                            style="<?= ($count_cuti > 0) ? '' : 'display:none;' ?>">
                            <?= $count_cuti ?>
                        </span>
                    </a>
                </div>

                <!--=== FAKE GPS ====-->
                <div class="card card-fake">
                    <a href="<?= base_url('index.php/admin/fake_gps_logs') ?>">
                        <div class="icon text-danger">
                            <i class="fa-solid fa-location-crosshairs"></i>
                        </div>
                        <div class="card-title">Indikasi Fake GPS</div>
                        <div class="card-desc">
                            Lihat dan blokir indikasi Fake GPS
                        </div>
                    </a>
                </div>

                <!-- === PERMOHONAN IZIN/SAKIT === -->
                <!-- <div class="card">
                    <a href="<?= base_url('index.php/admin/permohonan_ijin_sakit') ?>">
                        <div class="icon">⏰</div>
                        <div class="card-title">Permohonan Ijin/Sakit</div>
                        <div class="card-desc">
                            Lihat dan setujui ijin atau sakit pegawai
                        </div>
                    </a>
                </div> -->

                <!-- === VERIFIKASI AKUN SIMRS === -->
                <div class="card card-master">
                    <a href="<?= base_url('index.php/admin/simrs_account_verification') ?>">
                        <div class="icon"><i class="fa-solid fa-id-card-clip"></i></div>
                        <div class="card-title">Verifikasi Akun SIMRS</div>
                        <div class="card-desc">
                            Cocokkan NIK dokter dan hubungkan akun SIMRS
                        </div>
                    </a>
                </div>

                <!-- === PERSETUJUAN AKSES SIMRS === -->
                <div class="card card-manual" hidden style="display:none!important">
                    <a href="<?= base_url('index.php/admin/simrs_access') ?>">
                        <div class="icon"><i class="fa-solid fa-user-check"></i></div>
                        <div class="card-title">Persetujuan Akses SIMRS</div>
                        <div class="card-desc">
                            Tinjau permintaan dokter yang tidak membawa HP
                        </div>
                    </a>
                </div>

                <!-- === MONITORING AKSES SIMRS === -->
                <div class="card card-tracking" hidden style="display:none!important">
                    <a href="<?= base_url('index.php/admin/simrs_access_monitor') ?>">
                        <div class="icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
                        <div class="card-title">Monitoring Akses SIMRS</div>
                        <div class="card-desc">
                            Pantau login dokter, modul, perangkat dan riwayat logout
                        </div>
                    </a>
                </div>

                <!-- === ABSENSI DOKTER HARIAN === -->
                <div class="card card-harian">
                    <a href="<?= base_url('index.php/admin/rekap_absensi_dokter/harian') ?>">
                        <div class="icon"><i class="fa-solid fa-user-doctor"></i></div>
                        <div class="card-title">Absensi Dokter Harian</div>
                        <div class="card-desc">
                            Rekap jam masuk dan jam pulang dokter per hari
                        </div>
                    </a>
                </div>

                <!-- === ABSENSI DOKTER BULANAN === -->
                <div class="card card-bulanan">
                    <a href="<?= base_url('index.php/admin/rekap_absensi_dokter/bulanan') ?>">
                        <div class="icon"><i class="fa-solid fa-calendar-check"></i></div>
                        <div class="card-title">Absensi Dokter Bulanan</div>
                        <div class="card-desc">
                            Rekap hari hadir dokter dan rincian akses setiap tanggal
                        </div>
                    </a>
                </div>

                <!-- === APROVE PRESENSI MANUAL === -->
                <div class="card card-manual">
                    <a href="<?= base_url('index.php/admin/presensi_manual') ?>">
                        <div class="icon"><i class="fa-solid fa-pen-to-square"></i></div>
                        <div class="card-title">Presensi Manual</div>
                        <div class="card-desc">
                            Lihat dan setujui presensi manual
                        </div>
                    </a>
                </div>

                <!-- === USER MANAGEMENT === -->
                <div class="card card-users">
                    <a href="<?= base_url('index.php/admin/users') ?>">
                        <div class="icon"><i class="fa-solid fa-users-gear"></i></div>
                        <div class="card-title">User Management</div>
                        <div class="card-desc">
                            Tambah, edit, atau hapus pengguna sistem
                        </div>
                    </a>
                </div>

                <!-- === TRACKING === -->
                <div class="card card-tracking">
                    <!-- <a href="<?= base_url('index.php/admin/tracking') ?>"> -->
                    <a href="">
                        <div class="icon"><i class="fa-solid fa-chart-line"></i></div>
                        <div class="card-title">Tracking</div>
                        <div class="card-desc">
                            Tracking Pegawai
                        </div>
                    </a>
                </div>

                <?php
                if ($this->session->userdata('user_id') == 24 || $this->session->userdata('user_id') == 17 || $this->session->userdata('user_id') == 2) {;
                ?>
                    <!-- === UPLOAD EXCEL === -->
                    <div class="card card-tracking">
                        <a href="<?= base_url('index.php/admin/Upload_slipgaji') ?>">
                            <!-- <a href=""> -->
                            <div class="icon"><i class="fa fa-wallet"></i></div>
                            <div class="card-title">Slip Gaji BLU</div>
                            <div class="card-desc">
                                Upload Slip Gaji BLU
                            </div>
                        </a>
                    </div>
                <?php
                }
                if ($this->session->userdata('user_id') == 25 || $this->session->userdata('user_id') == 17 || $this->session->userdata('user_id') == 2) {;
                ?>
                    <div class="card card-tracking">
                        <a href="<?= base_url('index.php/admin/Upload_slipgaji_pns') ?>">
                            <!-- <a href=""> -->
                            <div class="icon"><i class="fa fa-wallet"></i></div>
                            <div class="card-title">Slip Gaji PNS</div>
                            <div class="card-desc">
                                Upload Slip Gaji PNS
                            </div>
                        </a>
                    </div>
                <?php }
                if ($this->session->userdata('user_id') == 24 || $this->session->userdata('user_id') == 17 || $this->session->userdata('user_id') == 2) {;
                ?>
                    <div class="card card-tracking">
                        <a href="<?= base_url('index.php/admin/Upload_slipgaji_thl') ?>">
                            <!-- <a href=""> -->
                            <div class="icon"><i class="fa fa-wallet"></i></div>
                            <div class="card-title">Slip Gaji THL</div>
                            <div class="card-desc">
                                Upload Slip Gaji THL
                            </div>
                        </a>
                    </div>
                <?php } ?>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($role !== 'approver_simrs'): ?>
    <script>
        function loadCutiCount() {
            if (document.hidden) return;
            $.ajax({
                url: '<?= base_url("index.php/admin/dashboard/count_cuti") ?>',
                type: 'GET',
                dataType: 'json',
                success: function(res) {
                    const badge = $('#badgeCuti');
                    const count = parseInt(res.count) || 0;

                    badge.text(count);

                    if (count > 0) {
                        badge.show();
                        badge.css('animation', 'badgePulse 1.8s infinite');
                    } else {
                        badge.hide();
                        badge.css('animation', 'none');
                    }
                }
            });
        }

        $(document).ready(function() {
            loadCutiCount(); // load awal
            setInterval(loadCutiCount, 30000); // refresh tiap 30 detik
            document.addEventListener('visibilitychange', loadCutiCount); // langsung saat tab dibuka lagi
        });
    </script>
    <?php endif; ?>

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

                    /* easing - cepat di awal, melambat menjelang selesai */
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
