# Monitoring akses dokter SIMRS untuk admin/SDM

Tanggal: 24 Oktober 2026, Asia/Jakarta.

Menu baru **Monitoring Akses SIMRS** tersedia pada dashboard admin ARSITA, terpisah dari Verifikasi Akun SIMRS dan Persetujuan Akses SIMRS.

Alamat: `https://rsup-drsitanala.net/absen_qr_dev/index.php/admin/simrs_access_monitor`

## Isi monitoring

- Riwayat login dokter melalui QR ARSITA, persetujuan manual SDM dan username/password.
- Nama dokter/akun, modul, poli/unit/ruang, IP dan informasi browser perangkat.
- Waktu masuk, aktivitas terakhir, status sesi, waktu keluar dan alasan logout/pindah perangkat.
- Nama admin penyetuju untuk akses manual.
- Filter tanggal masuk, dokter/akun/IP, cara masuk, status dan modul; pagination 10/20/50 baris serta pilihan pembaruan otomatis 30 detik.

Tampilan mengikuti halaman Verifikasi Akun SIMRS: header dan warna ARSITA, panel ringkasan/filter, ikon Font Awesome lokal serta tabel desktop dan kartu pada ponsel. Ringkasan menghitung seluruh hasil filter, bukan hanya halaman yang terlihat.

## Sumber data dan arti status

Sumber utama adalah **192.168.1.8 → db_absen_qr.simrs_active_sessions**, yakni sesi yang sudah berhasil diaktifkan oleh SIMRS. Nama akun/dokter dan admin penyetuju memakai snapshot dari tabel request/audit yang sesuai dengan identitas dan referensi login.

`simrs_access_logs` dapat berisi persetujuan QR sebelum desktop berhasil masuk. Persetujuan itu tidak dihitung sebagai login berhasil apabila belum memiliki sesi registry. Pengajuan yang baru disetujui SDM juga tetap dipantau pada menu Persetujuan Akses SIMRS sampai proses login berhasil.

Status aktif mengikuti registry dan batas waktu sesi aplikasi. Baris yang masih bertanda aktif di database tetapi batas waktunya terlewati ditampilkan **Batas sesi terlewati** tanpa mengubah database atau mengarang waktu logout. Waktu keluar hanya ditampilkan jika `logout_at` terisi. Riwayat akses ini tidak menyatakan kehadiran fisik dokter.

## File aplikasi yang ditambah/diubah

| Path lengkap | Perubahan |
| --- | --- |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\admin\Simrs_access_monitor.php` | Baru: halaman dan endpoint data GET, otorisasi admin/MFA serta validasi filter. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_access_monitor_model.php` | Baru: query monitoring, snapshot identitas, ringkasan, filter dan pagination; seluruh query hanya baca. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\views\admin\simrs_access_monitor.php` | Baru: tampilan monitoring, filter, detail perangkat/logout, pagination dan pembaruan data. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\views\admin\dashboard.php` | Ditambah satu kartu Monitoring Akses SIMRS di kelompok admin. |

Tidak ada file SIMRS di server 1.2 yang diubah untuk fitur ini. Tidak ada perubahan struktur tabel, alur login, persetujuan SDM, scan/lokasi, logout atau presensi. Tidak perlu menjalankan query migrasi.

## Validasi

- PHP **7.4.25** aktual: **86 assertion model** dan **101 assertion controller/admin** lulus. Memeriksa otorisasi, MFA/token, filter, pagination, sumber login berhasil, duplikasi join, kegagalan query, escaping pencarian dan tidak adanya penulisan database.
- **23 tes UI** lulus, termasuk metode QR/SDM/password, alasan keluar, keamanan metadata, filter GET, pagination, timeout/retry, respons terlambat, pembaruan otomatis dan tampilan ponsel.
- Chrome aktual desktop/ponsel lulus: ikon lokal tampil, halaman tidak melebar, filter/pagination dan pemulihan koneksi berjalan tanpa exception. Data dan permintaan monitoring pada browser memakai fixture tiruan, tanpa login atau keputusan SDM nyata.
- Pengecekan model terhadap database 1.8 dilakukan hanya dengan SELECT/SHOW. Saat dicek untuk rentang 1–24 Oktober 2026, model menghasilkan **50 sesi**, sama dengan hitungan langsung registry: **36 QR, 13 manual, 1 password**. Halaman 1 dan 2 masing-masing memuat 20 baris tanpa duplikasi. Angka ini adalah hasil pengecekan saat pengerjaan dan dapat bertambah.
- Kedua route halaman/data mengembalikan HTTP 401 untuk permintaan tanpa login admin, tanpa membocorkan baris sesi; header `no-store` aktif.
- Seluruh probe sementara sudah dihapus dan browser pengujian ditutup. Tidak ada login, approval, data karyawan atau isi tabel yang diubah.

File tes baru berada di `tests/simrs_access/monitoring_model.test.php`, `monitoring_admin.test.php`, `frontend/monitoring_ui.test.cjs` dan `frontend/monitoring_browser_smoke.cjs`. Screenshot fixture: `frontend/monitoring-access-desktop.png` dan `frontend/monitoring-access-mobile.png`.
