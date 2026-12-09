# M12 — Export Excel: Data Item & Riwayat Pembayaran

> Status: **DRAFT** — belum dikerjakan.
> Dokumen terkait: `plan/m3-item-jadwal.md` (filter Items), `plan/m5-pembayaran.md` (filter Pembayaran), `plan/prd.md` F8.

## 1. Tujuan

- Tombol **Export Excel** di halaman **Items** dan **Pembayaran**.
- Isi file **mengikuti filter yang sedang aktif** di layar (yang terlihat = yang diekspor, tanpa batas halaman/pagination).
- File `.xlsx` **sudah rapi**: judul, waktu ekspor, filter yang dipakai, header tebal berwarna, lebar kolom pas, header dibekukan, filter Excel aktif, tanggal berformat tanggal.

## 2. Package

| Package | Kelebihan | Kekurangan | Cocok? |
|---|---|---|---|
| **`maatwebsite/excel` (Laravel Excel)** — dibangun di atas PhpSpreadsheet | Paling populer untuk Laravel; kelas export rapi (`FromQuery`, `WithHeadings`, `WithMapping`, `WithStyles`, `WithColumnFormatting`, `ShouldAutoSize`, `WithEvents`); styling lengkap (warna, border, freeze, autofilter, format tanggal); mendukung multi-sheet & queue untuk data besar | Lebih berat dari OpenSpout; memori naik untuk ratusan ribu baris | **✔ Direkomendasikan** — data ITREM puluhan–ribuan baris, kebutuhan utama "rapi" |
| `openspout/openspout` | Sangat cepat & hemat memori (streaming) | Styling terbatas (tanpa autosize, freeze/autofilter terbatas), kode format manual | Untuk data sangat besar saja |
| `phpoffice/phpspreadsheet` langsung | Kontrol penuh | Kode jauh lebih banyak tanpa pola export Laravel | Tidak perlu — sudah dibungkus Laravel Excel |

**Pilihan: `maatwebsite/excel` ^3.1** (`composer require maatwebsite/excel`). Ekstensi PHP yang dibutuhkan sudah tersedia di mesin ini: `zip`, `xml`, `xmlwriter`, `mbstring`, `gd`, `fileinfo`, `iconv`, `simplexml`, `zlib`. Pastikan server produksi juga punya ekstensi yang sama.

## 3. Isi file

### 3.1 Export Items — `ITREM-Items-{YYYYMMDD-HHmm}.xlsx`
Satu sheet **Items**.

| Kolom | Isi | Format |
|---|---|---|
| No | nomor urut | angka |
| Nama Item | `name` | teks |
| Kategori | nama kategori (data terhapus tetap tampil) | teks |
| Vendor | nama vendor | teks |
| Departemen | nama departemen | teks |
| PIC | nama PIC | teks |
| Status | label status (Active, Due Soon, In Progress, Overdue, Stopped) | teks, **diberi warna sel sesuai status** |
| Tanggal Mulai | `start_date` | `dd-mm-yyyy` |
| Tanggal Expired | `expiry_date` | `dd-mm-yyyy` |
| Sisa Hari | expired − hari ini (negatif = lewat) | angka |
| Jadwal Reminder | mis. "H-30, H-7, H-1" | teks |
| Pembayaran Terakhir | mis. "Des 2025 · INV-2025-12-0008" | teks |
| Alasan Stop | `stop_reason` (bila Stopped) | teks |
| Catatan | `notes` | teks (wrap) |

### 3.2 Export Riwayat Pembayaran — `ITREM-Pembayaran-{YYYYMMDD-HHmm}.xlsx`
Satu sheet **Pembayaran**.

