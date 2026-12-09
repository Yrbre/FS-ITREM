# Standar kerja proyek ITREM

## Memori proyek: `.claude/memory/`

Semua memori proyek disimpan di folder **`.claude/memory/`** di dalam proyek ini. Jangan pakai memori bawaan Claude Code (`~/.claude/projects/.../memory`) atau Basic Memory untuk proyek ini.

### Sebelum mulai bekerja
1. Baca `.claude/memory/MEMORY.md` (daftar isi, dimuat otomatis di bawah).
2. Baca `checkpoint-terakhir.md` untuk posisi kerja terakhir dan langkah berikutnya.
3. Baca file memori lain yang relevan dengan tugas (aturan, keputusan, hal terbuka) sebelum membuat rencana atau membagi tugas.
4. Bila memori menyebut file, fungsi, atau flag, pastikan masih ada di kode sebelum dipakai.

### Bila memori kosong atau belum ada
Jika folder `.claude/memory/` belum ada, kosong, atau `MEMORY.md` tidak ada, **buat dulu sebelum mengerjakan tugas** (tanpa perlu bertanya):
1. Buat folder `.claude/memory/` dan `MEMORY.md`.
2. Isi memori awal dari sumber yang ada: permintaan user di sesi ini, `plan/` (prd, erd, design, plan milestone), `README`, `composer.json`/`package.json`, dan `git log`. Minimal:
   - `user-profile.md` — bahasa, cara kerja, preferensi user
   - `aturan-kerja.md` — batasan (commit, `.env`, proses user, hapus data)
   - `stack-konvensi.md` — teknologi, pola kode, lokasi plan/dokumen
   - `hal-terbuka.md` — keputusan yang masih menunggu user
   - `checkpoint-terakhir.md` — posisi kerja saat ini & langkah berikutnya
3. Hanya tulis yang benar-benar diketahui; yang belum jelas tulis "belum diketahui", jangan mengarang.
4. Beri tahu user satu kalimat bahwa memori baru dibuat dan di mana.

### Selama & setelah bekerja
- **Satu fakta/keputusan = satu file** `.md` berformat:
  ```markdown
  ---
  name: <slug-kebab-case>
  description: <satu baris ringkasan>
  metadata:
    type: user | feedback | project | reference
  ---

  <isi; untuk feedback/project tambahkan **Why:** dan **How to apply:**. Tautkan memori lain dengan [[slug]].>
  ```
- Setiap file baru → tambah satu baris di `MEMORY.md`: `- [Judul](file.md) — ringkasan singkat`.
- Perbarui file yang sudah ada daripada membuat duplikat; hapus memori yang sudah tidak benar (dan barisnya di `MEMORY.md`).
- Tanggal ditulis absolut (mis. 2026-12-02), bukan "kemarin".
- **Akhir setiap putaran kerja** (dan saat user bilang selesai/berhenti): perbarui `checkpoint-terakhir.md` — apa yang selesai, file yang berubah, hasil tes/build, keputusan, hambatan, langkah berikutnya.
- Yang **tidak** disimpan: password, API key, token, isi `.env`, nominal uang, data pribadi; hal yang sudah tercatat di kode/git/plan.
- Hanya PM (sesi utama) yang **menulis** memori. Agen `backend`/`frontend` **membaca** `.claude/memory/` sebelum mulai (hanya baca) dan mengirim "Catatan untuk memori" di laporannya; PM yang menyimpan.

Folder `.claude/` di-ignore git, jadi memori tetap lokal di komputer ini.

@memory/MEMORY.md
