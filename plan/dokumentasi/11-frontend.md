# 11. Frontend

Dokumen ini menjelaskan struktur, konvensi, dan design system antarmuka ITREM bagi pengembang yang merawat UI.

[← Kembali ke daftar isi](README.md)

## 1. Stack dan perintah

| Paket | Versi terpasang | Peran |
|---|---|---|
| `react`, `react-dom` | 19.3.1 | Library UI |
| `@inertiajs/react` | 3.11.0 | Jembatan Laravel ↔ React (tanpa API terpisah) |
| `typescript` | 7.0.2 | Mode `strict`, `noEmit` (hanya pemeriksaan tipe) |
| `tailwindcss`, `@tailwindcss/vite` | 4.3.5 | Styling; token di `@theme` dalam `resources/css/app.css` |
| `vite` | 6.4.6 | Bundler dan dev server |
| `laravel-vite-plugin` | 1.3.0 | Integrasi Vite dengan Blade (`@vite`) dan `resolvePageComponent` |
| `@vitejs/plugin-react` | 5.2.0 | JSX dan Fast Refresh |
| `lucide-react` | 1.81.0 | Seluruh ikon |
| Ziggy (`tightenco/ziggy`, Composer) | lihat `composer.lock` | Fungsi global `route()`; di-alias ke `vendor/tightenco/ziggy` |

`axios` dan `concurrently` ada di `devDependencies`, tetapi tidak diimpor di `resources/js`.

| Perintah | Fungsi |
|---|---|
| `npm run dev` | Dev server Vite (HMR), dipakai bersama `php artisan serve` |
| `npm run build` | Build produksi ke `public/build` |
| `npm run typecheck` | `tsc --noEmit`; wajib bersih sebelum merge |

Konfigurasi: `vite.config.ts` (entry `resources/js/app.tsx`, alias `@` → `resources/js`, alias `ziggy-js`), `tsconfig.json` (target ES2022, `moduleResolution: bundler`, path `@/*`). Blade root `resources/views/app.blade.php` memuat font Outfit dari `fonts.bunny.net`, directive `@routes`, dan `@vite` untuk `app.tsx` serta file page aktif.

## 2. Struktur `resources/js`

```
resources/js/
├── app.tsx            # createInertiaApp: resolve page, layout default, judul "<judul> · ITREM"
├── Components/        # Komponen UI bersama (24 file)
├── Layouts/           # AppLayout, GuestLayout, MasterLayout, SettingsLayout
├── Pages/             # Satu file = satu halaman Inertia (nama = argumen Inertia::render)
│   ├── Auth/  Items/  Manual/  Master/{Categories,Departments,Vendors}/
│   ├── Payments/  Profile/  Reminders/  Settings/{General.tsx, Users/}
│   └── Calendar.tsx  Dashboard.tsx
├── lib/
│   ├── format.ts      # Tanggal/bulan/ukuran file berlocale id-ID, zona Asia/Jakarta
│   └── options.ts     # toOptions(): master → opsi Select, penanda "(dihapus)"
└── types/
    ├── index.d.ts     # Enum status, SharedProps, Paginated, PageProps, augmentasi Inertia
    ├── models.ts      # Bentuk data model yang dikirim controller
    └── global.d.ts    # Deklarasi global `route` (Ziggy)
```

## 3. Cara kerja Inertia di proyek ini

**Halaman.** Controller memanggil `Inertia::render('Items/Index', [...props])`; `app.tsx` me-resolve ke `Pages/Items/Index.tsx` lewat `import.meta.glob`. Props halaman diketik di file page itu sendiri memakai tipe dari `@/types/models`.

**Layout persisten** (ditetapkan di `app.tsx`, bukan di tiap page):

| Prefix nama page | Layout |
|---|---|
| `Auth/*` | `GuestLayout` |
| `Settings/*` | `[AppLayout, SettingsLayout]` |
| `Master/*` | `[AppLayout, MasterLayout]` |
| lainnya | `AppLayout` |

**Shared props** (`app/Http/Middleware/HandleInertiaRequests.php`, tipe `SharedProps` di `types/index.d.ts`, tersedia lewat `usePage().props` tanpa cast karena augmentasi `InertiaConfig`):

