# Deploy — Jenkins Pipeline ITREM

> Status: **JALAN DI DEV** (2026-12-08). Job Jenkins `IT-Reminder` di svr-cicd, deploy sukses ke svr-ctc-dev (`current -> releases/itrem-7`). Script disimpan di job (Pipeline script), belum ada file `Jenkinsfile` di repo. Produksi: lihat `plan/dokumentasi/14-deploy-production.md`.
> Dasar: contoh pipeline `hello-test` dari user (release folder + symlink `current` + reload PHP-FPM + health check + cleanup).
> Langkah setup manual (perintah + tujuan): `plan/deploy-jenkins-setup.md`.
> Terkait: `plan/ops-task-schedule.md` (scheduler & queue worker), `README.md`.

## 1. Apa yang berbeda dari contoh

| Contoh (`hello-test`) | ITREM |
|---|---|
| 1 file `index.php`, cek `php -l` | Aplikasi Laravel 12 + React: perlu `composer install`, `npm ci && npm run build`, tes |
| Repo `Yrbre/JenkinsToGithubTesting` | `git@github.com:itbaracoal/itrem.git` branch `main` |
| `scp` satu file | Build di Jenkins → paket `.tar.gz` → `scp` → ekstrak ke `releases/<build>` |
| Tidak ada data | `.env` dan `storage/` **dibagi** antar release (`shared/`), tidak ikut paket |
| — | `php artisan migrate --force`, `optimize` (cache config/route/view). Tanpa `storage:link` (ADR-12: file dilayani controller; `--relative` juga butuh symfony/filesystem yang tidak ada di `--no-dev`) |
| `php8.1-fpm` | **PHP 8.3** (`maatwebsite/excel` 4.x butuh ≥ 8.3) → `php8.3-fpm` |
| — | `queue:restart` supaya worker WhatsApp memakai kode baru |
| Health check `/` (harus 200) | `/up` (route health bawaan Laravel, 200 bila app boot). `/` redirect ke login (302) |
| Gagal health check = pipeline merah saja | Gagal → **rollback** symlink ke release sebelumnya |
| Perintah remote di `"..."` dengan escape `\\$` | Satu skrip remote via `ssh ... bash -s <<'EOF'` (tanpa escape berlapis) |
| Simpan 10 release | Simpan 5 (paket berisi `vendor/`, lebih besar) |

## 2. Struktur di server (172.16.10.39)

```
/var/www/itremainder/
├── current -> releases/itrem-<N>      # root web: current/public
├── releases/itrem-<N>/                # isi paket; storage & .env = symlink ke shared
└── shared/
    ├── .env                           # dibuat manual sekali, TIDAK pernah dari Jenkins
    └── storage/                       # app/, framework/{cache,sessions,views}, logs/
```

## 3. Prasyarat (sekali, manual)

**Jenkins agent:** PHP 8.3 CLI + ekstensi (mbstring, xml, dom, zip, gd, sqlite3, pdo_sqlite, intl), Composer 2, Node 20+ dan npm, `ssh`/`scp`, `tar`, `curl`.

**Server:**
1. PHP 8.3 + FPM + ekstensi: mbstring, xml, dom, zip, gd, intl, curl, **`sqlsrv` + `pdo_sqlsrv`** dan **Microsoft ODBC Driver 17/18** (DB = SQL Server `172.16.11.72`).
2. Nginx `root /var/www/itremainder/current/public;` + `try_files $uri $uri/ /index.php?$query_string;`, `fastcgi` ke `php8.3-fpm` dengan `$realpath_root` (supaya symlink baru langsung terbaca).
3. Buat `shared/.env` (APP_ENV=production, APP_DEBUG=false, APP_KEY, DB sqlsrv, BAUSEC_*, WHATSAPP_*, MAIL_*, INVOICE_*), lalu `shared/storage/{app/public,framework/cache,framework/sessions,framework/views,logs}`. Pemilik `www-data`, user `jenkins-itremainder` satu grup dengan `www-data`.
4. Sudoers untuk user deploy (hanya ini):
   ```
   jenkins-itremainder ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm
   ```
5. Scheduler (cron user `www-data`) dan queue worker (systemd/supervisor), keduanya di path `current`:
   ```
   * * * * * cd /var/www/itremainder/current && /usr/bin/php8.3 artisan schedule:run >> /dev/null 2>&1
   ```
   ```ini
   # /etc/systemd/system/itrem-queue.service
   [Service]
   User=www-data
   WorkingDirectory=/var/www/itremainder/current
   ExecStart=/usr/bin/php8.3 artisan queue:work --queue=whatsapp,default --sleep=3 --max-time=3600
   Restart=always
   ```
   Worker keluar sendiri saat `queue:restart`, systemd menyalakan lagi dengan kode release baru.
