# Implementasi akses dokter SIMRS melalui QR ARSITA

Status terbaru, 22 Oktober 2026: `ST_AKSES_SIMRS=1` mengizinkan login username/password langsung tanpa QR/GPS, dengan pengaturan **Atur login** di Verifikasi Akun SIMRS. Dua tabel registry sesi sudah tersedia. Lihat [laporan pengaturan login dan daftar file](SIMRS_LOGIN_POLICY_IMPLEMENTATION.md). Bagian berikut mencatat tahap implementasi sebelumnya.

Tambahan fitur dokter yang tidak membawa HP, menu persetujuan admin, SQL manual, dan daftar perubahan berikutnya dijelaskan dalam [SIMRS_MANUAL_ACCESS_IMPLEMENTATION.md](SIMRS_MANUAL_ACCESS_IMPLEMENTATION.md).

Tanggal: 21 Oktober 2026. Kode terpasang pada dua direktori dev. Pengujian otomatis dan pemeriksaan antarsistem selesai; uji kamera/GPS dengan akun dokter asli masih diperlukan.

## Alur yang dipasang

1. SIMRS memvalidasi username dan password dengan akun yang sudah ada.
2. Dokter dikenali dari tipe pegawai SIMRS 1, 2, 3, 18, 19. Login staf lain mengikuti alur sebelumnya.
3. PEGAWAI_ID SIMRS dicocokkan dengan PEGAWAI_ID_SIMRS dalam db_karyawan_qr.karyawan. Mapping harus unik, aktif, dan bertipe dokter di ARSITA. Mapping yang belum tersedia atau tidak valid mendapat pemberitahuan untuk menghubungi IT.
4. SIMRS menampilkan QR sebelum memberikan sesi dan menu aplikasi.
5. Pada ponsel, buka ARSITA → Akun → Akses SIMRS. Scan harus memakai akun dan perangkat ARSITA milik dokter yang sama.
6. ST_AKSES_SIMRS = 1 melewati pemeriksaan lokasi; scan tetap diperlukan. NULL memerlukan GPS dalam radius lokasi SIMRS.
7. Lokasi menggunakan attendance_locations.id = 10: rs sitanala, titik -6.16404223 / 106.63626194, radius 293 meter. Status SIMRS memakai st_aktif_simrs = 1.
8. Persetujuan scan disimpan dalam simrs_access_logs, mencakup dokter, akun SIMRS, modul, unit, ruang, waktu, pengaturan akses, dan bukti lokasi bila diperlukan.
9. SIMRS membaca persetujuan tersebut lalu menyelesaikan sesi, menu, dan pencatatan t_simrs_login yang sudah ada.

Unit/ruang boleh kosong; nilai sumber 0 atau ID yang belum mempunyai nama tetap dipertahankan. Riwayat menyimpan modul saat persetujuan login.

QR disimpan pada q_nonces_simrs dengan masa berlaku maksimal 23 detik dan batas proses verifikasi 10 menit. Pembaruan QR tetap memakai login_ref yang sama. Konsumsi nonce dan catatan persetujuan disimpan dalam satu transaksi; pengulangan tidak menghasilkan persetujuan kedua. Tombol kembali ke login mengakhiri masa berlaku nonce yang menunggu.

Persetujuan sesi SIMRS berlaku maksimal 3 jam dan terikat ke akun/dokter/modul/unit/ruang. Sesi dokter lama tanpa persetujuan juga diminta verifikasi. skip_login diblokir ketika sesi sudah dikenali sebagai dokter yang memerlukan QR.

~~~mermaid
flowchart TD
    A[Login SIMRS] --> B{Kredensial valid?}
    B -- Tidak --> C[Pemberitahuan gagal]
    B -- Ya --> D{Dokter?}
    D -- Tidak --> E[Login staf seperti sebelumnya]
    D -- Ya --> F{Mapping ARSITA unik dan aktif?}
    F -- Tidak --> G[Pemberitahuan hubungi IT]
    F -- Ya --> H[Tampilkan QR SIMRS]
    H --> I[ARSITA: Akun → Akses SIMRS → Scan]
    I --> J{Akun, perangkat dan QR valid?}
    J -- Tidak --> K[Pemberitahuan dan scan ulang]
    J -- Ya --> L{ST_AKSES_SIMRS = 1?}
    L -- Ya --> N[Simpan persetujuan dan konsumsi nonce]
    L -- Tidak --> M{GPS dalam radius SIMRS?}
    M -- Tidak --> K
    M -- Ya --> N
    N --> O[SIMRS membaca persetujuan]
    O --> P[Selesaikan sesi dan buka modul akun]
~~~

## Daftar lengkap file

Tidak ada DDL, pemutakhiran mapping, atau pemutakhiran lokasi yang dijalankan. Konfigurasi koneksi database yang sudah Anda buat tidak diubah.

