# NIK dan SIP pada profil pegawai ARSITA

Tanggal: 22 Oktober 2026, Asia/Jakarta.

Fitur berada pada **login absen sebagai pegawai → Akun → Edit Profil** di ARSITA dev (`client_web/scan.html`). Bukan menu admin. Pengguna hanya dapat membaca/mengubah profilnya sendiri, berdasarkan JWT dan perangkat yang terdaftar.

Pembaruan notifikasi: **simpan profil, simpan SIP, unggah foto dan hapus foto** menampilkan SweetAlert untuk keberhasilan/kegagalan. Popup tampil di atas jendela profil/crop. Kegagalan pustaka popup tidak mengubah hasil penyimpanan yang sudah dikonfirmasi; pesan inline tetap tersedia.

**NIK dapat diedit sendiri tanpa persetujuan SDM.** Kolom tidak dikunci oleh `nik_available`, mapping SIMRS, atau ketersediaan SIP; hanya dinonaktifkan sementara ketika formulir sedang memuat/menyimpan. Input selalu dikirim saat Simpan Perubahan. Pemeriksaan kolom database tetap dilakukan server agar tidak mengklaim penyimpanan berhasil bila skema tidak tersedia. Pesan NIK duplikat meminta pengguna memeriksa kembali input, tanpa mewajibkan verifikasi SDM.

## Penggunaan

- **NIK** tersedia pada Data Diri untuk semua pegawai. Isi tepat 16 angka atau kosongkan, lalu tekan **Simpan Perubahan**. Nilai disimpan sebagai teks ke `db_karyawan_qr.karyawan.nik`, sehingga nol di depan tetap ada. Nilai kosong menjadi `NULL`. Angka seluruhnya nol, tipe data yang salah, dan NIK yang ditemukan sudah digunakan pegawai lain ditolak. Tidak menyimpan NIK dalam JWT, localStorage, atau log aplikasi.
- **Nomor SIP dokter** diambil dari `db_simrs.m_pegawai.SIP` melalui `karyawan.PEGAWAI_ID_SIMRS` milik akun yang login. Dokter boleh mengubah sendiri, sesuai pilihan pengguna. Tekan **Simpan Nomor SIP** untuk memperbarui sumber SIMRS sekaligus mencoba menyalin nilainya ke `db_karyawan_qr.karyawan.nomor_sip`.
- **Tanggal Kedaluwarsa SIP** tetap milik ARSITA (`sip_berlaku_sampai`) dan disimpan lewat **Simpan Perubahan**. Tidak menebak atau menambahkan kolom tanggal pada SIMRS.
- Pengisian nomor SIP tidak ikut menyimpan draft nama, NIK, atau tanggal kedaluwarsa yang belum disimpan. Sebaliknya, penyimpanan profil umum dokter tidak menulis nomor SIP.
- Profesi selain dokter yang sebelumnya memakai SIP tetap menggunakan penyimpanan SIP lokal ARSITA.

SIP SIMRS dibatasi 60 karakter sesuai ukuran kolom sumber. Mapping harus unik di seluruh karyawan ARSITA, dokter ARSITA aktif bertipe `1`, dan pegawai SIMRS aktif dengan tipe dokter `1,2,3,18,19`. Target tidak diambil dari NIK/NIP atau ID yang dikirim browser. Jika belum terhubung, pesan:

> Akun SIMRS Anda belum terverifikasi. Harap hubungi Admin SDM untuk verifikasi akun SIMRS.

Membuka profil hanya membaca data; tidak menyalin atau memperbarui database otomatis. Perubahan NIK tidak mengubah NIK SIMRS atau mapping secara otomatis.

## Sumber utama dan salinan SIP

SIMRS menjadi sumber utama. Profil dokter selalu menampilkan hasil pembacaan SIMRS, bukan menggantinya dengan salinan lokal yang mungkin tertinggal. Jika sumber belum tersedia, hanya nomor SIP dokter yang dinonaktifkan; NIK, profil umum dan tanggal kedaluwarsa lokal tetap dapat disimpan.

Server mengunci identitas lokal dan baris sumber saat menyimpan, memeriksa ulang pemilik mapping, lalu membandingkan nilai SIP saat ini dengan nilai saat profil dimuat. Jika berubah, penyimpanan ditolak dan pengguna diminta memuat ulang. Nomor SIP kosong dan `NULL` dibedakan dalam pemeriksaan tersebut.

Kedua tabel berada pada server berbeda, sehingga tidak ada transaksi tunggal lintas server. Sumber SIMRS dikomit terlebih dahulu. Jika penyalinan ARSITA kemudian gagal, respons tetap menjelaskan bahwa SIMRS sudah berhasil disimpan dan salinan ARSITA belum tersinkron. Tidak mengklaim kedua database berhasil dan tidak membatalkan sumber yang sudah dikomit. Pengguna dapat menekan Simpan Nomor SIP kembali setelah layanan tersedia untuk mencoba menyalin nilai yang sama.

Jika hasil commit sumber atau respons jaringan tidak dapat dipastikan, tidak ada pengulangan otomatis. Tombol SIP dinonaktifkan sampai pengguna memuat ulang profil. Penguncian UI juga mencegah penyimpanan SIP, profil umum dan foto berlangsung bersamaan.

## API dan keamanan identitas

`attendance/me` dan `attendance/update_profile` sekarang menyertakan NIK serta informasi sumber SIP. Endpoint baru:

~~~text
POST /absen_qr_dev/index.php/api/attendance/update_simrs_sip
Authorization: Bearer <token pengguna>
Content-Type: application/json

