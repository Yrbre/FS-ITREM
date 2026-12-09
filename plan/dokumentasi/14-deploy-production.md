# 14. Deploy Jenkins ke Server Production

Urutan lengkap memasang ITREM di server baru dengan Jenkins, disusun dari proses yang dijalankan di server development (svr-ctc-dev) pada 8 Desember 2026. Versi teks polos: [Note_Deploy_Production_itrem.txt](Note_Deploy_Production_itrem.txt).

[← Kembali ke daftar isi](README.md)

Dokumen terkait:

| Dokumen | Isi |
|---|---|
| `plan/deploy-jenkins.md` | Jenkinsfile lengkap dan penjelasan tiap stage |
| `plan/deploy-jenkins-setup.md` | Runbook setup ringkas |
| [Note_CICD_Jenkins_itremainder.txt](Note_CICD_Jenkins_itremainder.txt) | Dasar CI/CD: SSH key, GitHub, pipeline hello-test |
| [08-instalasi-deployment.md](08-instalasi-deployment.md) | Prasyarat dan variabel `.env` |

**Cara membaca setiap langkah**

| Bagian | Arti |
|---|---|
| **Tujuan** | Kenapa langkah ini perlu |
| **Perintah** | Yang diketik di terminal |
| **Cek** | Perintah dan hasil yang benar |
| ✅ **Jika sesuai** | Lanjut ke langkah berikutnya |
| ❌ **Jika belum sesuai** | Penyebab dan tindakan |

Nilai dalam `<...>` (misalnya `<IP_PROD>`) **wajib** diganti dengan nilai server production. Nilai dev ditulis sebagai contoh.

---

## 1. Tujuan

1. Mengetahui urutan lengkap memasang ITREM di server baru.
2. Mengetahui apa yang dicek di setiap langkah dan tindakan bila gagal.
3. Memasang PHP 8.3 **tanpa** mengganggu aplikasi lama yang memakai PHP 8.1.
4. Menyiapkan Jenkins (build + tes) dan server aplikasi (menjalankan app).
5. Menghindari error yang sudah pernah terjadi di server dev.

> **Beda dengan pipeline hello-test:** hello-test hanya mengirim satu file `index.php`. ITREM adalah aplikasi Laravel: perlu `composer install`, `npm run build`, tes otomatis, file `.env`, folder `storage` bersama, migrasi database, cache, queue worker, scheduler, dan rollback.

## 2. Gambaran arsitektur

```mermaid
flowchart TD
    Dev[Developer] -->|push main| GH[GitHub<br/>itbaracoal/itrem]
    GH --> J[Jenkins svr-cicd<br/>172.16.10.54]
    J -->|1-4 checkout, install,<br/>tes 177, build, tar /tmp| J
    J -->|5 scp paket| S[Server aplikasi<br/>dev 172.16.10.39 / prod IP_PROD]
    S -->|6-9 ekstrak, link .env & storage,<br/>migrate, optimize, symlink current,<br/>reload php8.3-fpm, queue:restart| S
    J -->|10 health check /up = 200| S
    J -->|11 hapus release lama, simpan 5| S
    S -.->|gagal setelah aktif| RB[Rollback otomatis<br/>ke release sebelumnya]
```

Struktur folder di server aplikasi:

```
/var/www/itremainder/
├── current -> releases/itrem-N     release yang dipakai Nginx
├── releases/
│   ├── itrem-5/
│   └── itrem-6/
├── shared/
│   ├── .env                        konfigurasi + password (tidak di git)
│   └── storage/                    log, cache, session, bukti bayar
└── .previous_release               dipakai untuk rollback
```

## 3. Inventaris server

### A. Jenkins (dipakai bersama dev dan prod)

| Atribut | Nilai |
|---|---|
| Hostname / IP | `svr-cicd` / `172.16.10.54:8080` |
| OS | Ubuntu 22.04 |
| User | `jenkins` (uid 110) |
| PHP default | 8.1.2 bawaan Ubuntu (**jangan diubah**) |
| Ditambahkan | `php8.3-cli` 8.3.37, Composer 2.11.3 (`/usr/local/bin/composer`), Node 20.20.2 + npm 10.8.2 |

### B. Server dev (sudah berjalan)

| Atribut | Nilai |
|---|---|
| Hostname / IP | `svr-ctc-dev` / `172.16.10.39` |
| OS | Ubuntu 22.04 |
| Program lain | `bausecssl`, `dtkar_dev`, `hr_report_dev` (PHP 8.1, Nginx, supervisor, Node 16). **Tidak boleh terganggu.** |
| PHP default | 8.1.34 (tetap) |
| Ditambahkan | `php8.3` + `php8.3-fpm` 8.3.37, `sqlsrv`/`pdo_sqlsrv` 5.12.0 |
| URL | `http://172.16.10.39:9119` |
| Folder / user deploy | `/var/www/itremainder` / `jenkins-itremainder` |
| Database | SQL Server `172.16.11.72:1433`, `db_itrem_dev` |

### C. Server production (isi sebelum mulai)

| Atribut | Nilai |
|---|---|
| Hostname / IP | `<HOST_PROD>` / `<IP_PROD>` |
| OS | dicek di P1 |
| Port aplikasi | `<PORT_PROD>` (pastikan belum dipakai, P1) |
| Folder | `/var/www/itremainder` (disarankan sama dengan dev) |
| User deploy | `jenkins-itremainder` (disarankan sama dengan dev) |
| Database | `<HOST_DB_PROD>:1433`, `<DB_PROD>`, user `<USER_DB_PROD>`. Database **dibuat oleh admin DB**; user harus boleh membuat tabel (`db_owner` / `db_ddladmin`). |

## 4. Aturan wajib selama setup

1. **Jangan `apt upgrade`.** Setelah repo baru ditambahkan, apt akan bilang "X packages can be upgraded"; abaikan. Upgrade bisa mengubah PHP 8.1 yang dipakai aplikasi lain.
2. **Selalu simulasi dulu** sebelum memasang paket:
   ```bash
   apt install -s <paket> | grep -E '^(Inst|Remv)'
   ```
   - ✅ Aman: hanya `Inst` paket baru, `php8.3-*`, `lib*`.
   - ⛔ Stop: ada `Remv`, `Inst php8.1-...`, atau service baru yang tidak diminta (`unattended-upgrades`, `packagekit`).
3. Layar **needrestart** (daftar service yang akan di-restart): pilih **Cancel**. Layar "Newer kernel available": tekan **OK**, jangan reboot. Reboot adalah keputusan admin/senior.
4. **Jangan ubah `php` default.** Semua perintah ITREM memanggil `php8.3` secara eksplisit.
5. Sebelum mengubah file konfigurasi: **backup** → ubah → `diff` → uji (`nginx -t` / `visudo -c`) → baru terapkan.
6. Jangan `chmod 777`. Jangan kirim isi `.env`, password, `APP_KEY`, atau private key ke chat, email, atau git.
7. Variabel shell (`F=...`, `B=...`) hanya berlaku di terminal tempat ia dibuat. Jalankan berurutan di terminal yang sama.

## 5. Checklist urutan besar

