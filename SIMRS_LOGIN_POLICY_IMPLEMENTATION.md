# Pengaturan wajib QR untuk login dokter SIMRS

Tanggal: 22 Oktober 2026, Asia/Jakarta. Perubahan terpasang hanya pada dua direktori dev yang diizinkan. Dokumen ini menggantikan penjelasan lama bahwa `ST_AKSES_SIMRS=1` hanya melewati lokasi.

## Penggunaan

Buka **Admin ARSITA → Verifikasi Akun SIMRS → Atur login** pada dokter yang dipilih:

https://rsup-drsitanala.net/absen_qr_dev/index.php/admin/simrs_account_verification

Pertanyaan pada pengaturan adalah **“Wajib scan QR ARSITA saat login SIMRS?”**

| Pilihan | Nilai `db_karyawan_qr.karyawan.ST_AKSES_SIMRS` | Login Akun SIMRS |
| --- | --- | --- |
| Ya | `NULL` | Username/password dilanjutkan verifikasi QR ARSITA dan validasi lokasi seperti sebelumnya. |
| Tidak | `1` | Username/password langsung, tanpa kewajiban scan QR atau pemeriksaan GPS. |

Nilai `1` berarti pengecualian kewajiban QR. Karena pertanyaan menanyakan **kewajiban** scan, pilihan Tidak menyimpan `1`. Tidak menggunakan nilai `0`.

Tombol **Login sebagai Dokter** tanpa username/password tetap tersedia sebagai pilihan tersendiri. Jika dokter sengaja memilih cara tersebut, QR tetap diperlukan sebagai bukti login; dokter dengan nilai `1` melewati lokasi pada jalur opsional ini.

Mapping dokter aktif ke `PEGAWAI_ID_SIMRS` tetap wajib dan unik. Jika belum terhubung, pesan tetap:

> Akun SIMRS Anda belum terverifikasi. Harap hubungi Admin SDM untuk verifikasi akun SIMRS.

Verifikasi NIP yang sudah ada tetap memilih dokter SIMRS aktif (`AKTIF=1`, tipe `1,2,3,18,19`). Pengaturan kewajiban QR tidak membuat atau menimpa mapping. Admin boleh menyiapkan pengaturan sebelum mapping tersedia; pengguna tetap belum bisa login sampai mapping valid.

## Perilaku sesi dan pencatatan

- Login username/password dengan nilai `1` masuk registry sesi yang sama dan tetap dicatat pada `db_simrs.t_simrs_login` di server .2. Tidak membuat nonce QR, hasil scan, atau data GPS palsu.
- Riwayat di server .8 memakai `simrs_login_requests.flow_mode='password'` dan `simrs_active_sessions.login_method='password'`. ARSITA menampilkan **Username/password · Tanpa scan QR ARSITA**.
- Tetap satu sesi aktif per dokter. Jika ada PC lain, kartu login yang sama menampilkan modul/PC/waktu sesi sebelumnya dan meminta konfirmasi **Pindahkan sesi & masuk**. Tidak membuka tab baru.
- Konfirmasi terikat pada sesi PC lama yang ditampilkan dan berlaku 120 detik. Jika sesi tersebut berubah, dokter harus mengonfirmasi ulang. Membatalkan tidak mengeluarkan PC lama.
- Sesi login langsung berlaku maksimal tiga jam, mengikuti registry yang sudah tersedia. Password, status akun, mapping, dan pengaturan QR diperiksa kembali oleh penjaga sesi/heartbeat.
- Jika pengaturan dikembalikan dari Tidak menjadi Ya, akses langsung lama dicabut saat pemeriksaan berikutnya. Registry sesi milik browser tersebut ditutup dengan alasan `akses_diubah`, ditampilkan sebagai **Pengaturan akses berubah**. Sesi PC pengganti tidak ikut ditutup.
- Kegagalan koneksi atau registry belum siap menahan login. Tidak ada autentikasi ulang otomatis memakai hash password yang tersimpan.

## Penyimpanan pengaturan

Endpoint baru: POST `admin/simrs_account_verification/policy`. Input hanya `csrf_token`, `karyawan_id`, `qr_required` (`yes`/`no`), dan `expected_policy` (`required`/`bypass`).

Server memeriksa admin aktif, token/MFA, CSRF, serta dokter ARSITA aktif. Penyimpanan memakai transaksi, penguncian baris dan pemeriksaan versi. Hanya kolom `ST_AKSES_SIMRS` yang diubah. Nilai selain `NULL/1`, data yang telah berubah, dan percobaan mengirim mapping/kolom lain ditolak. Pengulangan pilihan yang sama tidak menambah perubahan atau audit.

## Database

Tidak memerlukan DDL/SQL baru. Pemeriksaan SELECT/SHOW pada 22 Oktober 2026 memastikan `simrs_login_requests` dan `simrs_active_sessions` sudah tersedia di `192.168.1.8/db_absen_qr`; kolom metode/status yang ada mencukupi.

