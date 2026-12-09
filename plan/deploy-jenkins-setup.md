# Setup Server & Jenkins untuk Deploy ITREM (langkah manual)

> Dibuat 2026-12-07. Pasangan dari `plan/deploy-jenkins.md` (Jenkinsfile). Lakukan **berurutan**; tiap langkah ada **tujuan**, **perintah**, dan **cek**.
> Asumsi: server app `172.16.10.39` dan server Jenkins memakai **Ubuntu/Debian** (contoh pipeline memakai `systemctl`, `stat -c`, `namei`). Bila bukan Ubuntu/Debian, perintah `apt` berbeda.
> Ganti nilai dalam `<...>`. Jangan tempel password ke chat / git.

Urutan besar: **A. Server app** → **B. Jenkins** → **C. Deploy pertama** → **D. Setelah deploy pertama** → **E. Uji rollback (opsional)**.

---

## A. Server app (172.16.10.39) — login sebagai admin (bisa `sudo`)

### A1. Cek kondisi awal
Tujuan: tahu OS, versi PHP yang sudah ada, web server yang dipakai.
```bash
lsb_release -a
php -v
ls /etc/php/
systemctl list-units --type=service | grep -E 'fpm|nginx|apache'
```
Cek: catat versi Ubuntu & apakah Nginx atau Apache. Panduan ini memakai **Nginx**; bila Apache, bagian A7 berbeda.

### A2. Pasang PHP 8.3 (berdampingan dengan 8.1, tidak mengganggu aplikasi lama)
Tujuan: ITREM butuh PHP ≥ 8.3. Tiap versi punya FPM & konfigurasi sendiri.
**Penting:** di Ubuntu, memasang `php8.3-cli` otomatis mengganti perintah `php` ke versi tertinggi (mode *auto* `update-alternatives`). Kunci dulu `php` ke 8.1 supaya program lama, cron, dan skrip tetap 8.1:
```bash
for t in php phar phar.phar phpize php-config; do
  [ -e /usr/bin/${t}8.1 ] && sudo update-alternatives --set $t /usr/bin/${t}8.1
done
update-alternatives --query php | grep -E '^(Status|Value)'   # Status: manual, Value: /usr/bin/php8.1
```
Lalu pasang 8.3 (**tanpa** `php-pear`: paket itu menarik paket meta `php-*` yang bisa memasang versi PHP terbaru lain):
```bash
sudo apt update
sudo apt install -y software-properties-common
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y php8.3-fpm php8.3-cli php8.3-mbstring php8.3-xml php8.3-zip \
  php8.3-gd php8.3-intl php8.3-curl php8.3-bcmath php8.3-sqlite3 php8.3-dev unixodbc-dev
```
Sebelum menekan Enter pada `apt install`, perhatikan daftar paket: harus hanya `php8.3-*` (+ `php-common`, `unixodbc-dev`). Bila muncul `php8.4-*`/`php8.5-*`, batalkan (`n`).
Cek:
```bash
php8.3 -v
php -v                           # tetap 8.1
sudo systemctl enable --now php8.3-fpm
systemctl is-active php8.1-fpm php8.3-fpm   # active active
```

### A3. Pasang Microsoft ODBC Driver 17 (supaya PHP bisa bicara ke SQL Server)
Tujuan: driver yang sama dengan PC dev (ODBC 17). ODBC 18 mewajibkan enkripsi secara default dan bisa gagal ke SQL Server 2016 tanpa sertifikat.
```bash
curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | sudo gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg
curl -fsSL https://packages.microsoft.com/config/ubuntu/$(lsb_release -rs)/prod.list | sudo tee /etc/apt/sources.list.d/mssql-release.list
sudo apt update
sudo ACCEPT_EULA=Y apt install -y msodbcsql17
```
Cek: `odbcinst -q -d` → muncul `[ODBC Driver 17 for SQL Server]`.

