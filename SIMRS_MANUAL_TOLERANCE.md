# Toleransi Akses Tanpa HP — ARSITA dan SIMRS dev

Implementasi awal: 25 Oktober 2026. Kebijakan diperbarui 26 Oktober 2026: batas tujuh hari menjadi penanda toleransi/pelanggaran, bukan pemblokiran login. Tidak memerlukan tabel baru, kolom baru, migrasi, atau pekerjaan reset bulanan. Tidak ada perhitungan jasa pelayanan, remunerasi, atau pembayaran.

## Sumber dan aturan

Sumber hitungan adalah `192.168.1.8 / db_absen_qr.simrs_active_sessions`: `pegawai_id_simrs`, `login_method`, dan tanggal `logged_in_at`. Baris di tabel ini berarti login desktop SIMRS sudah berhasil diaktifkan. Persetujuan, pengajuan, atau status consumed saja tidak menambah hitungan.

- **7 tanggal bantuan tanpa QR dalam satu bulan WIB** masuk toleransi; tanggal kedelapan dan seterusnya adalah hari pelanggaran. Tidak harus berturut-turut. Semua akun, modul, dan perangkat dokter digabung per identitas.
- Login manual berulang pada tanggal yang sudah dipakai tetap boleh, termasuk pada tanggal ketujuh. Setiap pengajuan tetap memerlukan persetujuan SDM dengan masa berlaku izin sebelumnya.
- Setelah 7 tanggal terpakai, akses manual tetap dapat disetujui dan digunakan. Jumlah hari pelanggaran adalah jumlah tanggal bantuan tanpa QR setelah tujuh tanggal toleransi.
- Jika ada login QR berhasil pada tanggal yang sama, status hari itu hijau dan tidak memakai toleransi/pelanggaran, walaupun ada bantuan manual sebelumnya. Riwayat seluruh sesi tetap disimpan. Login password yang diizinkan oleh pengaturan akun tidak dianggap bantuan manual atau pelanggaran.
- Bulan berikutnya menghitung periode yang baru mulai dari nol; riwayat bulan sebelumnya tidak dihapus. Catatan login manual yang sudah ada pada bulan berjalan ikut dihitung.
- Persentase penggunaan toleransi ditampilkan dengan progress maksimal 100%; jumlah hari tetap dapat melebihi tujuh dan jumlah hari pelanggaran ditampilkan terpisah.
- Jika hitungan tidak dapat diperiksa, bantuan manual tidak diberikan. Ringkasan yang gagal dimuat tidak ditampilkan sebagai nol; akses QR tetap dapat digunakan.

## Pemeriksaan sebelum login

Pengajuan manual, persetujuan petugas, pengambilan izin, dan proses login memeriksa catatan penggunaan. Pemeriksaan terakhir dilakukan tepat sebelum aktivasi sesi; jumlah hari tidak lagi menjadi alasan penolakan akses.

Aktivasi manual memakai kunci MySQL per dokter (`GET_LOCK`) sebelum transaksi pembacaan, lalu menghitung ulang catatan terbaru. Tanggal login memakai waktu WIB database yang sama dengan pemeriksaan batas, sehingga pemeriksaan dan pencatatan tidak bergeser tanggal saat tengah malam. Kunci dilepas sesudah commit atau rollback.

Kegagalan pemeriksaan tidak mengganti atau mengeluarkan sesi lama. Petugas tetap menyetujui identitas saja; persetujuan pemindahan perangkat tetap dilakukan dokter pada SIMRS. Pemulihan gangguan layanan memakai bukti privat sesi browser yang sama, tanpa memperpanjang izin atau menggandakan audit login.

## Tampilan

