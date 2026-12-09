# M0 — Ringkasan Rencana Pembangunan ITREM
> **Revisi 27 Nov 2026 (keputusan user):** tidak ada **biaya item** (`items.cost`) maupun **jumlah bayar** (`payments.amount`) — ITREM tidak menyimpan nominal uang; **lokasi dihapus** (tabel `locations`, `items.location_id`); **vendor cukup nama & catatan**. Stop reminder tetap bisa **diaktifkan kembali**. Bagian dokumen ini yang masih menyebut biaya/jumlah/lokasi/kontak vendor dianggap tidak berlaku.

> Status: **DRAFT untuk direview user** — belum ada kode yang dikerjakan.
> Sumber: `plan/prd.md` (v1.2), `plan/erd.md` (v1.4), `plan/Design/design.md`, `plan/index.html`.
> Folder proyek: `C:\Users\user\Desktop\Bariq Fajar\04_Colab GITHUB\ITRemainderManagement\itrem` (Laravel 12 yang sudah ada). Nama proyek di laporan: **itrem**.

## 1. Teknologi

| Bagian | Pilihan | Alasan |
|---|---|---|
| Framework | Laravel 12 (sudah terpasang) | sesuai PRD |
| Jembatan server ↔ UI | **Inertia.js v2** (`inertiajs/inertia-laravel` + `@inertiajs/react`) | halaman reaktif tanpa membuat API JSON terpisah; routing, validasi & auth tetap di Laravel |
| UI | **React 19** + **TypeScript** (`.tsx`, `strict`) + **Tailwind CSS v4** (sudah terpasang) | permintaan user; tipe props menangkap salah kontrak saat build; Tailwind mengikuti token design.md |
| Build | Vite + `@vitejs/plugin-react`; cek tipe dengan `tsc --noEmit` | sudah memakai Vite (Vite tidak mengecek tipe, jadi `tsc` dijalankan terpisah) |
| Nama route di React | **Ziggy** (`tightenco/ziggy`) → `route('items.show', id)` | kontrak memakai nama route, bukan URL tertulis |
| Form & reaktivitas | `useForm`, `router.get(..., { preserveState: true })`, partial reload (`only: [...]`) dari Inertia | filter/pencarian tanpa reload penuh, error validasi otomatis ke form |
| Ikon | **lucide-react** | design.md memakai Lucide |
| Font | Outfit via Bunny Fonts (`<link>` di root view) | tanpa dependency |
| Auth | Login/logout **ditulis manual** (1 controller + 1 page), tanpa starter kit | starter kit React Laravel membawa shadcn & banyak halaman yang tidak dipakai |
| Otorisasi | Gate/Policy bawaan Laravel + enum `UserRole`; hak akses dikirim ke React sebagai shared prop `can` | tanpa package permission |
| Queue | `database` (sudah di `.env`), queue `whatsapp` | sesuai PRD |
| Database | SQLite (dev) / MySQL (prod) | sesuai ERD |
| Tes | PHPUnit (sudah terpasang) + `assertInertia`, SQLite in-memory | tanpa tes JS di MVP (logika bisnis di PHP) |
| Excel (Fase 1.1) | diputuskan di M7 | belum dibutuhkan MVP |

Bahasa frontend **TypeScript** (keputusan user, K9). Tipe ditulis tangan di `resources/js/types/` — tanpa generator tipe dari PHP (cukup untuk ukuran proyek ini).

**Tidak dibangun** (tidak ada di PRD/ERD): API JSON / REST terpisah, SSR, drag & drop kanban, tombol "+ Add Event" kalender, filter periode Today/Daily/Weekly/Monthly, progress bar tahapan renewal, kolom prioritas, notifikasi email. Lihat §4.

## 2. Daftar Milestone

