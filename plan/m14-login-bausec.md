# M14 — Login lewat Bausec (SSO internal)

> Status: **DRAFT**. Belum dikerjakan. F1–F7 sudah dijawab; F8 (contoh respons JSON) masih ditunggu.
> Dokumen terkait: `plan/m1-*.md` (auth & user), `plan/m10-profil-master-data.md` (profil & ganti password), `plan/m13-manual-book.md` (manual perlu diperbarui).
> Referensi: `LoginController` aplikasi HR-REPORT (contoh dari user).

## 1. Tujuan

- Halaman login ITREM memeriksa **NIK + password ke API Bausec**, bukan ke tabel `users` lokal.
- Hak akses ITREM diambil dari **role Bausec untuk aplikasi ITREM**. User yang tidak punya role ITREM di Bausec ditolak.
- Fitur ITREM yang lain tetap jalan: PIC item, "Diinput oleh", audit log, nomor WhatsApp, dan role Admin/Staff/Manager. Karena semua itu butuh baris di tabel `users`, Bausec hanya dipakai untuk **memeriksa password**. User lokal tetap ada dan **disinkronkan otomatis** setiap login.

## 2. Beda dengan contoh HR-REPORT

| Hal | HR-REPORT (contoh) | ITREM (rencana) | Alasan |
|---|---|---|---|
| Data user | Hanya di session (`Session::put('user')`), tanpa tabel user | User lokal dibuat/diperbarui saat login, lalu `Auth::login()` | Item, pembayaran, log, dan PIC terhubung ke `users.id` |
| URL API | Ditulis langsung di kode | `.env` → `BAUSEC_URL` | Server bisa berbeda; aturan proyek: konfigurasi di `.env` |
| Nama aplikasi | `'HR-REPORT'` di kode | `.env` → `BAUSEC_APP_NAME` (`IT-REM`) | Sama seperti di atas |
| `access_token` | Disimpan di session | **Tidak disimpan** | ITREM tidak memanggil API Bausec lain. Token di session hanya menambah risiko. |
| Timeout & server mati | Tidak diatur (bisa menggantung lama) | `connectTimeout(5)`, `timeout(10)`, dan pesan jelas "Server login tidak bisa dihubungi" | Sama dengan pola WhatsApp (M8) |
| Password = NIK → paksa ganti password | Diarahkan ke halaman ganti password lokal | Login tetap masuk, lalu tampil peringatan "Ganti password Anda di Bausec" (lihat F5) | Password milik Bausec, jadi ITREM tidak bisa mengubahnya |
| Pembatasan percobaan login | Tidak ada | Tetap `throttle:login` (5×/menit per NIK+IP) | Mencegah tebak password |
| Log | — | Log `info` saat login berhasil/gagal (NIK, IP, alasan), **tanpa password/token** | Jejak audit |

## 3. Alur login

```
Form login (NIK + Password)
   │
   ▼
POST /login  ──►  BausecAuthService::attempt(login, password)
                     │  POST {BAUSEC_URL}/api/auth/login {login_field, password}
                     │
                     ├─ server tidak bisa dihubungi / 5xx ─► "Server login (Bausec) tidak bisa dihubungi. Coba lagi nanti."
                     ├─ 401/422 / gagal                  ─► "NIK atau password salah."           (auth.failed)
                     ├─ tidak ada role app_name = BAUSEC_APP_NAME
                     │                                    ─► "Akun Anda tidak punya akses ke ITREM."
                     │
                     └─ berhasil ─► UserService::syncFromBausec(user, role)
                                      • cari user lokal berdasarkan NIK (lalu email)
                                      • belum ada → buat (name, email, nik, role, password acak)
                                      • sudah ada → perbarui name, email, role
                                      • user lokal sudah dihapus (soft delete) → TOLAK (lihat F4)
                                    ─► Auth::login(user, remember) ─► regenerate session ─► intended / dashboard
```

**Pemetaan role** (`config/itrem.php` → `bausec.roles`, huruf besar/kecil dan spasi diabaikan, seperti `DocumentAccess::effectiveRole` di HR-REPORT):

| Role di Bausec (`role_name`) | Role ITREM |
|---|---|
| `IT-admin` | `admin` |
| `Manager` | `manager` |
| semua role lain (`Administrator`, `User`, `AdminUM`, `Direksi`, `Admin Site …`, `HR Manager`, `LAPOR_*`, dan role baru nanti) | `staff` (User) |

> Hanya role yang diberikan untuk aplikasi `IT-REM` yang dibaca. Role yang sama untuk aplikasi lain (mis. HR-REPORT) diabaikan.

## 4. Konfigurasi `.env`

```dotenv
BAUSEC_URL=https://bausec.baracoal.com:9047
BAUSEC_APP_NAME=IT-REM
BAUSEC_TIMEOUT=10
BAUSEC_VERIFY_SSL=true          # false hanya bila sertifikat internal belum dipercaya server
```

- **Tidak ada login lokal lagi** (F3): semua login, termasuk saat dev, lewat Bausec. Tes memakai `Http::fake`, jadi tidak butuh Bausec asli.
- Setelah mengubah `.env`, jalankan `php artisan config:clear`.

## 5. Perubahan di aplikasi

