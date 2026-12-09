<?php
/*
 * Shared notifications page for residents and workers.
 * Expects $pdo and an authenticated session; the caller sets $activePage and includes its sidebar.
 */
require_once __DIR__ . '/../classes/notification.php';

$notificationUserId = (int)$_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_all') {
    if (hash_equals((string)($_SESSION['notification_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
        Notification::markRead($pdo, $notificationUserId);
    }
    header('Location: notifications.php');
    exit();
}
if (!isset($_SESSION['notification_csrf'])) {
    $_SESSION['notification_csrf'] = bin2hex(random_bytes(32));
}
$notificationFilter = ($_GET['show'] ?? '') === 'unread' ? 'unread' : 'all';
$notifications = Notification::latest($pdo, $notificationUserId, 100, $notificationFilter === 'unread');
$notificationUnread = Notification::unreadCount($pdo, $notificationUserId);
$notificationIcons = [
    'Application' => 'clipboard', 'Release' => 'money', 'Distribution' => 'truck', 'Certificate' => 'certificate',
    'Complaint' => 'scale', 'Report' => 'megaphone', 'Announcement' => 'megaphone', 'Budget' => 'chart',
];
function notification_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Notifications</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php require $notificationSidebar; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <h2>Notifications</h2>
                <p class="page-subtitle">Updates about your requests, cases and barangay announcements.</p>
            </div>
            <div class="topbar-actions">
                <?php if ($notificationUnread > 0): ?>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= notification_e($_SESSION['notification_csrf']) ?>">
                        <input type="hidden" name="action" value="mark_all">
                        <button type="submit" class="ui-btn ui-btn-outline" data-no-icon><i data-icon="check"></i>Mark all as read</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <nav class="page-tabs" aria-label="Notification filter">
            <a href="notifications.php" class="<?= $notificationFilter === 'all' ? 'is-active' : '' ?>"><i data-icon="list"></i>All</a>
            <a href="notifications.php?show=unread" class="<?= $notificationFilter === 'unread' ? 'is-active' : '' ?>"><i data-icon="bell"></i>Unread <span class="tab-count"><?= (int)$notificationUnread ?></span></a>
        </nav>

        <section class="panel">
            <?php if (!$notifications): ?>
                <div class="complaint-empty-state">
                    <span class="complaint-empty-mark" aria-hidden="true">✓</span>
                    <h4>You're all caught up</h4>
                    <p>New updates will appear here.</p>
                </div>
            <?php else: ?>
                <ul class="notification-list">
                    <?php foreach ($notifications as $item): ?>
                        <li class="<?= (int)$item['is_read'] === 0 ? 'is-unread' : '' ?>">
                            <a href="../notification_open.php?id=<?= (int)$item['notification_id'] ?>">
                                <span class="notification-icon"><i data-icon="<?= notification_e($notificationIcons[$item['category']] ?? 'bell') ?>"></i></span>
                                <span class="notification-text">
                                    <strong><?= notification_e($item['title']) ?></strong>
                                    <?php if ($item['body']): ?><span><?= notification_e($item['body']) ?></span><?php endif; ?>
                                </span>
                                <time datetime="<?= notification_e(date(DATE_ATOM, strtotime($item['created_at']))) ?>"><?= notification_e(Notification::timeAgo($item['created_at'])) ?></time>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </main>
</div>
</body>
</html>
