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

Pilih database tujuan yang sudah dibuat, lalu impor `database.sql` hanya untuk database instalasi baru. Aplikasi menggunakan tabel `users`, `customer`, `layanan`, `pesanan`, dan `detail_pesanan`. Jika database lama menggunakan skema berbeda, buat cadangan dan siapkan migrasi yang sesuai dengan skema aktual terlebih dahulu; jangan menimpa atau menjalankan skrip migrasi yang belum tersedia. File `database_migrasi_customer.sql` dan `database_migrasi_hapus_alamat_estimasi.sql` tidak disertakan dalam proyek ini.

Riwayat transaksi dibuka melalui menu `Laporan` atau tombol `Lihat Laporan` di Dashboard dan tampil pada halaman tersendiri. Rentang tanggal dipilih di halaman laporan.

Jika database yang sudah ada masih memakai nilai status `Di Proses`, pilih database yang benar, cadangkan database, lalu jalankan `database_migrasi_status_diproses.sql` satu kali agar nilai lama berubah menjadi `Diproses`.

## Persiapan hosting

1. Gunakan hosting Apache dengan PHP 8.1 atau lebih baru dan ekstensi `pdo_mysql`, `mbstring`, dan `gd`. Buat database MySQL serta user khusus aplikasi dengan hak akses secukupnya.
2. Unggah folder proyek ke document root dan pastikan `.htaccess` aktif. File SQL, dokumentasi, Composer, serta direktori `config`, `Services`, `includes`, dan `vendor` diblokir dari akses web langsung oleh `.htaccess`.
3. Atur variabel lingkungan PHP melalui panel hosting:
   - `LAUNDRY_DB_HOST`: host MySQL dari provider.
   - `LAUNDRY_DB_PORT`: port MySQL (umumnya `3306`).
   - `LAUNDRY_DB_NAME`: nama database.
   - `LAUNDRY_DB_USER`: user database.
   - `LAUNDRY_DB_PASSWORD`: password user database.
   - `LAUNDRY_PUBLIC_URL`: URL publik HTTPS aplikasi, misalnya `https://laundry.example.com`, untuk tautan tracking dan QR pada struk.
4. Pilih database baru itu di phpMyAdmin sebelum mengimpor `database.sql`. Buka aplikasi dan buat akun admin pertama. Pendaftaran dinonaktifkan secara default; untuk langkah ini saja, set `LAUNDRY_ALLOW_ADMIN_REGISTRATION=true`, buat akun, lalu segera ubah ke `false` atau hapus variabel tersebut.
5. Pastikan HTTPS aktif, login berhasil, lalu uji pembuatan pesanan, cetak struk/QR, dan halaman tracking dari jaringan luar.

Nilai database bawaan di `config/koneksi.php` hanya untuk pengembangan lokal Laragon. Untuk hosting, gunakan variabel lingkungan di atas dan jangan menyimpan kredensial produksi dalam file proyek.
