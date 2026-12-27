<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';
require '../vendor/autoload.php';

wajib_login();

$kode = $_GET['kode'] ?? '';
$stmt = $pdo->prepare(
    "SELECT p.*, pl.nama AS nama_customer, u.nama AS nama_admin, u.no_whatsapp AS no_whatsapp_admin
     FROM pesanan p
     JOIN customer pl ON pl.id_customer = p.id_customer
     JOIN users u ON u.id_user = p.id_user
     WHERE p.kode_transaksi = ?"
);
$stmt->execute([$kode]);
$data = $stmt->fetch();

if (!$data) {
    die("Transaksi tidak ditemukan.");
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

$namaAdmin = $data['nama_admin'];
$alamatLaundry = 'Kepuh Wareng, Jl. Kenari, Gg. Merpati No. 44, Karawang Barat, Karawang';
$noHpAdmin = format_nomor_wa_lokal($data['no_whatsapp_admin'] ?? '');

/**
 * URL publik untuk QR Code tracking.
 * Tidak menggunakan IP LAN atau localhost.
 */

// Gunakan domain publik dari environment variable
$trackingOrigin = rtrim(TRACKING_BASE_URL, '/');

// Pastikan URL menggunakan HTTP/HTTPS yang valid
$parsedUrl = parse_url($trackingOrigin);

if (
    !$parsedUrl ||
    !in_array($parsedUrl['scheme'] ?? '', ['http', 'https'], true) ||
    empty($parsedUrl['host'])
) {
    error_log('Invalid LAUNDRY_PUBLIC_URL configuration.');
    http_response_code(500);
    die('Alamat tracking belum dikonfigurasi dengan benar.');
}

// Buat URL tracking publik
$trackingUrl = $trackingOrigin . '/tracking.php?t=' .
    urlencode($data['token_tracking']);

// Generate QR Code
$qrImage = (new \chillerlan\QRCode\QRCode())
    ->render($trackingUrl);

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk <?= e($data['kode_transaksi']) ?> - LaundryKu</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261209-tester-responsive">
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
            <span><?= e(date('d-m-Y', strtotime($data['tanggal_masuk']))) ?></span>
            <span><?= e(date('H:i:s', strtotime($data['tanggal_masuk']))) ?></span>
        </div>
        <div class="thermal-meta thermal-code">
            <span>No. <?= e($data['kode_transaksi']) ?></span>
            <span class="thermal-status"><?= e(label_status_pengerjaan($data['status_pengerjaan'])) ?></span>
        </div>
        <div class="thermal-meta thermal-customer">
            <span>Customer</span>
            <strong><?= e($data['nama_customer']) ?></strong>
        </div>

        <div class="thermal-separator"></div>
        <section class="thermal-items" aria-label="Rincian pesanan">
            <?php foreach ($rincian as $item): ?>
                <div class="thermal-item-name">Laundry <?= e($item['jenis_layanan']) ?><?= $item['jenis_layanan'] === 'Satuan' ? ' — ' . e($item['nama_layanan']) : '' ?></div>
                <div class="thermal-item-line"><span><?= rtrim(rtrim(number_format((float) $item['jumlah'], 2, ',', '.'), '0'), ',') ?> <?= e($item['satuan']) ?> × Rp<?= number_format((float) $item['harga_satuan'], 0, ',', '.') ?></span><strong>Rp<?= number_format((float) $item['subtotal'], 0, ',', '.') ?></strong></div>
            <?php endforeach; ?>
        </section>

        <div class="thermal-separator"></div>
        <section class="thermal-totals" aria-label="Total pembayaran">
            <div><span>Subtotal</span><strong>Rp<?= number_format((float) $data['total_harga'], 0, ',', '.') ?></strong></div>
            <div class="thermal-grand-total"><span>Total</span><strong>Rp<?= number_format((float) $data['total_harga'], 0, ',', '.') ?></strong></div>
        </section>
        <p class="thermal-thanks">Terima kasih telah mempercayakan laundry Anda kepada kami.</p>
        <p class="thermal-tracking-hint">Pindai QR untuk melacak pesanan</p>
        <img class="thermal-qr" src="<?= e($qrImage) ?>" alt="QR untuk melacak pesanan">
        <p class="thermal-footnote">Simpan struk ini sebagai bukti transaksi.</p>
    </article>

    <div class="thermal-actions">
        <button onclick="window.print()">Cetak Struk</button>
        <a class="back-link" href="../dashboard.php">← Kembali ke Dashboard</a>
    </div>
</main>
</body>
</html>
