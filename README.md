# Backend PHP LaundryKu

Folder ini menyimpan logika aplikasi (validasi, aturan bisnis, dan perubahan data) dengan struktur basis data relasional **3NF** (5 tabel: `users`, `customer`, `layanan`, `pesanan`, `detail_pesanan`). Halaman PHP di `auth/`, `transaksi/`, dan root menangani request serta merender tampilan; aksi penting meneruskan pekerjaan backend ke service.

## Komponen

- `Services/TransactionService.php`: validasi pembuatan pesanan, simpan `pesanan` dan `detail_pesanan` (serta customer baru jika ada) dalam satu transaksi database, pembaruan pesanan, penghapusan pesanan, serta pembaruan `status_pengerjaan`.
- `Services/AuthService.php`: verifikasi login dan migrasi password akun lama ke hash.
- `config/koneksi.php`: membuat koneksi PDO `$pdo` ke MySQL `laundryku` serta memastikan 5 tabel 3NF dan seed awal `layanan`.
- `config/auth.php`: session, pemeriksaan login, CSRF, dan helper escape HTML.
- `database.sql`: definisi 5 tabel 3NF dan data awal `layanan`.

## Alur request

```text
Browser/form
  -> transaksi/simpan.php (endpoint/controller PHP)
  -> Services/TransactionService.php (validasi dan aturan bisnis)
  -> config/koneksi.php ($pdo / PDO)
  -> MySQL (3NF): users, customer, layanan, pesanan, detail_pesanan
  -> redirect ke halaman struk
```

Login mengikuti pola yang sama: `auth/proses_login.php` → `AuthService` → PDO → tabel `users`.

Service menerima koneksi PDO sebagai parameter. Dengan begitu aturan bisnis tidak membuat koneksi database sendiri dan bisa dipakai oleh endpoint lain tanpa menyalin query.

## Instalasi database

Impor `database.sql` untuk instalasi baru. Untuk database yang masih memakai nama tabel dan kolom lama, buat cadangan lalu jalankan `database_migrasi_customer.sql` satu kali agar tabel, kolom, dan relasi berubah ke nama `customer` tanpa menghapus data. Aplikasi ini mengikuti skema Tester: `users`, `customer`, `layanan`, `pesanan`, dan `detail_pesanan`. Data customer hanya menyimpan nama dan nomor HP; pesanan tidak menyimpan alamat atau estimasi selesai. Jika database `laundryku` yang ada masih memakai tabel `transaksi`, `status_riwayat`, atau `transaksi_detail`, ekspor cadangan dan migrasikan datanya sebelum dipakai; jangan menimpa tabel lama dengan impor instalasi baru. Untuk database Tester lama, jalankan `database_migrasi_hapus_alamat_estimasi.sql` agar dua kolom yang tidak digunakan ikut dihapus. Pemeriksaan skema di `config/koneksi.php` akan menampilkan pesan jika struktur tabel intinya belum cocok.

Riwayat transaksi dibuka melalui menu `Laporan` atau tombol `Lihat Laporan` di Dashboard dan tampil pada halaman tersendiri. Rentang tanggal dipilih di halaman laporan.

Jika database yang sudah ada masih memakai nilai status `Di Proses`, cadangkan database lalu jalankan `database_migrasi_status_diproses.sql` satu kali agar nilai lama berubah menjadi `Diproses`.
