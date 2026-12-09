# Pertanyaan Umum & Masalah

## Reminder tidak masuk ke grup WhatsApp

- Lihat lonceng di kanan atas: apakah ada pesan **Gagal** atau WhatsApp **Terputus**?
- Buka **Log Reminder**: status **Queued** lama berarti pesan masih menunggu antrean; **Failed** berarti gagal (baca pesan error-nya).
- Pastikan item tidak berstatus **Stopped** dan jadwalnya benar di detail item.
- Hubungi Admin. Admin bisa memeriksa **Settings > Umum** (Pengiriman aktif, Status WhatsApp) dan mengirim ulang pesan gagal.

## Kenapa hanya satu reminder yang terkirim padahal beberapa jadwal sudah lewat?

Itu disengaja. Bila beberapa jadwal terlewat sekaligus, ITREM hanya mengirim satu pesan dari jadwal terdekat; sisanya dicatat "dilewati" agar grup tidak dibanjiri pesan.

## Pesan datang terlambat beberapa menit

ITREM mengirim maksimal 5 pesan per menit agar akun WhatsApp aman. Bila banyak item jatuh tempo di hari yang sama, pesan dikirim bergiliran.

## Item sudah dibayar tetapi reminder overdue masih dikirim

Pembayaran belum dicatat. Buka detail item dan pakai **Bayar & Perpanjang** (Admin/Staff). Reminder periode lama berhenti setelah tanggal expired bergeser.

## Tombol Bayar & Perpanjang tidak ada

- Item berstatus **Stopped**: aktifkan kembali dulu.
- Akun Anda berrole Manager: hanya Admin dan Staff yang bisa mencatat pembayaran.

## Salah mengisi pembayaran

Hubungi Admin untuk mengoreksi atau menghapus pembayaran. Ingat, mengubah atau menghapus pembayaran tidak mengubah tanggal expired item.

## Bukti bayar terhapus tidak sengaja

Buka panel **Bukti bayar** pembayaran tersebut, buka **Backup (dihapus)**, lalu tekan **Pulihkan**. Bisa dilakukan sampai 30 hari setelah dihapus.

## Unggah bukti bayar ditolak

Hanya file **PDF** atau **JPG** dengan ukuran maksimal **5 MB per file**. Kompres atau ubah format file terlebih dahulu.

## Export Excel menolak karena "Data terlalu banyak"

Satu export maksimal 10.000 baris. Tambahkan filter (mis. tahun atau kategori) lalu export lagi.

## Tidak bisa login

- Pakai **NIK** dan password Bausec, bukan password lama ITREM.
- Muncul peringatan "Password Anda masih sama dengan NIK": segera ganti password di Bausec.
- Login ditahan setelah 5 kali salah dalam satu menit: tunggu satu menit lalu coba lagi.

## "NIK atau password salah."

Pesan ini muncul untuk beberapa sebab, dan ITREM sengaja tidak menyebutkan yang mana:

- NIK atau password salah. Periksa kembali, atau minta pengelola Bausec mengatur ulang password Anda.
- Akun Bausec Anda belum diberi akses ke aplikasi **IT-REM**.
- Akun Anda sudah dihapus di ITREM (**Settings > User**).

Bila NIK dan password sudah benar tetapi pesan ini tetap muncul, hubungi Admin ITREM. Admin bisa melihat sebab sebenarnya di log server.

## "Server login tidak bisa dihubungi"

ITREM tidak bisa menghubungi server Bausec, sehingga belum ada yang bisa masuk. Coba lagi beberapa menit kemudian. Bila berlanjut, hubungi Admin/tim IT untuk memeriksa server Bausec dan pengaturan `BAUSEC_URL` (lihat Lampiran Teknis).

## Lupa password

Password dikelola di Bausec. Ganti atau atur ulang password lewat Bausec atau pengelolanya.

## Tiba-tiba keluar dari aplikasi

Sesi berakhir karena lama tidak dipakai. Masuk lagi.
