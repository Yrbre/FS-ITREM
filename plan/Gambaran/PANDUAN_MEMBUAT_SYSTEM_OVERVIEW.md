# Panduan Membuat Paket "System Overview"

Panduan ini menjelaskan cara membuat dokumentasi seperti `CMS_SYSTEM_OVERVIEW.png` (CTC) dan `LAMS_SYSTEM_OVERVIEW.png` (LAMS) untuk aplikasi lain. Hasilnya berupa **poster satu halaman**, **flowchart**, dan **panduan lengkap** yang disusun dari bedah source code, bukan dari ingatan atau asumsi.

---

## 1. Konsep

Satu sistem didokumentasikan dalam **3 file** dengan tingkat detail berbeda:

| File | Isi | Pembaca | Contoh |
|---|---|---|---|
| `<KODE>_SYSTEM_OVERVIEW.html` → `.png` | Poster 1 halaman: big picture dari sumber data sampai output | Manajemen, user baru, rapat | `CMS_SYSTEM_OVERVIEW.png` |
| `<KODE>_FLOWCHART.md` | Diagram Mermaid per proses bisnis + referensi file:baris | Programmer, analis | `CMS_FLOWCHART.md` |
| `<KODE>_SYSTEM_GUIDE.html` → `.pdf` | Panduan lengkap: arsitektur, tiap proses, matriks akses & notifikasi | Programmer pengganti, auditor | `CMS_SYSTEM_GUIDE.pdf` |

**Tiga prinsip utama:**
1. **Bersumber dari kode.** Setiap klaim harus bisa ditunjuk file atau barisnya. Tulis "Disusun dari: …" di header.
2. **Alur kiri ke kanan.** Mulai dari sumber data, lalu proses, lalu penyimpanan, lalu output atau notifikasi.
3. **Jujur soal temuan.** Bug, celah keamanan, dan hal yang belum jelas ditampilkan apa adanya dalam panel merah, lengkap dengan tingkat keparahannya.

---

## 2. Anatomi Poster

Kanvas berukuran **A4 landscape**: 2000 × 1414 px di HTML, lalu dirender ×1.754 menjadi **3508 × 2480 px (300 dpi)**.

```
┌──────────────────────────────────────────────────────────────────────────────┐
│ JUDUL · Nama Sistem                          Diperbarui <tanggal>            │
│ Big picture: dari ... sampai ...             Disusun dari: <sumber>          │
│                                              ──▶ otomatis   - - ▶ input manual│
├──────────────┬──────────────┬────────────────┬───────────────────────────────┤
│ ① SUMBER     │ ② PROSES     │ ③ DATABASE &   │ ④ OUTPUT: KAPAN, APA,         │
│   DATA       │   UTAMA      │   APLIKASI     │   KE SIAPA                    │
│ (kuning)     │ (ungu)       │ (biru + hijau) │ (abu-abu)                     │
│              │ langkah 1..n │                │                               │
│ ──▶          │ ──▶          │ ──▶            │                               │
│ ⚠ catatan    │ ⚠ catatan    │                │                               │
├──────────────┴──────────────┼────────────────┴───────────────────────────────┤
│ TEMUAN PENTING (merah)      │ PENJADWAL & DEPLOYMENT (abu tua)               │
│ KRITIS / TINGGI / SEDANG /  │ jadwal cron / pemicu · alur deploy ·           │
│ RENDAH + langkah cepat      │ integrasi eksternal                            │
└─────────────────────────────┴────────────────────────────────────────────────┘
```

### Isi tiap bagian

Kedua poster yang sudah ada menunjukkan bahwa kerangka ini bisa dipakai ulang. Yang berubah hanya **judul kolom** dan isinya.