| Status | Path lengkap | Keperluan |
|---|---|---|
| Diubah | `\\192.168.1.2\htdocs\nsimrs_dev\index.php` | Penjaga sesi dan verifikasi sebelum aplikasi dibuka. |
| Diubah | `\\192.168.1.2\htdocs\nsimrs_dev\shared\login.php` | Validasi akun dan login dokter yang menunggu QR. |
| Baru | `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr.php` | Mapping, QR, polling persetujuan, sesi, dan pembatalan. |
| Baru | `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr_config.php` | Konfigurasi integrasi, tipe dokter, waktu berlaku, dan lokasi. |
| Baru | `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr_view.php` | Halaman QR dengan pembaruan otomatis. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\api\Simrs_access.php` | API akun, riwayat, pemeriksaan QR, dan persetujuan. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_access_model.php` | Mapping dan transaksi persetujuan. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\libraries\Simrs_access_token.php` | Validasi tanda tangan dan isi QR. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\config\simrs_access.php` | Konfigurasi API dan toleransi perbedaan jam. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\client_web\js\account.js` | Menu Akun → Akses SIMRS. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\client_web\scan.html` | Hanya versi cache pemuatan account.js. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\client_web\scan_simrs.html` | Halaman scanner dan riwayat. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\client_web\js\scan_simrs.js` | Scanner, API dev, GPS, dan riwayat. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\client_web\css\scan_simrs.css` | Tampilan akses SIMRS. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\run.php` | 80 pemeriksaan backend dengan database tiruan. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\simrs_login.test.php` | 31 pemeriksaan login/sesi dengan database tiruan. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan_simrs.test.cjs` | 17 tes scanner dan browser tiruan. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\SIMRS_ACCESS_IMPLEMENTATION.md` | Laporan ini. |

Kedua konfigurasi integrasi memakai kunci tanda tangan yang sama. Nilai kunci tidak dicantumkan dalam laporan.

## Alur presensi lama

Ketiga file berikut sama persis dengan salinan awal, diverifikasi melalui SHA-256:

| File | SHA-256 |
|---|---|
| `\\192.168.1.5\htdocs\absen_qr_dev\client_web\js\scan.js` | fb4ec8af638b1dc56a3fe0ca16fe42c2a788f06ea04de00de4e954c59a287a2f |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\api\Attendance.php` | 4f8330e5cbcac8523d447e78920265c5fffe17769f2e14e282314ff3a5eb6263 |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Attendance_model.php` | d00727a853ba657d6e909178aab821d9ed850b20dec94fe4b9b4afb678a061ef |

scan.html hanya berubah pada versi account.js: v=20261015_2 menjadi v=20261021_simrs_1. Scanner SIMRS memakai halaman/API terpisah dan dapat dipakai setelah presensi harian selesai. Jalur ini tidak menulis attendance, q_nonces, atau q_nonces2.

## Hasil pengujian

- Lint seluruh PHP baru/diubah dan pemeriksaan sintaks JavaScript lulus.
- Backend: 80 assertions lulus, termasuk pemilik QR, perangkat, mapping, lokasi, kedaluwarsa, transaksi, dan permintaan ulang.
- Login SIMRS: 31 checks lulus, termasuk penahanan sesi/menu, sesi lama, skip_login, konteks modul/unit/ruang, QR besar, dan pembatalan.
- Frontend: 17 tests lulus, termasuk GPS setelah pemeriksaan QR, pengecualian GPS, izin kamera/lokasi, permintaan ganda, pembersihan kamera, dan API dev.
- Runtime aktual SIMRS PHP 5.3.5: 8 pemeriksaan baca-saja lulus, termasuk QR, token acak, koneksi PDO 13/14, skema, dan penolakan mapping yang tidak tersedia.
- Token contoh dari runtime SIMRS PHP 5.3.5 berhasil diverifikasi runtime ARSITA PHP 7.4.25; unit 0 serta ruang dengan nama kosong dipertahankan.
- Halaman login SIMRS dan scanner ARSITA memberikan HTTP 200; API akun/riwayat tanpa autentikasi memberikan HTTP 401. File tes PHP dibatasi untuk CLI.
- Selisih jam aktual sekitar 6 detik teramati. Toleransi iat diatur 15 detik; waktu kedaluwarsa token dan nonce tetap diperiksa.
- Tidak menjalankan login dokter asli atau scan yang menulis database selama pengujian. Kamera dan GPS fisik belum diuji.

Jalankan ulang dari root ARSITA menggunakan PHP CLI dan Node yang tersedia:

~~~text
php -n tests/simrs_access/run.php
php -n tests/simrs_access/simrs_login.test.php
node --test tests/simrs_access/frontend/scan_simrs.test.cjs
~~~

Suite login menerima argumen direktori sumber SIMRS atau variabel SIMRS_SOURCE_ROOT; default-nya direktori SIMRS dev di atas.

## Uji penggunaan

1. Buka http://192.168.1.2/nsimrs_dev/index.php dan login dengan dokter yang sudah dipetakan. Pastikan QR tampil sebelum modul terbuka.
2. Di ponsel, buka ARSITA dev → Akun → Akses SIMRS. Halaman langsung: https://rsup-drsitanala.net/absen_qr_dev/client_web/scan_simrs.html.
3. Untuk ST_AKSES_SIMRS NULL, izinkan kamera/GPS lalu scan di dalam radius. Periksa SIMRS membuka modul akun dan riwayat menampilkan modul/unit yang sesuai.
4. Untuk ST_AKSES_SIMRS 1, pastikan scan tetap diperlukan dan GPS tidak diminta.
5. Periksa penolakan dokter belum dipetakan, akun ARSITA dokter lain, QR kedaluwarsa, dan lokasi di luar radius.
6. Periksa login staf lain serta presensi ARSITA seperti penggunaan biasa.

Uji penggunaan akan membuat catatan persetujuan dan login sungguhan ketika scan berhasil. Catatan simrs_access_logs dibuat saat scan disetujui; penyelesaian sesi SIMRS mengikuti pembacaan persetujuan itu.

