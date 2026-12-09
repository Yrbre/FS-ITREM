# M7 — Fase 1.1: Lampiran, Audit Trail, Laporan & Excel
> **Revisi 27 Nov 2026 (keputusan user):** tidak ada **biaya item** (`items.cost`) maupun **jumlah bayar** (`payments.amount`) — ITREM tidak menyimpan nominal uang; **lokasi dihapus** (tabel `locations`, `items.location_id`); **vendor cukup nama & catatan**. Stop reminder tetap bisa **diaktifkan kembali**. Bagian dokumen ini yang masih menyebut biaya/jumlah/lokasi/kontak vendor dianggap tidak berlaku.

> Dikerjakan **setelah MVP (M1–M6) disetujui user**. Fitur PRD: F6.5, F8, F9, import Excel.
> Rencana di sini garis besar; kontrak detail ditulis ulang saat M7 dimulai.

> **Struktur kode** (Service–Repository, `m0-ringkasan.md` §3.3): `AttachmentService`/`AttachmentRepository`, `AuditService`/`AuditLogRepository` (lihat §2), `ReportService`, `ImportService`.

## 1. Lampiran (F6.5)
- Migration `attachments` (ERD §2.7, **soft delete**), polymorphic ke `Item` & `Payment`. Hapus lampiran = soft delete, file fisik tetap di storage.
- Upload: PDF, gambar, xlsx, docx; maks 10 MB; validasi `mimes` + `max`. Simpan di disk `local` (`storage/app/private`), nama file acak.
- Unduh lewat route ber-otorisasi (`Storage::download`), **tidak** lewat URL publik.
- UI: kartu Lampiran di detail item, field bukti bayar di form Bayar & Perpanjang. Upload lewat `useForm` Inertia (otomatis `FormData`, ada `progress` untuk progress bar upload).
- Halaman `/documents` (opsional, K5): daftar semua lampiran — **ditanyakan dulu ke user** apakah perlu.

## 2. Audit Trail (F9)
- Migration `audit_logs` + enum `AuditEvent`.
- Trait `Auditable` (event model `created/updated/deleted`, simpan hanya kolom yang berubah) dipasang di `Item`, `ReminderSchedule`, `Payment`, `Category`, `Setting`, `User`; trait hanya meneruskan ke `AuditService::record()` (penulisan lewat `AuditLogRepository`). Event khusus `stopped`, `reactivated`, `paid` dipanggil langsung dari `ItemService` / `PaymentService`. Password tidak pernah dicatat.
- UI: tab "Riwayat perubahan" di detail item; halaman audit untuk admin (filter user, model, tanggal).

## 3. Laporan & Export (F8)
- Laporan: item per kategori/vendor/departemen, item overdue, **rekap pembayaran per bulan/tahun** (total Rp, jumlah item dibayar, item belum dibayar di periode itu), log reminder.
- Export `.xlsx` — butuh 1 dependency. Usulan: **`openspout/openspout`** (ringan, streaming) dibanding `maatwebsite/excel` (lebih berat). Keputusan user.
- Page `Reports/Index` + menu sidebar. Unduh file export memakai link biasa (`<a href={route(...)}>`), **bukan** request Inertia, karena responsnya file.

## 4. Import Excel
- Import item dari template `.xlsx` (kolom tetap, kategori/vendor dicocokkan berdasarkan kode/nama), validasi per baris, laporan baris gagal, tidak ada yang tersimpan bila user membatalkan (preview dulu).
- Butuh detail kolom template dari user.

## 5. Perlu Keputusan User (saat M7 dimulai)
- Library Excel.
- Perlu halaman `/documents` terpisah atau cukup lampiran di detail item?
- Template kolom import Excel.
