<?php
session_start();
require_once __DIR__ . '/auth.php';
if (!isset($_SESSION['user_id'], $_SESSION['role']) || $_SESSION['role'] !== 'worker') {
    header('Location: ../index.php');
    exit;
}
require_once '../dbconn.php';

function e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

$rows = $pdo->query(
    "SELECT a.applicant_id, a.resident_id, a.reference_no, a.firstname, a.middlename, a.lastname, a.aid_type,
            a.email, a.contact, a.application_date,
            COALESCE((SELECT SUM(r.amount) FROM assistance_release r WHERE r.applicant_id = a.applicant_id), 0) AS total_received,
            (SELECT MAX(r.release_date) FROM assistance_release r WHERE r.applicant_id = a.applicant_id) AS last_release,
            (SELECT COUNT(*) FROM application d WHERE d.resident_id = a.resident_id AND a.resident_id IS NOT NULL
                AND d.status = 'Approved' AND d.applicant_id <> a.applicant_id) AS other_approved
     FROM application a
     WHERE a.status = 'Approved'
     ORDER BY a.lastname, a.firstname"
)->fetchAll(PDO::FETCH_ASSOC);

$programs = array_values(array_unique(array_column($rows, 'aid_type')));
sort($programs);
$search = trim((string)($_GET['q'] ?? ''));
$program = in_array($_GET['program'] ?? '', $programs, true) ? $_GET['program'] : '';
$released = (string)($_GET['released'] ?? '');
$list = array_values(array_filter($rows, static function ($row) use ($search, $program, $released) {
    if ($program !== '' && $row['aid_type'] !== $program) {
        return false;
    }
    if ($released === 'yes' && !$row['last_release']) {
        return false;
    }
    if ($released === 'no' && $row['last_release']) {
        return false;
    }
    if ($search === '') {
        return true;
    }
    $haystack = implode(' ', [$row['reference_no'], $row['firstname'], $row['middlename'], $row['lastname'], $row['contact'], $row['email']]);
    return mb_stripos($haystack, $search, 0, 'UTF-8') !== false;
}));
$totalReleased = array_sum(array_map(static fn($row) => (float)$row['total_received'], $rows));
$awaiting = count(array_filter($rows, static fn($row) => !$row['last_release']));
$duplicates = count(array_filter($rows, static fn($row) => (int)$row['other_approved'] > 0));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Beneficiaries</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'beneficiaries'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <h2>Beneficiaries</h2>
                <p class="page-subtitle">Approved applicants, what they have received, and residents approved in more than one program.</p>
            </div>
            <div class="topbar-actions"><a class="ui-btn ui-btn-outline" href="print_report.php?sections[]=beneficiaries&amp;sections[]=releases">Print Beneficiary Report</a></div>
        </div>

        <div class="stats-container worker-stats">
            <div class="stat-card"><p>Approved Beneficiaries</p><h1><?= count($rows) ?></h1></div>
            <div class="stat-card"><p>Awaiting Release</p><h1><?= $awaiting ?></h1></div>
            <div class="stat-card"><p>Total Released</p><h1>₱<?= number_format($totalReleased, 2) ?></h1></div>
            <div class="stat-card"><p>Possible Duplicates</p><h1><?= $duplicates ?></h1></div>
        </div>

        <section class="panel">
            <form method="get" class="filter-bar">
                <label class="filter-grow">Search
                    <input class="search-input" type="search" name="q" value="<?= e($search) ?>" placeholder="Name, reference no., contact…">
                </label>
                <label>Program
                    <select name="program">
                        <option value="">All programs</option>
                        <?php foreach ($programs as $name): ?><option value="<?= e($name) ?>" <?= $program === $name ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label>Release
                    <select name="released">
                        <option value="">Any</option>
                        <option value="yes" <?= $released === 'yes' ? 'selected' : '' ?>>Already released</option>
                        <option value="no" <?= $released === 'no' ? 'selected' : '' ?>>Not yet released</option>
                    </select>
                </label>
                <div class="filter-actions">
                    <button type="submit" class="search-btn">Search</button>
                    <?php if ($search !== '' || $program !== '' || $released !== ''): ?><a class="search-clear" href="beneficiaries.php">Clear</a><?php endif; ?>
                </div>
            </form>
            <div class="table-wrapper">
                <table class="applicant-table">
                    <thead>
                    <tr>
                        <th scope="col">Beneficiary</th>
                        <th scope="col">Program</th>
                        <th scope="col">Contact</th>
                        <th scope="col" class="col-num">Received</th>
                        <th scope="col">Last Release</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($list as $r): ?>
                        <tr>
                            <td>
                                <span class="cell-main"><?= e(trim($r['firstname'] . ' ' . $r['lastname'])) ?></span>
                                <span class="cell-sub"><?= e($r['reference_no'] ?: '#' . $r['applicant_id']) ?><?= (int)$r['other_approved'] > 0 ? ' · also approved in ' . (int)$r['other_approved'] . ' other program(s)' : '' ?></span>
                            </td>
                            <td><span class="benefit-badge"><?= e($r['aid_type']) ?></span></td>
                            <td><?= e($r['contact'] ?: $r['email']) ?></td>
                            <td class="col-num"><?= (float)$r['total_received'] > 0 ? '₱' . number_format((float)$r['total_received'], 2) : '—' ?></td>
                            <td><?= $r['last_release'] ? e(date('M j, Y', strtotime($r['last_release']))) : '<span class="status-badge status-pending">Not yet released</span>' ?></td>
                            <td class="col-actions"><div class="table-actions"><a class="ui-btn ui-btn-sm ui-btn-outline" href="application_view.php?id=<?= (int)$r['applicant_id'] ?>">View</a></div></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$list): ?>
                        <tr><td colspan="6" class="empty-message"><?= $rows ? 'No beneficiaries match these filters.' : 'No approved beneficiaries yet.' ?></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
</body>
</html>
