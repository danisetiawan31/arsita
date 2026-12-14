# Rekap Absensi Dokter — ARSITA dev

Tanggal: 25 Oktober 2026. Perubahan hanya di `\\192.168.1.5\htdocs\absen_qr_dev`.

Pembaruan 26 Oktober 2026: harian mendukung rentang awal–akhir maksimal 92 hari. Ceklis QR hijau, bantuan tanpa QR hari ke-1–7 kuning (toleransi), mulai hari ke-8 merah (pelanggaran); tetap boleh login. QR pada tanggal yang sama mengalahkan bantuan dan tidak memakai toleransi. Ada jumlah hari QR/toleransi/pelanggaran per dokter dan Excel mengikuti statusnya. Kebijakan terbaru didokumentasikan di `SIMRS_MANUAL_TOLERANCE.md`; tidak ada perhitungan remunerasi. Halaman yang menolak sesi kembali ke login, sedangkan endpoint AJAX memberi URL login.

## Menu untuk Admin SDM

1. **Absensi Dokter Harian**: `index.php/admin/rekap_absensi_dokter/harian`.
2. **Absensi Dokter Bulanan**: `index.php/admin/rekap_absensi_dokter/bulanan`.

Kedua kartu baru berada di dashboard admin, setelah Monitoring Akses SIMRS. Menu harian dan bulanan presensi pegawai yang lama tetap tersedia.

Harian menampilkan kehadiran, jam masuk, jam pulang, jumlah login, dan tombol rincian. Bulanan menampilkan tanggal 1 sampai akhir bulan, tanda hadir yang dapat diklik, dan total hari hadir. Keduanya mendukung filter nama, periode, dan pagination. Rincian menampilkan setiap sesi beserta modul/poli/ruang, akun, perangkat/IP, cara masuk, persetujuan SDM bila tersedia, serta waktu dan alasan keluar.

## Aturan perhitungan

- Sumber utama: `192.168.1.8 / db_absen_qr.simrs_active_sessions`, yaitu login desktop SIMRS yang sudah berhasil diaktifkan. Scan QR atau persetujuan SDM yang belum menghasilkan login tidak dihitung.
- Satu dokter (`pegawai_id_simrs`) dihitung **satu hari hadir per tanggal login WIB**, walaupun memakai beberapa akun, modul, perangkat, atau login berulang.
- **Jam masuk** adalah waktu login pertama pada tanggal tersebut.
- **Jam pulang** adalah waktu logout terakhir yang benar-benar tercatat. Semua alasan penutupan sesi tetap dapat diperiksa di rincian.
- Selama ada sesi yang masih aktif, jam pulang menjadi **Belum logout**. Jika sesi login terakhir tidak memiliki waktu logout yang valid, jam pulang menjadi **Belum tercatat**. Waktu terakhir aktif atau batas kedaluwarsa tidak dibuat menjadi waktu logout.
- Logout yang belum tercatat pada sesi sebelumnya tetap disimpan sebagai informasi, tetapi tidak menghapus jam pulang valid dari sesi akhir yang sudah selesai.
- Sesi melewati tengah malam tetap mengikuti tanggal login pertamanya. Tanggal logout sebenarnya ditampilkan agar tidak tertukar dengan tanggal absensi.
- Dokter aktif yang sudah terhubung ke SIMRS ikut ditampilkan dari `db_karyawan_qr.karyawan` (`st_aktif = 1`, `tipe_pegawai_id = 1`, `PEGAWAI_ID_SIMRS > 0`). Mapping ganda digabung per ID pegawai SIMRS. Dokter dengan riwayat sesi pada periode terpilih tetap tampil walaupun status pegawainya sekarang berubah.
- Tanggal tanpa login ditandai kosong, bukan otomatis alpa. Tidak ada perhitungan keterlambatan, lembur, jam kerja bersih, cuti, atau pengurangan gaji.
- Nama dan konteks sesi berasal dari audit yang sesuai identitas. Tabel audit opsional dipakai untuk informasi, bukan untuk menambah hitungan login.

## File aplikasi

File baru:

- `application/controllers/admin/Rekap_absensi_dokter.php` — halaman harian/bulanan, endpoint data dan rincian; GET saja; pemeriksaan admin dan MFA mengikuti monitoring akses.
- `application/models/Rekap_absensi_dokter_model.php` — agregasi dokter/tanggal, roster, pagination, dan riwayat sesi. Query laporan hanya SELECT/SHOW.
- `application/views/admin/rekap_absensi_dokter.php` — tampilan bersama kedua halaman.
- `assets/css/doctor_attendance.css` — gaya ARSITA dan tampilan HP.
- `assets/js/doctor_attendance.js` — filter, kalender, modal rincian, pagination, dan penanganan koneksi.
- `application/libraries/Doctor_attendance_excel.php` — pembentukan workbook XLSX harian/bulanan menggunakan PHPExcel yang sudah terpasang.

File lama yang diedit:

