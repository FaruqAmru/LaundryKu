CREATE DATABASE IF NOT EXISTS laundryku;
USE laundryku;

CREATE TABLE IF NOT EXISTS users (
    id_user INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin') NOT NULL DEFAULT 'admin',
    no_whatsapp VARCHAR(20) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pelanggan (
    id_pelanggan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    no_hp VARCHAR(20) NULL,
    alamat TEXT NULL,
    diperbarui_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_pelanggan_nama_hp (nama, no_hp)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS layanan (
    id_layanan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama_layanan VARCHAR(100) NOT NULL,
    jenis_layanan ENUM('Kiloan','Satuan') NOT NULL,
    harga DECIMAL(12,2) NOT NULL,
    satuan VARCHAR(20) NOT NULL,
    status_aktif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pesanan (
    id_pesanan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_transaksi VARCHAR(40) NOT NULL UNIQUE,
    token_tracking CHAR(64) NOT NULL UNIQUE,
    id_pelanggan INT UNSIGNED NOT NULL,
    id_user INT UNSIGNED NOT NULL,
    tanggal_masuk DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estimasi_selesai DATETIME NULL,
    total_harga DECIMAL(12,2) NOT NULL,
    status_pengerjaan ENUM('Diterima','Menunggu','Di Proses','Selesai','Diambil') NOT NULL DEFAULT 'Diterima',
    CONSTRAINT fk_pesanan_pelanggan FOREIGN KEY (id_pelanggan) REFERENCES pelanggan(id_pelanggan) ON DELETE RESTRICT,
    CONSTRAINT fk_pesanan_user FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE RESTRICT,
    INDEX idx_pesanan_status (status_pengerjaan, tanggal_masuk)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS detail_pesanan (
    id_detail INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_pesanan INT UNSIGNED NOT NULL,
    id_layanan INT UNSIGNED NOT NULL,
    jumlah DECIMAL(8,2) NOT NULL,
    harga_satuan DECIMAL(12,2) NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL,
    CONSTRAINT fk_detail_pesanan FOREIGN KEY (id_pesanan) REFERENCES pesanan(id_pesanan) ON DELETE CASCADE,
    CONSTRAINT fk_detail_layanan FOREIGN KEY (id_layanan) REFERENCES layanan(id_layanan) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO layanan (nama_layanan, jenis_layanan, harga, satuan, status_aktif)
SELECT * FROM (
    SELECT 'Laundry Kiloan' AS nama_layanan, 'Kiloan' AS jenis_layanan, 7000.00 AS harga, 'kg' AS satuan, 1 AS status_aktif
    UNION ALL SELECT 'Kaos / T-shirt', 'Satuan', 10000.00, 'pcs', 1
    UNION ALL SELECT 'Kemeja / Blouse / Polo', 'Satuan', 15000.00, 'pcs', 1
    UNION ALL SELECT 'Celana panjang / pendek', 'Satuan', 15000.00, 'pcs', 1
    UNION ALL SELECT 'Batik / Sweater / Hoodie', 'Satuan', 25000.00, 'pcs', 1
    UNION ALL SELECT 'Jaket / Jas / Blazer', 'Satuan', 35000.00, 'pcs', 1
    UNION ALL SELECT 'Handuk', 'Satuan', 15000.00, 'pcs', 1
    UNION ALL SELECT 'Sprei', 'Satuan', 25000.00, 'pcs', 1
    UNION ALL SELECT 'Bed cover', 'Satuan', 50000.00, 'pcs', 1
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM layanan LIMIT 1);
