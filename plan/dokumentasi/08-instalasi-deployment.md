# 08. Instalasi dan Deployment

Panduan memasang ITREM dari nol, mengisi konfigurasi `.env`, menjalankan scheduler dan worker, serta memperbarui versi.

[← Kembali ke daftar isi](README.md)

## 1. Prasyarat server

| Komponen | Kebutuhan | Catatan |
|---|---|---|
| PHP | 8.3 atau lebih baru | `composer.json` menulis `^8.2`, tetapi `maatwebsite/excel` 4.x mensyaratkan `^8.3` |
| Ekstensi PHP | `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd`, `iconv`, `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `pdo` + driver DB (`pdo_sqlite` atau `pdo_mysql`), `session`, `simplexml`, `tokenizer`, `xml`, `xmlreader`, `xmlwriter`, `zip`, `zlib` | Daftar dari `composer.lock`; `curl` dipakai HTTP client (deteksi timeout WhatsApp bergantung pada errno curl) |
| Composer | 2.x | |
| Node.js + npm | Untuk build aset saja | Lingkungan dev memakai Node 22. Tidak dibutuhkan di server bila aset dibangun di tempat lain |
| Database | SQLite 3 atau server DB (MySQL/MariaDB) | Jenis DB produksi belum dikonfirmasi |
| Web server | Document root ke folder `public/` | Jenis web server produksi (IIS/Apache/Nginx) belum dikonfirmasi |
| Jaringan keluar | Ke `BAUSEC_URL`, `WHATSAPP_API_URL`, server SMTP | Bausec memakai HTTPS; CA internal harus dipercaya server bila sertifikatnya internal |
| Penjadwal OS | Windows Task Scheduler, atau cron + systemd/Supervisor | Untuk `schedule:run` dan `queue:work` |
| wwebjs-api | Berjalan dan session sudah scan QR | Server terpisah |

## 2. Instalasi dari nol

```bash
# 1. Ambil kode
git clone <url-repo> itrem && cd itrem

# 2. Dependensi PHP (produksi)
composer install --no-dev --optimize-autoloader

# 3. Konfigurasi
cp .env.example .env
php artisan key:generate
#    lalu isi .env sesuai §4 (APP_ENV=production, APP_DEBUG=false, APP_URL, DB_*, BAUSEC_*, WHATSAPP_*, MAIL_*, INVOICE_*)

# 4. Database
#    SQLite: buat file kosong
touch database/database.sqlite
#    atau server DB: isi DB_CONNECTION/DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME/DB_PASSWORD
php artisan migrate --force
php artisan db:seed --force          # kategori bawaan + 3 baris settings; aman dijalankan ulang

# 5. Aset frontend
npm ci
npm run build                        # menghasilkan public/build

# 6. Optimasi (opsional, ulangi setiap .env berubah)
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Catatan:

- `php artisan storage:link` tidak diperlukan. Bukti bayar dan PDF panduan dilayani lewat controller; gambar panduan ada di `public/manual/img`.
- Seeder tidak membuat user. User pertama terbentuk saat login Bausec; Admin = user dengan role `IT-admin` untuk app ITREM di Bausec.
- Bila `config:cache` dipakai, setiap perubahan `.env` harus diikuti `php artisan config:cache` (atau `config:clear`).
- Folder `storage/` dan `bootstrap/cache/` harus bisa ditulis akun yang menjalankan web server, scheduler, dan worker. Untuk SQLite, file database dan foldernya juga.

