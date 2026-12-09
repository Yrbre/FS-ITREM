# 09. Operasional

Panduan pemantauan harian, backup dan restore, serta langkah penanganan masalah umum ITREM.

[← Kembali ke daftar isi](README.md)

## 1. Pemantauan

| Sumber | Lokasi | Yang dilihat |
|---|---|---|
| Status WhatsApp | Indikator di tampilan; Settings → Umum | `connected`, `state`, sejak kapan, waktu cek terakhir (diperbarui tiap 5 menit) |
| Badge antrean | Lonceng di topbar | Jumlah log `queued` dan `failed` |
| Log Reminder | Menu Log Reminder (`/reminders`) | Status, jumlah percobaan, error per pengiriman |
| Email peringatan | Kotak masuk `WHATSAPP_ALERT_EMAILS` | WhatsApp terputus; diulang tiap 6 jam |
| Log Laravel | `storage/logs/laravel.log` (atau `laravel-YYYY-MM-DD.log` bila `LOG_STACK=daily`) | Error controller, login berhasil/gagal, export, purge |
| Tabel `jobs` | Database | Job antre; `available_at` menunjukkan jadwal percobaan berikut |
| Tabel `failed_jobs` | Database | Job yang gagal permanen |
| Task Scheduler / systemd | `Get-ScheduledTask -TaskPath '\ITREM\' \| Get-ScheduledTaskInfo` atau `systemctl status itrem-worker` | Proses scheduler dan worker hidup |

Pesan log yang berguna untuk dicari:

| Pola | Arti |
|---|---|
| `Login Bausec berhasil` / `Login Bausec gagal` | Jejak login (NIK, IP, alasan) |
| `AuthController@store:` | Bausec tidak bisa dihubungi atau error login lain |
| `Export Excel` | Siapa mengekspor apa |
| `attachments:purge` | Hasil purge harian, file hilang, disk tidak terbaca |
| `WHATSAPP_ALERT_EMAILS berisi alamat tidak valid` | Penerima salah tulis |

## 2. Backup dan restore

### 2.1 Yang harus dibackup

| Objek | Lokasi | Frekuensi disarankan |
|---|---|---|
| Database | SQLite: `database/database.sqlite`; server DB: dump database | Harian |
| Bukti bayar | `storage/app/private/invoices` (disk `local`) dan/atau `INVOICE_SHARE_PATH/invoices` (disk `invoice_share`) | Harian |
| Konfigurasi | `.env` (simpan di tempat aman, terpisah dari backup umum) | Setiap berubah |
| Panduan | `docs/manual`, `public/manual/img` | Ikut repo |

Tidak perlu dibackup: `storage/app/private/manual/*.pdf` (cache, dibuat ulang otomatis), `public/build` (hasil build), `vendor`, `node_modules`.

### 2.2 Cara backup

```bash
# SQLite: hentikan worker sebentar atau pakai perintah backup sqlite agar file konsisten
sqlite3 database/database.sqlite ".backup 'backup/itrem-YYYYMMDD.sqlite'"

# MySQL/MariaDB
mysqldump --single-transaction -u <user> -p itrem > backup/itrem-YYYYMMDD.sql

# Bukti bayar
#   Windows: robocopy "<path>\storage\app\private\invoices" "<tujuan>\invoices" /MIR
#   Linux:   rsync -a storage/app/private/invoices/ /backup/itrem/invoices/
```

Jadwal backup otomatis dan lokasi penyimpanannya belum dikonfirmasi.

### 2.3 Restore

1. `php artisan down`; hentikan task/service worker.
2. Kembalikan file database (atau impor dump).
3. Kembalikan folder `invoices` ke disk yang sama. Kolom `attachments.disk` dan `path` harus cocok dengan lokasi file.
4. `php artisan optimize:clear` lalu `php artisan migrate --force` bila restore ke versi kode yang lebih baru.
5. Nyalakan worker, `php artisan up`.
6. Periksa Log Reminder. Log `queued` hanya terkirim bila job-nya ikut ter-restore di tabel `jobs`. Log `queued` tanpa job tidak bisa dikirim ulang dari UI (Kirim ulang hanya untuk `failed`) dan belum ada alat khusus untuk itu. Pengecekan harian berikutnya tidak membuat log ganda.