| Bagian | Pertanyaan yang dijawab | CMS (CTC) | LAMS |
|---|---|---|---|
| Header | Sistem apa, untuk apa, kapan disusun, dari sumber apa | "dari aktivitas CT sampai BAST vendor, approval & notifikasi" | "dari Excel Tim Legal sampai email reminder" |
| ① Sumber data | Data masuk dari mana, siapa yang input | Checker lapangan, Master Data, 8 role | Excel master, daftar email, input UI |
| ② Proses utama | Langkah bernomor yang mengubah data | Siklus transaksi CT (Aktivitas → Inspeksi → BAST 1 → Progress → BAST 2 → Scrap) | Sinkronisasi `lams.py` (Baca Excel → Bersihkan → Staging → Insert → Lapor IT) |
| ③ Database & aplikasi | Disimpan di mana, aplikasi apa, menu apa | SQL Server (Master/Transaksi) + Laravel 8 | SQL Server 2 DB + CodeIgniter 3 |
| ④ Output | Kapan, apa, ke siapa | Peta approval per transaksi + status container | Timeline reminder per jenis dokumen + penerima |
| Temuan penting | Bug, celah keamanan, risiko, dan langkah cepat | Logika approve, route tanpa role, dll. | Password di cookie, SQL injection, dll. |
| Penjadwal & deploy | Apa yang berjalan otomatis, cara deploy, integrasi | Tidak ada cron, pemicu dari aksi user, Deployer | Crontab harian & bulanan |

> **Tips:** kolom ④ menyesuaikan sifat sistem. Sistem **workflow/approval** memakai *rail* status (DRAFT → POSTED → APPROVE). Sistem **reminder/terjadwal** memakai *timeline* (−90 hr … End). Sistem **integrasi/ETL** memakai peta *source → target*.

---

## 3. Langkah Kerja

### Langkah 1: Kumpulkan sumber

| Yang dicari | Lokasi umum (Laravel / CodeIgniter / Python) |
|---|---|
| Daftar menu & hak akses | `routes/*.php`, middleware, `application/config/routes.php`, menu sidebar |
| Struktur data | `database/migrations`, model, view SQL, skema DB |
| Logika bisnis & perubahan status | `app/Repositories`, `app/Services`, controller, Livewire, script `.py` |
| Notifikasi | `app/Mail`, `Notification`, service WA/SMS, library email |
| Penjadwal | `app/Console/Kernel.php`, crontab server, Task Scheduler |
| Deploy & server | `deploy.php`, CI/CD, `.env.example`, `config/*.php`, git hooks |
| Data pendukung | File Excel input, user manual, dump konfigurasi |

### Langkah 2: Bedah per kolom

Isi checklist ini sambil membaca kode. Selalu catat `file:baris` sebagai bukti.

**① Sumber data**
- [ ] Siapa saja penggunanya (role) dan cara login (DB / LDAP / SSO)?
- [ ] Data apa yang diinput manual, dan apa yang dari import (Excel/API)?
- [ ] Master data apa yang menjadi referensi transaksi?

**② Proses utama**
- [ ] Urutan proses bisnis (BP-01, BP-02, …), maksimal 5–7 langkah di poster.
- [ ] Untuk tiap langkah: syarat masuk, apa yang berubah, dan status setelahnya.
- [ ] Validasi penting yang sering membuat user gagal (contoh: "belum Turun Container").

**③ Database & aplikasi**
- [ ] Server DB, nama database, kelompok tabel (Master / Transaksi / View).
- [ ] Framework, versi, URL/IP server, library UI.
- [ ] Daftar menu: Dashboard, Master, Transaksi, Report, Tools.

**④ Output / notifikasi**
- [ ] Untuk tiap transaksi: alur status dan **siapa** yang memindahkan status.
- [ ] Untuk tiap event: email/WA dikirim **kapan**, **isinya apa**, dan **ke siapa**.
- [ ] Status entitas utama beserta warnanya di dashboard (kalau ada).

**Temuan penting**
- [ ] Bug logika (contoh: operator `A || B && C` tanpa kurung).
- [ ] Keamanan: route tanpa middleware, SQL injection, password atau IP tertanam di kode.
- [ ] Keandalan: proses sinkron yang bisa gagal, `dd()` / `die()` tertinggal, typo.
- [ ] Beri label **KRITIS / TINGGI / SEDANG / RENDAH**, lalu tutup dengan **"Langkah cepat tanpa biaya lisensi"**.