- Rekap harian: rentang tanggal awal–akhir, jam masuk/pulang, cara akses, serta status toleransi/pelanggaran per tanggal.
- Rekap bulanan: hijau untuk tanggal dengan QR, kuning untuk bantuan tanpa QR dalam tujuh hari toleransi, merah untuk bantuan tanpa QR mulai tanggal kedelapan. Tanggal tanpa catatan kosong; login password yang diizinkan diberi label tersendiri.
- Rincian tanggal: seluruh sesi beserta admin penyetuju, alasan, dan catatan keputusan bila tersedia.
- Akses SIMRS pengguna: periode, penggunaan, sisa toleransi, dan jumlah hari pelanggaran milik dokter yang sedang login.
- Persetujuan petugas: ringkasan penggunaan pada kartu dan dialog. Tombol setuju tetap tersedia setelah tujuh hari jika syarat identitas, izin, dan layanan terpenuhi.
- SIMRS dokter: notifikasi toleransi atau pelanggaran setelah aktivasi login bantuan berhasil. Tanggal yang sudah memiliki QR tidak memunculkan peringatan pelanggaran. Tidak ada notifikasi atau perhitungan pembayaran.
- Excel: kolom toleransi pada harian dan lembar jam masuk/pulang; kolom penggunaan serta penanda SDM pada kalender bulanan. Hitungan hadir dan jam masuk/pulang tidak berubah.

## File aplikasi

Pada `\\192.168.1.5\htdocs\absen_qr_dev`:

- Baru: `application/libraries/Simrs_manual_tolerance.php`, `assets/js/simrs_tolerance.js`.
- Backend: `application/models/Simrs_manual_access_model.php`, `application/models/Rekap_absensi_dokter_model.php`, `application/libraries/Doctor_attendance_excel.php`, `application/controllers/admin/Simrs_access.php`, `application/controllers/admin/Rekap_absensi_dokter.php`, `application/controllers/api/Simrs_access.php`.
- UI admin: `application/views/admin/rekap_absensi_dokter.php`, `application/views/admin/simrs_access.php`, `assets/js/doctor_attendance.js`, `assets/css/doctor_attendance.css`, `client_web/css/simrs_admin_access.css`.
- UI pengguna: `client_web/scan_simrs.html`, `client_web/js/scan_simrs.js`, `client_web/css/scan_simrs.css`.

Pada `\\192.168.1.2\htdocs\nsimrs_dev\shared`:

- Baru: `arsita_manual_tolerance.php`.
- Pemeriksaan manual dan aktivasi: `arsita_qr.php`, `arsita_sso.php`.
- Notifikasi setelah login bantuan berhasil: `arsita_qr_view.js`; `arsita_qr_view.php` memuat SweetAlert dan memperbarui versi aset. Notifikasi memiliki fallback dan tidak membatalkan sesi bila layanan ringkasan sedang gagal.

## Pembaruan 26 Oktober 2026

Kontrak ringkasan mempertahankan field lama, dengan tambahan `qr_dates`, `today_qr`, `date_ordinals`, `date_statuses`, `prospective_day_ordinal`, `violation_days` dan alias `over_limit_days`. `dates`/`used_days` kini hanya memuat tanggal bantuan yang tidak memiliki login QR. `manual_allowed` selalu benar bila ringkasan tersedia; gangguan layanan tetap ditangani secara terpisah dari jumlah pemakaian.

Rekap menggunakan status `qr`, `manual_within`, `manual_over`, `password`, atau `unknown`, beserta `assistance_day_number`. Jumlah tanggal QR, toleransi, dan pelanggaran ditampilkan per dokter. Rentang harian menggunakan `date_from`/`date_to`, inklusif maksimal 92 hari; parameter `date` lama tetap diterima. Penentuan nomor toleransi tetap memeriksa seluruh bulan, termasuk tanggal sebelum rentang yang dipilih. Excel memuat seluruh halaman sesuai filter dan status yang sama.