| Prop | Isi | Catatan |
|---|---|---|
| `auth.user` | `id`, `name`, `email`, `role` atau `null` | |
| `can.admin` | Gate `admin` (role Admin) | Menyembunyikan Settings, aksi edit/hapus pembayaran, retry log |
| `can.manage_items` | Gate `manage-items` (Admin, Staff) | Tombol tambah item, Bayar & Perpanjang |
| `flash.success / warning / error` | Pesan sesi | Ditampilkan `AppLayout` sebagai `Toast` (prioritas error → warning → success); `Login` menampilkan `flash.error` inline |
| `queue_stats` | `{ queued, failed }` | Lonceng di topbar; lazy (closure) |
| `whatsapp_health` | `{ connected, state, since }` atau `null` untuk tamu | `connected: null` = belum pernah dicek |
| `enums` | `item_status`, `reminder_status`, `reminder_type`, `user_role` sebagai `{ value, label, color? }[]` | Sumber tunggal label dan warna; tipe union di `types/index.d.ts` harus sama dengan PHP Enum |
| `ziggy` | Konfigurasi rute + `location` | Dipakai `route()` |

**Navigasi dan form.**
- Tautan internal memakai `<Link>` dari Inertia atau `Button` dengan `href`.
- Form memakai `useForm` (`form.post/put`, `form.errors`, `form.processing`, `form.progress` untuk unggahan).
- Aksi tanpa form (ubah status item, retry, uji WhatsApp) memakai `router.post/delete` dengan `preserveScroll` dan `onStart/onFinish` untuk status tombol.
- Filter daftar memakai `router.get(route(...), filter, { preserveState: true, preserveScroll: true, replace: true })`; pencarian `MasterIndex` di-debounce 300 ms.
- `Reminders/Index` melakukan polling `router.reload({ only: ['logs', 'queue_stats'] })` tiap 30 detik saat tab terlihat.

**Route helper.** `route('nama.route', params)` global dari Ziggy (directive `@routes`); `route().current('items.*')` untuk status aktif menu, `route().has()` untuk tautan yang rutenya mungkin belum ada.

**Unduhan.** Respons berupa file memakai `<a href>` biasa, bukan `<Link>`: Export Excel (`items.export`, `payments.export` dengan filter aktif), PDF Panduan (`manual.pdf`), dan unduh bukti bayar (`attachments.download`, atribut `download`).

## 4. Layout

**`AppLayout`** (semua halaman setelah login)
- Shell penuh layar `min-h-dvh bg-shell`, tautan lompat "Langsung ke konten" ke `#konten`.
- Topbar: tombol buka/tutup sidebar (≥768px), logo ITREM ke Dashboard, `SearchPill` (submit ke `items.index?q=`, pintasan `/`), lonceng antrean, ikon Settings (hanya Admin), menu avatar.
- Sidebar: rail 48px atau lebar 240px; status tersimpan di `localStorage` kunci `itrem.sidebar` (default tertutup). Di bawah 768px berubah menjadi bottom nav ikon.
- Menu: Dashboard, Items, Pembayaran, Calendar, Master Data (accordion saat sidebar terbuka, flyout saat rail, popover di mobile; daftar dari `MASTER_LINKS` di `MasterLayout`), lalu Settings (Admin) dan Panduan di bagian bawah.
- `QueueBell`: titik merah bila ada log gagal atau WhatsApp terputus; panel berisi jumlah antre/gagal, status WhatsApp, tautan "Lihat log".
- `UserMenu`: nama dan label role (≥1280px), "Profil saya", "Keluar" (`POST logout`).
- Semua popover ditutup lewat klik di luar atau Esc (hook `useDismiss`, fokus kembali ke pemicu).

**`GuestLayout`**: halaman login dua kolom (panel `bg-shell rounded-shell` berisi logo dan tagline, form di kanan); satu kolom di mobile.

**`MasterLayout`**: judul "Master Data · <submenu aktif>", tanpa tab. **`SettingsLayout`**: judul "Settings" + tab Umum / User.

## 5. Daftar halaman

Role: A = Admin, S = Staff, M = Manager. Akses ditegakkan di server; UI hanya menyembunyikan aksi.

