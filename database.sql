CREATE DATABASE IF NOT EXISTS laundryku;
USE laundryku;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin') NOT NULL,
    no_whatsapp VARCHAR(20) NULL
);

-- Terapkan juga jika tabel users sudah ada dari instalasi sebelumnya.
UPDATE users SET role = 'admin' WHERE role = 'owner';
ALTER TABLE users MODIFY role ENUM('admin') NOT NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS no_whatsapp VARCHAR(20) NULL AFTER role;

CREATE TABLE IF NOT EXISTS transaksi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_transaksi VARCHAR(40) NOT NULL UNIQUE,
    token_tracking CHAR(64) NOT NULL UNIQUE,
    nama_customer VARCHAR(100) NOT NULL,
    no_hp VARCHAR(20),
    layanan VARCHAR(100) NOT NULL,
    berat DECIMAL(8,2) NOT NULL,
    harga_per_kg DECIMAL(12,2) NOT NULL,
    total_harga DECIMAL(12,2) NOT NULL,
    status_laundry VARCHAR(30) NOT NULL DEFAULT 'Diterima',
    tanggal DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    dibuat_oleh INT NOT NULL,

    FOREIGN KEY (dibuat_oleh)
    REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS status_riwayat (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaksi_id INT NOT NULL,
    status VARCHAR(30) NOT NULL,
    catatan VARCHAR(255),
    diubah_oleh INT NOT NULL,
    tanggal DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (transaksi_id)
    REFERENCES transaksi(id)
    ON DELETE CASCADE,

    FOREIGN KEY (diubah_oleh)
    REFERENCES users(id)
);

-- Rincian layanan dalam satu pesanan (kiloan dan/atau beberapa jenis satuan).
CREATE TABLE IF NOT EXISTS transaksi_detail (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaksi_id INT NOT NULL,
    layanan VARCHAR(30) NOT NULL,
    nama_item VARCHAR(100) NOT NULL,
    jumlah DECIMAL(8,2) NOT NULL,
    satuan VARCHAR(10) NOT NULL,
    harga_satuan DECIMAL(12,2) NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL,
    FOREIGN KEY (transaksi_id) REFERENCES transaksi(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Menyimpan angka pemasukan tanpa data pelanggan ketika pesanan lama dihapus.
CREATE TABLE IF NOT EXISTS pemasukan_arsip (
    kode_transaksi VARCHAR(40) PRIMARY KEY,
    tanggal DATETIME NOT NULL,
    total_harga DECIMAL(12,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pelanggan (
    no_hp VARCHAR(20) PRIMARY KEY,
    nama_customer VARCHAR(100) NOT NULL,
    diperbarui_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bersihkan pesanan setelah status akhir berumur 7 hari.
CREATE EVENT IF NOT EXISTS laundryku_hapus_pesanan_7_hari
ON SCHEDULE EVERY 10 MINUTE
DO DELETE FROM transaksi
WHERE status_laundry IN ('Selesai', 'Diambil')
  AND (SELECT MAX(sr.tanggal)
       FROM status_riwayat sr
       WHERE sr.transaksi_id = transaksi.id
         AND sr.status = transaksi.status_laundry)
      <= DATE_SUB(NOW(), INTERVAL 7 DAY);
