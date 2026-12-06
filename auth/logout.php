<?php
require '../config/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: login.php");
    exit;
}

cek_csrf();

$_SESSION = [];
session_destroy();

header("Location: login.php");
exit;
?>
