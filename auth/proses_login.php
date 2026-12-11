<?php
require '../config/koneksi.php';
require '../config/auth.php';
require __DIR__ . '/../Services/AuthService.php';


use LaundryKu\Backend\Services\AuthService;


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit;
}
cek_csrf();
$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
$user = AuthService::authenticate($pdo, $username, $password);

if ($user) {
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id_user'];
    $_SESSION['nama'] = $user['nama'];
    $_SESSION['role'] = 'admin';
    header('Location: ../dashboard.php');
    exit;
}

header('Location: login.php?error=Username%20atau%20password%20salah');
exit;
