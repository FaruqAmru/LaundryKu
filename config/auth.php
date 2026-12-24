<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function pendaftaran_admin_diizinkan(): bool {
    return filter_var(
        getenv('LAUNDRY_ALLOW_ADMIN_REGISTRATION') ?: 'false',
        FILTER_VALIDATE_BOOLEAN
    );
}

function label_status_pengerjaan($status) {
    return $status === 'Menunggu' ? 'Dalam Antrian' : $status;
}

function wajib_login() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: " . BASE_URL . "/auth/login.php");
        exit;
    }
}

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_input() {
    echo '<input type="hidden" name="csrf_token" value="' .
         e(csrf_token()) . '">';
}

function cek_csrf() {
    $token = $_POST['csrf_token'] ?? '';

    if (
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        http_response_code(403);
        exit("Permintaan tidak valid. Silakan kembali dan coba lagi.");
    }
}

?>