| Page | URL / route | Role | Isi |
|---|---|---|---|
| `Auth/Login` | `/login` · `login` | tamu | Form NIK + password Bausec, "Ingat saya" |
| `Dashboard` | `/` · `dashboard` | A S M | Sapaan, 3 KPI (`Stat`), Upcoming Renewals, Renewal Board, kalender mini, Upcoming Focus |
| `Calendar` | `/calendar` · `calendar` | A S M | Kalender bulanan besar + daftar jatuh tempo bulan ini |
| `Items/Index` | `/items` · `items.index` | A S M | Filter, tabel item, Export Excel, tombol tambah (A S) |
| `Items/Form` | `/items/create`, `/items/{item}/edit` | sesuai policy item | Form item + `ScheduleInput` |
| `Items/Show` | `/items/{item}` · `items.show` | A S M | Info item, jadwal reminder, riwayat pembayaran, log reminder; aksi status (in progress, stop, aktifkan, hapus) sesuai `item.can` |
| `Payments/Create` | `/items/{item}/pay` · `payments.create` | A S | Bayar & Perpanjang: `PaymentFields`, jadwal, unggah bukti |
| `Payments/Edit` | `/payments/{payment}/edit` | A | Edit data pembayaran |
| `Payments/Index` | `/payments` · `payments.index` | A S M | Filter, tabel pembayaran, Export Excel, bukti bayar, hapus (A) |
| `Reminders/Index` | `/reminders` · `reminders.index` | A S M | Log reminder WhatsApp, filter, retry (A), polling 30 detik |
| `Master/Categories/Index`, `Form` | `/master/categories` | semua role login (tanpa gate di route) | CRUD kategori |
| `Master/Vendors/Index`, `Form` | `/master/vendors` | sama | CRUD vendor |
| `Master/Departments/Index`, `Form` | `/master/departments` | sama | CRUD departemen |
| `Settings/General` | `/settings/general` | A | Jam cek, interval overdue, status WhatsApp (cek/restart), pesan uji WA dan email |
| `Settings/Users/Index`, `Form` | `/settings/users` | A | Daftar dan edit user (tanpa tambah; user dibuat saat login Bausec pertama) |
| `Profile/Edit` | `/profile` · `profile.edit` | A S M | Data profil; kartu Password berisi keterangan bahwa password dikelola di Bausec |
| `Manual/Show` | `/panduan` · `manual.show` | A S M | Manual per role (Admin dapat berganti role), daftar isi, Unduh PDF |

## 6. Komponen bersama (`Components/`)

| Komponen | Fungsi | Props penting |
|---|---|---|
| `Button` | Tombol; menjadi `<Link>` bila diberi `href` | `variant` (`primary`, `secondary`, `ghost`, `danger`, `icon`), `icon`; varian `icon` wajib `aria-label`. Ekspor `buttonClass()` untuk `<a>` biasa |
| `Card` | Kontainer section di dalam halaman | `title`, `subtitle`, `action`, `className` |
| `Field` | Label + hint + error yang terhubung ke kontrol | `label`, `hint`, `error`, `children: (c) => <Input {...c} />` (render prop berisi `id`, `aria-invalid`, `aria-describedby`) |
| `Input`, `Select`, `Textarea` | Kontrol form bergaya seragam | `Select`: `options: SelectOption[]`, `placeholder`. `Input` mengekspor `controlClass` |
| `Badge` | Pil berwarna | `color: Color`, `icon`. Ekspor `colorClass` |
| `StatusBadge` | Badge dari shared `enums` | `kind` (default `item_status`), `value` |
| `CategoryBadge` | Badge kategori dengan ikon dari `style.icon` | `category` |
| `ItemMeta` | Ekspor bernama `DueDate` (merah bila lewat, kuning bila ≤7 hari, netral bila stopped) dan `Pic` (avatar + nama) | `item`, `name` |
| `Avatar` | Inisial nama | `name`, `className` |
| `Stat` | Angka KPI | `label`, `value`, `icon`, `danger` |
| `Calendar` | Kalender bulan dengan titik status per tanggal | `calendar`, `itemsByDate`, `large`. Ekspor `DOT` |
| `EmptyState` | Keadaan kosong | `title`, `description`, `icon`, `action` |
| `Pagination` | Navigasi dari `links` paginator Laravel | `links` |
| `Modal` | `<dialog>` bawaan (fokus terkunci, Esc menutup) | `open`, `onClose`, `title`, `footer`, `className` |
| `ConfirmDialog` | Konfirmasi di atas `Modal` | `open`, `onClose`, `onConfirm`, `title`, `message`, `confirmLabel`, `danger`, `processing` |
| `Toast` | Notifikasi bawah layar dalam live region | `toast: { tone, message } \| null`, `onDismiss`, `duration` (4000 ms; hanya `success` hilang otomatis) |
| `MasterIndex` | Halaman daftar generik: pencarian, tabel (kartu di <768px), hapus, tambah | `base` (prefix route), `title`, `noun`, `rows`, `filters`, `columns`, `deleteMessage`, `canDelete`, `creatable` (false = tanpa tombol Tambah). Ekspor `RowTitle`, `orDash`, tipe `Column` |
| `MasterForm` | Bingkai form create/edit: judul, grid field, Batal + Simpan | `title`, `back`, `processing`, `errors`, `onSubmit`, `submitLabel`. Dipakai juga oleh form item, pembayaran, dan user |
| `PaymentFields` | Field periode, invoice, tanggal bayar, catatan | `data`, `setData`, `errors`, `children` |
| `ScheduleInput` | Editor jadwal H-n (preset 30/14/7/3/1) + pratinjau tanggal kirim | `value`, `onChange`, `expiryDate`, `overdueInterval`, `errors`, `clearErrors` |
| `AttachmentsPanel` | Modal bukti bayar: lihat, unduh, hapus, tambah, pulihkan dari backup | `payment`, `onClose`. Ekspor bernama `FilePicker` (PDF/JPG, maks 5 MB, cek di browser hanya bantuan) dan `ClipButton` |

