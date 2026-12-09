<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';
require_once __DIR__ . '/../classes/notification.php';
$activePage = $activePage ?? '';
$sidebarUnread = Notification::unreadCount($pdo, (int)$_SESSION['user_id']);
$navigationGroups = [
    '' => [
        'dashboard' => ['index.php', 'Dashboard'],
        'notifications' => ['notifications.php', 'Notifications'],
    ],
    'Residents' => [
        'residents' => ['resident_management.php', 'Manage Residents'],
        'households' => ['households.php', 'Household Registry'],
    ],
    'Financial Aid' => [
        'applications' => ['manage_applications.php', 'Applications'],
        'programs' => ['manage_programs.php', 'Programs'],
        'budget' => ['budget.php', 'Budget Monitoring'],
        'beneficiaries' => ['beneficiaries.php', 'Beneficiaries'],
        'distributions' => ['distributions.php', 'Distributions'],
    ],
    'Services' => [
        'kp_complaints' => ['kp_complaints.php', 'Complaints (KP Form 7)'],
        'reports' => ['reports.php?open=overview&tab=overview', 'Community Reports'],
        'certificates' => ['certificates.php', 'Certificate Requests'],
    ],
    'Communication' => [
        'announcements' => ['announcements.php', 'Announcements'],
        'print_report' => ['print_report.php', 'Print Reports'],
    ],
];
$uiScriptPath = __DIR__ . '/../assets/ui.js';
?>
<input type="checkbox" id="sidebar-toggle" class="sidebar-toggle">
<label for="sidebar-toggle" class="hamburger" aria-label="Toggle navigation">☰</label>
<aside class="sidebar">
    <h3>Honeymoon Holyghost Barangay</h3>
    <?php foreach ($navigationGroups as $groupLabel => $items): ?>
        <?php if ($groupLabel !== ''): ?><span class="nav-group"><?php echo htmlspecialchars($groupLabel, ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
        <?php foreach ($items as $page => $item): ?>
            <a href="<?php echo htmlspecialchars($item[0], ENT_QUOTES, 'UTF-8'); ?>"<?php echo $activePage === $page ? ' class="active" aria-current="page"' : ''; ?>>
                <?php echo htmlspecialchars($item[1], ENT_QUOTES, 'UTF-8'); ?>
                <?php if ($page === 'notifications' && $sidebarUnread > 0): ?><span class="nav-badge"><?php echo $sidebarUnread > 99 ? '99+' : (int)$sidebarUnread; ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    <?php endforeach; ?>
    <a href="logout.php">Logout</a>
</aside>
<script src="../assets/ui.js?v=<?php echo (int)@filemtime($uiScriptPath); ?>" defer></script>
