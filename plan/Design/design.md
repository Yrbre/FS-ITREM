# ITREM — Design System & Dashboard Spec
> **Revisi 27 Nov 2026 (keputusan user):** tidak ada **biaya item** (`items.cost`) maupun **jumlah bayar** (`payments.amount`) — ITREM tidak menyimpan nominal uang; **lokasi dihapus** (tabel `locations`, `items.location_id`); **vendor cukup nama & catatan**. Stop reminder tetap bisa **diaktifkan kembali**. Bagian dokumen ini yang masih menyebut biaya/jumlah/lokasi/kontak vendor dianggap tidak berlaku.

> Referensi visual: `plan/Design/Tampilan Dashbaord.jpg`
> Stack: Laravel 12 + Inertia.js v2 + React 19 + TypeScript + Tailwind CSS v4 (via `@tailwindcss/vite`)
> Prototype interaktif: `plan/index.html`. Rencana pembangunan: `plan/m0-ringkasan.md` … `m7`. Bagian yang ditandai **(usulan Kn)** mengikuti usulan keputusan di `m0-ringkasan.md` §4 dan bisa berubah bila user memutuskan lain.

Dokumen ini menerjemahkan konsep visual referensi (soft neutral, monokrom, kartu membulat, aksen hitam) ke dalam konteks **ITREM — IT Renewal & Reminder Management**.

---

## 1. Prinsip Desain

| Prinsip | Penerapan |
|---|---|
| **Calm & neutral** | Latar abu-abu hangat yang lembut, tanpa warna mencolok. Warna hanya dipakai untuk *makna* (status, prioritas). |
| **Monokrom + satu aksen** | Aksi utama (primary button) selalu hitam solid. Tidak ada warna brand yang ramai. |
| **Soft surfaces** | Kartu berlapis dengan radius besar, border tipis, tanpa shadow berat. |
| **Data-first** | Angka besar di KPI, tabel ringkas, progress bar tipis. Informasi penting (overdue, H-7) terlihat dalam sekali lirik. |
| **Hierarki jelas** | Judul tebal-sedang, subjudul abu-abu kecil di bawahnya — pola konsisten di setiap section. |

---

## 2. Design Tokens

### 2.1 Warna

Palet mengikuti logo perusahaan (`plan/Design/baracoal_logo_color.png`, sampling piksel, 2 Des 2026): hitam `#232020`, hijau `#41B34A`, hijau tua `#035D30`, putih. Menggantikan tema monokrom awal (primary `#111111`).

Aturan:
- `primary` (hijau tua) untuk tombol utama & elemen aktif berlatar penuh; teks putih di atasnya 8,0:1.
- `accent` (hijau logo) **hanya dekoratif**: indikator menu aktif sidebar (garis kiri), focus ring, progress bar Inertia, garis aksen. **Jangan untuk teks** di latar terang (2,6:1).
- `muted` digelapkan dari `#857F7F` ke `#6F6969` agar ≥ 4,5:1 di surface/shell/canvas.
- Jangan menulis hex di komponen; pakai token.

```css
/* resources/css/app.css */
@import "tailwindcss";

@theme {
  /* Surface (netral dengan rona hijau tipis) */
  --color-canvas:      #E8ECE9;  /* latar luar halaman */
  --color-shell:       #F1F4F2;  /* container aplikasi utama */
  --color-surface:     #F7F9F8;  /* kartu / panel */
  --color-surface-2:   #FFFFFF;  /* sel aktif, kartu di dalam kartu */
  --color-line:        #DEE4E0;  /* border & divider */

  /* Teks */
  --color-ink:         #232020;  /* judul, angka KPI (hitam logo) */
  --color-ink-2:       #4A4545;  /* teks body */
  --color-muted:       #6F6969;  /* subjudul, label, placeholder */

  /* Aksen (warna logo) */
  --color-primary:       #035D30;  /* tombol utama, link aktif */
  --color-primary-fg:    #FFFFFF;
  --color-primary-hover: #024A26;  /* hover/pressed tombol utama */
  --color-accent:        #41B34A;  /* dekoratif saja: indikator, focus ring, progress */

  /* Status (bg / fg) */
  --color-info-bg:     #E3E8FB;  --color-info-fg:     #4B5FD1; /* In Progress */
  --color-success-bg:  #E1F3E3;  --color-success-fg:  #1E7B34; /* Completed / Active */
  --color-danger-bg:   #F8DEDE;  --color-danger-fg:   #C8463F; /* Overdue / Expired / High */
  --color-warning-bg:  #F8EBD3;  --color-warning-fg:  #B7791F; /* Due Soon / Medium */
  --color-neutral-bg:  #EAEEEB;  --color-neutral-fg:  #646060; /* Draft / Low */

  /* Font */
  --font-sans: "Outfit", "Inter", ui-sans-serif, system-ui, sans-serif;

  /* Ukuran font (1,2× dari versi awal) — pakai class text-display, text-kpi, dst. */
  --text-display: 34px;  --text-display--line-height: 43px;
  --text-kpi:     31px;  --text-kpi--line-height:     38px;
  --text-h2:      22px;  --text-h2--line-height:      29px;
  --text-h3:      17px;  --text-h3--line-height:      24px;
  --text-body:    16px;  --text-body--line-height:    24px;
  --text-caption: 14px;  --text-caption--line-height: 19px;
  --text-badge:   12px;  --text-badge--line-height:   17px;

  /* Radius */
  --radius-shell: 28px;
  --radius-card:  18px;
  --radius-ctrl:  12px;
}
```

