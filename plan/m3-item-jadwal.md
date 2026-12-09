# M3 — Item & Jadwal Reminder
> **Revisi 27 Nov 2026 (keputusan user):** tidak ada **biaya item** (`items.cost`) maupun **jumlah bayar** (`payments.amount`) — ITREM tidak menyimpan nominal uang; **lokasi dihapus** (tabel `locations`, `items.location_id`); **vendor cukup nama & catatan**. Stop reminder tetap bisa **diaktifkan kembali**. Bagian dokumen ini yang masih menyebut biaya/jumlah/lokasi/kontak vendor dianggap tidak berlaku.

> Bergantung pada: M2. Fitur PRD: F2, §5.2, §5.3, §5.5. Keputusan terkait: K3, K6.

## 1. Backend

> **Struktur kode** (Service–Repository, `m0-ringkasan.md` §3.3): `ItemController` → `ItemService` → `ItemRepository` + `ReminderScheduleRepository`. Semua aturan §1.1–1.3 (status, sync jadwal dalam transaksi, validasi aksi) di `ItemService`; filter & eager load §1.4 di `ItemRepository::paginate(array $filters)`; data detail §1.5 dirakit `ItemService::detail(Item $item)`.

### 1.1 Aturan status (satu tempat: `ItemService::refreshStatus(Item $item)`)
```
jika status = stopped      → tetap stopped
jika status = in_progress  → tetap in_progress (K3)
today >= expiry_date       → overdue
today >= expiry_date − max(days_before) → due_soon
selain itu                 → active
```
Dipanggil saat item/jadwal disimpan, saat Aktifkan kembali, dan oleh `reminders:check` (M4). Tanggal dihitung di `Asia/Jakarta`.

### 1.2 CRUD Item (F2.1, F2.2)
- `ItemRequest`: `name` wajib maks 150; `category_id` wajib & kategori **tidak terhapus** (kecuali kategori item lama saat edit); `vendor_id`/`department_id`/`location_id` nullable exist; `pic_id` wajib, user tidak terhapus; `expiry_date` wajib; `start_date` ≤ `expiry_date`; `cost` integer ≥ 0 nullable; `schedules` array **min 1**, tiap nilai integer 0–365, **distinct**.
- Simpan item + jadwal dalam satu transaksi; jadwal di-sync: yang hilang di-**soft delete**, yang baru ditambah — bila nilai H-n itu pernah dihapus, baris lama di-**restore** (unique `item_id, days_before`, ERD §6).
- Input biaya dikirim sebagai angka bulat Rupiah (frontend yang menghapus titik ribuan).
- Hapus item = soft delete (admin & staff); jadwal & pembayaran tidak ikut dihapus, job yang masih antre akan `cancelled` saat diproses.

### 1.3 Aksi item (F2.3)
| Aksi | Efek | Validasi |
|---|---|---|
| Tandai In Progress | status `in_progress` | hanya dari active/due_soon/overdue |
| Batalkan In Progress | `ItemService::refreshStatus()` normal | – |
| Stop reminder | status `stopped`, isi `stopped_at`, `stopped_by`, `stop_reason` | `stop_reason` wajib, maks 255 |
| Aktifkan kembali | kosongkan kolom stop, `ItemService::refreshStatus()` | hanya dari stopped |
| Bayar & Perpanjang | → M5 | |

### 1.4 Daftar & filter (F2.4)
Query string: `q` (nama, vendor, PIC), `category_id`, `vendor_id`, `pic_id`, `department_id`, `location_id`, `status`, `expiry_from`, `expiry_to`, `sort` (`expiry_date` default asc). Paginate 20. Eager load agar tidak N+1.

### 1.5 Detail (F2.5)
Item + jadwal beserta **tanggal kirim** dan status tiap jadwal di siklus ini (`menunggu` / `terkirim` / `gagal` dari `reminder_logs` dengan `cycle_expiry_date = expiry_date`), riwayat pembayaran (M5, sementara koleksi kosong), log reminder (20 terakhir).

### 1.6 Otorisasi
`ItemPolicy`: lihat = semua role; create/update/delete/aksi = admin & staff.

### 1.7 Tes
- `ItemService::refreshStatus` untuk semua cabang (Unit, pakai `Carbon::setTestNow`).
- Validasi jadwal: kosong ditolak, duplikat ditolak, >365 ditolak.
- Sync jadwal: hapus H-7 lalu tambah H-7 lagi → baris lama di-restore (tidak error unique).
- Stop tanpa alasan ditolak; Aktifkan kembali menghitung ulang status.
- Manager tidak bisa create/edit (403).
- Filter `status` & rentang tanggal.

