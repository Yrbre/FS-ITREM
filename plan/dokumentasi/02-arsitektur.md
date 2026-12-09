# 02. Arsitektur

Menjelaskan komponen ITREM, teknologi yang dipakai, pola kode backend, dan alasan keputusan arsitektur utama.

[← Kembali ke daftar isi](README.md)

## 1. Diagram konteks

```
                         ┌──────────────────────────┐
   NIK + password  ─────►│ Bausec (SSO internal)    │  POST /api/auth/login
                         └────────────┬─────────────┘
                                      │ user + roles
 ┌────────────┐  HTTPS/HTTP  ┌────────▼─────────────────────────────────┐
 │ Browser    │─────────────►│ ITREM (Laravel 12 + Inertia + React)     │
 │ Admin      │◄─────────────│  - halaman web, Excel, PDF panduan       │
 │ Staff      │              │  - database (SQLite / server DB)         │
 │ Manager    │              │  - disk bukti bayar (INVOICE_DISK)       │
 └────────────┘              └───┬──────────────┬──────────────┬────────┘
                                 │ tabel jobs   │ HTTP REST    │ SMTP
                  Scheduler +    │              ▼              ▼
                  Worker (OS)    │       ┌─────────────┐  ┌──────────────┐
                  tiap menit ────┘       │ wwebjs-api  │  │ Server email │
                                         │ (WhatsApp)  │  └──────┬───────┘
                                         └──────┬──────┘         ▼
                                                ▼          Penerima peringatan
                                       Grup WhatsApp tim IT (WHATSAPP_ALERT_EMAILS)
```

## 2. Diagram komponen

```
HTTP request
   │
   ▼
routes/web.php ── middleware: auth, auth.session, guest, throttle:login, can:*
   │
   ▼
Controller (app/Http/Controllers)  ── FormRequest (app/Http/Requests)
   │  try/catch + reportError()      validasi input
   ▼
Service (app/Services)             ── aturan bisnis, DB::transaction, dispatch job
   │        │
   │        ├── WhatsApp\WhatsAppClient   (adapter wwebjs-api)
   │        ├── Auth\BausecAuthService    (adapter Bausec + sinkron user)
   │        └── Exports\*Export           (maatwebsite/excel)
   ▼
Repository (app/Repositories)      ── semua query Eloquent per model
   │
   ▼
Model (app/Models) + Enum (app/Enums) ── database

Entry point non-HTTP (tipis, memanggil Service):
  routes/console.php   reminders:check, whatsapp:health, attachments:purge + Schedule
  app/Jobs/SendWhatsAppReminder   (queue `whatsapp`)
  app/Mail/WhatsAppDownMail       (queue `default`)

Frontend: resources/js (React + TypeScript), dirender lewat Inertia. Lihat 11-frontend.md.
```

## 3. Stack dan versi

Versi terpasang diambil dari `composer.lock` dan `package-lock.json`.

| Lapisan | Paket | Constraint | Terpasang |
|---|---|---|---|
| Runtime | PHP | `^8.2` (composer.json) | 8.3 (lingkungan dev). Wajib ≥ 8.3 karena `maatwebsite/excel` 4.x |
| Framework | `laravel/framework` | `^12.0` | 12.74.0 |
| Jembatan UI | `inertiajs/inertia-laravel` | `^3.8` | 3.8.0 |
| Nama route di JS | `tightenco/ziggy` | `^2.7` | 2.7.0 |
| Excel | `maatwebsite/excel` | `^4.0` | 4.0.7 (PhpSpreadsheet 5.12.0) |
| PDF | `barryvdh/laravel-dompdf` | `^3.1` | 3.1.2 (dompdf 3.1.6) |
| Tes | `phpunit/phpunit` | `^11.5.3` | 11.5.58 |
| UI | `react`, `react-dom` | `^19.3.1` | 19.3.1 |
| UI | `@inertiajs/react` | `^3.11.0` | 3.11.0 |
| Ikon | `lucide-react` | `^1.81.0` | 1.81.0 |
| Build | `vite` | `^6.0.11` | 6.4.6 |
| CSS | `tailwindcss`, `@tailwindcss/vite` | `^4.0.0` | 4.3.5 |
| Bahasa | `typescript` | `^7.0.2` | 7.0.2 |