6. **Folder bukti bayar** `\\172.16.10.24\it\IT INFRA\All Tagihan\SYSTEM`: server Linux tidak bisa memakai path UNC. Mount CIFS; di svr-ctc-dev sudah dibuat admin di `/mnt/SYSTEM` (akun layanan, `uid` jenkins-itremainder, `gid` www-data), lalu di `shared/.env` `INVOICE_SHARE_PATH=/mnt/SYSTEM`. Jangan pakai path `\\...` di `.env` server.
7. Jenkins credentials: `github-itrem` (deploy key read-only ke repo `itbaracoal/itrem`), kunci SSH ke server tetap di `/var/lib/jenkins/.ssh/itremainder_ed25519`.

## 4. Jenkinsfile

Simpan sebagai `Jenkinsfile` di root repo (job Jenkins: *Pipeline script from SCM*) atau tempel di job.

```groovy
pipeline {
    agent any

    options {
        disableConcurrentBuilds()
        timestamps()
        buildDiscarder(logRotator(numToKeepStr: '20'))
    }

    environment {
        REMOTE  = 'jenkins-itremainder@172.16.10.39'
        SSH_KEY = '/var/lib/jenkins/.ssh/itremainder_ed25519'
        SSH     = 'ssh -i /var/lib/jenkins/.ssh/itremainder_ed25519 -o IdentitiesOnly=yes -o BatchMode=yes'
        BASE    = '/var/www/itremainder'
        RELEASE = "itrem-${BUILD_NUMBER}"
        HEALTH_URL = 'http://172.16.10.39:9119/up'
        KEEP    = '5'
    }

    stages {
        stage('Checkout') {
            steps {
                git branch: 'main',
                    credentialsId: 'github-itrem',
                    url: 'git@github.com:itbaracoal/itrem.git'
                sh 'git log -1 --oneline'
            }
        }

        stage('Install') {
            steps {
                sh '''
                    set -eu
                    php8.3 -v | head -1
                    php8.3 /usr/local/bin/composer install --no-interaction --prefer-dist --no-progress
                    npm ci --no-audit --no-fund
                '''
            }
        }

        stage('Test') {
            steps {
                // phpunit.xml memakai SQLite :memory: — tidak menyentuh DB SQL Server.
                sh '''
                    set -eu
                    cp .env.example .env
                    php8.3 artisan key:generate --force
                    php8.3 artisan test
                    npm run typecheck
                '''
            }
        }

        stage('Build & Package') {
            steps {
                sh '''
                    set -eu
                    npm run build
                    php8.3 /usr/local/bin/composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress
                    rm -f .env public/hot
                    # paket ditulis di luar folder yang diarsip; di dalamnya tar bisa gagal "file changed as we read it"
                    tar -czf "/tmp/$RELEASE.tar.gz" \
                        --exclude=./.git --exclude=./node_modules --exclude=./tests \
                        --exclude=./storage --exclude=./plan --exclude=./.claude \
                        --exclude=./public/storage \
                        .
                    ls -lh "/tmp/$RELEASE.tar.gz"
                '''
            }
        }

        stage('Upload') {
            steps {
                sh '''
                    set -eu
                    $SSH "$REMOTE" "mkdir -p '$BASE/releases/$RELEASE'"
                    scp -i "$SSH_KEY" -o IdentitiesOnly=yes -o BatchMode=yes \
                        "/tmp/$RELEASE.tar.gz" "$REMOTE:$BASE/releases/$RELEASE.tar.gz"
                '''
            }
        }

        stage('Prepare Release') {
            steps {
                sh '''
                    set -eu
                    $SSH "$REMOTE" bash -s -- "$BASE" "$RELEASE" <<'EOF'
                    set -eu
                    BASE="$1"; DIR="$BASE/releases/$2"
                    test -f "$BASE/shared/.env" || { echo "shared/.env belum ada"; exit 1; }

                    tar -xzf "$DIR.tar.gz" -C "$DIR" && rm -f "$DIR.tar.gz"
                    ln -sfn "$BASE/shared/.env" "$DIR/.env"
                    ln -sfn "$BASE/shared/storage" "$DIR/storage"
                    mkdir -p "$DIR/bootstrap/cache"
                    chmod -R g+w "$DIR/bootstrap/cache"

                    cd "$DIR"
                    php8.3 -v | head -1
                    php8.3 artisan migrate --force
                    php8.3 artisan optimize
EOF
                '''
            }
        }

        stage('Activate') {
            steps {
                sh '''
                    set -eu
                    $SSH "$REMOTE" bash -s -- "$BASE" "$RELEASE" <<'EOF'
                    set -eu
                    cd "$1"
                    readlink current > .previous_release 2>/dev/null || true
                    ln -sfn "releases/$2" current.new
                    mv -Tf current.new current
                    sudo -n /usr/bin/systemctl reload php8.3-fpm
                    php8.3 current/artisan queue:restart
                    echo "Aktif: $(readlink current)"
EOF
                '''
            }
        }

        stage('Health Check') {
            steps {
                sh '''
                    set -eu
                    for i in 1 2 3 4 5; do
                        CODE=$(curl -s -o /dev/null -w '%{http_code}' "$HEALTH_URL" || true)
                        echo "Percobaan $i: HTTP $CODE"
                        [ "$CODE" = "200" ] && exit 0
                        sleep 3
                    done
                    echo "Health check gagal"
                    exit 1
                '''
            }
        }

        stage('Cleanup Old Releases') {
            steps {
                sh '''
                    set -eu
                    $SSH "$REMOTE" bash -s -- "$BASE" "$KEEP" <<'EOF'
                    set -eu
                    cd "$1/releases"
                    ACTIVE=$(basename "$(readlink -f ../current)")
                    ls -1dt itrem-*/ 2>/dev/null | sed 's#/$##' | tail -n +$(( $2 + 1 )) |
                    while IFS= read -r OLD; do
                        [ "$OLD" = "$ACTIVE" ] && continue
                        echo "Hapus release lama: $OLD"
                        rm -rf -- "$1/releases/$OLD"
                    done
                    ls -1dt itrem-*/
EOF
                '''
            }
        }
    }

    post {
        failure {
            // Rollback hanya bila symlink sudah dipindah ke release ini.
            sh '''
                $SSH "$REMOTE" bash -s -- "$BASE" "$RELEASE" <<'EOF' || true
                cd "$1" || exit 0
                [ "$(readlink current)" = "releases/$2" ] || { echo "Release ini belum aktif, tidak perlu rollback"; exit 0; }
                PREV=$(cat .previous_release 2>/dev/null || true)
                [ -n "$PREV" ] && [ -d "$PREV" ] || { echo "Tidak ada release sebelumnya"; exit 0; }
                ln -sfn "$PREV" current.new && mv -Tf current.new current
                sudo -n /usr/bin/systemctl reload php8.3-fpm
                php8.3 current/artisan queue:restart
                echo "Rollback ke $PREV"
EOF
            '''
        }
        always {
            sh 'rm -f "/tmp/$RELEASE.tar.gz"'
        }
    }
}
```

