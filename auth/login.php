<?php
require '../config/koneksi.php';
require '../config/auth.php';

if (isset($_SESSION['user_id'])) {
    header("Location: ../dashboard.php");
    exit;
}

$pesan = $_GET['error'] ?? '';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login LaundryKu</title>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/style.css?v=20261217-login-password-eye-icon">
</head>
<body>

<div class="container login-box">
    <h1>LaundryKu</h1>
    <p>Silakan login untuk mengelola laundry.</p>

    <?php if ($pesan): ?>
        <p class="error"><?= e($pesan) ?></p>
    <?php endif; ?>

    <form action="<?= e(BASE_URL) ?>/auth/proses_login.php" method="POST">
        <?php csrf_input(); ?>

        <label>Username</label>
        <input type="text" name="username" required>

        <label for="password">Password</label>
        <div class="password-field">
            <input id="password" type="password" name="password" required>
            <button type="button" class="password-toggle" aria-label="Tampilkan password" aria-controls="password" aria-pressed="false">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path>
                    <circle cx="12" cy="12" r="3"></circle>
                    <path class="password-toggle-slash" d="m4 4 16 16"></path>
                </svg>
            </button>
        </div>

        <br>
        <button type="submit">Login</button>
    </form>
    <?php if (pendaftaran_admin_diizinkan() && (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() < 4): ?>
        <p>Butuh akun admin? <a href="<?= e(BASE_URL) ?>/auth/daftar.php">Daftarkan akun admin</a>.</p>
    <?php endif; ?>
</div>

<script>
    const passwordInput = document.getElementById('password');
    const passwordToggle = document.querySelector('.password-toggle');

    passwordToggle.addEventListener('click', () => {
        const isVisible = passwordInput.type === 'text';
        passwordInput.type = isVisible ? 'password' : 'text';
        passwordToggle.classList.toggle('is-visible', !isVisible);
        passwordToggle.setAttribute('aria-label', isVisible ? 'Tampilkan password' : 'Sembunyikan password');
        passwordToggle.setAttribute('aria-pressed', String(!isVisible));
    });
</script>
</body>
</html>
