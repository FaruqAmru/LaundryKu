<?php

$host = "127.0.0.1";
$dbname = "laundryku";
$username = "root";
$password = "";

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    die("Koneksi database gagal. Periksa konfigurasi Laragon.");
}

// Struktur rincian layanan untuk pesanan kiloan dan satuan dalam satu transaksi.
// Dibuat otomatis agar instalasi database lama dapat langsung memakai form baru.
$pdo->exec("CREATE TABLE IF NOT EXISTS transaksi_detail (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaksi_id INT NOT NULL,
    layanan VARCHAR(30) NOT NULL,
    nama_item VARCHAR(100) NOT NULL,
    jumlah DECIMAL(8,2) NOT NULL,
    satuan VARCHAR(10) NOT NULL,
    harga_satuan DECIMAL(12,2) NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL,
    FOREIGN KEY (transaksi_id) REFERENCES transaksi(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Susun alamat aplikasi dari host yang sedang digunakan (mis. laundryku.test
// atau localhost/LaundryJos) agar redirect dan tautan tracking tetap sesuai.
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$scheme = $https ? 'https' : 'http';
$hostName = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$appRoot = preg_replace('#/(auth|transaksi)$#', '', $scriptDir);
$appRoot = rtrim($appRoot, '/');
define("BASE_URL", $scheme . '://' . $hostName . $appRoot);

// Atur LAUNDRY_PUBLIC_URL ke domain/tunnel publik agar QR tracking bisa
// dibuka dari jaringan mana pun. Contoh: https://laundry.example.com
$trackingBaseUrl = getenv('LAUNDRY_PUBLIC_URL');
define('TRACKING_BASE_URL', $trackingBaseUrl !== false && trim($trackingBaseUrl) !== ''
    ? rtrim(trim($trackingBaseUrl), '/')
    : BASE_URL);

// Pesanan yang telah mencapai status akhir dihapus 7 hari setelah status
// terakhirnya. MySQL Event Scheduler menangani penghapusan terjadwal; jika
// server tidak memberi izin untuk membuat event, jalankan pembersihan saat
// halaman aplikasi berikutnya dibuka.
$kondisiPesananSelesai = "status_laundry IN ('Selesai', 'Diambil')
    AND (SELECT MAX(sr.tanggal)
         FROM status_riwayat sr
         WHERE sr.transaksi_id = transaksi.id
           AND sr.status = transaksi.status_laundry)
        <= DATE_SUB(NOW(), INTERVAL 7 DAY)";
$hapusPesananSelesai = 'DELETE FROM transaksi WHERE ' . $kondisiPesananSelesai;

try {
    // Semua akun lama (termasuk owner) menjadi admin. Nomor WA tetap nullable
    // agar akun lama dapat mengisinya melalui halaman profil.
    $tipeRole = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'")->fetchColumn();
    if (strtolower((string) $tipeRole) !== "enum('admin')") {
        $pdo->exec("UPDATE users SET role = 'admin' WHERE role = 'owner'");
        $pdo->exec("ALTER TABLE users MODIFY role ENUM('admin') NOT NULL");
    }
    $kolomWhatsapp = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'no_whatsapp'")->fetchColumn();
    if (!(int) $kolomWhatsapp) {
        $pdo->exec('ALTER TABLE users ADD COLUMN no_whatsapp VARCHAR(20) NULL AFTER role');
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS pemasukan_arsip (
        kode_transaksi VARCHAR(40) PRIMARY KEY,
        tanggal DATETIME NOT NULL,
        total_harga DECIMAL(12,2) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS pelanggan (
        no_hp VARCHAR(20) PRIMARY KEY,
        nama_customer VARCHAR(100) NOT NULL,
        diperbarui_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Migrasikan status lama satu kali saja.
    $pdo->exec("CREATE TABLE IF NOT EXISTS laundryku_migrations (
        versi VARCHAR(100) PRIMARY KEY,
        dijalankan_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $migrasi = $pdo->prepare('INSERT IGNORE INTO laundryku_migrations (versi) VALUES (?)');
    $migrasi->execute(['status-pesanan-lima-tahap']);
    if ($migrasi->rowCount() > 0) {
        try {
            $pdo->beginTransaction();
            $pdo->exec("UPDATE transaksi SET status_laundry = CASE status_laundry
                WHEN 'Dikonfirmasi' THEN 'Menunggu'
                WHEN 'Dicuci' THEN 'Di Proses'
                WHEN 'Dikeringkan' THEN 'Di Proses'
                WHEN 'Disetrika' THEN 'Di Proses'
                WHEN 'Sudah Diambil' THEN 'Diambil'
                ELSE status_laundry END
                WHERE status_laundry IN ('Dikonfirmasi', 'Dicuci', 'Dikeringkan', 'Disetrika', 'Sudah Diambil')");
            $pdo->exec("UPDATE status_riwayat SET status = CASE status
                WHEN 'Dikonfirmasi' THEN 'Menunggu'
                WHEN 'Dicuci' THEN 'Di Proses'
                WHEN 'Dikeringkan' THEN 'Di Proses'
                WHEN 'Disetrika' THEN 'Di Proses'
                WHEN 'Sudah Diambil' THEN 'Diambil'
                ELSE status END
                WHERE status IN ('Dikonfirmasi', 'Dicuci', 'Dikeringkan', 'Disetrika', 'Sudah Diambil')");
            $pdo->commit();
        } catch (Throwable $migrationError) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $hapusPenanda = $pdo->prepare('DELETE FROM laundryku_migrations WHERE versi = ?');
            $hapusPenanda->execute(['status-pesanan-lima-tahap']);
            throw $migrationError;
        }
    }

    $cekTrigger = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TRIGGERS
         WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = ?'
    );
    $cekTrigger->execute(['laundryku_arsip_transaksi_sebelum_hapus']);
    if (!(int) $cekTrigger->fetchColumn()) {
        $pdo->exec("CREATE TRIGGER laundryku_arsip_transaksi_sebelum_hapus
            BEFORE DELETE ON transaksi FOR EACH ROW
            INSERT INTO pemasukan_arsip (kode_transaksi, tanggal, total_harga)
            VALUES (OLD.kode_transaksi, OLD.tanggal, OLD.total_harga)");
    }

    $scheduler = $pdo->query("SHOW VARIABLES LIKE 'event_scheduler'")->fetch();
    if ($scheduler && strtoupper($scheduler['Value']) !== 'ON') {
        try {
            $pdo->exec('SET GLOBAL event_scheduler = ON');
        } catch (PDOException $e) {
            // Pembersihan on-request di bawah tetap bekerja tanpa hak admin MySQL.
        }
    }

    $event = $pdo->query("SELECT EVENT_DEFINITION FROM information_schema.EVENTS
        WHERE EVENT_SCHEMA = DATABASE() AND EVENT_NAME = 'laundryku_hapus_pesanan_7_hari'")->fetchColumn();
    if ($event !== false && stripos((string) $event, "'Diambil'") === false) {
        $pdo->exec('DROP EVENT laundryku_hapus_pesanan_7_hari');
    }
    $pdo->exec("CREATE EVENT IF NOT EXISTS laundryku_hapus_pesanan_7_hari
        ON SCHEDULE EVERY 10 MINUTE
        DO $hapusPesananSelesai");
} catch (PDOException $e) {
    try {
        $pdo->beginTransaction();
        $pdo->exec("INSERT IGNORE INTO pemasukan_arsip (kode_transaksi, tanggal, total_harga)
            SELECT kode_transaksi, tanggal, total_harga FROM transaksi WHERE $kondisiPesananSelesai");
        $pdo->exec($hapusPesananSelesai);
        $pdo->commit();
    } catch (PDOException $cleanupError) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Pembersihan transaksi tertunda: ' . $cleanupError->getMessage());
    }
}

?>
