# Perbaikan halaman verifikasi dan akses SIMRS tanpa HP

Pembaruan 23 Oktober 2026: penyebab salah kedaluwarsa karena selisih waktu server dan perombakan halaman admin dijelaskan di [SIMRS_SDM_APPROVAL_CLOCK_FIX.md](SIMRS_SDM_APPROVAL_CLOCK_FIX.md). Catatan berikut menggambarkan tahap perbaikan polling sebelumnya.

Tanggal: 22 Oktober 2026, Asia/Jakarta.

Halaman verifikasi dokter setelah login username/password di SIMRS dev sekarang menggunakan tampilan ARSITA: warna cokelat dan krem, kartu identitas dokter/modul, QR ringkas, panduan singkat, ikon Font Awesome, formulir akses tanpa HP, serta halaman tunggu persetujuan Admin SDM. Halaman masuk menggunakan QR di kartu login utama tetap memakai implementasi sebelumnya.

## Temuan dan perbaikan

Pembacaan database dengan SELECT saja menemukan dua pengajuan terakhir sudah disetujui tetapi belum dikonsumsi dan belum masuk tahap finalisasi login. Keduanya disetujui saat masih tersisa lebih dari sembilan menit pada batas pengajuan. Artinya persetujuan memang tercatat; tidak ada bukti bahwa login sudah diselesaikan pada dua pengajuan tersebut.

Kode browser sebelumnya tidak memiliki handler XHR onabort. Permintaan poll yang dibatalkan dapat meninggalkan flag polling aktif selamanya sehingga pemeriksaan selanjutnya berhenti. Jalur kegagalan ini berhasil direproduksi dengan request sintetis. Tidak tersedia rekaman kejadian browser lama untuk memastikan penyebab persis kedua pengajuan historis tersebut.

Perbaikan browser:

- Semua permintaan pemeriksaan, pembaruan QR dan pengajuan menggunakan satu penguncian agar tidak saling menimpa.
- Handler abort, timeout dan kegagalan jaringan melepas penguncian. Watchdog 16 detik menangani kegagalan yang tidak menghasilkan event timeout bawaan.
- Callback yang datang dua kali atau respons terlambat diabaikan setelah permintaan selesai.
- Kesalahan JSON atau penggambaran canvas tidak mematikan pemeriksaan status berikutnya.
- Pemeriksaan persetujuan berjalan otomatis setiap 1,8 detik. Tombol **Cek status sekarang** tersedia saat menunggu SDM.
- Browser memeriksa kembali saat koneksi kembali atau tab kembali terlihat.
- Navigasi ke index.php terjadi satu kali setelah respons sukses menyatakan login approved dan memberi tujuan index.php.
- Respons error, penolakan atau kedaluwarsa tidak dianggap sebagai persetujuan.
- Batas waktu pengajuan dan masa akses manual mengikuti validasi server yang sudah ada.

Pengajuan lama yang sudah kedaluwarsa tidak diaktifkan ulang. Untuk mencoba perbaikan, refresh halaman SIMRS dev, mulai login baru, lalu buat pengajuan tanpa HP yang baru.

## Lingkup dan file aplikasi

| Path lengkap | Perubahan |
| --- | --- |
| `\\\\192.168.1.2\\htdocs\\nsimrs_dev\\shared\\arsita_qr_view.php` | Tampilan verifikasi baru, atribut konfigurasi aman, pemuatan aset dengan versi cache. Kompatibel PHP 5.3.5. |
| `\\\\192.168.1.2\\htdocs\\nsimrs_dev\\shared\\arsita_qr_view.css` | Baru: gaya ARSITA untuk desktop dan ponsel, QR, formulir dan status persetujuan. |
| `\\\\192.168.1.2\\htdocs\\nsimrs_dev\\shared\\arsita_qr_view.js` | Baru: pemeriksaan status, transport XHR yang pulih dari kegagalan, pengajuan, canvas dan navigasi sesudah login. |

Tidak ada perubahan tabel, data pegawai, mapping, atau keputusan SDM nyata. Helper autentikasi arsita_qr.php dan arsita_sso.php tetap sama berdasarkan SHA-256. Tidak ada perubahan kode aplikasi ARSITA untuk tahap ini. Alur presensi biasa tetap sama; scan.js dan Attendance_model.php cocok dengan baseline.

## Verifikasi

- **22 tes regresi baru lulus**: abort, watchdog, timeout, koneksi, JSON/HTTP, callback duplikat, penguncian, pengajuan, penolakan/kedaluwarsa dan navigasi satu kali.
- Run bersama suite kartu login dokter dan scan SSO: **53 tes frontend lulus**.
- Di server SIMRS **PHP 5.3.5**: 54 checks manual, 67 checks SSO, 64 checks password, 31 checks login dan 9 checks render view lulus.
- Di server ARSITA **PHP 7.4.25**: 76 assertion keputusan manual admin lulus.
- Chrome desktop **1440×1000** dan ponsel **390×844**: view dirender oleh PHP 5.3.5, menggunakan aset aktual, QR padat, pengajuan manual, putusnya request poll dan pemulihan otomatis sampai navigasi disetujui lulus. Tidak ada exception JavaScript atau overflow horizontal.
- Pengujian browser menggunakan XHR sintetis dan tujuan navigasi tiruan. Tidak membuat login atau persetujuan dokter asli.
- HTTP: JS/CSS baru 200 dan cocok dengan file workspace; view PHP tanpa konteks ditolak 403; halaman login utama 200 tanpa fatal/parse error.
- Runner HTTP dan renderer sementara sudah dihapus.

## File pendukung

Seluruh file di bawah berada di `\\\\192.168.1.5\\htdocs\\absen_qr_dev\\`:

- `tests\\simrs_access\\frontend\\arsita_qr_view.test.cjs`
- `tests\\simrs_access\\verification_view.test.php`
- `tests\\simrs_access\\frontend\\verification_view_browser_smoke.cjs`
- `tests\\simrs_access\\frontend\\verification-qr-desktop.png`
- `tests\\simrs_access\\frontend\\verification-qr-mobile.png`
- `tests\\simrs_access\\frontend\\verification-manual-form-desktop.png`
- `tests\\simrs_access\\frontend\\verification-manual-wait-desktop.png`
- `tests\\simrs_access\\frontend\\verification-manual-wait-mobile.png`
- `tests\\simrs_access\\frontend\\verification-manual-approved-mobile.png`
- `SIMRS_MANUAL_LOGIN_UI_FIX.md` (laporan ini).

Screenshot memakai identitas dan QR pengujian; QR tidak memberi akses SIMRS.