### A4. Pasang ekstensi PHP `sqlsrv` dan `pdo_sqlsrv` untuk PHP 8.3
Tujuan: Laravel `DB_CONNECTION=sqlsrv` butuh `pdo_sqlsrv`. Dikompilasi langsung dengan `phpize8.3` (tanpa pecl/php-pear) supaya pasti masuk ke PHP 8.3, bukan 8.1.
```bash
sudo apt install -y build-essential
cd /tmp
for e in sqlsrv pdo_sqlsrv; do
  curl -fsSLO https://pecl.php.net/get/$e-5.12.0.tgz
  tar -xzf $e-5.12.0.tgz
  (cd $e-5.12.0 && phpize8.3 && ./configure --with-php-config=/usr/bin/php-config8.3 && make -j"$(nproc)" && sudo make install)
done
printf "; priority=20\nextension=sqlsrv.so\n"     | sudo tee /etc/php/8.3/mods-available/sqlsrv.ini
printf "; priority=30\nextension=pdo_sqlsrv.so\n" | sudo tee /etc/php/8.3/mods-available/pdo_sqlsrv.ini
sudo phpenmod -v 8.3 sqlsrv pdo_sqlsrv
sudo systemctl restart php8.3-fpm
```
Bila `make` berhenti dengan `libltdl.la is not a valid libtool archive` (terjadi di svr-ctc-dev 2026-12-08): file `.so` sebenarnya sudah jadi, hanya pembuatan file `.la` yang gagal. Salin manual:
```bash
cd ~/bariq/build-sqlsrv
EXT=$(php-config8.3 --extension-dir)
sudo install -m 644 sqlsrv-5.12.0/.libs/sqlsrv.so pdo_sqlsrv-5.12.0/.libs/pdo_sqlsrv.so "$EXT"/
ldd "$EXT"/pdo_sqlsrv.so | grep -E 'odbc|not found'
```
Cek: `php8.3 -m | grep -i sqlsrv` → `pdo_sqlsrv` dan `sqlsrv`; `php8.1 -m | grep -ci sqlsrv` → `0` (8.1 tidak disentuh).

### A5. Uji koneksi ke SQL Server dari server app
Tujuan: pastikan jaringan + login DB jalan **sebelum** Jenkins mencoba `migrate`.
```bash
nc -zv 172.16.11.72 1433                     # port terbuka?
read -s -p "Password DB: " DBPASS; echo; export DBPASS
php8.3 -r 'new PDO("sqlsrv:Server=172.16.11.72,1433;Database=<nama_db_produksi>", "<user_db>", getenv("DBPASS")); echo "KONEKSI OK\n";'
unset DBPASS
```
Cek: `KONEKSI OK`. (`read -s` = password tidak tampil & tidak masuk history.)
Catatan: database produksi harus **sudah dibuat oleh admin DB**, dan user DB harus punya hak membuat tabel (`db_owner` / `db_ddladmin`) — kalau tidak, `migrate` gagal seperti di dev.

### A6. Folder deploy + izin
Tujuan: buat struktur `releases/` + `shared/`. User deploy (`jenkins-itremainder`) dan web (`www-data`) **sama-sama** bisa menulis `storage` — kalau tidak, log/cache yang dibuat salah satu user tidak bisa ditulis user lain (error 500 "Permission denied").
```bash
sudo apt install -y acl
sudo usermod -aG www-data jenkins-itremainder
B=/var/www/itremainder
sudo mkdir -p $B/releases $B/shared/storage/app/public $B/shared/storage/framework/{cache,sessions,views} $B/shared/storage/logs
sudo chown -R jenkins-itremainder:www-data $B
sudo chmod -R 2775 $B/shared/storage
sudo setfacl -R  -m u:www-data:rwX -m u:jenkins-itremainder:rwX $B/shared/storage
sudo setfacl -dR -m u:www-data:rwX -m u:jenkins-itremainder:rwX $B/shared/storage
```
Cek: `getfacl $B/shared/storage/logs` → ada baris `user:www-data:rwx` dan `default:user:www-data:rwx`.

