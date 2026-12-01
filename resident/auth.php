<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'resident') {
    header('Location: ../index.php');
    exit();
}

require_once __DIR__ . '/../dbconn.php';
$account = $pdo->prepare(
    "SELECT account_status FROM user WHERE user_id = :user_id AND role = 'resident'"
);
$account->execute([':user_id' => (int)$_SESSION['user_id']]);
if ($account->fetchColumn() !== 'Active') {
    $_SESSION = [];
    session_destroy();
    header('Location: ../index.php');
    exit();
}
