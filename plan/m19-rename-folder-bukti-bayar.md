# M19: Folder bukti bayar ikut ganti nama saat nama item diubah

> Status: **SELESAI 2026-12-08**. `php artisan test` 187/187 (2571 assertion; 9 tes baru di `tests/Feature/AttachmentRenameTest.php`), pint lulus. Belum diuji manual di PC; belum di-commit.
> Lanjutan M18 (`plan/m18-folder-bukti-bayar.md`). Terkait: `ItemService::update`, `AttachmentService::folder()`.

## 1. Tujuan
Folder bukti bayar memakai nama item (M18):
`invoices/{Y}/{Bln}/{item_id} - {nama item}/{uuid}.pdf`.

Bila nama item diubah (misalnya "Lisensi M365" menjadi "Microsoft 365 E3"), **semua** folder bukti bayar item itu di semua tahun/bulan ikut diganti:
```
invoices/2026/Nov/12 - Lisensi M365/   ->  invoices/2026/Nov/12 - Microsoft 365 E3/
invoices/2026/Des/12 - Lisensi M365/   ->  invoices/2026/Des/12 - Microsoft 365 E3/
```
Kolom `attachments.path` ikut diperbarui, supaya file tetap bisa dibuka dan diunduh.

## 2. Aturan
1. Hanya berjalan bila **nama folder hasil pembersihan** berubah. Contoh: `M365?` menjadi `M365*` sama-sama menghasilkan `M365-`, jadi tidak ada yang dipindah.
2. Yang dipindah adalah semua bukti bayar milik pembayaran item itu, **termasuk yang sudah dihapus tetapi masih dalam masa backup** (soft delete), karena file-file itu berada di folder yang sama.
3. Hanya path **format M18** (`invoices/{Y}/{Bln}/{id}…/`). File format lama (`invoices/2026/11/{id pembayaran}/`) **tidak disentuh**; tetap bisa dibuka dari path di DB.
4. Per disk (`local` / `invoice_share`) dan per folder bulan:
   - `rename` satu folder (satu operasi; lebih cepat dan lebih aman daripada memindah file satu per satu di share);
   - bila folder tujuan sudah ada (misalnya nama dikembalikan ke nama lama yang foldernya masih tersisa), file dipindah satu per satu ke folder itu, lalu folder lama dihapus bila sudah kosong;
   - setelah folder berhasil dipindah, `attachments.path` untuk folder itu di-update dalam satu transaksi. Bila update DB gagal, folder dikembalikan ke nama lama.
5. **Ganti nama item tidak pernah gagal karena folder.** Nama baru disimpan dulu (transaksi `update` yang sudah ada). Pemindahan folder dijalankan **sesudah** itu. Bila share tidak bisa diakses atau rename gagal:
   - folder yang gagal tetap di nama lama, dan path di DB juga tetap lama, sehingga file **tetap bisa dibuka**;
   - kegagalan dicatat di log (warning);
   - user melihat pesan kuning: *"Item disimpan. Folder bukti bayar belum bisa diganti namanya (penyimpanan tidak bisa diakses); file tetap bisa dibuka."*
   - upload berikutnya masuk ke folder nama baru.
6. Tidak ada perintah "perbaiki ulang" otomatis. Bila diperlukan kemudian, bisa ditambah perintah artisan (tidak termasuk M19).

## 3. Perubahan kode (backend)
| File | Perubahan |
|---|---|
| `app/Services/AttachmentService.php` | Pisahkan pembersihan nama dari `folder()` menjadi helper `itemFolder(Item)` (dipakai `folder()` dan fungsi baru). Tambah `renameItemFolders(Item $item, string $oldName): bool`: mengembalikan `false` bila ada folder yang gagal dipindah. Memakai `Storage::disk($disk)->path()` + `rename()` (kedua disk memakai driver `local`). |
| `app/Services/ItemService.php` | `update()`: simpan nama lama; setelah transaksi selesai, bila nama berubah, panggil `renameItemFolders`. Hasil `false` diteruskan ke controller. |
| `app/Http/Controllers/ItemController.php` | Bila hasilnya `false`: redirect dengan flash `warning` (atau `success` + teks peringatan, mengikuti pola flash yang ada). |
| `tests/Feature/AttachmentTest.php` (atau file tes baru `AttachmentRenameTest`) | Tes: rename memindah folder di 2 bulan + update path + file tetap bisa diunduh; folder tujuan sudah ada (merge); nama yang hasil bersihnya sama tidak memindah apa pun; file format lama tidak disentuh; attachment soft-deleted ikut pindah; disk tidak bisa ditulis → item tetap tersimpan, path lama, ada warning. |
| `plan/dokumentasi/06-integrasi.md`, `README.md` | Satu kalimat: folder ikut ganti nama saat item diubah. |

Tanpa migrasi DB, tanpa library baru. Frontend hanya bila pola flash `warning` belum ada (cek dulu; kalau belum ada, pakai `success` dengan teks peringatan, tanpa ubah UI).

## 4. Risiko
- **Share lambat:** rename folder di share biasanya cepat (satu operasi per bulan). Item dengan bukti bayar di banyak bulan berarti beberapa rename. Masih wajar untuk proses sinkron.
- **File sedang dibuka orang di Windows** saat rename: Windows bisa menolak, dan kasus ini ditangani sebagai gagal (aturan 2.5).
- **Upload bersamaan** dengan rename item yang sama: sangat jarang. File baru masuk folder nama baru, jadi tidak bentrok.

## 5. Selesai bila
- Semua tes lulus (178 + tes baru), `npm run typecheck` & `build` sukses bila frontend tersentuh.
- Uji manual di PC: ganti nama item yang punya bukti bayar → folder di share berganti → file bisa diunduh.
- Belum di-commit; commit oleh user.