### A7. File `.env` produksi
Tujuan: konfigurasi rahasia hanya ada di server, tidak lewat git/Jenkins.
```bash
php8.3 -r 'echo "base64:".base64_encode(random_bytes(32)).PHP_EOL;'   # hasilnya = APP_KEY
sudo -u jenkins-itremainder nano /var/www/itremainder/shared/.env
```
Isi minimal (salin sisanya dari `.env.example` di repo):
```
APP_NAME=ITREM
APP_ENV=production
APP_KEY=<hasil perintah di atas>
APP_DEBUG=false
APP_URL=http://172.16.10.39:<port>
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning

DB_CONNECTION=sqlsrv
DB_HOST=172.16.11.72
DB_PORT=1433
DB_DATABASE=<nama_db_produksi>
DB_USERNAME=<user_db>
DB_PASSWORD='<password_db>'

SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database

BAUSEC_URL=...            BAUSEC_APP_NAME=...      BAUSEC_TIMEOUT=10   BAUSEC_VERIFY_SSL=true
WHATSAPP_API_URL=...      WHATSAPP_API_KEY=...     WHATSAPP_SESSION_ID=...
WHATSAPP_GROUP_ID=...     WHATSAPP_ALERT_EMAILS=...
MAIL_MAILER=smtp  MAIL_HOST=...  MAIL_PORT=587  MAIL_USERNAME=...  MAIL_PASSWORD=...  MAIL_FROM_ADDRESS=...

INVOICE_DISK=invoice_share
INVOICE_SHARE_PATH=/mnt/SYSTEM            # folder mount A9 (di dev: /mnt/SYSTEM); JANGAN path \\...
INVOICE_RETENTION_DAYS=30
```
(satu variabel per baris; baris `BAUSEC_...` di atas diringkas.)
```bash
sudo chown jenkins-itremainder:www-data /var/www/itremainder/shared/.env
sudo chmod 640 /var/www/itremainder/shared/.env
```
Cek: `ls -l /var/www/itremainder/shared/.env` → `-rw-r----- jenkins-itremainder www-data`.
**APP_KEY jangan diganti setelah aplikasi dipakai** (sesi & data terenkripsi jadi tidak terbaca).

### A8. Nginx vhost
Tujuan: web melayani `current/public`; `$realpath_root` membuat symlink release baru langsung terbaca tanpa restart Nginx.
```bash
sudo nano /etc/nginx/sites-available/itrem
```
```nginx
server {
    listen <port>;
    server_name _;
    root /var/www/itremainder/current/public;
    index index.php;
    client_max_body_size 20M;            # upload bukti bayar

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
    }

    location ~ /\.(?!well-known) { deny all; }
}
```
```bash
sudo ln -s /etc/nginx/sites-available/itrem /etc/nginx/sites-enabled/itrem
sudo nginx -t && sudo systemctl reload nginx
sudo ufw allow <port>/tcp      # hanya bila ufw aktif (cek: sudo ufw status)
```
Cek: `nginx -t` → `syntax is ok`. (Halaman baru jalan setelah deploy pertama, karena `current` belum ada.)

### A9. Mount folder bukti bayar (`\\172.16.10.24\it\IT INFRA\All Tagihan\SYSTEM`)
> Di svr-ctc-dev mount **sudah dibuat admin** di `/mnt/SYSTEM` (cek: `findmnt /mnt/SYSTEM`); perintah di bawah hanya untuk server yang belum punya mount (contoh memakai `/mnt/itrem-tagihan`).
Tujuan: Linux tidak bisa memakai path `\\...`; folder share di-mount jadi folder biasa, lalu dipakai `INVOICE_SHARE_PATH`.
```bash
sudo apt install -y cifs-utils
sudo mkdir -p /mnt/itrem-tagihan
sudo nano /etc/cifs-itrem
```
```
username=<user_share>
password=<password_share>
domain=<domain_atau_WORKGROUP>
```
```bash
sudo chmod 600 /etc/cifs-itrem
id -u www-data; id -g www-data          # biasanya 33 / 33
echo '//172.16.10.24/it/IT\040INFRA/All\040Tagihan/SYSTEM /mnt/itrem-tagihan cifs credentials=/etc/cifs-itrem,uid=33,gid=33,file_mode=0660,dir_mode=0770,vers=3.0,_netdev,nofail 0 0' | sudo tee -a /etc/fstab
sudo mount -a
```
(`\040` = spasi di fstab.)
Cek:
```bash
sudo -u www-data touch /mnt/itrem-tagihan/.uji-itrem && sudo -u www-data rm /mnt/itrem-tagihan/.uji-itrem && echo "SHARE OK"
```
Bila `mount error(13)`: user/password/domain salah. `error(95)`: ganti `vers=3.0` → `vers=2.1`.

### A10. Izin `sudo` untuk reload PHP-FPM
Tujuan: pipeline boleh reload PHP 8.3 tanpa password, dan **hanya** itu.
```bash
sudo visudo -f /etc/sudoers.d/jenkins-itremainder
```
Tambahkan (baris 8.1 dari contoh boleh tetap ada):
```
jenkins-itremainder ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm
```
Cek: `sudo -u jenkins-itremainder sudo -n /usr/bin/systemctl reload php8.3-fpm && echo SUDO OK`

