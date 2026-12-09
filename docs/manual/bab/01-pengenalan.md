# Pengenalan ITREM

## Apa itu ITREM

ITREM (IT Renewal & Reminder Management) adalah aplikasi internal Divisi IT untuk mencatat dan memantau kewajiban yang punya tanggal jatuh tempo: lisensi software, domain, SSL, hosting, garansi, kontrak maintenance, dan sejenisnya.

ITREM membantu tim:

- mencatat semua kewajiban IT di satu tempat,
- mengirim **reminder WhatsApp** otomatis ke grup IT sebelum dan sesudah tanggal expired,
- mencatat **pembayaran/perpanjangan** beserta bukti bayarnya,
- melihat item yang mendekati jatuh tempo atau sudah lewat.

> **Catatan:** ITREM bukan aplikasi akuntansi atau pembayaran. Pembayaran tetap dilakukan di luar aplikasi; ITREM hanya mencatatnya.

## Role pengguna

| Role | Bisa |
|---|---|
| **Admin** | Semua fitur, termasuk edit/hapus pembayaran, kirim ulang reminder gagal, Settings (pengaturan reminder, WhatsApp, user), dan mengedit Panduan. |
| **Staff** | Menambah, mengubah, dan menghapus item, Stop/Aktifkan kembali reminder, Bayar & Perpanjang. |
| **Manager** | Melihat semua data (Dashboard, Items, Pembayaran, Kalender, Log Reminder), export Excel, bukti bayar, dan Master Data. Tidak mengubah item. |

## Istilah penting

| Istilah | Arti |
|---|---|
| **Item** | Satu kewajiban IT yang punya tanggal expired, mis. "Domain perusahaan.co.id". |
| **Tanggal expired** | Tanggal item habis masa berlakunya / jatuh tempo. |
| **Jadwal H-n** | Kapan reminder dikirim, dihitung mundur dari tanggal expired. H-7 = 7 hari sebelum expired, H-0 = pada hari expired. |
| **Overdue** | Item yang sudah melewati tanggal expired dan belum dibayar. Reminder overdue dikirim berulang sesuai interval. |
| **PIC** | Penanggung jawab item (salah satu user ITREM). |
| **Bayar & Perpanjang** | Mencatat pembayaran sekaligus menggeser tanggal expired ke periode berikutnya. |
| **Bukti bayar** | File PDF/JPG (invoice, bukti transfer) yang dilampirkan ke pembayaran. |

## Status item

| Status | Arti |
|---|---|
| **Active** | Masih jauh dari tanggal expired. |
| **Due Soon** | Sudah masuk jadwal reminder pertama (H-n terbesar), mendekati expired. |
| **In Progress** | Perpanjangan sedang diproses (ditandai manual). Reminder tetap dikirim. |
| **Overdue** | Tanggal expired sudah tiba atau lewat, belum dibayar. |
| **Stopped** | Reminder dihentikan (mis. layanan tidak dipakai lagi). |

Status Active, Due Soon, dan Overdue dihitung otomatis setiap hari dari tanggal expired dan jadwal item.