| # | File | Isi | Fitur PRD | Bergantung pada |
|---|---|---|---|---|
| M1 | `m1-fondasi.md` | Setup Inertia + React, Migration, Enum, Model, Seeder, Setting, Login, Role, Layout & komponen UI | F10 (login), dasar semua | – |
| M2 | `m2-master-data.md` | CRUD Kategori, Vendor, Departemen, Lokasi, User | F1, F10 | M1 |
| M3 | `m3-item-jadwal.md` | CRUD Item + jadwal reminder manual, status, Stop/Aktifkan/In Progress, filter | F2 | M2 |
| M4 | `m4-engine-reminder-whatsapp.md` | `reminders:check`, job WhatsApp, queue, scheduler, halaman Settings, pesan uji, kirim ulang | F3, F4, F5 | M3 |
| M5 | `m5-pembayaran.md` | Bayar & Perpanjang, riwayat & halaman Pembayaran | F6.1–F6.4 | M3 (M4 untuk tes pembatalan job) |
| M6 | `m6-dashboard.md` | KPI, Upcoming, Board, Kalender, Focus card, indikator antrean | F7 | M3–M5 |
| M7 | `m7-fase-1-1.md` | Lampiran, Audit trail, Laporan & export Excel, import Excel | F6.5, F8, F9 | MVP selesai |

M1–M6 = **MVP** (PRD §9). M7 = **Fase 1.1**, dikerjakan setelah MVP disetujui. Fase 2 (ringkasan mingguan, multi-grup) tidak direncanakan.

## 3. Cara Kerja Tim

### 3.1 Kontrak
Kontrak di tiap milestone = **nama route**, method & URL, **nama page Inertia**, **props** yang dikirim, dan **nama field form**. Dengan kontrak ini `backend` dan `frontend` bisa jalan paralel.

Konvensi props (berlaku untuk semua milestone):
- Nama key **snake_case** (sama dengan kolom DB). Tanggal dikirim sebagai string `Y-m-d`, timestamp ISO-8601. Uang = integer Rupiah.
- Enum dikirim sebagai **value** (`'due_soon'`). Label & warna diambil dari shared prop `enums` (lihat bawah) — satu sumber kebenaran di PHP.
- Paginator dikirim apa adanya dari `paginate()->withQueryString()` (`data`, `links`, `meta`-style key bawaan Laravel).
- Hanya kolom yang dipakai halaman yang dikirim (pakai `select`/`only`/`through`), jangan seluruh model — terutama jangan kirim `password`/token.

- Bentuk props di kontrak tiap milestone **wajib** punya pasangan `type`/`interface` di `resources/js/types/` (frontend yang menulis, mengikuti kontrak). Perubahan kontrak = ubah PHP **dan** tipe TS di putaran yang sama.

Shared props (`HandleInertiaRequests::share`, tersedia di semua page) — ditulis sebagai tipe di `resources/js/types/index.d.ts`:
```ts
type Color = 'success' | 'warning' | 'info' | 'danger' | 'neutral';
type EnumOption<V extends string = string> = { value: V; label: string; color?: Color };

interface SharedProps {
  auth:  { user: { id: number; name: string; email: string; role: UserRole } | null };
  can:   { admin: boolean; manage_items: boolean };
  flash: { success: string | null; error: string | null };
  queue_stats: { queued: number; failed: number };   // diisi M4, sebelumnya 0
  enums: {
    item_status: EnumOption<ItemStatus>[];
    reminder_status: EnumOption<ReminderStatus>[];
    reminder_type: EnumOption<ReminderType>[];
    user_role: EnumOption<UserRole>[];
  };
  ziggy: Config & { location: string };              // dari Ziggy
}

type ItemStatus = 'active' | 'due_soon' | 'in_progress' | 'overdue' | 'stopped';
type ReminderStatus = 'queued' | 'sent' | 'failed' | 'cancelled';
type ReminderType = 'scheduled' | 'overdue' | 'manual' | 'test';
type UserRole = 'admin' | 'staff' | 'manager';
interface Paginated<T> { data: T[]; links: { url: string | null; label: string; active: boolean }[]; current_page: number; last_page: number; total: number }
```
Union enum di TS harus sama dengan PHP Enum (ERD §5.1) — dicek PM saat review tiap milestone.

