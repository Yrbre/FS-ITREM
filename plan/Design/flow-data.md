# Flow Data Proses ITREM

> Alur data utama dari input user sampai tersimpan / terkirim. Gambaran komponen ada di `plan/gambaran-sistem.md`.
> Semua request web melewati: **Controller** (validasi + try/catch + log) → **Service** (aturan bisnis) → **Repository** (query) → **Database**.

## Daftar alur

1. Login (Bausec)
2. Kelola item & jadwal reminder
3. Status item harian
4. Pembuatan reminder (`reminders:check`)
5. Pengiriman WhatsApp (antrean)
6. Bayar & Perpanjang
7. Bukti bayar & backup 30 hari
8. Cek kesehatan WhatsApp & email peringatan
9. Export Excel
10. Panduan (manual & PDF)

---

## 1. Login (Bausec)

```
User ── NIK + password ──► POST /login (maks 5×/menit per NIK+IP)
                               │
                               ▼
                 BausecAuthService ── POST {BAUSEC_URL}/api/auth/login ──► Bausec
                               │◄────────── {user, roles[]} ─────────────────┘
          ┌────────────────────┼───────────────────────┬────────────────────────┐
   tidak terhubung /     401/4xx                tidak ada role         role IT-REM ada
   timeout / 5xx            │                    app IT-REM                 │
          ▼                 ▼                        ▼                       ▼
 "Server login tidak   "NIK atau password    "Akun Anda tidak     UserService::syncFromBausec
  bisa dihubungi"        salah."               punya akses"        cari users by NIK → email
                                                                    • baru → buat (password acak)
                                                                    • ada  → update nama/email/role
                                                                    • terhapus → ditolak
                                                                           ▼
                                                     Auth::login → session → Dashboard
                                                     (password = NIK → peringatan ganti di Bausec)
```

| Data masuk | Data tersimpan | Tidak disimpan |
|---|---|---|
| NIK, password | `users` (nik, name, email, role), `sessions`, log info login | password, `access_token` |

## 2. Kelola item & jadwal reminder

```
Form Item (Admin/Staff) ──► ItemController ──► ItemService
                                                 ├─ items            (insert/update)
                                                 ├─ reminder_schedules (sinkron daftar H-n)
                                                 └─ status dihitung ulang (lihat §3)
Stop        ──► status = stopped, stop_reason, stopped_by   (reminder berhenti)
Aktifkan    ──► status dihitung ulang dari tanggal expired
In Progress ──► status = in_progress (sedang diproses perpanjangan; tetap diingatkan)
Hapus       ──► soft delete item (tidak muncul lagi, data tetap ada)
```

## 3. Status item

```
hari ini < (expired − jadwal H-n terbesar)          → Active
hari ini ≥ (expired − jadwal H-n terbesar)          → Due Soon
hari ini ≥ expired                                   → Overdue
manual: In Progress / Stopped  (tidak diubah otomatis)
```

Status dihitung ulang saat item disimpan, saat dibayar, dan setiap `reminders:check`.

## 4. Pembuatan reminder — `reminders:check` (harian)

```
Task Scheduler (tiap menit) ── schedule:run ── jam = Settings "reminder.check_time" ──►
ReminderCheckService::run(hari ini)
  untuk setiap item aktif (bukan Stopped):
    1. refresh status
    2. sisa hari = expired − hari ini
       ├─ sisa > 0 : jadwal H-n yang tanggalnya ≤ hari ini
       │             • H-n terkecil      → log status QUEUED  + job WA
       │             • H-n lain tertinggal → log CANCELLED ("dilewati: catch-up")
       └─ sisa ≤ 0 : bila (hari lewat) habis dibagi interval overdue → log QUEUED (tipe overdue) + job WA
    3. log unik per item+jadwal+siklus expired → jalan 2× tidak mengirim dobel
```

| Tabel | Kolom penting |
|---|---|
| `reminder_logs` | item_id, reminder_schedule_id, type, cycle_expiry_date, scheduled_for, target (grup WA), message, status |
| `jobs` | job `SendWhatsAppReminder(log_id)` di antrean `whatsapp` |

## 5. Pengiriman WhatsApp (antrean)