## 5. Catatan penting

- **Heredoc di Jenkins:** baris `EOF` penutup sengaja di kolom paling kiri — jangan diindentasi saat merapikan, karena indentasi di `sh '''...'''` ikut terbawa dan shell tidak akan menemukan akhir heredoc. Kutip `'EOF'` membuat `$1`, `$(...)` dijalankan di server, bukan di Jenkins.
- **Migration jalan sebelum symlink pindah**, jadi release lama masih melayani sebentar dengan skema baru. Aman selama migration bersifat menambah (kolom/tabel baru). Untuk migration yang menghapus/mengganti kolom, deploy dalam dua tahap. **Rollback tidak membatalkan migration**; backup DB SQL Server sebelum deploy yang berisi migration.
- **SQL Server 2016:** Laravel 12 resmi 2017+. `migrate` jalan, tapi `db:show`/`db:table` gagal — jangan dipakai di pipeline.
- `.env` produksi tidak pernah lewat Jenkins/git; hanya `shared/.env` di server.
- `php artisan optimize` meng-cache config: setiap ubah `shared/.env` jalankan `php artisan optimize` (atau deploy ulang).
- `composer install --no-dev` dijalankan **setelah** `npm run build` karena Vite membaca `vendor/tightenco/ziggy`.
- `queue:restart` perlu cache yang sama dengan app (default `CACHE_STORE=database` → tabel `cache` ada setelah migrate).
- Port `9119` mengikuti contoh; sesuaikan dengan vhost Nginx ITREM.

## 6. Yang belum diketahui / perlu keputusan

1. OS & versi PHP server 172.16.10.39 (contoh memakai `php8.1-fpm` → harus 8.3). `composer.json` masih `php ^8.2`.
2. Apakah Jenkins agent sudah punya PHP 8.3 + Node 20? Bila tidak, jalankan stage Install/Test/Build di container `docker { image ... }`.
3. Port/vhost produksi dan `APP_URL` (dipakai link di pesan WhatsApp).
4. Deploy otomatis tiap push ke `main` atau manual (tombol *Build Now*)? Saran: manual dulu.
5. Approval sebelum `migrate --force` (mis. `input` step)? Saran: tidak, cukup backup DB terjadwal.

## 7. Selesai bila

- Build pertama hijau: tes lulus, release `itrem-<N>` aktif, `/up` 200, login tampil, `queue:work` hidup dengan kode baru.
- Build yang sengaja gagal health check → `current` kembali ke release sebelumnya.