**Penjadwal & deployment**
- [ ] Job terjadwal: jam, nama job, fungsinya. Kalau tidak ada, tulis eksplisit "Tidak ada jadwal".
- [ ] Pemicu otomatis non-cron (dipicu saat halaman dibuka, saat POST, dll.).
- [ ] Alur deploy bernomor dan integrasi eksternal (WA gateway, SMTP, LDAP).

### Langkah 3: Tulis flowchart (`<KODE>_FLOWCHART.md`)

Susun dari yang umum ke yang detail. Bagian yang tidak berlaku bisa dihapus.

1. Arsitektur sistem: `flowchart LR`
2. Alur request (login → role → proses): `flowchart TD`
3. Alur proses end-to-end: `flowchart TD`
4. Status entitas utama: `stateDiagram-v2` + tabel "diubah di file mana"
5. Pola status transaksi: `flowchart LR`
6. Satu bagian per proses bisnis (BP-xx): `flowchart TD` dengan `file:baris` di node
7. Notifikasi: `sequenceDiagram`
8. Penjadwal / dashboard / integrasi
9. Deploy: `flowchart LR`
10. Ringkasan file per proses: tabel Route | Controller | Repository | View/Livewire

Konvensi:
- Singkat path panjang dan jelaskan di atas. Contoh: `R/` = `app/Repositories/Console/`.
- Gunakan `-- Ya -->` / `-- Tidak -->` di setiap node keputusan.
- Tandai bug di dalam diagram dengan `⚠` dan beri penjelasan di blok `>` di bawahnya.
- Tutup dengan kalimat: *"Nomor baris mengacu pada source saat dokumen ini disusun."*

### Langkah 4: Tulis panduan lengkap (`<KODE>_SYSTEM_GUIDE.html` → PDF)

Struktur bab yang dipakai di CMS:

0. Ringkasan dalam satu paragraf · Daftar isi · Konvensi penulisan path
1. Arsitektur & cara sistem berjalan (siklus request, hal penting)
2. Peta folder & pola kode (pola standar transaksi, status transaksi)
3. State machine entitas utama (tabel transisi: siapa mengubah, di file mana)
4. Alur proses end-to-end (narasi)
5. sampai n. Satu bab per proses bisnis (BP-01 … BP-xx)
6. Matriks hak akses (role × menu, dari file route)
7. Matriks notifikasi (event × penerima × kanal)

### Langkah 5: Bangun poster (HTML), lalu render

Lihat bagian 4 (template) dan bagian 5 (render).

### Langkah 6: Verifikasi (QC)

Lihat bagian 7.

---

## 4. Template Poster (HTML)

### Design token

| Elemen | Warna border / latar | Dipakai untuk |
|---|---|---|
| Kuning `.y` | `#e0a91b` / `#fff9e8` | ① Sumber data (`.y.dash` = input manual / opsional) |
| Ungu `.p` | `#8b5cf6` / `#f6f2ff` | ② Proses utama + nomor langkah |
| Biru `.bl` | `#2b7de0` / `#ebf4ff` | ③ Database |
| Hijau `.g` | `#14a38b` / `#e6f7f3` | ③ Aplikasi web |
| Abu `.gr` | `#4b5563` / `#f5f6f8` | ④ Output / approval |
| Merah `.red` | `#dc2626` / `#fdecec` | Temuan penting |
| Abu tua `.dark` | `#374151` / `#f7f8fa` | Penjadwal & deployment |
| Tag severity | KRITIS `#b91c1c` · TINGGI `#ea6a2a` · SEDANG `#c99a06` · RENDAH `#6b7280` | Label temuan |
| Status | DRAFT abu · POSTED kuning `#fff4d6` · APPROVE hijau `#dff5ee` | Rail approval |

Font: **Inter** (fallback Segoe UI) untuk teks, **Cascadia Mono / Consolas** untuk kode. Ukuran: judul 40px, judul kolom 16px uppercase, judul box 19px, isi 14.5–15.5px.

### Kerangka HTML siap pakai

Salin ke `<KODE>_SYSTEM_OVERVIEW.html`, lalu ganti bagian `<!-- isi -->`. CSS lengkap bisa langsung diambil dari `CMS_SYSTEM_OVERVIEW.html`.

