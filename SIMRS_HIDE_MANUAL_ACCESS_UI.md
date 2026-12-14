# Sembunyikan akses SIMRS tanpa HP — 29 Oktober 2026

Perubahan hanya pada tampilan di `\\192.168.1.5\htdocs\absen_qr_dev` dan `\\192.168.1.2\htdocs\nsimrs_dev`. Tidak ada perubahan database, controller, model, API, aturan akun, atau proses login/logout/persetujuan.

## Bagian yang disembunyikan

- SIMRS: keterangan **Tidak membawa HP?**, bantuan Admin SDM, serta tombol **Ajukan akses tanpa HP** tidak dirender. QR, tombol perbarui QR, nama/modul, dan tiga langkah pemindaian tetap tampil.
- ARSITA: kartu **Persetujuan Akses SIMRS** pada dashboard admin dan role penyetuju disembunyikan, termasuk tautan persetujuan pada halaman verifikasi akun dan monitoring.
- ARSITA ponsel: panel bantuan/toleransi disembunyikan melalui wrapper permanen, sehingga pembaruan ringkasan oleh JavaScript tidak memunculkannya kembali. Pemindai QR dan riwayat akses tetap tampil.
- Halaman persetujuan lama jika dibuka melalui URL: daftar, tombol, dan dialog lama tersembunyi; halaman memberi petunjuk menggunakan QR ARSITA serta tautan kembali ke dashboard.
- Permintaan tambahan 29 Oktober: kartu **Monitoring Akses SIMRS** pada dashboard dan tautan monitoring di rekap dokter harian/bulanan juga disembunyikan. Monitoring adalah riwayat login/logout, modul, dan perangkat; fitur ini berbeda dari persetujuan SDM. Data, halaman langsung, dan endpoint monitoring dipertahankan.
- Permintaan tambahan 30 Oktober: rekap dokter harian/bulanan menyembunyikan kartu, legenda, ringkasan per dokter, kolom bantuan bulanan, progress, ordinal, tooltip, dan keterangan toleransi/pelanggaran. Detail sesi menyembunyikan keterangan persetujuan; login bantuan historis tetap ditampilkan sebagai **Login SIMRS** berwarna netral. Hadir, waktu, jumlah login, dan riwayat tidak dihapus atau dihitung ulang.

Ini perubahan UI saja. Endpoint pemrosesan manual, data historis, pengajuan yang sudah ada, serta pengaturan akses akun tetap dipertahankan. Perubahan ini tidak mematikan endpoint backend atau mengubah pengecualian akun yang sebelumnya memang diperbolehkan login tanpa QR.

## File yang diubah

Pada ARSITA:

- `application/views/admin/dashboard.php`
- `application/views/admin/simrs_access.php`
- `application/views/admin/simrs_account_verification.php`
- `application/views/admin/simrs_access_monitor.php`
- `application/views/admin/rekap_absensi_dokter.php`
- `assets/js/doctor_attendance.js` (tambahan 30 Oktober, presentasi saja)
- `assets/css/doctor_attendance.css` (tambahan 30 Oktober)
- `client_web/scan_simrs.html`

Pada SIMRS:

- `shared/arsita_qr_view.php`: flag tampilan `$qr_manual_entry_visible = false`.

DOM/handler lama dipertahankan agar proses lama tidak rusak dan tampilan dapat diaktifkan kembali. Untuk menampilkan kembali UI, ubah flag tampilan SIMRS dan lepaskan wrapper/atribut `hidden` serta `display:none!important` yang ditandai pada berkas tampilan ARSITA.

Rekap dokter memakai flag view `$show_assistance = false` yang diteruskan ke konfigurasi frontend. Untuk mengembalikan presentasi toleransi pada rekap saja, flag dapat diaktifkan kembali. Perubahan rekap ini tidak menyentuh model, controller, API, konfigurasi database, helper hitungan, ataupun pembuat Excel. Data/hasil Excel tetap mengikuti implementasi sebelumnya.

## Pemeriksaan

- 86 tes Node ARSITA terkait verifikasi akun, monitoring, dan scanner lulus; 74 tes UI QR SIMRS/persetujuan lulus.
- Template PHP 5.3 aktual diuji dengan QR sintetis di browser desktop/HP: tombol tanpa HP tidak ada, tiga petunjuk tetap ada, QR tergambar dan dapat diperbarui, tanpa overflow atau exception.
- Hasil render PHP 7.4 aktual untuk dashboard admin/penyetuju serta halaman persetujuan menunjukkan elemen manual tersembunyi. Panel ponsel memiliki wrapper tersembunyi terpisah dari elemen yang diperbarui JS.
- Hash sebelas file backend/config/JS alur utama sebelum dan sesudah cocok. Tidak ada transaksi dokter sungguhan, persetujuan nyata, atau penulisan database saat pengujian. Probe sementara sudah dihapus dan browser pengujian ditutup.
- Tambahan 30 Oktober: 31 tes frontend rekap lulus. Template PHP aktual diuji dengan data QR, bantuan toleransi, bantuan pelanggaran, dan password sintetis: harian/bulanan, detail, refresh, dan HP/desktop tidak menampilkan istilah bantuan/toleransi/pelanggaran, tetapi jumlah baris, login, serta riwayat tetap sama. Tidak ada exception JavaScript atau permintaan tulis sungguhan. Hash enam file backend/config/Excel sebelum-sesudah identik; probe sementara dihapus dan browser ditutup.