| Kolom | Isi | Format |
|---|---|---|
| No | nomor urut | angka |
| Periode | mis. "Januari 2026" (diurutkan tahun/bulan terbaru) | teks |
| No. Invoice | `invoice_no` | teks |
| Item | nama item | teks |
| Kategori | nama kategori | teks |
| Vendor | nama vendor | teks |
| Tanggal Bayar | `paid_at` | `dd-mm-yyyy` |
| Expired Lama | `previous_expiry_date` | `dd-mm-yyyy` |
| Expired Baru | `new_expiry_date` | `dd-mm-yyyy` |
| Jumlah Bukti Bayar | jumlah file bukti (M11) | angka |
| Diinput Oleh | nama pembuat | teks |
| Catatan | `notes` | teks (wrap) |

Pembayaran yang sudah dihapus **tidak** ikut diekspor.

### 3.3 Tata letak (kedua file): **Judul + Excel Table**

Data ditulis sebagai **Excel Table asli** (fitur *Format as Table* / *Insert → Table*), dengan judul di atasnya.

```
Baris 1 : ITREM — Data Item                                   ← judul: merge selebar tabel, tebal, 16pt
Baris 2 : Diekspor 30 Nov 2026 16:50 oleh Bariq               ← abu-abu, 10pt
Baris 3 : Filter: Status = Overdue; Kategori = SSL            ← atau "Filter: semua data"
Baris 4 : No ▾ │ Nama Item ▾ │ Kategori ▾ │ … │ Catatan ▾        ← HEADER TABEL (tombol filter/sort otomatis)
Baris 5+: data tabel                                          ← baris selang-seling dari gaya tabel
```

| Bagian | Pengaturan |
|---|---|
| Judul (baris 1) | `mergeCells('A1:{kolom terakhir}1')`, font tebal 16pt, rata kiri |
| Info ekspor (baris 2–3) | merge selebar tabel, font abu-abu 10pt |
| **Tabel** | `PhpOffice\PhpSpreadsheet\Worksheet\Table` dari baris 4 sampai baris data terakhir; nama **`TabelItems`** / **`TabelPembayaran`**; gaya **Table Style Medium 1** (header gelap, baris selang-seling abu — paling dekat dengan desain ITREM yang monokrom); `showRowStripes = true` |
| Filter & sort | **Bawaan tabel** di setiap kolom header (tidak memakai `setAutoFilter` terpisah — bentrok dengan tabel) |
| Freeze pane | `freezePane('A5')` → judul, info & header tetap terlihat saat scroll |
| Lebar kolom | otomatis (`ShouldAutoSize`); kolom Catatan & Alasan Stop dibatasi lebar ±50 + wrap text |
| Format sel | tanggal `dd-mm-yyyy`, angka tanpa desimal; Items: warna sel Status lewat **conditional formatting** (Overdue merah, Due Soon kuning, In Progress biru, Active hijau, Stopped abu) |
| Cetak | landscape, *fit to 1 page wide*, header tabel diulang di tiap halaman cetak |
| Bahasa & waktu | nama sheet, judul & header Bahasa Indonesia; zona waktu Asia/Jakarta |

Keuntungan Excel Table: filter & sort langsung di header, tabel **otomatis meluas** bila user menambah baris, gaya bisa diganti user lewat *Table Design*, dan bisa dipakai untuk PivotTable / rumus terstruktur (mis. `=SUBTOTAL(103, TabelItems[Nama Item])`).

Data kosong (filter tanpa hasil) → tabel tetap dibuat dengan header + satu baris "Tidak ada data" agar file tetap valid.

## 4. Backend

> Service–Repository + try/catch & log seperti controller lain.