```html
<!doctype html>
<html lang="id"><head><meta charset="utf-8">
<title>KODE · Nama Sistem — Overview</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
html,body{width:2000px;height:1414px;background:#fff}
body{font-family:"Inter","Segoe UI",Arial,sans-serif;color:#1f2937;font-size:15.5px;line-height:1.3;padding:20px 32px}
code{font-family:"Cascadia Mono","Consolas",monospace;font-size:.9em}
.hdr{display:flex;justify-content:space-between;align-items:flex-end;border-bottom:2px solid #1f2937;padding-bottom:12px}
.hdr h1{font-size:40px;font-weight:800;color:#111827}.hdr h1 span{color:#1d6fd8}
.hdr .sub{color:#4b5563;font-size:18px;margin-top:4px}
.hdr .meta{text-align:right;font-size:15px;color:#4b5563}
.top{display:grid;grid-template-columns:330px 375px 440px 1fr;gap:38px;margin-top:14px;position:relative}
.colh{font-weight:800;font-size:16px;letter-spacing:1px;text-transform:uppercase;display:flex;align-items:center;gap:8px;margin-bottom:10px}
.num{width:26px;height:26px;border-radius:50%;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:14px}
.box{border:2.5px solid;border-radius:14px;padding:12px 16px;margin-bottom:14px}
.box h3{font-size:19px;font-weight:800}.box .s{color:#6b7280;font-size:14.5px;margin-bottom:6px}
ul{list-style:none}li{position:relative;padding-left:14px;margin:2px 0}
li:before{content:"";position:absolute;left:1px;top:8px;width:6px;height:6px;border-radius:50%;background:#6b7280}
.y{border-color:#e0a91b;background:#fff9e8}.y h3{color:#8a5a00}.y.dash{border-style:dashed}
.p{border-color:#8b5cf6;background:#f6f2ff}.p h3{color:#5b21b6}
.bl{border-color:#2b7de0;background:#ebf4ff}.bl h3{color:#0f3d80}
.g{border-color:#14a38b;background:#e6f7f3}.g h3{color:#0b5e50}
.gr{border-color:#4b5563;background:#f5f6f8}
.pill{display:inline-block;border:1.5px solid #c9971a;border-radius:20px;padding:0 9px;font-weight:700;font-size:13.5px;margin:2px;background:#fff}
.step{display:flex;gap:10px;margin:7px 0}
.step .n{flex:0 0 24px;height:24px;border-radius:50%;background:#8b5cf6;color:#fff;font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center}
.step b.t{color:#5b21b6;font-size:16.5px}
.warn{color:#b91c1c;font-weight:600;font-size:14px;margin-top:4px}
.tag{display:inline-block;border-radius:5px;padding:0 6px;font-size:12px;font-weight:800;color:#fff}
.t-k{background:#b91c1c}.t-t{background:#ea6a2a}.t-s{background:#c99a06}.t-r{background:#6b7280}
.st{border-radius:6px;padding:1px 7px;font-weight:700;font-size:13px;border:1.5px solid;white-space:nowrap}
.st.dr{background:#f3f4f6;border-color:#9ca3af}.st.po{background:#fff4d6;border-color:#e0a91b}.st.ap{background:#dff5ee;border-color:#14a38b}
.bottom{display:grid;grid-template-columns:743px 1fr;gap:38px}
.red{border:2.5px solid #dc2626;background:#fdecec;border-radius:14px;padding:11px 20px}
.red h2{color:#9f1d1d;font-size:23px;margin-bottom:8px}
.f{display:flex;gap:10px;margin:4px 0;font-size:14.8px}.f .tag{flex:0 0 74px;text-align:center;height:22px}.f b{color:#9f1d1d}
.dark{border:2.5px solid #374151;background:#f7f8fa;border-radius:14px;padding:11px 20px}
.arrow{position:absolute;height:0;border-top:3px solid #1f2937}
.arrow:after{content:"";position:absolute;right:-4px;top:-8px;border:6.5px solid transparent;border-left:11px solid #1f2937}
.arrow.d{border-top-style:dashed}
</style></head><body>

<div class="hdr">
  <div>
    <h1>KODE <span>·</span> Nama Sistem</h1>
    <div class="sub">Big picture: dari <!-- sumber --> sampai <!-- output --></div>
  </div>
  <div class="meta"><b>Diperbarui DD Bulan YYYY</b><br>Disusun dari: <code>repo</code>, <code>file kunci</code></div>
</div>

<div class="top">
  <!-- ① -->
  <div>
    <div class="colh"><span class="num" style="background:#e0a91b">1</span>Sumber data</div>
    <div class="box y"><h3>Judul sumber</h3><div class="s">keterangan singkat</div>
      <ul><li><b>Poin</b> penjelasan</li></ul></div>
    <div class="box y dash"><h3>Input manual</h3><ul><li>…</li></ul></div>
  </div>
  <!-- ② -->
  <div>
    <div class="colh"><span class="num" style="background:#8b5cf6">2</span>Proses utama</div>
    <div class="box p"><h3>Nama proses</h3><div class="s">pola status</div>
      <div class="step"><span class="n">1</span><div><b class="t">Langkah</b><div>penjelasan</div></div></div>
    </div>
    <div class="warn">⚠ Catatan penting</div>
  </div>
  <!-- ③ -->
  <div>
    <div class="colh"><span class="num" style="background:#2b7de0">3</span>Database &amp; aplikasi</div>
    <div class="box bl"><h3>Database · Server</h3><ul><li>…</li></ul></div>
    <div class="box g"><h3>Web · Framework</h3><ul><li><b>Menu:</b> …</li></ul></div>
  </div>
  <!-- ④ -->
  <div>
    <div class="colh"><span class="num" style="background:#4b5563">4</span>Output: kapan, apa, ke siapa</div>
    <div class="box gr"><h3>Peta …</h3>
      <span class="st dr">DRAFT</span> → <span class="st po">POSTED</span> → <span class="st ap">APPROVE</span>
    </div>
  </div>
  <!-- panah antar kolom: atur left/top/width manual -->
  <div class="arrow" style="left:336px;top:140px;width:30px"></div>
</div>

<div class="bottom">
  <div class="red"><h2>Temuan penting dari bedah kode</h2>
    <div class="f"><span class="tag t-k">KRITIS</span><div><b>Judul temuan:</b> penjelasan + lokasi file.</div></div>
    <div class="f"><span class="tag t-t">TINGGI</span><div>…</div></div>
    <div class="f"><span class="tag t-s">SEDANG</span><div>…</div></div>
    <div class="f"><span class="tag t-r">RENDAH</span><div>…</div></div>
    <p><b>Langkah cepat tanpa biaya lisensi (hanya jam kerja programmer):</b> …</p>
  </div>
  <div class="dark"><h2>Penjadwal &amp; deployment</h2><!-- jadwal · deploy · integrasi --></div>
</div>
</body></html>
```