### Backend
- Migration: tambah kolom `users.nik` (string, nullable, unik; pakai `UniqueWithTrashed`).
- `app/Services/Auth/BausecAuthService.php`: memanggil API, membaca role, dan melempar exception yang jelas (`BausecUnavailableException`, gagal login, tanpa akses).
- `UserService::syncFromBausec()` (repository yang sudah ada). Password lokal diisi hash acak, sehingga tidak bisa dipakai login lokal.
- `AuthController::store`: `Auth::attempt` lokal diganti `BausecAuthService`. Tetap memakai try/catch + `reportError`. Exception dari Bausec diubah menjadi pesan validasi atau flash, bukan error 500.
- `LoginRequest`: field `email` diganti `login` (NIK; dikirim ke Bausec sebagai `login_field`). Limiter `login` memakai field baru ini.
- Karena password ada di Bausec:
  - **Profil**: ganti password disembunyikan dan route `profile.password` ditolak (403). Sebagai gantinya tampil teks "Password dikelola di Bausec". Nama, email, dan No. HP tetap bisa diubah, tetapi nama dan email akan ditimpa lagi dari Bausec saat login berikutnya (F6).
  - **Settings → User**: tombol *Tambah user* dan *Reset password* disembunyikan, karena user dibuat otomatis saat login pertama. Admin tetap bisa mengubah No. HP dan menghapus user (= blokir akses ITREM).
- Tes (`Http::fake`), lihat §6.

### Frontend
- `Auth/Login.tsx`: label **"NIK"** dan teks kecil "Gunakan akun Bausec". Tampilkan flash error untuk server mati dan tanpa akses.
- Profil: hapus form ganti password, ganti dengan teks "Password dikelola di Bausec". Settings User: hapus tombol Tambah user & Reset password.

### Manual (M13)
- Perbarui bab `02-tampilan.md` (login), `10-profil.md` (password di Bausec), `13-settings-user.md`, `14-faq.md` ("tidak bisa login", "tidak punya akses"), dan `99-lampiran-teknis.md` (`.env` Bausec). Ambil ulang screenshot login. PDF dibuat ulang otomatis.

## 6. Tes

- Dengan `Http::fake`:
  - Login berhasil dengan role ITREM membuat user lokal baru dengan role yang benar, lalu diarahkan ke dashboard.
  - Login kedua memperbarui nama, email, dan role, tanpa membuat user dobel.
  - Role ada tetapi untuk aplikasi lain (mis. `HR-REPORT`) → ditolak "tidak punya akses".
  - Role `IT-REM` dengan nama lain (mis. `Direksi`) → staff.
  - Bausec membalas 401 → `auth.failed`.
  - Timeout/koneksi gagal → pesan "Server login tidak bisa dihubungi", tidak ada error 500, dan tercatat di log.
  - User lokal yang sudah di-soft delete → ditolak.
  - Request ke Bausec tidak pernah mencatat password di log.
  - Throttle: percobaan ke-6 dalam 1 menit → 429.
  - `profile.password` → 403. Tombol Tambah user dan Reset password tidak tampil.
- Role `IT-admin` → admin, `Manager` → manager, `Administrator` → staff.
- Tes lama yang login lewat form diganti `Http::fake`; tes lain tetap memakai `actingAs()`.

## 7. Risiko

- **Bausec mati → tidak ada yang bisa login ke ITREM.** Tidak ada jalan darurat (keputusan F3); tunggu Bausec pulih. Pesan di halaman login menjelaskan ini.
- **Pemetaan user lama.** User yang sudah ada (dibuat manual sebelum M14) dicocokkan lewat **email**. Kalau email di ITREM berbeda dengan Bausec, akan terbentuk user baru dan riwayat PIC tidak tersambung. Sebelum dinyalakan, Admin perlu menyamakan email atau mengisi `nik` user lama (F7).
- **Sertifikat HTTPS** port 9047 mungkin sertifikat internal. Kalau server ITREM tidak mempercayainya, login gagal dengan "tidak bisa dihubungi". Solusi yang benar adalah memasang CA internal. `BAUSEC_VERIFY_SSL=false` hanya untuk sementara.

## 8. Keputusan user (default bila tidak dijawab)

| # | Pertanyaan | Default |
|---|---|---|
| F1 | Nama aplikasi ITREM di Bausec (`app_name`)? | ✔ **`IT-REM`** |
| F2 | Nama role di Bausec untuk Admin/Staff/Manager? | ✔ `IT-admin` → admin, `Manager` → manager, **selain itu → staff (User)** |
| F3 | Login lokal tetap ada sebagai cadangan? | ✔ **Tidak**. Semua login lewat Bausec. |
| F4 | User yang dihapus di ITREM tapi masih punya role di Bausec | **Ditolak** (hapus = nonaktif, sesuai aturan soft delete) |
| F5 | Password sama dengan NIK | Login tetap masuk dan tampil peringatan untuk mengganti password di Bausec |
| F6 | Nama & email selalu ditimpa dari Bausec tiap login? | Ya. No. HP tetap dari ITREM. |
| F7 | User lama dicocokkan lewat apa? | Email, lalu disimpan `nik`-nya saat login pertama |
| F8 | Contoh **respons JSON** Bausec (`user`: nama field nik, name, email)? | **Wajib dikirim** (tanpa token/password asli) supaya pemetaan field tepat |

## 9. Pembagian tugas

| Agen | Tugas |
|---|---|
| backend | Migration `nik`, `BausecAuthService`, sinkron user, `AuthController` ke Bausec, limiter, pembatasan profil/user, config + `.env.example`, tes §6 |
| frontend | Form login (NIK), sembunyikan ganti password & Tambah/Reset user, update bab manual + screenshot login |
| PM | Review keamanan (tanpa password/token di log, throttle, timeout), uji dengan `Http::fake` dan, setelah diizinkan user, uji login nyata ke Bausec |

## 10. Selesai bila

- Tes, typecheck, dan build lulus.
- Login dengan akun Bausec yang punya role ITREM berhasil dan role-nya sesuai. Akun tanpa role ITREM ditolak dengan pesan jelas. Bausec dimatikan atau URL salah → pesan "tidak bisa dihubungi", bukan error 500.
- Manual (Admin/Staff/Manager) sudah menjelaskan login Bausec.