## 3. Runbook masalah umum

### 3.1 Tidak ada yang bisa login (Bausec mati)

| Langkah | Tindakan |
|---|---|
| Gejala | Halaman login menampilkan "Server login (Bausec) tidak bisa dihubungi" |
| Cek log | Cari `AuthController@store:` → sebab (host tidak ditemukan, koneksi ditolak, timeout, HTTP 5xx, sertifikat) |
| Cek jaringan | Dari server ITREM: akses `BAUSEC_URL` (mis. `curl -I <BAUSEC_URL>`) |
| Sertifikat | Error TLS: pasang CA internal di server. `BAUSEC_VERIFY_SSL=false` hanya sementara, lalu `config:clear` |
| Pemulihan | Tidak ada jalur login darurat. Reminder tetap berjalan karena scheduler dan worker tidak butuh login |

### 3.2 Login ditolak "NIK atau password salah." padahal password benar

- Sejak M15 semua penolakan memakai pesan yang sama. Lihat alasan sebenarnya di `storage/logs/laravel.log`, pesan "Login Bausec gagal" → `reason`: `HTTP 4xx` (password salah), `tanpa role IT-REM` (belum diberi akses di Bausec), atau `user lokal #id sudah dihapus`.
- User lokal terhapus tidak bisa dipulihkan dari UI. Pemulihan perlu mengosongkan `users.deleted_at` langsung di database (lakukan dengan hati-hati dan catat).

### 3.3 WhatsApp terputus / perlu scan ulang

1. Settings → Umum → **Cek sekarang**. Baca pesan state.
2. Tekan **Restart WhatsApp**, tunggu ±30 detik, lalu **Cek sekarang** lagi.
3. Bila tetap terputus: buka `{WHATSAPP_API_URL}/session/qr/{session}/image` (dengan header `x-api-key` bila aktif) dan scan dari HP nomor bot.
4. Bila server tidak menjawab: pastikan wwebjs-api berjalan (`GET /ping`), periksa firewall dan `WHATSAPP_API_URL`.
5. Pesan yang antre tidak hilang; terkirim otomatis setelah tersambung, selama belum lewat 24 jam.

### 3.4 Pesan tertahan di antrean

| Kemungkinan | Cek | Tindakan |
|---|---|---|
| Worker tidak jalan | Status task/service worker | Jalankan; periksa path PHP |
| Pengiriman dimatikan | Settings → Umum → Pengiriman aktif | Nyalakan; job dicoba lagi maks 10 menit kemudian |
| WhatsApp terputus | Status WhatsApp | Runbook 3.3 |
| Menunggu backoff | Kolom `available_at` di `jobs` | Tunggu (1, 5, 15, 30, 60 menit) |
| Antrean panjang | Jumlah `queued` | Normal: 5 pesan per menit. Naikkan `WHATSAPP_PER_MINUTE` hanya bila perlu |
| Worker memakai `--stop-when-empty` | Argumen task | Hapus flag tersebut |

### 3.5 Log reminder `failed`

| Error | Tindakan |
|---|---|
| "Timeout menunggu respons ... pesan mungkin sudah terkirim" | Cek grup dulu. Bila pesan belum ada, **Kirim ulang**. Bila sering, naikkan `WHATSAPP_TIMEOUT` (tetap < 90) |
| "WHATSAPP_GROUP_ID belum diatur / format salah" | Perbaiki `.env`, `config:clear`, lalu Kirim ulang (target ikut diperbarui) |
| "API WhatsApp tidak bisa dihubungi" / "API WhatsApp gagal (HTTP ...)" setelah 24 jam | Pulihkan WhatsApp (3.3), lalu Kirim ulang |