**Aturan tata letak:**
- Panjang semua kolom harus muat di 1414 px. Kalau isinya meluap, **ringkas teksnya**, jangan perkecil font di bawah 13px.
- Panah `.arrow` (padat = otomatis, `.arrow.d` putus-putus = input manual) diposisikan absolut. Atur `left/top/width` dengan mencoba-coba lalu cek hasil render.
- Gunakan **bold** untuk kata kunci, `code` untuk nama tabel, file, atau config.

---

## 5. Render ke PNG & PDF

Gunakan Chrome atau Edge headless (sudah ada di Windows). Jalankan dari folder `Gambaran`:

```powershell
$chrome = "C:\Program Files\Google\Chrome\Application\chrome.exe"   # atau msedge.exe
$html   = (Resolve-Path .\KODE_SYSTEM_OVERVIEW.html).Path

# PNG 3508x2480 (A4 landscape 300 dpi)
& $chrome --headless=new --disable-gpu --hide-scrollbars `
  --window-size=2000,1414 --force-device-scale-factor=1.754 `
  --screenshot="$PWD\KODE_SYSTEM_OVERVIEW.png" "file:///$html"

# PDF panduan lengkap
$guide = (Resolve-Path .\KODE_SYSTEM_GUIDE.html).Path
& $chrome --headless=new --disable-gpu --no-pdf-header-footer `
  --print-to-pdf="$PWD\KODE_SYSTEM_GUIDE.pdf" "file:///$guide"
