# Peta pemasangan ARSITA ke nsimrs_ujicoba_deploy

Tanggal audit: **30 Oktober 2026, Asia/Jakarta**.

Sumber: `\\192.168.1.2\htdocs\nsimrs_dev`.
Target: `\\192.168.1.2\htdocs\nsimrs_ujicoba_deploy`.

Audit membandingkan kode saat ini. **Belum ada penyalinan, perubahan file target, pengujian login dokter, atau perubahan database.** Target belum memiliki sebelas file integrasi ARSITA. Integrasi memerlukan **11 file baru, penggabungan kode pada 3 file lama, serta penyesuaian kecil pada 1 stylesheet**, bukan penggantian seluruh aplikasi.

## 1. Tambahkan file baru

Salin berkas aktif berikut dari `nsimrs_dev\shared\` ke `nsimrs_ujicoba_deploy\shared\`, dengan nama yang sama:

| File | Fungsi |
| --- | --- |
| `arsita_qr.php` | Autentikasi, mapping dokter, QR verifikasi, polling, finalisasi sesi dan audit login SIMRS. |
| `arsita_qr_config.php` | Konfigurasi integrasi dan secret tanda tangan. Secret harus sesuai dengan ARSITA yang akan dipakai. |
| `arsita_qr_view.php` | Tampilan verifikasi QR. Versi terkini menyembunyikan pengajuan tanpa HP. |
| `arsita_qr_view.css` | Gaya halaman verifikasi QR. |
| `arsita_qr_view.js` | Render/refresh QR, pemeriksaan status dan interaksi verifikasi. |
| `arsita_sso.php` | Login Dokter, registry sesi, konfirmasi perpindahan, logout dan heartbeat. |
| `arsita_sso_card.php` | Kartu Login Dokter pada form login yang sama. |
| `arsita_sso_card.js` | Interaksi kartu Login Dokter. |
| `arsita_password.php` | Login username/password sesuai ST_AKSES_SIMRS serta konfirmasi sesi. |
| `arsita_password_card.php` | Tampilan konfirmasi perangkat pada jalur password. |
| `arsita_manual_tolerance.php` | Dependensi helper inti untuk kompatibilitas jalur bantuan yang masih tersimpan dalam kode. |

File `arsita_manual_tolerance.php` tetap dibutuhkan walaupun UI tanpa HP sudah disembunyikan. Jangan memakai file `- Copy`, `_ori`, atau arsip sebagai sumber pemasangan.

Library `lib/phpqrcode/` yang digunakan helper (sepuluh komponen PHP) sudah ada di target dan hash-nya sama dengan sumber. `image/logo_kemenkes.png` juga sudah tersedia dan identik. Keduanya tidak perlu disalin ulang untuk integrasi ini. Halaman QR saat ini memakai Font Awesome dan SweetAlert dari CDN sebagaimana pada dev.

## 2. Gabungkan index.php target

Pertahankan seluruh blok bisnis, menu, dan tampilan target. Salah satu perbedaan nyata adalah **pembatasan Report Keuangan pukul 07:30–12:00**, pada target sekitar baris 46–108, yang tidak ada di index dev.

Bagian yang perlu diambil dari index dev:

| Lokasi sumber saat audit | Penempatan dan tujuan |
| --- | --- |
| Baris 13–16 | Muat konfigurasi, deklarasikan `ARSITA_QR_ENTRY`, lalu require `shared/arsita_qr.php` dan `shared/arsita_sso.php`. Konfigurasi harus dimuat sebelum logout terintegrasi. |
| Baris 17–23 | Gabungkan logout registry sebelum pengosongan/penghancuran sesi lokal, lalu redirect dan exit. Ini menggantikan logout target yang hanya menghancurkan sesi PHP dan mengarahkan lewat JavaScript. |
| Baris 24–26 | Sesudah koneksi SIMRS tersedia, jalankan `arsita_sso_guard()` dan `arsita_qr_guard()` sebelum memutuskan membuka login/modul. |
| Baris 27–28 | Pertahankan skip_login target dengan syarat tambahan `empty($_SESSION['ARSITA_QR_REQUIRED'])`. |
| Baris 341–370 | Tambahkan blok heartbeat registry 15 detik di dalam cabang aplikasi yang sudah login, sebelum `include('shared/message.php')`. Jangan menyalin kurung penutup cabang atau bagian halaman lain tanpa menyesuaikan struktur target. |

Contoh bootstrap yang menjadi acuan penggabungan, sesudah `session_start()`:

```php
include('config/config.php');
define('ARSITA_QR_ENTRY', true);
require_once dirname(__FILE__) . '/shared/arsita_qr.php';
require_once dirname(__FILE__) . '/shared/arsita_sso.php';

