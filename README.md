# Backend PHP LaundryKu

Folder ini menyimpan logika aplikasi (validasi, aturan bisnis, dan perubahan data). Halaman PHP di `auth/`, `transaksi/`, dan root menangani request serta merender tampilan; aksi penting meneruskan pekerjaan backend ke service.

## Komponen

- `Services/TransactionService.php`: validasi pembuatan pesanan, simpan transaksi dan riwayat awal dalam satu transaksi database, serta pembaruan status beserta riwayatnya.
- `Services/AuthService.php`: verifikasi login dan migrasi password akun lama ke hash.
- `../config/koneksi.php`: membuat koneksi PDO `$pdo` ke MySQL `laundryku`.
- `../config/auth.php`: session, pemeriksaan login, CSRF, dan helper escape HTML.
- `../database.sql`: definisi tabel awal.

## Alur request

```text
Browser/form
  -> transaksi/simpan.php (endpoint/controller PHP)
  -> backend/Services/TransactionService.php (validasi dan aturan bisnis)
  -> config/koneksi.php ($pdo / PDO)
  -> MySQL: transaksi, status_riwayat, pelanggan
  -> redirect ke halaman struk
```

Login mengikuti pola yang sama: `auth/proses_login.php` → `AuthService` → PDO → tabel `users`.

Service menerima koneksi PDO sebagai parameter. Dengan begitu aturan bisnis tidak membuat koneksi database sendiri dan bisa dipakai oleh endpoint lain tanpa menyalin query.