{"nomor_sip":"nilai baru","expected_sip":"nilai saat profil dibuka"}
~~~

Endpoint SIP hanya menerima dua field tersebut. ID karyawan, pegawai SIMRS, mapping, NIK dan field lain dari browser ditolak. Identitas selalu dari JWT yang valid, belum kedaluwarsa bila memiliki klaim `exp`, perangkat yang sesuai, dan karyawan aktif. Pesan kesalahan tidak membocorkan SQL atau pengaturan koneksi. Respons profil dan SIP menggunakan `Cache-Control: no-store, private`.

## Database dan lingkup

Tidak memerlukan SQL tambahan. Pemeriksaan metadata baca-saja memastikan kolom berikut sudah tersedia:

- Server .8: `karyawan.nik VARCHAR(16)`, `nomor_sip VARCHAR(100)`, `sip_berlaku_sampai DATE`, `PEGAWAI_ID_SIMRS`.
- Server .2: `m_pegawai.SIP VARCHAR(60)`.

Agen tidak menjalankan perubahan NIK/SIP pada pegawai asli. Pengujian penyimpanan memakai database tiruan; pembacaan database asli hanya SELECT/SHOW melalui pembungkus yang menolak perintah tulis. Tidak ada perubahan file pada SIMRS dev untuk tahap profil ini.

## File aplikasi yang berubah

| Path lengkap | Perubahan |
| --- | --- |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\api\Attendance.php` | Hanya bagian profil: NIK, otentikasi profil, data sumber SIP dan endpoint penyimpanan SIP. |
| `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Profile_simrs_model.php` **(baru)** | Pembacaan SIP dokter, validasi mapping/akun, pemeriksaan versi, penulisan sumber dan salinan lokal. |
| `\\192.168.1.5\htdocs\absen_qr_dev\client_web\js\account.js` | Input NIK mandiri, nomor SIP dokter dari SIMRS, tombol terpisah, SweetAlert profil/foto/SIP dan penanganan konflik/jaringan. |
| `\\192.168.1.5\htdocs\absen_qr_dev\client_web\css\account.css` | Gaya keterangan/tombol dan lapisan SweetAlert di atas modal profil/crop. |
| `\\192.168.1.5\htdocs\absen_qr_dev\client_web\scan.html` | Hanya versi cache pemuatan `account.js`/`account.css` menjadi `20261022_profile_alerts_1`. |

Bagian controller sebelum `me()` yang berisi alur scan/absen, ringkasan dan riwayat dibandingkan byte demi byte dengan baseline dan tetap sama. Handler foto dan helper pilihan profil juga sama. `client_web/js/scan.js` serta `application/models/Attendance_model.php` tidak diubah.

## Pengujian

- **774 assertion** model SIP lulus di PHP server **7.4.25**: kepemilikan, dokter aktif, seluruh tipe SIMRS yang diizinkan, mapping duplikat, batas karakter, pembandingan nilai, source gagal tanpa menulis salinan, commit tidak pasti, kegagalan salinan dan penyelarasan ulang.
- **141 assertion** controller lulus di PHP server yang sama: JWT/perangkat/akun aktif, identitas sendiri, NIK/duplikasi/skema, pemisahan SIP dari profil umum, whitelist endpoint dan pesan kesalahan aman.
- **31 kasus frontend** lulus di Node: NIK mandiri termasuk flag ketersediaan false, pemisahan penyimpanan, draft profil, konflik/respons hilang, SweetAlert sukses/error, upload JPEG hasil crop dan hapus foto. Popup ditolak tetap mempertahankan hasil simpan yang benar. Run gabungan dengan pengujian SIMRS: **160 kasus lulus**.
- **Chrome desktop 1440×1000 dan mobile 390×844** memakai aset akun aktual pada halaman `about:blank` dengan data pegawai sintetis. NIK terbukti tetap aktif walau `nik_available=false`, SweetAlert profil tampil di atas modal, dan alur foto file→crop→JPEG→notifikasi unggah/hapus lulus. API pegawai/upload dipalsukan. SweetAlert memakai pustaka CDN yang sama dengan aplikasi; tidak ada permintaan API pegawai asli atau exception JavaScript.
- Pembacaan model melalui database asli memastikan dokter terhubung dapat membaca sumber, dokter belum terhubung menerima arahan SDM, dan profil nondokter tidak melakukan query SIMRS.
- Pemeriksaan metadata hak akses memastikan koneksi SIMRS yang sudah dikonfigurasi memiliki hak SELECT dan UPDATE; tidak menambahkan atau mengubah hak akses.

Runner PHP sementara telah dihapus. Browser uji memakai profil terisolasi yang sudah ada; tidak masuk memakai akun pegawai/admin asli. Penyimpanan menyeluruh dengan data dokter asli belum dijalankan.

File pendukung, seluruhnya pada `\\192.168.1.5\htdocs\absen_qr_dev\`:

- `tests\profile_identity\profile_simrs_model.test.php`
- `tests\profile_identity\profile_controller.test.php`
- `tests\profile_identity\frontend\account_identity.test.cjs`
- `tests\profile_identity\frontend\account_browser_smoke.cjs`
- `tests\profile_identity\frontend\account-nik-desktop.png`
- `tests\profile_identity\frontend\account-nik-mobile.png`
- `tests\profile_identity\frontend\account-sip-desktop.png`
- `tests\profile_identity\frontend\account-sip-mobile.png`
- `tests\profile_identity\frontend\account-profile-success-desktop.png`
- `tests\profile_identity\frontend\account-photo-success-mobile.png`
- `PROFILE_NIK_SIP_IMPLEMENTATION.md` (laporan ini).
