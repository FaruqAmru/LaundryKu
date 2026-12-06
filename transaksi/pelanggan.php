<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';

wajib_login();

// Import kontak dari transaksi lama satu kali per sesi admin.
if (empty($_SESSION['pelanggan_lama_dipindahkan'])) {
    $legacy = $pdo->query(
        "SELECT no_hp, MAX(nama_customer) AS nama_customer
         FROM transaksi WHERE no_hp IS NOT NULL AND TRIM(no_hp) <> ''
         GROUP BY no_hp"
    )->fetchAll();
    $simpanPelanggan = $pdo->prepare(
        'INSERT IGNORE INTO pelanggan (no_hp, nama_customer) VALUES (?, ?)'
    );
    $normalisasiTransaksi = $pdo->prepare('UPDATE transaksi SET no_hp = ? WHERE no_hp = ?');

    foreach ($legacy as $kontak) {
        $noHp = normalisasi_nomor_wa($kontak['no_hp']);
        if ($noHp !== '') {
            $simpanPelanggan->execute([$noHp, $kontak['nama_customer']]);
            if ($noHp !== $kontak['no_hp']) {
                $normalisasiTransaksi->execute([$noHp, $kontak['no_hp']]);
            }
        }
    }
    $_SESSION['pelanggan_lama_dipindahkan'] = true;
}

$cari = trim($_GET['q'] ?? '');
if ($cari !== '') {
    $cariNomor = preg_replace('/\D+/', '', $cari);
    if (strpos($cariNomor, '0') === 0) {
        $cariNomor = '62' . substr($cariNomor, 1);
    }
    $pencarianNomor = $cariNomor !== '' ? $cariNomor : $cari;
    $stmt = $pdo->prepare(
        "SELECT p.no_hp, p.nama_customer, p.diperbarui_pada,
                COUNT(t.id) AS pesanan_tersimpan, MAX(t.tanggal) AS pesanan_terakhir
         FROM pelanggan p LEFT JOIN transaksi t ON t.no_hp = p.no_hp
         WHERE p.nama_customer LIKE ? OR p.no_hp LIKE ?
         GROUP BY p.no_hp, p.nama_customer, p.diperbarui_pada
         ORDER BY p.nama_customer"
    );
    $stmt->execute(['%' . $cari . '%', '%' . $pencarianNomor . '%']);
} else {
    $stmt = $pdo->query(
        "SELECT p.no_hp, p.nama_customer, p.diperbarui_pada,
                COUNT(t.id) AS pesanan_tersimpan, MAX(t.tanggal) AS pesanan_terakhir
         FROM pelanggan p LEFT JOIN transaksi t ON t.no_hp = p.no_hp
         GROUP BY p.no_hp, p.nama_customer, p.diperbarui_pada
         ORDER BY p.nama_customer"
    );
}
$pelanggan = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pelanggan - LaundryKu</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<?php $menuAktif = 'pelanggan'; include '../includes/navigation.php'; ?>
<main class="container">
    <header class="page-heading">
        <div><span class="eyebrow">HUBUNGAN PELANGGAN</span><h1>Data pelanggan</h1><p>Hubungi pelanggan langsung melalui WhatsApp jika ada kendala pada pesanan.</p></div>
        <span class="count-badge"><?= count($pelanggan) ?> kontak</span>
    </header>

    <form class="customer-search" method="GET" action="pelanggan.php">
        <label for="q">Cari nama atau nomor WhatsApp</label>
        <input id="q" type="search" name="q" value="<?= e($cari) ?>" placeholder="Contoh: Julia atau 0812…">
        <button type="submit">Cari pelanggan</button>
        <?php if ($cari !== ''): ?><a class="clear-filter" href="pelanggan.php">Hapus pencarian</a><?php endif; ?>
    </form>

    <div class="customer-grid">
        <?php foreach ($pelanggan as $orang): ?>
            <?php $wa = tautan_whatsapp($orang['no_hp'], 'Halo ' . $orang['nama_customer'] . ', kami dari LaundryKu ingin menghubungi Anda terkait pesanan laundry.'); ?>
            <article class="customer-card">
                <div class="customer-avatar"><?= e(strtoupper(substr($orang['nama_customer'], 0, 1))) ?></div>
                <div class="customer-info">
                    <h2><?= e($orang['nama_customer']) ?></h2>
                    <p class="customer-phone"><?= e(format_nomor_wa_lokal($orang['no_hp'])) ?></p>
                    <small><?= (int) $orang['pesanan_tersimpan'] ?> pesanan tersimpan<?= $orang['pesanan_terakhir'] ? ' · terakhir ' . e($orang['pesanan_terakhir']) : '' ?></small>
                </div>
                <a class="whatsapp-button" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer" aria-label="Hubungi <?= e($orang['nama_customer']) ?> lewat WhatsApp">
                    <span class="wa-icon">↗</span> WhatsApp
                </a>
            </article>
        <?php endforeach; ?>
        <?php if (!$pelanggan): ?>
            <div class="customer-empty"><span>♡</span><h2>Belum ada kontak pelanggan</h2><p>Kontak akan tersimpan otomatis saat kamu membuat pesanan dengan nomor HP.</p></div>
        <?php endif; ?>
    </div>
    <p class="metric-note">Tombol WhatsApp membuka percakapan di tab baru atau aplikasi WhatsApp. Pesan belum terkirim sampai admin menekan tombol Kirim.</p>
</main>
</body>
</html>
