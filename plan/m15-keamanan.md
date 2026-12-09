# M15 — Perbaikan Keamanan Login

> Status: **SELESAI** (2 Des 2026). 162/162 tes, typecheck & build sukses.
> Dokumen terkait: `plan/m14-login-bausec.md`, `plan/dokumentasi/10-keamanan.md`.
> Sumber: audit keamanan 2 Des 2026 (7 temuan).

## 1. Keputusan user atas hasil audit

| # | Temuan | Keputusan |
|---|---|---|
| 1 | Aplikasi diakses lewat HTTP (password Bausec tidak terenkripsi) | **Ditunda** |
| 2 | `APP_DEBUG=true` saat dibuka ke jaringan | **Ditunda** |
| 3 | Staff bisa menjadi Admin lewat email di Profil | **Diperbaiki**: login hanya mencocokkan **NIK** (§2) |
| 4 | Login bisa dipakai menebak password akun Bausec | **Diperbaiki**: semua penolakan memakai **satu pesan** "NIK atau password salah." (§3) |
| 5 | Kunci API WhatsApp lewat HTTP | **Dibiarkan** |
| 6 | `php artisan serve` dipakai sebagai server | **Dibiarkan** |
| 7 | Header keamanan HTTP (clickjacking) | **Tidak dikerjakan** (K1). Penjelasan disimpan di §4 sebagai catatan risiko. |
| K2 | Menyambungkan user lama tanpa NIK | **Tidak perlu**: user seeder/lama sudah tidak digunakan; semua user dibuat dari login Bausec |

## 2. Login hanya lewat NIK (temuan 3)

### Celah saat ini
`UserRepository::findForLogin` mencari user lokal lewat NIK, lalu **lewat email**. Email bisa diubah sendiri di Profil, jadi urutan serangannya:

```
1. Staff A mengubah email profilnya → boss@contoh.co.id (email IT-admin yang belum pernah login ITREM)
2. IT-admin login pertama kali dengan NIK 9001
3. ITREM: NIK 9001 tidak ada → cari email boss@contoh.co.id → ketemu akun Staff A
4. Akun Staff A diperbarui: nik = 9001, role = admin
5. Sesi Staff A yang masih terbuka → sekarang punya hak Admin
```

### Perubahan
- `findForLogin`: **hanya** `where('nik', $nik)` (termasuk yang terhapus, untuk menolak user yang dihapus). Pencocokan lewat email dihapus.
- `syncFromBausec`: NIK tidak ditemukan → **selalu buat user baru**. Email dari Bausec yang sudah dipakai user lain dilewati (tidak ditimpa, tidak menggagalkan login), sama seperti sekarang.
- `nik` tidak bisa diubah dari Profil maupun Settings User (tetap tanpa isian NIK).
- User lama tanpa NIK (dari seeder/sebelum M14) tidak disambungkan (keputusan K2).

## 3. Satu pesan untuk semua penolakan (temuan 4)

### Celah saat ini

| Kondisi | Pesan sekarang | Yang diketahui penyerang |
|---|---|---|
| Password salah | "NIK atau password salah." | — |
| Password **benar**, tanpa role IT-REM | "Akun Anda tidak punya akses ke ITREM." | Password akun Bausec itu **benar** → bisa dipakai di aplikasi lain |
| Password **benar**, user dihapus di ITREM | "Akun Anda tidak punya akses ke ITREM." | Sama seperti di atas |

### Perubahan
- Ketiga kondisi di atas → error di key `login`: **"NIK atau password salah."**
- Bausec tidak bisa dihubungi / timeout / 5xx → tetap **"Server login (Bausec) tidak bisa dihubungi. Coba lagi nanti."** (tidak membuka informasi akun).
- **Log tetap mencatat alasan sebenarnya** (`HTTP 401`, `tanpa role IT-REM`, `user lokal dihapus`) supaya Admin bisa membantu user yang tidak bisa masuk.
- Batas percobaan tetap 5×/menit per NIK + IP.

## 4. Catatan risiko: header keamanan (temuan 7, tidak dikerjakan)

ITREM belum mengirim header yang melarang halamannya dimuat di dalam situs lain (iframe). Contoh serangan *clickjacking*:

```html
<!-- halaman umpan milik penyerang -->
<button style="position:absolute; top:300px; left:200px">Klaim Voucher</button>
<iframe src="http://IP-ITREM:port/items/15"
        style="opacity:0; position:absolute; top:0; left:0; width:1200px; height:800px"></iframe>
```

```
Yang dilihat korban          Yang sebenarnya diklik
[ Klaim Voucher ]     ──►    [ Stop Reminder ]  (ITREM, transparan)
```

Korban yang sedang login ke ITREM tanpa sadar menekan tombol ITREM. Pencegahannya bila nanti diperlukan: header `X-Frame-Options: SAMEORIGIN` dan `Content-Security-Policy: frame-ancestors 'self'` lewat satu middleware.

## 5. Tes

- Login NIK baru yang emailnya sama dengan user lain → **user baru dibuat**; user lama tidak berubah (nik, role).
- Skenario temuan 3 (Staff mengganti email → IT-admin login pertama kali) → role Staff tetap staff.
- Password salah, tanpa role IT-REM, user dihapus → semuanya error `login` = "NIK atau password salah."; log mencatat alasan masing-masing.
- Bausec mati → pesan "Server login (Bausec) tidak bisa dihubungi".
- Tes lama tetap lulus. **Perbaiki `SeederTest`** agar sesuai seeder yang tidak lagi membuat user contoh (seeder hanya membuat data referensi & settings).

## 6. Pembagian tugas

| Agen | Tugas |
|---|---|
| backend | `findForLogin` hanya NIK, satu pesan penolakan + log alasan, tes §5, perbaiki `SeederTest` |
| frontend | Manual: `13-settings-user.md` (hapus kalimat pencocokan lewat email; user dibuat dari NIK saat login pertama), `14-faq.md` ("NIK atau password salah." juga muncul bila akun belum diberi akses IT-REM atau sudah dihapus di ITREM → hubungi Admin), `99-lampiran-teknis.md` (alur login: cari lewat NIK saja) |
| PM | Uji ulang skenario serangan temuan 3 & 4; perbarui `plan/dokumentasi/` (`10-keamanan.md`, `05-alur-proses.md`, `06-integrasi.md`) |

## 7. Selesai bila

- Tes, typecheck, build lulus (termasuk `SeederTest`).
- Skenario serangan temuan 3 tidak lagi bisa menaikkan role.
- Semua penolakan login (selain server mati) menampilkan pesan yang sama.
