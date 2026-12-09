<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';
require_once __DIR__ . '/../classes/complaint_report.php';
require_once __DIR__ . '/../classes/barangay_complaint.php';
require_once __DIR__ . '/../classes/budget_monitor.php';

function rp_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function rp_date(string $value, string $fallback): string
{
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : $fallback;
}

/** Report queries that failed, e.g. because a migration was not imported yet. */
$rpFailures = [];

/** Runs a report query; returns [] and records the failure if a table is missing. */
function rp_rows(PDO $pdo, string $sql, array $params, string $label = ''): array
{
    global $rpFailures;
    try {
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $exception) {
        error_log('Report query failed: ' . $exception->getMessage());
        if ($label !== '') {
            $rpFailures[$label] = true;
        }
        return [];
    }
}

function rp_value(PDO $pdo, string $sql, string $label = '')
{
    $rows = rp_rows($pdo, $sql, [], $label);
    return $rows ? reset($rows[0]) : 0;
}

$sectionLabels = [
    'applications' => 'Financial Aid Applications',
    'releases' => 'Assistance Released',
    'kp' => 'Barangay Complaints (KP Form 7)',
    'reports' => 'Community Reports',
    'certificates' => 'Certificate / Clearance Requests',
    'beneficiaries' => 'Beneficiary Statistics',
    'budget' => 'Budget Monitoring',
];
$selected = array_values(array_intersect(array_keys($sectionLabels), (array)($_GET['sections'] ?? array_keys($sectionLabels))));
if (!$selected) {
    $selected = array_keys($sectionLabels);
}
// Default to every record on file so the report matches the dashboards.
$earliestDates = [];
foreach ([
    'SELECT DATE(MIN(application_date)) FROM application',
    'SELECT DATE(MIN(release_date)) FROM assistance_release',
    'SELECT DATE(MIN(created_at)) FROM barangay_complaint',
    'SELECT DATE(MIN(created_at)) FROM complaint_report',
    'SELECT DATE(MIN(created_at)) FROM certificate_request',
] as $earliestSql) {
    $value = (string)rp_value($pdo, $earliestSql);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        $earliestDates[] = $value;
    }
}
$earliest = $earliestDates ? min($earliestDates) : '';
$earliest = $earliest !== '' && $earliest !== '0' ? $earliest : date('Y-01-01');
$period = (string)($_GET['period'] ?? (isset($_GET['from']) || isset($_GET['to']) ? 'custom' : 'all'));
if ($period === 'month') {
    $from = date('Y-m-01');
    $to = date('Y-m-d');
} elseif ($period === 'year') {
    $from = date('Y-01-01');
    $to = date('Y-m-d');
} elseif ($period === 'custom') {
    $from = rp_date((string)($_GET['from'] ?? ''), $earliest);
    $to = rp_date((string)($_GET['to'] ?? ''), date('Y-m-d'));
} else {
    $period = 'all';
    $from = min($earliest, date('Y-m-d'));
    $to = date('Y-m-d');
}
if ($from > $to) {
    [$from, $to] = [$to, $from];
}
$range = [':from' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59'];
$preparedBy = trim(($_SESSION['FNAME'] ?? '') . ' ' . ($_SESSION['LNAME'] ?? ''));

$data = [];
if (in_array('applications', $selected, true)) {
    $data['app_status'] = rp_rows($pdo,
        "SELECT status, COUNT(*) AS total FROM application
         WHERE application_date BETWEEN :from AND :to GROUP BY status", $range, 'applications');
    $data['app_program'] = rp_rows($pdo,
        "SELECT aid_type,
                COUNT(*) AS total,
                SUM(status = 'Pending') AS pending,
                SUM(status = 'Approved') AS approved,
                SUM(status = 'Rejected') AS rejected
         FROM application WHERE application_date BETWEEN :from AND :to
         GROUP BY aid_type ORDER BY total DESC, aid_type", $range, 'applications');
}
if (in_array('releases', $selected, true)) {
    $releaseRange = [':from' => $from, ':to' => $to];
    $data['rel_month'] = rp_rows($pdo,
        "SELECT DATE_FORMAT(release_date, '%Y-%m') AS month, COUNT(*) AS releases,
                COUNT(DISTINCT applicant_id) AS beneficiaries, SUM(amount) AS amount
         FROM assistance_release WHERE release_date BETWEEN :from AND :to
         GROUP BY month ORDER BY month", $releaseRange, 'releases');
    $data['rel_program'] = rp_rows($pdo,
        "SELECT a.aid_type, COUNT(*) AS releases, SUM(r.amount) AS amount
         FROM assistance_release r INNER JOIN application a ON a.applicant_id = r.applicant_id
         WHERE r.release_date BETWEEN :from AND :to
         GROUP BY a.aid_type ORDER BY amount DESC", $releaseRange, 'releases');
}
if (in_array('kp', $selected, true)) {
    $data['kp_status'] = rp_rows($pdo,
        "SELECT status, COUNT(*) AS total FROM barangay_complaint
         WHERE created_at BETWEEN :from AND :to GROUP BY status", $range, 'kp');
    $data['kp_cases'] = rp_rows($pdo,
        "SELECT case_no, reference_no, complainants, respondents, complaint_for, status, received_at, created_at
         FROM barangay_complaint
         WHERE created_at BETWEEN :from AND :to AND status <> 'Rejected'
         ORDER BY COALESCE(received_at, created_at), complaint_id", $range, 'kp');
}
if (in_array('reports', $selected, true)) {
    $data['cr_category'] = rp_rows($pdo,
        "SELECT category, COUNT(*) AS total,
                SUM(status = 'Pending') AS pending, SUM(status = 'Valid') AS valid, SUM(status = 'Invalid') AS invalid
         FROM complaint_report WHERE created_at BETWEEN :from AND :to
         GROUP BY category ORDER BY total DESC, category", $range, 'reports');
}
if (in_array('certificates', $selected, true)) {
    $data['cert'] = rp_rows($pdo,
        "SELECT certificate_type, COUNT(*) AS total,
                SUM(status = 'Pending') AS pending, SUM(status = 'Approved') AS approved,
                SUM(status = 'Released') AS released, SUM(status = 'Rejected') AS rejected
         FROM certificate_request WHERE created_at BETWEEN :from AND :to
         GROUP BY certificate_type ORDER BY certificate_type", $range, 'certificates');
}

if (in_array('beneficiaries', $selected, true)) {
    $releaseRange = [':from' => $from, ':to' => $to];
    $data['ben_program'] = rp_rows($pdo,
        "SELECT a.aid_type,
                COUNT(DISTINCT CASE WHEN a.status = 'Approved' THEN a.applicant_id END) AS approved,
                COUNT(DISTINCT r.applicant_id) AS served,
                COALESCE(SUM(r.amount), 0) AS amount
         FROM application a
         LEFT JOIN assistance_release r ON r.applicant_id = a.applicant_id AND r.release_date BETWEEN :from AND :to
         GROUP BY a.aid_type ORDER BY served DESC, a.aid_type", $releaseRange, 'beneficiaries');
    $data['ben_gender'] = rp_rows($pdo,
        "SELECT COALESCE(NULLIF(a.gender, ''), 'Not recorded') AS gender, COUNT(DISTINCT a.applicant_id) AS total
         FROM assistance_release r INNER JOIN application a ON a.applicant_id = r.applicant_id
         WHERE r.release_date BETWEEN :from AND :to
         GROUP BY gender ORDER BY total DESC", $releaseRange, 'beneficiaries');
    $data['ben_repeat'] = (int)rp_value($pdo,
        "SELECT COUNT(*) FROM (SELECT resident_id FROM application WHERE resident_id IS NOT NULL AND status = 'Approved'
         GROUP BY resident_id HAVING COUNT(*) > 1) x", 'beneficiaries');
}
if (in_array('budget', $selected, true)) {
    $budgetYear = (int)substr($to, 0, 4);
    $data['budget'] = BudgetMonitor::summary($pdo, $budgetYear);
}

// Current totals, not limited to the period, so they match the dashboards.
$glance = [
    'Registered residents' => (int)rp_value($pdo, 'SELECT COUNT(*) FROM resident_information'),
    'Registered households' => (int)rp_value($pdo, 'SELECT COUNT(*) FROM household_record'),
    'Applications (all)' => (int)rp_value($pdo, 'SELECT COUNT(*) FROM application'),
    'Pending applications' => (int)rp_value($pdo, "SELECT COUNT(*) FROM application WHERE status = 'Pending'"),
    'Approved beneficiaries' => (int)rp_value($pdo, "SELECT COUNT(*) FROM application WHERE status = 'Approved'"),
    'Total aid released' => '₱' . number_format((float)rp_value($pdo, 'SELECT COALESCE(SUM(amount), 0) FROM assistance_release'), 2),
];

function rp_sum(array $rows, string $key): float
{
    return array_sum(array_map(static fn($row) => (float)($row[$key] ?? 0), $rows));
}

$sectionNumber = 0;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Barangay Summary Report <?= rp_e($from) ?> to <?= rp_e($to) ?></title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
    <style>
        .report-controls { display: grid; grid-template-columns: repeat(3, minmax(150px, 200px)) minmax(0, 1fr); align-items: end; gap: 14px 18px; }
        .report-controls fieldset { grid-column: 1 / -1; order: 3; min-width: 0; margin: 0; padding: 0; border: 0; }
        .report-controls legend { margin-bottom: 6px; color: var(--muted); font-size: 13px; font-weight: 600; }
        .report-controls .chip-group label { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border: 1px solid var(--border); border-radius: 999px; background: var(--surface); font-size: 12px; font-weight: 600; cursor: pointer; }
        .report-controls .chip-group input { accent-color: var(--primary); }
        .report-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; grid-column: 4; }
        .report-glance { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0; margin: 12px 0 4px; border: 1px solid #bbb; }
        .report-glance div { padding: 7px 9px; border-right: 1px solid #ddd; border-bottom: 1px solid #ddd; }
        .report-glance span { display: block; color: #555; font-size: 8.5pt; }
        .report-glance strong { font-size: 12pt; color: #0b3d6b; }
        .report-missing { margin: 4px 0; padding: 6px 8px; border: 1px dashed #b45309; color: #92400e; font-size: 9pt; }

        .report-sheet { width: 100%; max-width: 210mm; margin: 0 auto 30px; padding: 16mm 15mm; background: #fff; color: #111; border: 1px solid var(--border); box-shadow: var(--shadow); font-family: Arial, Helvetica, sans-serif; font-size: 10.5pt; line-height: 1.4; }
        .letterhead { display: grid; grid-template-columns: 64px 1fr 64px; align-items: center; gap: 12px; padding-bottom: 10px; border-bottom: 2px solid #0b3d6b; text-align: center; }
        .letterhead img { width: 64px; height: 64px; border-radius: 50%; object-fit: cover; }
        .letterhead p { margin: 0; line-height: 1.3; }
        .letterhead .lh-name { font-size: 13pt; font-weight: 700; color: #0b3d6b; }
        .report-title { margin: 16px 0 2px; text-align: center; font-size: 14pt; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
        .report-period { margin: 0 0 14px; text-align: center; color: #444; }
        .report-meta { display: flex; justify-content: space-between; gap: 10px; margin-bottom: 8px; color: #555; font-size: 9pt; }
        .report-section { margin-top: 18px; break-inside: avoid; }
        .report-section h3 { margin: 0 0 6px; padding: 0 0 4px; border-bottom: 1px solid #999; color: #0b3d6b; font-size: 11.5pt; }
        .report-section h4 { margin: 10px 0 4px; font-size: 10pt; color: #333; }
        .report-table { width: 100%; border-collapse: collapse; font-size: 9.5pt; }
        .report-table th, .report-table td { padding: 5px 7px; border: 1px solid #bbb; text-align: left; vertical-align: top; }
        .report-table thead th { background: #eef2f7; color: #0b3d6b; font-weight: 700; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .report-table .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .report-table tfoot td { font-weight: 700; background: #f8fafc; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .report-empty { margin: 4px 0; color: #666; font-style: italic; }
        .print-frame { width: 100%; border-collapse: collapse; }
        .print-frame > thead, .print-frame > tfoot { display: none; }
        table.print-frame > * > tr > td { padding: 0 !important; border: 0 !important; background: transparent !important; font-size: inherit !important; vertical-align: top; }
        table.print-frame > tbody > tr { break-inside: auto !important; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 40px; break-inside: avoid; }
        .signatures .sig-line { margin-top: 34px; padding-top: 4px; border-top: 1px solid #000; text-align: center; font-weight: 700; }
        .signatures .sig-role { text-align: center; font-size: 9pt; color: #333; }
        @media (max-width: 900px) { .report-controls { grid-template-columns: 1fr 1fr; } .report-actions { grid-column: 1 / -1; justify-content: flex-start; } }
        @media print {
            /* Zero page margin stops the browser printing its own date, title, URL and page number. */
            @page { size: A4; margin: 0; }
            body, .main-content { padding: 0 !important; }
            .report-sheet { max-width: none; margin: 0; padding: 0 12mm; border: 0; box-shadow: none; }
            .print-frame > thead, .print-frame > tfoot { display: table-header-group !important; }
            .print-frame > tfoot { display: table-footer-group !important; }
            .print-frame > thead > tr > td { height: 12mm !important; }
            .print-frame > tfoot > tr > td { height: 12mm !important; }
            .report-table th, .report-table td { border: 1px solid #888 !important; background: transparent; padding: 4px 6px !important; font-size: 9.5pt !important; }
            .report-table thead th { background: #eef2f7 !important; color: #000 !important; }
            .topbar { display: none !important; }
        }
    </style>
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'print_report'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <h2>Print Reports</h2>
                <p class="page-subtitle">Choose the period and sections, check the preview, then print or save as PDF.</p>
            </div>
        </div>

        <section class="panel no-print">
            <form method="get" class="report-controls">
                <label class="form-field"><span class="muted" style="font-size:13px;font-weight:600">Period</span>
                    <select name="period" id="reportPeriod">
                        <?php foreach (['all' => 'All records', 'month' => 'This month', 'year' => 'This year', 'custom' => 'Custom dates'] as $periodKey => $periodLabel): ?>
                            <option value="<?= $periodKey ?>" <?= $period === $periodKey ? 'selected' : '' ?>><?= $periodLabel ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field"><span class="muted" style="font-size:13px;font-weight:600">From</span><input class="form-control" type="date" name="from" value="<?= rp_e($from) ?>" max="<?= rp_e(date('Y-m-d')) ?>"></label>
                <label class="form-field"><span class="muted" style="font-size:13px;font-weight:600">To</span><input class="form-control" type="date" name="to" value="<?= rp_e($to) ?>"></label>
                <fieldset>
                    <legend>Sections</legend>
                    <div class="chip-group">
                        <?php foreach ($sectionLabels as $key => $label): ?>
                            <label><input type="checkbox" name="sections[]" value="<?= rp_e($key) ?>" <?= in_array($key, $selected, true) ? 'checked' : '' ?>><?= rp_e($label) ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <div class="report-actions">
                    <button type="submit" class="ui-btn ui-btn-outline" data-no-icon><i data-icon="refresh"></i>Update Preview</button>
                    <button type="button" class="ui-btn" onclick="window.print()">Print Report</button>
                </div>
            </form>
        </section>

        <article class="report-sheet">
            <table class="print-frame" role="presentation"><thead><tr><td></td></tr></thead><tfoot><tr><td></td></tr></tfoot><tbody><tr><td>
            <header class="letterhead">
                <img src="../logo.jpg" alt="">
                <div>
                    <p>Republic of the Philippines</p>
                    <p>City of <?= rp_e(BarangayComplaint::CITY) ?></p>
                    <p class="lh-name">Barangay <?= rp_e(BarangayComplaint::BARANGAY) ?></p>
                </div>
                <span></span>
            </header>

            <h1 class="report-title">Barangay Summary Report</h1>
            <p class="report-period"><?= $period === 'all' ? 'All records' : 'For the period' ?> <?= rp_e(date('F j, Y', strtotime($from))) ?> to <?= rp_e(date('F j, Y', strtotime($to))) ?></p>
            <div class="report-meta">
                <span>Generated: <?= rp_e(date('F j, Y g:i A')) ?></span>
                <span>Prepared by: <?= rp_e($preparedBy ?: 'Barangay Worker') ?></span>
            </div>
            <div class="report-glance" aria-label="Current totals">
                <?php foreach ($glance as $glanceLabel => $glanceValue): ?>
                    <div><span><?= rp_e($glanceLabel) ?> (as of today)</span><strong><?= rp_e(is_int($glanceValue) ? number_format($glanceValue) : $glanceValue) ?></strong></div>
                <?php endforeach; ?>
            </div>
            <?php $missingNote = static function (string $key) use ($rpFailures) {
                return !empty($rpFailures[$key]) ? '<p class="report-missing">This section could not be read from the database. Import the latest migration files, then refresh this report.</p>' : '';
            }; ?>

            <?php if (in_array('applications', $selected, true)): $sectionNumber++; ?>
                <?php
                $byStatus = array_column($data['app_status'], 'total', 'status');
                $appTotal = array_sum($byStatus);
                ?>
                <section class="report-section">
                    <h3><?= $sectionNumber ?>. <?= rp_e($sectionLabels['applications']) ?></h3>
                    <?= $missingNote('applications') ?>
                    <table class="report-table">
                        <thead><tr><th>Total received</th><th class="num">Pending</th><th class="num">Approved</th><th class="num">Rejected</th></tr></thead>
                        <tbody><tr>
                            <td class="num" style="text-align:left"><?= number_format($appTotal) ?></td>
                            <td class="num"><?= number_format((int)($byStatus['Pending'] ?? 0)) ?></td>
                            <td class="num"><?= number_format((int)($byStatus['Approved'] ?? 0)) ?></td>
                            <td class="num"><?= number_format((int)($byStatus['Rejected'] ?? 0)) ?></td>
                        </tr></tbody>
                    </table>
                    <h4>By program</h4>
                    <?php if ($data['app_program']): ?>
                        <table class="report-table">
                            <thead><tr><th>Program</th><th class="num">Applications</th><th class="num">Pending</th><th class="num">Approved</th><th class="num">Rejected</th></tr></thead>
                            <tbody>
                            <?php foreach ($data['app_program'] as $row): ?>
                                <tr>
                                    <td><?= rp_e($row['aid_type']) ?></td>
                                    <td class="num"><?= number_format((int)$row['total']) ?></td>
                                    <td class="num"><?= number_format((int)$row['pending']) ?></td>
                                    <td class="num"><?= number_format((int)$row['approved']) ?></td>
                                    <td class="num"><?= number_format((int)$row['rejected']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?><p class="report-empty">No applications in this period.</p><?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if (in_array('releases', $selected, true)): $sectionNumber++; ?>
                <section class="report-section">
                    <h3><?= $sectionNumber ?>. <?= rp_e($sectionLabels['releases']) ?></h3>
                    <?= $missingNote('releases') ?>
                    <?php if ($data['rel_month']): ?>
                        <table class="report-table">
                            <thead><tr><th>Month</th><th class="num">Releases</th><th class="num">Beneficiaries</th><th class="num">Amount (₱)</th></tr></thead>
                            <tbody>
                            <?php foreach ($data['rel_month'] as $row): ?>
                                <tr>
                                    <td><?= rp_e(date('F Y', strtotime($row['month'] . '-01'))) ?></td>
                                    <td class="num"><?= number_format((int)$row['releases']) ?></td>
                                    <td class="num"><?= number_format((int)$row['beneficiaries']) ?></td>
                                    <td class="num"><?= number_format((float)$row['amount'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                            <tfoot><tr><td>Total</td><td class="num"><?= number_format(rp_sum($data['rel_month'], 'releases')) ?></td><td class="num">—</td><td class="num"><?= number_format(rp_sum($data['rel_month'], 'amount'), 2) ?></td></tr></tfoot>
                        </table>
                        <h4>By program</h4>
                        <table class="report-table">
                            <thead><tr><th>Program</th><th class="num">Releases</th><th class="num">Amount (₱)</th></tr></thead>
                            <tbody>
                            <?php foreach ($data['rel_program'] as $row): ?>
                                <tr><td><?= rp_e($row['aid_type']) ?></td><td class="num"><?= number_format((int)$row['releases']) ?></td><td class="num"><?= number_format((float)$row['amount'], 2) ?></td></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?><p class="report-empty">No assistance was released in this period.</p><?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if (in_array('kp', $selected, true)): $sectionNumber++; ?>
                <?php $kpStatus = array_column($data['kp_status'], 'total', 'status'); ?>
                <section class="report-section">
                    <h3><?= $sectionNumber ?>. <?= rp_e($sectionLabels['kp']) ?></h3>
                    <?= $missingNote('kp') ?>
                    <table class="report-table">
                        <thead><tr><th>Total</th><th class="num">Pending verification</th><th class="num">Filed (ongoing)</th><th class="num">Settled</th><th class="num">Dismissed</th><th class="num">Referred</th><th class="num">Returned</th></tr></thead>
                        <tbody><tr>
                            <td><?= number_format(array_sum($kpStatus)) ?></td>
                            <?php foreach (['Pending', 'Filed', 'Settled', 'Dismissed', 'Referred', 'Rejected'] as $status): ?>
                                <td class="num"><?= number_format((int)($kpStatus[$status] ?? 0)) ?></td>
                            <?php endforeach; ?>
                        </tr></tbody>
                    </table>
                    <h4>Case list</h4>
                    <?php if ($data['kp_cases']): ?>
                        <table class="report-table">
                            <thead><tr><th>Case No.</th><th>Complainant/s</th><th>Respondent/s</th><th>For</th><th>Filed</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php foreach ($data['kp_cases'] as $row): ?>
                                <tr>
                                    <td><?= rp_e($row['case_no'] ?: $row['reference_no']) ?></td>
                                    <td><?= rp_e(implode(', ', BarangayComplaint::lines($row['complainants']))) ?></td>
                                    <td><?= rp_e(implode(', ', BarangayComplaint::lines($row['respondents']))) ?></td>
                                    <td><?= rp_e($row['complaint_for']) ?></td>
                                    <td><?= $row['received_at'] ? rp_e(date('M j, Y', strtotime($row['received_at']))) : '—' ?></td>
                                    <td><?= rp_e(BarangayComplaint::STATUS_LABELS[$row['status']] ?? $row['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?><p class="report-empty">No complaints were filed in this period.</p><?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if (in_array('reports', $selected, true)): $sectionNumber++; ?>
                <section class="report-section">
                    <h3><?= $sectionNumber ?>. <?= rp_e($sectionLabels['reports']) ?></h3>
                    <?= $missingNote('reports') ?>
                    <?php if ($data['cr_category']): ?>
                        <table class="report-table">
                            <thead><tr><th>Category</th><th class="num">Reports</th><th class="num">Pending</th><th class="num">Valid</th><th class="num">Invalid</th></tr></thead>
                            <tbody>
                            <?php foreach ($data['cr_category'] as $row): ?>
                                <tr>
                                    <td><?= rp_e($row['category']) ?></td>
                                    <td class="num"><?= number_format((int)$row['total']) ?></td>
                                    <td class="num"><?= number_format((int)$row['pending']) ?></td>
                                    <td class="num"><?= number_format((int)$row['valid']) ?></td>
                                    <td class="num"><?= number_format((int)$row['invalid']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                            <tfoot><tr>
                                <td>Total</td>
                                <?php foreach (['total', 'pending', 'valid', 'invalid'] as $key): ?><td class="num"><?= number_format(rp_sum($data['cr_category'], $key)) ?></td><?php endforeach; ?>
                            </tr></tfoot>
                        </table>
                    <?php else: ?><p class="report-empty">No community reports in this period.</p><?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if (in_array('certificates', $selected, true)): $sectionNumber++; ?>
                <section class="report-section">
                    <h3><?= $sectionNumber ?>. <?= rp_e($sectionLabels['certificates']) ?></h3>
                    <?= $missingNote('certificates') ?>
                    <?php if ($data['cert']): ?>
                        <table class="report-table">
                            <thead><tr><th>Type</th><th class="num">Requests</th><th class="num">Pending</th><th class="num">Approved</th><th class="num">Released</th><th class="num">Rejected</th></tr></thead>
                            <tbody>
                            <?php foreach ($data['cert'] as $row): ?>
                                <tr>
                                    <td><?= rp_e($row['certificate_type']) ?></td>
                                    <?php foreach (['total', 'pending', 'approved', 'released', 'rejected'] as $key): ?><td class="num"><?= number_format((int)$row[$key]) ?></td><?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?><p class="report-empty">No certificate requests in this period.</p><?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if (in_array('beneficiaries', $selected, true)): $sectionNumber++; ?>
                <section class="report-section">
                    <h3><?= $sectionNumber ?>. <?= rp_e($sectionLabels['beneficiaries']) ?></h3>
                    <?= $missingNote('beneficiaries') ?>
                    <?php if ($data['ben_program']): ?>
                        <table class="report-table">
                            <thead><tr><th>Program</th><th class="num">Approved</th><th class="num">Served in period</th><th class="num">Amount (₱)</th><th class="num">Average per beneficiary (₱)</th></tr></thead>
                            <tbody>
                            <?php foreach ($data['ben_program'] as $row): ?>
                                <tr>
                                    <td><?= rp_e($row['aid_type']) ?></td>
                                    <td class="num"><?= number_format((int)$row['approved']) ?></td>
                                    <td class="num"><?= number_format((int)$row['served']) ?></td>
                                    <td class="num"><?= number_format((float)$row['amount'], 2) ?></td>
                                    <td class="num"><?= (int)$row['served'] > 0 ? number_format((float)$row['amount'] / (int)$row['served'], 2) : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                            <tfoot><tr><td>Total</td><td class="num"><?= number_format(rp_sum($data['ben_program'], 'approved')) ?></td><td class="num"><?= number_format(rp_sum($data['ben_program'], 'served')) ?></td><td class="num"><?= number_format(rp_sum($data['ben_program'], 'amount'), 2) ?></td><td class="num">—</td></tr></tfoot>
                        </table>
                        <?php if ($data['ben_gender']): ?>
                            <h4>Beneficiaries served by sex</h4>
                            <table class="report-table">
                                <thead><tr><?php foreach ($data['ben_gender'] as $row): ?><th class="num"><?= rp_e($row['gender']) ?></th><?php endforeach; ?></tr></thead>
                                <tbody><tr><?php foreach ($data['ben_gender'] as $row): ?><td class="num"><?= number_format((int)$row['total']) ?></td><?php endforeach; ?></tr></tbody>
                            </table>
                        <?php endif; ?>
                        <p class="report-empty" style="font-style:normal">Residents approved in more than one program (duplicate check): <strong><?= number_format((int)$data['ben_repeat']) ?></strong></p>
                    <?php else: ?><p class="report-empty">No beneficiary records yet.</p><?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if (in_array('budget', $selected, true)): $sectionNumber++; ?>
                <section class="report-section">
                    <h3><?= $sectionNumber ?>. <?= rp_e($sectionLabels['budget']) ?> (Fiscal Year <?= (int)$budgetYear ?>)</h3>
                    <?php if ($data['budget']): ?>
                        <table class="report-table">
                            <thead><tr><th>Program</th><th class="num">Allocation (₱)</th><th class="num">Released (₱)</th><th class="num">Remaining (₱)</th><th class="num">Used</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php foreach ($data['budget'] as $row): ?>
                                <tr>
                                    <td><?= rp_e($row['program_name']) ?></td>
                                    <td class="num"><?= $row['allocated_amount'] === null ? 'Not set' : number_format((float)$row['allocated_amount'], 2) ?></td>
                                    <td class="num"><?= number_format((float)$row['released_amount'], 2) ?></td>
                                    <td class="num"><?= $row['remaining'] === null ? '—' : number_format((float)$row['remaining'], 2) ?></td>
                                    <td class="num"><?= $row['allocated_amount'] === null ? '—' : round($row['used_percent']) . '%' ?></td>
                                    <td><?= rp_e($row['flag']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                            <tfoot><tr><td>Total</td><td class="num"><?= number_format(rp_sum($data['budget'], 'allocated_amount'), 2) ?></td><td class="num"><?= number_format(rp_sum($data['budget'], 'released_amount'), 2) ?></td><td class="num"><?= number_format(rp_sum(array_filter($data['budget'], static fn($row) => $row['remaining'] !== null), 'remaining'), 2) ?></td><td></td><td></td></tr></tfoot>
                        </table>
                    <?php else: ?><p class="report-missing">Budget data is not available. Import the latest migration files and set program allocations in Budget Monitoring.</p><?php endif; ?>
                </section>
            <?php endif; ?>

            <div class="signatures">
                <div>
                    <div class="muted" style="font-size:9pt">Prepared by:</div>
                    <div class="sig-line"><?= rp_e($preparedBy) ?></div>
                    <div class="sig-role">Barangay Worker</div>
                </div>
                <div>
                    <div class="muted" style="font-size:9pt">Noted by:</div>
                    <div class="sig-line"><?= rp_e(BarangayComplaint::LUPON_CHAIRMAN_NAME) ?>&nbsp;</div>
                    <div class="sig-role">Punong Barangay</div>
                </div>
            </div>
            </td></tr></tbody></table>
        </article>
    </main>
</div>
<script>
(function () {
    var period = document.getElementById('reportPeriod');
    if (!period) { return; }
    period.form.querySelectorAll('input[type="date"]').forEach(function (input) {
        input.addEventListener('change', function () { period.value = 'custom'; });
    });
})();
</script>
</body>
</html>
