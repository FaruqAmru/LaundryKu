<?php
require 'config/koneksi.php';
require 'config/auth.php';

wajib_login();

$tanggalRekapAkhir = new DateTimeImmutable('today');
$tanggalRekapAwal = $tanggalRekapAkhir->modify('-6 days');

$ringkasan = $pdo->query(
    "SELECT
        COUNT(*) AS total_pesanan,
        SUM(status_pengerjaan NOT IN ('Selesai', 'Diambil')) AS sedang_diproses,
        SUM(status_pengerjaan IN ('Selesai', 'Diambil')) AS selesai,
        COALESCE(SUM(CASE WHEN DATE(tanggal_masuk) = CURDATE() THEN total_harga ELSE 0 END), 0) AS hari_ini,
        COALESCE(SUM(CASE WHEN YEAR(tanggal_masuk) = YEAR(CURDATE()) AND MONTH(tanggal_masuk) = MONTH(CURDATE()) THEN total_harga ELSE 0 END), 0) AS bulan_ini,
        COALESCE(SUM(CASE WHEN YEAR(tanggal_masuk) = YEAR(CURDATE()) THEN total_harga ELSE 0 END), 0) AS tahun_ini
     FROM pesanan"
)->fetch();

$transaksi = $pdo->query(
    "SELECT p.id_pesanan, p.kode_transaksi, pl.nama AS nama_customer,
            COALESCE(GROUP_CONCAT(DISTINCT CONCAT('Laundry ', l.jenis_layanan) ORDER BY l.jenis_layanan SEPARATOR ' + '), '-') AS layanan,
            p.total_harga, p.status_pengerjaan, p.tanggal_masuk
     FROM pesanan p
     JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
     LEFT JOIN detail_pesanan dp ON dp.id_pesanan = p.id_pesanan
     LEFT JOIN layanan l ON l.id_layanan = dp.id_layanan
     GROUP BY p.id_pesanan, p.kode_transaksi, pl.nama, p.total_harga, p.status_pengerjaan, p.tanggal_masuk
     ORDER BY p.tanggal_masuk DESC, p.id_pesanan DESC
     LIMIT 5"
)->fetchAll();

$harian = $pdo->query(
    "SELECT DATE(tanggal_masuk) AS hari, SUM(total_harga) AS total
     FROM pesanan
     WHERE tanggal_masuk >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY DATE(tanggal_masuk)"
)->fetchAll();
$nilaiHarian = [];
foreach ($harian as $baris) {
    $nilaiHarian[$baris['hari']] = (float) $baris['total'];
}
$grafikMingguan = [];
for ($mundur = 6; $mundur >= 0; $mundur--) {
    $hari = new DateTimeImmutable('-' . $mundur . ' days');
    $kunci = $hari->format('Y-m-d');
    $grafikMingguan[] = [
        'label' => $mundur === 0 ? 'Hari ini' : $hari->format('d/m'),
        'nilai' => $nilaiHarian[$kunci] ?? 0
    ];
}
$nilaiMaksimum = max(array_column($grafikMingguan, 'nilai')) ?: 1;
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard LaundryKu</title>
    <link rel="stylesheet" href="assets/style.css?v=20261209-tester-responsive">
</head>

<body>

    <?php $menuAktif = 'dashboard'; include 'includes/navigation.php'; ?>

    <div class="container">

        <header class="page-heading">
            <div><span class="eyebrow">DASHBOARD ADMIN</span><h1>Halo, <?= e($_SESSION['nama']) ?>!</h1><p>Ringkasan operasional laundry hari ini.</p></div>
        </header>

        <div class="section-heading"><div><span class="eyebrow">RINGKASAN PEMASUKAN</span><h2>Nilai transaksi</h2></div>
            <details class="date-recap-picker">
                <summary class="count-badge">Berdasarkan tanggal pesanan</summary>
                <form class="date-recap-form" method="get" action="transaksi/riwayat_tanggal.php">
                    <strong>Pilih rentang tanggal</strong>
                    <label for="tanggal-rekap-dari">Dari tanggal</label>
                    <input id="tanggal-rekap-dari" type="date" name="tanggal_dari" value="<?= e($tanggalRekapAwal->format('Y-m-d')) ?>" required>
                    <label for="tanggal-rekap-sampai">Sampai tanggal</label>
                    <input id="tanggal-rekap-sampai" type="date" name="tanggal_sampai" value="<?= e($tanggalRekapAkhir->format('Y-m-d')) ?>" required>
                    <button type="submit">Tampilkan rekap</button>
                </form>
            </details>
        </div>
        <div class="revenue-grid">
            <article class="revenue-card"><span>Hari ini</span><strong>Rp<?= number_format((float) $ringkasan['hari_ini'], 0, ',', '.') ?></strong><small>Nilai transaksi dibuat hari ini</small></article>
            <article class="revenue-card revenue-month"><span>Bulan ini</span><strong>Rp<?= number_format((float) $ringkasan['bulan_ini'], 0, ',', '.') ?></strong><small>Akumulasi bulan berjalan</small></article>
            <article class="revenue-card revenue-year"><span>Tahun ini</span><strong>Rp<?= number_format((float) $ringkasan['tahun_ini'], 0, ',', '.') ?></strong><small>Akumulasi tahun berjalan</small></article>
        </div>
        <p class="metric-note">Angka ini menjumlahkan total harga pesanan. Pembayaran dicatat secara manual di luar sistem.</p>

        <div class="stats">
            <div class="stat"><h3><?= (int) $ringkasan['total_pesanan'] ?></h3><p>Total pesanan</p></div>
            <div class="stat"><h3><?= (int) $ringkasan['sedang_diproses'] ?></h3><p>Sedang diproses</p></div>
            <div class="stat"><h3><?= (int) $ringkasan['selesai'] ?></h3><p>Selesai / diambil</p></div>
        </div>

        <section class="chart-card">
            <div class="section-heading"><div><span class="eyebrow">7 HARI TERAKHIR</span><h2>Tren nilai pesanan</h2></div></div>
            <div class="week-chart">
                <?php foreach ($grafikMingguan as $baris): ?>
                    <?php $tinggi = $baris['nilai'] > 0 ? max(8, (int) round($baris['nilai'] / $nilaiMaksimum * 100)) : 3; ?>
                    <div class="chart-column" title="Rp<?= number_format($baris['nilai'], 0, ',', '.') ?>">
                        <span class="chart-value"><?= $baris['nilai'] > 0 ? 'Rp' . number_format($baris['nilai'], 0, ',', '.') : '—' ?></span>
                        <div class="chart-track"><i style="height: <?= $tinggi ?>%"></i></div>
                        <small><?= e($baris['label']) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <div class="section-heading"><div><span class="eyebrow">AKTIVITAS TERBARU</span><h2>Pesanan terbaru</h2></div><a class="text-link" href="transaksi/index.php">Lihat semua pesanan →</a></div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Customer</th>
                        <th>Layanan</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($transaksi as $row): ?>
                        <tr>
                            <td><?= e($row['kode_transaksi']) ?></td>
                            <td><?= e($row['nama_customer']) ?></td>
                            <td><?= e($row['layanan']) ?></td>
                            <td>Rp<?= number_format((float) $row['total_harga'], 0, ',', '.') ?></td>
                            <td><span class="order-status"><?= e($row['status_pengerjaan']) ?></span></td>
                            <td>
                                <a href="transaksi/detail.php?id=<?= (int) $row['id_pesanan'] ?>">
                                    Buka
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (!$transaksi): ?>
                        <tr>
                            <td colspan="6">Belum ada transaksi.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>

</body>

</html>