**J – Jenkins (svr-cicd)**: sudah selesai, cukup dicek
- [ ] J1 Cek tool build sebagai user `jenkins`
- [ ] J2 Kunci SSH Jenkins → server production

**P – Server production**
- [ ] P1 Cek kondisi awal
- [ ] P2 Backup `/etc/php` dan `/etc/nginx`
- [ ] P3 Kunci `php` ke versi lama
- [ ] P4 Tambah repo PHP 8.3 (manual)
- [ ] P5 Simulasi + pasang PHP 8.3 + FPM
- [ ] P6 Cek PHP lama tidak berubah
- [ ] P7 Driver ODBC 17
- [ ] P8 Ekstensi `sqlsrv` + `pdo_sqlsrv`
- [ ] P9 Uji jaringan + login database
- [ ] P10 User deploy + kunci SSH
- [ ] P11 Folder deploy + izin (ACL)
- [ ] P12 File `shared/.env`
- [ ] P13 Nginx vhost
- [ ] P14 Izin sudo reload `php8.3-fpm`
- [ ] P15 (opsional) Mount folder bukti bayar

**C – Job Jenkins production**
- [ ] C1 Buat job `itrem-prod`
- [ ] C2 Build Now + baca hasil per stage

**D – Setelah deploy pertama berhasil**
- [ ] D1 Verifikasi aplikasi + login
- [ ] D2 Cron scheduler
- [ ] D3 Queue worker
- [ ] D4 Aktifkan WhatsApp + email
- [ ] D5 Uji rollback
- [ ] D6 Bersihkan sisa build gagal

---

## 6. Bagian J – Jenkins (svr-cicd)

Tool sudah dipasang saat setup dev (2026-12-08). Langkah ini hanya memastikan semuanya masih ada.

### J1. Cek tool build

**Tujuan:** stage Install, Test, dan Build berjalan di svr-cicd sebagai user `jenkins`.

```bash
sudo -u jenkins bash -lc 'php8.3 -v | head -1; php8.3 /usr/local/bin/composer -V | head -1; node -v; npm -v; php -v | head -1'
```

| Bagian | Fungsi |
|---|---|
| `sudo -u jenkins` | Jalankan sebagai user yang menjalankan build |
| `bash -lc` | Shell login, PATH sama seperti saat build |

**Cek:** PHP 8.3.x, Composer 2.x, `v20.x`, `10.x`, dan `php` default tetap 8.1.2.

✅ **Jika sesuai:** lanjut J2.

❌ **Jika belum sesuai:** pasang ulang mengikuti P3–P5 (cukup `php8.3-cli` + ekstensi, tanpa FPM/sqlsrv), lalu Composer dan Node:
```bash
curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
php8.3 /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm /tmp/composer-setup.php

curl -fsSL https://deb.nodesource.com/setup_20.x -o /tmp/nodesource_setup.sh
bash /tmp/nodesource_setup.sh                       # ikut memasang gnupg, apt-transport-https
apt install -s nodejs | grep -E '^(Inst|Remv)'      # hanya "Inst nodejs"
apt install -y nodejs
```
Ekstensi untuk build dan tes: `php8.3-cli mbstring xml zip gd intl curl sqlite3 bcmath` + `unzip`. `php8.3-sqlite3` wajib, karena tes memakai SQLite di memori.

### J2. Kunci SSH Jenkins → server production

**Tujuan:** Jenkins bisa login ke server prod untuk upload paket dan menjalankan perintah deploy. Pakai kunci **terpisah** dari dev, supaya akses prod bisa dicabut tanpa mengganggu dev.

```bash
sudo -u jenkins -H ssh-keygen -t ed25519 -N "" \
  -C "jenkins-to-<HOST_PROD>-itrem" \
  -f /var/lib/jenkins/.ssh/itrem_prod_ed25519
sudo -u jenkins -H cat /var/lib/jenkins/.ssh/itrem_prod_ed25519.pub
```

| Bagian | Fungsi |
|---|---|
| `ssh-keygen` | Membuat pasangan kunci. File tanpa `.pub` = private key (tetap di Jenkins); `.pub` = public key (dipasang di prod, P10) |
| `-N ""` | Tanpa passphrase, karena dipakai otomatis oleh Jenkins |

**Cek:** `ls -l /var/lib/jenkins/.ssh/itrem_prod_ed25519*` menampilkan 2 file milik `jenkins`.

✅ **Jika sesuai:** simpan isi `.pub` untuk P10.

❌ **Jika belum sesuai:** pastikan folder `/var/lib/jenkins/.ssh` ada, milik `jenkins`, `chmod 700`.

---

## 7. Bagian P – Server production

Login ke server prod sebagai admin yang boleh `sudo`.

### P1. Cek kondisi awal (hanya membaca)

**Tujuan:** tahu apa yang sudah ada, supaya tidak menimpa program lain.

```bash
hostname; hostname -I
lsb_release -a
php -v; ls /etc/php/
systemctl list-units --type=service | grep -E 'fpm|nginx|apache|supervisor'
ls -l /etc/nginx/sites-enabled/
sudo ss -ltnp | grep -E ':<PORT_PROD> '
sudo ls -la /var/www/itremainder 2>/dev/null
id jenkins-itremainder
```

| Perintah | Fungsi |
|---|---|
| `ls /etc/php/` | Versi PHP yang terpasang (bisa lebih dari satu) |
| `ls -l sites-enabled/` | Website Nginx yang aktif (catat namanya) |
| `ss -ltnp` | Apakah port prod sudah dipakai |
| `ls /var/www/...` | Apakah folder deploy sudah ada atau berisi |

> `grep -r` **tidak mengikuti symlink**. Untuk mencari isi config Nginx, pakai `grep -R` atau cari di `/etc/nginx/sites-available/`.

✅ **Jika sesuai** (Ubuntu 22.04, Nginx, port kosong, folder kosong/tidak ada): lanjut P2.

❌ **Jika belum sesuai:**
- Bukan Ubuntu/Debian atau memakai Apache: perintahnya berbeda; konsultasi dulu.
- Port sudah dipakai: pilih port lain sebagai `<PORT_PROD>`.
- Folder sudah berisi aplikasi lain: pakai folder lain (misalnya `/var/www/itrem`), lalu sesuaikan `BASE` di Jenkinsfile dan semua perintah.
- PHP 8.3 sudah ada: lewati P4–P5, langsung cek di P6.

### P2. Backup konfigurasi

**Tujuan:** bisa kembali ke kondisi awal bila ada yang salah.

```bash
mkdir -p ~/cek-php
sudo tar -czf ~/cek-php/backup-etc-$(date +%F).tar.gz /etc/php /etc/nginx
dpkg -l | grep -E '^ii +php' > ~/cek-php/sebelum.txt
wc -l ~/cek-php/sebelum.txt
```
Di perintah `tar`, perhatikan **spasi** antara `/etc/php` dan `/etc/nginx`. `sebelum.txt` adalah daftar paket PHP sebelum instalasi.

**Cek:** `ls -lh ~/cek-php/` menampilkan file backup dan `sebelum.txt`.

❌ **Jika "Cannot stat":** periksa spasi antar path, lalu ulangi.

### P3. Kunci `php` ke versi lama

