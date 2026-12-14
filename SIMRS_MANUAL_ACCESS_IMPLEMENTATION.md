# Persetujuan akses SIMRS untuk dokter yang tidak membawa HP

Status terbaru: alur Login sebagai Dokter tanpa username/password, registry sesi dan SQL tambahan dijelaskan di [SIMRS_DOCTOR_QR_IMPLEMENTATION.md](SIMRS_DOCTOR_QR_IMPLEMENTATION.md). Tabel manual sudah tersedia; dua tabel SSO baru masih perlu dieksekusi manual. Bagian berikut mencatat tahap implementasi sebelumnya.

Tanggal: 21 Oktober 2026. Kode dan menu sudah terpasang pada dua direktori dev. Tabel baru belum dibuat oleh agen; SQL disediakan untuk dieksekusi manual.

## Pemakaian

- Dashboard admin ARSITA dev: https://rsup-drsitanala.net/absen_qr_dev/index.php/admin/dashboard
- Menu baru: Persetujuan Akses SIMRS
- Halaman menu: https://rsup-drsitanala.net/absen_qr_dev/index.php/admin/simrs_access
- Dokter memulai permintaan dari halaman QR setelah username/password SIMRS dan mapping ARSITA dinyatakan valid.
- Tombol Tidak membawa HP membuka formulir alasan. Setelah pengajuan, SIMRS menampilkan status menunggu persetujuan.
- Admin yang sudah login dengan MFA memverifikasi identitas dokter secara langsung, mengisi catatan keputusan, lalu memilih Setujui atau Tolak.
- Persetujuan digunakan satu kali untuk konteks login tersebut, terikat dokter, akun, modul, unit, dan ruang.
- Akses manual berakhir maksimal satu jam sejak keputusan admin. Waktu ini tidak dimulai ulang saat dokter melanjutkan login.
- Batas menunggu mengikuti proses verifikasi SIMRS semula, maksimal 10 menit dari login.
- Riwayat ARSITA menandai akses ini sebagai Manual · Persetujuan admin.

## SQL yang perlu dijalankan manual

File SQL:
`\\192.168.1.5\htdocs\absen_qr_dev\database\simrs_access_manual_requests.sql`

Jalankan isi file tersebut pada server database yang memuat db_absen_qr. SQL membuat tabel simrs_access_manual_requests menggunakan InnoDB, tanpa mengubah tabel QR atau data pegawai.

Sebelum tabel tersedia, menu admin menampilkan petunjuk pemasangan dan belum menerima keputusan. Pengajuan bantuan dari SIMRS belum dapat disimpan. Jalur QR biasa tetap tersedia.

Tabel menyimpan konteks dokter/akun/modul/unit/ruang, alasan, waktu pengajuan dan kedaluwarsa, status, identitas admin pemberi keputusan, catatan keputusan, batas akses, serta waktu penggunaan persetujuan. Status yang digunakan adalah pending, approved, rejected, cancelled, dan consumed. Permintaan yang melewati batas waktu ditampilkan sebagai kedaluwarsa.

## Alur

~~~mermaid
flowchart TD
    A[Login dokter SIMRS valid dan sudah dipetakan] --> B[Halaman QR]
    B --> C{Dokter membawa HP?}
    C -- Ya --> D[Scan QR melalui ARSITA seperti sebelumnya]
    C -- Tidak --> E[Tidak membawa HP: isi alasan]
    E --> F[Permintaan menunggu di SIMRS]
    F --> G[Admin ARSITA: Persetujuan Akses SIMRS]
    G --> H[Periksa identitas dan isi catatan]
    H --> I{Keputusan admin}
    I -- Tolak --> J[SIMRS menampilkan penolakan]
    I -- Setujui --> K[SIMRS memeriksa ulang akun dan mapping]
    K --> L[Gunakan persetujuan sekali]
    L --> M[Masuk modul; akses maksimal satu jam sejak keputusan]
~~~

## File tambahan dan perubahan untuk fitur ini