---

## B. Server Jenkins

### B1. Cek tool build di Jenkins agent
Tujuan: stage Install/Test/Build berjalan di sini, bukan di server app.
```bash
sudo -u jenkins bash -lc 'php8.3 -v; ls -l /usr/local/bin/composer; node -v; npm -v'
```
Butuh: PHP **8.3**, Composer 2, Node **20+**. Bila sudah, lompat ke B4.

> Mesin Jenkins = **svr-cicd (172.16.10.54)**, Ubuntu 22.04, PHP 8.1.2 bawaan Ubuntu, tanpa Node/Composer (dicek 2026-12-08). Server aplikasi = svr-ctc-dev (172.16.10.39).

### B2. Pasang PHP 8.3 CLI + Composer (bila belum)
```bash
sudo add-apt-repository -y ppa:ondrej/php && sudo apt update
sudo apt install -y php8.3-cli php8.3-mbstring php8.3-xml php8.3-zip php8.3-gd \
  php8.3-intl php8.3-curl php8.3-sqlite3 php8.3-bcmath unzip
# kunci dulu `php` ke 8.1 seperti A2 bila Jenkins di mesin lain yang juga punya 8.1
curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
sudo php8.3 /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
```
Tujuan `php8.3-sqlite3`: tes memakai SQLite di memori (`phpunit.xml`), tidak menyentuh SQL Server.
`php` bawaan tetap 8.1 (job lain tidak terganggu); Jenkinsfile ITREM memanggil `php8.3` dan `php8.3 /usr/local/bin/composer` secara eksplisit.

### B3. Pasang Node 20 (bila belum)
```bash
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install -y nodejs
```
Cek: `node -v` → `v20.x`.

### B4. Kunci SSH ke GitHub (deploy key, hanya baca)
Tujuan: Jenkins bisa `git clone` repo `itbaracoal/itrem` tanpa akun pribadi.
```bash
sudo -u jenkins ssh-keygen -t ed25519 -f /var/lib/jenkins/.ssh/github_itrem -N "" -C "jenkins-itrem"
sudo -u jenkins cat /var/lib/jenkins/.ssh/github_itrem.pub
sudo -u jenkins bash -c 'ssh-keyscan github.com >> /var/lib/jenkins/.ssh/known_hosts'
```
Lalu:
1. GitHub → repo `itbaracoal/itrem` → **Settings → Deploy keys → Add deploy key** → tempel isi `.pub`, **Allow write access: jangan dicentang**. (Butuh hak admin repo.)
2. Jenkins → **Manage Jenkins → Credentials → (global) → Add Credentials** → *SSH Username with private key*: ID **`github-itrem`**, Username `git`, Private key = isi `/var/lib/jenkins/.ssh/github_itrem` (tanpa `.pub`).

Cek: `sudo -u jenkins ssh -i /var/lib/jenkins/.ssh/github_itrem -o IdentitiesOnly=yes -T git@github.com` → `Hi itbaracoal/itrem! You've successfully authenticated`.

### B5. Uji SSH Jenkins → server app
Tujuan: kunci deploy dari contoh (`itremainder_ed25519`) masih bisa masuk dan menjalankan semua yang dibutuhkan pipeline.
```bash
sudo -u jenkins ssh -i /var/lib/jenkins/.ssh/itremainder_ed25519 -o IdentitiesOnly=yes jenkins-itremainder@172.16.10.39 \
  'php8.3 -m | grep -c sqlsrv; test -f /var/www/itremainder/shared/.env && echo ENV OK; sudo -n /usr/bin/systemctl reload php8.3-fpm && echo SUDO OK'
```
Cek: `2`, `ENV OK`, `SUDO OK`.

### B6. Buat job Pipeline
1. Jenkins → **New Item** → nama `itrem-deploy` → **Pipeline** → OK.
2. Bagian *Pipeline*: **Definition = Pipeline script** → tempel Jenkinsfile dari `plan/deploy-jenkins.md` §4.
3. Ubah di skrip: `HEALTH_URL` (port A8). Nilai lain sudah sesuai langkah di atas.
4. Jangan centang *GitHub hook trigger* dulu (deploy manual).
5. Plugin yang dipakai: *Pipeline*, *Git*, *Timestamper* (untuk `timestamps()`; bila tidak ada, hapus baris `timestamps()`).

---

