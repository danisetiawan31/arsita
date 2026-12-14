# Role Penyetuju Akses SIMRS

Kode role: `approver_simrs`. Role ini ditujukan untuk petugas yang diberi wewenang menyetujui permintaan akses dokter tanpa HP, termasuk kepala ruangan.

## Hak akses

- Login melalui halaman admin ARSITA dan OTP seperti biasa, termasuk penyiapan OTP untuk akun baru.
- Dashboard menggunakan tampilan ARSITA yang sama dengan satu kartu: **Persetujuan Akses SIMRS**.
- Membuka daftar permintaan dan riwayat, menyetujui setelah pemeriksaan identitas, atau menolak dengan catatan.
- Tidak dapat membuka Verifikasi Akun SIMRS, Monitoring, Rekap, Master Data, pengaturan pengguna, atau menu lain melalui dashboard maupun URL controller langsung. Hook memeriksa daftar route yang diizinkan sebelum method controller dijalankan.
- Pembaruan 26 Oktober: saat halaman SIMRS admin menolak sesi atau role, sesi diakhiri dan browser kembali ke halaman login. Endpoint JSON memberikan URL login agar halaman yang sedang terbuka dapat mengarahkannya kembali; hak menu role ini tidak diperluas.

Tidak ada pembatasan jam atau ruangan tambahan. Aturan masa berlaku akses, toleransi tujuh hari, audit nama petugas, dan keputusan pemindahan perangkat oleh dokter tetap mengikuti alur sebelumnya. Role ini tidak memperoleh `admin_login`.

API presensi dan akses SIMRS pada sisi pegawai tetap memakai autentikasi PIN/JWT atau tanda tangan permintaannya sendiri. Cookie login backend penyetuju tidak memberi hak akses tambahan dan tidak menghambat penggunaan pribadi tersebut. Endpoint backend lain, termasuk API payroll berbasis sesi admin, tetap diblokir.

## Database dan pengaturan akun

Database backend admin adalah **192.168.1.8 / db_absen_qr / users**, bukan tabel karyawan. Kolom `role` sebelumnya ENUM dua pilihan, sehingga satu pilihan tambahan diperlukan. Tidak ada tabel atau kolom baru. SQL tersimpan di `database/simrs_approver_role.sql`; SQL ini tidak mengubah role akun yang sudah ada.

Ekspansi ENUM sudah diterapkan pada 26 Oktober 2026. Pemeriksaan sebelum/sesudah memastikan 16 akun yang ada tetap memiliki ID dan role yang sama. Tidak ada akun baru yang dibuat atau role akun yang dialihkan.

Admin dapat menambah atau mengedit akun melalui **User Management** (`index.php/admin/users`), lalu memilih **Penyetuju Akses SIMRS**. Petugas perlu login ulang setelah role diubah. Akun dan role pegawai yang sudah ada tidak dialihkan otomatis.

## Peta file

| File | Perubahan |
| --- | --- |
| `application/hooks/SingleDevice.php` | Validasi sesi/role terbaru dan daftar URL khusus penyetuju. Sesi admin/user lama yang berubah menjadi penyetuju harus login ulang. |
| `application/controllers/admin/Login.php` | Arahkan role baru ke dashboard setelah OTP. |
| `application/controllers/admin/Mfa.php` | Sesi setup OTP role baru tanpa hak admin. |
| `application/models/Users_model.php` | Terima pilihan role baru saat tambah/edit akun. |
| `application/views/admin/users/index.php` | Pilihan dan label role yang mudah dibaca. |
| `application/controllers/admin/Dashboard.php` | Role baru tidak mengambil statistik pegawai. |
| `application/views/admin/dashboard.php` | Satu kartu menu dan tanpa polling cuti untuk role baru. |
| `application/models/Simrs_manual_access_model.php` | Otorisasi khusus persetujuan; otorisasi admin untuk menu lain tetap terpisah. |
| `application/controllers/admin/Simrs_access.php` | Terima admin dan penyetuju untuk daftar/keputusan, tetap memeriksa CSRF dan identitas. |
| `application/views/admin/simrs_access.php` | Sembunyikan tab verifikasi akun bagi penyetuju; label petugas pada halaman dan dialog. |

SIMRS di `192.168.1.2/nsimrs_dev` tidak diubah untuk fitur role ini.

## Verifikasi

Pengujian menggunakan data tiruan, tanpa membuat akun, login dokter sungguhan, atau persetujuan sungguhan:

- `tests/simrs_access/approver_simrs_auth.test.php`: route, token/role terbaru, OTP, login awal, logout, dan regresi admin/user.
- `tests/simrs_access/approver_simrs_ui.test.php`: hasil render satu menu, visibilitas tab/label, dan penyimpanan role melalui model tiruan.
- `tests/simrs_access/manual_admin.test.php`: otorisasi khusus persetujuan, CSRF, audit penyetuju, masa berlaku, toleransi, serta tidak mengubah keputusan pemindahan perangkat dokter.
- Tes admin verifikasi akun, monitoring, dan rekap memastikan otorisasi admin sebelumnya tetap berlaku.

Hasil pada runtime PHP 7.4.25: enam suite di atas lulus (985 assertion), termasuk pemisahan API pribadi dan backend. Tes frontend persetujuan, toleransi, dan rekap juga lulus (55 tes Node). Pemeriksaan hash memastikan file alur scan pegawai, API/model akses dokter, toleransi frontend, Jadwal, serta controller/model rekap dokter tidak berubah dalam pekerjaan role ini. Semua probe sementara sudah dihapus.
