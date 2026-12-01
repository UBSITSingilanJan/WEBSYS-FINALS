<?php
session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$isAdmin = isset($_SESSION['user_id'])
    && (int)$_SESSION['user_id'] > 0
    && ($_SESSION['role'] ?? '') === 'admin';

if (!$isAdmin) {
    header('Location: ../index.php');
    exit();
}
