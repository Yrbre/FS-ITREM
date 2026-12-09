# 05. Alur Proses

Menggambarkan urutan interaksi antarkomponen untuk proses utama ITREM. Aturan bisnis tiap langkah dirinci di [03-fitur.md](03-fitur.md).

[← Kembali ke daftar isi](README.md)

Dokumen ini mengembangkan `plan/Design/flow-data.md`. Notasi: `──►` panggilan, `◄──` balasan, `[..]` kondisi.

## 1. Daur hidup item

```
            buat item
                │
                ▼
   ┌────────► active ──(hari ≥ expired − H-n terbesar)──► due_soon ──(hari ≥ expired)──► overdue
   │            │                                            │                            │
   │            └──────────────── tandai In Progress ────────┴────────────────────────────┤
   │                                                                                      ▼
   │                                                                                in_progress
   │                                                                                      │
   ├──────── Bayar & Perpanjang (expired baru, status dihitung ulang) ◄───────────────────┤
   │                                                                                      │
   └──────── Aktifkan kembali ◄── stopped ◄── Stop (dari status apa pun selain stopped) ◄─┘
```

Status `in_progress` dan `stopped` tidak diubah oleh perhitungan otomatis. Batal In Progress mengembalikan status hasil perhitungan.

## 2. Login (Bausec)

```
Browser          AuthController       BausecAuthService        Bausec           UserService / DB
   │ POST /login     │                       │                    │                    │
   │ (NIK, password) │                       │                    │                    │
   │────────────────►│ throttle:login (5/menit per NIK+IP)       │                    │
   │                 │ LoginRequest valid    │                    │                    │
   │                 │──login(nik, pwd)─────►│                    │                    │
   │                 │                       │─POST /api/auth/login (connect 5s, total BAUSEC_TIMEOUT)
   │                 │                       │───────────────────►│                    │
   │                 │                       │◄── 2xx {user, roles} / 4xx / 5xx ──────│
   │                 │                       │ [koneksi gagal/timeout/5xx/tanpa user] → BausecUnavailableException
   │                 │                       │ [4xx] → ValidationException "NIK atau password salah."
   │                 │                       │ [tanpa role app ITREM] → "NIK atau password salah." (alasan di log)
   │                 │                       │─syncFromBausec(nik, name, email, role)─────────────────►│
   │                 │                       │                    │   cari NIK saja (termasuk terhapus)     
   │                 │                       │                    │   [baru] buat, password acak
   │                 │                       │                    │   [ada] update name/email/role
   │                 │                       │                    │   [terhapus] tolak "NIK atau password salah."
   │                 │                       │◄────────────────────────────────────── User ─────────│
   │                 │◄────── User ──────────│ log info "Login Bausec berhasil" (nik, user_id, role, ip)
   │                 │ Auth::login(remember), session regenerate
   │◄── redirect intended / Dashboard (+ warning bila password = NIK)
```

Kegagalan Bausec ditampilkan sebagai flash `error`; kesalahan kredensial sebagai error field `login`. Input dikembalikan tanpa password.

## 3. Pengecekan reminder harian

```
OS (tiap menit)     schedule:run          ReminderCheckService     ItemService      ReminderLogRepository   Queue (jobs)
     │──────────────►│                          │                     │                     │                   │
     │               │ [jam = reminder.check_time WIB, tanpa overlap]   │                     │                   │
     │               │──reminders:check────────►│                     │                     │                   │
     │               │                          │ per 500 item bukan stopped                │                   │
     │               │                          │──refreshStatus─────►│                     │                   │
     │               │                          │ hitung sisa hari, pilih jadwal (catch-up) / overdue (interval)
     │               │                          │ susun pesan (ReminderMessageService)       │                   │
     │               │                          │ BEGIN TRANSACTION   │                     │                   │
     │               │                          │──createUnlessExists(queued / cancelled)──►│                   │
     │               │                          │◄── log baru / null (sudah ada) ───────────│                   │
     │               │                          │──[log queued baru] dispatch SendWhatsAppReminder(log_id) afterCommit──►│
     │               │                          │ COMMIT              │                     │                   │
     │               │◄── {queued, skipped} ────│                     │                     │                   │
```

Pengecekan yang dijalankan dua kali pada hari yang sama tidak membuat log atau job kedua.

## 4. Pengiriman WhatsApp

