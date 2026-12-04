# SSS Part Request

Aplikasi Laravel monolit untuk permintaan spare part Sumber Sukma Sejahtera. Frontend memakai Blade, Alpine.js, Tailwind CSS, dan Vite. Backend menyediakan form publik, dashboard admin, penyimpanan foto privat, snapshot revisi, email Gmail, dan Excel di Google Drive.

## Status project

- Kompatibilitas dependency dikunci pada PHP **8.1.5**; tes dijalankan pada runtime tersebut.
- Konfigurasi `.env` aktif memakai MySQL dan migrasi sudah dijalankan. Browser QA tetap memakai SQLite terisolasi agar data uji tidak masuk ke database MySQL.
- Email dan Drive memerlukan konfigurasi Google Cloud dan otorisasi kedua pemilik akun. Tidak ada email nyata yang dikirim saat setup/demo.
- PHP 8.1 dan Laravel 10 telah melewati masa dukungan keamanan. Pertimbangkan upgrade sebelum membuka aplikasi untuk publik jangka panjang.
- Audit Composer masih melaporkan advisory pada Laravel 10 (termasuk CRLF pada aturan email, debug page, signed URL, dan concurrency). Aplikasi menolak CR/LF pada email login serta nama customer untuk header subjek; pengiriman memakai alamat tetap, tidak memakai signed URL atau concurrency process. Ini tidak menghapus advisory framework. Gunakan `APP_DEBUG=false` pada produksi dan tinjau audit sebelum deployment; pembaruan framework/runtime tetap diperlukan untuk dukungan keamanan penuh. Tidak ada advisory yang disembunyikan melalui ignore list.

## Instalasi

Persyaratan: PHP 8.1.5 beserta PDO MySQL/SQLite, GD, Fileinfo, cURL, OpenSSL, Mbstring, DOM, XML, Zip; Composer 2; Node.js 20; MySQL 8. Chromium berjalan melalui Playwright untuk menghasilkan screenshot.

```sh
composer install
cp .env.example .env
php artisan key:generate
npm ci
npm run build
PLAYWRIGHT_BROWSERS_PATH=.playwright npx playwright install chromium
```

Di Windows PowerShell, gunakan `$env:PLAYWRIGHT_BROWSERS_PATH = "$PWD\.playwright"` sebelum `npx playwright install chromium`. Di Linux VPS, jalankan `npx playwright install-deps chromium` untuk library sistem. Chromium dan direktori `.playwright` harus dapat dibaca oleh akun worker, tanpa menjalankan worker sebagai root.

Konfigurasi database pada `.env`:

```dotenv
APP_URL=https://parts.domain-anda.com
APP_ENV=production
APP_DEBUG=false
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sss_parts
DB_USERNAME=sss
DB_PASSWORD=isi_password_database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
```

Jika memakai Docker Compose, isi juga `MYSQL_ROOT_PASSWORD` dengan password berbeda, kemudian jalankan `docker compose up -d mysql`. Kredensial ini hanya contoh konfigurasi; ganti dengan password milik deployment.

```sh
php artisan migrate --force
php artisan sss:admin admin@perusahaan.com
php artisan serve --host=127.0.0.1 --port=8000
```

Perintah `sss:admin` meminta nama dan password secara interaktif; tidak ada akun atau password bawaan untuk produksi. Semua akun yang dibuat melalui perintah ini adalah admin.

Untuk preview lokal yang sudah disiapkan di workspace ini, buka `http://127.0.0.1:8000`. Kredensial lokal berada di `storage/app/private/local-admin.txt`. Runtime PHP 8.1.5 terpisah tersedia di `.runtime/php815/php.exe`; folder `.runtime` tidak menjadi bagian source project.

Perintah opsional `php artisan sss:demo` hanya tersedia pada `APP_ENV=local`. Perintah ini membuat admin lokal dan satu pengajuan contoh berlabel Demo, termasuk ilustrasi part, Excel, screenshot, dan email `.eml`. Demo tidak mengirim email/Drive. Jangan gunakan database demo sebagai database produksi.