## 3. Pengembangan lokal

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed
composer run dev     # server, queue:listen --queue=whatsapp,default, pail (log), Vite
```

Login tetap lewat Bausec (tidak ada login lokal). Tes tidak butuh Bausec karena memakai `Http::fake`.

## 4. Variabel `.env`

Kolom "Wajib": **Ya** = harus diisi untuk produksi; **Opsional** = default sudah layak. Nilai contoh fiktif.

### 4.1 Aplikasi

| Variabel | Wajib | Default | Contoh aman | Fungsi |
|---|---|---|---|---|
| `APP_NAME` | Opsional | `ITREM` | `ITREM` | Nama aplikasi, nama pengirim email |
| `APP_ENV` | Ya | `local` | `production` | Lingkungan; `local` mengaktifkan Inertia devtools |
| `APP_KEY` | Ya | kosong | hasil `key:generate` | Enkripsi cookie/session. Rahasia |
| `APP_DEBUG` | Ya | `true` | `false` | Wajib `false` di produksi |
| `APP_URL` | Ya | `http://localhost` | `http://itrem.contoh.co.id` | Dipakai tautan "Detail:" di pesan WhatsApp dan email |
| `APP_TIMEZONE` | Opsional | `Asia/Jakarta` | `Asia/Jakarta` | Zona waktu; logika reminder memakai `Asia/Jakarta` dari `config/itrem.php` |
| `APP_LOCALE` | Opsional | `id` | `id` | Bahasa pesan validasi |
| `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE` | Opsional | `en`, `en_US` | – | Bawaan Laravel |
| `APP_MAINTENANCE_DRIVER` | Opsional | `file` | `file` | Mode maintenance |
| `PHP_CLI_SERVER_WORKERS` | Opsional | `4` | `4` | Hanya untuk `php artisan serve` |
| `BCRYPT_ROUNDS` | Opsional | `12` | `12` | Hash password acak user lokal |
| `VITE_APP_NAME` | Opsional | `${APP_NAME}` | – | Nama aplikasi di frontend |

### 4.2 Log, database, session, cache, queue

| Variabel | Wajib | Default | Contoh aman | Fungsi |
|---|---|---|---|---|
| `LOG_CHANNEL` | Opsional | `stack` | `stack` | |
| `LOG_STACK` | Opsional | `single` | `daily` | `daily` disarankan agar log berotasi |
| `LOG_LEVEL` | Opsional | `debug` | `info` | Login, export, purge tercatat di level `info` |
| `LOG_DEPRECATIONS_CHANNEL` | Opsional | `null` | `null` | |
| `DB_CONNECTION` | Ya | `sqlite` | `sqlite` / `mysql` | Driver DB |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Ya bila bukan SQLite | dikomentari | `127.0.0.1`, `3306`, `itrem`, `itrem_app`, (rahasia) | Koneksi server DB |
| `SESSION_DRIVER` | Opsional | `database` | `database` | Session di tabel `sessions` |
| `SESSION_LIFETIME` | Opsional | `120` | `120` | Menit tidak aktif sebelum logout |
| `SESSION_ENCRYPT` | Opsional | `false` | `false` | |
| `SESSION_PATH`, `SESSION_DOMAIN` | Opsional | `/`, `null` | – | |
| `SESSION_SECURE_COOKIE` | Opsional (tidak ada di `.env.example`) | null | `true` | Isi `true` bila aplikasi diakses lewat HTTPS |
| `CACHE_STORE` | Opsional | `database` | `database` | Cache settings, rate limiter, lock scheduler |
| `CACHE_PREFIX` | Opsional | dikomentari | – | |
| `QUEUE_CONNECTION` | Ya | `database` | `database` | Harus `database` (worker memakai tabel `jobs`) |
| `DB_QUEUE_RETRY_AFTER` | Opsional (tidak ada di `.env.example`) | `90` | `90` | Harus lebih besar dari `WHATSAPP_TIMEOUT` |
| `BROADCAST_CONNECTION`, `FILESYSTEM_DISK` | Opsional | `log`, `local` | – | Bawaan Laravel |
| `MEMCACHED_HOST`, `REDIS_*`, `AWS_*` | Tidak dipakai | – | – | Bawaan Laravel |

### 4.3 Email (SMTP)

| Variabel | Wajib | Default | Contoh aman | Fungsi |
|---|---|---|---|---|
| `MAIL_MAILER` | Ya untuk peringatan | `log` | `smtp` | `log` hanya menulis ke log |
| `MAIL_SCHEME` | Opsional | `null` | `null` / `smtps` | |
| `MAIL_HOST` | Ya | `127.0.0.1` | `smtp.contoh.co.id` | |
| `MAIL_PORT` | Ya | `2525` | `587` | |
| `MAIL_USERNAME` | Sesuai server | `null` | `itrem@contoh.co.id` | |
| `MAIL_PASSWORD` | Sesuai server | `null` | (rahasia) | Rahasia |
| `MAIL_FROM_ADDRESS` | Ya | `hello@example.com` | `itrem@contoh.co.id` | |
| `MAIL_FROM_NAME` | Opsional | `${APP_NAME}` | – | |

