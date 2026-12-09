<?php
require_once __DIR__ . '/../classes/notification.php';
$activePage = $activePage ?? '';
$sidebarUnread = isset($pdo) ? Notification::unreadCount($pdo, (int)$_SESSION['user_id']) : 0;
$navigationGroups = [
    '' => [
        'dashboard' => ['index.php', 'My Dashboard'],
        'notifications' => ['notifications.php', 'Notifications'],
        'profile' => ['profile.php', 'My Profile'],
    ],
    'Financial Aid' => [
        'programs' => ['programs.php', 'Programs'],
        'application' => ['../application/index.php', 'Apply Now'],
    ],
    'Services' => [
        'kp_complaints' => ['kp_complaints.php', 'File a Complaint'],
        'complaints' => ['report_complaint.php', 'Report an Issue'],
        'certificates' => ['certificates.php', 'Certificates / Clearance'],
    ],
];
$residentBase = $residentBase ?? '';
$uiScriptPath = __DIR__ . '/../assets/ui.js';
?>
<input type="checkbox" id="sidebar-toggle" class="sidebar-toggle">
<label for="sidebar-toggle" class="hamburger" aria-label="Toggle navigation">☰</label>
<aside class="sidebar">
    <h3>Honeymoon Holyghost Barangay</h3>
    <?php foreach ($navigationGroups as $groupLabel => $items): ?>
        <?php if ($groupLabel !== ''): ?><span class="nav-group"><?php echo htmlspecialchars($groupLabel, ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
        <?php foreach ($items as $page => $item): ?>
            <a href="<?php echo htmlspecialchars($residentBase . $item[0], ENT_QUOTES, 'UTF-8'); ?>"<?php echo $activePage === $page ? ' class="active" aria-current="page"' : ''; ?>>
                <?php echo htmlspecialchars($item[1], ENT_QUOTES, 'UTF-8'); ?>
                <?php if ($page === 'notifications' && $sidebarUnread > 0): ?><span class="nav-badge"><?php echo $sidebarUnread > 99 ? '99+' : (int)$sidebarUnread; ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    <?php endforeach; ?>
    <a href="<?php echo htmlspecialchars($residentBase, ENT_QUOTES, 'UTF-8'); ?>logout.php">Logout</a>
</aside>
<script src="../assets/ui.js?v=<?php echo (int)@filemtime($uiScriptPath); ?>" defer></script>