```

Untuk PDF guide, tambahkan di CSS guide:
```css
@page { size: A4; margin: 14mm 12mm; }
h2 { break-before: page; }        /* tiap bab di halaman baru */
pre, table, .box { break-inside: avoid; }
```

Diagram Mermaid di guide HTML bisa dirender dengan:
```html
<script src="https://cdn.jsdelivr.net/npm/mermaid@10.9.1/dist/mermaid.min.js"></script>
<script>mermaid.initialize({ startOnLoad: true, theme: "neutral" });</script>
```
Kalau memakai Mermaid via CDN untuk PDF, tambahkan `--virtual-time-budget=5000` agar diagram selesai digambar sebelum dicetak.

---

## 6. Prompt Template untuk Claude Code

Supaya pembuatan paket untuk sistem lain lebih cepat, jalankan Claude Code di root repo sistem tersebut, lalu pakai prompt ini:

```text
Buat paket dokumentasi "System Overview" untuk repo ini, mengikuti format
di <path>/Gambaran (CMS_SYSTEM_OVERVIEW.html/.png, CMS_FLOWCHART.md,
CMS_SYSTEM_GUIDE.html/.pdf) dan panduan PANDUAN_MEMBUAT_SYSTEM_OVERVIEW.md.

Kode sistem: <KODE>, nama: <Nama Sistem>.
Sumber tambahan di luar repo: <crontab / Excel / dump config / tidak ada>.

Aturan:
- Semua isi harus bersumber dari kode; sertakan file:baris di flowchart & guide.
- Kolom ④ sesuaikan sifat sistem (approval rail / timeline reminder / peta integrasi).
- Panel temuan: label KRITIS/TINGGI/SEDANG/RENDAH + langkah cepat.
- Jika ada yang tidak bisa dipastikan dari kode, tandai "? perlu dikonfirmasi".
- Output: <KODE>_SYSTEM_OVERVIEW.html + .png (3508x2480), <KODE>_FLOWCHART.md,
  <KODE>_SYSTEM_GUIDE.html + .pdf, disimpan di folder Gambaran.
- Render PNG lalu periksa hasil gambarnya; perbaiki jika ada teks terpotong/meluap.
```

---

## 7. Checklist QC Sebelum Dibagikan

**Isi**
- [ ] Tanggal "Diperbarui" dan "Disusun dari" sudah benar.
- [ ] Setiap langkah proses dan transisi status sudah dicek ulang ke kode.
- [ ] Penerima notifikasi sesuai dengan query role di kode.
- [ ] Bagian yang belum pasti ditandai `?` (kotak putus-putus merah), bukan ditebak.
- [ ] Temuan diurutkan dari yang paling berat, dan tiap temuan menyebut lokasi file.
- [ ] **Tidak ada password, token, atau API key** yang ikut tertulis. Cukup sebut "password tertanam di kode X".

**Visual**
- [ ] PNG berukuran 3508 × 2480, tidak ada teks terpotong atau meluap keluar box.
- [ ] Panah tepat menghubungkan kolom; legenda otomatis/manual sesuai.
- [ ] Warna konsisten dengan token di bagian 4 (kuning/ungu/biru/hijau/abu/merah).
- [ ] Teks tetap terbaca saat dicetak A4. Font minimal 13px di HTML.

**Konsistensi antar file**
- [ ] Nama proses (BP-xx), status, dan role sama persis di poster, flowchart, dan guide.
- [ ] Flowchart Mermaid bisa dirender (cek di mermaid.live atau preview VS Code).

---

## 8. Struktur Folder yang Disarankan

```
Gambaran/
├── PANDUAN_MEMBUAT_SYSTEM_OVERVIEW.md   ← dokumen ini
├── CMS_SYSTEM_OVERVIEW.html / .png
├── CMS_FLOWCHART.md
├── CMS_SYSTEM_GUIDE.html / .pdf
├── LAMS_SYSTEM_OVERVIEW.png
└── <KODE>_...                           ← sistem berikutnya
```

Perbarui paket setiap kali ada perubahan alur bisnis yang besar, dan ganti tanggal "Diperbarui" di header.
