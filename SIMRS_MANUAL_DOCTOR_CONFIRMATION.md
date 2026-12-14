# Persetujuan SDM dan konfirmasi perangkat oleh dokter

Tanggal: 23 Oktober 2026, Asia/Jakarta.

Pada jalur tidak membawa HP, Admin SDM hanya memeriksa identitas dan menyetujui atau menolak akses. Jika dokter masih memiliki sesi aktif, dokter sendiri memilih **“Pindahkan akses ke perangkat ini?”** pada halaman SIMRS setelah persetujuan SDM diterima.

## Alur

1. Dokter mengajukan akses tanpa HP dari SIMRS.
2. SDM memeriksa identitas, mengisi catatan dan menyetujui akses. Tidak ada checkbox penggantian sesi di sisi SDM.
3. Jika tidak ada sesi aktif lain, SIMRS melanjutkan login secara otomatis seperti sebelumnya.
4. Jika ada sesi aktif, SIMRS menampilkan modul, IP perangkat dan waktu masuk sesi tersebut. Persetujuan belum dikonsumsi selama menunggu pilihan dokter.
5. **Pindahkan akses** mengirim konfirmasi dengan ID sesi yang ditampilkan. **Batal** membatalkan login baru dan mempertahankan sesi lama.
6. Sesi lama baru ditutup setelah login dan aktivasi sesi baru berhasil. Apabila sesi aktif berubah selama proses, dokter diminta mengonfirmasi sesi terbaru.

Persetujuan SDM lama yang pernah menyimpan checkbox penggantian sesi tetap memerlukan konfirmasi dokter pada browser SIMRS. Bukti konfirmasi dokter disimpan dalam sesi PHP yang terikat pada browser, bukan berasal dari data kiriman admin.

Jika sesi berubah setelah persetujuan manual dikonsumsi, proses dapat melanjutkan grant milik browser yang sama dengan ID persetujuan, akun dan deadline asli. Proses tidak mengonsumsi persetujuan atau membuat audit SIMRS kedua kali. Grant tanpa bukti sesi browser yang sesuai ditolak.

## File aplikasi yang berubah

| Path lengkap | Perubahan |
| --- | --- |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_manual_access_model.php` | Persetujuan SDM mengosongkan `expected_session_id` dan `takeover_confirmed`; mempertahankan pemeriksaan admin, MFA, identitas, mapping, akun dan deadline. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\admin\Simrs_access.php` | Keputusan admin hanya memproses identitas, catatan dan keputusan akses. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\views\admin\simrs_access.php` | Menghapus pilihan penggantian sesi oleh SDM dan menjelaskan bahwa dokter mengonfirmasi lewat SIMRS. |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_sso.php` | Memeriksa sesi aktif, konfirmasi dokter yang terikat browser/ID sesi, pemulihan perubahan sesi dan finalisasi login manual. |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr.php` | Endpoint POST `manual_confirm`, pemeriksaan persetujuan SDM sebelum konsumsi, serta kelanjutan grant manual yang sama saat sesi berubah. |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr_view.php` | Markup dialog pemindahan perangkat pada halaman SIMRS dan versi aset diperbarui. |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr_view.css` | Tampilan dialog ARSITA untuk desktop dan ponsel. |
| `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr_view.js` | Menampilkan dialog manual, mengirim konfirmasi eksplisit/CSRF, membatalkan login baru dan menunggu finalisasi server. |

## Batas perubahan dan database

Tidak memerlukan query atau perubahan struktur tabel. Masih memakai `simrs_access_manual_requests`, `simrs_login_requests` dan `simrs_active_sessions` di 1.8 `db_absen_qr`, serta `t_simrs_login` di 1.2 untuk audit masuk SIMRS.

Pencatatan login/logout tetap memakai registry sesi. Penutupan karena pemindahan perangkat tetap menyimpan `logout_at`, `logout_reason = pindah_pc` dan referensi login pengganti. Jalur QR melalui HP, password langsung sesuai kebijakan, validasi lokasi dan presensi tidak diubah.

## Pengujian

Pengujian memakai database, akun dan sesi tiruan; tidak menjalankan login/approval akun nyata atau mengubah data database. Fixture PHP dijalankan pada PHP 5.3.5 SIMRS dan PHP 7.4.25 ARSITA. Endpoint fixture sementara dilindungi header acak dan dihapus setelah pengujian.

Pengujian mencakup persetujuan SDM tanpa hak pemindahan sesi, konfirmasi dokter dengan ID sesi tepat, persetujuan lama, pembatalan, perubahan sesi sebelum/sesudah audit, pemulihan kegagalan aktivasi, deadline asli, serta penolakan bukti browser yang tidak sesuai. Browser memeriksa halaman admin dan dialog SIMRS pada desktop/ponsel dengan seluruh permintaan keputusan dimock.

Hasil akhir: **120 tes JavaScript lulus**, **549 assertion/check PHP lulus** (manual admin 116, API dokter 96, SSO 139, manual dasar 69, alur manual lengkap 25, password 64, view 9, login legacy 31), serta smoke Chrome halaman admin dan SIMRS desktop/ponsel lulus. Enam probe endpoint aktual dengan database tiruan memeriksa CSRF salah/hilang, flag konfirmasi hilang, ID sesi tidak valid, pilihan sesi lama dan konfirmasi yang tepat. Permintaan tidak valid tidak mengonsumsi persetujuan atau menutup sesi lama; konfirmasi yang tepat mengonsumsi satu kali dan membuat satu audit.

Screenshot utama: `tests/simrs_access/frontend/verification-manual-takeover-desktop.png`, `verification-manual-takeover-mobile.png`, serta `manual-admin-dialog-desktop.png`. Hash kode presensi `client_web/js/scan.js`, `application/models/Attendance_model.php` dan bagian presensi `Attendance.php` tetap sama dengan baseline.

File tes yang ditambah/diubah berada di `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\`: `manual_admin.test.php`, `doctor_sso_api.test.php`, `doctor_sso_simrs.test.php`, `manual_doctor_flow.test.php`, `frontend/manual_admin_ui.test.cjs`, `frontend/manual_admin_browser_smoke.cjs`, `frontend/arsita_qr_view.test.cjs`, dan `frontend/verification_view_browser_smoke.cjs`.

Muat ulang halaman persetujuan SDM dan SIMRS untuk menggunakan aset terbaru. Skenario pengecekan: dokter login pada perangkat A, mengajukan tanpa HP pada perangkat B, SDM menyetujui, lalu dokter pada B memilih Batal atau Pindahkan akses.