### 3.2 Pembagian kerja
- **backend**: composer package, migration, model, enum, FormRequest, controller (`return Inertia::render('Items/Index', [...])`), **service & repository (§3.3)**, policy, middleware `HandleInertiaRequests`, command, job, tes Feature/Unit. Tes memakai `assertInertia(fn ($p) => $p->component('Items/Index', false)->has('items.data'))` — argumen `false` agar tes tidak gagal walau file page belum dibuat frontend.
- **frontend**: npm package, `vite.config.ts`, `tsconfig.json`, `resources/views/app.blade.php` (root view Inertia), `resources/js/app.tsx`, `resources/js/types/**`, `resources/js/Pages/**`, `resources/js/Components/**`, `resources/js/Layouts/**`, `resources/css/app.css`. Tidak menyentuh controller/model. Hindari `any`; props page diketik `PageProps<{...}>`.
- Setiap milestone selesai jika: `php artisan test` lulus, `npm run typecheck` (`tsc --noEmit`) **tanpa error**, `npm run build` sukses, page di kontrak tampil di browser dengan data seeder tanpa error di console. PM mengecek sendiri sebelum lanjut milestone berikutnya.
- Tidak ada commit/push tanpa izin user.

### 3.3 Arsitektur kode backend: Service–Repository Pattern
Alur satu arah: **Controller / Command / Job → Service → Repository → Model (Eloquent)**.

| Lapisan | Folder | Tugas | Tidak boleh |
|---|---|---|---|
| **Controller** | `app/Http/Controllers` | Terima `FormRequest`, cek `authorize`, panggil **satu** method service, kembalikan `Inertia::render` / `redirect` | Query Eloquent, aturan bisnis, `DB::transaction` |
| **FormRequest** | `app/Http/Requests` | Validasi input & format (wajib, tipe, unique sederhana) | Aturan yang butuh state bisnis (mis. "item stopped tidak bisa dibayar" → service) |
| **Service** | `app/Services` | Aturan bisnis, `DB::transaction`, menghitung status, dispatch job, hapus cache, memanggil beberapa repository | Menyentuh `Request`/`session`/`Inertia`; menulis query Eloquent langsung |
| **Repository** | `app/Repositories` | **Semua** query Eloquent untuk satu model: `find`, `paginate($filters)`, `create`, `update`, `delete`, query khusus (mis. `dueForCheck()`) | Aturan bisnis, transaksi lintas model, dispatch job |
| **Model** | `app/Models` | Relasi, `casts`, accessor (`style`), `$hidden` | Query rumit, aturan bisnis |
| **Adapter luar** | `app/Services/WhatsApp` | `WhatsAppClient` membungkus API WhatsApp internal | – |
| **Command / Job** | `app/Console/Commands`, `app/Jobs` | Entry point seperti controller: tipis, panggil service | Logika bisnis sendiri |

Aturan tambahan:
- **Repository berupa class konkret tanpa interface**, di-inject lewat constructor (container Laravel). Interface dengan satu implementasi hanya menambah file; tes memakai SQLite in-memory, bukan mock repository. Interface baru ditambahkan bila benar-benar ada sumber data kedua.
- Service menerima **array hasil `$request->validated()`** (atau model hasil route binding), bukan objek `Request`.
- Pelanggaran aturan bisnis di service melempar `ValidationException::withMessages([...])` agar error otomatis tampil di field form Inertia, atau `DomainException` untuk aksi tanpa form (controller ubah jadi flash `error`).
- Service boleh memanggil service lain (mis. `PaymentService` → `ItemService::refreshStatus`), repository **tidak** memanggil service.
- Tes: **Unit** untuk service (pakai `RefreshDatabase`, `Http::fake`, `Queue::fake`, `Carbon::setTestNow`), **Feature** untuk endpoint (status, otorisasi, `assertInertia`).

Daftar class per milestone:

