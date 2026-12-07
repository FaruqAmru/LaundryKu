<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';
require __DIR__ . '/../Services/TransactionService.php';

use LaundryKu\Backend\Services\TransactionService;

wajib_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: tambah.php');
    exit;
}
cek_csrf();

try {
    $kode = TransactionService::create($pdo, $_POST, (int) $_SESSION['user_id']);
    header('Location: cetak_struk.php?kode=' . urlencode($kode));
    exit;
} catch (RuntimeException $error) {
    http_response_code(422);
    exit(e($error->getMessage()));
} catch (Throwable $error) {
    error_log($error->getMessage());
    http_response_code(500);
    exit('Transaksi gagal disimpan. Periksa koneksi dan tabel transaksi di database.');
}