**Tujuan:** di Ubuntu, memasang PHP 8.3 otomatis memindahkan perintah `php` ke versi tertinggi (mode *auto*). Program lain yang memanggil `php` bisa rusak. Lewati langkah ini kalau belum ada PHP sama sekali.

```bash
for t in php phar phar.phar phpize php-config; do
  [ -e /usr/bin/${t}8.1 ] && sudo update-alternatives --set $t /usr/bin/${t}8.1
done
update-alternatives --display php | head -3
```
Ganti `8.1` kalau versi lamanya berbeda.

**Cek:** muncul `php - manual mode` dan `link currently points to /usr/bin/php8.1`.

❌ **Jika masih `auto mode`:** ulangi perintah, dan pastikan `/usr/bin/php8.1` ada (`ls /usr/bin/php*`).

### P4. Tambah repo PHP 8.3 (cara manual)

**Tujuan:** Ubuntu 22.04 tidak menyediakan PHP 8.3; repo ondrej yang menyediakannya.

**Cek dulu:** `ls /etc/apt/sources.list.d/`. Kalau sudah ada repo ondrej/sury, **lewati P4**.

> **Kenapa manual?** `add-apt-repository` sering tidak ada di Ubuntu server. Memasang `software-properties-common` ikut membawa 50 lebih paket, termasuk `unattended-upgrades` (server meng-update dirinya sendiri setiap hari) dan `packagekit`. Cara manual cukup 2 file, tanpa paket tambahan.

```bash
sudo mkdir -p /etc/apt/keyrings
sudo curl -fsSL 'https://keyserver.ubuntu.com/pks/lookup?op=get&search=0x14AA40EC0831756756D7F66C4F4EA0AAE5267A6C' -o /etc/apt/keyrings/ondrej-php.asc
head -1 /etc/apt/keyrings/ondrej-php.asc
echo "deb [signed-by=/etc/apt/keyrings/ondrej-php.asc] https://ppa.launchpadcontent.net/ondrej/php/ubuntu jammy main" | sudo tee /etc/apt/sources.list.d/ondrej-php.list
sudo apt update
apt-cache policy php8.3-cli | head -3
```

| Bagian | Fungsi |
|---|---|
| `.asc` | Kunci tanda tangan repo; apt memverifikasi bahwa paket asli |
| `signed-by` | Kunci hanya berlaku untuk repo ini |
| `jammy` | Nama kode Ubuntu 22.04 (ganti kalau versinya lain) |
| `apt update` | Hanya memperbarui daftar paket; tidak memasang apa pun |

**Cek:**
- `head -1` menampilkan `-----BEGIN PGP PUBLIC KEY BLOCK-----`.
- `apt update` memuat baris ondrej tanpa error `NO_PUBKEY`.
- `apt-cache policy` menampilkan `Candidate: 8.3.x`.

✅ **Jika sesuai:** lanjut P5. Abaikan "X packages can be upgraded".

❌ **Jika belum sesuai:**
- `NO_PUBKEY` / `not signed`: kuncinya salah. Hapus file `.asc` dan `.list`, lalu ulangi.
- Timeout: server butuh proxy internet; tanyakan admin jaringan.

### P5. Simulasi + pasang PHP 8.3 + FPM

**Tujuan:** PHP 8.3 (CLI untuk artisan, FPM untuk web) berjalan berdampingan dengan PHP lama.

```bash
PKG="php8.3-fpm php8.3-cli php8.3-mbstring php8.3-xml php8.3-zip php8.3-gd php8.3-intl php8.3-curl php8.3-bcmath php8.3-sqlite3 php8.3-dev unixodbc-dev"
apt install -s $PKG | grep -E '^(Inst|Remv)'
```
- `php8.3-dev` dan `unixodbc-dev` dibutuhkan untuk kompilasi sqlsrv (P8).
- **Tanpa `php-pear`**: paket itu menarik paket meta `php-*` yang bisa memasang versi PHP terbaru lain.

**Cek simulasi:**

| Hasil | Arti |
|---|---|
| `Inst php8.3-*`, `php-common`, `unixodbc-dev`, `lib*` | ✅ Aman |
| `Inst libgd3 [2.3.0] (2.3.3 ...)` | ✅ Wajar: upgrade kecil library gambar |
| `Remv`, `Inst php8.1-*`, `Inst php8.4-*` / `php8.5-*` | ⛔ Stop |

✅ **Jika simulasi aman:**
```bash
sudo apt install -y $PKG
sudo systemctl enable --now php8.3-fpm
```
Saat layar needrestart muncul, pilih **Cancel**.

❌ **Jika simulasi tidak aman:** jangan pasang. Simpan hasil simulasi, lalu konsultasikan.

### P6. Cek PHP lama tidak berubah

```bash
php -v | head -1
php8.3 -v | head -1
systemctl is-active php8.1-fpm php8.3-fpm
ls /run/php/
dpkg -l | grep -E '^ii +php8\.1' | diff <(grep php8.1 ~/cek-php/sebelum.txt) - && echo "Paket 8.1 SAMA"
```

| Cek | Hasil benar |
|---|---|
| `php -v` | **Tetap** versi lama |
| `php8.3 -v` | 8.3.x |
| `is-active` | `active` `active` |
| `/run/php/` | `php8.1-fpm.sock` dan `php8.3-fpm.sock` |
| `diff` | `Paket 8.1 SAMA` |

❌ **Jika belum sesuai:**
- `php -v` berubah jadi 8.3: ulangi P3.
- Paket 8.1 berubah: hentikan, laporkan ke admin, bandingkan dengan `sebelum.txt`.
- `php8.3-fpm` inactive: `sudo journalctl -u php8.3-fpm -n 30`.

### P7. Driver ODBC 17 untuk SQL Server

**Tujuan:** PHP butuh driver Microsoft untuk bicara ke SQL Server. Pakai versi **17**; versi 18 mewajibkan enkripsi, dan koneksi ke SQL Server 2016 tanpa sertifikat akan gagal.

**Cek dulu:** `odbcinst -q -d`. Kalau sudah ada `[ODBC Driver 17 for SQL Server]`, **lewati P7**.

```bash
curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | sudo gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg
curl -fsSL https://packages.microsoft.com/config/ubuntu/$(lsb_release -rs)/prod.list | sudo tee /etc/apt/sources.list.d/mssql-release.list
sudo apt update
sudo ACCEPT_EULA=Y apt install -s msodbcsql17 | grep -E '^(Inst|Remv)'
sudo ACCEPT_EULA=Y apt install -y msodbcsql17
```

**Cek:** `odbcinst -q -d` menampilkan `[ODBC Driver 17 for SQL Server]`.

❌ **Jika `gpg` belum ada:** simulasikan dulu `apt install -s gpg`.

### P8. Ekstensi `sqlsrv` + `pdo_sqlsrv` untuk PHP 8.3

**Tujuan:** Laravel dengan `DB_CONNECTION=sqlsrv` butuh `pdo_sqlsrv`. Ekstensi dikompilasi dengan `phpize8.3`, supaya pasti masuk ke PHP 8.3 dan bukan ke PHP lama.