## 2. Frontend
- `Pages/Items/Index.tsx`: tabel design.md §4.7 (kolom: Item+vendor, Kategori badge, Status badge, PIC avatar, Due Date — merah bila lewat, kuning bila ≤ 7 hari, Aksi `View ›`) + panel filter **reaktif** (setiap perubahan select/tanggal/search memanggil `router.get(route('items.index'), filters, { preserveState: true, preserveScroll: true, replace: true })`, search di-debounce 300ms, tombol Reset). <768px jadi list kartu.
- `Pages/Items/Form.tsx` (create & edit, `useForm`):
  - Field sesuai kontrak; biaya dengan format ribuan `Rp` (state tampil diformat, nilai yang dikirim integer).
  - **`Components/ScheduleInput.tsx`** (dipakai ulang di M5): baris input H-n, tombol tambah/hapus baris, tombol preset **H-30, H-14, H-7, H-3, H-1** (tidak menambah duplikat), **preview tanggal kirim** live (format "Sen, 24 Nov 2026") begitu expiry diisi + baris otomatis "Overdue: {expiry}, lalu tiap {interval} hari". Error `schedules.N` tampil di baris yang tepat.
- `Pages/Items/Show.tsx`: header (nama, badge status, kategori, tombol aksi sesuai `item.can` & status), info item, kartu jadwal + status tiap jadwal, kartu riwayat pembayaran (kosong dulu), kartu log reminder. Aksi memakai `router.post/delete` dengan `preserveScroll` → halaman ter-update tanpa reload.
- `Modal`: Stop (textarea alasan wajib, `useForm`), `ConfirmDialog` untuk In Progress / Aktifkan kembali / Hapus.

## 3. Kontrak

| Route name | Method & URL | Page Inertia | Props |
|---|---|---|---|
| `items.index` | GET `/items` | `Items/Index` | `items` (paginator, tiap baris: `id, name, status, expiry_date, cost, category{id,name,style}, vendor{id,name}, pic{id,name}`), `filters` (query saat ini), `options` |
| `items.create` | GET `/items/create` | `Items/Form` | `item: null`, `options`, `overdue_interval` |
| `items.store` | POST `/items` | redirect `items.show` + flash | – |
| `items.show` | GET `/items/{item}` | `Items/Show` | `item` (+ relasi, `can: {update, delete}`), `schedules`, `payments`, `logs`, `last_payment` |
| `items.edit` | GET `/items/{item}/edit` | `Items/Form` | sama seperti create, `item` terisi (+ `schedules: int[]`) |
| `items.update` | PUT `/items/{item}` | redirect `items.show` + flash | – |
| `items.destroy` | DELETE `/items/{item}` | redirect `items.index` + flash | – |
| `items.in-progress` | POST `/items/{item}/in-progress` | redirect back | – |
| `items.cancel-progress` | DELETE `/items/{item}/in-progress` | redirect back | – |
| `items.stop` | POST `/items/{item}/stop` | redirect back | `stop_reason` |
| `items.reactivate` | POST `/items/{item}/reactivate` | redirect back | – |

`options` = `{ categories: [{id, name}] (tidak terhapus), vendors, departments, locations, pics: [{id, name}] (user tidak terhapus) }` — status diambil dari shared prop `enums.item_status`.

`schedules` = `[{ days_before, send_date: 'Y-m-d', state: 'menunggu'|'terkirim'|'gagal'|'dilewati' }]` diurutkan `days_before` desc.

Field form item: `name`, `category_id`, `vendor_id`, `department_id`, `location_id`, `pic_id`, `start_date`, `expiry_date` (Y-m-d), `cost` (integer), `notes`, `schedules[]` (integer).

## 4. Kriteria Selesai
- Tes lulus, typecheck & build sukses.
- Contoh PRD §7.1 bisa dilakukan di browser: SSL Wildcard, expired 1 Des 2026, H-30/H-7/H-1 → preview 1 Nov, 24 Nov, 30 Nov.
- Stop dengan alasan → badge Stopped; Aktifkan kembali → status dihitung ulang.

## 5. Pembagian Tugas
| Agen | Tugas | Paralel? |
|---|---|---|
| backend | §1 | ya |
| frontend | §2 | ya |
