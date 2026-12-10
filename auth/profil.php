<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';

wajib_login();

$stmt = $pdo->prepare('SELECT nama, no_whatsapp FROM users WHERE id_user = ?');
$stmt->execute([(int) $_SESSION['user_id']]);
$admin = $stmt->fetch();
if (!$admin) {
    header('Location: ../auth/logout.php');
    exit;
}

$pesan = '';
$sukses = false;
$editMode = ($_GET['edit'] ?? '') === '1';
$nomor = format_nomor_wa_lokal($admin['no_whatsapp'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $editMode = true;
    cek_csrf();
    $nomorInput = trim($_POST['no_whatsapp'] ?? '');
    $nomor = $nomorInput;
    $nomorTersimpan = normalisasi_nomor_wa($nomorInput);
    if ($nomorTersimpan === '') {
        $pesan = 'Nomor WhatsApp tidak valid. Gunakan nomor Indonesia, misalnya 081234567890.';
    } else {
        $ubah = $pdo->prepare('UPDATE users SET no_whatsapp = ? WHERE id_user = ?');
        $ubah->execute([$nomorTersimpan, (int) $_SESSION['user_id']]);
        $nomor = format_nomor_wa_lokal($nomorTersimpan);
        $admin['no_whatsapp'] = $nomorTersimpan;
        $pesan = 'Nomor WhatsApp admin berhasil diperbarui.';
        $sukses = true;
        $editMode = false;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Admin - LaundryKu</title>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/style.css?v=20261209-tester-responsive">
</head>
<body>
<?php $menuAktif = 'profil'; include '../includes/navigation.php'; ?>
<main class="container profile-page">
    <header class="page-heading"><div><span class="eyebrow">AKUN</span><h1>Profil Admin</h1><p>Informasi akun admin yang digunakan pada transaksi LaundryKu.</p></div></header>
    <?php if ($pesan !== ''): ?><div class="notice notice-<?= $sukses ? 'success' : 'error' ?>" role="status"><span class="notice-icon"><?= $sukses ? '✓' : '!' ?></span><div><p><?= e($pesan) ?></p></div></div><?php endif; ?>
    <?php if ($editMode): ?>
        <section class="profile-card profile-edit-card">
            <h2>Edit profil</h2>
            <p>Nama admin ditampilkan sebagai informasi akun. Kamu dapat memperbarui nomor WhatsApp.</p>
            <form method="POST" action="<?= e(BASE_URL) ?>/auth/profil.php?edit=1">
                <?php csrf_input(); ?>
                <label for="nama">Nama admin</label>
                <input id="nama" value="<?= e($admin['nama']) ?>" readonly>
                <label for="no_whatsapp">Nomor WhatsApp</label>
                <input id="no_whatsapp" type="tel" name="no_whatsapp" inputmode="tel" autocomplete="tel" value="<?= e($nomor) ?>" placeholder="081234567890" required>
                <p class="form-hint">Nomor ini akan ditampilkan pada struk transaksi yang dibuat oleh akunmu.</p>
                <div class="profile-actions"><button type="submit">Simpan perubahan</button><a class="back-link" href="<?= e(BASE_URL) ?>/auth/profil.php">Batal</a></div>
            </form>
        </section>
    <?php else: ?>
        <section class="profile-card">
            <div class="profile-info-row"><span>Nama admin</span><strong><?= e($admin['nama']) ?></strong></div>
            <div class="profile-info-row"><span>Nomor WhatsApp</span><strong><?= $nomor !== '' ? e($nomor) : 'Belum diatur' ?></strong></div>
            <p class="form-hint">Nomor ini akan ditampilkan pada struk transaksi yang dibuat oleh akunmu.</p>
            <a class="button-link" href="<?= e(BASE_URL) ?>/auth/profil.php?edit=1">Edit profil</a>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
