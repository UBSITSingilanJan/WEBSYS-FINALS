<?php
/* Marks a notification as read and opens the page it points to. */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
$role = $_SESSION['role'] ?? '';
if ($role === 'resident') {
    require_once __DIR__ . '/resident/auth.php';
} elseif ($role === 'worker') {
    require_once __DIR__ . '/worker/auth.php';
    require_once __DIR__ . '/dbconn.php';
} else {
    header('Location: index.php');
    exit();
}
require_once __DIR__ . '/classes/notification.php';

$id = (int)filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$userId = (int)$_SESSION['user_id'];
$link = '';
if ($id > 0) {
    try {
        $query = $pdo->prepare('SELECT link FROM notification WHERE notification_id = :id AND user_id = :user');
        $query->execute([':id' => $id, ':user' => $userId]);
        $link = (string)$query->fetchColumn();
        Notification::markRead($pdo, $userId, $id);
    } catch (PDOException $exception) {
        $link = '';
    }
}
// Only follow links inside this project.
$allowedPrefix = $role === 'worker' ? '#^(worker/|kp_form7\.php)#' : '#^(resident/|application/|kp_form7\.php)#';
if ($link === '' || preg_match('#^[a-z][a-z0-9+.-]*:|^//|\.\.#i', $link) || !preg_match($allowedPrefix, $link)) {
    $link = $role . '/notifications.php';
}
header('Location: ' . $link);
exit();
