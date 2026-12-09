# M11 — Upload Bukti Bayar (Invoice) per Pembayaran

> Status: **DRAFT — semua keputusan user sudah masuk (U1–U4, A1–A3)**, siap dijalankan.
> Dokumen terkait: `plan/erd.md` §2.7 & §6 (tabel `attachments`, soft delete), `plan/m5-pembayaran.md`, `plan/m7-fase-1-1.md` §1 (lampiran — M11 menggantikan bagian lampiran pembayaran).

## 1. Keputusan user

| # | Pertanyaan | Jawaban |
|---|---|---|
| U1 | Jenis server penyimpanan lain | **Belum tahu** → siapkan **lokal (default)** + **folder jaringan**; driver lain (SFTP / S3 / MinIO) ditambah saat server pasti. |
| U2 | Format & ukuran | **PDF, JPG/JPEG, maks 5 MB** per file |
| U3 | Jumlah file | **Beberapa file per pembayaran, opsional** |
| U4 | Akses | **Semua role** boleh melihat/mengunduh & mengunggah |
| A1 | Siapa boleh menghapus | **Siapa pun (semua role).** File yang dihapus masuk **backup 30 hari** dan masih bisa dipulihkan; lewat 30 hari **dihapus permanen** (data + file fisik). |
| A2 | Pembayaran dihapus | Bukti bayarnya **ikut terhapus** dan **masuk backup 30 hari** yang sama, lalu dihapus permanen. |
| A3 | Menu daftar semua dokumen (`/documents`) | **Tidak perlu.** |

## 2. Lokasi simpan diatur lewat `.env`

```
# Disk penyimpanan bukti bayar: local (default) | invoice_share | (nanti: sftp / s3)
INVOICE_DISK=local
# Hanya dipakai bila INVOICE_DISK=invoice_share — folder jaringan / drive lain
INVOICE_SHARE_PATH=\\fileserver\itrem\invoices
# Lama backup bukti bayar yang dihapus sebelum dihapus permanen (hari)
INVOICE_RETENTION_DAYS=30
```

| `INVOICE_DISK` | Lokasi file | Paket tambahan |
|---|---|---|
| `local` (**default**) | `storage/app/private/invoices/...` (storage sistem Laravel, tidak bisa diakses langsung dari web) | – |
| `invoice_share` | `INVOICE_SHARE_PATH` — shared folder Windows (`\\server\share`), drive jaringan (`Z:\itrem`), atau mount Linux (`/mnt/itrem`) | – |
| `sftp` / `s3` (nanti) | server SFTP / object storage | `league/flysystem-sftp-v3` / `league/flysystem-aws-s3-v3` — ditambah saat server pasti |

- Disk didefinisikan di `config/filesystems.php`; `config/itrem.php` → `invoice.disk` = `env('INVOICE_DISK', 'local')`.
- **Setiap file menyimpan nama disk-nya sendiri** (kolom `disk`). Bila nanti `INVOICE_DISK` diganti, file lama **tetap terbaca** dari disk lamanya; file baru masuk ke disk baru. Memindahkan file lama = tugas terpisah (opsional).
- User akun Windows yang menjalankan PHP/worker harus punya izin tulis ke `INVOICE_SHARE_PATH`.
- Struktur folder: `invoices/{tahun}/{bulan}/{payment_id}/{uuid}.{pdf|jpg}` (nama file acak; nama asli disimpan di database).

## 3. Database

Pakai tabel **`attachments`** dari ERD §2.7 (polymorphic, soft delete) — dibuat di milestone ini, dipakai untuk `Payment`:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `attachable_type`, `attachable_id` | morph | `App\Models\Payment` |
| `disk` | varchar(50) | **baru** — disk saat upload (`local`, `invoice_share`, …) |
| `path` | varchar(500) | path di disk |
| `original_name` | varchar(255) | nama file asli dari user |
| `mime` | varchar(100) | `application/pdf` / `image/jpeg` |
| `size` | int unsigned | byte |
| `uploaded_by` | FK users | |
| `created_at`, `updated_at`, `deleted_at` | | soft delete = **masuk backup**; file fisik tetap ada sampai dihapus permanen setelah `INVOICE_RETENTION_DAYS` (default 30) hari |

