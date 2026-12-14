# Implementasi Desain Halaman Akses SIMRS

Tanggal: 22 Oktober 2026. Lingkungan: `\\192.168.1.5\htdocs\absen_qr_dev`.

Perubahan ini memperbarui halaman **Akses SIMRS** pada ARSITA: tampilan akun, pemindaian QR, pemilihan akses dokter, notifikasi keberhasilan, serta kalender riwayat akses. Halaman absensi biasa berada di luar perubahan ini. Tidak ada berkas di `\\192.168.1.2\htdocs\nsimrs_dev` yang diubah dalam pekerjaan desain ini.

## Perilaku halaman

- Header tetap terlihat saat halaman digulir, menampilkan nama, foto pengguna, serta tanggal dan jam `Asia/Jakarta`. Foto menggunakan sumber dari origin aplikasi; kegagalan memuat foto ditangani dengan tampilan cadangan.
- Navigasi bawah dihilangkan dari halaman Akses SIMRS. Tautan kembali menuju halaman Absen tetap tersedia.
- Kamera tampil dalam overlay yang memenuhi viewport. Native Fullscreen digunakan bila browser mendukung dan mengizinkannya; overlay tetap berfungsi jika permintaan fullscreen ditolak. Menutup kamera atau keluar dari fullscreen kamera menghentikan pemindaian dan track kamera milik halaman ini.
- Tombol lampu ditampilkan saat kamera melaporkan dukungan torch. Kontrol tersebut tidak mengubah izin lokasi atau aturan akses.
- Ketika QR ditemukan, halaman membekukan gambar kamera untuk umpan balik visual, menyesuaikan reticle berdasarkan titik sudut hasil pemindai, lalu menampilkan keadaan ditemukan selama sekitar **380 ms** sebelum melanjutkan proses. Snapshot ini dipakai untuk tampilan sementara di browser.
- Animasi CSS mengikuti `prefers-reduced-motion`. Ikon memakai Font Awesome; kartu pilihan akses dibuat lebih ringkas dengan pencarian modul/poli.
- Setiap pilihan tetap menunjuk `USER_ID` SIMRS yang sebenarnya. Pencarian dan tampilan kartu tidak membuat akun, modul, unit, atau poli baru dan tidak menggabungkan kewenangan beberapa akun.

## Persetujuan dan keberhasilan

Alur dokter tetap memerlukan pemilihan akun secara eksplisit. Konfirmasi perpindahan PC tetap mengacu pada sesi aktif yang ditampilkan. Pemeriksaan GPS mengikuti kebijakan server yang sudah berlaku; perubahan tampilan tidak melonggarkan aturan lokasi, pemetaan pegawai, atau kepemilikan akun.

Untuk QR login dokter, SweetAlert keberhasilan login ditampilkan **setelah polling menghasilkan keadaan `completed`**, yaitu setelah PC menyelesaikan login. Persetujuan `approved` saja masih menampilkan keadaan menunggu PC. Setelah notifikasi selesai, pengguna kembali ke `scan.html`.

QR verifikasi SIMRS lama tidak menyediakan pengakuan penyelesaian login dari PC. Alur itu menggunakan pesan **“Verifikasi SIMRS berhasil”**, lalu kembali ke `scan.html`; pesan tersebut tidak mengklaim bahwa PC telah menyelesaikan login. Jika SweetAlert tidak tersedia, halaman memakai alert browser sebagai cadangan.

## Kalender riwayat akses

- Kalender dimulai pada bulan berjalan menurut waktu Jakarta, dengan rentang pilihan **Januari 2000 sampai Desember 2100**.
- Pengguna dapat mengganti bulan, memilih tanggal, atau menekan **Semua tanggal**. Pemilihan tanggal menyaring daftar akses pada bulan yang sama, termasuk tanggal tanpa akses.
- Angka pada kalender menunjukkan jumlah akses SIMRS. Sel kosong di luar bulan tidak menampilkan catatan ketidakhadiran atau status absensi.
- Ringkasan menampilkan jumlah akses bulanan serta konteks tanggal yang dipilih. Daftar tetap diurutkan dari akses terbaru dan memakai pagination **20 catatan per halaman**.
- Navigasi pagination ditampilkan ketika ada halaman berikutnya atau pengguna berada di halaman setelah halaman pertama. Pada halaman terakhir, tombol kembali tetap tersedia meskipun `has_more` bernilai false.
- Permintaan yang dibatalkan ditangani dengan `AbortController` dan pemeriksaan versi request. Respons yang datang terlambat tidak mengganti kalender atau daftar yang lebih baru. Menutup dialog membatalkan request yang masih berjalan; navigasi kalender dinonaktifkan saat pemuatan.