| Status | Path lengkap | Keperluan |
|---|---|---|
| Diubah | `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr.php` | Pengajuan, konsumsi persetujuan, pembatalan, dan batas sesi manual. |
| Diubah | `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr_view.php` | Formulir lupa HP dan tampilan menunggu keputusan. |
| Diubah | `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr_config.php` | Pengaktifan bantuan, durasi maksimal, dan kunci integrasi baru. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\admin\Simrs_access.php` | Halaman admin, data permintaan, dan keputusan dengan proteksi sesi/formulir. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_manual_access_model.php` | Otorisasi admin dan transaksi keputusan. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\views\admin\simrs_access.php` | Daftar menunggu, formulir keputusan, dan riwayat admin. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\application\views\admin\dashboard.php` | Kartu menu Persetujuan Akses SIMRS khusus admin. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\database\simrs_access_manual_requests.sql` | SQL tabel baru untuk dieksekusi manual. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_access_model.php` | Gabungan riwayat QR dan penggunaan izin manual per dokter. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\application\config\simrs_access.php` | Kunci integrasi baru yang sama dengan SIMRS. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\client_web\js\scan_simrs.js` | Label riwayat persetujuan manual. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\client_web\scan_simrs.html` | Versi cache script scanner diperbarui. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\run.php` | Tes tambahan gabungan riwayat. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\manual_admin.test.php` | Tes otorisasi dan keputusan admin. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\manual_simrs.test.php` | Tes jalur bantuan, transaksi, penggunaan sekali, dan kedaluwarsa. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan_simrs.test.cjs` | Tes label dan keamanan riwayat manual. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\SIMRS_ACCESS_IMPLEMENTATION.md` | Penunjuk laporan tambahan manual. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\SIMRS_MANUAL_ACCESS_IMPLEMENTATION.md` | Laporan ini. |

Konfigurasi koneksi database tidak diubah. Kunci tanda tangan integrasi dev diganti dan disamakan kembali di kedua aplikasi; nilainya tidak dicantumkan di laporan.

## Pengamanan dan pencatatan

- Menu dan keputusan memerlukan sesi admin yang valid, role admin terkini, token sesi yang masih cocok dengan database, serta konfigurasi MFA aktif.
- Keputusan hanya melalui POST dengan token formulir tersendiri. Persetujuan memerlukan konfirmasi pemeriksaan identitas langsung dan catatan keputusan.
- Dokter tetap wajib mempunyai password SIMRS yang benar serta mapping ARSITA yang unik dan aktif.
- Pengajuan mengambil identitas/konteks dari sesi SIMRS yang telah diverifikasi. Browser tidak memilih dokter atau modul lain untuk permintaan tersebut.
- Saat beralih ke bantuan manual, nonce QR yang masih berlaku diakhiri dalam transaksi yang juga memeriksa persetujuan QR yang mungkin sudah lebih dahulu selesai.
- Selama menunggu keputusan manual, pembaruan QR dihentikan. Pembatalan menutup permintaan dan nonce dalam satu transaksi.
- Penggunaan persetujuan memakai penguncian baris dan pembaruan bersyarat; persetujuan yang ditolak, dibatalkan, kedaluwarsa, atau sudah dipakai tidak dapat membuka sesi baru.
- Identitas admin pemberi keputusan diambil dari akun database yang terautentikasi.
- ST_AKSES_SIMRS tetap merupakan pengaturan lokasi untuk jalur QR; fitur bantuan tidak mengubah nilainya.
- Riwayat manual memakai tabel tersendiri. Tidak ada nonce scan atau koordinat GPS buatan.
- Pencatatan penggunaan izin manual dan pencatatan login SIMRS berada pada server database berbeda. Jika penyelesaian login SIMRS gagal setelah izin dikonsumsi, izin tersebut tetap tercatat terpakai dan dokter perlu mengajukan proses login baru.

## Validasi

| Pemeriksaan | Hasil |
|---|---|
| Backend QR dan gabungan riwayat | 148 assertions lulus pada PHP ARSITA 7.4.25 |
| Persetujuan admin | 76 assertions lulus pada PHP ARSITA 7.4.25 |
| Login SIMRS sebelumnya | 31 checks lulus pada PHP SIMRS 5.3.5 |
| Jalur manual SIMRS | 54 checks lulus pada PHP SIMRS 5.3.5 |
| Scanner dan riwayat browser | 19 tes Node lulus |
| JavaScript inline kedua halaman | Pemeriksaan sintaks lulus |
| Halaman SIMRS dengan fixture QR/manual | Berhasil dirender pada PHP 5.3.5 |
| Tanda tangan QR setelah pergantian kunci | Token contoh dari PHP 5.3.5 berhasil diverifikasi PHP 7.4.25 |
| Endpoint admin tanpa login | HTTP 401; GET pada endpoint keputusan HTTP 405 |
| Pengajuan manual tanpa sesi SIMRS | HTTP 403 |
| Halaman login SIMRS | HTTP 200 tanpa fatal error |

Tes memakai data dan database tiruan; tidak membuat pengajuan, keputusan, presensi, atau login dokter asli pada database. Runner HTTP sementara dilindungi token sekali pakai dan sudah dihapus.

Perintah tes ulang dengan PHP CLI dan Node:

~~~text
php -n tests/simrs_access/run.php
php -n tests/simrs_access/manual_admin.test.php
php -n tests/simrs_access/simrs_login.test.php
php -n tests/simrs_access/manual_simrs.test.php
node --test tests/simrs_access/frontend/scan_simrs.test.cjs
~~~

Dua suite SIMRS menerima direktori sumber SIMRS sebagai argumen pertama atau variabel SIMRS_SOURCE_ROOT.

## Alur absensi yang dipertahankan

Checksum SHA-256 scan.js, Attendance.php, dan Attendance_model.php tetap sama dengan awal implementasi. Penambahan menu admin hanya menambah kartu baru pada bagian admin di dashboard. Jalur bantuan tidak menulis attendance, q_nonces, atau q_nonces2, serta tidak mengubah mapping karyawan.

## Uji penggunaan setelah SQL dijalankan

1. Login admin ARSITA dev dengan MFA dan buka Persetujuan Akses SIMRS.
2. Login SIMRS menggunakan dokter yang sudah dipetakan, pilih Tidak membawa HP, lalu isi alasan.
3. Pastikan permintaan tampil di menu admin dengan dokter, akun, modul, dan unit yang benar.
4. Periksa identitas dokter, isi catatan, centang konfirmasi, lalu setujui. Pastikan SIMRS melanjutkan login dan riwayat menampilkan metode manual.
5. Ulangi menggunakan permintaan baru untuk memeriksa penolakan, pembatalan, kedaluwarsa, dan penolakan persetujuan ulang.
6. Periksa jalur QR dokter, login staf lain, dan absensi biasa seperti penggunaan sebelumnya.

Uji penggunaan ini akan membuat catatan nyata ketika permintaan dan keputusan dikirim.

