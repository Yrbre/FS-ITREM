# Lampiran Teknis (Admin)

Bagian ini untuk Admin atau tim IT yang memasang dan merawat server ITREM.

## Variabel `.env` penting

File `.env` ada di folder aplikasi. Setelah mengubahnya, jalankan `php artisan config:clear`.

> **Peringatan:** Jangan membagikan isi `.env` (password, API key) lewat chat atau email. Tabel di bawah hanya menjelaskan fungsinya.

| Variabel | Fungsi |
|---|---|
| `APP_URL` | Alamat ITREM yang bisa dibuka user (IP/domain + port). Dipakai untuk tautan **Detail** di pesan WhatsApp; jangan `localhost`. |
| `APP_TIMEZONE` | Zona waktu aplikasi, `Asia/Jakarta`. |
| `QUEUE_CONNECTION` | `database`. Antrean pesan disimpan di database. |
| `WHATSAPP_API_URL` | Alamat server wwebjs-api, mis. `http://<host>:3000`. |
| `WHATSAPP_API_KEY` | API key server wwebjs-api; kosongkan bila server tidak memakai API key. |
| `WHATSAPP_SESSION_ID` | Nama session WhatsApp di wwebjs-api. |
| `WHATSAPP_TIMEOUT` | Detik menunggu respons kirim (default 45). Harus lebih kecil dari 90. |
| `WHATSAPP_PER_MINUTE` | Maksimal pesan antrean per menit (default 5, merata sekitar 1 pesan tiap 12 detik). |
| `WHATSAPP_GROUP_ID` | ID grup tujuan reminder, format `1203…@g.us`. |
| `WHATSAPP_ALERT_EMAILS` | Penerima email peringatan WhatsApp terputus, dipisah koma. |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | Server email (SMTP) untuk email peringatan. |
| `INVOICE_DISK` | Tempat bukti bayar: `local` (default, `storage/app/private/invoices`) atau `invoice_share`. |
| `INVOICE_SHARE_PATH` | Folder untuk `invoice_share`: shared folder (`\server\share`), drive jaringan, atau mount Linux. Akun yang menjalankan PHP harus punya izin tulis. |
| `INVOICE_RETENTION_DAYS` | Lama bukti bayar yang dihapus disimpan di backup (default 30 hari). |
| `BAUSEC_URL` | Alamat server login Bausec (tanpa `/` di akhir). Semua login ITREM diperiksa ke server ini. |
| `BAUSEC_APP_NAME` | Nama aplikasi ITREM di Bausec: `IT-REM`. Hanya role untuk aplikasi ini yang dibaca. |
| `BAUSEC_TIMEOUT` | Detik menunggu respons Bausec (default 10). |
| `BAUSEC_VERIFY_SSL` | `true` (default). Isi `false` hanya sementara bila sertifikat HTTPS Bausec belum dipercaya server; solusi tetapnya memasang sertifikat CA internal. |

> **Catatan:** Mengganti `INVOICE_DISK` hanya berlaku untuk unggahan baru. File lama tetap dibaca dari tempat penyimpanan lamanya.

## Login lewat Bausec

ITREM tidak menyimpan password. Saat login, NIK dan password diperiksa ke Bausec. Bila berhasil dan akun punya role untuk aplikasi `BAUSEC_APP_NAME`, user lokal dicari **hanya lewat NIK**. Bila NIK belum ada, user baru dibuat; bila ada, nama, email, dan role diperbarui. Email dari Bausec yang sudah dipakai user lain tidak ditimpa. Lalu user masuk. Bila password masih sama dengan NIK, user tetap masuk dengan peringatan untuk mengganti password di Bausec.

Password salah, akun tanpa role IT-REM, dan user yang sudah dihapus di ITREM semuanya ditolak dengan pesan yang sama: "NIK atau password salah.". Ini mencegah orang lain mengetahui apakah sebuah password Bausec benar. Alasan sebenarnya dicatat di log Laravel (`storage/logs`); periksa di sana bila ada user yang tidak bisa masuk.

| Role Bausec (`role_name`) | Role ITREM |
|---|---|
| `IT-admin` | Admin |
| `Manager` | Manager |
| Role lain | Staff |

Huruf besar/kecil dan spasi di awal/akhir nama role diabaikan. Bila user punya beberapa role IT-REM, yang dipakai role tertinggi (Admin, lalu Manager, lalu Staff).

> **Peringatan:** Bila Bausec mati atau `BAUSEC_URL` salah, tidak ada yang bisa masuk ke ITREM (tidak ada login cadangan). Halaman login menampilkan "Server login tidak bisa dihubungi".

## Mencari ID grup WhatsApp

1. Buka Swagger wwebjs-api di `{WHATSAPP_API_URL}/api-docs`.
2. Jalankan `GET /client/getChats/{sessionId}`.
3. Cari chat dengan `isGroup: true`, salin `id._serialized` (format `1203…@g.us`) ke `WHATSAPP_GROUP_ID`.
4. Jalankan `php artisan config:clear`, lalu uji dengan **Kirim pesan uji** di Settings > Umum.

