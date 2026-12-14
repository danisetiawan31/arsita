# Login dokter SIMRS melalui QR ARSITA

> Pembaruan 22 Oktober 2026: `ST_AKSES_SIMRS=1` sekarang mengizinkan login username/password langsung tanpa QR/GPS. Dua tabel registry sesi sudah tersedia. Kondisi di bawah adalah catatan tahap sebelumnya; ikuti [laporan pengaturan login terbaru](SIMRS_LOGIN_POLICY_IMPLEMENTATION.md).

Tanggal: 21 Oktober 2026. Kode selesai dipasang pada dua direktori dev yang diizinkan. SQL belum dijalankan oleh agen. Laporan ini menjelaskan alur terbaru dan melengkapi dua laporan tahap sebelumnya.

## Status database

Pemeriksaan baca-saja pada server 192.168.1.8 memastikan:

- q_nonces_simrs, simrs_access_logs dan simrs_access_manual_requests sudah tersedia, menggunakan InnoDB.
- simrs_login_requests dan simrs_active_sessions **belum tersedia**.
- attendance_locations.id=10 adalah rs sitanala, latitude -6.16404223, longitude 106.63626194, radius 293 meter, st_aktif_simrs=1, is_active=NULL.

Jalankan manual isi [database/simrs_doctor_login.sql](database/simrs_doctor_login.sql) di server **192.168.1.8, db_absen_qr**. File membuat dua tabel baru, tanpa ALTER atau UPDATE tabel/data yang sudah ada. Tidak ada perubahan tabel di server 192.168.1.2. Konfigurasi koneksi database yang Anda siapkan tetap dipakai.

Sebelum dua tabel baru tersedia, tombol Login sebagai Dokter menampilkan pemberitahuan layanan belum siap. Jalur QR setelah username/password serta bantuan manual sebelumnya tetap tersedia. Setelah tabel siap, login dokter baru wajib masuk registry sesi. Dokter yang masih memiliki sesi lama tanpa registry akan diminta login ulang.

## Alur penggunaan

1. Buka SIMRS dev dan klik **Login sebagai Dokter** di atas Masuk. Input username/password berubah menjadi QR dalam kartu dan tab yang sama.
2. QR berubah setiap maksimal 23 detik. Proses login dibatasi maksimal 10 menit. QR hanya menunjuk permintaan browser, tanpa identitas dokter.
3. Di ARSITA dev, buka **Akun → Akses SIMRS**, lalu scan.
4. Server memetakan PEGAWAI_ID_SIMRS dari akun ARSITA yang sudah login. Mapping harus unik, aktif, dan dokter. Mapping yang belum terhubung mendapat pemberitahuan menghubungi IT; tidak dicocokkan otomatis dengan NIP/nama.
5. ST_AKSES_SIMRS=1 melewati GPS saja. Selain itu, posisi harus berada dalam radius lokasi SIMRS id=10. Aturan lokasi sebelumnya dipertahankan, termasuk pemeriksaan posisi segar saat scan dan sebelum persetujuan.
6. ARSITA menampilkan akun SIMRS milik dokter tersebut, dikelompokkan menurut modul, disertai unit/poli/ruang. Dokter memilih akun lalu menekan **Masuk di PC ini**.
7. Dua akun dengan modul/poli sama tetap dipertahankan sebagai USER_ID yang berbeda. Unit/ruang 0 atau kosong diperbolehkan; nama kosong tidak menghilangkan akun.
8. Bila dokter masih aktif di PC lain, tampilkan konteks sesi lama dan minta konfirmasi. Batal menutup permintaan baru dan mempertahankan PC lama.
9. Persetujuan yang diterima SIMRS diperiksa ulang terhadap akun, mapping, lokasi dan versi sesi lama. SIMRS memulihkan hak akses akun asli, mencatat t_simrs_login dan mengaktifkan registry.
10. PC lama kehilangan izin pada permintaan berikutnya; heartbeat setiap 15 detik mengembalikannya ke login. Jika ada sesi lain yang muncul setelah konfirmasi, ARSITA harus meminta konfirmasi baru.

