<?php
session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$isAdmin = ($_SESSION['role'] ?? '') === 'admin'
    || ($_SESSION['ROLE'] ?? '') === 'admin';

if (!$isAdmin) {
    header('Location: ../index.php');
    exit();
}