### 2.2 Tipografi

Font: **Outfit** (geometric, mirip referensi). Fallback: Inter.

Ukuran font **diperbesar 1,2×** dari versi awal (permintaan user, 26 Nov 2026; sempat dicoba 2× dan 1,4×, terlalu besar).

| Token / class | Ukuran / Line-height | Weight | Pemakaian |
|---|---|---|---|
| `text-display` | 34px / 43px | 400 | "Welcome back, {nama}" |
| `text-kpi` | 31px / 38px | 400 | Angka KPI |
| `text-h2` | 22px / 29px | 500 | Judul section (Projects, Calendar) |
| `text-h3` | 17px / 24px | 500 | Nama item di tabel / kartu |
| `text-body` | 16px / 24px | 400 | Teks umum, isi input & tombol |
| `text-caption` | 14px / 19px | 400 | Subjudul, label, header tabel, pesan error (warna `muted`) |
| `text-badge` | 12px / 17px | 500 | Isi badge status |

- Semua teks **wajib** memakai 7 class di atas — jangan `text-xs`/`text-sm`/`text-lg`/`text-[10px]` bawaan Tailwind, agar ukuran bisa diubah di satu tempat (`@theme`).
- Hanya **font** yang diperbesar; spacing & radius tetap. Ukuran kontrol dinaikkan secukupnya agar teks muat (lihat §2.3).
- Angka memakai `tabular-nums` agar sejajar di tabel.

### 2.3 Spacing, Radius, Elevasi

- Grid dasar **4px**. Padding kartu `20–24px`, gap antar kartu `16–24px`.
- Radius: shell `28px`, kartu `18px`, tombol/input/badge `10–12px`, avatar `full`.
- Tinggi kontrol (menyesuaikan font 1,2×): tombol `h-11` (44px), input & search pill `h-12` (48px), tombol ikon `48×48`, avatar 44px, baris tabel ±68px, sidebar rail 76px (ikon 24px di kotak `48×48`).
- Elevasi: **tanpa shadow tebal**. Gunakan perbedaan warna surface + `border: 1px solid var(--color-line)`. Shadow halus hanya untuk dropdown/modal: `0 8px 24px rgb(0 0 0 / .06)`.

---

## 3. Layout

```
┌───────────────────────────────────────────────────────────────────┐
│ [☰][Logo] ITREM  [ 🔍 Search items, vendors, PIC... ] [User][🔔][⚙]│  Topbar
├────┬──────────────────────────────────────────────────────────────┤
│ ▣  │ Welcome back, {Nama} 👋                                      │
│ ▢  │ Ringkasan kewajiban IT hari ini.           [+ Add Item]      │
│ ▢  ├──────────────────────────────────────┬───────────────────────┤
│ ▢  │ KPI × 4                              │ Calendar   ‹ ›         │
│ ▢  ├──────────────────────────────────────┤  (bulan, grid 7 kolom) │
│ ▢  │ Upcoming Renewals (tabel)            ├───────────────────────┤
│    │                                      │ Focus card            │
│    ├──────────────────────────────────────┤  (item terdekat)      │
│ ⚙  │ Board per status (kanban)            │                       │
│    │                                      │                       │
└────┴──────────────────────────────────────┴───────────────────────┘
```

