<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';
require_once __DIR__ . '/../classes/barangay_complaint.php';

function kp_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$tabs = [
    'Pending' => 'To verify',
    'Filed' => 'Filed cases',
    'Closed' => 'Closed',
    'Rejected' => 'Returned',
    'All' => 'All',
];
$statusFilter = $_GET['status'] ?? 'Pending';
if (!isset($tabs[$statusFilter])) {
    $statusFilter = 'Pending';
}
$search = trim((string)($_GET['q'] ?? ''));

$flash = $_SESSION['kp_worker_flash'] ?? '';
unset($_SESSION['kp_worker_flash']);

$counts = ['Pending' => 0, 'Filed' => 0, 'Closed' => 0, 'Rejected' => 0, 'All' => 0];
foreach ($pdo->query('SELECT status, COUNT(*) AS total FROM barangay_complaint GROUP BY status') as $row) {
    $key = in_array($row['status'], BarangayComplaint::CLOSING_STATUSES, true) ? 'Closed' : $row['status'];
    $counts[$key] = ($counts[$key] ?? 0) + (int)$row['total'];
    $counts['All'] += (int)$row['total'];
}

$where = [];
$params = [];
if ($statusFilter === 'Closed') {
    $where[] = "c.status IN ('Settled', 'Dismissed', 'Referred')";
} elseif ($statusFilter !== 'All') {
    $where[] = 'c.status = :status';
    $params[':status'] = $statusFilter;
}
if ($search !== '') {
    $where[] = '(c.reference_no LIKE :q1 OR c.case_no LIKE :q2 OR c.complainants LIKE :q3 OR c.respondents LIKE :q4 OR c.complaint_for LIKE :q5)';
    foreach (['q1', 'q2', 'q3', 'q4', 'q5'] as $key) {
        $params[':' . $key] = '%' . $search . '%';
    }
}
$sql = 'SELECT c.complaint_id, c.reference_no, c.case_no, c.complainants, c.respondents, c.complaint_for,
               c.status, c.residency_status, c.created_at, c.received_at
        FROM barangay_complaint c'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY c.created_at ' . ($statusFilter === 'Pending' ? 'ASC' : 'DESC') . ', c.complaint_id DESC';
$query = $pdo->prepare($sql);
$query->execute($params);
$complaints = $query->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Barangay Complaints</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'kp_complaints'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <h2>Barangay Complaints</h2>
                <p class="page-subtitle">KP Form No. 7 complaints. Verify each complainant lives in the barangay before receiving and filing the case.</p>
            </div>
            <div class="topbar-actions">
                <a class="ui-btn ui-btn-outline" href="print_report.php?sections[]=kp">Print Summary</a>
            </div>
        </div>

        <?php if ($flash !== ''): ?><div class="ui-alert ui-alert-success" role="status"><?= kp_e($flash) ?></div><?php endif; ?>

        <nav class="page-tabs" aria-label="Complaint status">
            <?php foreach ($tabs as $key => $label): ?>
                <a href="kp_complaints.php?status=<?= kp_e($key) ?>" class="<?= $statusFilter === $key ? 'is-active' : '' ?>">
                    <?= kp_e($label) ?> <span class="tab-count"><?= (int)$counts[$key] ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <section class="panel">
            <div class="toolbar">
                <form method="get" class="search-form">
                    <input type="hidden" name="status" value="<?= kp_e($statusFilter) ?>">
                    <input class="search-input" type="search" name="q" value="<?= kp_e($search) ?>" placeholder="Search case no., reference, complainant, respondent…">
                    <button class="search-btn" type="submit">Search</button>
                    <?php if ($search !== ''): ?><a class="search-clear" href="kp_complaints.php?status=<?= kp_e($statusFilter) ?>">Clear</a><?php endif; ?>
                </form>
            </div>
            <div class="table-wrapper compact">
                <table class="applicant-table">
                    <colgroup>
                        <col style="width: 15%"><col style="width: 20%"><col style="width: 20%"><col style="width: 19%"><col style="width: 13%"><col style="width: 13%">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Case / Reference</th>
                            <th>Complainant</th>
                            <th>Respondent</th>
                            <th>For</th>
                            <th>Status</th>
                            <th class="col-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($complaints as $complaint): ?>
                        <?php
                        $complainantList = BarangayComplaint::lines($complaint['complainants']);
                        $respondentList = BarangayComplaint::lines($complaint['respondents']);
                        $status = (string)$complaint['status'];
                        ?>
                        <tr>
                            <td>
                                <span class="cell-main"><?= kp_e($complaint['case_no'] ?: $complaint['reference_no']) ?></span>
                                <span class="cell-sub"><?= $complaint['case_no'] ? kp_e($complaint['reference_no']) . ' · ' : '' ?><?= kp_e(date('M j, Y', strtotime($complaint['created_at']))) ?></span>
                            </td>
                            <td>
                                <?= kp_e($complainantList[0] ?? '—') ?>
                                <?php if (count($complainantList) > 1): ?><span class="cell-sub">+<?= count($complainantList) - 1 ?> more</span><?php endif; ?>
                            </td>
                            <td>
                                <?= kp_e($respondentList[0] ?? '—') ?>
                                <?php if (count($respondentList) > 1): ?><span class="cell-sub">+<?= count($respondentList) - 1 ?> more</span><?php endif; ?>
                            </td>
                            <td><?= kp_e($complaint['complaint_for']) ?></td>
                            <td><span class="status-badge status-<?= kp_e(BarangayComplaint::statusClass($status)) ?>"><?= kp_e(BarangayComplaint::STATUS_LABELS[$status] ?? $status) ?></span></td>
                            <td class="col-actions">
                                <div class="table-actions">
                                    <a class="ui-btn ui-btn-sm<?= $status === 'Pending' ? '' : ' ui-btn-outline' ?>" href="kp_complaint_view.php?id=<?= (int)$complaint['complaint_id'] ?>"><?= $status === 'Pending' ? 'Verify' : 'Open' ?></a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$complaints): ?>
                        <tr><td colspan="6" class="empty-message"><?= $search !== '' ? 'No complaints match your search.' : 'No complaints in this list.' ?></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
</body>
</html>