### 4.4 WhatsApp

| Variabel | Wajib | Default | Contoh aman | Fungsi |
|---|---|---|---|---|
| `WHATSAPP_API_URL` | Ya | `http://localhost:3000` (bila kosong di config) | `http://10.0.0.20:3000` | Base URL wwebjs-api |
| `WHATSAPP_API_KEY` | Sesuai server | kosong | (rahasia) | Header `x-api-key`; kosong bila wwebjs-api tanpa API key. Rahasia |
| `WHATSAPP_SESSION_ID` | Ya | `test` (bila kosong di config) | `itrem` | Nama session di wwebjs-api |
| `WHATSAPP_TIMEOUT` | Opsional | `45` | `45` | Detik menunggu respons kirim; harus < `DB_QUEUE_RETRY_AFTER` (90) |
| `WHATSAPP_PER_MINUTE` | Opsional | `5` | `5` | Maks pesan antrean per menit, merata (1–60) |
| `WHATSAPP_GROUP_ID` | Ya | kosong | `120363000000000000@g.us` | Grup tujuan reminder; harus berakhiran `@g.us` |
| `WHATSAPP_ALERT_EMAILS` | Disarankan | kosong | `it@contoh.co.id,ops@contoh.co.id` | Penerima email peringatan, dipisah koma |

### 4.5 Bukti bayar

| Variabel | Wajib | Default | Contoh aman | Fungsi |
|---|---|---|---|---|
| `INVOICE_DISK` | Opsional | `local` | `local` / `invoice_share` | Disk unggahan baru |
| `INVOICE_SHARE_PATH` | Ya bila `invoice_share` | kosong (`storage/app/invoice_share`) | `\\fileserver\itrem` / `/mnt/itrem` | Root disk `invoice_share` |
| `INVOICE_RETENTION_DAYS` | Opsional | `30` | `30` | Lama backup bukti bayar terhapus |

### 4.6 Bausec

| Variabel | Wajib | Default | Contoh aman | Fungsi |
|---|---|---|---|---|
| `BAUSEC_URL` | Ya | URL Bausec internal (lihat `.env.example`) | `https://sso.contoh.co.id:9047` | Base URL API login |
| `BAUSEC_APP_NAME` | Opsional | `IT-REM` | `IT-REM` | `app_name` yang dibaca dari role Bausec |
| `BAUSEC_TIMEOUT` | Opsional | `10` | `10` | Detik total request login |
| `BAUSEC_VERIFY_SSL` | Opsional | `true` | `true` | `false` hanya sementara bila CA internal belum terpasang |

### 4.7 Lain-lain

| Variabel | Wajib | Default | Fungsi |
|---|---|---|---|
| `SEED_ADMIN_PASSWORD` | Tidak dipakai | – | Dibaca `config/itrem.php`, tetapi pembuatan user di seeder sedang dinonaktifkan |
| `INERTIA_DEVTOOLS_ENABLED` | Jangan diisi di produksi | null | Mengaktifkan perekaman devtools Inertia |

## 5. Web server

- Arahkan document root ke `itrem/public`. Jangan mengekspos folder proyek lain.
- Untuk uji internal, `php artisan serve --host=0.0.0.0 --port=8001` bisa dipakai, tetapi bukan untuk produksi.
- Bila memakai HTTPS di depan aplikasi, isi `APP_URL` dengan `https://` dan `SESSION_SECURE_COOKIE=true`.
- Konfigurasi web server produksi belum dikonfirmasi.

## 6. Konfigurasi awal setelah instalasi

1. Login dengan akun Bausec yang punya role `IT-admin` untuk app ITREM.
2. Buka Settings → Umum: pastikan ID grup dan penerima email tampil, atur jam pengecekan (default 09:00) dan interval overdue.
3. Tekan **Kirim pesan uji** dan **Kirim email uji**.
4. Tekan **Cek sekarang**; status harus tersambung.
5. Isi Master Data (vendor, departemen) dan item.