Halaman SIMRS admin yang kehilangan autentikasi atau role mengakhiri sesi dan kembali ke login melalui `application/libraries/Simrs_admin_session.php`. Endpoint AJAX tetap mengembalikan kode autentikasi dan `data.login_url`; UI memeriksa tujuan pada origin yang sama. Kesalahan CSRF/validasi tidak menyebabkan logout. `application/hooks/SingleDevice.php` tetap membatasi role penyetuju ke satu menu; membuka route backend yang dilarang sekarang kembali ke login.

Verifikasi kebijakan terbaru menggunakan fixture tanpa persetujuan/login dokter sungguhan. Probe SELECT ke registry 1.8 cocok untuk daftar tanggal bantuan tanpa QR, tanggal QR, jumlah pelanggaran, enam status harian, detail tanggal, serta agregasi rentang. Browser template PHP asli lulus untuk tiga warna, rentang tanggal, ekspor rentang terpilih, rincian, HP/desktop tanpa overflow, dan perpindahan ke tujuan login sintetis; tidak ada API atau penulisan data pegawai sungguhan.

Screenshot dan smoke test: `tests/simrs_access/frontend/doctor_assistance_browser_smoke.cjs`, `doctor-assistance-daily-desktop.png`, `doctor-assistance-daily-mobile.png`, `doctor-assistance-monthly-desktop.png`, dan `doctor-assistance-monthly-mobile.png`.

Hasil akhir pembaruan: 16 suite PHP terisolasi pada runtime aktual 5.3.5/7.4.25 lulus (2.014 assertion), 199 tes Node lulus, dan browser template PHP asli lulus tanpa exception. Hash controller/view rekap pegawai reguler serta halaman scan presensi utama tidak berubah. Seluruh runner/probe sementara dihapus dan browser pengujian ditutup. Tidak dilakukan DDL, perubahan akun, login dokter sungguhan, atau perubahan data pembayaran pada pekerjaan ini.

## Validasi implementasi awal 25 Oktober (kebijakan lama)

Semua pengujian aktivasi dan persetujuan menggunakan data sintetis, tanpa login atau perubahan data dokter sungguhan.

- PHP 5.3.5 aktual SIMRS: 34 pemeriksaan toleransi, 143 regresi SSO, 69 regresi izin manual, 25 regresi konfirmasi dokter, dan 64 regresi login password lulus.
- PHP 7.4.25 aktual ARSITA: 99 pemeriksaan hitungan toleransi, 49 integrasi laporan, 128 persetujuan admin, 203 model rekap, 193 controller rekap, 57 workbook Excel, serta 162 API akses lulus.
- 145 tes frontend lulus, termasuk batas tujuh hari, pemakaian ulang tanggal yang sama, kondisi tidak tersedia, QR tetap aktif, pemindahan perangkat, dan pesan desktop.
- Browser template PHP aktual: rekap harian/bulanan, rincian, Excel, dan penanda toleransi lulus di desktop/HP; 19 GET sintetis, tanpa exception. Browser admin dan halaman pengguna lulus untuk pemakaian 5 hari, 7 hari dengan tanggal sama, batas pada tanggal baru, serta ringkasan tidak tersedia; tidak mengirim keputusan atau permintaan API sungguhan.
- Probe SELECT pada database 1.8: hitungan toleransi cocok dengan `COUNT(DISTINCT DATE(logged_in_at))`; ringkasan dan rincian rekap tetap cocok dengan registry, tanpa perubahan jumlah hadir atau waktu login/logout.
- Writer controller aktual menghasilkan XLSX harian/bulanan valid, termasuk seluruh 51 dokter pada fixture dua halaman, kolom toleransi, dan teks yang tidak dijalankan sebagai formula.

Tes baru: `tests/simrs_access/manual_tolerance_simrs.test.php`, `tolerance_model.test.php`, `tolerance_reporting.test.php`, `frontend/manual_tolerance_ui.test.cjs`, dan `frontend/tolerance_browser_smoke.cjs`. Tes regresi yang sudah ada diperbarui untuk query baca toleransi dan kolom tambahan Excel.
