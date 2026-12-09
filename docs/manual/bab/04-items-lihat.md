# Items: Melihat dan Mencari

Menu **Items** berisi semua kewajiban IT. Sebagai Manager Anda bisa melihat, mencari, dan menyaring item, tetapi tidak menambah atau mengubahnya. Perubahan item dilakukan oleh Admin atau Staff.

![Daftar Items](/manual/img/items-manager.png)

## Mencari dan menyaring item

1. Buka menu **Items**.
2. Ketik di kotak **Cari item, vendor, PIC…**. Daftar langsung menyesuaikan.
3. Isi **Expired dari** / **Expired sampai** untuk menampilkan item yang expired dalam rentang tanggal itu.
4. Tekan **Reset** untuk menghapus pencarian dan filter. Tombol ini muncul bila ada pencarian atau filter yang terisi.

Kolom tabel: **Nama Item**, **Vendor**, **Kategori**, **Status**, **Tanggal Expired**, **Sisa Hari**, dan **PIC**. **Sisa Hari** adalah jumlah hari sampai tanggal expired; angka negatif berarti tanggal expired sudah lewat. Tanggal dan sisa hari berwarna merah bila sudah jatuh tempo dan kuning bila tinggal 7 hari atau kurang. Teks yang terlalu panjang dipotong; arahkan kursor ke teks untuk melihat isinya utuh.

## Mengurutkan daftar

- Tekan judul kolom untuk mengurutkan naik (panah ke atas). Tekan lagi untuk urut turun (panah ke bawah). Kolom yang belum dipakai untuk mengurutkan menampilkan panah dua arah yang samar.
- Urutan berlaku untuk seluruh data, bukan hanya halaman yang tampil, dan tetap dipakai saat pindah halaman atau mengubah pencarian.
- Urutan nama dan teks lain tidak membedakan huruf besar dan kecil (mis. "antivirus" dan "Antivirus" berdekatan).
- Di HP, daftar tampil sebagai kartu. Untuk mengurutkan, tekan salah satu tombol **Terbaru**, **Terlama**, atau **Nama** di atas daftar. **Nama** mengurutkan A–Z; tekan lagi untuk Z–A (panah menunjukkan arahnya).

Urutan bawaan: expired terdekat lebih dulu.

Satu halaman berisi 20 item. Pindah halaman dengan nomor halaman atau tombol panah di kanan bawah tabel. Jumlah semua item yang cocok tertulis di bawah judul **Items**.

## Detail item

Tekan tombol panah di ujung baris untuk membuka detail item. Di HP, tekan kartu item.

![Detail item (Manager)](/manual/img/item-detail-manager.png)

- **Info item**: vendor, PIC, departemen, tanggal mulai, tanggal expired, catatan.
- **Jadwal reminder**: kapan reminder dikirim (H-n = n hari sebelum expired) dan statusnya: menunggu, terkirim, gagal, atau dilewati.
- **Riwayat pembayaran**: pembayaran item ini. Tekan ikon klip di kolom **Bukti** untuk melihat bukti bayar.
- **Log reminder**: 20 pesan reminder terakhir untuk item ini.

Bila item berstatus **Stopped**, alasan dan waktu reminder di-stop tampil di atas info item.

## Membaca jadwal reminder

- Reminder dikirim pada tanggal tiap jadwal H-n.
- Bila beberapa jadwal sudah lewat sekaligus, hanya jadwal terdekat yang dikirim; sisanya berstatus "dilewati".
- Setelah tanggal expired lewat dan item belum dibayar, reminder **overdue** dikirim berulang (baris merah "Overdue: mulai …, tiap … hari") sampai item dibayar atau di-stop.
