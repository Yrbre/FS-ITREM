# Settings: Umum

Halaman **Settings > Umum** mengatur jadwal reminder dan memantau koneksi WhatsApp. Buka lewat ikon roda gigi di kanan atas atau menu **Settings** di sidebar.

![Settings Umum](/manual/img/settings-umum.png)

## Reminder & WhatsApp

1. **Jam pengecekan & pengiriman harian**: jam ITREM memeriksa item dan mengirim reminder setiap hari (zona Asia/Jakarta). Default 09:00.
2. **Interval reminder setelah expired (hari)**: jarak antar-reminder overdue, 1–30 hari. Nilai 1 = kirim setiap hari sampai dibayar atau di-stop.
3. **Pengiriman aktif**: saklar utama pengiriman WhatsApp.
4. Tekan **Simpan**.

> **Catatan:** Bila **Pengiriman aktif** dimatikan, pesan tetap dibuat dan menunggu di antrean. Begitu dinyalakan lagi, pesan yang tertahan dikirim.

> **Catatan:** Perubahan jam pengecekan berlaku mulai hari berikutnya bila jam baru sudah lewat hari ini.

## Status WhatsApp

Kartu **Status WhatsApp** menampilkan apakah server WhatsApp **Tersambung**, **Terputus**, atau **Belum dicek**, sejak kapan, dan kapan terakhir dicek. ITREM mengecek otomatis setiap 5 menit.

- **Cek sekarang**: mengecek koneksi saat itu juga.
- **Restart WhatsApp**: memuat ulang session WhatsApp di server memakai login tersimpan (biasanya 10–60 detik, paling lama sekitar 2 menit). Pesan yang antre tetap aman.

Bila status **Terputus**:

1. Pastikan server WhatsApp (wwebjs-api) berjalan.
2. Tekan **Restart WhatsApp**, lalu **Restart WhatsApp** di kotak konfirmasi.
3. Bila diminta, scan QR dari HP yang dipakai untuk akun WhatsApp ITREM.
4. Tekan **Cek sekarang** sampai status **Tersambung**.

Saat WhatsApp terputus, ITREM mengirim email peringatan ke alamat di `WHATSAPP_ALERT_EMAILS`, lalu mengingatkan lagi paling sering setiap 6 jam selama masih terputus.

## ID grup & email penerima

**ID grup WhatsApp** (tujuan reminder) dan **Email penerima peringatan** hanya ditampilkan di sini. Keduanya diatur di file `.env` server (`WHATSAPP_GROUP_ID`, `WHATSAPP_ALERT_EMAILS`), bukan dari aplikasi. Lihat Lampiran Teknis.

Bila belum diatur, tampil peringatan "… belum diatur di .env".

## Pesan uji

- **Kirim pesan uji**: mengirim satu pesan ke grup WhatsApp saat itu juga (tidak ikut batas 5 pesan/menit dan tidak dicatat di Log Reminder).
- **Kirim email uji**: mengirim email ke penerima peringatan untuk memastikan pengaturan email benar.

Hasilnya tampil sebagai notifikasi di pojok layar. Bila gagal, pesan error menjelaskan penyebabnya.