## C. Deploy pertama
1. Jenkins → `itrem-deploy` → **Build Now** → buka **Console Output**.
2. Bila gagal, lihat stage terakhir:
   | Stage gagal | Penyebab umum |
   |---|---|
   | Checkout | credential `github-itrem` salah / deploy key belum ditambahkan (B4) |
   | Install / Test | PHP/Node di Jenkins belum sesuai (B1–B3) |
   | Upload | SSH ke server (B5) |
   | Prepare Release `shared/.env belum ada` | A7 |
   | Prepare Release `migrate` | koneksi/hak DB (A5) |
   | Activate `sudo` | A10 |
   | Health Check | port/Nginx (A8), izin storage (A6), lihat `shared/storage/logs/` |

Cek di server:
```bash
readlink /var/www/itremainder/current            # releases/itrem-<N>
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:<port>/up   # 200
tail -n 50 /var/www/itremainder/shared/storage/logs/laravel*.log
```
Lalu buka `http://172.16.10.39:<port>` di browser → halaman login → login dengan NIK Bausec.

---

## D. Setelah deploy pertama (sekali)

### D1. Scheduler (reminder, cek WhatsApp, purge bukti bayar)
Tujuan: `schedule:run` tiap menit; tanpa ini tidak ada reminder. Langkah lengkap + troubleshooting: `plan/dokumentasi/14-deploy-production.md` D2.
```bash
sudo -u www-data /usr/bin/php8.3 /var/www/itremainder/current/artisan schedule:run      # uji manual dulu
echo '* * * * * www-data cd /var/www/itremainder/current && /usr/bin/php8.3 artisan schedule:run >> /var/www/itremainder/shared/storage/logs/scheduler.log 2>&1' | sudo tee /etc/cron.d/itrem-scheduler
sudo chmod 644 /etc/cron.d/itrem-scheduler
```
Cek (tunggu 2 menit): `sudo tail -5 /var/www/itremainder/shared/storage/logs/scheduler.log` bertambah tiap menit. Nama file cron.d tanpa titik; jangan dobel dengan `crontab -u www-data -e`.

### D2. Queue worker (pengirim WhatsApp & email)
Tujuan: mengambil job dari tabel `jobs`. Dibuat **setelah** deploy pertama karena butuh folder `current`.
```bash
sudo nano /etc/systemd/system/itrem-queue.service
```
```ini
[Unit]
Description=ITREM queue worker
After=network-online.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/itremainder/current
ExecStart=/usr/bin/php8.3 artisan queue:work --queue=whatsapp,default --sleep=3 --max-time=3600
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```
```bash
sudo systemctl daemon-reload
sudo systemctl enable --now itrem-queue
```
Cek: `systemctl status itrem-queue` → `active (running)`. Setiap deploy, `queue:restart` membuat worker keluar dan systemd menyalakannya lagi dengan kode baru.

### D3. Uji fungsi utama
- Settings → Umum → **Kirim pesan uji** (WhatsApp sampai ke grup).
- Upload satu bukti bayar uji → file muncul di folder share → hapus lagi.
- Panduan → unduh PDF.

---

## E. Uji rollback (opsional, disarankan sekali)
Tujuan: pastikan rollback otomatis bekerja sebelum benar-benar dibutuhkan.
1. Di job, ubah sementara `HEALTH_URL` ke `.../tidak-ada` → **Build Now**.
2. Harapan: stage Health Check gagal, `post { failure }` menulis `Rollback ke releases/itrem-<N-1>`.
3. Cek `readlink /var/www/itremainder/current` → release sebelumnya. Kembalikan `HEALTH_URL`.

---

## F. Perawatan
| Kebutuhan | Perintah (di server) |
|---|---|
| Setelah ubah `shared/.env` | `cd /var/www/itremainder/current && php8.3 artisan optimize && sudo systemctl reload php8.3-fpm && php8.3 artisan queue:restart` |
| Lihat log aplikasi | `tail -f /var/www/itremainder/shared/storage/logs/laravel-$(date +%F).log` |
| Lihat log worker | `journalctl -u itrem-queue -f` |
| Rollback manual | `cd /var/www/itremainder && ls -1dt releases/*/` → `ln -sfn releases/itrem-<N> current.new && mv -Tf current.new current && sudo systemctl reload php8.3-fpm && php8.3 current/artisan queue:restart` |
| Backup DB sebelum deploy berisi migration | via SSMS / admin DB (rollback tidak membatalkan migration) |
