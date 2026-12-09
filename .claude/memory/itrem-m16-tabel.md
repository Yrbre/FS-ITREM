---
name: itrem-m16-tabel
description: Keputusan M16 tabel index — filter Items, sorting server-side ala data table, compact, 1 kolom 1 data
metadata:
  type: project
---

Keputusan user 2026-12-02 (default plan diterima): Items hanya filter **Cari + Expired dari/sampai** (dropdown lain dihapus dari UI, backend tetap menerima parameter lama); semua tabel index bisa di-sort per kolom (`sort=key` / `sort=-key`, whitelist per modul, server-side, ikut paginasi & export); tabel compact (py-2, 14px, aksi ikon); 1 kolom = 1 data; T1 cari tetap, T2 tanpa pilihan jumlah baris (20/halaman), T3 hanya naik↔turun, T4 kolom Sisa Hari ditambah, T5 mobile: (diperbarui 2026-12-02, menggantikan dropdown "Urutkan") **3 tombol `SortChips`: Terbaru `-id`, Terlama `id`, Nama** (`name`; Payments/Reminders `item`; klik lagi = Z–A), tidak ada tombol aktif saat urutan default.

**Why:** user ingin tampilan seperti data table yang rapat dan mudah diurutkan.
**Implementasi (selesai 2026-12-02):** backend `App\Repositories\Concerns\SortsByWhitelist::applySort($query,$sort,$columns,$default)` (relasi via subquery `withTrashed()`, urutan akhir `id`; kunci `id` selalu tersedia lewat `$columns += ['id' => []]`), `MasterRepository::sorts()` di-override per subclass; props `filters.sort` = nilai URL atau `''` (= default). Frontend `resources/js/Components/SortableTh.tsx` (`SortableTh`, `thClass`/`tbodyClass`, `nextSort`, `SortChips` mobile), `Button variant="compact"` 32px untuk aksi di tabel, `MasterIndex` `Column.sort` (`sortLabels` dihapus). Pagination rata kanan bawah (`justify-end` di `Pagination.tsx`).

**How to apply:** tabel index baru wajib memakai `SortableTh` + whitelist sort yang sama; kontrak lengkap di `plan/m16-tabel-index.md` §6.

Related: [[itrem-stack-conventions]].