| Milestone | Repository | Service |
|---|---|---|
| M1 | `UserRepository`, `SettingRepository` | `SettingService` (`get`, `set`, cache) — login cukup `Auth` bawaan, tanpa `AuthService` |
| M2 | `CategoryRepository`, `VendorRepository`, `DepartmentRepository`, `LocationRepository` (+ `UserRepository`) | `CategoryService`, `VendorService`, `DepartmentService`, `LocationService`, `UserService` |
| M3 | `ItemRepository`, `ReminderScheduleRepository` | `ItemService` (CRUD + sync jadwal, `refreshStatus`, `markInProgress`, `stop`, `reactivate`) |
| M4 | `ReminderLogRepository` | `ReminderCheckService` (logika `reminders:check`), `ReminderMessageService` (format pesan), `ReminderLogService` (`send`, `markFailed`, kirim ulang, `queueStats`), `WhatsApp\WhatsAppClient` |
| M5 | `PaymentRepository` | `PaymentService` (`pay`, `update`, `delete`, rekap & total) |
| M6 | – (pakai repository yang ada + method agregat baru) | `DashboardService`, `CalendarService` |
| M7 | `AttachmentRepository`, `AuditLogRepository` | `AttachmentService`, `AuditService`, `ReportService`, `ImportService` |

## 4. Perlu Keputusan User (sebelum M1 dimulai)

| # | Topik | Masalah | Usulan PM (default bila tidak dijawab) |
|---|---|---|---|
| K1 | Reset password (F10) | PRD menghapus email, tapi reset password lewat link butuh SMTP | **Admin mereset password user** dari halaman User. Tanpa email. |
| K2 | Kanban & progress di design.md | Kolom *Waiting Payment/Completed*, progress bar tahapan, dan **Priority** tidak punya kolom di ERD | Board pakai **status item**: Due Soon · In Progress · Overdue · Active. Progress bar & Priority **dihapus**. |
| K3 | Status *In Progress* setelah expired | PRD tidak jelas: tetap In Progress atau jadi Overdue? | **Tetap In Progress** (pilihan user dihormati); KPI Overdue dihitung dari `expiry_date < hari ini`, bukan dari status, jadi tetap terlihat. Pesan WA tetap header OVERDUE. |
| K4 | API WhatsApp internal | Endpoint, header auth, format ID grup, contoh respons belum ada (PRD §10) | M4 dibangun dengan `Http::fake()`; **user kirim spesifikasi API sebelum M4 ditutup**. |
| K5 | Halaman sidebar | design.md punya `/renewals` & `/documents`, PRD punya **Pembayaran** | Sidebar MVP: Dashboard, Items, Pembayaran, Calendar, Settings. Reports & Documents muncul di M7. Help **tidak dibuat**. |
| K6 | "Due Soon" | design.md: ≤ H-30. PRD: sejak jadwal reminder pertama | Ikut **PRD** (jadwal pertama = `days_before` terbesar). |
| K7 | Est. Cost bulan ini (KPI) | Definisi belum ada | Jumlah `cost` item tidak-stopped yang `expiry_date`-nya di bulan berjalan. |
| K8 | Lonceng notifikasi | design.md: "reminder belum dibaca"; PRD: jumlah `queued`/`failed` | Ikut **PRD**: dot merah bila ada log `failed`; dropdown berisi jumlah queued & failed. |
| K9 | JavaScript atau TypeScript | – | ✅ **Diputuskan user: TypeScript**. |

## 5. Catatan Teknis Penting (dari review PRD/ERD)

- `Schedule::command(...)->dailyAt(app(SettingService::class)->get(...))` membaca DB saat `schedule:run` — harus aman bila tabel `settings` belum ada (fallback `config('itrem.check_time')`). Ditangani di M1/M4.
- Catch-up overdue: bila server mati beberapa hari, hari overdue yang terlewat **tidak** dikirim ulang (hanya hari ini jika cocok interval). Sesuai semangat F3.7 (jangan banjiri grup) — dicatat, tidak diubah.
- `payments.item_id` restrict + `items` soft delete: item yang punya pembayaran tetap bisa di-soft-delete; riwayat aman.
- Rate-limit WA 1 pesan / 3 detik → `RateLimiter::for('whatsapp', fn () => Limit::perMinute(20))`.
- Tanggal "hari ini" dihitung di server (`Asia/Jakarta`), bukan di browser. Preview tanggal kirim di form boleh dihitung di React (hanya tampilan), penentu sebenarnya tetap server.
