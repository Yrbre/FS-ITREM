# M1 — Fondasi: Setup Inertia + React, Database, Login, Layout
> **Revisi 27 Nov 2026 (keputusan user):** tidak ada **biaya item** (`items.cost`) maupun **jumlah bayar** (`payments.amount`) — ITREM tidak menyimpan nominal uang; **lokasi dihapus** (tabel `locations`, `items.location_id`); **vendor cukup nama & catatan**. Stop reminder tetap bisa **diaktifkan kembali**. Bagian dokumen ini yang masih menyebut biaya/jumlah/lokasi/kontak vendor dianggap tidak berlaku.

> Bergantung pada: keputusan K1, K5, K9 di `m0-ringkasan.md`.
> Hasil akhir: user bisa login, melihat shell aplikasi (sidebar + topbar) sesuai design.md dalam React, semua tabel MVP sudah ada.

## 1. Backend

> **Struktur kode** (Service–Repository, `m0-ringkasan.md` §3.3): buat folder `app/Services` & `app/Repositories`. Class milestone ini: `UserRepository`, `SettingRepository`, `SettingService`. `AuthController` memakai `Auth` bawaan langsung (tanpa service). `HandleInertiaRequests` mengambil data lewat service, bukan query langsung.

### 1.1 Setup Inertia (sisi server)
- `composer require inertiajs/inertia-laravel tightenco/ziggy`.
- `php artisan inertia:middleware` → `HandleInertiaRequests`, daftarkan di `bootstrap/app.php` (grup `web`). Isi `share()` sesuai shared props di `m0-ringkasan.md` §3.1 (`queue_stats` = 0 dulu).
- `rootView = 'app'` (file `resources/views/app.blade.php` dibuat frontend).
- Hapus route & view `welcome` bawaan.

### 1.2 Config & Enum
- `config/itrem.php`: `check_time` (`09:00`), `overdue_interval_days` (1), `timezone` (`Asia/Jakarta`), `category_styles` (persis ERD §5.2), `whatsapp.url` & `whatsapp.token` dari `.env`.
- `.env.example`: tambah `WHATSAPP_API_URL=`, `WHATSAPP_API_TOKEN=`; `APP_TIMEZONE=Asia/Jakarta`, `APP_LOCALE=id`.
- `app/Enums`: `UserRole`, `ItemStatus`, `ReminderType`, `ReminderStatus`, `SettingType` — masing-masing `label()`; `ItemStatus` & `ReminderStatus` juga `color()` (token design.md). Satu helper statis `options(): array` → `[{value, label, color}]` untuk shared prop `enums`. `AuditEvent` ditunda ke M7.

### 1.3 Migration (urutan ERD §4, **tanpa** `enum()`)
1. `departments`, `locations`, `vendors` (soft delete)
2. alter `users`: `role` varchar(20) default `staff`, `department_id` FK nullable set null, `phone`, `deleted_at` (soft delete = user tidak aktif; **tanpa** `is_active`)
3. `categories` (soft delete, `code` unique)
4. `items` (soft delete, index ERD §2.2)
5. `reminder_schedules` (soft delete, unique `item_id, days_before`)
6. `reminder_logs` (**tanpa** soft delete, unique `item_id, type, cycle_expiry_date, scheduled_for`)
7. `payments` (soft delete, unique `item_id, period_year, period_month`; index `invoice_no`; CHECK bulan 1–12)
8. `settings` (`key` unique)

`attachments` & `audit_logs` → M7.

### 1.4 Model
`Department`, `Location`, `Vendor`, `Category` (+ `style()` dan `$appends = ['style']` agar ikut terkirim ke React), `Item`, `ReminderSchedule`, `ReminderLog`, `Payment`, `Setting`, update `User` (`$hidden` password & remember_token). Trait `SoftDeletes` di semua model yang punya `deleted_at` (ERD §6); relasi tampilan (`Item::category/vendor/department/location/pic`, `Payment::creator`) memakai `withTrashed()`. Relasi sesuai diagram ERD, cast enum & tanggal (`date:Y-m-d` agar serialisasi ke props konsisten). Uang = `integer`.

`SettingService::get(string $key, $default = null)` — baca dari cache (`Cache::rememberForever('settings')`), cast sesuai `type`, fallback ke `config('itrem.*')`, **tidak error bila tabel belum ada**. `SettingService::set()` menyimpan lewat `SettingRepository` lalu menghapus cache. Model `Setting` hanya cast & relasi.

### 1.5 Seeder & Factory
- Kategori awal (PRD §5.1) dengan kode `LIC, DOM, SSL, SUB, SUP, WAR, MNT`.
- 4 baris settings default.
- 1 Admin (`admin@itrem.test`, password dari `.env` `SEED_ADMIN_PASSWORD`, fallback `password` hanya di local), 1 Staff, 1 Manager.
- Factory untuk semua model + `DemoSeeder` (±20 item variatif: due soon, overdue, stopped) untuk cek UI.

### 1.6 Login & Role
- `AuthController`: `create` (render page `Auth/Login`), `store` (user terhapus otomatis tidak ditemukan karena `SoftDeletes`, throttle 5/menit, error di key `email`), `destroy` (logout).
- Semua route aplikasi di grup `auth`; guest diarahkan ke `login`.
- Gate: `admin` (role admin), `manage-items` (admin, staff). Manager = hanya lihat. Hasilnya dikirim di shared prop `can`.

### 1.7 Tes
- Login sukses / gagal / **user terhapus (soft delete) ditolak** / guest diarahkan ke login.
- Shared props: `auth.user` tidak memuat `password`; `enums` & `can` ada.
- `SettingService::get` fallback ke config & cast tipe (Unit).
- `migrate:fresh --seed` berjalan.

