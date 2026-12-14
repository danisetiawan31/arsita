<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jadwal Kerja Harian</title>

    <!-- CSS Select2 -->
    <link href="<?= base_url('assets/vendor/select2/select2.min.css') ?>" rel="stylesheet" />
    <!-- SweetAlert CDN -->
    <script src="<?= base_url('assets/vendor/sweetalert2/sweetalert2.all.min.js') ?>"></script>


    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f8;
            padding: 15px;
        }

        .card {
            background: #fff;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, .1);
        }

        .row {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 10px;
        }

        input,
        select {
            padding: 8px;
            border-radius: 6px;
            border: 1px solid #ccc;
        }

        button {
            padding: 8px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
        }

        .btn-add {
            background: #0d6efd;
            color: #fff;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 700px;
        }

        th,
        td {
            padding: 8px;
            border-bottom: 1px solid #ddd;
            text-align: center;
        }

        th {
            background: #f1f1f1;
        }

        .badge {
            padding: 4px 8px;
            border-radius: 4px;
            color: #fff;
            font-size: 12px;
        }

        .badge-kerja {
            background: #198754;
        }

        .badge-libur {
            background: #dc3545;
        }

        /* MODAL */
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            align-items: center;
            justify-content: center;
            z-index: 999;
        }

        .modal-box {
            background: #fff;
            width: 95%;
            max-width: 600px;
            /* Lebih lebar */
            border-radius: 10px;
            padding: 20px;
            /* Lebih lega */
        }

        .modal-box h4 {
            margin-top: 0;
            margin-bottom: 15px;
        }

        .modal-box input,
        .modal-box select {
            width: 100%;
            /* Select2 dan input lebar penuh */
            margin-bottom: 10px;
            padding: 8px;
            border-radius: 5px;
            border: 1px solid #ccc;
        }

        .modal-actions {
            text-align: right;
            margin-top: 15px;
        }

        .modal-actions button {
            margin-left: 5px;
        }

        /* Header */
        .header {
            background: linear-gradient(135deg, #793b02ff, #793b02ff);
            color: #fff;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }

        .header h2 {
            margin: 0;
            font-size: 20px;
        }

        .header a {
            color: #fff;
            text-decoration: none;
            margin-left: 10px;
        }

        @media (max-width:600px) {
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
        }
    </style>
</head>

<body>

    <div class="header">
        <h2>📅 Jadwal Kerja Harian (Override)</h2>
        <div class="nav">
            👤 Admin: <b><?= htmlspecialchars($this->session->userdata('admin_name')) ?></b> |
            <a href="<?= base_url('index.php/admin/dashboard') ?>">Dashboard</a> |
            <a href="<?= base_url('index.php/admin/login/logout') ?>">Logout</a>
        </div>
    </div>

    <!-- FILTER -->
    <div class="card">
        <form method="get" class="row">
            <input type="text" name="keyword" placeholder="Cari nama pegawai" value="<?= htmlspecialchars($keyword) ?>">

            <select name="divisi_id" id="filter_divisi" style="width:150px;">
                <option value="">Semua Divisi</option>
                <?php foreach ($divisi as $d): ?>
                    <option value="<?= (int) $d->divisiid ?>" <?= $divisi_id == $d->divisiid ? 'selected' : '' ?>><?= html_escape($d->namadiv) ?></option>
                <?php endforeach ?>
            </select>

            <select name="bulan">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= sprintf('%02d', $m) ?>" <?= $bulan == $m ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                <?php endfor ?>
            </select>

            <select name="tahun">
                <?php for ($y = date('Y') - 2; $y <= date('Y') + 1; $y++): ?>
                    <option value="<?= $y ?>" <?= $tahun == $y ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor ?>
            </select>

            <button type="submit">🔍 Filter</button>
            <button type="button" onclick="openTambah()">➕ Tambah</button>
        </form>
    </div>

    <!-- TABLE -->
    <div class="card">
        <div style="overflow-x:auto;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Nama</th>
                        <th>Divisi</th>
                        <th>Masuk</th>
                        <th>Pulang</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($jadwal as $j): ?>
                        <tr>
                            <td><?= html_escape($j->tanggal) ?></td>
                            <td><?= html_escape($j->nama) ?></td>
                            <td><?= html_escape($j->nama_divisi) ?></td>
                            <td><?= html_escape($j->jam_masuk ?: '-') ?></td>
                            <td><?= html_escape($j->jam_pulang ?: '-') ?></td>
                            <td>
                                <span class="badge <?= $j->is_libur ? 'badge-libur' : 'badge-kerja' ?>"><?= $j->is_libur ? 'LIBUR' : 'KERJA' ?></span>
                            </td>
                            <td>
                                <!-- Tombol Edit -->
                                <button type="button" onclick='openEdit(<?= json_encode($j, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>✏️</button>
                                <!-- Tombol Delete pakai Swal -->
                                <button type="button" onclick="confirmDelete(<?= html_escape(json_encode(site_url('admin/jadwal_override/delete/' . (int) $j->id), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>)" style="color:#dc3545; border:none; background:none; cursor:pointer;">
                                    🗑️
                                </button>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL TAMBAH -->
    <div class="modal" id="modalTambah">
        <div class="modal-box">
            <h4>➕ Tambah Jadwal</h4>
            <form method="post" action="<?= site_url('admin/jadwal_override/store') ?>" id="formTambah">
                <?php if (isset($this->security)): ?>
                    <input type="hidden" name="<?= htmlspecialchars($this->security->get_csrf_token_name(), ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($this->security->get_csrf_hash(), ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <div class="row">
                    <select name="divisi_id" id="t_divisi" required></select>
                    <select name="karyawan_id" id="t_pegawai" required></select>
                </div>
                <div class="row"><input type="date" name="tanggal" required></div>
                <div class="row">
                    <input type="time" name="jam_masuk">
                    <input type="time" name="jam_pulang">
                </div>
                <div class="row"><label><input type="checkbox" name="is_libur" id="t_libur"> Libur</label></div>
                <input type="text" name="keterangan" placeholder="Keterangan">
                <div class="modal-actions">
                    <button class="btn-add">Simpan</button>
                    <button type="button" onclick="closeModal()">Batal</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL EDIT -->
    <div class="modal" id="modalEdit">
        <div class="modal-box">
            <h4>✏️ Edit Jadwal</h4>
            <form method="post" id="formEdit">
                <?php if (isset($this->security)): ?>
                    <input type="hidden" name="<?= htmlspecialchars($this->security->get_csrf_token_name(), ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($this->security->get_csrf_hash(), ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <input type="hidden" name="id" id="e_id">
                <div class="row">
                    <select name="divisi_id" id="e_divisi" required></select>
                    <select name="karyawan_id" id="e_pegawai" required></select>
                </div>
                <input type="date" name="tanggal" id="e_tanggal" readonly>
                <input type="time" name="jam_masuk" id="e_masuk">
                <input type="time" name="jam_pulang" id="e_pulang">
                <label><input type="checkbox" name="is_libur" id="e_libur"> Libur</label>
                <input type="text" name="keterangan" id="e_keterangan">
                <div class="modal-actions">
                    <button class="btn-add">Update</button>
                    <button type="button" onclick="closeModal()">Batal</button>
                </div>
            </form>
        </div>
    </div>

    <!-- JS -->
    <script src="<?= base_url('assets/vendor/jquery/jquery-3.7.1.min.js') ?>"></script>
    <script src="<?= base_url('assets/vendor/select2/select2.min.js') ?>"></script>
    <script>
        const divisi = <?= json_encode($divisi, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        const pegawai = <?= json_encode($pegawai, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

        const t_divisi = $('#t_divisi');
        const t_pegawai = $('#t_pegawai');
        const e_divisi = $('#e_divisi');
        const e_pegawai = $('#e_pegawai');
        const t_libur = $('#t_libur');
        const e_libur = $('#e_libur');

        // Init select2
        $(document).ready(function() {
            t_divisi.select2({
                placeholder: 'Pilih Divisi',
                width: '100%'
            }); // Lebar penuh modal
            t_pegawai.select2({
                placeholder: 'Pilih Pegawai',
                width: '100%'
            });
            e_divisi.select2({
                placeholder: 'Pilih Divisi',
                width: '100%'
            });
            e_pegawai.select2({
                placeholder: 'Pilih Pegawai',
                width: '100%'
            });

            fillDivisiOptions();
        });

        function fillDivisiOptions() {
            [t_divisi, e_divisi].forEach(sel => {
                sel.empty().append($('<option>').val('').text('Pilih Divisi'));
                divisi.forEach(d => sel.append($('<option>').val(d.divisiid).text(d.namadiv)));
            });
        }

        function filterPegawai(divisiId, target) {
            target.empty().append($('<option>').val('').text('Pilih Pegawai'));
            pegawai.forEach(p => {
                if (!divisiId || p.divisiid == divisiId) {
                    target.append($('<option>').val(p.karyawanid).text(p.nama_asli));
                }
            });
            target.val('').trigger('change');
        }

        // Event change
        t_divisi.on('change', () => filterPegawai(t_divisi.val(), t_pegawai));
        e_divisi.on('change', () => filterPegawai(e_divisi.val(), e_pegawai));

        // Libur disable jam
        t_libur.on('change', () => {
            $('#modalTambah [name="jam_masuk"]').prop('disabled', t_libur.is(':checked'));
            $('#modalTambah [name="jam_pulang"]').prop('disabled', t_libur.is(':checked'));
        });
        e_libur.on('change', () => {
            $('#modalEdit [name="jam_masuk"]').prop('disabled', e_libur.is(':checked'));
            $('#modalEdit [name="jam_pulang"]').prop('disabled', e_libur.is(':checked'));
        });

        // Open / Close modal
        function openTambah() {
            $('#formTambah')[0].reset();
            t_pegawai.html('<option value="">Pilih Pegawai</option>').trigger('change');
            t_divisi.val('').trigger('change');
            t_libur.prop('checked', false);
            $('#modalTambah').css('display', 'flex');
        }

        function openEdit(data) {
            $('#modalEdit').css('display', 'flex');
            $('#formEdit').attr('action', '<?= site_url("admin/jadwal_override/update") ?>/' + data.id);

            $('#e_id').val(data.id);
            $('#e_tanggal').val(data.tanggal);
            e_divisi.val(data.divisiid).trigger('change');
            filterPegawai(data.divisiid, e_pegawai);
            e_pegawai.val(data.karyawan_id).trigger('change');

            $('#e_masuk').val(data.jam_masuk || '');
            $('#e_pulang').val(data.jam_pulang || '');
            e_libur.prop('checked', data.is_libur == 1);
            $('#e_keterangan').val(data.keterangan || '');
        }

        function closeModal() {
            $('.modal').css('display', 'none');
        }
    </script>
    <script>
        <?php if ($this->session->flashdata('error')): ?>
            Swal.fire({
                icon: 'error',
                title: 'Oops...',
                text: <?= json_encode($this->session->flashdata('error'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
            });
        <?php endif; ?>

        <?php if ($this->session->flashdata('success')): ?>
            Swal.fire({
                icon: 'success',
                title: 'Berhasil',
                text: <?= json_encode($this->session->flashdata('success'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
            });
        <?php endif; ?>
    </script>
    <script>
        function confirmDelete(url) {
            Swal.fire({
                title: 'Hapus Jadwal?',
                text: "Data yang dihapus tidak bisa dikembalikan!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Ya, hapus!',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    var form = document.createElement('form');
                    form.method = 'POST';
                    form.action = url;
                    <?php if (isset($this->security)): ?>
                    var csrfInput = document.createElement('input');
                    csrfInput.type = 'hidden';
                    csrfInput.name = <?= json_encode($this->security->get_csrf_token_name(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
                    csrfInput.value = <?= json_encode($this->security->get_csrf_hash(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
                    form.appendChild(csrfInput);
                    <?php endif; ?>
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        }
    </script>


</body>

</html>