Tipe dokter mengikuti konfigurasi SIMRS yang sudah dipakai: 1, 2, 3, 18, 19. Login staf lain mengikuti mekanisme akun yang sudah ada.

~~~mermaid
flowchart TD
    A[SIMRS: Login sebagai Dokter] --> B[QR berganti di kartu login]
    B --> C[ARSITA: Akses SIMRS lalu scan]
    C --> D{Mapping dokter valid?}
    D -- Tidak --> E[Pemberitahuan hubungi IT]
    D -- Ya --> F{ST_AKSES_SIMRS = 1?}
    F -- Ya --> H[Daftar akun, modul dan poli dokter]
    F -- Tidak --> G{GPS dalam radius SIMRS?}
    G -- Tidak --> I[Pemberitahuan lokasi; akses belum diberikan]
    G -- Ya --> H
    H --> J[Pilih akun dan Masuk di PC ini]
    J --> K{Masih aktif di PC lain?}
    K -- Ya --> L{Setujui pemindahan sesi itu?}
    L -- Batal --> M[Permintaan baru dibatalkan; PC lama tetap aktif]
    L -- Ya --> N[SIMRS periksa ulang akun dan sesi]
    K -- Tidak --> N
    N --> O{Sesi berubah setelah konfirmasi?}
    O -- Ya --> L
    O -- Tidak --> P[Catat t_simrs_login dan aktifkan registry]
    P --> Q[Buka modul akun yang dipilih]
    P --> R[Tutup sesi PC lama bila disetujui]
    Q --> S[Logout, pindah PC atau batas waktu]
    S --> T[Catat akhir sesi di database 1.8]
~~~

## Penyimpanan dan riwayat

| Server/tabel | Isi dan waktu pencatatan |
|---|---|
| 1.8 db_absen_qr.q_nonces_simrs | Token QR khusus SIMRS; dikonsumsi satu kali saat claim scan. |
| 1.8 db_absen_qr.simrs_login_requests | Permintaan browser, dokter yang mengklaim, akun pilihan, lokasi, status persetujuan/finalisasi dan relasi audit. |
| 1.8 db_absen_qr.simrs_access_logs | Persetujuan akses QR dan konteks modul/unit, sekali per permintaan. |
| 1.8 db_absen_qr.simrs_access_manual_requests | Permintaan bantuan tanpa HP dan keputusan admin. |
| 1.8 db_absen_qr.simrs_active_sessions | Riwayat sesi PC, login, heartbeat, logout, alasan berakhir dan relasi t_simrs_login. Baris lama tetap disimpan. |
| 1.2 db_simrs.t_simrs_login | Pencatatan login SIMRS dengan USER_ID/MODUL_ID/PEGAWAI_ID asli dan PK SIMRS_LOGIN_ID. Tabel tetap dipakai. |

Satu dokter mempunyai paling banyak satu slot aktif, meskipun memiliki beberapa akun/modul. Database menegakkan UNIQUE(pegawai_id_simrs, active_slot); sesi yang ditutup memakai active_slot=NULL. Secret browser hanya disimpan pada sesi PHP dan hash pada database, tidak dibawa QR atau respons ponsel. Hak akses/menu berasal dari akun SIMRS asli, bukan pilihan modul yang bebas dikirim browser.

Alasan berakhir pada 1.8:

- logout_manual: pengguna menekan Logout, untuk login QR maupun izin manual.
- pindah_pc: sesi digantikan setelah persetujuan eksplisit.
- kedaluwarsa: batas akses absolut berakhir.
- timeout: melewati batas tidak aktif.

Masa akses QR maksimal 3 jam; manual maksimal 60 menit sejak keputusan admin. Menutup browser tidak menghasilkan logout seketika. Kedaluwarsa/timeout dicatat saat registry diperiksa kembali; tidak ada cron baru yang dipasang. Waktu logout yang dicatat adalah waktu pemeriksaan/penutupan sesi.

Di ARSITA, riwayat awalnya hanya satu tombol **Riwayat**. Setelah dibuka, pengguna dapat menelusuri semua halaman riwayatnya sendiri, termasuk modul/unit dan metadata logout. Riwayat mencatat konteks login; belum mencatat setiap klik/halaman di dalam modul SIMRS.