- `application/views/admin/dashboard.php` — hanya penambahan dua kartu menu di blok admin.

Tidak ada perubahan kode di `\\192.168.1.2\htdocs\nsimrs_dev`, skema database, data presensi, proses login/logout, persetujuan SDM, pemindahan sesi, profil, maupun pemindai QR.

## Validasi

- PHP aktual server ARSITA **7.4.25**: 182 assertion model, 193 assertion controller/admin, dan 57 assertion Excel lulus menggunakan fixture terisolasi. Tes Excel mencakup penulisan dan pembacaan kembali file XLSX yang sebenarnya.
- 25 tes JavaScript lulus, mencakup WIB, logout lintas hari, sesi aktif, catatan logout yang kosong, URL GET, teks aman, gaya rekap reguler, dan ekspor Excel.
- Probe SELECT pada database 1.8 membandingkan agregasi bulan Oktober dengan query registry langsung: total sesi, dokter hadir, dan hari hadir sama. Pagination dokter tidak menggandakan baris. Rincian tanggal dengan 32 sesi cocok untuk login pertama, logout terakhir, jumlah sesi, serta pagination sesi.
- Kelima URL halaman/data/detail menolak akses tanpa autentikasi dengan HTTP 401 dan `Cache-Control: no-store, private`.
- Tes browser template PHP aktual lulus untuk harian, bulanan, rincian, desktop/HP, filter, pagination, keyboard/fokus modal dan tanggal, koneksi gagal, respons terlambat, pemulihan saat kembali lewat browser, serta ekspor kedua laporan. Sembilan belas GET sintetis; tidak melakukan login, persetujuan, perubahan data pegawai, atau unduhan ke folder pengguna; tidak ada exception JavaScript.
- Hash file alur lama diperiksa sebelum/sesudah pekerjaan; penambahan dashboard dapat dilepas kembali tanpa perubahan konten lama lainnya.

Tes tersimpan di `tests/simrs_access/doctor_attendance_model.test.php`, `doctor_attendance_admin.test.php`, serta `tests/simrs_access/frontend/doctor_attendance.test.cjs` dan `doctor_attendance_browser_smoke.cjs`.

## Pembaruan UI dan Export Excel — 25 Oktober 2026

Tampilan kedua halaman mengikuti rekap presensi reguler: header ARSITA, tombol kembali/logout, ukuran filter dan tombol, tabel dengan header cokelat, serta header bulan/tanggal dan warna akhir pekan. Tabel dapat digeser di HP; nama dokter tetap terlihat pada laporan bulanan. Fokus tombol tanggal otomatis digeser agar tidak tertutup kolom nama.

Tombol **Export Excel** tersedia di harian dan bulanan. Unduhan mengikuti periode dan nama dokter pada hasil yang sudah ditampilkan, mencakup seluruh halaman, bukan hanya baris pada halaman aktif. Setelah mengubah isian filter, gunakan Cari untuk menampilkan hasil baru sebelum mengunduhnya.

- Harian: satu lembar berisi nama dokter, tanggal, kehadiran, jam masuk/pulang dalam WIB, jumlah login, dan status.
- Bulanan: lembar kalender kehadiran per tanggal dan lembar **Jam Masuk & Pulang** berisi rincian jam setiap tanggal yang mempunyai login.
- Semua jam mempertahankan tanggal sebenarnya, termasuk logout setelah tengah malam. H/BL/BT sama-sama dihitung hadir satu hari per tanggal; legenda tersedia di workbook.
- File benar-benar berformat XLSX, bukan HTML yang diganti ekstensinya. Nama dokter dan teks filter ditulis sebagai teks eksplisit, sehingga tidak dijalankan sebagai formula Excel.
- Endpoint GET `admin/rekap_absensi_dokter/export_excel` memeriksa ulang admin/MFA, mengumpulkan seluruh halaman dengan filter yang sama, dan menolak perubahan/duplikasi data selama pengumpulan agar tidak menghasilkan file terpotong. Batas 10.000 dokter dan perkiraan 150.000 sel diperiksa sejak halaman pertama.
- Kegagalan ekspor menghasilkan pesan di halaman; tidak mengunduh respons error sebagai file Excel. Proses ekspor dibatalkan saat meninggalkan halaman.

Tambahan tes: `tests/simrs_access/doctor_attendance_excel.test.php`. Probe controller dengan PHP dan writer aktual berhasil mengekspor 51 dokter dari dua halaman pada kedua jenis laporan; struktur ZIP/XML valid, jam cocok, dan tidak ada sel formula. Endpoint ekspor tanpa autentikasi mengembalikan HTTP 401 tanpa attachment.

Pembaruan ini hanya mengedit controller/view/aset rekap dokter, menambah library Excel, serta memperbarui tes dan dokumentasi. File rekap reguler, model perhitungan rekap dokter, dan 19 file alur login/presensi/SIMRS yang dipantau tetap memiliki hash yang sama.
