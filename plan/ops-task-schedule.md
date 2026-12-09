# Ops — Setting Manual Task Schedule (Windows & Linux)

> Dokumen terkait: `plan/m4-engine-reminder-whatsapp.md` §4, `plan/erd.md` §3, `README.md` (bagian operasional).
> Tujuan: reminder WhatsApp ITREM berjalan otomatis **tanpa terminal terbuka**.

## 1. Proses yang harus berjalan

| # | Proses | Perintah | Frekuensi | Fungsi |
|---|---|---|---|---|
| 1 | **Scheduler** | `php artisan schedule:run` | tiap **1 menit** | Mengecek jam pengecekan di *Settings → Umum*. Tepat pada jam itu menjalankan `reminders:check` (membuat log + job). Tiap 5 menit menjalankan `whatsapp:health` (cek koneksi + email peringatan). Harian 00:00 menjalankan `attachments:purge` (hapus permanen bukti bayar yang lewat masa backup `INVOICE_RETENTION_DAYS`). |
| 2 | **Queue worker** | `php artisan queue:work --queue=whatsapp,default` | terus-menerus (Linux) / tiap 1 menit (Windows) | Mengambil job dari tabel `jobs` dan mengirim pesan ke API WhatsApp; retry dengan jeda 1, 5, 15, 30, 60 menit sampai 24 jam. Queue `default` = email peringatan. |

Keduanya wajib. Scheduler tanpa worker = job menumpuk, tidak terkirim. Worker tanpa scheduler = tidak ada reminder baru.

## 2. Prasyarat (Windows & Linux)

- `.env` sudah benar:
  ```
  APP_URL=http://<ip-atau-domain>:<port>     # dipakai link "Detail:" di pesan WhatsApp
  QUEUE_CONNECTION=database
  WHATSAPP_API_URL=http://<host-wwebjs>:<port>
  WHATSAPP_API_KEY=<API_KEY wwebjs-api, kosong bila tidak dipakai>
  WHATSAPP_SESSION_ID=<nama session, mis. test>
  WHATSAPP_TIMEOUT=45                          # harus < retry_after queue (90) dan < timeout worker (60)
  WHATSAPP_PER_MINUTE=5                        # maks pesan antrean/menit, merata (5 = 1 pesan tiap 12 detik)
  WHATSAPP_GROUP_ID=1203…@g.us                 # ID grup tujuan reminder
  WHATSAPP_ALERT_EMAILS=it@kantor,ops@kantor   # penerima email peringatan, dipisah koma
  MAIL_MAILER=smtp                             # email peringatan WhatsApp terputus; contoh SMTP kantor & Gmail di README
  MAIL_HOST=… MAIL_PORT=587 MAIL_USERNAME=… MAIL_PASSWORD=… MAIL_FROM_ADDRESS=…
  ```
- Setelah mengubah `.env`: `php artisan config:clear`.
- wwebjs-api berjalan & session sudah tersambung (cek `GET /session/status/<session>` → `CONNECTED`).
- Di *Settings → Umum*: jam pengecekan (default `09:00`), **Pengiriman aktif** menyala; ID grup & email penerima tampil sesuai `.env`. Uji dengan **Kirim pesan uji**.
- Zona waktu aplikasi `Asia/Jakarta` (sudah di `config/app.php`). Jam di Settings dibaca dalam zona ini, bukan zona server.

## 3. Windows — Task Scheduler

Ganti path berikut sesuai mesin:
- `PHP` = path `php.exe`, mis. `C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe` (cek: `(Get-Command php).Source`)
- `APP` = folder proyek, mis. `C:\Users\user\Desktop\Bariq Fajar\04_Colab GITHUB\ITRemainderManagement\itrem`

### 3.1 Cara manual (GUI)