```bash
apt install -s build-essential | grep -E '^(Inst|Remv)'
sudo apt install -y build-essential          # bila belum ada
mkdir -p ~/build-sqlsrv && cd ~/build-sqlsrv
for e in sqlsrv pdo_sqlsrv; do
  curl -fsSLO https://pecl.php.net/get/$e-5.12.0.tgz
  tar -xzf $e-5.12.0.tgz
  (cd $e-5.12.0 && phpize8.3 && ./configure --with-php-config=/usr/bin/php-config8.3 && make -j"$(nproc)")
done
ls -l */.libs/*.so
```

> **Diketahui di dev:** `make` bisa berhenti dengan `libltdl.la is not a valid libtool archive`. Ini **tidak masalah**: file `.so` sudah jadi (sekitar 420 KB). Lanjutkan dengan pemasangan manual di bawah.

```bash
EXT=$(php-config8.3 --extension-dir); echo $EXT
sudo install -m 644 sqlsrv-5.12.0/.libs/sqlsrv.so pdo_sqlsrv-5.12.0/.libs/pdo_sqlsrv.so "$EXT"/
ldd "$EXT"/pdo_sqlsrv.so | grep -E 'odbc|not found'
printf "; priority=20\nextension=sqlsrv.so\n"     | sudo tee /etc/php/8.3/mods-available/sqlsrv.ini
printf "; priority=30\nextension=pdo_sqlsrv.so\n" | sudo tee /etc/php/8.3/mods-available/pdo_sqlsrv.ini
sudo phpenmod -v 8.3 sqlsrv pdo_sqlsrv
sudo systemctl restart php8.3-fpm
```

**Cek:**

| Perintah | Hasil benar |
|---|---|
| `php8.3 -m \| grep -i sqlsrv` | `pdo_sqlsrv` dan `sqlsrv` |
| `php8.1 -m \| grep -ci sqlsrv` | `0` (PHP lama tidak disentuh) |
| `ldd` | `libodbc` ditemukan, tidak ada `not found` |
| `systemctl is-active php8.3-fpm` | `active` |

❌ **Jika belum sesuai:**
- `ldd` menampilkan `not found`: paket `unixodbc` belum terpasang (P5).
- File `.so` tidak ada: lihat error pertama dari `configure`/`make`.

### P9. Uji jaringan + login database

**Tujuan:** memastikan server bisa login ke database **sebelum** Jenkins menjalankan `migrate`.

```bash
nc -zv <HOST_DB_PROD> 1433
read -s -p "Password DB: " DBPASS; echo; export DBPASS
php8.3 -r 'new PDO("sqlsrv:Server=<HOST_DB_PROD>,1433;Database=<DB_PROD>", "<USER_DB_PROD>", getenv("DBPASS")); echo "KONEKSI OK\n";'
unset DBPASS
```

| Bagian | Fungsi |
|---|---|
| `nc -zv` | Apakah port 1433 terbuka dari server ini |
| `read -s` | Password tidak tampil di layar dan tidak masuk history |
| `unset` | Menghapus password dari memori terminal |

**Cek:** `nc` menampilkan `succeeded`, dan PHP menampilkan `KONEKSI OK`.

❌ **Jika belum sesuai:**
- `nc` timeout: firewall; minta admin jaringan membuka port 1433.
- `Login failed for user '<...>'`: nama user/password salah. Jangan menulis tanda `< >` secara harfiah.
- `Cannot open database`: database belum dibuat, atau user tidak punya akses.

### P10. User deploy + kunci SSH dari Jenkins

**Tujuan:** menyiapkan user khusus yang dipakai Jenkins untuk deploy (bukan admin, bukan root).

```bash
id jenkins-itremainder || sudo adduser --disabled-password --gecos "" jenkins-itremainder
sudo install -d -m 700 -o jenkins-itremainder -g jenkins-itremainder /home/jenkins-itremainder/.ssh
sudo nano /home/jenkins-itremainder/.ssh/authorized_keys     # tempel SATU baris isi itrem_prod_ed25519.pub (J2)
sudo chown jenkins-itremainder:jenkins-itremainder /home/jenkins-itremainder/.ssh/authorized_keys
sudo chmod 600 /home/jenkins-itremainder/.ssh/authorized_keys
```

Uji dari **svr-cicd** (saat pertama kali, ketik `yes` untuk menyimpan host key):
```bash
sudo -u jenkins ssh -i /var/lib/jenkins/.ssh/itrem_prod_ed25519 \
  -o IdentitiesOnly=yes jenkins-itremainder@<IP_PROD> 'hostname && id'
```

**Cek:** muncul `<HOST_PROD>` dan `uid=...(jenkins-itremainder)`.

❌ **Jika `Permission denied (publickey)`:** cek isi `authorized_keys` (satu baris utuh), izin `.ssh` 700 dan `authorized_keys` 600, serta pemiliknya.

### P11. Folder deploy + izin

**Tujuan:** user deploy dan web (`www-data`) sama-sama bisa menulis `storage`. Tanpa ini muncul error 500 "Permission denied" pada log atau cache.

```bash
dpkg -l acl | grep ^ii     # kosong -> simulasi lalu: sudo apt install -y acl
sudo usermod -aG www-data jenkins-itremainder
B=/var/www/itremainder
sudo mkdir -p $B/releases $B/shared/storage/app/public $B/shared/storage/framework/{cache,sessions,views} $B/shared/storage/logs
sudo chown jenkins-itremainder:www-data $B
sudo chmod 2750 $B
sudo chown -R jenkins-itremainder:www-data $B/releases $B/shared
sudo chmod -R 2775 $B/shared/storage
sudo setfacl -R  -m u:www-data:rwX -m u:jenkins-itremainder:rwX $B/shared/storage
sudo setfacl -dR -m u:www-data:rwX -m u:jenkins-itremainder:rwX $B/shared/storage
```

| Perintah | Fungsi |
|---|---|
| `usermod -aG` | Memasukkan user deploy ke grup web |
| `chmod 2750 $B` | Folder utama tertutup untuk user lain. Angka `2` (setgid) membuat file baru otomatis ikut grup `www-data` |
| `setfacl -R` | Izin tulis untuk file yang sudah ada |
| `setfacl -dR` | Izin **default** untuk file baru (misalnya log harian) |

**Cek:** `sudo getfacl $B/shared/storage/logs | grep www-data` menampilkan `user:www-data:rwx` dan `default:user:www-data:rwx`.

> Admin biasa akan mendapat `Permission denied` saat `cd` ke folder ini, dan itu **disengaja**. Untuk melihat isinya, pakai `sudo ls -la /var/www/itremainder`, atau masuk sebagai user deploy dengan `sudo -iu jenkins-itremainder` (keluar dengan `exit`). Jangan membuka izinnya dengan `chmod o+rx` atau `777`.

### P12. File `shared/.env`

**Tujuan:** konfigurasi dan password hanya ada di server, tidak lewat git atau Jenkins.

**Cara membuat:**
- **Pilihan A**, dari paket build. Bisa dipakai setelah ada minimal satu build yang sampai tahap Upload, karena file `.tar.gz` ada di `releases/`:
  ```bash
  sudo -u jenkins-itremainder bash -c 'tar -xzOf /var/www/itremainder/releases/itrem-<N>.tar.gz ./.env.example > /var/www/itremainder/shared/.env'
  ```
