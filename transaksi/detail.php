<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';

wajib_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    die("ID transaksi tidak valid.");
}

$stmt = $pdo->prepare(
    "SELECT * FROM transaksi WHERE id = ?"
);
$stmt->execute([$id]);

$data = $stmt->fetch();

if (!$data) {
    die("Transaksi tidak ditemukan.");
}
$notifikasi = $_SESSION['flash_status'] ?? null;
unset($_SESSION['flash_status']);
$notifikasiCustomer = $_SESSION['flash_customer'] ?? null;
unset($_SESSION['flash_customer']);
$isSatuan = strpos($data['layanan'], 'Laundry Satuan') === 0;
$stmtDetail = $pdo->prepare('SELECT layanan, nama_item, jumlah, satuan, harga_satuan, subtotal FROM transaksi_detail WHERE transaksi_id = ? ORDER BY id');
$stmtDetail->execute([$id]);
$rincian = $stmtDetail->fetchAll();
$unit = $isSatuan ? 'pcs' : 'kg';
$waPelanggan = tautan_whatsapp(
    $data['no_hp'],
    'Halo ' . $data['nama_customer'] . ', kami dari LaundryKu ingin menghubungi Anda terkait pesanan ' . $data['kode_transaksi'] . '.'
);

$riwayat = $pdo->prepare(
    "SELECT sr.*, u.nama
     FROM status_riwayat sr
     JOIN users u ON sr.diubah_oleh = u.id
     WHERE sr.transaksi_id = ?
     ORDER BY sr.id DESC"
);

$riwayat->execute([$id]);
$logs = $riwayat->fetchAll();

$status_list = [
    'Diterima',
    'Menunggu',
    'Di Proses',
    'Selesai',
    'Diambil'
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Transaksi</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261207-edit-services">
</head>
<body>

<?php $menuAktif = 'data'; include '../includes/navigation.php'; ?>

<div class="container">

    <div class="breadcrumb"><a href="index.php">Data Pesanan</a><span>›</span><span>Detail <?= e($data['kode_transaksi']) ?></span></div>
    <header class="page-heading"><div><span class="eyebrow">RINCIAN PESANAN</span><h1>Detail transaksi</h1><p>Kelola proses dan pantau riwayat status.</p></div></header>

    <?php if ($notifikasi): ?>
        <div class="notice notice-<?= e($notifikasi['type']) ?>" role="status">
            <span class="notice-icon"><?= $notifikasi['type'] === 'success' ? '✓' : '!' ?></span>
            <div><strong><?= $notifikasi['type'] === 'success' ? 'Status berhasil diperbarui' : 'Status belum berubah' ?></strong><p><?= e($notifikasi['message']) ?></p></div>
        </div>
    <?php endif; ?>
    <?php if ($notifikasiCustomer): ?><div class="notice notice-success" role="status"><span class="notice-icon">✓</span><div><strong>Data pelanggan diperbarui</strong><p><?= e($notifikasiCustomer) ?></p></div></div><?php endif; ?>

    <div class="detail-value">
        <div><span>Kode transaksi</span><strong><?= e($data['kode_transaksi']) ?></strong></div>
        <div><span>Pelanggan</span><strong><?= e($data['nama_customer']) ?></strong></div>
        <div><span>Nomor HP</span><strong><?= e($data['no_hp'] ? format_nomor_wa_lokal($data['no_hp']) : '—') ?><?php if ($waPelanggan): ?><br><a class="whatsapp-link" href="<?= e($waPelanggan) ?>" target="_blank" rel="noopener noreferrer">Hubungi di WhatsApp ↗</a><?php endif; ?><br><a class="text-link" href="edit_pelanggan.php?id=<?= (int) $data['id'] ?>">Edit data pelanggan</a></strong></div>
        <div><span>Rincian layanan</span><strong><?php if ($rincian): foreach ($rincian as $item): ?><?= e($item['layanan']) ?><?= $item['layanan'] === 'Laundry Satuan' ? ' — ' . e($item['nama_item']) : '' ?>: <?= rtrim(rtrim(number_format($item['jumlah'], 2, ',', '.'), '0'), ',') ?> <?= e($item['satuan']) ?> × Rp<?= number_format($item['harga_satuan'], 0, ',', '.') ?> (Rp<?= number_format($item['subtotal'], 0, ',', '.') ?>)<br><?php endforeach; else: ?><?= e($data['layanan']) ?> — <?= $isSatuan ? number_format($data['berat'], 0, ',', '.') . ' pcs' : e($data['berat']) . ' kg' ?><?php endif; ?></strong></div>
        <div><span>Total transaksi</span><strong>Rp<?= number_format($data['total_harga'], 0, ',', '.') ?></strong></div>
        <div><span>Status saat ini</span><strong class="order-status"><?= e($data['status_laundry']) ?></strong></div>
    </div>

    <?php if ($data['status_laundry'] === 'Diambil'): ?>
        <div class="notice notice-success" role="status"><span class="notice-icon">✓</span><div><strong>Pesanan sudah diambil</strong><p>Status pesanan sudah final dan tidak dapat diperbarui lagi.</p></div></div>
    <?php else: ?>
    <div class="status-update-card">

        <h2>Perbarui proses laundry</h2>
        <p>Pilih tahap baru setelah prosesnya benar-benar berubah.</p>

        <form action="update_status.php" method="POST" id="form-status">
            <?php csrf_input(); ?>

            <input type="hidden" name="id" value="<?= (int) $data['id'] ?>">

            <label for="status-pesanan">Pilih status berikutnya</label>
            <select name="status" id="status-pesanan" data-current="<?= e($data['status_laundry']) ?>" required>
                <?php foreach ($status_list as $s): ?>
                    <option value="<?= e($s) ?>" <?= $data['status_laundry'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                <?php endforeach; ?>
            </select>

            <label for="catatan-status">Catatan perubahan <span class="optional-label">(opsional)</span></label>
            <input id="catatan-status" type="text" name="catatan" maxlength="255" placeholder="Contoh: Pakaian mulai dicuci">

            <p class="form-hint" id="status-hint">Pilih status yang berbeda untuk mengaktifkan tombol.</p>
            <button type="submit" id="status-submit">Simpan perubahan</button>
        </form>
    </div>
    <?php endif; ?>

    <div class="section-heading"><div><span class="eyebrow">PERJALANAN PESANAN</span><h2>Riwayat status</h2></div></div>

    <?php foreach ($logs as $log): ?>
        <div class="history-item">
            <strong><?= e($log['status']) ?></strong>
            <p><?= e($log['catatan']) ?></p>
            <small>
                <?= e($log['tanggal']) ?>
                - <?= e($log['nama']) ?>
            </small>
        </div>
    <?php endforeach; ?>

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