1. Buka **Task Scheduler** (`Win + R` → `taskschd.msc`).
2. Panel kiri: klik kanan **Task Scheduler Library** → **New Folder…** → nama `ITREM`. Pilih folder itu.
3. **Task 1 — Scheduler.** Panel kanan → **Create Task…** (bukan *Create Basic Task*):
   - **General**
     - Name: `Scheduler`
     - Pilih salah satu:
       - *Run only when user is logged on* — untuk PC kerja (tanpa password, jalan selama user login).
       - *Run whether user is logged on or not* + centang *Do not store password* bila tidak butuh akses jaringan — untuk server (tetap jalan walau tidak ada yang login; Windows meminta password akun).
   - **Triggers** → **New…**
     - Begin the task: *On a schedule* → *One time*, Start: hari ini, jam sekarang.
     - Advanced: centang **Repeat task every: `1 minute`**, for a duration of: **`Indefinitely`**.
     - Enabled: centang. OK.
   - **Actions** → **New…**
     - Program/script: `conhost.exe`
     - Add arguments: `--headless "PHP" artisan schedule:run`
     - Start in: `APP` (tanpa tanda kutip)
     - (`conhost --headless` mencegah jendela console berkedip tiap menit. Bila tidak tersedia — Windows lama — isi Program/script dengan path `php.exe` dan arguments `artisan schedule:run`.)
   - **Conditions**: hilangkan centang *Start the task only if the computer is on AC power* (laptop).
   - **Settings**
     - Centang *Run task as soon as possible after a scheduled start is missed*.
     - *Stop the task if it runs longer than*: `5 minutes`.
     - *If the task is already running*: **Do not start a new instance**.
   - OK.
4. **Task 2 — Queue Worker.** **Create Task…** lagi, sama seperti di atas, kecuali:
   - Name: `Queue Worker`
   - Actions → Add arguments: `--headless "PHP" artisan queue:work --queue=whatsapp,default --sleep=3 --max-time=55`
   - Settings → *Stop the task if it runs longer than*: `2 minutes` (bila pilihan tidak ada, ketik manual `2 minutes`).
   - Worker hidup ±55 detik (memeriksa antrean tiap 3 detik) lalu keluar, dan dijalankan ulang tiap menit — lebih tahan di Windows daripada satu proses yang harus terus hidup.
   - **Jangan** pakai `--stop-when-empty`: job yang menunggu jatah kirim `WHATSAPP_PER_MINUTE` (jendela 12 detik) dianggap "tidak siap", worker keluar, dan pesan berikutnya baru diambil run menit berikutnya (efektif 1 pesan/menit). Lihat `plan/m9-batas-pengiriman.md` §3.2.
5. Klik kanan tiap task → **Run** untuk uji pertama. Kolom **Last Run Result** harus `The operation completed successfully. (0x0)`.

### 3.2 Cara cepat (PowerShell, user biasa — tanpa admin)

