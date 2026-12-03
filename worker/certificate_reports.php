<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';

function certificate_report_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$summary = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'Pending'), 0) AS pending,
            COALESCE(SUM(status = 'Approved'), 0) AS approved,
            COALESCE(SUM(status = 'Rejected'), 0) AS rejected,
            COALESCE(SUM(status = 'Released'), 0) AS released
     FROM certificate_request"
)->fetch(PDO::FETCH_ASSOC);

$residentQuery = $pdo->query(
    "SELECT ri.resident_id,
            CONCAT_WS(' ', ri.firstname, ri.middlename, ri.lastname, ri.suffix) AS resident_name,
            COUNT(CASE WHEN cr.status = 'Released' THEN cr.request_id END) AS total_issued,
            COUNT(CASE WHEN cr.status = 'Released' AND cr.certificate_type = 'Barangay Certificate' THEN cr.request_id END) AS certificates_issued,
            COUNT(CASE WHEN cr.status = 'Released' AND cr.certificate_type = 'Barangay Clearance' THEN cr.request_id END) AS clearances_issued
     FROM resident_information ri
     LEFT JOIN certificate_request cr ON cr.resident_id = ri.resident_id
     GROUP BY ri.resident_id, ri.firstname, ri.middlename, ri.lastname, ri.suffix
     ORDER BY ri.lastname, ri.firstname, ri.resident_id"
);
$residentCounts = $residentQuery->fetchAll(PDO::FETCH_ASSOC);

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="certificate-report-' . date('Ymd') . '.csv"');
    $output = fopen('php://output', 'w');
    if ($output === false) {
        http_response_code(500);
        exit('Unable to create the report download.');
    }

    fputcsv($output, ['Resident ID', 'Resident', 'Total Issued', 'Barangay Certificates', 'Barangay Clearances']);
    foreach ($residentCounts as $row) {
        fputcsv($output, [
            $row['resident_id'],
            $row['resident_name'],
            $row['total_issued'],
            $row['certificates_issued'],
            $row['clearances_issued'],
        ]);
    }
    fclose($output);
    exit();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Certificate Reports</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'certificate_reports'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <h2>Certificate / Clearance Reports</h2>
            <a class="search-clear" href="?export=csv">Export Resident Counts</a>
        </div>
        <section class="panel">
            <h3>Request status summary</h3>
            <div class="report-cards">
                <?php foreach ([
                    'Total Requests' => 'total',
                    'Pending' => 'pending',
                    'Approved' => 'approved',
                    'Rejected' => 'rejected',
                    'Released / Issued' => 'released',
                ] as $label => $key): ?>
                    <div class="report-card">
                        <p><?= certificate_report_escape($label) ?></p>
                        <strong><?= number_format((int)$summary[$key]) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="panel">
            <h3>Issued certificates by resident</h3>
            <p>Only requests marked Released / Issued are included in these counts.</p>
            <div class="table-wrapper">
                <table class="applicant-table">
                    <thead>
                    <tr>
                        <th>Resident ID</th>
                        <th>Resident</th>
                        <th>Total Issued</th>
                        <th>Barangay Certificates</th>
                        <th>Barangay Clearances</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($residentCounts as $row): ?>
                        <tr>
                            <td><?= (int)$row['resident_id'] ?></td>
                            <td><?= certificate_report_escape($row['resident_name']) ?></td>
                            <td><?= number_format((int)$row['total_issued']) ?></td>
                            <td><?= number_format((int)$row['certificates_issued']) ?></td>
                            <td><?= number_format((int)$row['clearances_issued']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$residentCounts): ?>
                        <tr><td colspan="5">No residents are registered.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <p><button onclick="window.print()">Print Report</button></p>
    </main>
</div>
</body>
</html>