- **Shell full layar** (revisi 27 Nov 2026, permintaan user): aplikasi memenuhi seluruh viewport (`bg-shell min-h-dvh`), **tanpa** bingkai kartu luar, margin, atau sudut bulat. Sidebar menempel di tepi kiri, topbar selebar penuh. Kartu section di dalam halaman (`Card`) tetap dipakai. `bg-canvas` + `rounded-shell` kini hanya dipakai halaman login.
- **Sidebar (bisa dibuka & ditutup)**:
  - **Tertutup** (default, seperti referensi): rail ikon lebar `76px`, ikon 24px di kotak `48×48` `rounded-ctrl`, nama menu muncul sebagai tooltip (`title`).
  - **Terbuka**: lebar `±240px`, ikon + label menu (`text-body`).
  - Tombol toggle ikon (`panel-left-open` / `panel-left-close`) di topbar, kiri logo, dengan `aria-label` "Buka sidebar"/"Tutup sidebar" + `aria-expanded`.
  - Pilihan user disimpan di `localStorage` (`itrem.sidebar`) sehingga tetap sama saat pindah halaman / reload.
  - Transisi lebar `200ms ease-out`; tanpa animasi bila `prefers-reduced-motion`.
  - Item aktif = `bg-surface-2` + ikon `ink`. Settings menempel di bawah. `[☰]` di diagram = tombol toggle.
  - `<768px`: toggle disembunyikan, sidebar jadi bottom nav ikon saja (lihat Breakpoint).
- **Konten**: grid 12 kolom — kiri `col-span-8`, kanan `col-span-4`.
- **Breakpoint**:
  - `≥1280px` → 2 kolom seperti di atas.
  - `768–1279px` → panel kanan turun ke bawah, KPI 2×2.
  - `<768px` → sidebar jadi bottom nav / drawer, tabel jadi list kartu, kanban scroll horizontal.

---

## 4. Komponen

### 4.1 Topbar
- Logo + nama aplikasi **ITREM**.
- Search pill: `bg-surface rounded-ctrl h-12`, ikon kaca pembesar, placeholder `Search items, vendors, PIC...`. Shortcut `/` untuk fokus.
- Profil: avatar bulat 44px, nama (`h3`) + role (`caption`, mis. *IT Administrator*).
- Tombol ikon bulat-kotak `48×48` `bg-surface`: **Notifikasi antrean WhatsApp** (dot merah bila ada reminder `failed`; dropdown "Antre: n · Gagal: n" + link ke log reminder — usulan K8), Settings (hanya Admin).
- Tombol toggle sidebar di kiri logo (lihat §3).

### 4.2 Greeting
- `display`: "Welcome back, {first_name} 👋", `caption`: "Ringkasan kewajiban IT hari ini."
- Primary CTA: **+ Add Item** (hitam), hanya untuk Admin & Staff.
- ~~Segmented filter Today / Daily / Weekly / Monthly~~ — **tidak dibuat** (tidak ada di PRD).

### 4.3 KPI Stat
Tanpa kartu, langsung di atas canvas, 4 kolom. Struktur: ikon kecil 14px `muted` + angka `kpi` di baris atas, label `caption` di bawah.

| KPI ITREM | Sumber |
|---|---|
| **Total Items** | semua item yang tidak di-stop |
| **Due in 30 Days** | expired antara hari ini s.d. +30 hari |
| **Overdue** | `expiry_date` < hari ini & tidak di-stop (angka diberi warna `danger-fg` bila > 0) |
| **Est. Cost (bulan ini)** | jumlah `cost` item tidak-stopped yang expired di bulan berjalan (usulan K7) |

### 4.4 Card (Section Container)
Komponen React `Card` (`resources/js/Components/Card.tsx`):
```tsx
<Card title="Upcoming Renewals" subtitle="Kewajiban yang akan jatuh tempo"
      action={<Button href={route('items.create')} icon={Plus}>New Item</Button>}>
  …
</Card>

// hasil markup
<section className="bg-surface rounded-card border border-line p-5">
  <header className="flex items-start justify-between mb-4">
    <div>
      <h2 className="text-h2 font-medium text-ink">Upcoming Renewals</h2>
      <p className="text-caption text-muted">Kewajiban yang akan jatuh tempo</p>
    </div>
    {action}
  </header>
  {children}
</section>
```

### 4.5 Button
| Varian | Style |
|---|---|
| Primary | `bg-primary text-primary-fg rounded-ctrl h-11 px-5 text-body` + ikon `+` di kiri |
| Secondary | `bg-surface-2 border border-line text-ink` (mis. *Filter*, *View Details*) |
| Ghost | teks `ink-2` + chevron `›` (mis. aksi *View* di tabel) |
| Icon | `48×48 rounded-ctrl bg-surface` |