## 2. Frontend

### 2.1 Setup Inertia (sisi browser)
- `npm i react react-dom @inertiajs/react lucide-react` dan `npm i -D @vitejs/plugin-react typescript @types/react @types/react-dom @types/node`.
- `tsconfig.json`: `strict: true`, `jsx: react-jsx`, `moduleResolution: bundler`, `noEmit: true`, path alias `@/*` → `resources/js/*`, `ziggy-js` → `vendor/tightenco/ziggy`; include `resources/js/**/*`.
- `package.json` script: `"typecheck": "tsc --noEmit"`.
- `vite.config.js` → **`vite.config.ts`**: plugin React, input `resources/js/app.tsx`, alias `@` & `ziggy-js` sama dengan tsconfig.
- `resources/views/app.blade.php`: root view (`@routes`, `@viteReactRefresh`, `@vite(['resources/js/app.tsx', "resources/js/Pages/{$page['component']}.tsx"])`, `@inertiaHead`, `@inertia`, link font Outfit).
- `resources/js/app.tsx`: `createInertiaApp` dengan `resolvePageComponent` ke `./Pages/**/*.tsx`, layout default `AppLayout` (kecuali `Auth/*`), progress bar Inertia warna `ink`.
- Hapus `resources/js/app.js` & `bootstrap.js` (diganti `.tsx`).

### 2.1a Tipe dasar (`resources/js/types/`)
- `index.d.ts`: `SharedProps`, union enum, `Paginated<T>`, `EnumOption` (persis `m0-ringkasan.md` §3.1), lalu `export type PageProps<T = {}> = SharedProps & T`.
- Augmentasi modul `@inertiajs/core` (`PageProps extends SharedProps`) agar `usePage().props` langsung bertipe.
- `global.d.ts`: deklarasi global `route` dari Ziggy (`declare global { var route: typeof ziggyRoute }`).
- `models.ts`: tipe model yang dikirim ke React (`Category`, `Vendor`, `Department`, `Location`, `UserLite`, dst.) — ditambah tiap milestone sesuai kontraknya.

### 2.2 Style
- `resources/css/app.css`: token `@theme` persis design.md §2.1, font Outfit, `tabular-nums`, `prefers-reduced-motion`. `@source` mencakup `resources/js/**/*.tsx`.

### 2.3 Layout
- `Layouts/AppLayout.tsx`: canvas + shell + sidebar yang bisa dibuka & ditutup (design.md §3: tertutup = rail ikon 76px, terbuka = ±240px ikon + label; item sesuai K5, aktif via `route().current('items.*')`) + topbar (logo, search pill → `router.get(route('items.index'), { q })`, shortcut `/`, avatar + nama + role, tombol lonceng (data `queue_stats`, placeholder sampai M6), tombol settings (hanya `can.admin`), logout `router.post(route('logout'))`). Menampilkan `flash` sebagai toast.
- Toggle sidebar: tombol di topbar kiri logo (`aria-expanded`), status disimpan di `localStorage` (`itrem.sidebar`) lewat satu hook kecil `useSidebar()`; transisi lebar 200ms, mati bila `prefers-reduced-motion`. Layout Inertia persisten (`layout` per page), jadi sidebar tidak berkedip saat pindah halaman.
- Responsif: <768px toggle disembunyikan, sidebar → bottom nav ikon saja.
- `Layouts/GuestLayout.tsx` + `Pages/Auth/Login.tsx` (pakai `useForm`).

### 2.4 Komponen (`resources/js/Components`)
`Card`, `Button` (primary/secondary/ghost/icon; bisa jadi `<Link>`), `Badge` (`color`, `icon`), `StatusBadge` (ambil label & warna dari `usePage().props.enums`), `Stat`, `Avatar` (inisial), `Input`, `Select`, `Textarea`, `Field` (label + error), `Modal`, `ConfirmDialog`, `EmptyState`, `Pagination` (dari `links` paginator), `Toast`.
Setiap komponen punya tipe props sendiri (`ButtonProps`, `BadgeProps` dengan `color: Color`, dst.).
Helper `resources/js/lib/format.ts`: `rupiah(n: number)`, `formatDate(ymd: string)` (bahasa Indonesia, "Sen, 24 Nov 2026").

### 2.5 Page sementara
`Pages/Dashboard.tsx` ("Welcome back, {first_name} 👋") — diisi di M6.

## 3. Kontrak

| Route name | Method & URL | Controller | Page Inertia | Props | Field form |
|---|---|---|---|---|---|
| `login` | GET `/login` | `AuthController@create` | `Auth/Login` | – | – |
| `login.store` | POST `/login` | `AuthController@store` | redirect `dashboard` | error: `email` | `email`, `password`, `remember` |
| `logout` | POST `/logout` | `AuthController@destroy` | redirect `login` | – | – |
| `dashboard` | GET `/` | `DashboardController` | `Dashboard` | – (sementara) | – |

Shared props: lihat `m0-ringkasan.md` §3.1.

## 4. Kriteria Selesai
- `php artisan migrate:fresh --seed` sukses di SQLite.
- `php artisan test` lulus.
- `npm run typecheck` tanpa error, `npm run build` sukses.
- Login sebagai admin → shell React tampil sesuai design.md di 1440px dan 375px, pindah halaman tanpa reload penuh, console browser bersih; logout berfungsi.

## 5. Pembagian Tugas
| Agen | Tugas | Paralel? |
|---|---|---|
| backend | §1 seluruhnya | ya |
| frontend | §2 seluruhnya | ya (pakai kontrak §3) |