- **Pilihan B**, salin isi `.env.example` dari project (di VS Code: `Ctrl+A`, `Ctrl+C`), lalu buka file dan tempel (klik kanan / `Shift+Insert`):
  ```bash
  sudo -u jenkins-itremainder nano /var/www/itremainder/shared/.env
  ```
- **Jangan** menyalin `.env` dari PC, karena isinya `APP_ENV=local` dan `APP_DEBUG=true`.

**Baris yang diubah dari `.env.example`:**

| Baris | Nilai | Catatan |
|---|---|---|
| `APP_ENV` | `production` | |
| `APP_KEY` | dibuat otomatis (di bawah) | |
| `APP_DEBUG` | `false` | |
| `APP_URL` | `http://<IP_PROD>:<PORT_PROD>` | |
| `LOG_STACK` / `LOG_LEVEL` | `daily` / `warning` | |
| `DB_CONNECTION` | `sqlsrv` | **bukan** `sqlsvr` |
| `DB_HOST` | `<HOST_DB_PROD>` | hapus tanda `#` |
| `DB_PORT` | `1433` | **bukan** `1443` |
| `DB_DATABASE` / `DB_USERNAME` | `<DB_PROD>` / `<USER_DB_PROD>` | |
| `DB_PASSWORD` | `'<password>'` | kutip **tunggal** |
| `BAUSEC_URL` / `BAUSEC_APP_NAME` | sama dengan dev | **wajib**; tanpa ini tidak ada yang bisa login |

Biarkan dulu `MAIL_MAILER=log`, `WHATSAPP_*` kosong, dan `INVOICE_DISK=local`. Ketiganya diisi di D4/P15 setelah aplikasi berjalan.

> ⚠️ **Jangan salin `INVOICE_SHARE_PATH='\\172.16.10.24\...'` dari `.env` PC.** Linux tidak mengenal path Windows. Di server, nilainya harus folder mount (P15), misalnya `/mnt/SYSTEM`. Kalau salah, upload gagal dengan pesan "penyimpanan bukti bayar tidak bisa diakses (invoice_share)" (terjadi di dev 2026-12-08).

Tips nano: `Ctrl+W` cari, `Alt+U` undo, `Ctrl+O` simpan, `Ctrl+X` keluar. Kalau `Alt` tidak berfungsi, tekan `Esc` lalu hurufnya.

**APP_KEY** (dibuat tanpa tampil di layar):
```bash
F=/var/www/itremainder/shared/.env
KEY=$(php8.3 -r 'echo "base64:".base64_encode(random_bytes(32));')
sudo grep -q '^APP_KEY' $F && sudo sed -i "s#^APP_KEY.*#APP_KEY=$KEY#" $F || echo "APP_KEY=$KEY" | sudo tee -a $F >/dev/null
unset KEY
```
> `APP_KEY` **jangan diganti** setelah aplikasi dipakai, karena session dan data terenkripsi jadi tidak terbaca.

**Izin:**
```bash
sudo chown jenkins-itremainder:www-data $F
sudo chmod 640 $F
```

**Cek** (hasilnya aman dikirim, tanpa rahasia):
```bash
sudo ls -l $F
sudo grep -E '^(APP_ENV|APP_DEBUG|APP_URL|DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE)=' $F
sudo grep -cE '^APP_KEY=base64:.+' $F
sudo grep -cE '^BAUSEC_URL=.+' $F
```
Hasil benar:
- `-rw-r----- 1 jenkins-itremainder www-data`;
- `APP_ENV=production`, `APP_DEBUG=false`, `DB_CONNECTION=sqlsrv`, `DB_PORT=1433`;
- angka `1` dan `1`.

❌ **Jika belum sesuai:**
- Salah ketik `DB_CONNECTION` / `DB_PORT`:
  ```bash
  sudo sed -i 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlsrv/; s/^DB_PORT=.*/DB_PORT=1433/' $F
  ```
- `sed: no input files`: variabel `F` belum dibuat di terminal ini.
- Pemilik berubah jadi `root`: ulangi `chown` dan `chmod`.

### P13. Nginx vhost

**Tujuan:** Nginx melayani `current/public` lewat PHP 8.3 di port prod.

**Cek dulu:** `sudo grep -Rn "<PORT_PROD>\|itremainder" /etc/nginx/`. Kalau sudah ada file untuk itremainder, backup lalu ubah. Kalau belum ada, buat baru.

**Buat baru** di `sudo nano /etc/nginx/sites-available/itremainder`:
```nginx
server {
    listen <IP_PROD>:<PORT_PROD>;
    server_name _;

    root /var/www/itremainder/current/public;
    index index.php index.html;

    access_log /var/log/nginx/itremainder_access.log;
    error_log /var/log/nginx/itremainder_error.log;

    client_max_body_size 20M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```
Lalu aktifkan:
```bash
sudo ln -s /etc/nginx/sites-available/itremainder /etc/nginx/sites-enabled/itremainder
```

**Ubah file yang sudah ada** (yang dilakukan di dev):
```bash
sudo cp /etc/nginx/sites-available/itremainder ~/cek-php/itremainder.nginx.bak
sudo sed -i 's#php8.1-fpm.sock#php8.3-fpm.sock#' /etc/nginx/sites-available/itremainder
sudo sed -i '/fastcgi_pass unix:\/run\/php\/php8.3-fpm.sock;/a\        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;\n        fastcgi_param DOCUMENT_ROOT $realpath_root;' /etc/nginx/sites-available/itremainder
diff ~/cek-php/itremainder.nginx.bak /etc/nginx/sites-available/itremainder
```

| Bagian | Fungsi |
|---|---|
| `php8.3-fpm.sock` | ITREM **wajib** PHP 8.3; dengan 8.1 aplikasi error 500 |
| `$realpath_root` | PHP memakai path asli release, bukan symlink `current`, sehingga release baru langsung terbaca |
| `deny .*` | File tersembunyi seperti `.env` tidak bisa diunduh |

**Terapkan:**
```bash
sudo nginx -t && sudo systemctl reload nginx
sudo ufw status            # bila active: sudo ufw allow <PORT_PROD>/tcp
```

**Cek:**
- `nginx -t` menampilkan `syntax is ok` dan `test is successful`.
- `systemctl is-active nginx` menampilkan `active`.
- `curl -s -o /dev/null -w "%{http_code}\n" http://<IP_PROD>:<PORT_PROD>/` menghasilkan `404`. Ini **wajar** sebelum deploy pertama, karena `current` belum ada.

❌ **Jika `nginx -t` gagal:** jangan reload. Kembalikan backup:
```bash
sudo cp ~/cek-php/itremainder.nginx.bak /etc/nginx/sites-available/itremainder
```
Reload hanya berjalan kalau tes lolos (`&&`), dan situs lain tidak terputus.

### P14. Izin sudo reload `php8.3-fpm`

**Tujuan:** pipeline boleh me-reload `php8.3-fpm` tanpa password, dan **hanya** itu. File sudoers yang salah bisa membuat `sudo` tidak bisa dipakai sama sekali, jadi divalidasi dulu sebelum dipasang.