Index: `(attachable_type, attachable_id)`.

## 4. Backend

> Service–Repository + try/catch & log seperti controller lain.

- `AttachmentRepository` (create, listFor(payment), find, delete) · `AttachmentService`:
  - `store(Payment, UploadedFile[], User)` → simpan tiap file ke disk dari config, catat baris; **bila satu file gagal disimpan, file yang sudah tersimpan di request itu dihapus lagi** (tidak ada file yatim).
  - `download(Attachment)` / `preview(Attachment)` → stream dari `Storage::disk($attachment->disk)`; PDF & JPG dibuka **inline** di tab baru, tombol unduh pakai nama asli.
  - `delete(Attachment)` → soft delete (**masuk backup**). Siapa pun boleh (A1).
  - `restore(Attachment)` → pulihkan dari backup selama belum lewat 30 hari; ditolak bila pembayarannya sudah dihapus (pulihkan pembayaran tidak termasuk lingkup ini).
  - **Pembayaran dihapus** (`PaymentService::delete`, admin) → semua bukti bayarnya ikut di-soft-delete dengan waktu yang sama (A2), dalam satu transaksi.
  - **Hapus permanen otomatis:** command `attachments:purge` (dijadwalkan **harian**, ikut Task Scheduler/cron yang sudah ada) → baris yang `deleted_at` lebih lama dari `INVOICE_RETENTION_DAYS` hari: hapus **file fisik** dari disk-nya lalu **force delete** barisnya. Bila file sudah tidak ada di disk → baris tetap dihapus + log warning; bila disk tidak bisa diakses → lewati, log error, dicoba lagi besok. Ringkasan dicatat di log.
- Validasi (`AttachmentRequest`): `files` array 1–10, tiap file `file|mimes:pdf,jpg,jpeg|mimetypes:application/pdf,image/jpeg|max:5120`. Pesan Indonesia di `lang/id`.
- Upload juga bisa di form **Bayar & Perpanjang** (field opsional `files[]`) — disimpan setelah transaksi pembayaran berhasil.
- Download **selalu lewat route ber-otorisasi** (login), tidak ada URL publik.
- Disk tidak bisa dihubungi (mis. folder jaringan putus) → flash error "Penyimpanan bukti bayar tidak bisa diakses ({disk})" + log error; pembayaran tetap tersimpan.

### Kontrak
| Route | Method & URL | Akses | Hasil |
|---|---|---|---|
| `payments.attachments.store` | POST `/payments/{payment}/attachments` (multipart `files[]`) | semua role | redirect back + flash |
| `attachments.show` | GET `/attachments/{attachment}` | semua role | file inline (PDF/JPG) |
| `attachments.download` | GET `/attachments/{attachment}/download` | semua role | unduh dengan nama asli |
| `attachments.destroy` | DELETE `/attachments/{attachment}` | semua role (A1) | redirect back + flash "Bukti bayar dipindah ke backup (30 hari)." |
| `attachments.restore` | POST `/attachments/{attachment}/restore` | semua role | redirect back + flash; hanya bila masih dalam 30 hari & pembayaran belum dihapus |
| `payments.store` | POST `/items/{item}/pay` | Admin + Staff (tetap) | + field opsional `files[]` |

Props tambahan:
- `payments.index` baris + `attachments_count`.
- `items.show` `payments[]` + `attachments: [{id, original_name, mime, size, created_at, uploaded_by}]` dan `trashed_attachments: [{id, original_name, deleted_at, purge_at}]` (backup yang masih bisa dipulihkan).
- Pembayaran di halaman lain cukup `attachments_count`.

