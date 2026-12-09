# 04. Model Data

Menjelaskan struktur database ITREM setelah seluruh migration dijalankan: ERD, kamus data, enum, dan indeks penting.

[← Kembali ke daftar isi](README.md)

Sumber: `database/migrations/*` dan `app/Models/*`. Tipe ditulis dalam istilah Laravel Schema Builder; tipe fisik bergantung pada driver DB.

## 1. ERD

```
 departments 1 ──< 0..n users          (users.department_id)
 departments 1 ──< 0..n items          (items.department_id)
 categories  1 ──<    n items          (items.category_id)
 vendors     1 ──< 0..n items          (items.vendor_id)
 users       1 ──<    n items          (items.pic_id, items.stopped_by)

 items 1 ──< n reminder_schedules      (reminder_schedules.item_id)
 items 1 ──< n reminder_logs           (reminder_logs.item_id)
 reminder_schedules 1 ──< 0..n reminder_logs (reminder_logs.reminder_schedule_id, null untuk overdue)
 items 1 ──< n payments                (payments.item_id)
 payments 1 ──< n attachments          (attachments.attachable_type/_id, polymorphic)

 users 1 ──< n payments                (payments.created_by)
 users 1 ──< n attachments             (attachments.uploaded_by)
 users 1 ──< n settings                (settings.updated_by)

          ┌─────────────┐        ┌──────────────┐
          │ departments │        │  categories  │      ┌─────────┐
          └──┬───────┬──┘        └──────┬───────┘      │ vendors │
             │       │                  │              └────┬────┘
             ▼       ▼                  ▼                   │
        ┌───────┐  ┌─────────────────────────────────┐      │
        │ users │─►│              items              │◄─────┘
        └───┬───┘  └───┬───────────────┬────────────┬┘
            │          ▼               ▼            ▼
            │  ┌────────────────┐ ┌───────────────┐ ┌──────────┐
            │  │ reminder_      │►│ reminder_logs │ │ payments │
            │  │ schedules      │ └───────────────┘ └────┬─────┘
            │  └────────────────┘                        ▼
            └──────────────────────────────────────► attachments

            users ──► settings (updated_by)

Tabel framework (tanpa relasi bisnis): sessions, cache, cache_locks, jobs,
job_batches, failed_jobs, password_reset_tokens.
```

Kardinalitas utama:

| Relasi | Kardinalitas | FK on delete |
|---|---|---|
| `items.category_id` → `categories` | n : 1, wajib | restrict |
| `items.vendor_id` → `vendors` | n : 0..1 | set null |
| `items.department_id` → `departments` | n : 0..1 | set null |
| `items.pic_id` → `users` | n : 1, wajib | (default, restrict) |
| `items.stopped_by` → `users` | n : 0..1 | set null |
| `users.department_id` → `departments` | n : 0..1 | set null |
| `reminder_schedules.item_id` → `items` | n : 1 | cascade |
| `reminder_logs.item_id` → `items` | n : 1 | cascade |
| `reminder_logs.reminder_schedule_id` → `reminder_schedules` | n : 0..1 | set null |
| `payments.item_id` → `items` | n : 1 | restrict |
| `payments.created_by` → `users` | n : 1 | (default, restrict) |
| `attachments.attachable` (morph) → `payments` | n : 1 | tanpa FK (polymorphic) |
| `attachments.uploaded_by` → `users` | n : 1 | (default, restrict) |
| `settings.updated_by` → `users` | n : 0..1 | set null |

Karena data utama di-soft delete, aturan `cascade`/`restrict` praktis hanya berlaku bila baris dihapus permanen.

## 2. Kamus data tabel bisnis

Kolom `created_at`/`updated_at` (timestamp, null) ada di semua tabel berikut dan tidak diulang. `deleted_at` ditulis bila ada.

### 2.1 `users`

| Kolom | Tipe | Null | Kunci / relasi | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | Tidak | PK | |
| `name` | string(255) | Tidak | | Dari Bausec (`name`/`full_name`), bisa diubah di Profil |
| `nik` | string(255) | Ya | Unik | NIK dari Bausec; diisi saat login pertama |
| `email` | string(255) | Ya | Unik | Dari Bausec bila ada; dilewati bila sudah dipakai user lain |
| `email_verified_at` | timestamp | Ya | | Tidak dipakai |
| `password` | string(255) | Tidak | | Hash string acak 40 karakter; tidak dipakai untuk login |
| `remember_token` | string(100) | Ya | | "Ingat saya" |
| `role` | string(20) | Tidak | | Enum `UserRole`, default `staff`; diperbarui tiap login |
| `department_id` | foreignId | Ya | FK `departments`, set null | Dikelola di ITREM |
| `phone` | string(30) | Ya | | Dikelola di ITREM |
| `deleted_at` | timestamp | Ya | | Soft delete = blokir login |