```
queue:work (tiap menit) ──► SendWhatsAppReminder(log_id)
   │  rate limit: 1 pesan tiap 12 detik (= 5/menit)
   ▼
ReminderLogService::send
   ├─ item terhapus / Stopped / sudah dibayar (expired ≠ cycle_expiry_date) → CANCELLED
   ├─ WhatsApp dijeda di Settings → tunda 10 menit, tetap antre
   └─ POST {WHATSAPP_API_URL}/client/sendMessage/{session}  {chatId: grup, content: pesan}
        ├─ sukses            → SENT (+ message id)
        ├─ timeout (45 dtk)  → FAILED, tidak diulang (cegah pesan dobel)
        └─ error lain        → diulang 1, 5, 15, 30, 60 menit … maks 1 hari → FAILED
Admin: Log Reminder → "Kirim ulang" pada log FAILED → log yang sama jadi QUEUED lagi
       (target = WHATSAPP_GROUP_ID saat ini) + job baru
```

## 6. Bayar & Perpanjang

```
Form Bayar (Admin/Staff) ──► PaymentService::pay (1 transaksi DB)
   ├─ tolak bila item Stopped / periode sudah dibayar / expired baru ≤ expired lama
   ├─ payments  insert (periode, invoice, tgl bayar, expired lama → baru, created_by)
   ├─ items     expiry_date = expired baru, status = Active (In Progress dilepas)
   ├─ reminder_schedules disinkron untuk siklus baru
   └─ bukti bayar (opsional) → §7
Job reminder siklus lama yang masih antre → otomatis CANCELLED saat dieksekusi.
Edit pembayaran (Admin) → hanya data pembayaran; expired item tidak diubah.
Hapus pembayaran (Admin) → soft delete; bukti bayar ikut masuk backup.
```

## 7. Bukti bayar & backup 30 hari

```
Unggah (semua role) PDF/JPG ≤ 5 MB, bisa banyak file
   └─► disk INVOICE_DISK (default storage lokal) + tabel attachments
Lihat / unduh ──► AttachmentController (hanya user login)
Hapus ──► soft delete (masuk "backup") ──► Pulihkan dalam 30 hari
attachments:purge (harian) ──► backup > INVOICE_RETENTION_DAYS → file + baris dihapus permanen
```

## 8. Cek kesehatan WhatsApp & email peringatan

```
whatsapp:health (tiap 5 menit)
   └─ GET {WHATSAPP_API_URL}/session/status/{session}
        ├─ CONNECTED → simpan status (badge di topbar)
        └─ terputus  → simpan status + email ke WHATSAPP_ALERT_EMAILS
                        (isi: status & jumlah pesan yang masih antre;
                         diulang tiap 6 jam selama masih terputus)
Admin: Settings → "Cek sekarang" | "Restart WhatsApp" (restart session; bila hilang → start ulang)
Pesan yang antre tetap menunggu dan dikirim setelah WhatsApp tersambung lagi.
```

## 9. Export Excel

```
Tombol Export (Items / Pembayaran) ── filter aktif di URL ──► ExportController
   └─ ExportService: query repository yang sama dengan halaman (maks 10.000 baris)
        └─ .xlsx: judul, waktu & filter, Excel Table (header filter/sort), header beku,
                  tanggal dd-mm-yyyy, warna status (Items) ──► unduh
```

## 10. Panduan (manual & PDF)

```
/panduan?role=  ── role sendiri (Admin boleh pilih Admin/Staff/Manager)
   └─ ManualService: docs/manual/manual.php (daftar bab per role)
        └─ docs/manual/bab/*.md ──Str::markdown──► HTML + daftar isi ──► halaman
/panduan/pdf ──► dompdf ──► cache storage/app/private/manual/ITREM-Manual-{Role}.pdf
                  (dibuat ulang otomatis bila bab/gambar berubah)
```

## Ringkasan data per tabel

| Tabel | Ditulis oleh | Dibaca oleh |
|---|---|---|
| `users` | Login Bausec, Profil, Settings User | Semua halaman (PIC, pembuat, hak akses) |
| `items`, `reminder_schedules` | Form item, Bayar, `reminders:check` (status) | Dashboard, Items, Kalender, Export, reminder |
| `payments` | Bayar & Perpanjang, edit/hapus Admin | Pembayaran, detail item, Export |
| `attachments` | Unggah bukti, hapus/pulihkan, purge | Panel bukti bayar |
| `reminder_logs` | `reminders:check`, job WA, Kirim ulang, pesan uji | Log Reminder, badge antrean, email peringatan |
| `settings` | Settings Umum (Admin) | Scheduler, job WA, health check |
| `jobs`, `failed_jobs` | Antrean Laravel | `queue:work` |
