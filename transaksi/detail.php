<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';
require __DIR__ . '/../Services/TransactionService.php';

use LaundryKu\Backend\Services\TransactionService;

wajib_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    die("ID pesanan tidak valid.");
}

$stmt = $pdo->prepare(
    "SELECT p.*, pl.nama AS nama_customer, pl.no_hp, u.nama AS nama_admin
     FROM pesanan p
     JOIN customer pl ON pl.id_customer = p.id_customer
     JOIN users u ON u.id_user = p.id_user
     WHERE p.id_pesanan = ?"
);
$stmt->execute([$id]);

$data = $stmt->fetch();

if (!$data) {
    die("Pesanan tidak ditemukan.");
}
$notifikasi = $_SESSION['flash_status'] ?? null;
unset($_SESSION['flash_status']);
$notifikasiCustomer = $_SESSION['flash_customer'] ?? null;
unset($_SESSION['flash_customer']);

$stmtDetail = $pdo->prepare(
    "SELECT l.jenis_layanan, l.nama_layanan, l.satuan, dp.jumlah, dp.harga_satuan, dp.subtotal
     FROM detail_pesanan dp
     JOIN layanan l ON l.id_layanan = dp.id_layanan
     WHERE dp.id_pesanan = ?
     ORDER BY dp.id_detail ASC"
);
$stmtDetail->execute([$id]);
$rincian = $stmtDetail->fetchAll();

$waCustomer = $data['no_hp']
    ? tautan_whatsapp(
        $data['no_hp'],
        'Halo ' . $data['nama_customer'] . ', kami dari LaundryKu ingin menghubungi Anda terkait pesanan ' . $data['kode_transaksi'] . '.'
    )
    : '';

$status_list = TransactionService::STATUS;
$posisi = array_search($data['status_pengerjaan'], $status_list, true);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pesanan</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261209-tester-responsive">
</head>
<body>

<?php $menuAktif = 'data'; include '../includes/navigation.php'; ?>