## Koneksi Gmail dan Google Drive

Pengiriman dapat memakai SMTP dengan `SSS_MAIL_TRANSPORT=smtp` (konfigurasi `.env` saat ini). Gunakan `MAIL_HOST=smtp.gmail.com`, port `587`, enkripsi `tls`, username akun pengirim, serta **App Password Gmail** pada `MAIL_PASSWORD`. Penerima diatur dalam konstanta array `App\Constants\MailRecipients::TO` pada `app/Constants/MailRecipients.php` dan tidak membutuhkan password. Tambahkan setiap alamat sebagai elemen array. Akun OAuth Drive tetap terpisah pada `sss.drive_email` dan tidak berubah saat daftar penerima ditambah. Konfigurasi SMTP belum berarti autentikasi berhasil; tidak ada email uji yang dikirim otomatis. Jangan menyimpan password aktual di `.env.example` atau Git. Langkah OAuth pengirim di bawah hanya diperlukan jika `SSS_MAIL_TRANSPORT=google`; OAuth Drive tetap diperlukan pada kedua mode.

1. Buat satu project Google Cloud, aktifkan **Gmail API** dan **Google Drive API**.
2. Konfigurasi OAuth consent screen untuk penggunaan produksi, termasuk persyaratan verifikasi Google yang berlaku. Refresh token aplikasi External dalam mode Testing dapat kedaluwarsa setelah tujuh hari.
3. Buat OAuth Client tipe **Web application**. Authorized redirect URI harus persis `https://parts.domain-anda.com/admin/google/callback`. Untuk lokal, tambahkan `http://127.0.0.1:8000/admin/google/callback`.
4. Isi `GOOGLE_CLIENT_ID` dan `GOOGLE_CLIENT_SECRET` pada `.env`, lalu bersihkan cache konfigurasi atau jalankan ulang `php artisan config:cache`.
5. Login admin dan pilih **Hubungkan** pada Pengirim email, kemudian otorisasi akun **lemocranesystem@gmail.com**. Scope: `openid email gmail.send`.
6. Hubungkan Arsip Excel memakai akun **servicecrane.sss@gmail.com**. Scope: `openid email drive.file`.

Callback memvalidasi state, email terverifikasi, dan kecocokan alamat akun. Refresh token disimpan terenkripsi dalam database menggunakan `APP_KEY`. Jangan mengganti APP_KEY tanpa migrasi rahasia atau otorisasi ulang. Token dan password tidak boleh disimpan dalam Git.

Worker membuat folder **Penawaran** pada Drive penerima saat upload pertama dan menyimpan folder ID. File `.xlsx` dibuat per pengajuan dan tetap privat di Drive pemilik akun. Revisi memperbarui file ID yang sama. Folder bernama sama yang sudah ada secara manual tidak diambil otomatis karena aplikasi memakai scope terbatas `drive.file`.

## Alur pengajuan

- Customer mengisi header, 1–20 part, qty bilangan bulat positif, satu foto wajib dan foto kedua opsional per part.
- JPEG/PNG/WebP, maksimal 4 MB/foto dan 10 MB total. Resolusi maksimal 24 megapixel, panjang sisi maksimal 6000 px. Preview menjelaskan batasan ukuran; validasi server adalah sumber kebenaran.
- Foto asli disimpan persis seperti yang diunggah. Thumbnail terpisah dibatasi 50 KB/foto untuk anggaran email.
- Database dan job antrean disimpan dalam satu transaksi menggunakan database queue pada koneksi database yang sama. Jangan mengalihkan koneksi queue database tanpa meninjau jaminan transaksi ini.
- Nomor `001/SSS-SRV/XII/2026` mengikuti waktu submit Asia/Jakarta, direset per bulan, dan dilindungi lock serta unique constraint. Tanggal kebutuhan customer tidak mengubah nomor.
- Halaman berhasil hanya dapat dilihat dari sesi browser pengirim. Foto dan dokumen hanya dapat diakses admin.
- Worker membuat Excel dengan gambar tertanam dan screenshot ringkasan per empat unit; email HTML berisi tabel, thumbnail, screenshot inline, serta lampiran foto asli. MIME email diperiksa terhadap batas aman 24 MB sebelum dikirim. Screenshot keseluruhan maksimal 3 MB.
- Setelah Gmail menerima email, worker mengunggah Excel ke Drive. Status Gmail diterima server tidak menjamin email masuk inbox.
- Nama file: `001-SSS-SRV-XII-2026 - Nama Customer.xlsx`; nomor dalam dokumen tetap menggunakan slash.

