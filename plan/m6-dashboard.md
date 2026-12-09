# M6 — Dashboard & Kalender
> **Revisi 27 Nov 2026 (keputusan user):** tidak ada **biaya item** (`items.cost`) maupun **jumlah bayar** (`payments.amount`) — ITREM tidak menyimpan nominal uang; **lokasi dihapus** (tabel `locations`, `items.location_id`); **vendor cukup nama & catatan**. Stop reminder tetap bisa **diaktifkan kembali**. Bagian dokumen ini yang masih menyebut biaya/jumlah/lokasi/kontak vendor dianggap tidak berlaku.

> Bergantung pada: M3–M5. Fitur PRD: F7. Referensi visual: `plan/index.html`, `plan/Design/Tampilan Dashbaord.jpg`. Keputusan terkait: K2, K7, K8.
> Halaman Kalender penuh (`/calendar`) memakai komponen kalender yang sama.

## 1. Backend

> **Struktur kode** (Service–Repository, `m0-ringkasan.md` §3.3): `DashboardController` & `CalendarController` tipis → `DashboardService` / `CalendarService`. Query agregat (KPI, board, item per tanggal) ditambahkan sebagai method di `ItemRepository` / `ReminderLogRepository`, bukan di controller.

### 1.1 `DashboardController` (satu query per blok, tanpa N+1)
| Blok | Isi |
|---|---|
| KPI | `total` = item tidak-stopped; `due30` = expiry antara hari ini s.d. +30 hari; `overdue` = expiry < hari ini & tidak-stopped; `costThisMonth` = SUM `cost` item tidak-stopped yang expiry di bulan berjalan (K7) |
| Upcoming | 8 item tidak-stopped urut expiry asc (termasuk overdue di atas) |
| Board (K2) | 4 kolom: Overdue · Due Soon · In Progress · Active — masing-masing maks 5 item + total count |
| Kalender | item tidak-stopped yang expiry di bulan `?month=Y-m` (default bulan ini) → dikelompokkan per tanggal + status terburuk (danger > warning > info) |
| Focus | 1 item paling mendesak (overdue terlama, lalu expiry terdekat): cost, days left, jumlah reminder `sent` di siklus ini |
| Antrean | shared prop `queue_stats` (sudah dari M4) |

### 1.2 `CalendarController`
Sama seperti blok kalender + daftar item per hari untuk bulan terpilih.

### 1.3 Tes
Angka KPI dengan data factory terkontrol (`Carbon::setTestNow`, `assertInertia`); stopped tidak dihitung; parameter `month` tidak valid → bulan ini; partial reload (`X-Inertia-Partial-Data: calendar`) hanya mengembalikan `calendar`.

## 2. Frontend
- `Pages/Dashboard.tsx` sesuai layout design.md §3: greeting + CTA **+ Add Item** (hanya `can.manage_items`), KPI × 4 (`Stat`, overdue merah bila > 0, cost Rp), tabel Upcoming (§4.7 **tanpa** kolom Progress & Priority), Board (§4.8, header kolom pill + counter, kartu: nama, kategori, tanggal, avatar PIC — tanpa tombol `+`), kalender (§4.9), Focus card (§4.10: stat Total Cost · Days Left · Reminders Sent, tombol View Details).
- `Components/Calendar.tsx` dipakai ulang di `Pages/Calendar.tsx` (versi besar dengan daftar item di bawah):
  - navigasi `‹ ›` memakai **partial reload** `router.get(url, { month }, { only: ['calendar', 'items_by_date'], preserveState: true, preserveScroll: true })` → hanya kalender yang berganti, bagian dashboard lain tidak dimuat ulang;
  - dot status per hari, klik tanggal → popover (state React) berisi item hari itu.
- Navigasi keyboard kalender (arrow keys) & `aria-label` tanggal (design.md §7).
- Responsif per breakpoint design.md §3. Progress bar Inertia sudah cukup sebagai indikator loading; skeleton tidak diperlukan.
- Dihapus dari desain (K2/§1 m0): filter Today/Daily/Weekly, "+ Add Event", progress bar tahapan, priority.

## 3. Kontrak

| Route name | Method & URL | Page Inertia | Props |
|---|---|---|---|
| `dashboard` | GET `/?month=Y-m` | `Dashboard` | `kpi: { total, due30, overdue, cost_this_month }`, `upcoming` (item[]), `board` (`{ overdue|due_soon|in_progress|active: { items: item[], count } }`), `calendar` (lihat bawah), `items_by_date`, `focus` (item\|null + `days_left`, `reminders_sent`) |
| `calendar` | GET `/calendar?month=Y-m` | `Calendar` | `calendar`, `items_by_date` |

`calendar` = `{ month: 'Y-m', prev: 'Y-m', next: 'Y-m', days: { 'Y-m-d': { count, worst: 'danger'|'warning'|'info'|'success' } } }`.
`items_by_date` = `{ 'Y-m-d': [{ id, name, status, category{name,style} }] }`.
Item ringkas di `upcoming`/`board`/`focus` = `{ id, name, status, expiry_date, cost, category{name,style}, vendor{name}, pic{name} }`.
Props kalender dibungkus closure (`fn () => ...`) di controller agar partial reload hanya menghitung kalender.

## 4. Kriteria Selesai
- Tes lulus, typecheck & build sukses.
- Dengan `DemoSeeder`, dashboard di 1440px tampak setara referensi (`plan/index.html`), di 768px & 375px tidak rusak.
- Review `web-design-guidelines` (aksesibilitas) tanpa temuan berat.

## 5. Pembagian Tugas
| Agen | Tugas | Paralel? |
|---|---|---|
| backend | §1 | ya |
| frontend | §2 | ya |
