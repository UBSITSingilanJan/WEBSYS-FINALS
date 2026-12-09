<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';

function report_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$summary = $pdo->query(
    "SELECT COUNT(*) AS applicants,
            COALESCE(SUM(status = 'Pending'), 0) AS pending,
            COALESCE(SUM(status = 'Approved'), 0) AS approved,
            COALESCE(SUM(status = 'Rejected'), 0) AS rejected,
            COUNT(DISTINCT CASE WHEN status = 'Approved' THEN COALESCE(user_id, resident_id, applicant_id) END) AS beneficiaries
     FROM application"
)->fetch(PDO::FETCH_ASSOC);

$byProgram = $pdo->query(
    "SELECT p.program_name,
            COUNT(a.applicant_id) AS applicants,
            COALESCE(SUM(a.status = 'Approved'), 0) AS approved,
            COALESCE(SUM(a.status = 'Rejected'), 0) AS rejected
     FROM assistance_program p
     LEFT JOIN application a ON a.aid_type = p.program_name
     GROUP BY p.program_id, p.program_name
     ORDER BY p.program_name"
)->fetchAll(PDO::FETCH_ASSOC);

$monthly = $pdo->query(
    "SELECT DATE_FORMAT(release_date, '%Y-%m') AS month, COUNT(*) AS releases
     FROM assistance_release
     GROUP BY DATE_FORMAT(release_date, '%Y-%m')
     ORDER BY month DESC
     LIMIT 12"
)->fetchAll(PDO::FETCH_ASSOC);

$certificateSummary = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'Pending'), 0) AS pending,
            COALESCE(SUM(status = 'Approved'), 0) AS approved,
            COALESCE(SUM(status = 'Rejected'), 0) AS rejected,
            COALESCE(SUM(status = 'Released'), 0) AS released
     FROM certificate_request"
)->fetch(PDO::FETCH_ASSOC);

$residentCertificateQuery = $pdo->query(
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
$residentCertificateCounts = $residentCertificateQuery->fetchAll(PDO::FETCH_ASSOC);

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="financial-aid-report-' . date('Ymd') . '.csv"');
    $output = fopen('php://output', 'w');
    if ($output === false) {
        http_response_code(500);
        exit('Unable to generate the report.');
    }

    fputcsv($output, ['Program', 'Applicants', 'Approved', 'Rejected']);
    foreach ($byProgram as $row) {
        $programName = (string)$row['program_name'];
        if (preg_match('/^[\t\r\n ]*[=+\-@]/', $programName) === 1) {
            $programName = "'" . $programName;
        }
        fputcsv($output, [$programName, $row['applicants'], $row['approved'], $row['rejected']]);
    }
    fclose($output);
    exit();
}

if (($_GET['export'] ?? '') === 'certificates_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="certificate-report-' . date('Ymd') . '.csv"');
    $output = fopen('php://output', 'w');
    if ($output === false) {
        http_response_code(500);
        exit('Unable to generate the certificate report.');
    }

    fputcsv($output, ['Resident ID', 'Resident', 'Total Issued', 'Barangay Certificates', 'Barangay Clearances']);
    foreach ($residentCertificateCounts as $row) {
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
    <title>Reports and Analytics</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
    <link rel="stylesheet" href="reports.css?v=<?= (int)filemtime(__DIR__ . '/reports.css') ?>">
</head>
<body class="reports-page">
<div class="dashboard">
    <?php $activePage = 'reports'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <h2>Reports and Analytics</h2>
            <div class="topbar-actions">
                <a class="search-clear" href="?export=csv">Export Program CSV</a>
                <a class="search-clear" href="?export=certificates_csv">Export Certificate Counts</a>
            </div>
        </div>

        <section class="panel">
            <h3>Application Summary</h3>
            <div class="report-cards">
                <?php foreach ([
                    'Total Applicants' => 'applicants',
                    'Pending' => 'pending',
                    'Approved' => 'approved',
                    'Rejected' => 'rejected',
                    'Approved Beneficiaries' => 'beneficiaries',
                ] as $label => $key): ?>
                    <div class="report-card">
                        <p><?= report_escape($label) ?></p>
                        <strong><?= number_format((int)($summary[$key] ?? 0)) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="panel">
            <h3>Program Performance</h3>
            <div class="table-wrapper">
                <table class="applicant-table">
                    <thead><tr><th>Program</th><th>Applicants</th><th>Approved</th><th>Rejected</th></tr></thead>
                    <tbody>
                    <?php foreach ($byProgram as $row): ?>
                        <tr>
                            <td><?= report_escape($row['program_name']) ?></td>
                            <td><?= number_format((int)$row['applicants']) ?></td>
                            <td><?= number_format((int)$row['approved']) ?></td>
                            <td><?= number_format((int)$row['rejected']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$byProgram): ?><tr><td colspan="4">No program data available.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <h3>Monthly Assistance Distribution</h3>
            <div class="table-wrapper">
                <table class="applicant-table">
                    <thead><tr><th>Month</th><th>Number of Releases</th></tr></thead>
                    <tbody>
                    <?php foreach ($monthly as $row): ?>
                        <tr>
                            <td><?= report_escape(date('F Y', strtotime($row['month'] . '-01'))) ?></td>
                            <td><?= number_format((int)$row['releases']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$monthly): ?><tr><td colspan="2">No releases recorded.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <h3>Certificate and Clearance Summary</h3>
            <div class="report-cards">
                <?php foreach ([
                    'Total Requests' => 'total',
                    'Pending' => 'pending',
                    'Approved' => 'approved',
                    'Rejected' => 'rejected',
                    'Released / Issued' => 'released',
                ] as $label => $key): ?>
                    <div class="report-card">
                        <p><?= report_escape($label) ?></p>
                        <strong><?= number_format((int)$certificateSummary[$key]) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="panel">
            <h3>Issued Certificates by Resident</h3>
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
                    <?php foreach ($residentCertificateCounts as $row): ?>
                        <tr>
                            <td><?= (int)$row['resident_id'] ?></td>
                            <td><?= report_escape($row['resident_name']) ?></td>
                            <td><?= number_format((int)$row['total_issued']) ?></td>
                            <td><?= number_format((int)$row['certificates_issued']) ?></td>
                            <td><?= number_format((int)$row['clearances_issued']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$residentCertificateCounts): ?><tr><td colspan="5">No residents are registered.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <p class="report-print-control">
            <button type="button" class="btn-primary report-print-button" onclick="window.print()">
                <svg aria-hidden="true" viewBox="0 0 24 24">
                    <path d="M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                    <path d="M7 14h10v7H7zM17 11h.01"></path>
                </svg>
                <span>Print Report</span>
            </button>
        </p>
    </main>
</div>
</body>
</html>
