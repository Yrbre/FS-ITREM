# M16 — Tampilan Index: Filter Items, Sorting ala Data Table, Tabel Compact

> Status: **SELESAI** (2 Des 2026). 167/167 tes, typecheck & build sukses. Keputusan §7 memakai default.
> Dokumen terkait: `plan/m3-item-jadwal.md` (Items), `plan/m5-pembayaran.md`, `plan/m10-profil-master-data.md`, `plan/m12-export-excel.md` (export ikut filter), `plan/Design/design.md`.

## 1. Tujuan

1. **Items**: filter cukup **Expired dari** dan **Expired sampai** (dropdown Kategori, Vendor, PIC, Departemen, Status dihapus dari layar).
2. **Semua tabel index**: kolom bisa di-**sort seperti data table** — klik judul kolom untuk urut naik/turun, ada tanda ▲/▼.
3. Tabel **lebih compact**: baris lebih rapat, teks lebih kecil, aksi lebih ringkas.
4. **1 kolom = 1 data**: tidak ada lagi dua data bertumpuk dalam satu sel (mis. nama + vendor, item + kategori, expired lama → baru).

## 2. Halaman yang terkena

| Halaman | URL | Filter (tetap kecuali Items) |
|---|---|---|
| Items | `/items` | **Cari** + **Expired dari / sampai** (lainnya dihapus) |
| Pembayaran | `/payments` | Tahun, Bulan, Kategori, Vendor, Cari (tetap) |
| Log Reminder | `/reminders` | Filter yang ada (tetap) |
| Master Kategori / Vendor / Departemen | `/master/*` | Cari (tetap) |
| Settings → User | `/settings/users` | Cari (tetap) |

## 3. Kolom tabel baru (1 kolom = 1 data)

Kolom bertanda **↕** bisa di-sort. Nilai `sort` dikirim ke server.

### Items
| Kolom | Isi | `sort` |
|---|---|---|
| Nama Item ↕ | `name` | `name` |
| Vendor ↕ | nama vendor | `vendor` |
| Kategori ↕ | badge kategori | `category` |
| Status ↕ | badge status | `status` |
| Tanggal Expired ↕ | `dd MMM yyyy` (warna merah/kuning tetap) | `expiry_date` |
| Sisa Hari ↕ | mis. `12`, `-3` (negatif = lewat) | `expiry_date` (sama) |
| PIC ↕ | nama PIC (avatar kecil boleh) | `pic` |
| Aksi | ikon/tombol "Lihat" kecil | – |

Default: `expiry_date` naik (terdekat dulu), sama seperti sekarang.

### Pembayaran
| Kolom | `sort` |
|---|---|
| Periode ↕ | `period` (tahun lalu bulan) |
| No. Invoice ↕ | `invoice_no` |
| Item ↕ | `item` |
| Kategori ↕ | `category` |
| Tgl Bayar ↕ | `paid_at` |
| Expired Lama ↕ | `previous_expiry_date` |
| Expired Baru ↕ | `new_expiry_date` |
| Diinput Oleh ↕ | `creator` |
| Bukti ↕ (jumlah file) | `attachments_count` |
| Aksi (Admin) | – |

Default: `period` turun (terbaru dulu), sama seperti sekarang.

### Log Reminder
| Kolom | `sort` |
|---|---|
| Item ↕ | `item` |
| Tipe ↕ | `type` |
| Jadwal Kirim ↕ | `scheduled_for` |
| Status ↕ | `status` |
| Percobaan ↕ | `attempts` |
| Error | – (teks panjang, dipotong + tooltip) |
| Terkirim ↕ | `sent_at` |
| Aksi (Admin) | – |

Default: urutan saat ini (dipertahankan).

### Master Data & User
| Halaman | Kolom (`sort`) |
|---|---|
| Kategori | Kategori ↕ `name` · Kode ↕ `code` · Deskripsi · Jumlah Item ↕ `items_count` · Aksi |
| Vendor | Vendor ↕ `name` · Catatan (sebelumnya bertumpuk di bawah nama) · Aksi |
| Departemen | Departemen ↕ `name` · Kode ↕ `code` · Aksi |
| User | Nama ↕ `name` · Email ↕ `email` (sebelumnya bertumpuk) · Role ↕ `role` · Departemen ↕ `department` · Telepon · Aksi |

Default: `name` naik.

## 4. Perilaku sorting (seperti data table)

- Judul kolom yang bisa di-sort berupa **tombol**; klik pertama → naik (▲), klik lagi → turun (▼). Kolom lain menampilkan ikon netral ↕ samar.
- Parameter URL: `sort=<key>` (naik) atau `sort=-<key>` (turun), contoh `/items?sort=-expiry_date&expiry_from=2026-12-01`.
- Sort **di server** (data dipaginasi 20 per halaman, jadi urutan berlaku untuk seluruh data, bukan hanya halaman yang tampil). Ganti sort → kembali ke halaman 1; filter & pencarian tetap.
- `sort` di luar daftar yang diizinkan diabaikan → pakai default (aman dari SQL injection; pola `ItemRepository::SORTS` yang sudah ada).
- Urutan kedua selalu `id` agar stabil antar halaman.
- **Export Excel** Items & Pembayaran ikut urutan yang sedang dipakai (selain filter).
- Aksesibilitas: `<th aria-sort="ascending|descending|none">`, tombol bisa difokus dan dipakai dengan keyboard.
- **Mobile** (kartu, bukan tabel): satu dropdown **"Urutkan"** berisi pilihan yang sama (mis. "Expired terdekat", "Expired terjauh", "Nama A–Z").

