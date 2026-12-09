# Items: Mengelola Kewajiban IT

Menu **Items** berisi semua kewajiban IT. Dari sini Anda menambah item, mengatur jadwal reminder, dan mengubah status item.

![Daftar Items](/manual/img/items.png)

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

## Menambah item

1. Di halaman Items, tekan **Add Item**.
2. Isi **Nama item**, pilih **Kategori** dan **PIC** (wajib).
3. Pilih **Vendor** dan **Departemen** bila ada.
4. Isi **Tanggal mulai** (boleh kosong) dan **Tanggal expired** (wajib).
5. Atur **Jadwal reminder** (lihat bagian berikut).
6. Isi **Catatan** bila perlu, lalu tekan **Simpan**.

![Form tambah item](/manual/img/item-form.png)

## Mengatur jadwal reminder (H-n)

Jadwal menentukan berapa hari sebelum expired reminder WhatsApp dikirim. Minimal satu jadwal.

1. Tekan tombol cepat **H-30**, **H-14**, **H-7**, **H-3**, atau **H-1**, atau
2. Ketik angka 0–365 di kotak **mis. 14**, lalu tekan **Tambah** (atau Enter).
3. Untuk menghapus jadwal, tekan tanda silang pada chip H-n.
4. Periksa **Preview tanggal kirim**: tanggal tiap jadwal dan kapan reminder overdue mulai dikirim. Tanggal yang dicoret sudah lewat.

> **Catatan:** Bila beberapa jadwal sudah lewat sekaligus (mis. item baru dibuat 5 hari sebelum expired dengan jadwal H-30, H-14, H-7, H-3), ITREM hanya mengirim **satu** reminder dari jadwal terdekat. Jadwal lainnya dicatat "dilewati" agar grup tidak menerima banyak pesan sekaligus.

Setelah tanggal expired lewat dan item belum dibayar, ITREM mengirim reminder **overdue** berulang sesuai interval di Settings (default setiap hari) sampai item dibayar atau di-stop.

## Detail item

Tekan tombol panah di ujung baris untuk membuka detail item. Di HP, tekan kartu item.

![Detail item](/manual/img/item-detail.png)

- **Info item**: vendor, PIC, departemen, tanggal mulai, tanggal expired, catatan.
- **Jadwal reminder**: tanggal kirim tiap H-n dan statusnya (menunggu, terkirim, gagal, dilewati).
- **Riwayat pembayaran**: pembayaran item ini beserta bukti bayarnya.
- **Log reminder**: 20 pesan reminder terakhir untuk item ini.

## Mengubah item

1. Buka detail item, tekan **Edit**.
2. Ubah data yang perlu, lalu tekan **Simpan**.

Status item dihitung ulang otomatis setelah disimpan.

## Menandai In Progress

Pakai bila perpanjangan sedang diurus (mis. menunggu PO atau transfer).

1. Buka detail item, tekan **Tandai In Progress**.
2. Tekan **Tandai In Progress** di kotak konfirmasi.

Untuk membatalkan, tekan **Batalkan In Progress**; status dihitung ulang dari tanggal expired.

> **Catatan:** Hanya item Active, Due Soon, atau Overdue yang bisa ditandai In Progress. Reminder **tetap dikirim** selama In Progress. Status In Progress lepas otomatis setelah Bayar & Perpanjang.

## Stop dan Aktifkan kembali reminder

Pakai **Stop reminder** bila item tidak perlu diingatkan lagi (mis. layanan berhenti dipakai).

1. Buka detail item, tekan **Stop reminder**.
2. Isi **Alasan** (wajib), lalu tekan **Stop reminder**.

![Stop reminder](/manual/img/item-stop.png)

Item berstatus **Stopped**, dan di detail item tampil kapan dan mengapa reminder di-stop.

Untuk menyalakan lagi:

1. Buka detail item, tekan **Aktifkan kembali**.
2. Tekan **Aktifkan kembali** di kotak konfirmasi.

Reminder dikirim lagi sesuai jadwal dan status dihitung ulang.

> **Catatan:** Item yang di-stop tidak bisa dibayar. Aktifkan kembali dulu bila ingin mencatat pembayaran.

## Menghapus item

1. Buka detail item, tekan **Hapus**.
2. Tekan **Hapus** di kotak konfirmasi.

> **Peringatan:** Item yang dihapus hilang dari daftar dan reminder-nya tidak dikirim lagi. Bila item hanya tidak perlu diingatkan, pakai **Stop reminder** agar riwayatnya tetap terlihat.