```bash
sudo ls /etc/sudoers.d/
echo 'jenkins-itremainder ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm' > ~/cek-php/itrem-php83.sudo
sudo visudo -cf ~/cek-php/itrem-php83.sudo
sudo install -o root -g root -m 440 ~/cek-php/itrem-php83.sudo /etc/sudoers.d/jenkins-itremainder-php83
sudo visudo -c
```

| Perintah | Fungsi |
|---|---|
| File baru terpisah | File sudoers lama (misalnya untuk php8.1) tidak diubah |
| `visudo -cf` | Validasi file baru **sebelum** masuk sistem |
| `install -m 440` | Pemilik root, hanya bisa dibaca; sudo mengabaikan file yang izinnya salah |
| `visudo -c` | Validasi seluruh konfigurasi sudo |

**Cek:**
```bash
sudo -u jenkins-itremainder sudo -n /usr/bin/systemctl reload php8.3-fpm && echo SUDO OK
```
Hasilnya harus `SUDO OK`.

❌ **Jika belum sesuai:**
- `parsed OK` tidak muncul: jangan dipasang; perbaiki isi file.
- Path `systemctl` berbeda (cek dengan `command -v systemctl`): sesuaikan isi file.

### P15. (Opsional) Mount folder bukti bayar

> **Di dev (svr-ctc-dev) mount sudah dibuat admin** di `/mnt/SYSTEM` (`//172.16.10.24/it/IT INFRA/All Tagihan/SYSTEM`, cifs `vers=3.0`, akun layanan `it.rem`, `uid=1002` (jenkins-itremainder), `gid=33` (www-data), `file_mode=0664`, `dir_mode=0775`). Uji tulis `www-data` OK, dan `.env` memakai `INVOICE_SHARE_PATH=/mnt/SYSTEM`. Di prod, **cek dulu** apakah mount serupa sudah ada (`findmnt -t cifs`) sebelum membuat yang baru; kalau sudah ada, cukup jalankan uji tulis di bawah, lalu isi `.env`.

**Tujuan:** bukti bayar disimpan di share `\\172.16.10.24\it\IT INFRA\All Tagihan\SYSTEM`. Linux tidak bisa memakai path `\\...`, jadi share di-mount menjadi folder biasa. Langkah ini boleh dikerjakan **setelah** aplikasi berjalan; sementara itu pakai `INVOICE_DISK=local`.

```bash
apt install -s cifs-utils | grep -E '^(Inst|Remv)'
sudo apt install -y cifs-utils
sudo mkdir -p /mnt/itrem-tagihan
sudo nano /etc/cifs-itrem          # username=..., password=..., domain=...
sudo chmod 600 /etc/cifs-itrem
id -u www-data; id -g www-data     # biasanya 33 / 33
echo '//172.16.10.24/it/IT\040INFRA/All\040Tagihan/SYSTEM /mnt/itrem-tagihan cifs credentials=/etc/cifs-itrem,uid=33,gid=33,file_mode=0660,dir_mode=0770,vers=3.0,_netdev,nofail 0 0' | sudo tee -a /etc/fstab
sudo mount -a
```

**Cek:**
```bash
sudo -u www-data touch /mnt/itrem-tagihan/.uji-itrem && sudo -u www-data rm /mnt/itrem-tagihan/.uji-itrem && echo "SHARE OK"
```

