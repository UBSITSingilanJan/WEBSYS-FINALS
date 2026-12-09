
<?php
session_start();
require_once __DIR__ . "/auth.php";

require_once "../dbconn.php";
require_once "../classes/applicant.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit();
}

if (!empty($_SESSION['must_change_password'])) {
    header("Location: change_password.php");
    exit();
}

$passwordChangedNotice = $_SESSION['password_changed_notice'] ?? '';
unset($_SESSION['password_changed_notice']);

$conn = new Applicant($pdo);

$applications = $conn->fetch_resident_applications($_SESSION['user_id']);
$summaryStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS applied_programs,
        COALESCE(SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END), 0) AS approved_programs,
        (SELECT COUNT(*) FROM assistance_program WHERE status = 'Active') AS active_programs
     FROM application
     WHERE user_id = :user_id"
);
$summaryStmt->execute([
    ':user_id' => (int)$_SESSION['user_id'],
]);
$programSummary = $summaryStmt->fetch(PDO::FETCH_ASSOC);
require_once __DIR__ . '/../includes/announcements_feed.php';
require_once __DIR__ . '/../classes/notification.php';
$announcements = active_announcements($pdo, false, 4);
$recentNotifications = Notification::latest($pdo, (int)$_SESSION['user_id'], 4);
function rd_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Resident Dashboard</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'dashboard'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <h2>My Dashboard</h2>
                <p class="page-subtitle">Welcome, <?= rd_e($_SESSION['FNAME'] ?? 'Resident') ?>. Track your applications and barangay updates.</p>
            </div>
            <div class="topbar-actions"><a href="../application/index.php" class="ui-btn">Apply Now</a></div>
        </div>

        <?php if ($passwordChangedNotice !== ''): ?>
            <div class="alert-message" role="status"><?= rd_e($passwordChangedNotice) ?></div>
        <?php endif; ?>

        <div class="stats-container">
            <section class="stat-card"><p>Applied Programs</p><h1><?= (int)$programSummary['applied_programs'] ?></h1></section>
            <section class="stat-card"><p>Approved Programs</p><h1><?= (int)$programSummary['approved_programs'] ?></h1></section>
            <section class="stat-card"><p>Open Programs</p><h1><?= (int)$programSummary['active_programs'] ?></h1></section>
        </div>

        <div class="content-grid">
            <section class="panel">
                <div class="panel-header"><h3>My Applications</h3><a class="complaint-overview-link" href="programs.php">View programs</a></div>
                <?php if ($applications): ?>
                    <div class="table-wrapper compact" data-no-filter>
                        <table class="applicant-table">
                            <thead><tr><th>Program</th><th>Documents</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php foreach ($applications as $application): ?>
                                <?php
                                $status = (string)$application['status'];
                                $label = $status === 'Pending' && !empty($application['assessment_remarks']) ? 'Under review' : $status;
                                ?>
                                <tr>
                                    <td>
                                        <span class="cell-main"><?= rd_e($application['aid_type']) ?></span>
                                        <span class="cell-sub"><?= rd_e($application['reference_no'] ?? ('Application #' . $application['applicant_id'])) ?></span>
                                    </td>
                                    <td>
                                        <?= rd_e($application['document_verification'] ?? 'Pending') ?>
                                        <?php if (!empty($application['assessment_remarks'])): ?><span class="cell-sub"><?= rd_e($application['assessment_remarks']) ?></span><?php endif; ?>
                                    </td>
                                    <td><span class="status-badge status-<?= rd_e(strtolower(str_replace(' ', '-', $label))) ?>"><?= rd_e($label) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="complaint-empty-state">
                        <span class="complaint-empty-mark" aria-hidden="true">+</span>
                        <h4>No applications yet</h4>
                        <p>Choose a program and submit your first application.</p>
                        <a href="../application/index.php" class="ui-btn">Apply Now</a>
                    </div>
                <?php endif; ?>
            </section>

            <div class="stack">
                <section class="panel">
                    <div class="panel-header"><h3>Announcements</h3></div>
                    <?php render_announcements($announcements); ?>
                </section>
                <section class="panel">
                    <div class="panel-header"><h3>Latest Updates</h3><a class="complaint-overview-link" href="notifications.php">View all</a></div>
                    <?php if ($recentNotifications): ?>
                        <ul class="notification-list compact-list">
                            <?php foreach ($recentNotifications as $item): ?>
                                <li class="<?= (int)$item['is_read'] === 0 ? 'is-unread' : '' ?>">
                                    <a href="../notification_open.php?id=<?= (int)$item['notification_id'] ?>">
                                        <span class="notification-icon"><i data-icon="bell"></i></span>
                                        <span class="notification-text"><strong><?= rd_e($item['title']) ?></strong></span>
                                        <time><?= rd_e(Notification::timeAgo($item['created_at'])) ?></time>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="empty-message">No updates yet.</p>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    </main>
</div>
</body>
</html>
