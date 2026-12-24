<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';

if (!empty($_SERVER['PATH_INFO'])) {
    header('Location: ' . BASE_URL . '/auth/daftar.php');
    exit;
}

if (isset($_SESSION['user_id'])) {
    header('Location: ../dashboard.php');
    exit;
}

$jumlahAdmin = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$registrasiAdminDiizinkan = pendaftaran_admin_diizinkan();
$pesan = '';
$tipePesan = 'error';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$registrasiAdminDiizinkan) {
    http_response_code(403);
    $pesan = 'Pendaftaran akun admin dinonaktifkan.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $jumlahAdmin < 4) {
    cek_csrf();
    $nama = trim($_POST['nama'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $nomorInput = trim($_POST['no_whatsapp'] ?? '');
    $nomorWhatsapp = normalisasi_nomor_wa($nomorInput);

    if ($nama === '' || strlen($nama) > 100 || !preg_match('/^[a-zA-Z0-9_]{4,30}$/', $username) || strlen($password) < 8 || $nomorWhatsapp === '') {
        $pesan = 'Isi nama, username, password, dan nomor WhatsApp dengan benar. Username 4–30 karakter; password minimal 8 karakter.';
    } else {
        $lockDidapat = false;
        try {
            $lockDidapat = (int) $pdo->query("SELECT GET_LOCK('laundryku_admin_registration', 5)")->fetchColumn() === 1;
            if (!$lockDidapat) {
                $pesan = 'Pendaftaran sedang diproses. Silakan coba lagi.';
            } else {
                $pdo->beginTransaction();
                $jumlahAdmin = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
                if ($jumlahAdmin >= 4) {
                    $pdo->rollBack();
                    $pesan = 'Jumlah admin sudah mencapai batas maksimal, yaitu 4 akun.';
                } else {
                    $stmt = $pdo->prepare('INSERT INTO users (nama, username, password, role, no_whatsapp) VALUES (?, ?, ?, \'admin\', ?)');
                    $stmt->execute([$nama, $username, password_hash($password, PASSWORD_DEFAULT), $nomorWhatsapp]);
                    $pdo->commit();
                    $pesan = 'Akun admin berhasil dibuat. Silakan masuk.';
                    $tipePesan = 'success';
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pesan = $e->getCode() === '23000'
                ? 'Username sudah digunakan.'
                : 'Akun belum berhasil dibuat. Periksa kembali data dan koneksi database.';
        } finally {
            if ($lockDidapat) {
                $pdo->query("SELECT RELEASE_LOCK('laundryku_admin_registration')");
            }
        }
    }
    $jumlahAdmin = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun LaundryKu</title>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/style.css?v=20261209-tester-responsive">
</head>
<body>
<main class="container login-box">
    <h1>Daftar Akun</h1>
    <p>Daftarkan akun admin untuk mulai menggunakan LaundryKu. Maksimal 4 akun admin.</p>
    <?php if ($pesan !== ''): ?><p class="<?= e($tipePesan) ?>"><?= e($pesan) ?></p><?php endif; ?>
    <?php if ($registrasiAdminDiizinkan && $jumlahAdmin < 4): ?>
    <form method="POST" action="<?= e(BASE_URL) ?>/auth/daftar.php">
        <?php csrf_input(); ?>
        <label for="nama">Nama admin</label>
        <input id="nama" name="nama" maxlength="100" required>
        <label for="username">Username</label>
        <input id="username" name="username" minlength="4" maxlength="30" pattern="[a-zA-Z0-9_]+" required>
        <label for="password">Password (minimal 8 karakter)</label>
        <input id="password" type="password" name="password" minlength="8" required>
        <label for="no_whatsapp">Nomor WhatsApp</label>
        <input id="no_whatsapp" type="tel" name="no_whatsapp" inputmode="tel" placeholder="081234567890" required><br><br>
        <button type="submit">Buat Akun Admin</button>
    </form>
    <?php elseif ($jumlahAdmin >= 4): ?>
    <p>Batas 4 akun admin sudah tercapai.</p>
    <?php else: ?>
    <p>Pendaftaran akun admin sedang dinonaktifkan.</p>
    <?php endif; ?>
    <p>Sudah punya akun? <a href="<?= e(BASE_URL) ?>/auth/login.php">Login</a>.</p>
</main>
</body>
</html>