## 7. Design system

Sumber: `plan/Design/design.md`; token dideklarasikan di `@theme` pada `resources/css/app.css` sehingga tersedia sebagai kelas Tailwind (`bg-shell`, `text-ink`, `rounded-card`, dst.).

**Warna.**

| Kelompok | Token |
|---|---|
| Permukaan | `canvas` (hanya login), `shell` (latar aplikasi), `surface` (kartu), `surface-2` (kontrol, popover), `line` (garis) |
| Teks | `ink` (utama), `ink-2` (sekunder), `muted` (keterangan) |
| Aksen | `primary` / `primary-fg` (hitam/putih) |
| Status | Pasangan `*-bg` / `*-fg` untuk `info`, `success`, `warning`, `danger`, `neutral`; nama sama dengan tipe `Color` dan `color` dari enum PHP |

**Tipografi.** Font Outfit (`--font-sans`), angka `tabular-nums` global. Skala sudah 1,2× dari versi awal: `text-display` 34px, `text-kpi` 31px, `text-h2` 22px, `text-h3` 17px, `text-body` 16px, `text-caption` 14px, `text-badge` 12px. Penekanan memakai `font-medium`, bukan ukuran tambahan.

**Spasi dan bentuk.** Radius `rounded-shell` 28px, `rounded-card` 18px, `rounded-ctrl` 12px. Tinggi kontrol: tombol `h-11`, input dan search `h-12`, tombol ikon `size-12`. Jarak antar section umumnya `gap-6`; field form `gap-2` (label di atas, hint/error di bawah).

**Tata letak.** Aplikasi memenuhi seluruh viewport tanpa bingkai kartu luar (revisi desain 27 Nov 2026); `Card` hanya dipakai untuk section di dalam halaman. Judul halaman `h1.text-display`. Tidak ada bayangan kecuali popover dan toast (`shadow-[0_8px_24px_rgb(0_0_0/0.06)]`).

**Ikon.** Hanya `lucide-react`, `strokeWidth={1.75}`, ukuran `size-5`/`size-6`, selalu `aria-hidden` bila ada teks atau `aria-label` di elemen induk.

**Responsif.** Breakpoint Tailwind bawaan. `<768px` (`md`): bottom nav, search pill disembunyikan, tabel `MasterIndex` menjadi kartu, padding bawah `pb-28` untuk ruang bottom nav. `xl`: nama dan role user tampil di topbar, Dashboard menjadi grid 12 kolom.

**Motion.** Transisi 150–200 ms `ease-out`, masuk popover/toast memakai varian `starting:`. `prefers-reduced-motion` mematikan animasi secara global di `app.css`.

**`.manual-prose`.** Gaya isi Panduan (HTML hasil render Markdown di server, disisipkan lewat `dangerouslySetInnerHTML` di `Manual/Show`): heading `h1` dengan garis pemisah dan `scroll-mt-6` untuk daftar isi, paragraf maks 72ch, `blockquote` bernuansa info, tabel dapat digulir horizontal, gambar berbingkai.

## 8. Tipe, konvensi, aksesibilitas, bahasa

**Tipe bersama.**
- `types/index.d.ts`: `ItemStatus`, `ReminderStatus`, `ReminderType`, `UserRole`, `Color`, `EnumOption`, `AuthUser`, `SharedProps`, `Paginated<T>`, `PageProps<T>`.
- `types/models.ts`: tipe per kontrak page, mis. `ItemRow`, `ItemDetail`, `PaymentIndexRow`, `ReminderLogIndexRow`, `Option`, `CalendarData`, `DashboardKpi`. Tanggal dikirim sebagai string `Y-m-d` atau ISO; array kosong dari PHP dapat berupa `[]` (lihat `CalendarData.days`, `ItemsByDate`).

