<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';

wajib_login();

$stmt = $pdo->prepare('SELECT nama, no_whatsapp FROM users WHERE id = ?');
$stmt->execute([(int) $_SESSION['user_id']]);
$admin = $stmt->fetch();
if (!$admin) {
    header('Location: ../auth/logout.php');
    exit;
}

$pesan = '';
$sukses = false;
$nomor = format_nomor_wa_lokal($admin['no_whatsapp'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $nomorInput = trim($_POST['no_whatsapp'] ?? '');
    $nomorTersimpan = normalisasi_nomor_wa($nomorInput);
    if ($nomorTersimpan === '') {
        $pesan = 'Nomor WhatsApp tidak valid. Gunakan nomor Indonesia, misalnya 081234567890.';
    } else {
        $ubah = $pdo->prepare('UPDATE users SET no_whatsapp = ? WHERE id = ?');
        $ubah->execute([$nomorTersimpan, (int) $_SESSION['user_id']]);
        $nomor = format_nomor_wa_lokal($nomorTersimpan);
        $pesan = 'Nomor WhatsApp admin berhasil diperbarui.';
        $sukses = true;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Admin - LaundryKu</title>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/style.css">
</head>
<body>
<?php include '../includes/navigation.php'; ?>
<main class="container login-box">
    <h1>Profil Admin</h1>
    <p>Nomor WhatsApp ini akan ditampilkan pada struk transaksi yang dibuat oleh akunmu.</p>
    <?php if ($pesan !== ''): ?><div class="notice notice-<?= $sukses ? 'success' : 'error' ?>" role="status"><span class="notice-icon"><?= $sukses ? '✓' : '!' ?></span><div><p><?= e($pesan) ?></p></div></div><?php endif; ?>
    <form method="POST" action="profil.php">
        <?php csrf_input(); ?>
        <label for="nama">Nama admin</label>
        <input id="nama" value="<?= e($admin['nama']) ?>" readonly>
        <label for="no_whatsapp">Nomor WhatsApp</label>
        <input id="no_whatsapp" type="tel" name="no_whatsapp" inputmode="tel" value="<?= e($nomor) ?>" placeholder="081234567890" required>
        <br>  
        <br>  
        <button type="submit">Simpan nomor WhatsApp</button>
    </form>
</main>
</body>
</html>
