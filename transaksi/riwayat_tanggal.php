<?php
require '../config/koneksi.php';
require '../config/auth.php';
wajib_login();

$hariIni = new DateTimeImmutable('today');
$parseTanggal = static function ($nilai): ?DateTimeImmutable {
    if (!is_string($nilai) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai)) {
        return null;
    }
    $tanggal = DateTimeImmutable::createFromFormat('!Y-m-d', $nilai);
    return $tanggal && $tanggal->format('Y-m-d') === $nilai ? $tanggal : null;
};
$tanggalDari = $parseTanggal($_GET['tanggal_dari'] ?? '') ?? $hariIni->modify('-6 days');
$tanggalSampai = $parseTanggal($_GET['tanggal_sampai'] ?? '') ?? $hariIni;
$pesanTanggal = '';
if ($tanggalDari > $tanggalSampai) {
    $tanggalDari = $tanggalSampai->modify('-6 days');
    $pesanTanggal = 'Tanggal awal harus sama dengan atau sebelum tanggal akhir. Rentang 7 hari terakhir ditampilkan.';
}
$dari = $tanggalDari->format('Y-m-d');
$sampai = $tanggalSampai->format('Y-m-d');

$stmt = $pdo->prepare(
    "SELECT p.id_pesanan, p.kode_transaksi, pl.nama AS nama_customer,
            COALESCE(GROUP_CONCAT(DISTINCT CONCAT('Laundry ', l.jenis_layanan) ORDER BY l.jenis_layanan SEPARATOR ' + '), '-') AS layanan,
            p.total_harga, p.status_pengerjaan, p.tanggal_masuk
     FROM pesanan p
     JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
     LEFT JOIN detail_pesanan dp ON dp.id_pesanan = p.id_pesanan
     LEFT JOIN layanan l ON l.id_layanan = dp.id_layanan
     WHERE p.tanggal_masuk >= ? AND p.tanggal_masuk < DATE_ADD(?, INTERVAL 1 DAY)
     GROUP BY p.id_pesanan, p.kode_transaksi, pl.nama, p.total_harga, p.status_pengerjaan, p.tanggal_masuk
     ORDER BY p.tanggal_masuk DESC, p.id_pesanan DESC"
);
$stmt->execute([$dari, $sampai]);
$pesanan = $stmt->fetchAll();

$jumlahPesanan = count($pesanan);
$totalNilai = array_sum(array_map(static fn($row) => (float) $row['total_harga'], $pesanan));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Transaksi - LaundryKu</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261209-tester-responsive">
</head>
<body>
<?php $menuAktif = 'laporan'; include '../includes/navigation.php'; ?>
<main class="container">
    <header class="page-heading">
        <div><span class="eyebrow">REKAP TRANSAKSI</span><h1>Riwayat pesanan</h1><p>Daftar transaksi pada rentang tanggal yang dipilih.</p></div>
        <a class="back-link" href="../dashboard.php">← Kembali ke Dashboard</a>
    </header>

    <?php if ($pesanTanggal !== ''): ?><div class="notice notice-error" role="alert"><span class="notice-icon">!</span><div><p><?= e($pesanTanggal) ?></p></div></div><?php endif; ?>

    <form class="history-date-form" method="get" action="riwayat_tanggal.php">
        <div><label for="rekap-dari">Dari tanggal</label><input id="rekap-dari" type="date" name="tanggal_dari" value="<?= e($dari) ?>" required></div>
        <div><label for="rekap-sampai">Sampai tanggal</label><input id="rekap-sampai" type="date" name="tanggal_sampai" value="<?= e($sampai) ?>" required></div>
        <button type="submit">Tampilkan laporan</button>
    </form>

    <div class="history-summary">
        <article><span>Rentang tanggal</span><strong><?= e($tanggalDari->format('d M Y')) ?> – <?= e($tanggalSampai->format('d M Y')) ?></strong></article>
        <article><span>Jumlah transaksi</span><strong><?= $jumlahPesanan ?></strong></article>
        <article><span>Total seluruh transaksi</span><strong>Rp<?= number_format($totalNilai, 0, ',', '.') ?></strong></article>
    </div>

    <div class="section-heading results-heading"><div><span class="eyebrow">DAFTAR TRANSAKSI</span><h2><?= $jumlahPesanan ?> pesanan</h2></div></div>
    <div class="table-wrap">
        <table class="history-table">
            <thead><tr><th>Kode</th><th>Customer</th><th>Layanan</th><th>Total</th><th>Status</th><th>Tanggal Masuk</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($pesanan as $row): ?>
                <tr>
                    <td data-label="Kode"><strong><?= e($row['kode_transaksi']) ?></strong></td>
                    <td data-label="Pelanggan"><?= e($row['nama_customer']) ?></td>
                    <td data-label="Layanan"><?= e($row['layanan']) ?></td>
                    <td data-label="Total">Rp<?= number_format((float) $row['total_harga'], 0, ',', '.') ?></td>
                    <td data-label="Status"><span class="order-status"><?= e($row['status_pengerjaan']) ?></span></td>
                    <td data-label="Tanggal Masuk"><?= e($row['tanggal_masuk']) ?></td>
                    <td data-label="Aksi"><a class="action-box" href="detail.php?id=<?= (int) $row['id_pesanan'] ?>">Buka →</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$pesanan): ?><tr><td colspan="7" class="empty-state">Tidak ada transaksi pada rentang tanggal ini.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
</body>
</html>