## Dokter tanpa HP

Jalur bantuan tetap tersedia melalui **Login Akun**: username/password SIMRS → QR dokter → Tidak membawa HP → isi alasan → persetujuan admin ARSITA dengan MFA.

Admin memverifikasi identitas langsung dan mengisi catatan. Jika dokter aktif di PC lain, ada konfirmasi terpisah untuk memindahkan sesi tersebut. Request baru dan persetujuan ditautkan dalam transaksi yang sama. Jika sesi berubah setelah keputusan, bantuan tersebut tidak otomatis mengeluarkan sesi baru; dokter perlu mengajukan ulang. Tidak dibuat koordinat atau scan palsu, dan tidak ada perubahan pada ST_AKSES_SIMRS.

## Batas transaksi dua server

t_simrs_login dan registry berada di dua server sehingga tidak memakai satu transaksi database. ID audit primer disimpan sebelum aktivasi registry; konfirmasi ulang setelah konflik menggunakan ID tersebut tanpa INSERT t_simrs_login kedua. Sesi/menu penuh baru diberikan setelah registry berhasil.

Jika proses berhenti saat finalisasi sebelum ID audit tersimpan, permintaan tidak dilanjutkan otomatis dan dokter perlu memulai lagi. Catatan audit primer dapat sudah ada meskipun aktivasi belum selesai; status request dan active_session_id memperlihatkan perbedaannya. Kegagalan tersebut tidak otomatis menutup sesi PC lama.

## Validasi yang selesai

| Pemeriksaan | Hasil |
|---|---|
| Backend QR lama | 148 assertion, PHP ARSITA 7.4.25 |
| Persetujuan admin | 76 assertion, PHP ARSITA 7.4.25 |
| API QR dokter baru | 57 assertion, PHP ARSITA 7.4.25 |
| Pagination riwayat | 167 assertion, PHP ARSITA 7.4.25 |
| Finalisasi dan registry SIMRS | 66 assertion, PHP SIMRS 5.3.5 |
| Login SIMRS sebelumnya | 31 assertion, PHP SIMRS 5.3.5 |
| Bantuan manual SIMRS | 54 assertion, PHP SIMRS 5.3.5 |
| Seluruh tes frontend Node | 53 tes lulus |
| Parse PHP baru/diubah | 7 file SIMRS dan 8 file ARSITA lulus pada runtime masing-masing |
| Tanda tangan QR anonim lintas runtime | PHP 5.3 → 7.4 valid; tujuan QR lama ditolak; payload hanya 7 field |
| Browser Chrome aktual | Pergantian di kartu sama, canvas 210px, claimed, konfirmasi PC dan kembali Login Akun lulus; tanpa exception JS |
| Halaman login dan scanner | HTTP 200; login tanpa warning/fatal error |
| API tanpa autentikasi / metode salah | HTTP 401 / 405 |
| Skema SQL | 40 kolom request dan 24 kolom registry cocok dengan implementasi |

Total 599 assertion PHP dan 53 tes Node lulus. Tes menggunakan akun/data/database tiruan. Pengujian browser memalsukan semua POST aplikasi, sehingga tidak membuat login, pengajuan, persetujuan atau sesi dokter asli. Kamera dan GPS fisik serta login/pindah PC nyata masih perlu diuji setelah SQL dijalankan.

## File perubahan

Label Baru/Diubah menunjukkan tahap QR tanpa password ini. Label Tahap sebelumnya mencatat file yang sudah ditambahkan/disesuaikan pada implementasi terdahulu dalam percakapan ini dan tetap relevan. Seluruh path berada di dua direktori dev yang diizinkan.

