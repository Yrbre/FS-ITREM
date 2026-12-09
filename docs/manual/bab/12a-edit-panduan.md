# Mengedit Panduan

Admin bisa mengubah isi panduan ini langsung dari aplikasi, tanpa mengubah file di server. Hanya Admin yang melihat tombol edit.

## Membuka editor

1. Buka menu **Panduan** di sidebar.
2. Tekan **Edit panduan** di kanan atas, atau tekan ikon pensil di samping judul bab pada **Daftar isi** untuk langsung membuka bab itu.

![Edit panduan](/manual/img/edit-panduan.png)

## Mengubah isi bab

1. Pilih bab di daftar **Bab** sebelah kiri. Bab yang pernah diedit diberi tanda **Diedit**.
2. Ketik perubahan di kotak **Isi Markdown** (lihat cara menulis di bawah).
3. Periksa hasilnya di **Pratinjau** di sebelah kanan. Pratinjau diperbarui sendiri sesaat setelah Anda berhenti mengetik. Di HP, pindah antara **Teks** dan **Pratinjau** lewat tombol di atas editor.
4. Tekan **Simpan**. Tombol ini aktif bila ada perubahan.

Di bawah judul halaman tertulis kapan dan oleh siapa bab terakhir diedit.

> **Catatan:** Bila Anda pindah bab, menekan **Batal**, atau membuka menu lain sebelum menyimpan, muncul pertanyaan "Perubahan belum disimpan. Tinggalkan halaman ini?". Pilih batal untuk tetap di editor.

## Cara menulis

Isi panduan ditulis dalam format Markdown:

| Tulis | Hasil |
|---|---|
| `# Judul` | Judul bab (baris pertama, juga dipakai di Daftar isi) |
| `## Subjudul` | Subjudul |
| `1. Langkah` | Daftar bernomor |
| `- Poin` | Daftar berpoin |
| `**teks**` | Teks tebal |
| `> **Catatan:** …` | Kotak catatan |
| `![Keterangan](/manual/img/nama.png)` | Gambar yang sudah ada |

Kode HTML tidak dijalankan; HTML yang diketik tampil sebagai teks biasa. Gambar baru tidak bisa diunggah dari editor; pakai gambar yang sudah ada di panduan.

## Kembali ke isi bawaan

Bila hasil edit ingin dibatalkan seluruhnya:

1. Buka bab yang bertanda **Diedit**.
2. Tekan **Kembalikan ke bawaan**.
3. Tekan **Kembalikan** di kotak konfirmasi.

Bab memakai lagi isi bawaan dari aplikasi.

> **Catatan:** Satu bab bisa dipakai di panduan beberapa role (mis. bab Dashboard ada di panduan Admin, Staff, dan Manager). Perubahan berlaku untuk **semua role** yang memakai bab itu, dan file PDF (**Unduh PDF**) ikut memakai isi terbaru.