**Konvensi.**
- Komponen dan page: PascalCase, satu komponen default per file; helper kecil boleh diekspor bernama dari file yang sama (`RowTitle`, `DueDate`, `FilePicker`).
- Folder page mengikuti resource: `Index`, `Show`, `Form` (create dan edit dalam satu file), `Create`/`Edit` bila bentuknya berbeda.
- Import memakai alias `@/`; tipe diimpor dengan `import type`.
- Format tanggal hanya lewat `lib/format.ts` (zona Asia/Jakarta, string `Y-m-d` dibaca sebagai UTC agar hari tidak bergeser).
- Label dan warna status tidak di-hardcode; ambil dari `enums` (`StatusBadge`).
- Kelas Tailwind memakai token proyek, bukan warna bawaan (`text-ink`, bukan `text-gray-900`).

**Aksesibilitas.**
- Setiap kontrol form lewat `Field` (label `htmlFor`, `aria-invalid`, `aria-describedby` ke hint/error).
- Pesan error di halaman memakai `role="alert"` (Login, `ScheduleInput`); notifikasi umum memakai live region `role="status" aria-live="polite"` (`Toast`, status di Settings).
- Fokus terlihat `focus-visible:ring-2 ring-ink/20` di semua elemen interaktif; menu memakai `aria-expanded`/`aria-controls`; tautan aktif `aria-current="page"`; menu yang belum tersedia `aria-disabled`.
- Target sentuh minimal 44px (`h-11`); `Modal` memakai `<dialog>` agar fokus terkunci dan kembali ke pemicu.

**Bahasa.** Teks UI, pesan validasi, dan komentar kode dalam Bahasa Indonesia. Pengecualian yang sudah ada: nama menu Items, Calendar, Settings, Dashboard, judul section Dashboard, dan placeholder pencarian berbahasa Inggris (lihat bagian 10).

## 9. Menambah halaman baru

1. **Route** di `routes/web.php` dengan nama dan middleware/gate yang sesuai.
2. **Controller** mengembalikan `Inertia::render('Folder/Nama', [...props])`. Ini sisi backend; koordinasikan kontrak props dengan agen backend.
3. **Tipe**: tambahkan bentuk data ke `types/models.ts` bila dipakai lebih dari satu page; selain itu cukup `type Props` di page.
4. **Page** `resources/js/Pages/Folder/Nama.tsx`: `export default function Nama(props: Props)`, `<Head title="..." />`, `h1.text-display`, susun dari komponen di bagian 6. Layout terpasang otomatis menurut prefix (bagian 3).
5. **Menu**: tambahkan entri ke `NAV` di `AppLayout` (atau `MASTER_LINKS` di `MasterLayout`, `TABS` di `SettingsLayout`) dengan ikon lucide dan pola `match` route.
6. **Periksa**: `npm run typecheck`, `npm run build`, lalu cek tampilan di desktop dan lebar <768px.

## 10. Utang teknis yang terlihat di kode

- `Pages/Dashboard.tsx` memakai tanda kutip ganda, berbeda dari file lain, dan menyimpan blok JSX tombol "Add Item" yang dikomentari.
- Bahasa campuran di UI (bagian 8); belum dikonfirmasi apakah disengaja.
- `Components/Calendar.tsx`: navigasi keyboard antar tanggal berhenti di tepi bulan (komentar `shortcut:`).
- `routeIfExists` di `AppLayout` dan cabang `aria-disabled` di `SettingsLayout` ditujukan untuk rute milestone mendatang; saat ini semua rute menu sudah terdaftar.
- `Manual/Show` mendefinisikan `ROLE_LABEL` sendiri, padahal label role tersedia di `enums.user_role`.
- `MasterForm` dipakai juga di luar master data (item, pembayaran, user); namanya kurang mencerminkan peran.
- Rute master data sengaja tanpa gate: semua role boleh CRUD Kategori, Vendor, Departemen (keputusan M10 P1).
- Font dimuat dari CDN eksternal (`fonts.bunny.net`); fallback `Inter` pada `--font-sans`.
- Tidak ada skrip lint/format maupun tes frontend di `package.json`; `axios` dan `concurrently` terpasang tetapi tidak dipakai di `resources/js`.