Hover: primary → `bg-black/85`; secondary → `bg-shell`. Focus: `ring-2 ring-ink/20 ring-offset-2`.

### 4.6 Badge Status
Pill kecil `rounded-md px-2 py-0.5 text-badge font-medium` dengan pasangan bg/fg dari token.

Nilai status mengikuti enum `ItemStatus` (ERD §5.1). Label & warna dikirim dari PHP lewat shared prop `enums`, dirender oleh komponen `StatusBadge`.

| Status ITREM | Token |
|---|---|
| Active | success |
| Due Soon (sudah masuk jadwal reminder pertama — PRD §5.5, usulan K6) | warning |
| In Progress (perpanjangan sedang diproses) | info |
| Overdue | danger |
| Stopped | neutral |

Status log reminder (`ReminderStatus`): queued → info, sent → success, failed → danger, cancelled → neutral.

Kategori memakai badge dengan ikon & warna dari kode kategori (`config/itrem.php` `category_styles`, ERD §5.2). ~~Prioritas High/Medium/Low~~ — **dihapus** (tidak ada di ERD, usulan K2).

### 4.7 Tabel (Upcoming Renewals)
Kolom: **Item** (nama `h3` + vendor `caption`) · **Kategori** · **Status** · **Due Date** (ikon kalender + tanggal) · **PIC** (avatar) · **Actions** (`View ›`).

- Header: `caption muted`, tanpa background.
- Baris: tinggi ±68px, divider `border-line` tipis, hover `bg-surface-2/60`.
- ~~Kolom Progress & Priority~~ — **dihapus** (tidak ada data tahapan renewal / prioritas di ERD, usulan K2).
- Tanggal ≤ 7 hari ditulis `warning-fg`, lewat jatuh tempo `danger-fg`.
- `<768px`: baris tabel jadi list kartu.

### 4.8 Renewal Board (Kanban) — usulan K2
Kolom mengikuti **status item**: **Overdue** · **Due Soon** · **In Progress** · **Active** (maks 5 kartu per kolom + total).

- Header kolom: pill `bg-surface-2` berisi nama + counter bulat (tanpa tombol `+`).
- Kartu `bg-surface-2 rounded-[14px] p-3`: judul `h3`, badge kategori, footer tanggal expired + avatar PIC. Klik → detail item.
- Drag & drop **tidak dibuat** (status berubah lewat aksi item, bukan seret).

### 4.9 Calendar
- Header: "Calendar" + subjudul (tanpa tombol "+ Add Event" — tidak ada tabel event di ERD).
- Panel `bg-surface`: nama bulan `h3` + navigasi `‹ ›`.
- Grid 7 kolom, sel `aspect-square rounded-lg bg-shell`, nomor tanggal di kiri atas (`caption`).
- **Hari ini**: `bg-surface-2` + border tipis.
- Hari yang punya jatuh tempo: dot kecil di bawah angka, warna mengikuti status terburuk hari itu (danger > warning > info). Klik → popover daftar item.
- Navigasi `‹ ›` memakai partial reload Inertia (`only: ['calendar', 'items_by_date']`) — hanya kalender yang berganti.

### 4.10 Focus Card (panel kanan bawah)
Menampilkan item paling mendesak (overdue terlama, lalu expired terdekat):
- Judul "Upcoming Focus".
- Kartu: nama item + kategori + badge status.
- Statistik 3 kolom: **Total Cost** · **Days Left** · **Reminders Sent** (siklus ini).
- Footer: tanggal jatuh tempo + avatar PIC.
- Tombol full-width secondary **View Details →**.
- ~~Progress bar, badge prioritas, tombol Filter~~ — dihapus (usulan K2).

### 4.11 Form & Input
- Input/select: `h-12 bg-surface-2 border border-line rounded-ctrl px-4 text-body`, focus `border-ink/40 ring-2 ring-ink/10`.
- Label `text-caption ink-2` di atas field, pesan error `text-caption danger-fg` (dari `form.errors` Inertia `useForm`).
- Modal: `bg-surface rounded-[22px] p-6`, overlay `bg-black/20 backdrop-blur-sm`.
- **Input jadwal reminder** (`ScheduleInput`): chip H-n yang bisa dihapus, input angka 0–365, tombol cepat H-30/H-14/H-7/H-3/H-1, preview tanggal kirim + baris Overdue (PRD §5.2).
- **Form Bayar & Perpanjang**: periode bulan + tahun, **nomor invoice**, tanggal bayar, jumlah (Rp), tanggal expired baru, catatan, lalu `ScheduleInput` (PRD §5.4).