Infrastruktur default (`.env.example`): `DB_CONNECTION=sqlite`, `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, zona waktu `Asia/Jakarta`, locale `id`.

## 4. Pola Controller → Service → Repository → Model

| Lapisan | Tugas | Tidak boleh |
|---|---|---|
| Controller | Terima FormRequest, panggil service, kembalikan `Inertia::render` atau redirect dengan flash | Query Eloquent, aturan bisnis, transaksi |
| FormRequest | Validasi format input | Aturan yang butuh status bisnis |
| Service | Aturan bisnis, `DB::transaction`, hitung status, dispatch job, cache | Menyentuh `Request`/session/Inertia |
| Repository | Semua query Eloquent satu model, termasuk query khusus (`dueForCheck`, `kpi`, `exportQuery`) | Aturan bisnis, dispatch job |
| Model | Relasi, `casts`, accessor | Query rumit |
| Command / Job | Entry point tipis, memanggil service | Logika sendiri |

Aturan tambahan:

- Repository berupa class konkret tanpa interface, di-inject lewat constructor. Tes memakai SQLite in-memory dan fake bawaan Laravel, bukan mock repository.
- `MasterRepository` (abstrak) menyatukan pencarian `q`, urut nama, paginasi 20, dan `options()` untuk Kategori, Vendor, Departemen, User.
- Pelanggaran aturan bisnis: `ValidationException` untuk form (error tampil di field), `DomainException` untuk aksi tanpa form (controller mengubahnya jadi flash `error`).
- Service boleh memanggil service lain (`PaymentService` → `ItemService::refreshStatus`); repository tidak memanggil service.

## 5. Penanganan error

Setiap action controller membungkus pemanggilan service dengan `try/catch (Throwable)` dan memanggil `Controller::reportError()`.

| Perilaku | Keterangan |
|---|---|
| Exception framework dilempar ulang | `ValidationException`, `AuthorizationException`, `AuthenticationException`, `HttpExceptionInterface`, `ModelNotFoundException`, `TokenMismatchException` tetap ditangani handler Laravel (error field, 401/403/404/419) |
| Exception lain dicatat | `Log::log(level, "Controller@action: pesan", konteks)` |
| Konteks log | `action`, `user_id`, nama `route`, parameter route (model diganti id), `message`, `exception`. Isi request tidak dicatat, sehingga password dan token tidak masuk log |
| Level | `error` untuk kegagalan tak terduga; `warning` untuk `DomainException` dan kegagalan yang wajar (uji pesan, uji email, restart WhatsApp) |
| Respons ke user | Halaman GET: `abort(500)`. Aksi POST/PUT/DELETE: redirect `back()` dengan flash `error` berbahasa Indonesia; input form dipertahankan (`withInput`, tanpa password) |

Di luar controller:

- `ReminderLogService::send` menyimpan `attempts` dan `error` di luar transaksi agar tetap tercatat walau job gagal.
- `SettingService::all()` menangkap `QueryException` sehingga `schedule:run` tetap jalan sebelum `migrate` (fallback ke `config/itrem.php`).
- `AttachmentService::store` menghapus file yang sudah tertulis bila salah satu file gagal (semua atau tidak sama sekali).
- `AttachmentService::purge` melewati file yang disk-nya tidak terbaca dan mencobanya lagi di jadwal berikutnya.

## 6. Soft delete

Tabel dengan soft delete (`deleted_at`): `users`, `departments`, `vendors`, `categories`, `items`, `reminder_schedules`, `payments`, `attachments`.

| Aturan | Implementasi |
|---|---|
| Relasi ke master yang terhapus tetap tampil | Relasi `belongsTo` di model memakai `withTrashed()` (kategori, vendor, departemen, PIC, pembuat) |
| Pilihan select hanya data aktif | `MasterRepository::options($keepId)`: baris aktif + nilai lama data yang sedang diedit (ditandai `deleted: true`) |
| Validasi pilihan | `ItemRequest`, `UserRequest`, `ProfileRequest`: id harus aktif, kecuali sama dengan nilai lama |
| Kode unik termasuk baris terhapus | Rule `UniqueWithTrashed` (kode kategori, kode departemen, email profil) |
| Item terhapus membatalkan antrean | `ReminderLog::item()` tanpa `withTrashed`; job menemukan `null` lalu menandai log `cancelled` |
| Jadwal reminder | `ReminderScheduleRepository::sync` me-restore baris yang pernah dihapus (unik `item_id, days_before`) |
| Pembayaran periode terhapus | Bayar periode yang sama me-restore baris lama (`restoreWith`) |

Tabel tanpa soft delete dijelaskan di [04-data.md](04-data.md#5-tabel-tanpa-soft-delete).

## 7. Enum

Enum PHP (`app/Enums`) adalah satu sumber nilai, label, dan warna. Nilainya dikirim ke frontend lewat shared prop `enums` (`HandleInertiaRequests`). Daftar nilai ada di [04-data.md](04-data.md#4-enum).

## 8. Struktur folder penting

| Path | Isi |
|---|---|
| `app/Http/Controllers` | 14 controller + base `Controller` (`reportError`, `queryFilters`) |
| `app/Http/Requests` | Validasi form |
| `app/Http/Middleware/HandleInertiaRequests.php` | Shared props: `auth`, `can`, `flash`, `queue_stats`, `whatsapp_health`, `enums`, `ziggy` |
| `app/Services` | Aturan bisnis; subfolder `Auth/` (Bausec) dan `WhatsApp/` (wwebjs-api) |
| `app/Repositories` | Query per model |
| `app/Models`, `app/Enums` | Model Eloquent dan enum |
| `app/Jobs/SendWhatsAppReminder.php` | Job kirim WhatsApp |
| `app/Mail/WhatsAppDownMail.php` | Email peringatan |
| `app/Exports` | Definisi file Excel, trait `Concerns/TitledTable` |
| `app/Policies/ItemPolicy.php` | Otorisasi item |
| `app/Providers/AppServiceProvider.php` | Gate `admin`, `manage-items`; rate limiter `login`, `whatsapp` |
| `app/Rules/UniqueWithTrashed.php` | Rule unik termasuk baris terhapus |
| `config/itrem.php` | Konfigurasi khusus ITREM |
| `routes/web.php`, `routes/console.php` | Route web; perintah artisan dan jadwal |
| `database/migrations`, `database/seeders` | Skema dan data awal (kategori, settings) |
| `docs/manual` | Panduan pemakai (`manual.php` + `bab/*.md`); gambar di `public/manual/img` |
| `resources/js`, `resources/views` | Frontend React; `app.blade.php`, `pdf/manual.blade.php` |
| `tests/Unit`, `tests/Feature` | Tes PHPUnit |

## 9. Keputusan arsitektur (ADR singkat)

| No | Keputusan | Alasan | Konsekuensi |
|---|---|---|---|
| ADR-01 | Inertia + React (TypeScript), tanpa API JSON terpisah | Routing, validasi, otorisasi tetap di Laravel; halaman reaktif tanpa merawat API | Tidak ada API publik untuk sistem lain |
| ADR-02 | Pola Controller → Service → Repository tanpa interface | Logika bisnis terkumpul dan mudah dites; interface satu implementasi hanya menambah file | Mengganti sumber data butuh mengubah repository langsung |
| ADR-03 | SQLite untuk dev, server DB disarankan untuk produksi | SQLite tanpa instalasi; skema tetap portabel | CHECK `period_month` hanya dibuat di non-SQLite. Jenis DB produksi belum dikonfirmasi |
| ADR-04 | Queue driver `database` | Tidak butuh Redis; job tidak hilang saat server restart | Worker harus dijalankan OS (Task Scheduler/systemd) |
| ADR-05 | Rate limit WhatsApp merata (`WHATSAPP_PER_MINUTE`, default 5 = 1 pesan per 12 detik) | Mencegah nomor bot diblokir dan grup dibanjiri | Antrean panjang butuh waktu; worker tidak boleh `--stop-when-empty` |
| ADR-06 | Timeout respons WhatsApp tidak di-retry otomatis | Pesan mungkin sudah terkirim; retry bisa menggandakan pesan | Log jadi `failed`; admin cek grup sebelum Kirim ulang |
| ADR-07 | Unik `(item_id, type, cycle_expiry_date, scheduled_for)` di `reminder_logs` | Pengecekan ganda tidak membuat pesan ganda | Insert duplikat diabaikan |
| ADR-08 | Login Bausec + salinan user lokal | Item, pembayaran, log, PIC butuh `users.id`; password tetap dikelola Bausec | Bausec mati = tidak ada yang bisa login (tidak ada jalur darurat) |
| ADR-09 | `access_token` Bausec dan password tidak disimpan | ITREM tidak memanggil API Bausec lain; mengurangi risiko | Tidak ada fitur yang memakai token |
| ADR-10 | ID grup dan email peringatan hanya dari `.env` | Nilai sensitif operasional tidak bisa diubah lewat UI | Ganti nilai butuh akses server + `config:clear` |
| ADR-11 | Settings di tabel `settings` dengan fallback `config/itrem.php`, di-cache | Jam cek dan interval bisa diubah admin tanpa deploy | Cache dihapus otomatis saat setting diubah |
| ADR-12 | Bukti bayar di disk privat, diunduh lewat controller | File tidak bisa diakses tanpa login | Tidak perlu `storage:link` |
| ADR-13 | Soft delete untuk data utama, backup bukti bayar 30 hari lalu purge | Riwayat aman; ruang disk terkendali | Kode unik memperhitungkan baris terhapus |
| ADR-14 | Export dibatasi 10.000 baris, tanpa antrean | Memori server terjaga; implementasi sederhana | Data besar harus dipersempit filternya |
| ADR-15 | Panduan dari Markdown di repo, PDF di-cache | Satu sumber untuk web dan PDF; diperbarui bersama kode | PDF dibuat ulang otomatis saat file bab lebih baru |
| ADR-16 | Tidak menyimpan nominal uang | Keputusan bisnis 27 November 2026 | Kolom biaya/jumlah dihapus |