```
queue:work        SendWhatsAppReminder     ReminderLogService      WhatsAppClient        wwebjs-api
    │ ambil job (queue whatsapp)  │                │                      │                     │
    │────────────────────────────►│ RateLimited('whatsapp'): 1 izin / 12 dtk
    │                             │ [belum dapat izin] release(sisa jendela) ──► kembali ke antrean
    │                             │──send(log_id)─►│                      │                     │
    │                             │                │ [log ≠ queued] selesai
    │                             │                │ [item hapus/stopped/expired berubah] → cancelled
    │                             │                │ [whatsapp.enabled = false] → return false
    │                             │◄── false ──────│                      │                     │
    │                             │ release(600 dtk)                      │                     │
    │                             │                │ attempts + 1         │                     │
    │                             │                │──sendToGroup────────►│                     │
    │                             │                │                      │─POST /client/sendMessage/{session}
    │                             │                │                      │────────────────────►│
    │                             │                │                      │◄── {success, message.id}
    │                             │                │◄── message id ───────│                     │
    │                             │                │ → sent, sent_at, provider_message_id
    │                             │                │ [timeout respons] → failed, tanpa retry
    │                             │                │ [error lain] simpan error, throw
    │                             │◄── exception ──│                      │                     │
    │ retry: 60, 300, 900, 1800, 3600 dtk (berulang) sampai 24 jam ──► failed() → log failed
```

Kirim ulang oleh Admin mengubah log `failed` menjadi `queued` secara atomik, lalu men-dispatch job baru dengan alur yang sama.

## 5. Bayar & Perpanjang

```
Browser         PaymentController        PaymentService             Repositories / DB          AttachmentService
   │ POST /items/{id}/pay  │                     │                          │                          │
   │──────────────────────►│ can:manage-items    │                          │                          │
   │                       │ PaymentRequest valid│                          │                          │
   │                       │──pay(item, data)───►│ [item stopped] DomainException → flash error      │
   │                       │                     │ BEGIN TRANSACTION        │                          │
   │                       │                     │──findPeriod (termasuk terhapus)───────────────────►│
   │                       │                     │ [periode aktif ada] ValidationException (invoice, id)
   │                       │                     │ [expired baru ≤ lama] ValidationException          │
   │                       │                     │──create / restoreWith payment ─────────────────────►│
   │                       │                     │──update item: expiry_date baru, status active ─────►│
   │                       │                     │──sync reminder_schedules ──────────────────────────►│
   │                       │                     │──refreshStatus ────────────────────────────────────►│
   │                       │                     │ COMMIT                   │                          │
   │                       │◄── Payment ─────────│                          │                          │
   │                       │ [ada files] ──store(payment, files)──────────────────────────────────────►│
   │                       │                     │                          │   tulis ke INVOICE_DISK + baris
   │                       │                     │                          │   [gagal] hapus file yang sudah tertulis
   │◄── redirect detail item (success, atau error "bukti bayar gagal disimpan")
```

Job reminder siklus lama yang masih antre dibatalkan saat diproses karena `cycle_expiry_date` tidak sama lagi dengan `expiry_date` item.

## 6. Pemantauan WhatsApp dan email peringatan

```
schedule:run (*/5) ──► whatsapp:health ──► WhatsAppHealthService::check
                                               │──GET /session/status/{session} (timeout 10 dtk)
                                               │ simpan setting whatsapp.health
                                               │ [terputus dan (baru terputus atau alerted_at ≥ 6 jam lalu) dan ada penerima]
                                               │     Mail::queue(WhatsAppDownMail) ──► queue default ──► SMTP
                                               ▼
                                     badge di tampilan (shared prop whatsapp_health)
```

## 7. Bukti bayar: hapus, pulihkan, purge

```
Hapus ──► soft delete (backup) ──► [≤ INVOICE_RETENTION_DAYS] Pulihkan ──► aktif lagi
                    │
                    └─[> INVOICE_RETENTION_DAYS] attachments:purge (harian 00:00)
                              ├─ disk tidak terbaca → lewati, coba besok
                              ├─ file hilang → hapus baris, log warning
                              └─ hapus file + hapus baris permanen
Hapus pembayaran ──► semua bukti bayarnya ikut masuk backup (tidak bisa dipulihkan setelah pembayaran terhapus)
```

## 8. Export dan Panduan

```
GET /items/export?filter ──► ExportService ──► hitung baris ──[> 10.000] flash error
                                                   └─[≤ 10.000] log info ──► unduh .xlsx

GET /panduan/pdf?role ──► ManualService ──► [cache PDF lebih baru dari semua sumber] kirim cache
                                         └─► render dompdf ──► simpan storage/app/private/manual ──► kirim
```
