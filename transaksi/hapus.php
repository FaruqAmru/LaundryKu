<?php
require '../config/koneksi.php';
require '../config/auth.php';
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
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT kode_transaksi FROM transaksi WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $kode = $stmt->fetchColumn();
    if ($kode === false) {
        throw new RuntimeException('Pesanan sudah tidak ditemukan.');
    }

    $hapus = $pdo->prepare('DELETE FROM transaksi WHERE id = ?');
    $hapus->execute([$id]);
    // Trigger pengarsipan otomatis berlaku untuk pesanan yang selesai. Koreksi
    // manual harus menghapus pesanan sekaligus nilai pemasukan palsunya.
    $arsip = $pdo->prepare('DELETE FROM pemasukan_arsip WHERE kode_transaksi = ?');
    $arsip->execute([$kode]);
    $pdo->commit();

    $_SESSION['flash_hapus'] = ['type' => 'success', 'message' => 'Pesanan ' . $kode . ' berhasil dihapus.'];
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($error->getMessage());
    $_SESSION['flash_hapus'] = ['type' => 'error', 'message' => $error instanceof RuntimeException ? $error->getMessage() : 'Pesanan gagal dihapus. Silakan coba lagi.'];
}

header('Location: index.php');
exit;
