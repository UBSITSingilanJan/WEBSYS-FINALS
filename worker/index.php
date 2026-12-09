<?php
session_start();
require_once __DIR__ . "/auth.php";

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'worker'
) {
    header("Location: ../index.php");
    exit();
}

require_once "../dbconn.php";
require_once "../classes/applicant.php";
require_once "../classes/resident.php";
require_once "../classes/budget_monitor.php";

$conn = new Applicant($pdo);
$residentConn = new Resident($pdo);

$totalApplicants = $conn->count_applicants();
$totalBenefits = $conn->count_benefits();
$totalResidents = $residentConn->count_residents();

function dashboard_count(PDO $pdo, string $sql): int
{
    try {
        return (int)$pdo->query($sql)->fetchColumn();
    } catch (PDOException $exception) {
        // The table may not exist yet if a migration has not been applied.
        return 0;
    }
}

$pendingApplications = dashboard_count($pdo, "SELECT COUNT(*) FROM application WHERE status = 'Pending'");
$pendingComplaints = dashboard_count($pdo, "SELECT COUNT(*) FROM barangay_complaint WHERE status = 'Pending'");
$pendingReports = dashboard_count($pdo, "SELECT COUNT(*) FROM complaint_report WHERE status = 'Pending'");
$pendingCertificates = dashboard_count($pdo, "SELECT COUNT(*) FROM certificate_request WHERE status = 'Pending'");

$budgetAlerts = count(array_filter(BudgetMonitor::summary($pdo, (int)date('Y')), static fn($row) => in_array($row['flag'], ['Low budget', 'Over budget'], true)));

$recentApplicants = $pdo->query(
    "SELECT applicant_id, reference_no, firstname, lastname, aid_type, status, application_date
     FROM application
     ORDER BY application_date DESC, applicant_id DESC
     LIMIT 8"
)->fetchAll(PDO::FETCH_ASSOC);

function h($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Worker Dashboard</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
    <div class="dashboard">
        <?php $activePage = 'dashboard'; require __DIR__ . '/sidebar.php'; ?>

        <main class="main-content">
            <div class="topbar">
                <div>
                    <h2>Worker Dashboard</h2>
                    <p class="page-subtitle">Welcome, <?= h($_SESSION['FNAME'] ?? 'Worker') ?>. Here is what needs your attention today.</p>
                </div>
                <div class="topbar-actions">
                    <a href="resident_management.php?action=add" class="ui-btn">Add Resident</a>
                </div>
            </div>

            <div class="stats-container worker-stats">
                <div class="stat-card">
                    <p>Total Applicants</p>
                    <h1><?= h($totalApplicants['total']) ?></h1>
                </div>
                <div class="stat-card">
                    <p>Total Residents</p>
                    <h1><?= h($totalResidents['total']) ?></h1>
                </div>
                <div class="stat-card">
                    <p>Available Programs</p>
                    <h1><?= h($totalBenefits['total']) ?></h1>
                </div>
            </div>

            <div class="content-grid">
                <section class="panel">
                    <div class="panel-header">
                        <h3>Recent Applications</h3>
                        <a class="complaint-overview-link" href="manage_applications.php">View all</a>
                    </div>
                    <div class="table-wrapper compact" data-no-filter>
                        <table class="applicant-table">
                            <thead>
                                <tr>
                                    <th>Applicant</th>
                                    <th>Program</th>
                                    <th>Applied</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentApplicants as $row): ?>
                                    <tr>
                                        <td>
                                            <span class="cell-main"><a href="application_view.php?id=<?= (int)$row['applicant_id'] ?>"><?= h(trim($row['firstname'] . ' ' . $row['lastname'])) ?></a></span>
                                            <span class="cell-sub"><?= h($row['reference_no'] ?: '#' . $row['applicant_id']) ?></span>
                                        </td>
                                        <td><span class="benefit-badge"><?= h($row['aid_type']) ?></span></td>
                                        <td><?= h(date('M j, Y', strtotime($row['application_date']))) ?></td>
                                        <td><span class="status-badge status-<?= h(strtolower($row['status'])) ?>"><?= h($row['status']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$recentApplicants): ?>
                                    <tr><td colspan="4" class="empty-message">No applicants found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="panel">
                    <h3>Needs Attention</h3>
                    <div class="recent-list">
                        <?php foreach ([
                            ['manage_applications.php?status=Pending', 'clipboard', 'Pending applications', $pendingApplications],
                            ['kp_complaints.php?status=Pending', 'scale', 'Complaints to verify', $pendingComplaints],
                            ['reports.php?tab=reports', 'megaphone', 'Community reports to review', $pendingReports],
                            ['certificates.php', 'certificate', 'Certificate requests', $pendingCertificates],
                            ['budget.php', 'wallet', 'Programs low or over budget', $budgetAlerts],
                        ] as [$href, $icon, $label, $count]): ?>
                            <a class="recent-item attention-item" href="<?= h($href) ?>">
                                <i data-icon="<?= h($icon) ?>"></i>
                                <span><?= h($label) ?></span>
                                <strong class="<?= $count > 0 ? 'has-items' : '' ?>"><?= (int)$count ?></strong>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>
        </main>
    </div>
</body>
</html>
