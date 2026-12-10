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
    "SELECT p.*, pl.nama AS nama_customer, u.no_whatsapp AS no_whatsapp_admin
     FROM pesanan p
     JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
     LEFT JOIN users u ON u.id_user = p.id_user
     WHERE p.token_tracking = ?
     LIMIT 1"
);

$stmt->execute([$token]);
$data = $stmt->fetch();

if (!$data) {
    http_response_code(404);
    die("Pesanan tidak ditemukan.");
}

$stmtDetail = $pdo->prepare(
    "SELECT l.jenis_layanan, l.nama_layanan, l.satuan, dp.jumlah, dp.harga_satuan, dp.subtotal
     FROM detail_pesanan dp
     JOIN layanan l ON l.id_layanan = dp.id_layanan
     WHERE dp.id_pesanan = ?
     ORDER BY dp.id_detail ASC"
);
$stmtDetail->execute([$data['id_pesanan']]);
$rincian = $stmtDetail->fetchAll();

$nomorAdmin = $data['no_whatsapp_admin'] ?: '08132226904';
$waAdmin = tautan_whatsapp($nomorAdmin, 'Halo admin LaundryKu, saya ingin bertanya tentang pesanan ' . $data['kode_transaksi'] . '.');

$steps = [
    'Diterima',
    'Menunggu',
    'Di Proses',
    'Selesai',
    'Diambil'
];

$posisi = array_search(
    $data['status_pengerjaan'],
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

    <link rel="stylesheet" href="assets/style.css?v=20261209-tester-responsive">
</head>
<body>

<div class="container tracking-box">

    <h1>LaundryKu</h1>

    <p>Pantau proses laundry Anda secara online.</p>

    <div class="tracking-info">

        <p>Kode Transaksi</p>

        <h2><?= e($data['kode_transaksi']) ?></h2>

        <p>Nama: <?= e($data['nama_customer']) ?></p>
        <p>Tanggal masuk: <?= e($data['tanggal_masuk']) ?></p>
        <?php if (!empty($data['estimasi_selesai'])): ?>
            <p>Estimasi selesai: <?= e($data['estimasi_selesai']) ?></p>
        <?php endif; ?>

        <p>Layanan:</p>
        <?php foreach ($rincian as $item): ?>
            <p><strong>Laundry <?= e($item['jenis_layanan']) ?><?= $item['jenis_layanan'] === 'Satuan' ? ' — ' . e($item['nama_layanan']) : '' ?></strong>: <?= rtrim(rtrim(number_format((float) $item['jumlah'], 2, ',', '.'), '0'), ',') ?> <?= e($item['satuan']) ?> × Rp<?= number_format((float) $item['harga_satuan'], 0, ',', '.') ?> = Rp<?= number_format((float) $item['subtotal'], 0, ',', '.') ?></p>
        <?php endforeach; ?>
        <p>Total: Rp<?= number_format((float) $data['total_harga'], 0, ',', '.') ?></p>
        <p>Status saat ini: <strong><?= e($data['status_pengerjaan']) ?></strong></p>

    </div>

    <hr>

    <?php if ($data['status_pengerjaan'] === 'Diambil'): ?>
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
                    <?= $posisi !== false && $index <= $posisi ? 'active' : '' ?>">
                    <?= $posisi !== false && $index <= $posisi ? '✓' : ($index + 1) ?>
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

    <p class="small">
        Halaman akan diperbaharui otomatis.
    </p>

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