## Proses yang harus berjalan

Reminder hanya terkirim bila **dua** proses ini berjalan:

| Proses | Perintah | Fungsi |
|---|---|---|
| **Scheduler** | `php artisan schedule:run` tiap 1 menit | Menjalankan pengecekan reminder pada jam di Settings, cek koneksi WhatsApp tiap 5 menit, dan menghapus permanen bukti bayar yang lewat masa backup setiap 00:00. |
| **Queue worker** | `php artisan queue:work --queue=whatsapp,default` | Mengirim pesan WhatsApp dari antrean dan email peringatan. |

Scheduler tanpa worker: pesan menumpuk di antrean. Worker tanpa scheduler: tidak ada reminder baru.

## Windows: Task Scheduler

Buat folder `ITREM` di Task Scheduler Library, lalu dua task (**Create Task…**):

1. **Scheduler**
   - Trigger: One time, ulangi setiap **1 minute**, durasi **Indefinitely**.
   - Action: Program `conhost.exe`, arguments `--headless "<path php.exe>" artisan schedule:run`, Start in = folder aplikasi.
   - Settings: *If the task is already running* = **Do not start a new instance**, hentikan bila lebih dari 5 menit, centang *Run task as soon as possible after a scheduled start is missed*.
2. **Queue Worker**
   - Sama seperti di atas, arguments `--headless "<path php.exe>" artisan queue:work --queue=whatsapp,default --sleep=3 --max-time=55`.
   - Hentikan bila lebih dari 2 menit.
3. Klik kanan tiap task, pilih **Run**. **Last Run Result** harus `0x0`.

> **Peringatan:** Jangan menambahkan `--stop-when-empty` pada worker. Worker akan berhenti saat menunggu jatah kirim dan pengiriman turun menjadi sekitar 1 pesan per menit.

> **Catatan:** Bila versi PHP di Laragon diganti, path `php.exe` berubah. Perbarui Action kedua task.

## Linux: cron dan systemd

Scheduler lewat cron user web (mis. `www-data`):

```
* * * * * cd /var/www/itrem && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Worker sebagai service systemd (`/etc/systemd/system/itrem-worker.service`):

```
[Service]
User=www-data
WorkingDirectory=/var/www/itrem
ExecStart=/usr/bin/php artisan queue:work --queue=whatsapp,default --sleep=3 --max-time=3600
Restart=always
```

Aktifkan dengan `sudo systemctl enable --now itrem-worker`. Supervisor juga bisa dipakai dengan perintah yang sama.

## Setelah deploy kode baru

1. `npm run build` (sekali, di mesin build).
2. `php artisan config:clear`.
3. `php artisan queue:restart` agar worker memuat kode baru.

## Batas pengiriman & retry

- Maksimal `WHATSAPP_PER_MINUTE` pesan per menit (default 5). Tidak berlaku untuk **Kirim pesan uji**.
- Pesan gagal dicoba ulang dengan jeda 1, 5, 15, 30, 60 menit, dan seterusnya sampai 24 jam, lalu ditandai **Failed**.
- Bila respons API melewati `WHATSAPP_TIMEOUT`, pesan langsung ditandai **Failed** tanpa retry karena mungkin sudah terkirim. Cek grup sebelum **Kirim ulang**.

## Backup bukti bayar

- Bukti bayar yang dihapus user disimpan di backup selama `INVOICE_RETENTION_DAYS` hari dan bisa dipulihkan dari panel Bukti bayar.
- Setelah lewat, `attachments:purge` (otomatis setiap 00:00 lewat scheduler) menghapus file dan datanya permanen.
- Sertakan folder penyimpanan bukti bayar (`storage/app/private/invoices` atau `INVOICE_SHARE_PATH`) dan file database dalam backup rutin server.

## Pemeriksaan cepat

1. `php artisan schedule:list` menampilkan `reminders:check` (jam sesuai Settings), `whatsapp:health` (tiap 5 menit), dan `attachments:purge` (00:00).
2. Buat item uji yang expired besok dengan jadwal H-1, atur jam pengecekan 2–3 menit dari sekarang.
3. Dalam sekitar satu menit setelah jam itu, Log Reminder menampilkan baris baru **Queued** lalu **Sent**, dan grup menerima satu pesan.
4. Kembalikan jam pengecekan ke semula.

| Gejala | Tindakan |
|---|---|
| Tidak ada log di jam pengecekan | Cek task Scheduler/cron. Jam pengecekan harus di depan waktu sekarang. |
| Log **Queued** lama tidak berubah | Cek worker berjalan. |
| Error `session closed` / `HTTP 404` | Session WhatsApp belum tersambung: **Restart WhatsApp**, scan QR bila diminta. |
| Error "tidak bisa dihubungi" | Cek `WHATSAPP_API_URL` dan server wwebjs-api (`GET /ping` → `pong`). |
| Tautan **Detail** di pesan tidak bisa dibuka | Isi `APP_URL` dengan IP/domain yang bisa diakses user. |
