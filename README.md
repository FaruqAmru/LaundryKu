# Backend PHP LaundryKu

Folder ini menyimpan logika aplikasi (validasi, aturan bisnis, dan perubahan data) dengan struktur basis data relasional **3NF** (5 tabel: `users`, `pelanggan`, `layanan`, `pesanan`, `detail_pesanan`). Halaman PHP di `auth/`, `transaksi/`, dan root menangani request serta merender tampilan; aksi penting meneruskan pekerjaan backend ke service.

## Komponen

- `Services/TransactionService.php`: validasi pembuatan pesanan, simpan `pesanan` dan `detail_pesanan` (serta pelanggan baru jika ada) dalam satu transaksi database, pembaruan pesanan, penghapusan pesanan, serta pembaruan `status_pengerjaan`.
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
  -> MySQL (3NF): users, pelanggan, layanan, pesanan, detail_pesanan
  -> redirect ke halaman struk
```

Login mengikuti pola yang sama: `auth/proses_login.php` → `AuthService` → PDO → tabel `users`.

Service menerima koneksi PDO sebagai parameter. Dengan begitu aturan bisnis tidak membuat koneksi database sendiri dan bisa dipakai oleh endpoint lain tanpa menyalin query.

## Instalasi database

Impor `database.sql` untuk instalasi baru. Aplikasi ini mengikuti skema Tester: `users`, `pelanggan`, `layanan`, `pesanan`, dan `detail_pesanan`. Jika database `laundryku` yang ada masih memakai tabel `transaksi`, `status_riwayat`, atau `transaksi_detail`, ekspor cadangan dan migrasikan datanya sebelum dipakai; jangan menimpa tabel lama dengan impor instalasi baru. Pemeriksaan skema di `config/koneksi.php` akan menampilkan pesan jika struktur yang tersambung belum cocok.

Riwayat transaksi tetap dibuka dari formulir rentang tanggal di Dashboard dan tampil pada halaman tersendiri. Halaman tersebut tidak ditambahkan ke menu navigasi utama.