### 2.2 `departments`

| Kolom | Tipe | Null | Kunci / relasi | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | Tidak | PK | |
| `name` | string(100) | Tidak | | |
| `code` | string(30) | Tidak | Unik | Unik termasuk baris terhapus |
| `deleted_at` | timestamp | Ya | | |

### 2.3 `vendors`

| Kolom | Tipe | Null | Kunci / relasi | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | Tidak | PK | |
| `name` | string(150) | Tidak | | |
| `notes` | text | Ya | | |
| `deleted_at` | timestamp | Ya | | |

### 2.4 `categories`

| Kolom | Tipe | Null | Kunci / relasi | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | Tidak | PK | |
| `name` | string(100) | Tidak | | |
| `code` | string(30) | Tidak | Unik | Huruf besar; menentukan ikon/warna (`itrem.category_styles`) |
| `description` | text | Ya | | |
| `deleted_at` | timestamp | Ya | | |

Seeder mengisi kode `LIC`, `DOM`, `SSL`, `WEB`, `PWEB`, `WAR`, `MNT`.

### 2.5 `items`

| Kolom | Tipe | Null | Kunci / relasi | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | Tidak | PK | |
| `name` | string(150) | Tidak | | |
| `category_id` | foreignId | Tidak | FK `categories`, restrict; indeks | |
| `vendor_id` | foreignId | Ya | FK `vendors`, set null | |
| `department_id` | foreignId | Ya | FK `departments`, set null | |
| `pic_id` | foreignId | Tidak | FK `users`; indeks | Penanggung jawab |
| `start_date` | date | Ya | | ≤ `expiry_date` |
| `expiry_date` | date | Tidak | Indeks | Expired siklus saat ini |
| `status` | string(20) | Tidak | Indeks `(status, expiry_date)` | Enum `ItemStatus`, default `active` |
| `stopped_at` | timestamp | Ya | | Diisi saat Stop |
| `stopped_by` | foreignId | Ya | FK `users`, set null | |
| `stop_reason` | string(255) | Ya | | Wajib saat Stop |
| `notes` | text | Ya | | |
| `deleted_at` | timestamp | Ya | | |

### 2.6 `reminder_schedules`

| Kolom | Tipe | Null | Kunci / relasi | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | Tidak | PK | |
| `item_id` | foreignId | Tidak | FK `items`, cascade | |
| `days_before` | unsignedSmallInteger | Tidak | Unik `(item_id, days_before)` | H-n, 0–365 (validasi) |
| `deleted_at` | timestamp | Ya | | Baris terhapus di-restore saat H-n dipakai lagi |

### 2.7 `reminder_logs`

| Kolom | Tipe | Null | Kunci / relasi | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | Tidak | PK | |
| `item_id` | foreignId | Tidak | FK `items`, cascade | |
| `reminder_schedule_id` | foreignId | Ya | FK `reminder_schedules`, set null | Null untuk tipe `overdue` |
| `type` | string(20) | Tidak | | Enum `ReminderType` |
| `cycle_expiry_date` | date | Tidak | | `expiry_date` item saat log dibuat; beda dengan item = siklus lama |
| `scheduled_for` | date | Tidak | Indeks | Tanggal kirim yang direncanakan |
| `target` | string(100) | Tidak | | ID grup WhatsApp |
| `message` | text | Tidak | | Isi pesan yang dibekukan saat log dibuat |
| `status` | string(20) | Tidak | Indeks | Enum `ReminderStatus`, default `queued` |
| `attempts` | unsignedSmallInteger | Tidak | | Jumlah panggilan API, default 0 |
| `error` | text | Ya | | Error terakhir atau `dilewati: catch-up` |
| `provider_message_id` | string(255) | Ya | | ID pesan dari wwebjs-api |
| `sent_at` | timestamp | Ya | | |

Unik: `(item_id, type, cycle_expiry_date, scheduled_for)`.

### 2.8 `payments`

| Kolom | Tipe | Null | Kunci / relasi | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | Tidak | PK | |
| `item_id` | foreignId | Tidak | FK `items`, restrict | |
| `period_month` | unsignedTinyInteger | Tidak | Indeks `(period_year, period_month)` | 1–12; CHECK di DB non-SQLite |
| `period_year` | unsignedSmallInteger | Tidak | | 2000–2100 (validasi) |
| `invoice_no` | string(100) | Tidak | Indeks | |
| `paid_at` | date | Tidak | | |
| `previous_expiry_date` | date | Tidak | | Expired sebelum bayar |
| `new_expiry_date` | date | Tidak | | Expired setelah bayar |
| `notes` | text | Ya | | |
| `created_by` | foreignId | Tidak | FK `users` | Penginput |
| `deleted_at` | timestamp | Ya | | |