<div class="container">

    <div class="breadcrumb"><a href="index.php">Data Pesanan</a><span>›</span><span>Detail <?= e($data['kode_transaksi']) ?></span></div>
    <header class="page-heading"><div><span class="eyebrow">RINCIAN PESANAN</span><h1>Detail pesanan</h1><p>Kelola status pengerjaan dan rincian layanan pesanan.</p></div></header>

    <?php if ($notifikasi): ?>
        <div class="notice notice-<?= e($notifikasi['type']) ?>" role="status">
            <span class="notice-icon"><?= $notifikasi['type'] === 'success' ? '✓' : '!' ?></span>
            <div><strong><?= $notifikasi['type'] === 'success' ? 'Status berhasil diperbarui' : 'Status belum berubah' ?></strong><p><?= e($notifikasi['message']) ?></p></div>
        </div>
    <?php endif; ?>
    <?php if ($notifikasiCustomer): ?><div class="notice notice-success" role="status"><span class="notice-icon">✓</span><div><strong>Pesanan diperbarui</strong><p><?= e($notifikasiCustomer) ?></p></div></div><?php endif; ?>

    <div class="detail-value">
        <div><span>Kode transaksi</span><strong><?= e($data['kode_transaksi']) ?></strong></div>
        <div><span>Customer</span><strong><?= e($data['nama_customer']) ?></strong></div>
        <div><span>Nomor HP</span><strong><?= !empty($data['no_hp']) ? e(format_nomor_wa_lokal($data['no_hp'])) : '—' ?><?php if ($waCustomer): ?><br><a class="whatsapp-link" href="<?= e($waCustomer) ?>" target="_blank" rel="noopener noreferrer">Hubungi di WhatsApp ↗</a><?php endif; ?><br><a class="text-link" href="edit_customer.php?id=<?= (int) $data['id_pesanan'] ?>">Edit customer &amp; layanan</a></strong></div>
        <div><span>Rincian layanan</span><strong><?php foreach ($rincian as $item): ?>Laundry <?= e($item['jenis_layanan']) ?><?= $item['jenis_layanan'] === 'Satuan' ? ' — ' . e($item['nama_layanan']) : '' ?>: <?= rtrim(rtrim(number_format((float) $item['jumlah'], 2, ',', '.'), '0'), ',') ?> <?= e($item['satuan']) ?> × Rp<?= number_format((float) $item['harga_satuan'], 0, ',', '.') ?> (Rp<?= number_format((float) $item['subtotal'], 0, ',', '.') ?>)<br><?php endforeach; ?></strong></div>
        <div><span>Total transaksi</span><strong>Rp<?= number_format((float) $data['total_harga'], 0, ',', '.') ?></strong></div>
        <div><span>Status saat ini</span><strong class="order-status"><?= e(label_status_pengerjaan($data['status_pengerjaan'])) ?></strong></div>
        <div><span>Tanggal masuk</span><strong><?= e($data['tanggal_masuk']) ?></strong></div>
        <div><span>Dicatat oleh</span><strong><?= e($data['nama_admin']) ?></strong></div>
    </div>

    <?php if ($data['status_pengerjaan'] === 'Diambil'): ?>
        <div class="notice notice-success" role="status"><span class="notice-icon">✓</span><div><strong>Pesanan sudah diambil</strong><p>Status pesanan sudah final dan tidak dapat diperbarui lagi.</p></div></div>
    <?php else: ?>
    <div class="status-update-card">

        <h2>Perbarui proses laundry</h2>
        <p>Pilih tahap baru setelah prosesnya benar-benar berubah.</p>

        <form action="update_status.php" method="POST" id="form-status">
            <?php csrf_input(); ?>

            <input type="hidden" name="id" value="<?= (int) $data['id_pesanan'] ?>">

            <label for="status-pesanan">Pilih status berikutnya</label>
            <select name="status" id="status-pesanan" data-current="<?= e($data['status_pengerjaan']) ?>" required>
                <?php foreach ($status_list as $s): ?>
                    <?php $urutanStatus = array_search($data['status_pengerjaan'], $status_list, true); ?>
                    <?php $urutanPilihan = array_search($s, $status_list, true); ?>
                    <option value="<?= e($s) ?>" <?= $urutanPilihan === $urutanStatus + 1 ? 'selected' : '' ?> <?= $urutanPilihan !== $urutanStatus + 1 ? 'disabled' : '' ?>><?= e(label_status_pengerjaan($s)) ?></option>
                <?php endforeach; ?>
            </select>

            <p class="form-hint" id="status-hint">Pilih status yang berbeda untuk mengaktifkan tombol.</p>
            <button type="submit" id="status-submit">Simpan perubahan</button>
        </form>
    </div>
    <?php endif; ?>

    <div class="section-heading"><div><span class="eyebrow">PROGRES PESANAN</span><h2>Tahap pengerjaan</h2></div></div>
    <div class="timeline">
        <?php foreach ($status_list as $index => $step): ?>
            <div class="timeline-item">
                <div class="timeline-circle <?= $posisi !== false && $index <= $posisi ? 'active' : '' ?>">
                    <?= $posisi !== false && $index <= $posisi ? '✓' : ($index + 1) ?>
                </div>
                <div>
                    <strong><?= e(label_status_pengerjaan($step)) ?></strong>
                    <?php if ($index === $posisi): ?>
                        <span class="current">Status Saat Ini</span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <br>

    <a href="cetak_struk.php?kode=<?= urlencode($data['kode_transaksi']) ?>">
        <button type="button">Cetak Struk</button>
    </a>

    <a class="back-link" href="index.php">← Kembali ke Data Pesanan</a>

</div>

<script>
const statusSelect = document.getElementById('status-pesanan');
if (statusSelect) {
    const statusButton = document.getElementById('status-submit');
    const statusHint = document.getElementById('status-hint');
    function sinkronkanStatus() {
        const berubah = statusSelect.value !== statusSelect.dataset.current;
        statusButton.disabled = !berubah;
        statusHint.textContent = berubah
            ? 'Status baru siap disimpan.'
            : 'Pilih status yang berbeda untuk mengaktifkan tombol.';
    }
    statusSelect.addEventListener('change', sinkronkanStatus);
    sinkronkanStatus();
}
</script>

</body>
</html>