Parameter GET riwayat:

```text
history?month=YYYY-MM&page=1&page_size=20
history?month=YYYY-MM&page=1&page_size=20&date=YYYY-MM-DD
```

Tanggal harus valid dan berada pada bulan yang dipilih. Backend memakai identitas pengguna yang diautentikasi untuk membatasi seluruh data riwayat, ringkasan bulanan, dan hitungan harian. ID pegawai lain tidak diterima sebagai sumber kewenangan dari filter kalender.

Riwayat menggabungkan akses QR, izin manual yang telah digunakan, dan registry sesi, termasuk metode `password`. Catatan yang mewakili login yang sama dideduplikasi menggunakan referensi login. Informasi metode akses, status sesi, waktu keluar, dan alasan penutupan tetap ditampilkan. Query tambahan untuk kalender dan pagination bersifat **baca saja**; pekerjaan ini tidak menambah DDL atau mengubah data absensi.

## Berkas aplikasi

| Berkas lengkap | Perubahan utama |
| --- | --- |
| `\\192.168.1.5\htdocs\absen_qr_dev\client_web\scan_simrs.html` | Struktur header, kamera, pilihan akses, dialog, kalender, dan pagination. |
| `\\192.168.1.5\htdocs\absen_qr_dev\client_web\css\scan_simrs.css` | Tampilan responsif, overlay kamera, kartu akses, kalender, serta reduced motion. |
| `\\192.168.1.5\htdocs\absen_qr_dev\client_web\js\scan_simrs.js` | Pengendalian kamera/torch/fullscreen, pemilihan akses, umpan balik QR, notifikasi selesai, dan integrasi kalender. |
| `\\192.168.1.5\htdocs\absen_qr_dev\client_web\js\simrs_history_calendar.js` | Helper kalender, filter bulan/tanggal, pagination, pembatalan request, dan penolakan respons terlambat. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_access_model.php` | Agregasi kalender dan pagination riwayat milik pengguna, termasuk deduplikasi registry. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\api\Simrs_access.php` | Validasi parameter bulan/tanggal/pagination dan respons API riwayat. |

Helper kalender menyediakan `ArsitaSimrsHistoryCalendar.createHistoryCalendar(...)` serta alias `SimrsHistoryCalendar.createCalendar(...)`. Renderer kartu riwayat tetap berada di halaman utama; helper mengendalikan filter dan navigasinya.

## Pengujian

Backend telah diuji pada runtime **PHP 7.4.25** menggunakan kolaborator sintetis tanpa konfigurasi DB aplikasi, koneksi nyata, atau perubahan data:

| Suite | Hasil |
| --- | --- |
| `history_calendar.test.php` | **391 pemeriksaan lulus**. |
| `history_pagination.test.php` | **201 pemeriksaan lulus**. |
| `run.php` | **153 pemeriksaan lulus**. |

Run frontend final menghasilkan **129 kasus lulus** untuk alur SIMRS, kalender, kamera, pencarian, notifikasi dan regresi yang terkait. Run gabungan dengan profil pegawai menghasilkan **160 kasus lulus** (129 SIMRS + 31 profil).

Berkas pengujian dan pendukung yang dapat ditinjau:

```text
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\history_calendar.test.php
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\history_pagination.test.php
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\run.php
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan_redesign.test.cjs
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\history_calendar.test.cjs
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan_simrs.test.cjs
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\doctor_sso.test.cjs
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\desktop_card.test.cjs
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\account_verification.test.cjs
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan_redesign_browser_smoke.cjs
```

Pengujian Chrome aktual pada viewport **390 × 844** dan **1440 × 1000** lulus dengan API sintetis dan kamera palsu. Pengujian memblokir request API nyata, mencatat **0 exception JavaScript**, dan berhasil memuat Font Awesome serta SweetAlert dari CDN aslinya. Navigasi kembali ke Absen juga diintersep agar halaman absensi biasa tidak menjalankan aktivitas pengujian.

Tangkapan layar hasil pengujian:

```text
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan-redesign-home-mobile.png
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan-redesign-home-desktop.png
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan-redesign-calendar-mobile.png
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan-redesign-camera-mobile.png
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan-redesign-found-mobile.png
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan-redesign-modules-mobile.png
\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan-redesign-success-mobile.png
```

## Batas verifikasi

Pengujian tersebut memverifikasi tampilan, transisi status, pembatalan request, filter riwayat, dan perilaku API dengan data sintetis. Pemindaian memakai kamera HP fisik, GPS nyata, torch perangkat nyata, dan login dokter sungguhan pada PC belum dijalankan dalam pekerjaan ini. Tidak ada login nyata atau perubahan data rumah sakit yang dilakukan oleh rangkaian pengujian ini.
