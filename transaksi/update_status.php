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
if (!$id) {
    header('Location: index.php');
    exit;
}

$status = $_POST['status'] ?? '';
$catatan = trim($_POST['catatan'] ?? '');
try {
    TransactionService::updateStatus($pdo, (int) $id, $status, $catatan, (int) $_SESSION['user_id']);
    $_SESSION['flash_status'] = [
        'type' => 'success',
        'message' => 'Pesanan sekarang berstatus ' . $status . '.'
    ];
} catch (RuntimeException $error) {
    $_SESSION['flash_status'] = [
        'type' => 'error',
        'message' => $error->getMessage()
    ];
} catch (Throwable $error) {
    error_log($error->getMessage());
    $_SESSION['flash_status'] = [
        'type' => 'error',
        'message' => 'Perubahan status gagal disimpan. Muat ulang detail pesanan dan coba lagi.'
    ];
}

header('Location: detail.php?id=' . (int) $id);
exit;
