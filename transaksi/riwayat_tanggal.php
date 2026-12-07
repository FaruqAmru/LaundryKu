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
    'SELECT id, kode_transaksi, nama_customer, layanan, total_harga, status_laundry, tanggal
     FROM transaksi WHERE tanggal >= ? AND tanggal < DATE_ADD(?, INTERVAL 1 DAY)'
);
$stmt->execute([$dari, $sampai]);
$pesanan = $stmt->fetchAll();
foreach ($pesanan as &$row) {
    $row['arsip'] = false;
}
unset($row);

$arsipStmt = $pdo->prepare(
    'SELECT kode_transaksi, tanggal, total_harga
     FROM pemasukan_arsip WHERE tanggal >= ? AND tanggal < DATE_ADD(?, INTERVAL 1 DAY)'
);
$arsipStmt->execute([$dari, $sampai]);
foreach ($arsipStmt->fetchAll() as $row) {
    $pesanan[] = [
        'id' => null,
        'kode_transaksi' => $row['kode_transaksi'],
        'nama_customer' => 'Data pelanggan telah diarsipkan',
        'layanan' => 'Rincian pesanan telah dihapus',
        'total_harga' => $row['total_harga'],
        'status_laundry' => 'Selesai / diambil',
        'tanggal' => $row['tanggal'],
        'arsip' => true,
    ];
}
usort($pesanan, static fn($a, $b) => strcmp($b['tanggal'], $a['tanggal']));
$jumlahPesanan = count($pesanan);
$totalNilai = array_sum(array_map(static fn($row) => (float) $row['total_harga'], $pesanan));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Transaksi - LaundryKu</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261207-date-recap">
</head>
<body>
<?php $menuAktif = 'data'; include '../includes/navigation.php'; ?>
<main class="container">
    <header class="page-heading">
        <div><span class="eyebrow">REKAP TRANSAKSI</span><h1>Riwayat pesanan</h1><p>Daftar transaksi pada rentang tanggal yang dipilih.</p></div>
        <a class="back-link" href="../dashboard.php">← Kembali ke Dashboard</a>
    </header>

    <?php if ($pesanTanggal !== ''): ?><div class="notice notice-error" role="alert"><span class="notice-icon">!</span><div><p><?= e($pesanTanggal) ?></p></div></div><?php endif; ?>

    <form class="history-date-form" method="get" action="riwayat_tanggal.php">
        <div><label for="rekap-dari">Dari tanggal</label><input id="rekap-dari" type="date" name="tanggal_dari" value="<?= e($dari) ?>" required></div>
        <div><label for="rekap-sampai">Sampai tanggal</label><input id="rekap-sampai" type="date" name="tanggal_sampai" value="<?= e($sampai) ?>" required></div>
        <button type="submit">Tampilkan rekap</button>
    </form>

    <div class="history-summary">
        <article><span>Rentang tanggal</span><strong><?= e($tanggalDari->format('d M Y')) ?> – <?= e($tanggalSampai->format('d M Y')) ?></strong></article>
        <article><span>Jumlah transaksi</span><strong><?= $jumlahPesanan ?></strong></article>
        <article><span>Total seluruh transaksi</span><strong>Rp<?= number_format($totalNilai, 0, ',', '.') ?></strong></article>
    </div>

    <div class="section-heading results-heading"><div><span class="eyebrow">DAFTAR TRANSAKSI</span><h2><?= $jumlahPesanan ?> pesanan</h2></div></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Kode</th><th>Pelanggan</th><th>Layanan</th><th>Total</th><th>Status</th><th>Tanggal</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($pesanan as $row): ?>
                <tr>
                    <td><strong><?= e($row['kode_transaksi']) ?></strong></td>
                    <td><?= e($row['nama_customer']) ?></td>
                    <td><?= e($row['layanan']) ?></td>
                    <td>Rp<?= number_format($row['total_harga'], 0, ',', '.') ?></td>
                    <td><span class="order-status"><?= e($row['status_laundry']) ?></span></td>
                    <td><?= e($row['tanggal']) ?></td>
                    <td><?php if ($row['arsip']): ?><span class="muted-cell">Arsip</span><?php else: ?><a class="text-link" href="detail.php?id=<?= (int) $row['id'] ?>">Buka →</a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$pesanan): ?><tr><td colspan="7" class="empty-state">Tidak ada transaksi pada rentang tanggal ini.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
</body>
</html>
