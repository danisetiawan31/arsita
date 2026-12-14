# Verifikasi Akun SIMRS menggunakan NIK — 29 Oktober 2026

Pencocokan identitas berubah dari NIP menjadi **`db_karyawan_qr.karyawan.nik = db_simrs.m_pegawai.NIK`**. Tidak ada fallback ke NIP, pencocokan nama, atau pemilihan kandidat pertama secara otomatis.

## Alur yang dipertahankan

Admin membuka Verifikasi Akun SIMRS, memilih satu akun yang siap diverifikasi, lalu mengonfirmasi melalui tombol yang sama. Browser hanya mengirim ID karyawan ARSITA dan CSRF; NIK maupun target ID SIMRS tidak dipercaya dari browser.

- Daftar mengikuti kode pengguna saat ini: semua karyawan dengan `st_aktif = 1`, termasuk filter nama dan status mapping yang sudah tersedia.
- Proses verifikasi tetap memerlukan karyawan aktif dengan `tipe_pegawai_id = 1`.
- Kandidat SIMRS tetap `AKTIF = 1 AND TIPE_PEGAWAI_ID IN (1,2,3,18,19)`.
- NIK sumber dan kandidat harus unik di antara dokter aktif yang memenuhi syarat. Kepemilikan target ID SIMRS tetap diperiksa terhadap seluruh karyawan, termasuk yang tidak aktif.
- Hanya mapping yang masih NULL dapat diisi ke `PEGAWAI_ID_SIMRS`. Mapping sama tetap dianggap sudah terhubung; mapping berbeda tidak ditimpa.
- Data dibaca ulang sebelum UPDATE, termasuk NIK, status, dan target. Kondisi UPDATE juga memeriksa NIK saat ini untuk mencegah data berubah selama pemeriksaan.
- Transaksi, penguncian, autentikasi admin/MFA, CSRF, pengaturan QR, hak modul, serta alur login/logout tetap mengikuti kode sebelumnya. Nama advisory lock lama dipertahankan agar request lama dan baru tetap saling mengunci.

NIK diperlakukan sebagai **teks 16 digit ASCII**, tanpa konversi angka. Spasi ASCII di tepi dibuang dan nol di depan dipertahankan. Nilai kosong, seluruhnya nol, panjang selain 16, tanda baca, atau karakter selain digit ditolak. Respons hanya memuat `nik_masked` dan `nik_status`; UI menampilkan bintang dan empat digit terakhir. Status duplikat menjadi `duplicate_nik`, dengan kode `INVALID_NIK`/`DUPLICATE_NIK` untuk kasus terkait.

## File

- `application/models/Simrs_account_verification_model.php`: skema, SELECT, pencocokan NIK, duplikasi, pembacaan ulang, UPDATE bersyarat, dan DTO tersamar.
- `application/controllers/admin/Simrs_account_verification.php`: pesan/kode kesalahan NIK.
- `application/views/admin/simrs_account_verification.php`: kolom, dialog, pesan, dan render `nik_masked`.
- `application/views/admin/dashboard.php`: deskripsi kartu verifikasi menyebut NIK.
- Tes model, controller, dan frontend terkait diperbarui sesuai kontrak NIK.

Menu bantuan tanpa HP dan monitoring yang sebelumnya disembunyikan tetap tersembunyi. Pemeriksaan NIP pada profil/presensi merupakan fitur berbeda dan tidak diubah. Tidak ada file SIMRS `.2` yang perlu diedit.

## Pemeriksaan

Kedua kolom aktual telah tersedia sebagai `varchar(16)`; tidak memerlukan penambahan kolom/tabel. Pemeriksaan aktual hanya memakai SELECT/SHOW. Pada sampel 30 dokter yang memenuhi syarat ARSITA, hasil model cocok dengan query NIK langsung ke SIMRS; 26 kandidat unik, 2 NIK tidak valid/kosong, 1 tidak ditemukan, dan 1 kandidat ganda. Ini snapshot sampel saat pemeriksaan, bukan hasil verifikasi massal.

Tes terisolasi mencakup NIP sama tetapi NIK berbeda, NIP berbeda tetapi NIK sama, NIK kosong tanpa fallback, NIP duplikat yang tidak memengaruhi NIK unik, konflik mapping, duplikasi aktif/nonaktif, perlombaan perubahan NIK, rollback, perlindungan NIK penuh, serta pengaturan QR. Tidak ada data pegawai, NIK, atau mapping asli yang diperbarui oleh pengujian.

Runtime PHP 7.4.25 aktual: 2.468 assertion model, 119 assertion controller, dan 71 assertion render/role lulus. Seluruh 35 tes frontend verifikasi lulus. Probe sementara telah dihapus.
