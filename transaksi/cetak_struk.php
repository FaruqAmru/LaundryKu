<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';
require '../vendor/autoload.php';

wajib_login();

$kode = $_GET['kode'] ?? '';
$stmt = $pdo->prepare("SELECT t.*, u.nama AS nama_admin, u.no_whatsapp AS no_whatsapp_admin
    FROM transaksi t JOIN users u ON u.id = t.dibuat_oleh
    WHERE t.kode_transaksi = ?");
$stmt->execute([$kode]);
$data = $stmt->fetch();

if (!$data) {
    die("Transaksi tidak ditemukan.");
}

$isSatuan = strpos($data['layanan'], 'Laundry Satuan') === 0;
$stmtDetail = $pdo->prepare('SELECT layanan, nama_item, jumlah, satuan, harga_satuan, subtotal FROM transaksi_detail WHERE transaksi_id = ? ORDER BY id');
$stmtDetail->execute([$data['id']]);
$rincian = $stmtDetail->fetchAll();
$unit = $isSatuan ? 'pcs' : 'kg';
$jumlah = (float) $data['berat'];
$namaAdmin = $data['nama_admin'];
$alamatLaundry = 'Kepuh Wareng, Jl. Kenari, Gg. Merpati No. 44, Karawang Barat, Karawang';
$noHpAdmin = format_nomor_wa_lokal($data['no_whatsapp_admin'] ?? '');
$trackingOrigin = TRACKING_BASE_URL;
$origin = parse_url($trackingOrigin);
$host = strtolower($origin['host'] ?? 'localhost');
if (TRACKING_BASE_URL === BASE_URL && ($host === 'localhost' || $host === '127.0.0.1' || $host === '::1' || str_ends_with($host, '.test'))) {
    $lanIp = gethostbyname(gethostname());
    if (filter_var($lanIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !str_starts_with($lanIp, '127.')) {
        $trackingOrigin = ($origin['scheme'] ?? 'http') . '://' . $lanIp
            . (isset($origin['port']) ? ':' . $origin['port'] : '')
            . ($origin['path'] ?? '');
    }
}
$trackingUrl = $trackingOrigin . '/tracking.php?t=' . urlencode($data['token_tracking']);
$qrImage = (new \chillerlan\QRCode\QRCode())->render($trackingUrl);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk <?= e($data['kode_transaksi']) ?> - LaundryKu</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261130-2">
</head>
<body>
<?php $menuAktif = 'transaksi'; include '../includes/navigation.php'; ?>
<main class="receipt-page">
    <article class="thermal-receipt">
        <header class="thermal-header">
            <div class="thermal-logo" aria-hidden="true">L</div>
            <h1>LAUNDRYKU</h1>
            <p class="thermal-tagline">Laundry bersih, rapi, dan wangi</p>
            <p class="thermal-admin">Admin: <?= e($namaAdmin) ?></p>
            <p><?= e($alamatLaundry) ?></p>
            <p>Telp. <?= $noHpAdmin !== '' ? e($noHpAdmin) : 'Nomor WhatsApp belum diatur' ?></p>
        </header>

        <div class="thermal-separator"></div>
        <div class="thermal-meta">
            <span><?= e(date('d-m-Y', strtotime($data['tanggal']))) ?></span>
            <span><?= e(date('H:i:s', strtotime($data['tanggal']))) ?></span>
        </div>
        <div class="thermal-meta thermal-code">
            <span>No. <?= e($data['kode_transaksi']) ?></span>
            <span class="thermal-status"><?= e($data['status_laundry']) ?></span>
        </div>
        <div class="thermal-meta thermal-customer">
            <span>Pelanggan</span>
            <strong><?= e($data['nama_customer']) ?></strong>
        </div>

        <div class="thermal-separator"></div>
        <section class="thermal-items" aria-label="Rincian pesanan">
            <?php if ($rincian): foreach ($rincian as $item): ?>
                <div class="thermal-item-name"><?= e($item['layanan']) ?><?= $item['layanan'] === 'Laundry Satuan' ? ' — ' . e($item['nama_item']) : '' ?></div>
                <div class="thermal-item-line"><span><?= rtrim(rtrim(number_format($item['jumlah'], 2, ',', '.'), '0'), ',') ?> <?= e($item['satuan']) ?> × Rp<?= number_format($item['harga_satuan'], 0, ',', '.') ?></span><strong>Rp<?= number_format($item['subtotal'], 0, ',', '.') ?></strong></div>
            <?php endforeach; else: ?>
                <div class="thermal-item-name"><?= e($data['layanan']) ?></div>
                <div class="thermal-item-line"><span><?= rtrim(rtrim(number_format($jumlah, 2, ',', '.'), '0'), ',') ?> <?= e($unit) ?> x Rp<?= number_format($data['harga_per_kg'], 0, ',', '.') ?></span><strong>Rp<?= number_format($data['total_harga'], 0, ',', '.') ?></strong></div>
            <?php endif; ?>
        </section>

        <div class="thermal-separator"></div>
        <section class="thermal-totals" aria-label="Total pembayaran">
            <div><span>Subtotal</span><strong>Rp<?= number_format($data['total_harga'], 0, ',', '.') ?></strong></div>
            <div class="thermal-grand-total"><span>Total</span><strong>Rp<?= number_format($data['total_harga'], 0, ',', '.') ?></strong></div>
        </section>
        <p class="thermal-thanks">Terima kasih telah mempercayakan laundry Anda kepada kami.</p>
        <p class="thermal-tracking-hint">Pindai QR untuk melacak pesanan</p>
        <img class="thermal-qr" src="<?= e($qrImage) ?>" alt="QR untuk melacak pesanan">
        <p class="thermal-footnote">Simpan struk ini sebagai bukti transaksi.</p>
    </article>

    <div class="thermal-actions">
        <button onclick="window.print()">Cetak Struk</button>
        <a href="../dashboard.php">Kembali ke Dashboard</a>
    </div>
</main>
</body>
</html>
