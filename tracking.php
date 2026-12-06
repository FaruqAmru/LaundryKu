<?php
require 'config/koneksi.php';
require 'config/auth.php';
require 'config/whatsapp.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$token = $_GET['t'] ?? '';

if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    http_response_code(404);
    die("Link tracking tidak valid.");
}

$stmt = $pdo->prepare(
    "SELECT t.*, u.no_whatsapp AS no_whatsapp_admin
     FROM transaksi t LEFT JOIN users u ON u.id = t.dibuat_oleh
     WHERE t.token_tracking = ?
     LIMIT 1"
);

$stmt->execute([$token]);
$data = $stmt->fetch();

if (!$data) {
    http_response_code(404);
    die("Pesanan tidak ditemukan. Pesanan yang selesai dihapus otomatis setelah 7 hari.");
}
$isSatuan = strpos($data['layanan'], 'Laundry Satuan') === 0;
$stmtDetail = $pdo->prepare('SELECT layanan, nama_item, jumlah, satuan, harga_satuan, subtotal FROM transaksi_detail WHERE transaksi_id = ? ORDER BY id');
$stmtDetail->execute([$data['id']]);
$rincian = $stmtDetail->fetchAll();
$nomorAdmin = $data['no_whatsapp_admin'] ?: '08132226904';
$waAdmin = tautan_whatsapp($nomorAdmin, 'Halo admin LaundryKu, saya ingin bertanya tentang pesanan ' . $data['kode_transaksi'] . '.');
$hapusPada = null;
if (in_array($data['status_laundry'], ['Selesai', 'Diambil'], true)) {
    $stmtHapus = $pdo->prepare(
        "SELECT DATE_ADD(MAX(tanggal), INTERVAL 7 DAY)
         FROM status_riwayat
         WHERE transaksi_id = ? AND status = ?"
    );
    $stmtHapus->execute([$data['id'], $data['status_laundry']]);
    $hapusPada = $stmtHapus->fetchColumn();
}

$riwayat = $pdo->prepare(
    "SELECT status, catatan, tanggal
     FROM status_riwayat
     WHERE transaksi_id = ?
     ORDER BY id ASC"
);

$riwayat->execute([$data['id']]);
$logs = $riwayat->fetchAll();

$steps = [
    'Diterima',
    'Menunggu',
    'Di Proses',
    'Selesai',
    'Diambil'
];

$posisi = array_search(
    $data['status_laundry'],
    $steps,
    true
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta http-equiv="refresh" content="30">

    <title>Tracking LaundryKu</title>

    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<div class="container tracking-box">

    <h1>LaundryKu</h1>

    <p>Pantau proses laundry Anda secara online.</p>

    <div class="tracking-info">

        <p>Kode Transaksi</p>

        <h2><?= e($data['kode_transaksi']) ?></h2>

        <p>Nama: <?= e($data['nama_customer']) ?></p>

        <p>Layanan:</p>
        <?php if ($rincian): foreach ($rincian as $item): ?>
            <p><strong><?= e($item['layanan']) ?><?= $item['layanan'] === 'Laundry Satuan' ? ' — ' . e($item['nama_item']) : '' ?></strong>: <?= rtrim(rtrim(number_format($item['jumlah'], 2, ',', '.'), '0'), ',') ?> <?= e($item['satuan']) ?> × Rp<?= number_format($item['harga_satuan'], 0, ',', '.') ?> = Rp<?= number_format($item['subtotal'], 0, ',', '.') ?></p>
        <?php endforeach; else: ?>
            <p><?= e($data['layanan']) ?> — <?= $isSatuan ? number_format($data['berat'], 0, ',', '.') . ' pcs' : e($data['berat']) . ' kg' ?></p>
        <?php endif; ?>
        <p>Total: Rp<?= number_format($data['total_harga'], 0, ',', '.') ?></p>
        <p>Status saat ini: <strong><?= e($data['status_laundry']) ?></strong></p>

    </div>

    <hr>

    <?php if ($data['status_laundry'] === 'Diambil'): ?>
        <div class="notice notice-success" role="status">
            <span class="notice-icon">✓</span>
            <div><strong>Pesanan sudah diambil</strong><p>Status pesanan sudah final dan tidak dapat diperbarui lagi.</p></div>
        </div>
    <?php else: ?>
        <h2>Proses Laundry</h2>

        <div class="timeline">

        <?php foreach ($steps as $index => $step): ?>

            <div class="timeline-item">

                <div class="timeline-circle
                    <?= $index <= $posisi ? 'active' : '' ?>">
                    <?= $index <= $posisi ? '✓' : ($index + 1) ?>
                </div>

                <div>
                    <strong><?= e($step) ?></strong>

                    <?php if ($index === $posisi): ?>
                        <span class="current">Status Saat Ini</span>
                    <?php endif; ?>
                </div>

            </div>

        <?php endforeach; ?>

        </div>
    <?php endif; ?>

    <hr>

    <h2>Riwayat Perubahan</h2>

    <?php foreach ($logs as $log): ?>

        <div class="history-item">

            <strong><?= e($log['status']) ?></strong>

            <p><?= e($log['catatan']) ?></p>

            <small><?= e($log['tanggal']) ?></small>

        </div>

    <?php endforeach; ?>

    <p class="small">
        Halaman akan diperbaharui otomatis.
    </p>

    <?php if ($hapusPada): ?>
        <p class="expiry-notice">Pesanan selesai dan dijadwalkan untuk dihapus otomatis pada <?= e($hapusPada) ?>.</p>
    <?php endif; ?>

    <section class="tracking-contact">
        <div><strong>Butuh bantuan?</strong></div>
        <a class="whatsapp-button" href="<?= e($waAdmin) ?>" target="_blank" rel="noopener noreferrer">
            <svg class="whatsapp-logo" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="currentColor" d="M12.04 2a9.86 9.86 0 0 0-8.47 14.9L2.2 22l5.23-1.37A9.9 9.9 0 1 0 12.04 2Zm0 17.96a8.03 8.03 0 0 1-4.1-1.13l-.3-.18-3.1.81.83-3.02-.2-.31a8.04 8.04 0 1 1 6.87 3.83Zm4.42-6.02c-.24-.12-1.43-.7-1.65-.78-.22-.08-.38-.12-.54.12-.16.24-.62.78-.76.94-.14.16-.28.18-.52.06-.24-.12-1.01-.37-1.92-1.18-.71-.63-1.19-1.42-1.33-1.66-.14-.24-.01-.37.1-.49.11-.11.24-.28.36-.42.12-.14.16-.24.24-.4.08-.16.04-.3-.02-.42-.06-.12-.54-1.3-.74-1.78-.19-.46-.39-.4-.54-.4h-.46c-.16 0-.42.06-.64.3-.22.24-.84.82-.84 2s.86 2.32.98 2.48c.12.16 1.69 2.58 4.1 3.62.57.25 1.02.4 1.37.51.58.18 1.1.15 1.51.09.46-.07 1.43-.58 1.63-1.14.2-.56.2-1.04.14-1.14-.06-.1-.22-.16-.46-.28Z"/>
            </svg>
            WhatsApp ↗
        </a>
    </section>

</div>

</body>
</html>
