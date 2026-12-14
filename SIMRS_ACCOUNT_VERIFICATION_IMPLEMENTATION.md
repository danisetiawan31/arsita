# Dokumentasi awal verifikasi melalui NIP — 22 Oktober 2026

> Kebijakan terbaru 29 Oktober 2026 memakai **NIK**, bukan NIP. Lihat [implementasi verifikasi NIK](SIMRS_ACCOUNT_VERIFICATION_NIK.md). Bagian di bawah merupakan dokumentasi implementasi awal; angka dan ketentuan identitas NIP bukan acuan fitur saat ini.

> Pembaruan 22 Oktober 2026: menu ini juga memiliki **Atur login** per dokter. Ya wajib QR menyimpan `NULL`; Tidak menyimpan `ST_AKSES_SIMRS=1` untuk login username/password langsung tanpa QR/GPS. Lihat [laporan pengaturan login dan daftar file](SIMRS_LOGIN_POLICY_IMPLEMENTATION.md).

Tanggal: 22 Oktober 2026, Asia/Jakarta.

Menu sudah dipasang pada dashboard admin ARSITA dev. Pencocokan memakai **NIP yang sudah tersedia di kedua database**, dengan filter dokter aktif sesuai arahan terakhir pengguna. Tidak memerlukan penambahan kolom/tabel atau eksekusi SQL manual. Tidak ada mapping pegawai asli yang diubah oleh agen.

Halaman: https://rsup-drsitanala.net/absen_qr_dev/index.php/admin/simrs_account_verification

## Cara kerja

1. Admin masuk ARSITA dan membuka **Verifikasi Akun SIMRS** pada dashboard.
2. Daftar mengambil dokter ARSITA dengan `tipe_pegawai_id=1 AND st_aktif=1`. Tersedia pencarian nama/ID dan filter mapping terisi/belum dipetakan.
3. NIP pada `db_karyawan_qr.karyawan.nip` dicocokkan dengan `db_simrs.m_pegawai.NIP` melalui koneksi database yang sudah ada.
4. Kandidat SIMRS difilter **sebelum menghitung kecocokan**:

~~~sql
WHERE p.AKTIF = 1
  AND p.TIPE_PEGAWAI_ID IN (1, 2, 3, 18, 19)
  AND BINARY TRIM(p.NIP) = BINARY ?
~~~

5. Pegawai SIMRS nonaktif atau bukan dokter tidak ikut dihitung, termasuk saat memiliki NIP yang sama. Duplikasi NIP pada sumber ARSITA juga hanya dihitung di antara dokter aktif.
6. Jika ada tepat satu dokter aktif SIMRS yang cocok dan mapping ARSITA masih NULL, tombol **Verifikasi akun** tersedia. Admin memilih satu dokter, lalu menekan **Verifikasi sekarang**.
7. Server membaca ulang data dan menyimpan hanya `karyawan.PEGAWAI_ID_SIMRS = m_pegawai.PEGAWAI_ID` untuk dokter tersebut.
8. Mapping yang sudah sama ditampilkan **Sudah terhubung**. Mapping yang berbeda tidak ditimpa otomatis.
9. NIP kosong/tidak valid, tidak ditemukan, lebih dari satu kecocokan dokter aktif, atau target ID sudah digunakan pegawai lain ditampilkan dengan pemberitahuan **Hubungi IT**.

NIP diperlakukan sebagai teks, bukan bilangan. Panjang internal tidak diwajibkan 18 digit; NIP dokter seperti nomor internal yang lebih pendek tetap dapat cocok. Nol di depan dipertahankan dan hanya spasi ASCII di tepi yang dibuang. NIP maksimal 60 karakter, tanpa karakter kontrol; nilai kosong atau seluruhnya nol ditolak.

Kecocokan dicari pada m_pegawai terlebih dahulu. Banyak akun/modul milik satu PEGAWAI_ID tidak menyebabkan dokter dianggap duplikat. Verifikasi ini menghubungkan identitas; tidak membuat akun, mengubah hak akses, atau menambahkan modul SIMRS.

