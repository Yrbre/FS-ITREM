# M5 — Bayar & Perpanjang, Riwayat Pembayaran
> **Revisi 27 Nov 2026 (keputusan user):** tidak ada **biaya item** (`items.cost`) maupun **jumlah bayar** (`payments.amount`) — ITREM tidak menyimpan nominal uang; **lokasi dihapus** (tabel `locations`, `items.location_id`); **vendor cukup nama & catatan**. Stop reminder tetap bisa **diaktifkan kembali**. Bagian dokumen ini yang masih menyebut biaya/jumlah/lokasi/kontak vendor dianggap tidak berlaku.

> Bergantung pada: M3 (M4 untuk memastikan job lama ter-cancel). Fitur PRD: §5.4, F6.1–F6.4.

## 1. Backend

> **Struktur kode** (Service–Repository, `m0-ringkasan.md` §3.3): `PaymentController` → `PaymentService` → `PaymentRepository` (+ `ItemRepository`, `ReminderScheduleRepository`). Validasi bisnis (item stopped, periode duplikat dengan link ke pembayaran lama, expired baru > lama) di `PaymentService`; filter, total & `years` di `PaymentRepository`.

### 1.1 Bayar & Perpanjang (`PaymentService::pay`)
Satu transaksi DB:
1. Validasi (lihat 1.2).
2. Insert `payments` dengan `previous_expiry_date` = expiry item saat ini, `created_by` = user login.
3. Update `items.expiry_date` = `new_expiry_date`; bila status `in_progress`/`overdue`/`due_soon` → `ItemService::refreshStatus()` dari awal (status `in_progress` dilepas).
4. Sync `reminder_schedules` dari input (boleh diubah user).
5. Log `queued` siklus lama tidak perlu disentuh — job akan `cancelled` sendiri karena `expiry_date != cycle_expiry_date` (sudah diuji di M4).

Item **stopped** tidak bisa dibayar (harus diaktifkan kembali dulu).

### 1.2 Validasi `PaymentRequest`
- `period_month` 1–12, `period_year` 2000–2100 wajib.
- **Unique (item, tahun, bulan)** → pesan: "Periode {Bulan Tahun} sudah dibayar (Invoice {invoice_no})" + link ke pembayaran itu.
- `invoice_no` wajib maks 100; `paid_at` wajib date; `amount` integer ≥ 0 wajib.
- `new_expiry_date` wajib, **> expiry_date item saat ini**.
- `notes` opsional (catatan bebas, mis. no. PO).
- `schedules[]` sama dengan aturan M3.

### 1.3 Edit / hapus pembayaran (F6.3) — admin saja
- Edit field pembayaran **tanpa** mengubah `items.expiry_date` (sesuai PRD: koreksi expired manual lewat edit item).
- Hapus = **soft delete** (ERD §6) dengan konfirmasi. Expired item tidak dikembalikan.
- Input periode yang pernah dihapus → baris terhapus di-restore & diisi data baru (unique `item_id, period_year, period_month`).

### 1.4 Halaman Pembayaran (F6.4)
Daftar lintas item: filter `month`, `year`, `category_id`, `vendor_id`, cari `q` (nomor invoice / nama item). Urut periode desc. Paginate 20. Footer: total `amount` hasil filter.

### 1.5 Data untuk tempat lain
- `Item::lastPayment()` (relasi `latestOfMany` urut tahun, bulan) → dipakai detail item & pesan WA ("Bayar terakhir").
- Detail item (M3) kini mengisi prop `payments`.

### 1.6 Tes
- Bayar sukses: payment tersimpan, expiry bergeser, status kembali active/due_soon, jadwal ter-sync.
- Periode sama ditolak; expiry baru ≤ lama ditolak; item stopped ditolak.
- Contoh PRD §7.3: overdue 1–3 Des → bayar 3 Des → `reminders:check --date=2026-12-04` tidak membuat log.
- Edit/hapus: hanya admin; hapus = soft delete (`assertSoftDeleted`) & tidak mengubah expiry; pembayaran terhapus tidak dihitung di total/rekap.
- Bayar ulang periode yang pernah dihapus → berhasil (restore), bukan error unique.
- Filter halaman pembayaran per bulan/tahun & total.

## 2. Frontend
- Tombol **Bayar & Perpanjang** di detail item & daftar item → `Pages/Payments/Create.tsx` (halaman penuh, bukan modal, karena form panjang; `useForm`).
- Form: periode (select bulan Indonesia + input tahun; **default = bulan & tahun expiry saat ini**), nomor invoice, tanggal bayar (default hari ini), jumlah (default biaya item, format Rp), **tanggal expired baru**, catatan, **`ScheduleInput` yang sama dengan M3** dengan preview berdasarkan expiry baru. Ringkasan di atas: item, expired saat ini, pembayaran terakhir.
- Error periode duplikat menampilkan link ke pembayaran yang sudah ada.
- `Pages/Payments/Index.tsx`: filter reaktif (`router.get` + `preserveState`), tabel (Periode, No. Invoice, Item + kategori badge, Tgl bayar, Jumlah tabular-nums, Expired lama → baru, Diinput oleh) + filter + total. Admin: aksi edit/hapus.
- `Pages/Payments/Edit.tsx`: field pembayaran saja (tanpa expiry & jadwal) + catatan "Mengubah pembayaran tidak mengubah tanggal expired item".
- Detail item: kartu riwayat pembayaran (tabel seperti PRD §5.4).
- Sidebar: menu **Pembayaran**.

## 3. Kontrak

| Route name | Method & URL | Page Inertia | Props |
|---|---|---|---|
| `payments.create` | GET `/items/{item}/pay` | `Payments/Create` | `item` (+ `schedules: int[]`), `last_payment`, `defaults: { period_month, period_year, paid_at, amount }`, `overdue_interval` |
| `payments.store` | POST `/items/{item}/pay` | redirect `items.show` + flash | – |
| `payments.index` | GET `/payments` | `Payments/Index` | `payments` (paginator, tiap baris + `item{id,name,category{name,style}}`, `creator{name}`), `filters`, `total` (int), `options: { categories, vendors, years }` |
| `payments.edit` | GET `/payments/{payment}/edit` | `Payments/Edit` | `payment` (+ `item{id,name}`) |
| `payments.update` | PUT `/payments/{payment}` | redirect `payments.index` + flash | – |
| `payments.destroy` | DELETE `/payments/{payment}` | redirect back + flash | – |

Field form bayar: `period_month`, `period_year`, `invoice_no`, `paid_at`, `amount`, `new_expiry_date`, `notes`, `schedules[]`.
Field form edit: sama tanpa `new_expiry_date` & `schedules[]`.

## 4. Kriteria Selesai
- Tes lulus, typecheck & build sukses.
- Skenario PRD §7.3 berhasil di browser, riwayat pembayaran muncul di detail item & halaman Pembayaran.

## 5. Pembagian Tugas
| Agen | Tugas | Paralel? |
|---|---|---|
| backend | §1 | ya |
| frontend | §2 | ya |