Unik: `(item_id, period_year, period_month)`, termasuk baris terhapus.

### 2.9 `attachments`

| Kolom | Tipe | Null | Kunci / relasi | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | Tidak | PK | |
| `attachable_type` | string(255) | Tidak | Indeks morph | Saat ini selalu `App\Models\Payment` |
| `attachable_id` | unsignedBigInteger | Tidak | Indeks morph | |
| `disk` | string(50) | Tidak | | `local` atau `invoice_share` saat diunggah |
| `path` | string(500) | Tidak | | Path relatif di disk |
| `original_name` | string(255) | Tidak | | Nama file asli |
| `mime` | string(100) | Tidak | | Hasil deteksi isi file |
| `size` | unsignedInteger | Tidak | | Byte |
| `uploaded_by` | foreignId | Tidak | FK `users` | |
| `deleted_at` | timestamp | Ya | | Backup; purge setelah `INVOICE_RETENTION_DAYS` |

### 2.10 `settings`

| Kolom | Tipe | Null | Kunci / relasi | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | Tidak | PK | |
| `key` | string(100) | Tidak | Unik | |
| `value` | string(255) | Ya | | Disimpan sebagai teks |
| `type` | string(20) | Tidak | | Enum `SettingType`, default `string` |
| `updated_by` | foreignId | Ya | FK `users`, set null | |

| Key | Type | Asal |
|---|---|---|
| `reminder.check_time` | `time` | Seeder, Settings Umum |
| `reminder.overdue_interval_days` | `int` | Seeder, Settings Umum |
| `whatsapp.enabled` | `bool` | Seeder, Settings Umum |
| `whatsapp.health` | `string` (JSON) | Dibuat `whatsapp:health`: `connected`, `state`, `message` (≤ 80 karakter), `checked_at`, `since`, `alerted_at` |

## 3. Tabel framework

| Tabel | Dipakai untuk |
|---|---|
| `sessions` | Session login (`SESSION_DRIVER=database`) |
| `cache`, `cache_locks` | Cache settings, rate limiter, lock `withoutOverlapping` (`CACHE_STORE=database`) |
| `jobs` | Antrean `whatsapp` dan `default` |
| `failed_jobs` | Job yang gagal permanen (catatan framework) |
| `job_batches` | Tidak dipakai |
| `password_reset_tokens` | Tidak dipakai (password dikelola Bausec) |

## 4. Enum

| Enum | Kolom | Nilai (label, warna) |
|---|---|---|
| `ItemStatus` | `items.status` | `active` (Active, success), `due_soon` (Due Soon, warning), `in_progress` (In Progress, info), `overdue` (Overdue, danger), `stopped` (Stopped, neutral) |
| `ReminderStatus` | `reminder_logs.status` | `queued` (info), `sent` (success), `failed` (danger), `cancelled` (neutral) |
| `ReminderType` | `reminder_logs.type` | `scheduled`, `overdue`, `manual`, `test` |
| `UserRole` | `users.role` | `admin`, `staff`, `manager` |
| `SettingType` | `settings.type` | `string`, `int`, `bool`, `time` |

`ReminderType::Manual` dan `ReminderType::Test` ada di enum tetapi saat ini tidak dibuat oleh kode (pesan uji tidak membuat log).

## 5. Tabel tanpa soft delete

| Tabel | Alasan |
|---|---|
| `reminder_logs` | Riwayat pengiriman; dibatalkan lewat status `cancelled` |
| `settings` | Konfigurasi; hanya diperbarui |
| Tabel framework | Dikelola Laravel |

## 6. Indeks unik penting

| Tabel | Kolom | Tujuan |
|---|---|---|
| `users` | `nik` | Satu user lokal per NIK |
| `users` | `email` | Satu user per email (nullable) |
| `departments`, `categories` | `code` | Kode unik |
| `reminder_schedules` | `item_id, days_before` | Satu baris per H-n per item |
| `reminder_logs` | `item_id, type, cycle_expiry_date, scheduled_for` | Mencegah pesan ganda |
| `payments` | `item_id, period_year, period_month` | Satu pembayaran per periode per item |
| `settings` | `key` | Satu nilai per key |

## 7. Riwayat skema

| Migration | Perubahan |
|---|---|
| `2026_11_27_000001_drop_cost_location_vendor_contact` | Hapus `items.location_id`, `items.cost`, `payments.amount`, `vendors.contact_name/phone/email`, tabel `locations` |
| `2026_11_27_000002_drop_items_reference_no` | Hapus `items.reference_no` |
| `2026_11_30_000001_create_attachments_table` | Tabel `attachments` |
| `2026_12_01_000001_add_nik_to_users_table` | Tambah `users.nik`; `users.email` menjadi nullable |

Rollback migration penghapusan kolom hanya mengembalikan struktur, bukan data.