~~~mermaid
flowchart TD
    A[Admin ARSITA: Verifikasi Akun SIMRS] --> B[Daftar dokter aktif ARSITA]
    B --> C[NIP cocok dengan dokter aktif SIMRS?]
    C -- Tidak ada atau lebih dari satu --> D[Pemberitahuan hubungi IT]
    C -- Tepat satu --> E{Mapping saat ini}
    E -- Sama --> F[Sudah terhubung]
    E -- Berbeda --> D
    E -- NULL --> G{Target ID digunakan pegawai lain?}
    G -- Ya --> D
    G -- Tidak --> H[Tombol Verifikasi akun]
    H --> I[Server periksa ulang data dan penguncian]
    I --> J[Isi PEGAWAI_ID_SIMRS lalu perbarui daftar]
~~~

## Mapping dan batas transaksi

Keunikan **target PEGAWAI_ID_SIMRS** tetap diperiksa pada seluruh karyawan ARSITA, termasuk pegawai nonaktif. Ini diperlukan karena login QR yang sudah terpasang menolak satu ID SIMRS yang terhubung ke lebih dari satu baris karyawan. Pemeriksaan kepemilikan ID tersebut berbeda dari pencarian kandidat NIP dokter aktif.

Update hanya dilakukan setelah penguncian verifikasi, transaksi pada database karyawan, penguncian baris, dua pembacaan terbaru SIMRS, dan pembaruan bersyarat terhadap mapping yang masih NULL. Penguncian bernama mengatur permintaan dari fitur ini; tidak menggantikan pemeriksaan atau koordinasi untuk perubahan manual dari aplikasi/SQL lain. Dua server tidak memakai satu transaksi atomik.

`ST_AKSES_SIMRS`, status aktif, NIP dan seluruh data presensi tetap seperti semula. Tidak ada perubahan pada db_absen_qr.karyawan maupun file SIMRS dev.

## Akses dan tampilan

Menu tersedia khusus admin dengan sesi, role, token dan pengaturan MFA yang masih valid, mengikuti mekanisme persetujuan SIMRS yang sudah ada. Perubahan hanya melalui POST dengan CSRF khusus fitur ini.

Browser mengirim hanya ID karyawan ARSITA dan CSRF. NIP maupun target PEGAWAI_ID tidak diambil dari input browser. NIP ditampilkan tersamarkan; pesan/nama dirender sebagai teks dan audit aplikasi hanya memuat ID admin, ID karyawan dan ID pegawai SIMRS.

Tampilan memakai header, warna coklat/cream, kartu, tombol dan tabel yang mengikuti Master Data. Permintaan yang macet dibatasi 20 detik. Jika POST timeout, hasil belum dapat dipastikan; daftar harus berhasil diperbarui sebelum verifikasi dicoba lagi.

## Hasil pemeriksaan data aktual

Pemeriksaan baca-saja pada saat implementasi memakai query SELECT/SHOW yang dibatasi secara eksplisit; tidak memanggil method verify.

| Status | Jumlah dokter aktif ARSITA |
|---|---:|
| Sudah terhubung sesuai NIP | 72 |
| Siap diverifikasi, mapping masih kosong | 1 |
| NIP ganda pada dokter aktif | 4 |
| NIP tidak ditemukan pada dokter aktif SIMRS | 38 |
| NIP kosong/tidak valid | 17 |
| Total | 132 |

Jumlah merupakan snapshot saat pemeriksaan dan dapat berubah mengikuti data pegawai.

## Pengujian

| Pemeriksaan | Hasil |
|---|---|
| Model, konflik mapping, transaksi, rollback, keunikan dan pembacaan ulang | 1.505 assertion lulus pada PHP 7.4.25 |
| Admin, MFA, CSRF, filter dan visibilitas menu | 62 assertion lulus pada PHP 7.4.25 |
| UI, masking, pagination, pengiriman satu kali dan timeout | 21 tes Node lulus |
| Query model pada database aktual | Berhasil; siap dipakai, SELECT/SHOW saja |
| Browser Chrome dengan template PHP aktual dan data contoh | Desktop 1440px dan ponsel 390px lulus, tanpa exception JS |
| Endpoint tanpa sesi admin | HTTP 401 |
| GET pada endpoint verifikasi | HTTP 405 |
| Perubahan dashboard | Hanya penambahan satu kartu admin |

