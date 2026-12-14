# Perbaikan persetujuan SDM, waktu SIMRS dan tampilan admin

Tanggal laporan: 23 Oktober 2026, Asia/Jakarta.

## Masalah dan penyebab

Dokter sudah disetujui SDM tetapi SIMRS langsung menampilkan “Persetujuan akses sudah kedaluwarsa”. Perbaikan polling browser pada tahap sebelumnya belum menyelesaikan penyebab ini.

Pemeriksaan waktu PHP dengan probe baca-saja menemukan server ARSITA sekitar 3–4 detik lebih maju daripada server SIMRS. Waktu database mengikuti selisih tersebut. Kode lama membandingkan waktu keputusan SDM dengan waktu SIMRS secara ketat; keputusan yang baru dibuat terlihat beberapa detik di masa depan dan langsung dianggap kedaluwarsa.

Pengajuan terakhir yang diperiksa masih mempunyai sisa waktu permintaan dan masa akses, sudah berstatus approved, tetapi belum dikonsumsi. Ini sesuai dengan kegagalan sebelum konsumsi persetujuan. Tidak ada keputusan atau data dokter yang diubah selama pemeriksaan.

## Perbaikan

- Helper waktu persetujuan manual menerima selisih maju maksimal **15 detik**, sesuai batas toleransi waktu QR yang sudah digunakan.
- Pemeriksaan yang sama diterapkan saat mengambil persetujuan, membuat grant manual, dan memeriksa sesi manual.
- Deadline permintaan, deadline akses, batas satu jam, identitas dokter, mapping dan persetujuan pindah PC tetap diperiksa. Tidak memperpanjang nilai deadline di database.
- Selisih waktu di atas 15 detik ditolak dengan pesan sinkronisasi waktu, bukan salah menyatakan izin baru sudah habis.
- Tidak membuat atau mengubah tabel. Pengajuan lama yang sudah benar-benar habis tetap tidak dapat digunakan kembali.

## Tampilan admin

Halaman **Persetujuan Akses SIMRS** sekarang menampilkan ringkasan menunggu/disetujui/digunakan, kartu dokter berikon, detail modul/unit/ruang, dialog pemeriksaan identitas, catatan SDM, dan riwayat yang dapat dicari atau difilter. Jika hanya ada satu permintaan, kartu mengisi lebar panel pada desktop.

Riwayat membedakan persetujuan yang masih bisa dipakai dan permintaan disetujui yang batas pengajuannya sudah lewat. Ringkasan riwayat hanya menghitung daftar yang sedang dimuat, bukan mengklaim total seluruh data.

Halaman **Verifikasi Akun SIMRS** dan dialog **Atur login** mendapat ikon, tombol, status, header ringkas dan tampilan kartu pada ponsel. Nilai pengaturan, pencocokan NIP, mapping, dan payload penyimpanan tetap sama.

Font Awesome 6.5.2 disimpan di server ARSITA agar kedua halaman tidak bergantung pada CDN. Lisensi disertakan bersama aset.

## File aplikasi