## 7. Scheduler dan worker

Dua proses wajib berjalan di luar web server. Langkah rinci per OS ada di `plan/ops-task-schedule.md`; ringkasannya:

| Proses | Perintah | Frekuensi |
|---|---|---|
| Scheduler | `php artisan schedule:run` | Tiap 1 menit |
| Worker | `php artisan queue:work --queue=whatsapp,default --sleep=3 --max-time=55` (Windows) atau `--max-time=3600` (Linux, systemd/Supervisor) | Windows: tiap 1 menit, "Do not start a new instance". Linux: terus-menerus, auto-restart |

Windows (Task Scheduler, folder `\ITREM\`):

- Task **Scheduler**: program `conhost.exe`, argumen `--headless "<path php.exe>" artisan schedule:run`, start in = folder aplikasi, ulang tiap 1 menit tanpa batas, batas jalan 5 menit.
- Task **Queue Worker**: argumen `--headless "<path php.exe>" artisan queue:work --queue=whatsapp,default --sleep=3 --max-time=55`, batas jalan 2 menit.
- Ganti path `php.exe` di kedua task setiap versi PHP berubah.

Linux:

```
# crontab user web (mis. www-data)
* * * * * cd /var/www/itrem && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Worker sebagai service systemd `itrem-worker` (contoh unit lengkap di `plan/ops-task-schedule.md` §4.2).

Aturan penting:

- Jangan memakai `--stop-when-empty`: job yang menunggu jatah rate limit dianggap tidak siap, worker keluar, dan pengiriman turun menjadi sekitar 1 pesan per menit.
- Antrean `whatsapp` didahulukan; `default` berisi email peringatan.
- Verifikasi: `php artisan schedule:list` harus menampilkan tiga jadwal (lihat [07-route.md](07-route.md#4-jadwal-scheduler)).

## 8. Checklist go-live

| No | Pemeriksaan |
|---|---|
| 1 | PHP ≥ 8.3 dengan semua ekstensi §1 (`php -m`) |
| 2 | `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` terisi, `APP_URL` bisa diakses user |
| 3 | `.env` tidak ikut repo dan hanya bisa dibaca akun aplikasi |
| 4 | `php artisan migrate --force` dan `db:seed --force` sukses |
| 5 | `npm run build` sukses, `public/build/manifest.json` ada |
| 6 | Login Bausec berhasil untuk akun Admin, Staff, Manager; akun tanpa role ITREM ditolak |
| 7 | `BAUSEC_VERIFY_SSL=true` (CA internal terpasang) |
| 8 | Pesan uji masuk ke grup yang benar |
| 9 | Email uji diterima |
| 10 | Task/cron scheduler dan worker aktif; `schedule:list` menampilkan tiga jadwal |
| 11 | Uji end-to-end: item expired besok dengan jadwal H-1, jam cek 2–3 menit ke depan; log berubah `queued` → `sent`; kembalikan jam cek |
| 12 | Disk bukti bayar bisa ditulis (unggah satu file uji) |
| 13 | Backup DB dan folder bukti bayar terjadwal ([09-operasional.md](09-operasional.md#2-backup-dan-restore)) |
| 14 | `php artisan test` lulus di lingkungan build ([12-pengujian.md](12-pengujian.md)) |

## 9. Update versi

```bash
php artisan down                         # opsional, mode maintenance
git pull                                 # atau salin rilis baru
composer install --no-dev --optimize-autoloader
php artisan migrate --force              # backup DB dulu
npm ci && npm run build
php artisan optimize:clear               # hapus cache config/route/view
php artisan config:cache && php artisan route:cache && php artisan view:cache   # bila dipakai
php artisan queue:restart                # worker memuat kode baru
php artisan up
```

- Backup database dan folder bukti bayar sebelum `migrate`.
- Di Windows, worker berumur ±55 detik sehingga kode baru termuat paling lambat satu menit; `queue:restart` tetap disarankan.
- PDF panduan dibuat ulang otomatis bila file bab berubah.
- Bila versi PHP berubah, perbarui path PHP di task scheduler.