✅ **Jika sesuai:** di `.env`, isi `INVOICE_DISK=invoice_share` dan `INVOICE_SHARE_PATH=/mnt/itrem-tagihan`, lalu jalankan perintah [setelah ubah `.env`](#10-perawatan).

❌ **Jika belum sesuai:**
- `mount error(13)`: user, password, atau domain salah.
- `mount error(95)`: ganti `vers=3.0` menjadi `vers=2.1`.

---

## 8. Bagian C – Job Jenkins production

### C1. Buat job `itrem-prod`

**Tujuan:** job prod **terpisah** dari job dev (`IT-Reminder`), supaya deploy ke prod hanya terjadi saat sengaja dijalankan.

1. Jenkins → **New Item** → nama `itrem-prod` → **Pipeline** → OK.
2. Isi **Definition** dengan *Pipeline script*. Tempel Jenkinsfile terbaru dari `plan/deploy-jenkins.md`, lalu ubah bagian `environment`:
   ```groovy
   REMOTE     = 'jenkins-itremainder@<IP_PROD>'
   SSH_KEY    = '/var/lib/jenkins/.ssh/itrem_prod_ed25519'
   SSH        = 'ssh -i /var/lib/jenkins/.ssh/itrem_prod_ed25519 -o IdentitiesOnly=yes -o BatchMode=yes'
   BASE       = '/var/www/itremainder'
   HEALTH_URL = 'http://<IP_PROD>:<PORT_PROD>/up'
   ```
3. Pastikan Jenkinsfile sudah memuat 2 perbaikan dari dev:
   - **tidak ada** baris `php8.3 artisan storage:link --relative --force`;
   - paket ditulis ke `"/tmp/$RELEASE.tar.gz"` (di `tar`, `ls`, `scp`, dan `post always`).
4. Baris `credentialsId: 'github-itrem',` boleh dihapus kalau credential itu tidak ada; clone memakai kunci SSH user `jenkins`.
5. Setiap baris `EOF` **harus** menempel di kolom paling kiri, tanpa spasi.
6. **Jangan** aktifkan Poll SCM atau webhook untuk prod. Deploy prod selalu manual.
7. Save.

**Perbedaan dev dan prod:**

| Bagian | Dev (`IT-Reminder`) | Prod (`itrem-prod`) |
|---|---|---|
| Server | `172.16.10.39` | `<IP_PROD>` |
| Kunci SSH | `itremainder_ed25519` | `itrem_prod_ed25519` |
| Health URL | `http://172.16.10.39:9119/up` | `http://<IP_PROD>:<PORT_PROD>/up` |
| Database | `db_itrem_dev` | `<DB_PROD>` |
| Pemicu | manual (boleh otomatis nanti) | **selalu manual** |
| WhatsApp | kosong saat uji | grup asli (D4) |
| Sebelum build | – | backup DB ([Perawatan](#10-perawatan)) |

### C2. Build Now + membaca hasil

Jalankan `itrem-prod` → **Build Now**, lalu buka **Console Output**.

**Hasil yang diharapkan per stage:**

| Stage | Harapan |
|---|---|
| Checkout | Commit terbaru `main` |
| Install | PHP 8.3.x, `composer install`, `npm ci` menampilkan "added ... packages" |
| Test | `Tests: 177 passed` (angkanya bisa bertambah), typecheck bersih |
| Build & Package | `built in ...`, paket sekitar 14 MB di `/tmp` |
| Upload | Tanpa error |
| Prepare Release | PHP 8.3.x, `migrate` ("Nothing to migrate" atau daftar DONE), `optimize` DONE |
| Activate | `Aktif: releases/itrem-N` |
| Health Check | `Percobaan 1: HTTP 200` |
| Cleanup | Daftar release (maksimal 5) |
| Akhir | `Finished: SUCCESS` |

**Jika gagal, lihat stage terakhir.** Semua error di bawah pernah terjadi di dev:

| Stage / pesan | Penyebab → tindakan |
|---|---|
| Checkout: `Warning: CredentialId "github-itrem" could not be found` | Hanya peringatan. Hapus baris `credentialsId`, atau buat credential-nya |
| Install: `composer: not found` / `php8.3: not found` | Tool belum ada di Jenkins → J1 |
| Install: `ext-xxx` missing | Pasang `php8.3-xxx` di svr-cicd |
| Test: tes gagal | Bug di kode. Perbaiki di dev, push, build ulang. **Jangan lewati tes** |
| Build & Package: `tar: .: file changed as we read it` | Paket ditulis di folder yang sedang diarsip. Pakai versi `/tmp/$RELEASE.tar.gz` |
| Upload: `Permission denied (publickey)` | Kunci SSH → P10 |
| Prepare: `shared/.env belum ada` | P12 |
| Prepare: `To enable support for relative links, please install the symfony/filesystem package` | Hapus baris `storage:link`; ITREM tidak memerlukannya |
| Prepare: `migrate` gagal, `Login failed` / `Database connection [sqlsvr] not configured` | `DB_*` di `.env` salah, atau hak user DB kurang → P9, P12 |
| Activate: `sudo: a password is required` | P14 |
| Health Check: HTTP 500 | Lihat log ([Perawatan](#10-perawatan)). Umumnya socket Nginx masih php8.1 (P13), `APP_KEY` kosong (P12), atau izin storage (P11) |
| Health Check: HTTP 502 | `php8.3-fpm` mati atau socket salah |
| Health Check: HTTP 000 | Port, firewall, atau Nginx (P13) |

**Rollback otomatis:**
- Gagal **sebelum** Activate: muncul "Release ini belum aktif, tidak perlu rollback". Aplikasi yang sedang jalan tidak tersentuh.
- Gagal **sesudah** Activate: muncul "Rollback ke releases/itrem-<N-1>".

> ⚠️ Rollback **tidak** membatalkan `migrate` database.

---

## 9. Bagian D – Setelah deploy pertama berhasil

### D1. Verifikasi aplikasi

```bash
sudo -iu jenkins-itremainder
cd /var/www/itremainder
readlink current
ls -lt releases/
ls -l current/.env current/storage
cd current
php8.3 artisan about --only=environment
php8.3 artisan migrate:status | tail -5
exit
```

| Cek | Hasil benar |
|---|---|
| `readlink` | `releases/itrem-N` |
| `.env` / `storage` | Symlink ke `shared/` |
| `about` | `production`, debug OFF, URL benar |
| `migrate:status` | Semua `Ran` |
| Browser | `http://<IP_PROD>:<PORT_PROD>` menampilkan halaman login; login dengan NIK + password Bausec berhasil |

❌ **Jika tidak bisa login:** cek `BAUSEC_URL` di `.env` dan log aplikasi.

### D2. Cron scheduler

**Tujuan:** cron menjalankan `schedule:run` setiap menit, lalu Laravel memutuskan tugas mana yang waktunya tiba. Tanpa cron **tidak ada reminder**. Jadwalnya (dari `routes/console.php`):

| Tugas | Jadwal | Fungsi |
|---|---|---|
| `reminders:check` | Harian, jam dari **Settings → Umum** (bawaan 09:00 WIB) | Membuat antrean pesan WhatsApp untuk item yang jatuh tempo |
| `whatsapp:health` | Tiap 5 menit | Cek koneksi WhatsApp, kirim email peringatan bila terputus |
| `attachments:purge` | Harian 00:00 | Hapus permanen bukti bayar yang lewat masa simpan |

**Kenapa `/etc/cron.d/` dan user `www-data`:**
- File di `/etc/cron.d/` dibuat dengan satu perintah: tanpa editor dan tanpa pilihan editor saat pertama kali. Mudah dilihat (`cat`), di-backup, dan dihapus.
- Dijalankan sebagai `www-data`, user yang sama dengan PHP-FPM. Log dan cache yang dibuat scheduler tetap bisa ditulis oleh web, dan sebaliknya.
- Output disimpan ke `scheduler.log`, sehingga bisa dicek apakah cron benar-benar berjalan. Dengan `>> /dev/null`, kegagalan tidak terlihat.

**1. Cek dulu (hanya membaca), supaya tidak dobel:**
```bash
ls /etc/cron.d/
sudo crontab -u www-data -l
test -f /var/www/itremainder/current/artisan && echo "CURRENT OK"
```
- `/etc/cron.d/` belum berisi `itrem-scheduler`.
- `crontab -l` menampilkan `no crontab for www-data`, atau isinya tidak memuat `schedule:run` ITREM.
- Hasil `CURRENT OK` berarti deploy pertama sudah berhasil.

**2. Uji manual sekali** (sebagai `www-data`, persis seperti yang akan dijalankan cron):
```bash
sudo -u www-data /usr/bin/php8.3 /var/www/itremainder/current/artisan schedule:list
sudo -u www-data /usr/bin/php8.3 /var/www/itremainder/current/artisan schedule:run
```
- `schedule:list` menampilkan 3 tugas di atas beserta waktu berikutnya.
- `schedule:run` menampilkan `Running [...]` atau `No scheduled commands are ready to run.`; keduanya normal. Yang **tidak** boleh muncul adalah `Permission denied` atau error.

**3. Pasang cron:**
```bash
echo '* * * * * www-data cd /var/www/itremainder/current && /usr/bin/php8.3 artisan schedule:run >> /var/www/itremainder/shared/storage/logs/scheduler.log 2>&1' | sudo tee /etc/cron.d/itrem-scheduler
sudo chmod 644 /etc/cron.d/itrem-scheduler
cat /etc/cron.d/itrem-scheduler
```

| Bagian | Fungsi |
|---|---|
| `* * * * *` | Setiap menit |
| `www-data` | User yang menjalankan. Di `/etc/cron.d/` kolom user **wajib** ada; ini berbeda dari `crontab -e` |
| `cd .../current` | Selalu memakai release yang sedang aktif, termasuk setelah deploy atau rollback |
| `/usr/bin/php8.3` | Path lengkap. Cron tidak memakai PATH login, dan `php` biasa adalah 8.1 |
| `>> .../scheduler.log 2>&1` | Output dan error ditulis ke log di `shared/storage` |
| `chmod 644` | File cron harus milik root dan tidak boleh bisa ditulis orang lain; kalau tidak, cron mengabaikannya |

> Nama file di `/etc/cron.d/` **tidak boleh mengandung titik** (misalnya `itrem.cron`), karena cron mengabaikannya. Pakai `itrem-scheduler`.

**4. Cek** (tunggu 2 menit):
```bash
systemctl is-active cron
sudo tail -5 /var/www/itremainder/shared/storage/logs/scheduler.log
grep CRON /var/log/syslog | grep schedule:run | tail -3
```

| Cek | Hasil benar |
|---|---|
| `is-active cron` | `active` |
| `scheduler.log` | Bertambah setiap menit: `No scheduled commands are ready to run.` atau `Running [...whatsapp:health]` |
| `syslog` | Baris `(www-data) CMD (cd /var/www/itremainder/current && ...)` setiap menit |

✅ **Jika sesuai:** lanjut D3. Kalau log sudah terbukti jalan dan tidak ingin file log bertambah (sekitar 2–3 MB per bulan), arahkan output ke `/dev/null`:
```bash
sudo sed -i 's#>> /var/www/itremainder/shared/storage/logs/scheduler.log#>> /dev/null#' /etc/cron.d/itrem-scheduler
```

❌ **Jika belum sesuai:**

| Gejala | Penyebab → tindakan |
|---|---|
| `scheduler.log` tidak pernah muncul, syslog kosong | `cron` tidak aktif (`sudo systemctl enable --now cron`), izin file bukan 644/root, nama file mengandung titik, atau baris cron tidak diakhiri baris baru (ulangi langkah 3) |
| `scheduler.log` berisi `Could not open input file: artisan` | `current` belum ada; deploy pertama belum berhasil |
| `Permission denied` ke `storage` | ACL belum benar → P11 |
| `reminders:check` tidak berjalan di jam yang diharapkan | Cek jam di **Settings → Umum** dan `schedule:list`; zona waktu Asia/Jakarta |

**Menghentikan scheduler** (misalnya bila dev dan prod berbagi database):
```bash
sudo rm /etc/cron.d/itrem-scheduler
```

> ⚠️ Kalau dev dan prod memakai **database yang sama**, scheduler hanya boleh aktif di **salah satu** server. Kalau tidak, cek WhatsApp, email peringatan, dan purge berjalan dobel.

> Jangan memakai `crontab -u www-data -e` **sekaligus** dengan file `/etc/cron.d/itrem-scheduler`, karena scheduler akan berjalan dua kali setiap menit.

### D3. Queue worker (systemd)

**Tujuan:** mengambil job dari tabel `jobs` (kirim WhatsApp dan email).

Buat file dengan `sudo nano /etc/systemd/system/itrem-queue.service`:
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
Lalu aktifkan:
```bash
sudo systemctl daemon-reload
sudo systemctl enable --now itrem-queue
```

**Cek:** `systemctl status itrem-queue` menampilkan `active (running)`. Setiap deploy, `queue:restart` membuat worker berhenti, lalu systemd menyalakannya lagi dengan kode baru.

❌ **Jika belum sesuai:** `journalctl -u itrem-queue -n 50`

### D4. Aktifkan WhatsApp + email

**Mencari ID grup:**
1. Lihat `WHATSAPP_GROUP_ID` di `.env` dev, atau di **Settings → Umum**.
2. Atau lewat Swagger: buka `{WHATSAPP_API_URL}/api-docs` → **Authorize** (`x-api-key`) → `GET /client/getChats/{sessionId}`. Cari `"isGroup": true`, lalu ambil `id._serialized` (format `1203...@g.us`).

Buka `.env`:
```bash
sudo -u jenkins-itremainder nano /var/www/itremainder/shared/.env
```
Isi `WHATSAPP_API_URL`, `WHATSAPP_API_KEY`, `WHATSAPP_SESSION_ID`, `WHATSAPP_GROUP_ID`, `WHATSAPP_ALERT_EMAILS`, dan `MAIL_*`. Lalu jalankan perintah [setelah ubah `.env`](#10-perawatan).

**Cek:** **Settings → Umum → Kirim pesan uji**; pesan harus masuk ke grup.

### D5. Uji rollback (sekali, disarankan)

1. Di job, ubah sementara `HEALTH_URL` ke `.../tidak-ada`, lalu **Build Now**.
2. Yang diharapkan: Health Check gagal, dan Console menampilkan `Rollback ke releases/itrem-<N-1>`.
3. `readlink /var/www/itremainder/current` menunjuk ke release sebelumnya.
4. Kembalikan `HEALTH_URL`, lalu Save.

### D6. Bersihkan sisa build gagal

Build yang gagal meninggalkan file `itrem-N.tar.gz` dan folder release yang tidak aktif. Cleanup otomatis hanya menghapus folder kalau jumlahnya lebih dari 5; file `.tar.gz` tidak ikut terhapus. Periksa dulu, lalu hapus satu per satu. **Jangan** hapus release yang aktif.

```bash
sudo -iu jenkins-itremainder
cd /var/www/itremainder
readlink current
ls -l releases/
rm -f releases/itrem-<N>.tar.gz
rm -rf releases/itrem-<N>        # hanya yang BUKAN current
exit
```

---

## 10. Perawatan

| Kebutuhan | Perintah |
|---|---|
| Setelah ubah `shared/.env` (config di-cache oleh `optimize`) | `sudo -iu jenkins-itremainder`, lalu `cd /var/www/itremainder/current && php8.3 artisan optimize && sudo -n /usr/bin/systemctl reload php8.3-fpm && php8.3 artisan queue:restart`, lalu `exit` |
| Log aplikasi | `sudo tail -f /var/www/itremainder/shared/storage/logs/laravel-$(date +%F).log` |
| Log Nginx | `sudo tail -n 50 /var/log/nginx/itremainder_error.log` |
| Log worker | `journalctl -u itrem-queue -f` |
| Log scheduler (cron) | `sudo tail -f /var/www/itremainder/shared/storage/logs/scheduler.log` |
| Hentikan / aktifkan scheduler | `sudo rm /etc/cron.d/itrem-scheduler` / ulangi D2 langkah 3 |
| Rollback manual | Sebagai user deploy: `cd /var/www/itremainder && ls -1dt releases/*/`, lalu `ln -sfn releases/itrem-<N> current.new && mv -Tf current.new current && sudo -n /usr/bin/systemctl reload php8.3-fpm && php8.3 current/artisan queue:restart` |
| Sebelum deploy yang berisi migration baru | Backup database prod (SSMS / admin DB). Rollback aplikasi **tidak** membatalkan perubahan tabel |

## 11. Ringkasan perubahan di server dev (2026-12-08)

**svr-cicd (Jenkins)**
- `php` dikunci ke 8.1 (manual).
- Repo ondrej ditambahkan manual (`/etc/apt/keyrings/ondrej-php.asc` + `/etc/apt/sources.list.d/ondrej-php.list`).
- `php8.3-cli` + ekstensi; `libgd3` naik dari 2.3.0 ke 2.3.3.
- Composer 2.11.3 di `/usr/local/bin/composer`.
- Node 20.20.2 (NodeSource; ikut memasang `gnupg` dan `apt-transport-https`).

**svr-ctc-dev (server aplikasi)**
- `php` dikunci ke 8.1; `php8.3` + `php8.3-fpm` 8.3.37 terpasang.
- `sqlsrv` + `pdo_sqlsrv` 5.12.0 untuk PHP 8.3 (dipasang manual dari `.libs`).
- Folder `/var/www/itremainder/{releases,shared}` + ACL.
- Nginx `sites-available/itremainder`: socket diganti ke php8.3 + `$realpath_root` (backup di `~/bariq/cek-php/itremainder.nginx.bak`).
- `/etc/sudoers.d/jenkins-itremainder-php83` (file lama php8.1 tetap).
- `shared/.env` (production, `db_itrem_dev`).
- Backup `/etc/php` + `/etc/nginx` di `~/bariq/cek-php`.
- Server meminta reboot (kernel baru); keputusannya ada di admin/senior.

**Belum dikerjakan di dev:** cron scheduler, queue worker, WhatsApp, mount share bukti bayar, dan uji rollback.