Agen tidak mengganti pengaturan pegawai asli, mapping, ataupun data login/absen saat pengujian. Pemeriksaan akhir menemukan **132 dokter ARSITA aktif dengan `ST_AKSES_SIMRS=NULL`**. Admin dapat mengatur pengecualian melalui menu tersebut.

## File aplikasi yang berubah pada tahap ini

| Path lengkap | Perubahan |
| --- | --- |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\login.php` | Memilih jalur login dokter sesuai kebijakan dan menangani konfirmasi pindah PC pada kartu yang sama. |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr.php` | Menghubungkan jalur password dan pemeriksaan kebijakan sesi. |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_sso.php` | Registry, metode password, pemeriksaan sesi dan pencabutan akses yang terikat pada sesi sendiri. |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_password.php` **(baru)** | Bukti login password, aktivasi langsung, konfirmasi/cancel, dan pemeriksaan ulang akun/kebijakan. |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_password_card.php` **(baru)** | Tampilan konfirmasi pindah PC tanpa QR. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\admin\Simrs_account_verification.php` | Endpoint penyimpanan pengaturan dokter. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_account_verification_model.php` | Data kebijakan dan pembaruan satu kolom dengan transaksi/pemeriksaan versi. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\views\admin\simrs_account_verification.php` | Kolom status QR, tombol Atur login, pilihan Ya/Tidak dan dialog penyimpanan. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\api\Simrs_access.php` | Informasi metode/kewajiban QR untuk akun ARSITA. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_access_model.php` | Pembacaan riwayat metode password dari registry. |
| `\\192.168.1.5\htdocs\absen_qr_dev\client_web\js\scan_simrs.js` | Penjelasan kebijakan, label riwayat password dan alasan pencabutan akses. |
| `\\192.168.1.5\htdocs\absen_qr_dev\client_web\scan_simrs.html` | Versi cache aset JavaScript. |

Konfigurasi koneksi, dashboard, serta kode absen biasa tidak berubah pada tahap ini. SHA256 tiga file absen tetap sama dengan baseline: `client_web/js/scan.js`, `application/controllers/api/Attendance.php`, dan `application/models/Attendance_model.php`.

## Pengujian dan file pendukung

Fixture tidak memakai dokter/akun asli untuk login atau penyimpanan. PHP diuji pada runtime server yang sebenarnya, memakai runner sementara berpelindung yang sudah dihapus:

| Runtime | Fixture | Assertion lulus |
| --- | --- | ---: |
| PHP 7.4.25 ARSITA | account_verification_model.test.php | 1963 |
| PHP 7.4.25 ARSITA | account_verification_admin.test.php | 115 |
| PHP 7.4.25 ARSITA | history_pagination.test.php | 201 |
| PHP 7.4.25 ARSITA | run.php | 148 |
| PHP 7.4.25 ARSITA | manual_admin.test.php | 76 |
| PHP 7.4.25 ARSITA | doctor_sso_api.test.php | 57 |
| PHP 5.3.5 SIMRS | doctor_password_simrs.test.php | 64 |
| PHP 5.3.5 SIMRS | doctor_sso_simrs.test.php | 67 |
| PHP 5.3.5 SIMRS | simrs_login.test.php | 31 |
| PHP 5.3.5 SIMRS | manual_simrs.test.php | 54 |
| **Total** | | **2776** |

Node: **89 kasus lulus** pada empat fixture frontend. Chrome memeriksa tampilan ARSITA desktop/mobile, dialog kebijakan dan payload penyimpanan, serta tampilan konfirmasi SIMRS dan pengiriman form native. Data tampilan sintetis; seluruh POST browser dicegat/dipalsukan, tidak dikirim ke endpoint penyimpanan asli. Alur login dokter asli secara menyeluruh belum dijalankan.

File pengujian yang berubah/baru, seluruhnya di `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\`:

- `account_verification_model.test.php`
- `account_verification_admin.test.php`
- `history_pagination.test.php`
- `doctor_password_simrs.test.php` (baru)
- `doctor_sso_simrs.test.php`
- `manual_simrs.test.php`
- `frontend\account_verification.test.cjs`
- `frontend\scan_simrs.test.cjs`
- `frontend\account_verification_browser_smoke.cjs`

Artefak gambar sintetis pada direktori `frontend` yang sama: `account_verification-desktop.png`, `account_verification-mobile.png`, dan `password_takeover-desktop.png`.

Dokumentasi pada root ARSITA dev: laporan baru ini dan penanda pembaruan pada `SIMRS_ACCOUNT_VERIFICATION_IMPLEMENTATION.md`, `SIMRS_DOCTOR_QR_IMPLEMENTATION.md`, serta `SIMRS_ACCESS_IMPLEMENTATION.md`. Bagian laporan lama tetap menjadi catatan kondisi pada tanggal penulisannya; kebijakan terbaru mengikuti laporan ini.