---

## 5. Ikonografi & Avatar
- **Lucide** (outline, stroke 1.5–1.75, ukuran 16/20px). Contoh: `layout-dashboard`, `folder`, `clipboard-list`, `calendar`, `bar-chart-3`, `file-text`, `settings`, `help-circle`, `bell`.
- Avatar bulat; grup avatar bertumpuk `-space-x-2` dengan `ring-2 ring-surface`. Tanpa foto → inisial di `bg-neutral-bg`.

---

## 6. Interaksi & Motion
- Transisi `150–200ms ease-out` untuk hover/focus/warna.
- Indikator loading pindah halaman: progress bar Inertia di atas layar (warna `ink`). Skeleton tidak diperlukan (data datang bersama halaman).
- Sidebar buka/tutup: transisi lebar `200ms ease-out`.
- Hormati `prefers-reduced-motion`.

---

## 7. Aksesibilitas
- Kontras teks ≥ 4.5:1 (cek `muted` di atas `surface`; gunakan `ink-2` bila kurang).
- Status tidak hanya dibedakan warna — selalu ada label teks di badge.
- Semua tombol ikon wajib `aria-label`. Fokus keyboard terlihat jelas.
- Kalender dapat dinavigasi dengan arrow keys; tanggal punya `aria-label` lengkap.

---

## 8. Pemetaan Halaman (Sidebar) — usulan K5

| Ikon (Lucide) | Halaman | Isi utama | Milestone |
|---|---|---|---|
| `layout-dashboard` Dashboard | `/` | Layout di atas | M6 |
| `folder` Items | `/items` | Tabel item + filter kategori/vendor/PIC/departemen/lokasi/status/tanggal, detail item | M3 |
| `receipt` Pembayaran | `/payments` | Riwayat pembayaran lintas item, filter bulan/tahun, total | M5 |
| `calendar` Calendar | `/calendar` | Kalender penuh jatuh tempo | M6 |
| *(tidak di sidebar)* | `/reminders` | Log & antrean WhatsApp, kirim ulang — dibuka dari lonceng topbar | M4 |
| `settings` Settings (Admin) | `/settings/...` | Umum (jam kirim, grup WA, pesan uji), Kategori, Vendor, Departemen, Lokasi, User | M2, M4 |
| `bar-chart-3` Reports | `/reports` | Laporan + export Excel | M7 |
| `file-text` Documents | `/documents` | Lampiran (opsional, ditanyakan di M7) | M7 |

~~Renewals~~ diganti **Pembayaran**. ~~Help~~ tidak dibuat.

---

## 9. Struktur Frontend (React + Inertia + TypeScript)

```
resources/
├── css/app.css                    # @theme token (warna, font, radius)
├── views/app.blade.php            # root view Inertia (satu-satunya file Blade)
└── js/
    ├── app.tsx                    # createInertiaApp
    ├── types/                     # index.d.ts (SharedProps, enum union), models.ts, global.d.ts
    ├── lib/format.ts              # rupiah(), formatDate()
    ├── Layouts/
    │   ├── AppLayout.tsx          # canvas + shell + sidebar (buka/tutup) + topbar
    │   ├── GuestLayout.tsx
    │   └── SettingsLayout.tsx
    ├── Components/
    │   ├── Card.tsx  Button.tsx  Badge.tsx  StatusBadge.tsx  Stat.tsx  Avatar.tsx
    │   ├── Input.tsx  Select.tsx  Textarea.tsx  Field.tsx  Modal.tsx  ConfirmDialog.tsx
    │   ├── Pagination.tsx  EmptyState.tsx  Toast.tsx
    │   ├── ScheduleInput.tsx      # jadwal H-n + preview
    │   └── Calendar.tsx
    └── Pages/
        ├── Auth/Login.tsx  Dashboard.tsx  Calendar.tsx
        ├── Items/{Index,Form,Show}.tsx
        ├── Payments/{Index,Create,Edit}.tsx
        ├── Reminders/Index.tsx
        └── Settings/{General,Categories/*,Vendors/*,Departments/*,Locations/*,Users/*}.tsx
```

Mapping status → label & warna terpusat di PHP Enum dan dikirim lewat shared prop `enums`; komponen `StatusBadge` yang membacanya, jadi tidak ada daftar warna ganda di React.