## Queue, kegagalan, dan revisi

```sh
php artisan queue:work database --sleep=3 --tries=5 --timeout=600
```

`retry_after` database queue adalah 720 detik, lebih lama dari timeout worker. Pemrosesan pengajuan yang sama menggunakan lock; setiap revisi menunggu revisi sebelumnya selesai sampai Drive. Jadi revisi lama tidak menimpa revisi baru. Gunakan cache bersama jika menjalankan beberapa host worker; konfigurasi awal ini untuk satu VPS.

Koreksi admin mempertahankan nomor referensi, membuat R01/R02, mencatat admin dan waktu, menyimpan snapshot immutable serta file sebelumnya, mengirim email revisi otomatis, lalu memperbarui Excel. Perubahan status Baru/Diproses/Selesai tidak membuat revisi dokumen. Koreksi bersamaan ditolak melalui pemeriksaan revision number.

Retry memakai jeda 30, 120, 300, dan 900 detik, maksimal lima percobaan per job. Error tersedia di detail admin. Drive memakai ID file yang dicadangkan sebelum upload, sehingga retry tidak menggandakan file. Folder ID dibuat satu kali oleh worker serial.

Jika pengiriman Gmail mengalami timeout atau hasil tidak pasti, **jangan langsung kirim ulang**. Admin harus memeriksa folder Sent akun pengirim, lalu memilih “Email sudah ada di Sent” atau “Belum terkirim, kirim ulang” pada dashboard. Sistem tidak dapat menjamin exactly-once untuk API email yang tidak menyediakan idempotency key.

Koneksi Google yang dicabut, kuota penuh, atau worker mati tidak menghapus pengajuan. Setelah penyebab diperbaiki, gunakan **Proses Ulang**. Worker tidak diaktifkan otomatis pada preview agar data contoh tidak terkirim.

Perintah utilitas:

```sh
php artisan sss:documents 1
php artisan sss:cleanup
php artisan sss:backup
```

`sss:documents` membuat dokumen dan `email.eml` untuk ID snapshot revisi, tanpa mengirim email. Preview email HTML tersedia melalui dashboard. `sss:cleanup` menghapus upload yatim lebih dari 24 jam sambil mempertahankan seluruh file yang direferensikan snapshot revisi.

## Deployment VPS

