# Reminder WhatsApp & Log Reminder

## Cara reminder dikirim

1. Setiap hari pada **jam pengecekan** (default 09:00 WIB), ITREM memeriksa semua item yang tidak di-stop.
2. Item yang hari itu masuk jadwal H-n, atau sudah overdue sesuai interval, dibuatkan pesan reminder.
3. Pesan masuk antrean lalu dikirim ke **grup WhatsApp IT**, maksimal **5 pesan per menit** (sekitar satu pesan tiap 12 detik). Bila banyak item jatuh tempo bersamaan, pesan terakhir bisa tiba beberapa menit kemudian.

Isi pesan: nama item, kategori, vendor, tanggal expired dan sisa hari, PIC, status, pembayaran terakhir, dan tautan **Detail** ke halaman item.

> **Catatan:** Bila beberapa jadwal terlewat sekaligus (mis. server mati beberapa hari), hanya **satu** reminder dari jadwal terdekat yang dikirim. Jadwal lain dicatat "dilewati: catch-up".

> **Catatan:** Reminder overdue dikirim berulang sesuai interval (default setiap hari) sampai item dibayar lewat **Bayar & Perpanjang** atau di-stop.

## Log Reminder

Halaman **Log Reminder WhatsApp** mencatat setiap pesan reminder. Buka lewat lonceng di kanan atas, lalu **Lihat log**.

![Log Reminder](/manual/img/log-reminder.png)

1. Saring dengan **Status**, **Tipe**, atau rentang **Jadwal dari** / **Jadwal sampai**.
2. Tekan nama item untuk membuka detailnya.

Kolom tabel: **Item**, **Tipe**, **Jadwal Kirim**, **Status**, **Percobaan**, **Error**, dan **Terkirim**. Pesan error yang panjang dipotong dalam satu baris; arahkan kursor ke teks untuk membacanya utuh.

- Tekan judul kolom untuk mengurutkan naik (panah ke atas). Tekan lagi untuk urut turun (panah ke bawah). Kolom yang belum dipakai untuk mengurutkan menampilkan panah dua arah yang samar. Urutan berlaku untuk seluruh log dan tetap dipakai saat pindah halaman.
- Di HP, tekan salah satu tombol **Terbaru**, **Terlama**, atau **Nama** di atas daftar. **Nama** mengurutkan nama item A–Z; tekan lagi untuk Z–A (panah menunjukkan arahnya).
- Urutan bawaan: log yang terakhir dicatat lebih dulu.

| Status | Arti |
|---|---|
| **Queued** | Pesan dalam antrean, menunggu dikirim. |
| **Sent** | Pesan terkirim ke grup. |
| **Failed** | Pesan gagal dikirim setelah dicoba ulang. Pesan error tampil di kolom **Error**. |
| **Cancelled** | Pesan dibatalkan, mis. jadwal dilewati (catch-up) atau item sudah dibayar/di-stop. |

| Tipe | Arti |
|---|---|
| **Scheduled** | Reminder jadwal H-n. |
| **Overdue** | Reminder setelah lewat tanggal expired. |

Pesan uji dari Settings tidak dicatat di Log Reminder.

> **Catatan:** Pesan yang gagal dicoba ulang otomatis dengan jeda bertahap sampai 24 jam. Bila tetap gagal, status menjadi **Failed** dan hanya Admin yang bisa mengirim ulang.
