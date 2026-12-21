<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';
require __DIR__ . '/../Services/TransactionService.php';

use LaundryKu\Backend\Services\TransactionService;

wajib_login();

$cari = trim($_GET['q'] ?? '');
$notifikasiCustomer = $_SESSION['flash_customer'] ?? null;
unset($_SESSION['flash_customer']);
$notifikasiHapus = $_SESSION['flash_hapus'] ?? null;
unset($_SESSION['flash_hapus']);
$status = $_GET['status'] ?? '';
$statusList = TransactionService::STATUS;
$where = [];
$parameter = [];

if ($cari !== '') {
    $where[] = '(p.kode_transaksi LIKE ? OR pl.nama LIKE ?)';
    $parameter[] = '%' . $cari . '%';
    $parameter[] = '%' . $cari . '%';
}
if (in_array($status, $statusList, true)) {
    $where[] = 'p.status_pengerjaan = ?';
    $parameter[] = $status;
} else {
    $status = '';
}
$kondisi = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$jumlahStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM pesanan p
     JOIN customer pl ON pl.id_customer = p.id_customer
     $kondisi"
);
$jumlahStmt->execute($parameter);
$jumlahHasil = (int) $jumlahStmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT p.id_pesanan, p.kode_transaksi, pl.nama AS nama_customer, pl.no_hp,
            COALESCE(GROUP_CONCAT(DISTINCT CONCAT('Laundry ', l.jenis_layanan) ORDER BY l.jenis_layanan SEPARATOR ' + '), '-') AS layanan,
            p.total_harga, p.status_pengerjaan, p.tanggal_masuk
     FROM pesanan p
     JOIN customer pl ON pl.id_customer = p.id_customer
     LEFT JOIN detail_pesanan dp ON dp.id_pesanan = p.id_pesanan
     LEFT JOIN layanan l ON l.id_layanan = dp.id_layanan
     $kondisi
     GROUP BY p.id_pesanan, p.kode_transaksi, pl.nama, pl.no_hp, p.total_harga, p.status_pengerjaan, p.tanggal_masuk
     ORDER BY p.tanggal_masuk DESC, p.id_pesanan DESC"
);
$stmt->execute($parameter);
$pesanan = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pesanan - LaundryKu</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261217-order-filter-actions">
</head>
<body>
<?php $menuAktif = 'data'; include '../includes/navigation.php'; ?>
<main class="container">
    <?php if ($notifikasiCustomer): ?><div class="notice notice-success" role="status"><span class="notice-icon">✓</span><div><strong>Pesanan diperbarui</strong><p><?= e($notifikasiCustomer) ?></p></div></div><?php endif; ?>
    <?php if ($notifikasiHapus): ?><div class="notice notice-<?= e($notifikasiHapus['type']) ?>" role="status"><span class="notice-icon"><?= $notifikasiHapus['type'] === 'success' ? '✓' : '!' ?></span><div><strong><?= $notifikasiHapus['type'] === 'success' ? 'Pesanan dihapus' : 'Pesanan belum dihapus' ?></strong><p><?= e($notifikasiHapus['message']) ?></p></div></div><?php endif; ?>
    <header class="page-heading">
        <div><span class="eyebrow">PENGELOLAAN</span><h1>Data pesanan</h1><p>Cari pesanan customer dan buka detail untuk memperbarui status.</p></div>
    </header>

    <form class="filter-form" id="order-search-form" method="GET" action="index.php">
        <div class="filter-search">
            <label for="q">Cari kode atau nama customer</label>
            <input id="q" type="search" name="q" value="<?= e($cari) ?>" placeholder="Contoh: LDY2026 atau Julia" aria-describedby="search-hint">
            <small id="search-hint" class="form-hint">Isi kode transaksi atau nama customer yang ingin dicari.</small>
        </div>
        <div class="filter-status">
            <label for="status">Filter status</label>
            <select id="status" name="status">
                <option value="">Semua status</option>
                <?php foreach ($statusList as $pilihan): ?>
                    <option value="<?= e($pilihan) ?>" <?= $status === $pilihan ? 'selected' : '' ?>><?= e(label_status_pengerjaan($pilihan)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit">Terapkan</button>
        <?php if ($cari !== '' || $status !== ''): ?><a class="back-link clear-filter" href="index.php">Hapus filter</a><?php endif; ?>
    </form>

    <div class="section-heading results-heading"><div><span class="eyebrow">HASIL</span><h2><?= $jumlahHasil ?> pesanan</h2></div></div>
    <div class="table-wrap">
        <table class="order-table">
            <thead><tr><th>Kode</th><th>Customer</th><th>Kontak</th><th>Layanan</th><th>Total</th><th>Status</th><th>Tanggal Masuk</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($pesanan as $row): ?>
                <tr>
                    <td data-label="Kode"><strong><?= e($row['kode_transaksi']) ?></strong></td>
                    <td data-label="Customer"><?= e($row['nama_customer']) ?></td>
                    <td data-label="Kontak">
                        <?php $wa = $row['no_hp'] ? tautan_whatsapp($row['no_hp'], 'Halo ' . $row['nama_customer'] . ', kami dari LaundryKu ingin menghubungi Anda terkait pesanan ' . $row['kode_transaksi'] . '.') : ''; ?>
                        <?php if ($wa): ?><a class="whatsapp-link" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer">WhatsApp ↗</a><?php else: ?><span class="muted-cell">Nomor belum ada</span><?php endif; ?>
                    </td>
                    <td data-label="Layanan"><?= e($row['layanan']) ?></td>
                    <td data-label="Total">Rp<?= number_format((float) $row['total_harga'], 0, ',', '.') ?></td>
                    <td data-label="Status"><span class="order-status"><?= e(label_status_pengerjaan($row['status_pengerjaan'])) ?></span></td>
                    <td data-label="Tanggal Masuk"><?= e($row['tanggal_masuk']) ?></td>
                    <td data-label="Aksi" class="row-actions"><a class="action-box" href="edit_customer.php?id=<?= (int) $row['id_pesanan'] ?>">Edit pesanan</a><a class="action-box" href="detail.php?id=<?= (int) $row['id_pesanan'] ?>">Detail →</a><form class="delete-order-form" action="hapus.php" method="POST" data-confirm="Hapus pesanan <?= e($row['kode_transaksi']) ?> atas nama <?= e($row['nama_customer']) ?>? Tindakan ini tidak dapat dibatalkan."><?php csrf_input(); ?><input type="hidden" name="id" value="<?= (int) $row['id_pesanan'] ?>"><button type="submit" class="delete-order-button action-delete">Hapus pesanan</button></form></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$pesanan): ?><tr><td colspan="8" class="empty-state">Tidak ada pesanan yang cocok dengan pencarian ini.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
<script>
const searchForm = document.getElementById('order-search-form');
document.querySelectorAll('.delete-order-form').forEach(form => form.addEventListener('submit', event => {
    if (!confirm(form.dataset.confirm)) event.preventDefault();
}));
const searchInput = document.getElementById('q');
const statusInput = document.getElementById('status');
searchForm.addEventListener('submit', (event) => {
    if (!searchInput.value.trim() && !statusInput.value) {
        event.preventDefault();
        searchInput.setCustomValidity('Isi kode transaksi atau nama customer yang ingin dicari.');
        searchInput.reportValidity();
    } else {
        searchInput.setCustomValidity('');
    }
});
searchInput.addEventListener('input', () => searchInput.setCustomValidity(''));
</script>
</body>
</html>