- Gunakan contoh `deploy/nginx.conf`, `deploy/php.ini`, dan `deploy/supervisor.conf`; sesuaikan domain, path project, binary PHP/Node, dan socket PHP-FPM.
- Document root wajib menunjuk folder `public`. Pasang HTTPS dan redirect HTTP ke HTTPS sebelum konfigurasi OAuth produksi.
- Pastikan `storage`, `bootstrap/cache`, dan `.playwright` dapat digunakan oleh `www-data`. Folder upload tidak memerlukan `storage:link`.
- Build frontend dapat dikerjakan di mesin build lalu salin `public/build`; Node/Chromium tetap dibutuhkan worker untuk screenshot.
- Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` domain HTTPS, dan database MySQL; jangan menyalin SQLite atau akun demo.
- Jalankan migrasi, `php artisan config:cache`, `php artisan view:cache`, dan restart worker pada setiap deployment.
- Tambahkan cron `* * * * * cd /var/www/sss && /usr/bin/php artisan schedule:run >> /dev/null 2>&1`.
- Scheduler membuat backup pukul 01:00 WIB dan membersihkan upload yatim pukul 03:00 WIB. Pantau `storage/logs/laravel.log`, worker log, failed jobs, dan status integrasi dashboard.

## Backup dan pemulihan

Backup berada di `storage/app/backups/sss-*.zip`, memuat dump database dan seluruh berkas pengajuan privat. MySQL membutuhkan `mysqldump` pada PATH; password diberikan lewat environment proses, bukan argumen command line. SQLite memakai `VACUUM INTO` untuk snapshot konsisten.

Salin arsip ke penyimpanan cadangan terpisah setiap hari, dan simpan APP_KEY serta konfigurasi deployment pada pengelola rahasia terpisah. Retensi/offsite perlu disesuaikan dengan kapasitas VPS; aplikasi tidak menghapus backup lama secara otomatis.

Saat memulihkan: hentikan worker dan aktifkan maintenance mode, restore dump ke database tujuan kosong, kembalikan `private/requests` ke `storage/app/private/requests`, pasang APP_KEY yang sama, jalankan `php artisan optimize:clear`, verifikasi satu pengajuan dan foto, lalu hidupkan worker. Tinjau email berstatus `sending` sebelum mengulang job setelah restore.

## Verifikasi

```sh
php artisan test --compact
composer check-platform-reqs
npm run build
npm audit
node scripts/qa.mjs
```

Tes PHP memakai SQLite in-memory dan storage terisolasi; tes dokumen menjalankan Chromium asli. Browser QA membutuhkan server lokal, `sss:demo`, dan akses ke `storage/app/private/local-admin.txt`. Browser QA membuat pengajuan dan revisi contoh melalui UI, jadi jalankan hanya pada database lokal terisolasi. Tidak ada panggilan Google nyata pada tes otomatis.

Screenshot homepage, form mobile, halaman berhasil, dashboard, detail admin, dan email tersedia di `storage/qa`. Tes MySQL bersamaan, koneksi Google nyata, tampilan Gmail sungguhan, serta deployment VPS memerlukan environment dan akun yang sesuai dan belum diverifikasi pada preview ini.

Hasil verifikasi implementasi: **22 tes PHP / 115 assertions lulus pada PHP 8.1.5**, pemeriksaan platform dependency lulus, build Vite lulus, dan audit npm tidak menemukan kerentanan. Browser QA desktop/mobile juga lulus dengan web server PHP 8.1.5. Backup SQLite dipulihkan ke database terpisah dan isi foto dibandingkan byte-per-byte. Audit Composer tetap melaporkan advisory Laravel 10 sebagaimana dicatat di atas.

Untuk membuka kembali preview Windows, jalankan `./start-local.ps1` dari PowerShell, lalu buka `http://127.0.0.1:8000`. Launcher memakai PHP 8.1.5 lokal bila tersedia, atau `php` pada PATH. Server preview yang dipakai saat QA sudah dihentikan setelah pemeriksaan selesai.

### Perubahan multi-unit

Nama unit dan tipe / serial number sekarang berada pada setiap baris `items`, bersama `qty`, `photo1`, dan `photo2`. Kolom header unit lama tidak lagi menjadi input form. Migrasi `2026_12_02_100000` menambahkan kolom unit per baris, menyalin identitas unit lama, dan mempertahankan kolom part serta snapshot arsip. Snapshot baru memakai `schema_version=2`; email/Excel snapshot lama tetap memakai format part aslinya. Jalankan `php artisan migrate --force` setelah memperbarui source, lalu build Vite dan bersihkan cache view.

Backup pada konfigurasi MySQL aktif memerlukan instalasi `mysqldump` pada PATH. Percobaan backup terakhir belum berhasil karena binary tersebut belum tersedia di komputer ini.