## 5. Frontend
- **Form Bayar & Perpanjang**: input "Bukti bayar (PDF/JPG, maks 5 MB, boleh lebih dari satu)" + daftar file terpilih (nama, ukuran, hapus dari pilihan), progress upload dari `useForm`.
- **Riwayat pembayaran** (detail item) & **halaman Pembayaran**: ikon klip + jumlah; klik → panel/modal **Bukti bayar** berisi daftar file (ikon PDF/gambar, nama, ukuran, tanggal, pengunggah) dengan tombol **Lihat**, **Unduh**, **Hapus** (semua role, konfirmasi "File dipindah ke backup dan dihapus permanen setelah 30 hari"), dan area **Tambah bukti** (multi file).
- Bagian lipat **Backup (dihapus)** di panel yang sama: nama file, tanggal dihapus, "dihapus permanen pada {purge_at}", tombol **Pulihkan**.
- Validasi di sisi browser (`accept=".pdf,.jpg,.jpeg"`, cek ukuran) hanya bantuan — validasi utama di server.

## 6. Tes
- Upload PDF & JPG berhasil ke disk default (`Storage::fake('local')`), baris tersimpan dengan `disk`, `path`, `mime`, `size`.
- `INVOICE_DISK=invoice_share` (config diganti di tes) → file masuk disk itu; file lama di disk lain tetap bisa diunduh.
- Tolak: PNG/DOCX/EXE, file > 5 MB, file .jpg berisi bukan gambar (mimetypes).
- Semua role bisa upload, lihat, hapus & pulihkan; tamu → login.
- Hapus → baris soft delete, file fisik tetap; pulihkan dalam 30 hari berhasil.
- Hapus pembayaran → semua bukti bayarnya ikut soft delete; pulihkan bukti bayar dari pembayaran yang terhapus ditolak.
- `attachments:purge` (`Carbon::setTestNow` +31 hari): file fisik & baris terhapus permanen; yang baru 29 hari tidak tersentuh; file hilang → baris tetap dihapus + warning; terjadwal harian (`schedule:list`).
- Upload di Bayar & Perpanjang: pembayaran + lampiran tersimpan; gagal simpan file → pembayaran tetap ada, flash error.
- Tes lama tetap lulus.

## 7. Di luar lingkup
- Halaman daftar semua dokumen (`/documents`) — keputusan A3.
- Memulihkan **pembayaran** yang sudah dihapus (bukti bayarnya ikut dihapus permanen setelah 30 hari).
- Memindahkan file lama saat `INVOICE_DISK` diganti.

## 8. Pembagian tugas
| Agen | Tugas |
|---|---|
| backend | config disk & env (`INVOICE_DISK`, `INVOICE_SHARE_PATH`, `INVOICE_RETENTION_DAYS`), migration `attachments` (+ `disk`), model/repo/service/controller, validasi, hapus/pulihkan/backup 30 hari, ikut terhapus saat pembayaran dihapus, command `attachments:purge` harian, integrasi Bayar & Perpanjang, tes §6, README & `ops-task-schedule.md` |
| frontend | input file di Bayar & Perpanjang, panel Bukti bayar (lihat/unduh/hapus/tambah + bagian Backup dengan Pulihkan) di detail item & halaman Pembayaran |

## 9. Selesai bila
- Tes, typecheck, build lulus.
- Uji nyata: upload 2 file (PDF + JPG) saat Bayar & Perpanjang → file ada di `storage/app/private/invoices/...`; lihat & unduh dari detail item; ganti `INVOICE_DISK=invoice_share` + `INVOICE_SHARE_PATH` → upload baru masuk folder jaringan, file lama tetap bisa dibuka.
- Hapus 1 file → muncul di bagian Backup → Pulihkan berhasil. Simulasi 31 hari (`php artisan attachments:purge` dengan tanggal dimajukan di tes) → file fisik & data hilang permanen.
