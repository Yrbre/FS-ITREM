# M2 — Master Data: Kategori, Vendor, Departemen, Lokasi, User
> **Revisi 27 Nov 2026 (keputusan user):** tidak ada **biaya item** (`items.cost`) maupun **jumlah bayar** (`payments.amount`) — ITREM tidak menyimpan nominal uang; **lokasi dihapus** (tabel `locations`, `items.location_id`); **vendor cukup nama & catatan**. Stop reminder tetap bisa **diaktifkan kembali**. Bagian dokumen ini yang masih menyebut biaya/jumlah/lokasi/kontak vendor dianggap tidak berlaku.

> Bergantung pada: M1. Fitur PRD: F1, F10 (CRUD user oleh Admin).
> Semua halaman master ada di bawah menu **Settings** (tab: Umum · Kategori · Vendor · Departemen · Lokasi · User). Tab "Umum" (jam kirim, grup WA) dibuat di M4.

## 1. Backend

> **Struktur kode** (Service–Repository, `m0-ringkasan.md` §3.3): per master: `{Nama}Controller` → `{Nama}Service` → `{Nama}Repository` (Category, Vendor, Department, Location, User). Aturan "admin tidak bisa menghapus / menurunkan role dirinya sendiri" ada di **service**; `items_count` & pencarian `q` ada di **repository**.

### 1.1 Pola yang sama untuk 4 master (Kategori, Vendor, Departemen, Lokasi)
- Resource controller tanpa `show` (index, create, store, edit, update, destroy).
- FormRequest per master. Akses: **admin** saja (Gate `admin`).
- Index: pencarian `q` (nama/kode), paginate 20, urut nama.

### 1.2 Aturan khusus
| Master | Aturan |
|---|---|
| Kategori | `code` unique, huruf besar, maks 30. Hapus = soft delete, **boleh walau dipakai item** (F1.2): hilang dari pilihan item baru, item lama tetap menampilkannya. Konfirmasi hapus menyebut jumlah item yang memakai. Index menampilkan `items_count` (F1.3). |
| Vendor | Soft delete. Boleh dihapus walau dipakai (FK set null terjadi hanya saat force delete; soft delete tidak memutus). |
| Departemen | `code` unique. Hapus → `department_id` di items/users jadi null (FK set null). |
| Lokasi | Sama seperti departemen. |

### 1.3 User (F10)
- CRUD user: `name`, `email` (unique), `role`, `department_id`, `phone`, `password` (wajib saat create, opsional saat edit = reset password oleh Admin, sesuai K1).
- Admin tidak bisa menghapus / menurunkan role dirinya sendiri.
- **Tidak ada status aktif/nonaktif** di master mana pun — hapus (soft delete) = tidak aktif.
- Hapus user = **soft delete** (ERD §6): tidak bisa login & tidak muncul di pilihan PIC, nama tetap tampil di item/pembayaran lama. Admin tidak bisa menghapus dirinya sendiri.
- Semua master di M2 memakai **soft delete**. Validasi `unique` (`code`, `email`) ikut menghitung data terhapus → pesan "sudah dipakai oleh data yang dihapus".

### 1.4 Tes
Per master: admin bisa CRUD, staff/manager mendapat 403, validasi unique. Kategori dipakai item bisa dihapus & item lama tetap menampilkan kategorinya. Admin tidak bisa menghapus diri sendiri. Hapus = baris masih ada dengan `deleted_at` terisi (`assertSoftDeleted`).

## 2. Frontend
- `Layouts/SettingsLayout.tsx`: navigasi tab (di dalam `AppLayout`).
- Untuk tiap master: `Index.tsx` (tabel ringkas design.md §4.7 + search reaktif `router.get(..., { preserveState: true, replace: true })` dengan debounce 300ms + tombol primary "+ Tambah") dan `Form.tsx` (dipakai create & edit, `useForm`).
- Kategori: `Badge` ikon & warna dari `row.style`, kolom jumlah item (tanpa toggle aktif).
- Konfirmasi hapus memakai `ConfirmDialog`.
- Error validasi dari `form.errors` di bawah field (`text-caption danger-fg`).

## 3. Kontrak

Prefix URL `/settings`, prefix nama `settings.`. `{m}` = `categories` | `vendors` | `departments` | `locations` | `users`. Page `{M}` = `Categories` | `Vendors` | `Departments` | `Locations` | `Users`.

| Route name | Method & URL | Page Inertia | Props |
|---|---|---|---|
| `settings.{m}.index` | GET `/settings/{m}` | `Settings/{M}/Index` | `rows` (paginator), `filters: { q }` |
| `settings.{m}.create` | GET `/settings/{m}/create` | `Settings/{M}/Form` | `row: null` + opsi select |
| `settings.{m}.store` | POST `/settings/{m}` | redirect index + flash `success` | – |
| `settings.{m}.edit` | GET `/settings/{m}/{id}/edit` | `Settings/{M}/Form` | `row` + opsi select |
| `settings.{m}.update` | PUT `/settings/{m}/{id}` | redirect index + flash | – |
| `settings.{m}.destroy` | DELETE `/settings/{m}/{id}` | redirect index + flash `success`/`error` (soft delete) | – |

Field form:
| Master | Field |
|---|---|
| categories | `name`, `code`, `description` |
| vendors | `name`, `contact_name`, `phone`, `email`, `notes` |
| departments | `name`, `code` |
| locations | `name`, `address` |
| users | `name`, `email`, `role`, `department_id`, `phone`, `password`, `password_confirmation` |

Opsi select untuk form user: `departments: [{ id, name }]` (role diambil dari shared prop `enums.user_role`).
Kolom tambahan di `rows.data` kategori: `items_count`, `style`. Props user **tidak** memuat `password`.

## 4. Kriteria Selesai
- `php artisan test` lulus, `npm run typecheck` & `npm run build` sukses.
- Login admin: semua tab master bisa tambah/edit/hapus. Login staff: menu Settings tidak terlihat dan URL-nya 403.

## 5. Pembagian Tugas
| Agen | Tugas | Paralel? |
|---|---|---|
| backend | §1 | ya |
| frontend | §2 | ya |
