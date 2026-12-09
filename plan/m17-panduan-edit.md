# M17 — Panduan bisa diedit di aplikasi + panduan & screenshot diperbarui

> Status: **SELESAI** (2 Des 2026). Tes Manual 14/14; 9 tes lain gagal karena migration reminder_logs yang sedang diubah user. Keputusan user 2026-12-02: Admin saja · simpan di DB · editor teks + pratinjau · screenshot data demo di salinan DB.
> Terkait: `plan/m13-*.md` (manual book), `app/Services/ManualService.php`, `docs/manual/`.

## 1. Tujuan
1. Admin bisa mengedit isi tiap bab panduan langsung dari halaman Panduan (Markdown + pratinjau), lalu bisa **Kembalikan ke bawaan**.
2. Isi panduan disesuaikan dengan aplikasi saat ini (login NIK + Bausec, tabel sortable/compact M16, sort mobile, filter Items, pagination kanan, tombol mata password, warna & logo baru, favicon).
3. Semua screenshot `public/manual/img/*.png` diambil ulang dari tampilan saat ini dengan **data demo** (bukan data asli).

## 2. Penyimpanan
- File `docs/manual/bab/*.md` = **isi bawaan** (di git). Bab yang diedit Admin disimpan di tabel `manual_chapters`; bila ada, isinya dipakai menggantikan file.
- Tabel `manual_chapters`: `id`, `file` (unik, mis. `03-dashboard.md`), `content` (longText), `updated_by` (fk users, nullable), timestamps, soft delete. "Kembalikan ke bawaan" = soft delete; simpan lagi = pulihkan & perbarui baris yang sama.
- `ManualService::build` memakai isi DB bila ada; `updated_at` panduan & cache PDF ikut waktu edit DB.
- **Keamanan:** Markdown dari DB adalah input user → render dengan `html_input = escape` dan `allow_unsafe_links = false` (HTML mentah tidak dijalankan; isi bawaan memang tidak memakai HTML mentah).

## 3. Kontrak
| Route (nama) | Method & URL | Akses | Request | Respons |
|---|---|---|---|---|
| `manual.show` (ada) | GET `/panduan?role=` | semua login | – | props lama + `toc[].file` (nama file bab) + `can_edit: bool` |
| `manual.edit` | GET `/panduan/edit?bab=<file>` | Admin | `bab` opsional (default bab pertama) | Inertia `Manual/Edit`: `chapters: {file, title, edited: bool}[]` (semua bab unik dari ketiga role, urut nama file), `file`, `title`, `content` (isi aktif), `default_content` (isi file), `edited: bool`, `updated_at: string\|null`, `updated_by: string\|null` |
| `manual.update` | PUT `/panduan/bab/{file}` | Admin | `content` wajib string, maks 100000 | redirect ke `manual.edit?bab=file` + flash success "Bab panduan disimpan." |
| `manual.reset` | DELETE `/panduan/bab/{file}` | Admin | – | redirect ke `manual.edit?bab=file` + flash success "Bab dikembalikan ke isi bawaan." |
| `manual.preview` | POST `/panduan/preview` | Admin | `content` (string, maks 100000) | JSON `{ html: string }` (render sama dengan halaman Panduan, gambar `/manual/img/...` tetap) |

- `{file}` / `bab` hanya boleh nama file yang ada di `docs/manual/manual.php` → selain itu 404. Bukan Admin → 403.
- Judul bab tetap dari heading `#` pertama (pola lama). Nomor bab tetap otomatis per role.

## 4. Tampilan (frontend)
- `Manual/Show`: untuk Admin (`can_edit`) tombol **Edit panduan** di header (ke `manual.edit` bab pertama) dan ikon pensil kecil di tiap item daftar isi (ke `manual.edit?bab=<file>`).
- `Manual/Edit`: kiri daftar bab (tanda "diedit" bila `edited`), kanan editor: textarea Markdown (font mono, tinggi besar) + pratinjau di sampingnya (≥ lg; di mobile tab Teks/Pratinjau). Pratinjau memanggil `manual.preview` dengan debounce ±400 ms. Tombol **Simpan**, **Batal** (kembali ke Panduan), **Kembalikan ke bawaan** (hanya bila `edited`, dengan ConfirmDialog). Peringatan saat pindah bab dengan perubahan belum disimpan.
- Tanpa library baru. Upload gambar dari editor tidak dibuat (gambar memakai `/manual/img/...` yang ada).

## 5. Isi panduan & screenshot
- Perbarui teks bab sesuai kondisi aplikasi saat ini; tambah bab Admin `12a-edit-panduan.md` (cara mengedit panduan) dan daftarkan di `manual.php` untuk admin.
- Screenshot: salinan DB di scratchpad + `migrate` + `DemoSeeder`, server tes `127.0.0.1:8813` dengan env override `DB_DATABASE=<salinan>`, **tanpa queue worker** untuk salinan (job hanya tertahan di tabel `jobs` salinan, WhatsApp tidak dikirim); Bausec palsu lokal `127.0.0.1:8814` (`BAUSEC_URL` override). 1440px (dan 390px untuk `tampilan-hp.png`). Nama file gambar sama dengan sekarang + gambar baru untuk editor panduan.
- DB user, `.env`, proses user (5173, 8000/8001, queue) tidak disentuh.

## 6. Selesai bila
- Tes baru: Admin bisa simpan/reset/preview, non-Admin 403, file tak dikenal 404, isi DB menggantikan file di halaman & PDF, HTML mentah di-escape. Semua tes, typecheck, build lulus.
- Halaman Panduan menampilkan teks & screenshot terbaru; PDF 3 role ter-generate.