```powershell
$php = 'C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe'
$dir = 'C:\Users\user\Desktop\Bariq Fajar\04_Colab GITHUB\ITRemainderManagement\itrem'
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 1)
$common  = @{ MultipleInstances = 'IgnoreNew'; StartWhenAvailable = $true; AllowStartIfOnBatteries = $true; DontStopIfGoingOnBatteries = $true }

Register-ScheduledTask -TaskPath '\ITREM\' -TaskName 'Scheduler' -Trigger $trigger `
  -Action (New-ScheduledTaskAction -Execute 'conhost.exe' -Argument "--headless `"$php`" artisan schedule:run" -WorkingDirectory $dir) `
  -Settings (New-ScheduledTaskSettingsSet @common -ExecutionTimeLimit (New-TimeSpan -Minutes 5))

Register-ScheduledTask -TaskPath '\ITREM\' -TaskName 'Queue Worker' -Trigger $trigger `
  -Action (New-ScheduledTaskAction -Execute 'conhost.exe' -Argument "--headless `"$php`" artisan queue:work --queue=whatsapp,default --sleep=3 --max-time=55" -WorkingDirectory $dir) `
  -Settings (New-ScheduledTaskSettingsSet @common -ExecutionTimeLimit (New-TimeSpan -Minutes 2))
```

### 3.3 Kelola (Windows)

| Aksi | Perintah |
|---|---|
| Status | `Get-ScheduledTask -TaskPath '\ITREM\' \| Get-ScheduledTaskInfo` |
| Jalankan sekarang | `Start-ScheduledTask -TaskPath '\ITREM\' -TaskName 'Scheduler'` |
| Matikan / nyalakan | `Disable-ScheduledTask …` / `Enable-ScheduledTask …` (parameter sama) |
| Hapus | `Unregister-ScheduledTask -TaskPath '\ITREM\' -TaskName 'Scheduler' -Confirm:$false` |

Catatan Windows:
- Ganti versi PHP di Laragon → path `php.exe` berubah → **edit Action kedua task**.
- Laptop sleep/mati saat jam pengecekan → dijalankan begitu menyala lagi (*StartWhenAvailable*); reminder yang tertinggal dikirim satu yang terdekat saja (aturan catch-up).
- Jangan jalankan `php artisan schedule:work` bersamaan dengan task Scheduler (tidak menggandakan pesan karena ada unique key, tapi tidak perlu).

## 4. Linux — cron + systemd

Contoh path: proyek di `/var/www/itrem`, user web `www-data`, PHP `/usr/bin/php`. Sesuaikan.

### 4.1 Scheduler (cron)

```bash
sudo crontab -u www-data -e
```
Tambahkan satu baris:
```
* * * * * cd /var/www/itrem && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```
Cek: `sudo crontab -u www-data -l`.

### 4.2 Queue worker (systemd — disarankan)

Buat `/etc/systemd/system/itrem-worker.service`:
```ini
[Unit]
Description=ITREM queue worker (WhatsApp)
After=network.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/itrem
ExecStart=/usr/bin/php artisan queue:work --queue=whatsapp,default --sleep=3 --max-time=3600
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```
Aktifkan:
```bash
sudo systemctl daemon-reload
sudo systemctl enable --now itrem-worker
sudo systemctl status itrem-worker
```
- `--max-time=3600`: worker keluar tiap jam lalu dihidupkan ulang systemd (mencegah memori bocor & memuat kode baru).
- Retry & batas 24 jam diatur oleh job (`retryUntil`), bukan flag `--tries`.

### 4.3 Alternatif worker: Supervisor

`/etc/supervisor/conf.d/itrem-worker.conf`:
```ini
[program:itrem-worker]
command=/usr/bin/php /var/www/itrem/artisan queue:work --queue=whatsapp,default --sleep=3 --max-time=3600
directory=/var/www/itrem
user=www-data
autostart=true
autorestart=true
stopwaitsecs=60
redirect_stderr=true
stdout_logfile=/var/www/itrem/storage/logs/worker.log
```
```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl status
```

### 4.4 Kelola (Linux)

| Aksi | Perintah |
|---|---|
| Log worker | `journalctl -u itrem-worker -f` |
| Restart worker setelah deploy kode | `php artisan queue:restart` (worker berhenti halus, systemd/supervisor menyalakan lagi) |
| Hentikan | `sudo systemctl stop itrem-worker` |
| Cek jadwal Laravel | `php artisan schedule:list` |

Pastikan `storage/` & `bootstrap/cache/` bisa ditulis user `www-data`, dan database SQLite (bila dipakai) beserta foldernya juga.

## 5. Verifikasi (kedua OS)

1. `php artisan schedule:list` → muncul `reminders:check` dengan jam sesuai Settings, `whatsapp:health` (`*/5 * * * *`), dan `attachments:purge` (`0 0 * * *`).
2. Uji cepat: buat item expired **besok** dengan jadwal **H-1**, set jam pengecekan **2–3 menit dari sekarang**, tunggu.
3. Hasil yang benar:
   - Halaman **Log Reminder**: baris baru `queued` → `sent` dalam ±1 menit.
   - Detail item: jadwal H-1 berstatus **terkirim**.
   - Grup WhatsApp menerima **satu** pesan.
4. Kembalikan jam pengecekan ke `09:00`.

## 6. Troubleshooting

| Gejala | Penyebab umum | Tindakan |
|---|---|---|
| Tidak ada log di jam pengecekan | Scheduler tidak jalan; jam pengecekan sudah lewat hari ini | Cek task/cron; `schedule:run` hanya menjalankan pada **menit yang tepat** — set jam di depan waktu sekarang. |
| Log `queued` lama tidak berubah | Worker tidak jalan, atau job menunggu jeda retry | Cek worker; lihat kolom `available_at` di tabel `jobs` (retry 1/5/15/30/60 menit). |
| Error `session closed` / `HTTP 404` | Session wwebjs belum tersambung | `GET /session/restart/<session>` di Swagger wwebjs, scan QR bila diminta. |
| Error "tidak bisa dihubungi" | API WhatsApp mati / IP salah / firewall | Cek `WHATSAPP_API_URL`, `GET /ping`. Job di-retry otomatis. |
| Log `failed` "Timeout… pesan mungkin sudah terkirim" | API membalas lebih lama dari `WHATSAPP_TIMEOUT` | **Cek grup dulu** sebelum *Kirim ulang*; bila sering terjadi naikkan `WHATSAPP_TIMEOUT` (maks ±80) + `config:clear`. |
| Pesan tidak terkirim sama sekali | *Pengiriman aktif* dimatikan di Settings | Nyalakan; job yang tertahan akan terkirim. |
| Link "Detail:" di pesan tidak bisa dibuka | `APP_URL` masih `localhost` | Isi `APP_URL` dengan IP/domain yang bisa diakses user. |
