# Bayar & Perpanjang

Setelah kewajiban dibayar di luar aplikasi, catat pembayarannya di ITREM. Tanggal expired item bergeser ke periode baru dan reminder mengikuti tanggal baru tersebut.

## Mencatat pembayaran

1. Buka detail item, tekan **Bayar & Perpanjang**.
2. Periksa ringkasan di atas form: **Expired saat ini** dan **Pembayaran terakhir**.
3. Isi **Periode bulan** dan **Periode tahun** (terisi otomatis dari tanggal expired saat ini).
4. Isi **Nomor invoice** dari vendor.
5. Isi **Tanggal bayar** (default hari ini).
6. Isi **Tanggal expired baru**. Tanggal ini harus setelah tanggal expired saat ini.
7. Isi **Catatan** bila perlu (mis. nomor PO).
8. Lampirkan **Bukti bayar** bila ada (lihat bagian berikut).
9. Periksa **Jadwal reminder** untuk periode baru; ubah bila perlu.
10. Tekan **Simpan pembayaran**.

![Form Bayar & Perpanjang](/manual/img/bayar.png)

Setelah disimpan:

- tanggal expired item berubah menjadi tanggal expired baru,
- status In Progress (bila ada) dilepas dan status dihitung ulang,
- reminder periode lama yang belum terkirim dibatalkan otomatis.

> **Catatan:** Satu periode (bulan + tahun) hanya bisa dibayar sekali per item. Bila periode sudah tercatat, muncul pesan error beserta tautan **Lihat pembayaran**.

> **Catatan:** Tombol Bayar & Perpanjang tidak muncul untuk item yang di-stop. Aktifkan kembali reminder-nya dulu.

## Melampirkan bukti bayar

1. Di bagian **Bukti bayar**, pilih satu atau beberapa file.
2. Format yang diterima: **PDF** atau **JPG**, maksimal **5 MB per file**, maksimal 10 file sekali unggah.
3. File yang tidak sesuai langsung ditandai dan tidak ikut diunggah.

Bukti bayar juga bisa ditambahkan nanti dari halaman Pembayaran atau Riwayat pembayaran di detail item.

> **Peringatan:** Bila penyimpanan bukti bayar sedang tidak bisa diakses, pembayaran tetap tercatat tetapi file tidak tersimpan. Tambahkan lagi file-nya dari riwayat pembayaran.
