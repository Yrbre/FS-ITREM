# Settings: User

Halaman **Settings > User** untuk melihat dan mengatur akun pengguna ITREM.

![Settings User](/manual/img/settings-user.png)

Kolom tabel: **Nama**, **Email**, **Role**, **Departemen**, dan **Telepon**. Tekan judul kolom untuk mengurutkan naik (panah ke atas); tekan lagi untuk urut turun (panah ke bawah). Kolom Telepon tidak bisa diurutkan. Urutan nama dan email tidak membedakan huruf besar dan kecil. Urutan bawaan: nama A–Z. Di HP, tekan salah satu tombol **Terbaru**, **Terlama**, atau **Nama** di atas daftar. **Nama** mengurutkan A–Z; tekan lagi untuk Z–A (panah menunjukkan arahnya).

## Dari mana user berasal

User tidak ditambahkan dari ITREM. Akun dibuat otomatis saat seseorang pertama kali masuk dengan akun **Bausec** yang punya akses ke aplikasi **IT-REM**. ITREM mengenali user hanya dari **NIK**: bila NIK itu belum ada di ITREM, akun baru dibuat. Setiap kali user masuk, **Nama**, **Email**, dan **Role** diperbarui dari Bausec.

Role mengikuti role user di Bausec untuk aplikasi IT-REM:

| Role di Bausec | Role di ITREM |
|---|---|
| `IT-admin` | Admin |
| `Manager` | Manager |
| Role lain | Staff |

Untuk menambah user atau mengganti role-nya, minta pengelola Bausec mengatur akses IT-REM user tersebut. Perubahan berlaku saat user masuk berikutnya.

## Mengubah No. HP atau Departemen

1. Tekan ikon pensil (**Edit**) pada baris user.
2. Ubah **Departemen** atau **Telepon** (No. HP). Nama, email, dan role hanya ditampilkan.
3. Tekan **Simpan**.

![Form user](/manual/img/user-form.png)

## Menghapus (memblokir) user

1. Tekan ikon tempat sampah (**Hapus**) pada baris user.
2. Tekan **Hapus** di kotak konfirmasi.

User yang dihapus tidak bisa masuk ke ITREM lagi, walaupun akun Bausec-nya masih punya akses IT-REM. Saat mencoba masuk, ia hanya melihat pesan "NIK atau password salah.". Namanya tetap tampil di item dan pembayaran lama.

> **Catatan:** Anda tidak bisa menghapus akun Anda sendiri.