| Tahap | Path lengkap | Fungsi |
|---|---|---|
| Diubah | `\\192.168.1.2\htdocs\nsimrs_dev\index.php` | Guard sebelum dispatch, endpoint QR browser, heartbeat dan logout. |
| Diubah | `\\192.168.1.2\htdocs\nsimrs_dev\shared\login.php` | Pilihan Login sebagai Dokter di kartu yang sama; login akun tetap tersedia. |
| Diubah | `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr.php` | Finalisasi akun, penghubung QR/manual ke registry dan penggunaan audit ID. |
| Diubah | `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr_config.php` | Opsi waktu dan pengaktifan SSO. |
| Baru | `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_sso.php` | QR anonim, transaksi request/registry, konfirmasi pindah PC dan pemeriksaan sesi. |
| Baru | `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_sso_card.php` | Markup dan CSS QR dalam kartu login. |
| Baru | `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_sso_card.js` | Canvas QR, pembaruan, polling dan kembali ke login akun. |
| Tahap sebelumnya | `\\192.168.1.2\htdocs\nsimrs_dev\shared\arsita_qr_view.php` | Halaman QR setelah login akun dan formulir tidak membawa HP; tetap dipakai. |

| Tahap | Path lengkap | Fungsi |
|---|---|---|
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\api\Simrs_doctor_login.php` | API inspect, claim, accounts, authorize, status dan cancel. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_doctor_login_model.php` | Mapping, akun dokter, GPS dan persetujuan yang terikat sesi aktif. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\application\libraries\Simrs_doctor_login_token.php` | Verifikasi QR anonim dengan tujuan khusus login dokter. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\api\Simrs_access.php` | Pagination riwayat milik pengguna. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_access_model.php` | Gabungan riwayat QR/manual/registry, pagination dan metadata logout. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\application\controllers\admin\Simrs_access.php` | Konfirmasi pemindahan PC pada persetujuan manual. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\application\models\Simrs_manual_access_model.php` | Persetujuan manual dan request registry dalam transaksi yang sama. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\application\views\admin\simrs_access.php` | Checkbox terpisah untuk pemindahan sesi dokter dari PC lain. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\client_web\scan_simrs.html` | Pilihan akun, dialog perpindahan PC dan tombol Riwayat. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\client_web\js\scan_simrs.js` | Alur QR tanpa password, GPS, pilihan akun dan riwayat. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\client_web\css\scan_simrs.css` | Tampilan mengikuti warna dan komponen ARSITA. |
| Tahap sebelumnya | `\\192.168.1.5\htdocs\absen_qr_dev\application\libraries\Simrs_access_token.php` | Verifikasi QR lama setelah login akun. |
| Tahap sebelumnya | `\\192.168.1.5\htdocs\absen_qr_dev\application\config\simrs_access.php` | Kunci dan pengaturan integrasi yang sudah cocok dengan SIMRS. |
| Tahap sebelumnya | `\\192.168.1.5\htdocs\absen_qr_dev\application\views\admin\dashboard.php` | Menu Persetujuan Akses SIMRS. |
| Tahap sebelumnya | `\\192.168.1.5\htdocs\absen_qr_dev\client_web\js\account.js` | Menu Akun → Akses SIMRS. |
| Tahap sebelumnya | `\\192.168.1.5\htdocs\absen_qr_dev\client_web\scan.html` | Hanya versi cache account.js; scanner absensi biasa tetap. |

SQL, pengujian dan laporan:

| Tahap | Path lengkap | Fungsi |
|---|---|---|
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\database\simrs_doctor_login.sql` | Dua tabel SSO, dijalankan manual. |
| Tahap sebelumnya | `\\192.168.1.5\htdocs\absen_qr_dev\database\simrs_access_manual_requests.sql` | Referensi tabel manual yang sudah tersedia. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\doctor_sso_api.test.php` | 57 assertion API dokter. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\doctor_sso_simrs.test.php` | 66 assertion finalisasi/registry pada PHP 5.3. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\history_pagination.test.php` | 167 assertion pagination dan kepemilikan. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\simrs_login.test.php` | 31 assertion; fixture daftar ID kompatibel PHP lama. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\scan_simrs.test.cjs` | Regresi scanner dan riwayat. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\doctor_sso.test.cjs` | Pilihan akun, lokasi, persetujuan dan konfirmasi ulang. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\desktop_card.test.cjs` | 16 tes kartu QR desktop. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\desktop_browser_smoke.cjs` | Pemeriksaan Chrome CDP; semua POST aplikasi dimock. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\frontend\desktop-card-smoke.png` | Tangkapan layar dengan matriks uji, bukan QR login aktif. |
| Tahap sebelumnya | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\run.php` | 148 assertion regresi QR/backend. |
| Tahap sebelumnya | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\manual_admin.test.php` | 76 assertion keputusan admin. |
| Tahap sebelumnya | `\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\manual_simrs.test.php` | 54 assertion izin manual. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\SIMRS_ACCESS_IMPLEMENTATION.md` | Penunjuk ke laporan alur terbaru. |
| Diubah | `\\192.168.1.5\htdocs\absen_qr_dev\SIMRS_MANUAL_ACCESS_IMPLEMENTATION.md` | Status tabel manual dan penunjuk alur terbaru. |
| Baru | `\\192.168.1.5\htdocs\absen_qr_dev\SIMRS_DOCTOR_QR_IMPLEMENTATION.md` | Laporan ini, inventaris lengkap dan langkah uji. |