if (isset($_GET['logout'])) {
    try { arsita_sso_logout('logout'); }
    catch (Exception $e) { /* Tetap akhiri sesi lokal. */ }
    $_SESSION = array();
    session_destroy();
    header('Location: index.php');
    exit;
}

include('shared/connect_db.php');
arsita_sso_guard();
arsita_qr_guard();
$skip_login = false;
if (isset($_GET['skip_login']) && empty($_SESSION['ARSITA_QR_REQUIRED'])) {
    $skip_login = true;
}
// Lanjutkan kondisi login dan seluruh alur aplikasi target yang sudah ada.
```

Hapus include `config/config.php` lama yang menjadi duplikat setelah dipindahkan; jangan memuat ulang konfigurasi secara tidak sengaja. Integrasi logout berada di index; tidak ada `shared/logout.php` atau `shared/header.php` yang perlu disalin.

## 3. Gabungkan shared/login.php target

Login target mempunyai label **SIMRS V2.1**, tautan **ANTRIAN POLI**, dan susunan marquee yang berbeda dari dev. Pertahankan bagian tersebut.

- Gabungkan handler PHP dev baris 1–107 ke handler login target. Handler ini memvalidasi token/rate limit dan memisahkan jalur dokter, staf, QR, serta konfirmasi perangkat.
- Pada form target, tambahkan class `sso-login-card`, heading `id="simrs-login-heading"`, wrapper `id="simrs-account-fields"`, dan tombol `id="simrs-doctor-switch"` sesuai markup dev.
- Pertahankan input akun, token login, serta elemen target yang diperlukan. Ambil kondisi form ketika `ARSITA_PASSWORD_PENDING` terisi dan escape nilai username seperti pada dev.
- Sertakan `arsita_password_card.php` ketika konfirmasi password sedang menunggu; selain itu sertakan `arsita_sso_card.php`, seperti blok dev baris 263–264.
- Gabungkan penjaga submit JS berikut agar penundaan form login lama tidak mengganggu kartu QR dan konfirmasi perangkat:

```javascript
// Sebelum e.preventDefault():
if (document.getElementById('simrs-password-panel')) return;

