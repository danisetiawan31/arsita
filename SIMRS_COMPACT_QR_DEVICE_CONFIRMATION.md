# QR ringkas dan konfirmasi perangkat SIMRS

Tanggal: 23 Oktober 2026, Asia/Jakarta.

QR verifikasi sesudah username/password kini memakai format ringkas yang sama dengan QR Login Dokter. Nama dokter, akun, modul, unit dan ruang disimpan pada request server, sehingga tidak memenuhi isi QR. Akun tetap terkunci sesuai username/password yang sudah diperiksa.

Kedua jalur QR menampilkan **“Pindahkan akses ke perangkat ini?”** di ARSITA apabila dokter masih memiliki sesi aktif. Dialog menampilkan modul, alamat perangkat dan waktu masuk. Persetujuan terikat pada ID sesi yang ditampilkan; perubahan sesi selama proses memerlukan konfirmasi ulang. Sesi lama baru ditutup setelah aktivasi login baru berhasil. Batal mempertahankan akses sebelumnya.

## File aplikasi yang berubah pada perbaikan ini

| Path lengkap | Perubahan |
| --- | --- |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr.php` | Mengarahkan QR verifikasi ke request ringkas, polling/finalisasi terikat browser, pengalihan pengajuan tanpa HP dan respons status konfirmasi yang dapat dilanjutkan. |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_sso.php` | Pembuat token tujuh field bersama, request akun terkunci, pemeriksaan sesi/persetujuan sebelum aktivasi, serta konversi aman ke pengajuan manual. |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr_view.js` | Berhenti mengganti QR setelah dipindai; menunggu verifikasi/konfirmasi ARSITA dan login selesai; menonaktifkan pengajuan manual yang sudah kalah oleh klaim QR. |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr_view.php` | Versi URL JavaScript diperbarui agar perubahan dimuat browser. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_doctor_login_model.php` | Memvalidasi pemilik, mapping, pengaturan dan akun SIMRS pada request verifikasi; hanya mengembalikan akun yang sudah dipilih di desktop, dengan konfirmasi sesi yang sama seperti Login Dokter. |
| `\\192.168.1.5\htdocs\absen_qr_dev\client_web\js\scan_simrs.js` | Menyelesaikan scan akun terkunci secara otomatis jika tidak ada sesi lain; meminta konfirmasi perangkat jika ada; menunggu keberhasilan desktop sebelum menyatakan sukses. |
| `\\192.168.1.5\htdocs\absen_qr_dev\client_web\scan_simrs.html` | Teks dialog menjadi “Pindahkan akses ke perangkat ini?” dan versi JavaScript diperbarui. |

## Batas perubahan

Tidak memerlukan query atau perubahan struktur database. Memakai tabel `simrs_login_requests`, `q_nonces_simrs`, `simrs_access_logs` dan `simrs_active_sessions` yang sudah tersedia. Request verifikasi memakai `flow_mode = legacy` dengan konteks akun tersimpan, bukan nilai enum baru.

QR ringkas dipakai saat SSO aktif dan tabel tersedia. Kompatibilitas QR lama tetap disediakan ketika SSO dinonaktifkan atau tabel belum tersedia. Pengajuan tanpa HP masih mengikuti persetujuan Admin SDM. Validasi GPS/lokasi, mapping dokter, kebijakan `ST_AKSES_SIMRS`, identitas akun dan alur presensi tidak diubah.

## Verifikasi

- **104 tes JavaScript lulus:** jalur QR lama dan Login Dokter, QR akun terkunci, pembatalan, konfirmasi ID sesi, perlombaan sesi, penantian desktop, scanner dan kartu QR.
- **367 assertion/check PHP lulus** pada runtime aktual: SSO SIMRS 98, API ARSITA 96, pengajuan manual 69, login password 64, halaman verifikasi 9 dan login legacy 31. SIMRS memakai PHP 5.3.5; ARSITA memakai PHP 7.4.25.
- Browser Chrome berhasil membaca QR hasil pembuat token dan encoder PHP aktual melalui decoder worker ARSITA. Fixture ringkas memiliki tujuh field, matriks 73 × 73 dan kanvas 324 × 324 piksel termasuk quiet zone. Ini membuktikan QR dapat didekode; kecepatan kamera HP tetap perlu dicoba pada perangkat pengguna.
- Browser memeriksa kedua jalur menampilkan dialog perangkat, tidak mengirim persetujuan sebelum konfirmasi, menggunakan ID sesi yang tepat, dan menunggu desktop selesai. Screenshot: `tests/simrs_access/frontend/compact-verification-qr-desktop.png` dan `compact-qr-takeover-mobile.png`.
- Pengujian memakai akun, sesi dan database tiruan. Tidak membuat login, persetujuan SDM, perubahan karyawan atau penulisan database nyata. Endpoint fixture sementara sudah dihapus.
- Hash `client_web/js/scan.js`, `application/models/Attendance_model.php` dan bagian presensi sebelum `Attendance::me()` tetap sama dengan baseline.

File pengujian yang ditambah/diubah: `tests/simrs_access/doctor_sso_simrs.test.php`, `doctor_sso_api.test.php`, `frontend/doctor_sso.test.cjs`, `frontend/arsita_qr_view.test.cjs`, serta `frontend/compact_qr_browser_smoke.cjs`. Jalankan ulang fixture browser dengan URL halaman fixture PHP yang dilindungi header dan argumen guard; fixture tidak memakai konfigurasi koneksi database aplikasi.

Setelah pembaruan, muat ulang halaman SIMRS dan Akses SIMRS ARSITA supaya JavaScript terbaru terpakai. Uji dua browser/perangkat: login pertama, scan kedua, Batal, kemudian scan ulang dan Pindahkan akses. Sesi pertama seharusnya berakhir setelah sesi kedua berhasil dibuka.