## Absensi biasa tetap

SHA-256 berikut sama persis dengan awal implementasi:

| File relatif pada ARSITA dev | SHA-256 |
|---|---|
| client_web/js/scan.js | fb4ec8af638b1dc56a3fe0ca16fe42c2a788f06ea04de00de4e954c59a287a2f |
| application/controllers/api/Attendance.php | 4f8330e5cbcac8523d447e78920265c5fffe17769f2e14e282314ff3a5eb6263 |
| application/models/Attendance_model.php | d00727a853ba657d6e909178aab821d9ed850b20dec94fe4b9b4afb678a061ef |

Tidak ada jalur fitur baru yang menulis attendance, q_nonces atau q_nonces2. Menu akses SIMRS dan presensi harian berjalan terpisah.

## Uji setelah SQL manual

1. Jalankan database/simrs_doctor_login.sql pada 192.168.1.8. Tidak perlu mengulang SQL tabel manual yang sudah ada.
2. Pastikan dokter sudah dipetakan PEGAWAI_ID_SIMRS secara unik dan memiliki akun SIMRS aktif.
3. Pada PC A, buka http://192.168.1.2/nsimrs_dev/index.php → Login sebagai Dokter.
4. Pada HP, buka https://rsup-drsitanala.net/absen_qr_dev/client_web/scan_simrs.html setelah login ARSITA dev.
5. Scan → pilih akun/modul/poli → Masuk di PC ini. Pastikan PC A masuk konteks akun yang dipilih dan kedua audit login tercatat.
6. Ulangi dari PC B. Batal harus mempertahankan PC A; Setujui harus memindahkan akses. PC A harus ditolak pada permintaan berikutnya atau kembali login melalui heartbeat.
7. Logout PC B. Pastikan registry menyimpan logout_at dan logout_reason=logout_manual, serta riwayat ARSITA menampilkannya.
8. Uji ST_AKSES_SIMRS=NULL di dalam/luar radius; ST_AKSES_SIMRS=1 tetap harus scan tetapi tidak meminta GPS.
9. Uji dokter belum dipetakan, akun SIMRS yang dinonaktifkan dan bantuan admin tanpa HP.
10. Periksa login staf biasa serta presensi masuk/pulang ARSITA.

Langkah ini membuat catatan login/scan asli ketika berhasil; belum dijalankan oleh agen.

## Sisa artefak browser uji

Browser Chrome sementara sudah ditutup. Pembersihan rekursif profil browser uji ditolak oleh pemeriksaan persetujuan otomatis dengan pesan **blocked by policy**, termasuk setelah path absolut dipastikan berada di workspace. Folder yang tersisa:

`\\192.168.1.5\htdocs\absen_qr_dev\tests\simrs_access\browser-profile-11382e63f8b44244ad60b96f7298b3e8`

Folder tersebut hanya dipakai pengujian tanpa login dokter. File .htaccess telah ditambahkan untuk menolak akses HTTP, dan HEAD pada berkas profil diverifikasi HTTP 403. Folder ini dapat dihapus manual. Semua runner PHP sementara untuk tes, sintaks dan interoperabilitas sudah dihapus.
