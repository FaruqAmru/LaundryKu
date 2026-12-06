<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';
wajib_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
}
if (!$id) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare('SELECT id, nama_customer, no_hp, kode_transaksi FROM transaksi WHERE id = ?');
$stmt->execute([$id]);
$pesanan = $stmt->fetch();
if (!$pesanan) {
    header('Location: index.php');
    exit;
}

$nama = $pesanan['nama_customer'];
$noHp = format_nomor_wa_lokal($pesanan['no_hp']);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $nama = trim($_POST['nama_customer'] ?? '');
    $nomorInput = trim($_POST['no_hp'] ?? '');
    $nomorBaru = $nomorInput === '' ? '' : normalisasi_nomor_wa($nomorInput);
    $noHp = format_nomor_wa_lokal($nomorInput);

    if ($nama === '' || strlen($nama) > 100) {
        $error = 'Nama pelanggan wajib diisi dan maksimal 100 karakter.';
    } elseif ($nomorInput !== '' && $nomorBaru === '') {
        $error = 'Nomor tidak valid. Gunakan format Indonesia, misalnya 081234567890.';
    }

    if ($error === '') {
        try {
            $pdo->beginTransaction();
            $nomorLama = normalisasi_nomor_wa($pesanan['no_hp']);
            $ubah = $pdo->prepare('UPDATE transaksi SET nama_customer = ?, no_hp = ? WHERE id = ?');
            $ubah->execute([$nama, $nomorBaru, $id]);

            // Hapus kontak lama hanya jika tak lagi dipakai pesanan lain.
            if ($nomorLama !== '' && $nomorLama !== $nomorBaru) {
                $cekNomorLama = $pdo->prepare('SELECT COUNT(*) FROM transaksi WHERE no_hp = ?');
                $cekNomorLama->execute([$nomorLama]);
                if ((int) $cekNomorLama->fetchColumn() === 0) {
                    $hapusKontakLama = $pdo->prepare('DELETE FROM pelanggan WHERE no_hp = ?');
                    $hapusKontakLama->execute([$nomorLama]);
                }
            }

            // Simpan kontak baru tanpa menimpa data pelanggan lain yang mungkin memakai nomor sama.
            if ($nomorBaru !== '') {
                $kontak = $pdo->prepare('INSERT IGNORE INTO pelanggan (no_hp, nama_customer) VALUES (?, ?)');
                $kontak->execute([$nomorBaru, $nama]);
            }
            $pdo->commit();

            $_SESSION['flash_customer'] = 'Data pelanggan untuk pesanan ini berhasil diperbarui.';
            header('Location: index.php');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $error = 'Perubahan belum tersimpan. Silakan coba lagi.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Pelanggan - LaundryKu</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<?php $menuAktif = 'data'; include '../includes/navigation.php'; ?>
<main class="container edit-customer-page">
    <div class="breadcrumb"><a href="index.php">Data Pesanan</a><span>›</span><a href="detail.php?id=<?= (int) $id ?>">Detail <?= e($pesanan['kode_transaksi']) ?></a><span>›</span><span>Edit pelanggan</span></div>
    <header class="page-heading"><div><span class="eyebrow">KOREKSI DATA</span><h1>Edit data pelanggan</h1><p>Perubahan ini hanya berlaku untuk pesanan yang sedang dibuka.</p></div></header>

    <?php if ($error !== ''): ?><div class="notice notice-error" role="alert"><span class="notice-icon">!</span><div><strong>Data belum tersimpan</strong><p><?= e($error) ?></p></div></div><?php endif; ?>

    <section class="edit-customer-card">
        <div class="edit-customer-avatar"><?= e(strtoupper(substr($pesanan['nama_customer'], 0, 1))) ?></div>
        <div class="edit-customer-context"><span class="eyebrow">PESANAN</span><strong><?= e($pesanan['kode_transaksi']) ?></strong><small>Data pesanan lain tidak ikut berubah.</small></div>
    </section>

    <form class="edit-customer-form" method="POST" action="edit_pelanggan.php?id=<?= (int) $id ?>">
        <?php csrf_input(); ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">
        <label for="nama_customer">Nama pelanggan</label>
        <input id="nama_customer" name="nama_customer" maxlength="100" value="<?= e($nama) ?>" required>
        <label for="no_hp">Nomor WhatsApp <span class="optional-label">(boleh dikosongkan)</span></label>
        <input id="no_hp" type="tel" inputmode="tel" autocomplete="tel" name="no_hp" maxlength="20" value="<?= e($noHp) ?>" placeholder="081234567890">
        <p class="form-hint">Pastikan nomor benar agar tombol WhatsApp membuka kontak yang tepat.</p>
        <div class="edit-customer-actions"><button type="submit">Simpan perubahan</button><a class="text-link" href="index.php">Batal</a></div>
    </form>

</main>
</body>
</html>