// Sesudah e.preventDefault():
if (document.getElementById('simrs-account-fields').hidden) return;
```

Password SIMRS tetap mengikuti mekanisme hash yang sudah dipakai. Penyusunan sesi/menu dan pencatatan `t_simrs_login` dilakukan helper integrasi. Jangan menyisakan jalur lama yang memberikan sesi penuh sebelum dokter selesai diverifikasi.

## 4. Tambahkan konfigurasi koneksi pada config/config.php target

Target belum mempunyai kelompok koneksi `_13` dan `_14`. Tambahkan hanya variabel kelompok tersebut; **jangan mengganti seluruh config target dengan config dev**, karena koneksi SIMRS dan konfigurasi aplikasi target harus dipertahankan.

| Kelompok | Variabel | Peran pada konfigurasi dev saat audit |
| --- | --- | --- |
| 13 | `$hostname_13`, `$database_13`, `$username_13`, `$password_13`, `$port_13` | `192.168.1.8 / db_absen_qr`: nonce, persetujuan, lokasi, request dan registry sesi. |
| 14 | `$hostname_14`, `$database_14`, `$username_14`, `$password_14`, `$port_14` | `192.168.1.8 / db_karyawan_qr`: identitas karyawan, PEGAWAI_ID_SIMRS dan ST_AKSES_SIMRS. |

Isi kredensial dari konfigurasi lingkungan yang memang akan dipakai; nilai secret/username/password tidak dicantumkan di dokumen ini. Integrasi membuat PDO tambahan melalui helper; `shared/connect_db.php` target sudah menyediakan koneksi utama SIMRS sehingga tidak perlu diganti atau disalin ulang. File koneksi target juga memiliki pengaturan timeout tambahan yang perlu dipertahankan.

Pastikan basis data pilihan menyediakan struktur yang diharapkan kode: `q_nonces_simrs`, `simrs_access_logs`, `simrs_access_manual_requests`, `simrs_login_requests`, `simrs_active_sessions`, serta `attendance_locations`. Peta ini tidak menjalankan DDL atau membuat/mengubah mapping karyawan.

## 5. Sesuaikan style/style.css

Pada selector `.main`, target memakai `height: 100vh`, sedangkan dev mengizinkan tinggi mengikuti isi kartu. Gabungkan perubahan berikut agar kartu login/QR bisa memanjang tanpa terpotong:

```css
.main {
    /* Pertahankan properti lainnya pada target. */
    min-height: 100vh;
    height: auto;
}
```

Saat menyesuaikan tag stylesheet pada login, tambahkan versi cache baru agar browser memuat perubahan CSS. Tidak perlu mengganti gambar latar atau seluruh stylesheet; perbedaan ini hanya pada tinggi `.main`.

## 6. Hal yang tetap dan batas uji lintas folder

- Jika target tetap memakai ARSITA dev yang sudah dipasang, file ARSITA di server `.5` tidak perlu disalin lagi untuk penambahan folder SIMRS ini. Pencocokan NIK tetap dilakukan di Verifikasi Akun ARSITA; SIMRS memakai PEGAWAI_ID hasil mapping.
- URL XHR, form, aset helper dan redirect dalam integrasi menggunakan path relatif `index.php`/`shared/...`; audit tidak menemukan hardcode `nsimrs_dev` atau `absen_qr_dev` pada file integrasi aktif.
- Pengaturan akun tetap: ST_AKSES_SIMRS NULL memerlukan QR/lokasi; nilai 1 mengikuti jalur password yang sudah diizinkan. Menyalin integrasi tidak otomatis mengubah flag pegawai.
- Pengajuan tanpa HP tetap tersembunyi jika memakai view sumber terkini; proses backend tetap dipertahankan seperti dev.
- Registry sesi memakai identitas dokter dan slot aktif **tanpa pembeda folder aplikasi**. Jika memakai database registry yang sama, login ujicoba dan login folder lain berbagi histori/slot dokter. Konfirmasi pindah akses dapat menutup sesi dokter pada folder lain itu.
- Masing-masing index memakai folder `sessions` sendiri, tetapi kode tidak mengisolasi nama/path cookie sesi secara eksplisit. Periksa konfigurasi cookie PHP sebelum uji paralel di browser yang sama; gunakan browser/profil terpisah untuk uji dua perangkat.

## 7. Urutan pemasangan dan pemeriksaan

1. Simpan salinan empat file target yang akan digabungkan: index, shared/login, config/config, dan style/style.css.
2. Tentukan ARSITA/database yang akan dipakai oleh folder ujicoba; sesuaikan dua kelompok koneksi dan secret integrasi.
3. Tambahkan sebelas file helper, gabungkan tiga file PHP target, lalu sesuaikan CSS pada bagian yang disebutkan di atas.
4. Periksa sintaks dengan versi PHP server, penolakan akses langsung helper, serta ketersediaan struktur dan koneksi.
5. Uji akun staf, dokter yang wajib QR, akun yang mendapat pengecualian password, mapping belum valid, QR kedaluwarsa, batal, serta konfirmasi pergantian perangkat.
6. Periksa `t_simrs_login` dan registry 1.8 saat login/logout; periksa heartbeat dan keluarnya sesi lama setelah pergantian berhasil.
7. Periksa ulang pembatasan Report Keuangan, menu modul, SIMRS V2.1, serta tautan ANTRIAN POLI milik target.

Langkah pemasangan dan login sungguhan di atas **belum dijalankan**. Audit ini hanya membaca kode dan membandingkan dependensi.
