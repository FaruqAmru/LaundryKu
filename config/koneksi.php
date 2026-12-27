<?php

// LOAD ENVIRONMENT VARIABLE
function getLaundryEnv(string $key): ?string
{
    $value = getenv($key);

    if ($value === false) {
        if (array_key_exists($key, $_ENV)) {
            $value = $_ENV[$key];
        } elseif (array_key_exists($key, $_SERVER)) {
            $value = $_SERVER[$key];
        } else {
            return null;
        }
    }

    return trim((string) $value);
}

// Lokasi .env berada di folder utama LaundryKu
$envFile = dirname(__DIR__) . '/file.env';

if (is_file($envFile) && is_readable($envFile)) {

    $envValues = parse_ini_file(
        $envFile,
        false,
        INI_SCANNER_RAW
    );

    if (is_array($envValues)) {
        foreach ($envValues as $key => $value) {

            // ENV dari hosting tetap diprioritaskan
            if (getLaundryEnv($key) === null) {
                putenv($key . '=' . $value);
                $_ENV[$key] = $value;
            }
        }
    }

} else {
    error_log('Laundry .env file not found: ' . $envFile);
}

// DATABASE CONFIGURATION

$host = getLaundryEnv('LAUNDRY_DB_HOST') ;
$port = getLaundryEnv('LAUNDRY_DB_PORT') ?: '3306';
$dbname = getLaundryEnv('LAUNDRY_DB_NAME') ;
$username = getLaundryEnv('LAUNDRY_DB_USER')  ;
$password = getLaundryEnv('LAUNDRY_DB_PASSWORD')  ;

// Password boleh kosong untuk Laragon
$requiredConfig = [
    'LAUNDRY_DB_HOST' => $host,
    'LAUNDRY_DB_NAME' => $dbname,
    'LAUNDRY_DB_USER' => $username,
    'LAUNDRY_DB_PASSWORD' => $password
];

foreach ($requiredConfig as $key => $value) {

    if ($value === null) {
        error_log("Missing environment variable: " . $key);

        http_response_code(500);
        die('Konfigurasi database belum lengkap. Periksa environment variable.');
    }
}

// PDO CONNECTION

try {

    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {

    error_log('Laundry database error: ' . $e->getMessage());

    http_response_code(500);
    die('Koneksi database gagal. Periksa konfigurasi database.');

}



// Tolak tabel lama yang namanya sama sebelum CREATE IF NOT EXISTS menyamarkan konflik skema.
$primaryKeys = [
    'users' => 'id_user',
    'customer' => 'id_customer',
    'layanan' => 'id_layanan',
    'pesanan' => 'id_pesanan',
    'detail_pesanan' => 'id_detail',
];
$tableCheck = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
);
$columnCheck = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
);
foreach ($primaryKeys as $table => $primaryKey) {
    $tableCheck->execute([$table]);
    if ((int) $tableCheck->fetchColumn() === 0) {
        continue;
    }
    $columnCheck->execute([$table, $primaryKey]);
    if ((int) $columnCheck->fetchColumn() === 0) {
        http_response_code(500);
        die('Struktur database belum sesuai dengan proyek Tester. Ekspor database lama sebagai cadangan, lalu migrasikan ke database.sql proyek ini.');
    }
}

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

// Pastikan 5 tabel inti 3NF tersedia pada instalasi baru.
$pdo->exec("CREATE TABLE IF NOT EXISTS users (
    id_user INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin') NOT NULL DEFAULT 'admin',
    no_whatsapp VARCHAR(20) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS customer (
    id_customer INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    no_hp VARCHAR(20) NULL,
    diperbarui_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_customer_nama_hp (nama, no_hp)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS layanan (
    id_layanan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama_layanan VARCHAR(100) NOT NULL,
    jenis_layanan ENUM('Kiloan','Satuan') NOT NULL,
    harga DECIMAL(12,2) NOT NULL,
    satuan VARCHAR(20) NOT NULL,
    status_aktif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS pesanan (
    id_pesanan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_transaksi VARCHAR(40) NOT NULL UNIQUE,
    token_tracking CHAR(64) NOT NULL UNIQUE,
    id_customer INT UNSIGNED NOT NULL,
    id_user INT UNSIGNED NOT NULL,
    tanggal_masuk DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    total_harga DECIMAL(12,2) NOT NULL,
    status_pengerjaan ENUM('Diterima','Menunggu','Diproses','Selesai','Diambil') NOT NULL DEFAULT 'Diterima',
    CONSTRAINT fk_pesanan_customer FOREIGN KEY (id_customer) REFERENCES customer(id_customer) ON DELETE RESTRICT,
    CONSTRAINT fk_pesanan_user FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE RESTRICT,
    INDEX idx_pesanan_status (status_pengerjaan, tanggal_masuk)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS detail_pesanan (
    id_detail INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_pesanan INT UNSIGNED NOT NULL,
    id_layanan INT UNSIGNED NOT NULL,
    jumlah DECIMAL(8,2) NOT NULL,
    harga_satuan DECIMAL(12,2) NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL,
    CONSTRAINT fk_detail_pesanan FOREIGN KEY (id_pesanan) REFERENCES pesanan(id_pesanan) ON DELETE CASCADE,
    CONSTRAINT fk_detail_layanan FOREIGN KEY (id_layanan) REFERENCES layanan(id_layanan) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Isi data layanan bawaan jika tabel layanan masih kosong.
if ((int) $pdo->query('SELECT COUNT(*) FROM layanan')->fetchColumn() === 0) {
    $seedLayanan = $pdo->prepare(
        'INSERT INTO layanan (nama_layanan, jenis_layanan, harga, satuan, status_aktif) VALUES (?, ?, ?, ?, 1)'
    );
    $daftarAwal = [
        ['Laundry Kiloan', 'Kiloan', 7000.00, 'kg'],
        ['Kaos / T-shirt', 'Satuan', 10000.00, 'pcs'],
        ['Kemeja / Blouse / Polo', 'Satuan', 15000.00, 'pcs'],
        ['Celana panjang / pendek', 'Satuan', 15000.00, 'pcs'],
        ['Batik / Sweater / Hoodie', 'Satuan', 25000.00, 'pcs'],
        ['Jaket / Jas / Blazer', 'Satuan', 35000.00, 'pcs'],
        ['Handuk', 'Satuan', 15000.00, 'pcs'],
        ['Sprei', 'Satuan', 25000.00, 'pcs'],
        ['Bed cover', 'Satuan', 50000.00, 'pcs'],
    ];
    foreach ($daftarAwal as $item) {
        $seedLayanan->execute($item);
    }
}
