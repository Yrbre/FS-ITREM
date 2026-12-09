# M10 — Edit Profil & Menu Master Data

> Status: **DRAFT — keputusan user sudah masuk (P1–P4)**, siap dijalankan.
> Dokumen terkait: `plan/m1-fondasi.md` (login, Gate), `plan/m2-master-data.md` (CRUD master), `plan/Design/design.md` §3 (sidebar) & §4.1 (topbar).

## 1. Kondisi sekarang

| Fitur | Sekarang |
|---|---|
| Edit profil sendiri | **Belum ada.** Nama, email, password hanya bisa diubah Admin di *Settings → User*. |
| CRUD Kategori, Vendor, Departemen | **Hanya Admin**, berada di tab *Settings* (`/settings/categories`, `/settings/vendors`, `/settings/departments`, semua `can:admin`). |
| Gate yang ada | `admin` (Admin) · `manage-items` (Admin + Staff) |

## 2. Keputusan user

| # | Keputusan |
|---|---|
| P1 | **Manager bisa CRUD master data seperti Admin.** Staff juga CRUD → master data = **semua role yang login** (Admin, Staff, Manager). |
| P2 | **Menu baru "Master Data" dengan dropdown** berisi Kategori, Vendor, Departemen (keluar dari Settings). |
| P3 | Profil yang bisa diubah sendiri: **nama, email, HP, departemen, password**. |
| P4 | Ganti password **me-logout perangkat lain**. |

## 3. Fitur A — Edit Profil (semua user yang login)

| Field | Aturan |
|---|---|
| Nama | wajib, maks 100 |
| Email | wajib, format email, unik termasuk user terhapus (pakai `UniqueWithTrashed` yang ada) |
| No. HP | opsional |
| Departemen | opsional, hanya departemen tidak terhapus (nilai lama boleh dipertahankan, ditandai "(dihapus)") |
| Password | form terpisah: **password lama wajib benar** (`current_password`), password baru min 8 + konfirmasi; setelah berhasil `Auth::logoutOtherDevices()` (P4), sesi saat ini tetap login |

**Tidak bisa diubah sendiri:** role (tetap lewat Admin di *Settings → User*).

Tampilan:
- Klik avatar/nama di topbar → dropdown kecil: **Profil saya** · **Keluar**.
- Halaman `Profile/Edit`: kartu **Data profil** (role tampil read-only) + kartu **Ganti password**.

## 4. Fitur B — Menu "Master Data" (semua role)

### Hak akses
| Menu | Admin | Staff | Manager |
|---|---|---|---|
| **Master Data** → Kategori, Vendor, Departemen | CRUD | CRUD | CRUD |
| **Settings** → Umum (jam kirim, WhatsApp, email), User | ✔ | ✘ | ✘ |

### Route (dipindah dari `/settings/*`)
| Lama | Baru |
|---|---|
| `settings.categories.*` → `/settings/categories` | **`master.categories.*` → `/master/categories`** |
| `settings.vendors.*` → `/settings/vendors` | **`master.vendors.*` → `/master/vendors`** |
| `settings.departments.*` → `/settings/departments` | **`master.departments.*` → `/master/departments`** |

- Middleware: `auth` saja (semua role). Controller, service, repository, validasi, soft delete **tidak berubah** — hanya prefix, nama route, dan middleware.
- `settings.general.*` & `settings.users.*` tetap `/settings/...` dan `can:admin`.
- Page Inertia ikut dipindah: `Settings/Categories|Vendors|Departments/*` → **`Master/Categories|Vendors|Departments/*`**.

### Sidebar dengan dropdown
- Item baru **Master Data** (ikon `database` / `layers`) di antara *Calendar* dan *Settings*, tampil untuk **semua role**.
- **Sidebar terbuka:** klik → submenu turun ke bawah (accordion) berisi **Kategori · Vendor · Departemen**; terbuka otomatis bila halaman aktif ada di `master.*`; `aria-expanded` & navigasi keyboard.
- **Sidebar tertutup (rail ikon):** klik/hover → **flyout** di samping kanan ikon berisi 3 submenu; tutup dengan Esc / klik di luar.
- **Mobile (<768px, bottom nav):** ikon Master Data membuka menu kecil (sheet/popover) berisi 3 submenu.
- Item **Settings** hanya tampil untuk Admin; tab di dalamnya tinggal **Umum** dan **User**.
- Halaman Master memakai layout sederhana (judul + konten) — **tanpa** tab Settings.

## 5. Kontrak

| Route | Method & URL | Page / hasil | Props / field |
|---|---|---|---|
| `profile.edit` | GET `/profile` | `Profile/Edit` | `user {name, email, phone, department_id, role}`, `departments [{id, name, deleted}]` |
| `profile.update` | PUT `/profile` | redirect back + flash | `name, email, phone, department_id` |
| `profile.password` | PUT `/profile/password` | redirect back + flash | `current_password, password, password_confirmation` |
| `master.{categories,vendors,departments}.*` | `/master/{...}` (index, create, store, edit, update, destroy) | `Master/{Categories,Vendors,Departments}/{Index,Form}` | **sama persis** dengan kontrak `settings.*` lama (`rows`, `filters`, `row`, field form) |

Backend mengikuti Service–Repository (`ProfileController` → `UserService::updateProfile/updatePassword` → `UserRepository`) dan pola try/catch + log yang sudah ada di semua controller.

## 6. Tes (backend)
- **Profil:** update data sendiri berhasil; email bentrok ditolak; field `role` di request diabaikan; password lama salah ditolak, benar → berhasil, bisa login dengan password baru, sesi lain ter-logout; tamu → redirect login.
- **Master:** Admin, Staff, Manager masing-masing bisa CRUD kategori/vendor/departemen lewat `/master/*`; route lama `/settings/categories` dll. → 404.
- **Settings:** Staff & Manager ke `settings.general.*` & `settings.users.*` tetap 403.
- Tes lama disesuaikan ke nama route baru; seluruh suite lulus.

## 7. Pembagian tugas
| Agen | Tugas |
|---|---|
| backend | Route `profile.*` + `ProfileController` + `UserService` profil/password; pindah route master ke `master.*` (`auth`); tes §6 |
| frontend | Dropdown avatar di topbar + `Profile/Edit`; item sidebar **Master Data** dengan dropdown (terbuka/tertutup/mobile); pindah page ke `Master/*`; Settings hanya Admin dengan tab Umum & User |

Backend & frontend jalan paralel memakai kontrak §5.

## 8. Selesai bila
- Tes, typecheck, build lulus.
- Login sebagai **Staff** dan **Manager**: bisa ubah profil & password; menu **Master Data** muncul dengan dropdown dan bisa tambah/ubah/hapus kategori, vendor, departemen; menu **Settings** tidak terlihat.
- Login sebagai **Admin**: semua di atas + Settings (Umum, User).
- Sidebar: dropdown Master Data bekerja saat sidebar terbuka, tertutup (flyout), dan di mobile.