| Path lengkap | Perubahan |
| --- | --- |
| `\\\\192.168.1.2\\htdocs\\nsimrs_dev\\shared\\arsita_qr.php` | Toleransi selisih waktu manual maksimal 15 detik pada tiga pemeriksaan. |
| `\\\\192.168.1.5\\htdocs\\absen_qr_dev\\application\\views\\admin\\simrs_access.php` | Tampilan dan ikon persetujuan, ringkasan, dialog, pencarian/filter riwayat. |
| `\\\\192.168.1.5\\htdocs\\absen_qr_dev\\application\\views\\admin\\simrs_account_verification.php` | Tampilan, ikon dan dialog pengaturan login. |
| `\\\\192.168.1.5\\htdocs\\absen_qr_dev\\client_web\\css\\simrs_admin_access.css` | Gaya halaman persetujuan desktop dan ponsel. |
| `\\\\192.168.1.5\\htdocs\\absen_qr_dev\\assets\\vendor\\fontawesome-6.5.2\\css\\all.min.css` | CSS Font Awesome lokal. |
| `\\\\192.168.1.5\\htdocs\\absen_qr_dev\\assets\\vendor\\fontawesome-6.5.2\\webfonts\\fa-solid-900.woff2` | Ikon solid lokal. |
| `\\\\192.168.1.5\\htdocs\\absen_qr_dev\\assets\\vendor\\fontawesome-6.5.2\\webfonts\\fa-regular-400.woff2` | Ikon regular lokal. |
| `\\\\192.168.1.5\\htdocs\\absen_qr_dev\\assets\\vendor\\fontawesome-6.5.2\\webfonts\\fa-brands-400.woff2` | Font brands dalam paket lokal. |
| `\\\\192.168.1.5\\htdocs\\absen_qr_dev\\assets\\vendor\\fontawesome-6.5.2\\LICENSE.txt` | Lisensi aset. |

Helper arsita_sso.php, kode presensi biasa, koneksi database dan konfigurasi waktu sistem operasi tidak diubah.

## Verifikasi

- PHP SIMRS **5.3.5**: **69 pemeriksaan manual** dan **74 pemeriksaan SSO** lulus. Termasuk keputusan maju +1/+3/+15 detik diterima; +16 ditolak; permintaan/akses yang sungguh kedaluwarsa tetap ditolak; deadline grant dan registry tidak diperpanjang.
- PHP ARSITA **7.4.25**: **76 assertion admin manual** lulus, termasuk otorisasi, MFA, CSRF, identitas, keputusan dan batas HTML.
- **75 tes frontend lulus**: 20 persetujuan admin, 33 verifikasi/pengaturan akun dan 22 pemeriksaan QR/manual browser.
- Chrome **1440×1080 / 1440×1000** dan **390×844** menggunakan view PHP aktual serta data sintetis. Font lokal berhasil dimuat; ikon benar-benar terlihat; dialog, pencarian riwayat dan payload keputusan/pengaturan lulus; tidak ada exception JavaScript atau overflow horizontal.
- Semua POST dalam pengujian browser dipalsukan. Tidak melakukan persetujuan SDM, perubahan mapping/kebijakan, atau login dokter asli.
- Probe waktu, renderer dan runner PHP sementara sudah dihapus.

## File pengujian dan artefak

Seluruh path berikut relatif terhadap `\\\\192.168.1.5\\htdocs\\absen_qr_dev\\`:

- `tests\\simrs_access\\manual_simrs.test.php`
- `tests\\simrs_access\\doctor_sso_simrs.test.php`
- `tests\\simrs_access\\frontend\\manual_admin_ui.test.cjs`
- `tests\\simrs_access\\frontend\\manual_admin_browser_smoke.cjs`
- `tests\\simrs_access\\frontend\\account_verification_browser_smoke.cjs`
- `tests\\simrs_access\\frontend\\manual-admin-desktop.png`
- `tests\\simrs_access\\frontend\\manual-admin-mobile.png`
- `tests\\simrs_access\\frontend\\manual-admin-dialog-desktop.png`
- `tests\\simrs_access\\frontend\\manual-admin-dialog-mobile.png`
- `tests\\simrs_access\\frontend\\account_verification-desktop.png`
- `tests\\simrs_access\\frontend\\account_verification-mobile.png`
- `tests\\simrs_access\\frontend\\account-verification-policy-desktop.png`
- `SIMRS_SDM_APPROVAL_CLOCK_FIX.md` (laporan ini).
- `SIMRS_MANUAL_LOGIN_UI_FIX.md` (ditambahkan penunjuk pembaruan).

Untuk mencoba dengan akun nyata, buka ulang SIMRS dev, mulai login baru, buat pengajuan tanpa HP baru, lalu setujui dari admin ARSITA dev. Pengajuan sebelum perbaikan yang sesinya sudah ditutup tidak dihidupkan ulang.
