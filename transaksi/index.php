<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';
wajib_login();

$cari = trim($_GET['q'] ?? '');
$notifikasiCustomer = $_SESSION['flash_customer'] ?? null;
unset($_SESSION['flash_customer']);
$notifikasiHapus = $_SESSION['flash_hapus'] ?? null;
unset($_SESSION['flash_hapus']);
$status = $_GET['status'] ?? '';
$statusList = ['Diterima', 'Menunggu', 'Di Proses', 'Selesai', 'Diambil'];
$where = [];
$parameter = [];

if ($cari !== '') {
    $where[] = '(kode_transaksi LIKE ? OR nama_customer LIKE ?)';
    $parameter[] = '%' . $cari . '%';
    $parameter[] = '%' . $cari . '%';
}
if (in_array($status, $statusList, true)) {
    $where[] = 'status_laundry = ?';
    $parameter[] = $status;
} else {
    $status = '';
}
$kondisi = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$jumlahStmt = $pdo->prepare("SELECT COUNT(*) FROM transaksi $kondisi");
$jumlahStmt->execute($parameter);
$jumlahHasil = (int) $jumlahStmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT id, kode_transaksi, nama_customer, no_hp, layanan, berat,
            total_harga, status_laundry, tanggal
     FROM transaksi $kondisi
     ORDER BY tanggal DESC, id DESC"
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
    <link rel="stylesheet" href="../assets/style.css?v=20261123-1">
</head>
<body>
<?php $menuAktif = 'data'; include '../includes/navigation.php'; ?>
<main class="container">
    <?php if ($notifikasiCustomer): ?><div class="notice notice-success" role="status"><span class="notice-icon">✓</span><div><strong>Data pelanggan diperbarui</strong><p><?= e($notifikasiCustomer) ?></p></div></div><?php endif; ?>
    <?php if ($notifikasiHapus): ?><div class="notice notice-<?= e($notifikasiHapus['type']) ?>" role="status"><span class="notice-icon"><?= $notifikasiHapus['type'] === 'success' ? '✓' : '!' ?></span><div><strong><?= $notifikasiHapus['type'] === 'success' ? 'Pesanan dihapus' : 'Pesanan belum dihapus' ?></strong><p><?= e($notifikasiHapus['message']) ?></p></div></div><?php endif; ?>
    <header class="page-heading">
        <div><span class="eyebrow">PENGELOLAAN</span><h1>Data pesanan</h1><p>Cari pesanan pelanggan dan buka detail untuk memperbarui status.</p></div>
    </header>

    <form class="filter-form" id="order-search-form" method="GET" action="index.php">
        <div class="filter-search">
            <label for="q">Cari kode atau nama pelanggan</label>
            <input id="q" type="search" name="q" value="<?= e($cari) ?>" placeholder="Contoh: LDY2026 atau Julia" aria-describedby="search-hint">
            <small id="search-hint" class="form-hint">Isi kode transaksi atau nama pelanggan yang ingin dicari.</small>
        </div>
        <div class="filter-status">
            <label for="status">Filter status</label>
            <select id="status" name="status">
                <option value="">Semua status</option>
                <?php foreach ($statusList as $pilihan): ?>
                    <option value="<?= e($pilihan) ?>" <?= $status === $pilihan ? 'selected' : '' ?>><?= e($pilihan) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit">Terapkan</button>
        <?php if ($cari !== '' || $status !== ''): ?><a class="clear-filter" href="index.php">Hapus filter</a><?php endif; ?>
    </form>

    <div class="section-heading results-heading"><div><span class="eyebrow">HASIL</span><h2><?= $jumlahHasil ?> pesanan</h2></div></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Kode</th><th>Pelanggan</th><th>Kontak</th><th>Layanan</th><th>Total</th><th>Status</th><th>Tanggal</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($pesanan as $row): ?>
                <tr>
                    <td><strong><?= e($row['kode_transaksi']) ?></strong></td>
                    <td><?= e($row['nama_customer']) ?></td>
                    <td>
                        <?php $wa = tautan_whatsapp($row['no_hp'], 'Halo ' . $row['nama_customer'] . ', kami dari LaundryKu ingin menghubungi Anda terkait pesanan ' . $row['kode_transaksi'] . '.'); ?>
                        <?php if ($wa): ?><a class="whatsapp-link" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer">WhatsApp ↗</a><?php else: ?><span class="muted-cell">Nomor belum ada</span><?php endif; ?>
                    </td>
                    <?php
                    $layananRingkas = $row['layanan'];
                    if (str_contains($row['layanan'], 'Laundry Kiloan') && str_contains($row['layanan'], 'Laundry Satuan')) {
                        $layananRingkas = 'Laundry Kiloan + Laundry Satuan';
                    } elseif (str_starts_with($row['layanan'], 'Laundry Satuan')) {
                        $layananRingkas = 'Laundry Satuan';
                    } elseif (str_starts_with($row['layanan'], 'Laundry Kiloan')) {
                        $layananRingkas = 'Laundry Kiloan';
                    }
                    ?>
                    <td><?= e($layananRingkas) ?></td>
                    <td>Rp<?= number_format($row['total_harga'], 0, ',', '.') ?></td>
                    <td><span class="order-status"><?= e($row['status_laundry']) ?></span></td>
                    <td><?= e($row['tanggal']) ?></td>
                    <td class="row-actions"><a class="text-link" href="edit_pelanggan.php?id=<?= (int) $row['id'] ?>">Edit pelanggan</a><a class="text-link" href="detail.php?id=<?= (int) $row['id'] ?>">Detail →</a><form class="delete-order-form" action="hapus.php" method="POST" data-confirm="Hapus pesanan <?= e($row['kode_transaksi']) ?> atas nama <?= e($row['nama_customer']) ?>? Tindakan ini tidak dapat dibatalkan."><?php csrf_input(); ?><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button type="submit" class="delete-order-button">Hapus pesanan</button></form></td>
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
        searchInput.setCustomValidity('Isi kode transaksi atau nama pelanggan yang ingin dicari.');
        searchInput.reportValidity();
    } else {
        searchInput.setCustomValidity('');
    }
});
searchInput.addEventListener('input', () => searchInput.setCustomValidity(''));
</script>
</body>
</html>