- `composer require maatwebsite/excel`.
- `app/Exports/ItemsExport.php`, `app/Exports/PaymentsExport.php` — memakai query dari **repository yang sama** dengan halaman (filter identik), `chunk` otomatis lewat `FromQuery`, eager load agar tanpa N+1.
- Satu trait/kelas kecil bersama (mis. `App\Exports\Concerns\TitledTable`) lewat event `AfterSheet` untuk: judul + info ekspor, **Excel Table** (nama, gaya, stripes), freeze pane, lebar & wrap kolom, pengaturan cetak — agar kedua export seragam. Data mulai di baris 4 (`WithCustomStartCell('A4')` + `WithHeadings`).
- `ExportController` (atau action di controller yang ada) → `Excel::download(...)`.
- Hak akses: **semua role yang login** (sama dengan hak melihat halaman Items & Pembayaran).
- Batas aman: bila hasil filter > **10.000 baris** → tolak dengan flash "Data terlalu banyak, persempit filter" (cegah memori habis). *(lihat keputusan E3)*
- Log setiap export (user, jenis, filter, jumlah baris) di level `info`.

### Kontrak
| Route | Method & URL | Query | Hasil |
|---|---|---|---|
| `items.export` | GET `/items/export` | filter sama dengan `items.index` (`q, category_id, vendor_id, pic_id, department_id, status, expiry_from, expiry_to, sort`) | file `.xlsx` (download) |
| `payments.export` | GET `/payments/export` | filter sama dengan `payments.index` (`month, year, category_id, vendor_id, q`) | file `.xlsx` (download) |

## 5. Frontend
- Tombol **Export Excel** (ikon `FileSpreadsheet` lucide) di header halaman **Items** dan **Pembayaran**, di samping tombol utama.
- Berupa link biasa `<a href={route('items.export', filtersAktif)}>` (**bukan** request Inertia, karena responsnya file) → filter yang sedang dipakai ikut terkirim.
- Teks bantu kecil: "Mengikuti filter saat ini".

## 6. Tes
- Unduhan berhasil: status 200, `Content-Type` xlsx, nama file sesuai pola (`Excel::fake()` + `Excel::assertDownloaded`).
- Isi mengikuti filter: export dengan `status=overdue` hanya berisi item overdue; pembayaran filter bulan/tahun benar; pembayaran terhapus tidak ikut.
- Kolom & urutan sesuai §3 (cek `headings()` dan hasil `map()` satu baris, termasuk format tanggal & label status).
- Tata letak: simpan file ke storage fake lalu baca dengan PhpSpreadsheet → judul di A1 (merge), header di baris 4, **ada 1 tabel** bernama `TabelItems` / `TabelPembayaran` dengan range `A4:{kolom}{baris terakhir}` & gaya Medium 1, freeze di `A5`; filter kosong → tabel berisi baris "Tidak ada data".
- Semua role bisa export; tamu → login.
- Data > batas → flash error, tidak ada file.

## 7. Keputusan user (default bila tidak dijawab)
| # | Pertanyaan | Default |
|---|---|---|
| E1 | Package | **maatwebsite/excel** |
| E2 | Kolom tambahan / dikurangi di §3? | Sesuai §3 |
| E3 | Batas maksimal baris per export | 10.000 |
| E4 | Export Items perlu sheet kedua berisi **jadwal reminder per item** (satu baris per H-n)? | Tidak — cukup kolom "Jadwal Reminder" |
| E5 | Siapa yang boleh export | Semua role |
| E6 | Gaya Excel Table | **Medium 1** (header gelap, monokrom). Alternatif: Medium 2 (biru), Medium 9 (biru tua), Light 1 (abu tipis) |

## 8. Pembagian tugas
| Agen | Tugas |
|---|---|
| backend | pasang package, 2 kelas export + gaya bersama, route & controller, batas baris, log, tes §6, README |
| frontend | tombol Export Excel di Items & Pembayaran yang membawa filter aktif |

## 9. Selesai bila
- Tes, typecheck, build lulus.
- Uji nyata: filter Items (mis. status Overdue) → Export → file terbuka rapi di Excel: judul & info filter di atas, data berbentuk **Excel Table** (Table Design aktif saat sel tabel diklik), filter/sort di header, header beku, tanggal benar, warna status; Pembayaran filter tahun → Export → hanya periode tahun itu.