Kirim ulang hanya untuk Admin dan hanya untuk log `failed`.

### 3.6 Reminder tidak dibuat pada jam pengecekan

- Pastikan task/cron scheduler berjalan tiap menit; `php artisan schedule:list`.
- `schedule:run` hanya menjalankan pada menit yang tepat. Mengubah jam ke waktu yang sudah lewat hari ini tidak memicu pengecekan sampai besok.
- Jalankan manual bila perlu: `php artisan reminders:check` (aman dijalankan ulang di hari yang sama).
- Hari yang terlewat (server mati) tidak dikirim susulan kecuali jadwal H-n terdekat (catch-up).

### 3.7 Email peringatan tidak terkirim

1. Settings → Umum → **Kirim email uji**; pesan error SMTP tampil di layar.
2. Periksa `MAIL_*`, port, dan kredensial; `config:clear`.
3. Pastikan `WHATSAPP_ALERT_EMAILS` terisi alamat valid (cek log warning).
4. Email peringatan lewat antrean `default`: worker harus mengambil `--queue=whatsapp,default`.
5. Dengan `MAIL_MAILER=log`, email hanya tertulis di log.

### 3.8 Job gagal permanen

- Untuk reminder: log menjadi `failed` dan bisa dikirim ulang dari UI.
- Untuk email: lihat `failed_jobs`. Kirim ulang semua: `php artisan queue:retry all`; hapus: `php artisan queue:flush`.

### 3.9 Bukti bayar gagal disimpan

- Pesan "penyimpanan bukti bayar tidak bisa diakses (`<disk>`)": periksa izin tulis dan ketersediaan `INVOICE_SHARE_PATH` (share jaringan, drive terpetakan untuk akun layanan).
- Drive terpetakan (mis. `Z:`) sering tidak tersedia bagi akun layanan; gunakan path UNC.
- File gagal ditampilkan (404): file tidak ada di disk yang tercatat; pulihkan dari backup.

### 3.10 PDF panduan tidak diperbarui

- PDF dibuat ulang bila waktu modifikasi bab, gambar, `manual.php`, atau template lebih baru dari cache.
- Bila file disalin dengan waktu modifikasi lama, hapus cache: `storage/app/private/manual/ITREM-Manual-*.pdf`.
- Gambar yang dirujuk tetapi tidak ada di `public/manual/img` dibuang dari PDF tanpa error.

### 3.11 Export ditolak

Pesan "Data terlalu banyak (N baris), persempit filter" muncul bila hasil filter > 10.000 baris. Batas diubah di `config/itrem.php` (`export.max_rows`) dengan memperhatikan memori PHP.

## 4. Perintah artisan berguna

| Perintah | Kegunaan |
|---|---|
| `php artisan schedule:list` | Lihat jadwal dan waktu berikutnya |
| `php artisan schedule:run` | Jalankan jadwal yang jatuh tempo sekarang |
| `php artisan reminders:check [--date=YYYY-MM-DD]` | Pengecekan reminder manual atau simulasi |
| `php artisan whatsapp:health` | Cek koneksi WhatsApp sekarang |
| `php artisan attachments:purge` | Purge bukti bayar manual |
| `php artisan queue:work --queue=whatsapp,default --once` | Proses satu job untuk diagnosis |
| `php artisan queue:restart` | Minta worker berhenti halus (memuat kode baru) |
| `php artisan queue:failed`, `queue:retry all`, `queue:flush` | Kelola `failed_jobs` |
| `php artisan config:clear` / `optimize:clear` | Terapkan perubahan `.env` / hapus semua cache |
| `php artisan pail` | Ikuti log secara langsung (dev) |
| `php artisan down` / `up` | Mode maintenance |
| `php artisan about` | Ringkasan versi dan konfigurasi |