Total **1.567 assertion PHP** dan **21 tes frontend** untuk fitur baru ini lulus. Pengujian transaksi memakai database tiruan. Browser memakai dokter contoh dan memalsukan semua permintaan fetch fitur. Belum menekan tombol verifikasi untuk mengubah mapping dokter asli.

Semua runner PHP/view sementara sudah dihapus dan browser uji ditutup. Profil browser uji yang sudah ada dari tahap sebelumnya dipakai kembali; akses HTTP ke folder profil tersebut tetap ditolak. Keterangan profil lama ada pada laporan implementasi QR sebelumnya.

Pratinjau dengan data contoh: [desktop](tests/simrs_access/frontend/account_verification-desktop.png), [ponsel](tests/simrs_access/frontend/account_verification-mobile.png).

## Daftar file

Seluruh perubahan fitur ini berada di **\\192.168.1.5\htdocs\absen_qr_dev**.

| Status | Path lengkap | Fungsi |
|---|---|---|
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\admin\Simrs_account_verification.php` | Halaman/data admin, autentikasi, CSRF dan tombol verifikasi. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_account_verification_model.php` | Pencocokan NIP dokter aktif dan pengisian mapping dalam transaksi. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\views\admin\simrs_account_verification.php` | Tampilan mengikuti Master Data, pencarian, status, pagination dan konfirmasi satu dokter. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\application\views\admin\dashboard.php` | Satu kartu baru Verifikasi Akun SIMRS, hanya untuk admin. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\account_verification_model.test.php` | Fixture model dan transaksi tanpa database asli. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\account_verification_admin.test.php` | Fixture autentikasi, CSRF, filter dan visibilitas menu. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\account_verification.test.cjs` | Tes UI, POST, masking, pagination dan timeout. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\account_verification_browser_smoke.cjs` | Pemeriksaan Chrome CDP dengan tampilan PHP dan data sintetis; semua fetch fitur dimock. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\account_verification-desktop.png` | Pratinjau desktop dengan data contoh. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\account_verification-mobile.png` | Pratinjau ponsel dengan data contoh. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\SIMRS_ACCOUNT_VERIFICATION_IMPLEMENTATION.md` | Laporan ini. |

Tidak ada perubahan di `\\192.168.1.2\htdocs\nsimrs_dev` untuk fitur verifikasi ini. Tiga file inti presensi lama diverifikasi kembali dengan SHA-256 yang sama seperti sebelum pekerjaan dimulai:

| File | SHA-256 |
|---|---|
| client_web/js/scan.js | fb4ec8af638b1dc56a3fe0ca16fe42c2a788f06ea04de00de4e954c59a287a2f |
| application/controllers/api/Attendance.php | 4f8330e5cbcac8523d447e78920265c5fffe17769f2e14e282314ff3a5eb6263 |
| application/models/Attendance_model.php | d00727a853ba657d6e909178aab821d9ed850b20dec94fe4b9b4afb678a061ef |

## Uji penggunaan

1. Refresh dashboard admin ARSITA dev, lalu buka Verifikasi Akun SIMRS.
2. Cari dokter yang berstatus Siap diverifikasi.
3. Tekan Verifikasi akun, periksa dokter yang dipilih, kemudian Verifikasi sekarang.
4. Pastikan status menjadi Sudah terhubung dan PEGAWAI_ID_SIMRS berisi ID m_pegawai yang sesuai.
5. Periksa kasus NIP kosong/tidak ditemukan/ganda: tampilkan Hubungi IT dan mapping tidak berubah.
6. Login QR SIMRS berikutnya akan menggunakan mapping tersebut melalui alur yang sudah terpasang.

Langkah verifikasi yang berhasil akan memperbarui satu mapping pegawai asli. Tidak perlu menjalankan SQL tambahan.
