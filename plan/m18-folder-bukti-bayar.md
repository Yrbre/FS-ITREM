# M18: Nama folder bukti bayar (bulan & item)

> Status: **SELESAI** (2026-12-08). `php artisan test` 178/178 lulus (2525 assertion), termasuk tes baru `test_folder_uses_indonesian_month_and_clean_item_name`. Belum di-commit.
> Terkait: `plan/m11-*` (bukti bayar), `app/Services/AttachmentService.php`, `tests/Feature/AttachmentTest.php`.

## 1. Tujuan
Di share `\\172.16.10.24\...\SYSTEM` (dan di disk `local`), folder bukti bayar lebih mudah dibaca manusia:

| | Path |
|---|---|
| Sekarang | `invoices/2026/12/57/3f2a…-uuid.pdf` |
| Baru | `invoices/2026/Des/12 - Lisensi Microsoft 365/3f2a…-uuid.pdf` |

- **Bulan:** nama singkat bahasa Indonesia, tanpa angka. Di Windows Explorer folder bulan akan urut abjad (Agu, Apr, Des, …); ini diterima user.
- **Folder item:** `<id item> - <nama item>`, menggantikan folder `<id pembayaran>`.

## 2. Keputusan user (2026-12-08)
| Hal | Keputusan |
|---|---|
| Format bulan | `Jan` saja, tanpa angka di depan |
| Bahasa | Indonesia: `Jan Feb Mar Apr Mei Jun Jul Agu Sep Okt Nov Des` |
| Dasar tanggal | Tanggal **upload** (seperti sekarang, zona `Asia/Jakarta`) |
| Folder di bawah bulan | `<id item> - <nama item>` (jawaban user: "untuk id itemnya ditambahkan id - name") |
| File lama | Belum dijawab eksplisit → default **dibiarkan** (lihat §5) |

## 3. Aturan nama folder
1. **Bulan:** daftar tetap di kode, bukan `translatedFormat('M')` (Carbon `id` memakai `Agt`, bukan `Agu`, dan hasilnya bisa berubah antar versi):
   `[1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des']`.
2. **Folder item:** `"{$item->id} - {$namaBersih}"`. Pembersihan nama, supaya aman di share Windows:
   - karakter terlarang Windows `\ / : * ? " < > |` dan karakter kontrol diganti `-`;
   - spasi berlebih dirapatkan, lalu titik dan spasi di awal/akhir dibuang (Windows menolak folder berakhiran titik/spasi);
   - dipotong maksimal **60 karakter** (batas total path Windows 260; nama item bisa 150);
   - nama kosong setelah dibersihkan → hanya `"{$item->id}"`.
3. Path lengkap: `invoices/{Y}/{Bln}/{id} - {nama}/{uuid}.{ext}`. Nama file tetap UUID (nama asli tersimpan di kolom `original_name` dan dipakai saat unduh).

## 4. Perubahan kode (backend saja)
| File | Perubahan |
|---|---|
| `app/Services/AttachmentService.php` | `store()`: `$dir` dibentuk dari aturan §3 (helper private `folder(Payment)`); `$payment->item` dimuat (termasuk item yang di-soft-delete, `withTrashed`, agar tidak error). Tidak ada perubahan lain: `response`, `delete`, `restore`, `purge` memakai kolom `path` di DB. |
| `tests/Feature/AttachmentTest.php` | Ubah regex baris 76 → `invoices/2026/Nov/{item_id} - {nama}/uuid.pdf`. Tambah tes: nama item dengan `/ : ? *` dan titik di akhir → dibersihkan; nama > 60 karakter dipotong; 12 bulan → `Jan…Des` (dengan `Carbon::setTestNow`). |
| `README.md`, `plan/dokumentasi/06-integrasi.md` (bagian penyimpanan file) | Tulis struktur folder baru. |

Tanpa migrasi DB, tanpa perubahan frontend, tanpa library baru.

## 5. Dampak & risiko
- **File lama** tetap di folder lama (`2026/11/57/...`) dan **tetap bisa dibuka/diunduh**, karena path tiap file tersimpan di tabel `attachments`. Folder share akan berisi campuran format lama (angka) dan baru sampai file lama terhapus oleh purge. Memindahkan file lama (perintah artisan + update path) **tidak** dikerjakan kecuali user minta.
- **Item diganti nama** setelah ada bukti bayar: upload berikutnya masuk folder dengan nama baru; file lama tetap di folder nama lama (path di DB). Diterima.
- **Satu item dibayar dua kali di bulan yang sama:** file kedua masuk folder yang sama, aman karena nama file UUID.
- **Purge** tetap memakai `directoryExists('invoices')`: tidak berubah.

## 6. Selesai bila
- `php artisan test` lulus semua (177 + tes baru), `npm run typecheck` & `npm run build` tidak terpengaruh.
- Upload uji di lokal (`INVOICE_DISK=local`) menghasilkan `storage/app/private/invoices/<tahun>/<Bln>/<id> - <nama>/…`.
- Unduh file lama & baru tetap berhasil.
- Belum di-commit; commit oleh user.
