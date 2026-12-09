# itrem

# ITREM — IT Renewal & Reminder Management

**Project Objective**

Develop a centralized internal application for the IT Division to manage, monitor, and track IT-related obligations, including renewals, payments, subscriptions, license expirations, contracts, warranties, and periodic operational activities.

**Core Scope**

1. Centralized registration and management of IT obligations.
2. Categorization of items by type, vendor, PIC, department, and location.
3. Expiry date, due date, recurring schedule, and cost management.
4. Configurable automatic reminder and email notification.
5. Upcoming, overdue, and completion monitoring.
6. Renewal and payment progress tracking.
7. Document and attachment management.
8. Renewal and payment history.
9. Audit trail for important changes.
10. Dashboard and reporting with Excel export.

**Target Users**

- IT Administrator
- IT Staff / PIC
- IT Supervisor / Manager

**Expected Outcome**

A centralized monitoring system that improves visibility, accountability, and timely follow-up of IT obligations, minimizing the risk of expired services, missed payments, unrenewed licenses, and overlooked maintenance activities.

**Out of Scope**

Accounting, payment processing, procurement transaction processing, inventory management, and full approval workflows.

## Bukti Bayar (M11)

File bukti bayar (PDF/JPG, maks 5 MB, maks 10 per unggah) disimpan di disk dari `.env`:

- `INVOICE_DISK` — `local` (default, `storage/app/private/invoices/{tahun}/{Jan..Des}/{id item} - {nama item}/{uuid}.{ext}`, tidak bisa diakses langsung dari web) atau `invoice_share`. Saat nama item diubah, folder `{id item} - {nama item}` di semua bulan ikut diganti namanya; bila penyimpanan tidak bisa diakses, item tetap tersimpan dan file tetap di folder lama (ada peringatan).
- `INVOICE_SHARE_PATH` — folder untuk `invoice_share`: shared folder (`\\server\share`), drive jaringan (`Z:\itrem`), atau mount (`/mnt/itrem`). Akun yang menjalankan PHP harus punya izin tulis.
- `INVOICE_RETENTION_DAYS` — lama bukti bayar yang dihapus disimpan di backup (default `30`). Lewat itu, `attachments:purge` (dijadwalkan harian 00:00 lewat scheduler) menghapus file & datanya permanen.

Setiap file mencatat disk-nya; mengganti `INVOICE_DISK` hanya berlaku untuk upload baru, file lama tetap dibaca dari disk lamanya. Setelah mengubah `.env`: `php artisan config:clear`.

## Export Excel (M12)

Tombol Export Excel di halaman Items dan Pembayaran mengunduh `.xlsx` sesuai filter yang sedang aktif (semua role login):

- `GET /items/export` (`items.export`) → `ITREM-Items-{YYYYMMDD-HHmm}.xlsx`; query sama dengan `/items` (`q, category_id, vendor_id, pic_id, department_id, status, expiry_from, expiry_to, sort`).
- `GET /payments/export` (`payments.export`) → `ITREM-Pembayaran-{YYYYMMDD-HHmm}.xlsx`; query sama dengan `/payments` (`month, year, category_id, vendor_id, q`). Pembayaran terhapus tidak ikut.

Isi file: judul, waktu ekspor & nama pengekspor, ringkasan filter, lalu data sebagai Excel Table (`TabelItems` / `TabelPembayaran`, gaya Medium 1, filter & sort di header, header beku). Batas 10.000 baris per export (`itrem.export.max_rows` di `config/itrem.php`); di atas itu user diminta mempersempit filter. Setiap export dicatat di log level `info`.

Package: `maatwebsite/excel` 4.x (butuh PHP ≥ 8.3 dan ekstensi `zip`, `xml`, `gd`, `mbstring` di server).

## Operasional Reminder WhatsApp

Pengecekan harian (`reminders:check`) membuat log `queued` dan job `SendWhatsAppReminder` di antrean `whatsapp` (queue `database`). Pesan baru terkirim bila **scheduler** dan **queue worker** sama-sama berjalan.

Pengiriman lewat wwebjs-api: server itu harus berjalan dan session-nya sudah scan QR (cek `GET {WHATSAPP_API_URL}/ping` → `pong`).

Isi `.env`: `WHATSAPP_API_URL` (default `http://localhost:3000`), `WHATSAPP_API_KEY` (sama dengan `API_KEY` server wwebjs-api; kosongkan bila server tanpa API key), `WHATSAPP_SESSION_ID` (mis. `test`), `WHATSAPP_TIMEOUT` (detik menunggu respons kirim, default `45`, harus < `retry_after` queue 90), `WHATSAPP_PER_MINUTE` (maks pesan antrean per menit, default `5`, dikirim merata ±1 pesan tiap 12 detik; tidak berlaku untuk **Kirim pesan uji**), `WHATSAPP_GROUP_ID` (ID grup tujuan, format `1203…@g.us`), `WHATSAPP_ALERT_EMAILS` (penerima email peringatan WhatsApp terputus, dipisah koma; alamat tidak valid dilewati). Bila respons melewati `WHATSAPP_TIMEOUT`, log ditandai **Gagal** tanpa retry otomatis karena pesan mungkin sudah terkirim: cek grup sebelum **Kirim ulang**. Jam cek, interval overdue, dan saklar pengiriman diatur Admin di **Settings > Umum**; ID grup & email penerima hanya ditampilkan di sana (ubah lewat `.env` lalu `php artisan config:clear`).

Mencari ID grup: buka Swagger wwebjs-api (`{WHATSAPP_API_URL}/api-docs`) → `GET /client/getChats/{sessionId}` → ambil `id._serialized` dari chat dengan `isGroup: true` (format `1203…@g.us`).

### Development

```bash
composer run dev   # server, Vite, logs, dan queue:listen --queue=whatsapp,default
php artisan reminders:check --date=2026-11-24   # simulasi pengecekan untuk tanggal tertentu
```

### Production (Windows)

- `npm run build` sekali saat deploy (setelah itu Node tidak dibutuhkan di server).
- **Task Scheduler** tiap 1 menit: `php artisan schedule:run` (di folder aplikasi). Scheduler menjalankan `reminders:check` pada jam `reminder.check_time` (Asia/Jakarta).
- **Queue worker** lewat Task Scheduler tiap 1 menit (*Do not start a new instance*): `php artisan queue:work --queue=whatsapp,default --sleep=3 --max-time=55` (`default` = email peringatan). Jangan pakai `--stop-when-empty`: job yang menunggu jatah kirim (jendela 12 detik) dianggap "tidak siap", worker keluar, dan pengiriman turun jadi ±1 pesan/menit. Dengan `--sleep=3` worker hidup ±55 detik dan mengambil job begitu jedanya habis. Detail: `plan/ops-task-schedule.md`. Jalankan `php artisan queue:restart` setelah deploy agar worker memuat kode baru.
- Job gagal di-retry dengan backoff s.d. 24 jam, lalu log menjadi `failed` dan bisa dikirim ulang Admin dari halaman **Reminders**.
- Detail final menyesuaikan server prod.