## 5. Compact

| Bagian | Sekarang | Baru |
|---|---|---|
| Padding sel | `px-3 py-3.5` | `px-3 py-2` |
| Teks data | `text-body` / `text-h3` (judul item) | `text-caption` (14px); nama item `text-caption font-medium` |
| Judul kolom | `text-caption` abu | `text-badge` (12px) tebal sedang, tidak dipecah baris, rata kiri |
| Badge, avatar | ukuran normal | badge tetap, avatar `size-6` |
| Tombol aksi | "View ›" tinggi 44px | tombol ikon 32px (`aria-label` tetap) |
| Teks panjang | membungkus ke bawah | satu baris, **dipotong (…)** + `title` untuk teks lengkap |
| Lebar tabel | – | di layar sempit tabel bisa di-scroll ke samping (`overflow-x-auto`), bukan bertumpuk |

Kartu di mobile tetap seperti sekarang (hanya jarak sedikit dirapatkan).

## 6. Pembagian kerja

### Backend
- Satu helper kecil bersama (mis. trait/method di repository) yang menerjemahkan `sort` → `orderBy` dari **daftar putih** per modul (§3). Kolom relasi di-sort lewat subquery (`orderBy(Vendor::select('name')->whereColumn(...))`) atau join, tanpa N+1.
- `ItemRepository`, `PaymentRepository`, `ReminderLogRepository`, `MasterRepository` (kategori/vendor/departemen), `UserRepository`: terima `sort`; paginator `withQueryString()` agar `sort` & filter ikut di link halaman.
- Controller index meneruskan `sort` (Items sudah), dan mengirim `filters.sort` ke props.
- Items: parameter filter lama (`category_id`, `status`, dll.) **tetap diterima backend** (tidak dipakai UI; tidak merusak link lama atau export). Export Items & Pembayaran memakai sort yang sama.
- Tes: tiap modul — sort naik/turun benar (termasuk kolom relasi), `sort` tak dikenal → default, paginasi membawa `sort`, export mengikuti sort.

### Frontend
- Komponen bersama **`SortableTh`** (judul kolom + ikon ▲/▼/↕ + `aria-sort`) dan helper URL sort; dipakai di Items, Pembayaran, Log Reminder, dan `MasterIndex` (tambah `sort?: string` pada `Column`).
- Items: hapus dropdown Kategori/Vendor/PIC/Departemen/Status; sisakan **Cari** + **Expired dari / sampai** + Reset; tombol "Filter" di mobile ikut disederhanakan.
- Pecah sel bertumpuk sesuai §3; terapkan ukuran compact §5; dropdown "Urutkan" di mobile.
- Manual: perbarui bab Items (filter & urutkan), Pembayaran, Log Reminder, Master Data, Settings User (teks). Screenshot tidak diambil ulang kecuali diminta.

### Kontrak (tidak berubah selain `sort`)
| Route | Query baru | Props |
|---|---|---|
| `items.index`, `items.export` | `sort` = `name, vendor, category, status, expiry_date, pic` (± `-`) | `filters.sort` |
| `payments.index`, `payments.export` | `sort` = `period, invoice_no, item, category, paid_at, previous_expiry_date, new_expiry_date, creator, attachments_count` | `filters.sort` |
| `reminders.index` | `sort` = `item, type, scheduled_for, status, attempts, sent_at` | `filters.sort` |
| `master.categories.index` | `sort` = `name, code, items_count` | `filters.sort` |
| `master.vendors.index` / `master.departments.index` | `sort` = `name` (+ `code` departemen) | `filters.sort` |
| `settings.users.index` | `sort` = `name, email, role, department` | `filters.sort` |

## 7. Keputusan (default bila tidak dijawab)

| # | Pertanyaan | Default |
|---|---|---|
| T1 | Kotak **Cari** di Items tetap ada? | **Ya** — dipakai juga oleh pencarian di topbar |
| T2 | Pilihan "tampilkan 10/25/50 baris" seperti data table? | **Tidak** (tetap 20 per halaman) |
| T3 | Klik ketiga pada judul kolom mengembalikan urutan default? | **Tidak** — cukup naik ↔ turun |
| T4 | Kolom "Sisa Hari" di Items | **Ditambah** (dari tanggal expired, tanpa kolom DB baru) |
| T5 | Mobile memakai dropdown "Urutkan" | **Ya** |

## 8. Selesai bila

- Tes, typecheck, build lulus.
- Items hanya menampilkan Cari + Expired dari/sampai; semua tabel index bisa di-sort per kolom (▲/▼) dan urutan bertahan saat pindah halaman; export mengikuti sort.
- Tidak ada sel berisi dua data; tabel lebih rapat dan tetap terbaca (kontras & fokus keyboard tetap).
- Manual teks diperbarui.
