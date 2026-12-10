<?php
require '../config/koneksi.php';
require '../config/auth.php';
require __DIR__ . '/../Services/TransactionService.php';

use LaundryKu\Backend\Services\TransactionService;

wajib_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}
cek_csrf();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    $_SESSION['flash_hapus'] = ['type' => 'error', 'message' => 'ID pesanan tidak valid.'];
    header('Location: index.php');
    exit;
}

try {
    $kode = TransactionService::deleteOrder($pdo, (int) $id);
    $_SESSION['flash_hapus'] = ['type' => 'success', 'message' => 'Pesanan ' . $kode . ' berhasil dihapus.'];
} catch (Throwable $error) {
    error_log($error->getMessage());
    $_SESSION['flash_hapus'] = [
        'type' => 'error',
        'message' => $error instanceof RuntimeException ? $error->getMessage() : 'Pesanan gagal dihapus. Silakan coba lagi.'
    ];
}

header('Location: index.php');
exit;
