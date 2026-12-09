<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';
require_once __DIR__ . '/../classes/budget_monitor.php';

function bd_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function bd_money($value): string
{
    return '₱' . number_format((float)$value, 2);
}

if (!isset($_SESSION['budget_csrf'])) {
    $_SESSION['budget_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['budget_csrf'];
$year = (int)date('Y');
$error = '';
$flash = $_SESSION['budget_flash'] ?? '';
unset($_SESSION['budget_flash']);
$editId = (int)filter_var($_GET['edit'] ?? 0, FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $programId = (int)filter_var($_POST['program_id'] ?? 0, FILTER_VALIDATE_INT);
    $amount = trim((string)($_POST['allocated_amount'] ?? ''));
    $editId = $programId;
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif ($programId <= 0) {
        $error = 'Choose a program.';
    } elseif (!is_numeric($amount) || (float)$amount < 0 || (float)$amount > 9999999999.99) {
        $error = 'Enter a valid allocation amount.';
    } else {
        $save = $pdo->prepare(
            'INSERT INTO program_budget (program_id, allocated_amount, fiscal_year, updated_by)
             VALUES (:program_id, :amount, :year, :user)
             ON DUPLICATE KEY UPDATE allocated_amount = VALUES(allocated_amount),
                 fiscal_year = VALUES(fiscal_year), updated_by = VALUES(updated_by)'
        );
        $save->execute([
            ':program_id' => $programId,
            ':amount' => number_format((float)$amount, 2, '.', ''),
            ':year' => $year,
            ':user' => (int)$_SESSION['user_id'],
        ]);
        $_SESSION['budget_flash'] = 'Program allocation saved.';
        header('Location: budget.php');
        exit();
    }
}

$rows = BudgetMonitor::summary($pdo, $year);
$totals = ['allocated' => 0.0, 'released' => 0.0, 'remaining' => 0.0, 'approved' => 0, 'alerts' => 0, 'unbudgeted' => 0];
foreach ($rows as $row) {
    $totals['allocated'] += (float)($row['allocated_amount'] ?? 0);
    $totals['released'] += (float)$row['released_amount'];
    $totals['approved'] += (int)$row['approved_count'];
    if ($row['remaining'] !== null) {
        $totals['remaining'] += (float)$row['remaining'];
    } elseif ($row['program_status'] === 'Active') {
        $totals['unbudgeted']++;
    }
    if (in_array($row['flag'], ['Low budget', 'Over budget'], true)) {
        $totals['alerts']++;
    }
}
$editRow = null;
foreach ($rows as $row) {
    if ((int)$row['program_id'] === $editId) {
        $editRow = $row;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Budget Monitoring</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'budget'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <?php if ($editRow): ?><nav class="breadcrumb"><a href="budget.php"><i data-icon="arrowLeft"></i>Budget Monitoring</a></nav><?php endif; ?>
                <h2><?= $editRow ? 'Set Allocation: ' . bd_e($editRow['program_name']) : 'Budget Monitoring' ?></h2>
                <p class="page-subtitle">Fiscal year <?= $year ?>. Released amounts and balances update automatically every time assistance is released.</p>
            </div>
            <div class="topbar-actions"><a class="ui-btn ui-btn-outline" href="print_report.php?sections[]=budget">Print Budget Report</a></div>
        </div>

        <?php if ($flash !== ''): ?><div class="ui-alert ui-alert-success" role="status"><?= bd_e($flash) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="ui-alert ui-alert-error" role="alert"><?= bd_e($error) ?></div><?php endif; ?>

        <?php if ($editRow): ?>
            <section class="panel" style="max-width: 640px">
                <div class="panel-header"><h3>Program Allocation</h3></div>
                <dl class="detail-list" style="margin-bottom: 16px">
                    <dt>Released this year</dt><dd><?= bd_money($editRow['released_amount']) ?> (<?= (int)$editRow['release_count'] ?> releases)</dd>
                    <dt>Approved applications</dt><dd><?= (int)$editRow['approved_count'] ?></dd>
                </dl>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= bd_e($csrf) ?>">
                    <input type="hidden" name="program_id" value="<?= (int)$editRow['program_id'] ?>">
                    <label>Allocated budget for <?= $year ?> (₱)
                        <input type="number" name="allocated_amount" min="0" step="0.01" required value="<?= bd_e($_POST['allocated_amount'] ?? ($editRow['allocated_amount'] ?? '')) ?>">
                    </label>
                    <div class="form-actions">
                        <a class="ui-btn ui-btn-outline" href="budget.php">Cancel</a>
                        <button type="submit" class="ui-btn">Save Allocation</button>
                    </div>
                </form>
            </section>
        <?php else: ?>
            <div class="stats-container worker-stats">
                <div class="stat-card"><p>Total Allocation</p><h1><?= bd_money($totals['allocated']) ?></h1></div>
                <div class="stat-card"><p>Total Released</p><h1><?= bd_money($totals['released']) ?></h1></div>
                <div class="stat-card"><p>Remaining Budget</p><h1><?= bd_money($totals['remaining']) ?></h1></div>
                <div class="stat-card"><p>Budget Alerts</p><h1><?= (int)$totals['alerts'] ?></h1></div>
            </div>

            <?php if ($totals['unbudgeted'] > 0 && !$editRow): ?>
                <div class="ui-alert ui-alert-warning" role="status"><i data-icon="alert"></i><span><?= (int)$totals['unbudgeted'] ?> active program(s) have no allocation for <?= $year ?>. Use Set Budget so their balance can be tracked.</span></div>
            <?php endif; ?>
            <?php if ($totals['alerts'] > 0): ?>
                <div class="ui-alert ui-alert-warning" role="status"><i data-icon="alert"></i><span><?= (int)$totals['alerts'] ?> program(s) are low on budget or over budget. Review them before approving more releases.</span></div>
            <?php endif; ?>

            <section class="panel">
                <div class="panel-header"><h3>Program Budgets</h3></div>
                <div class="table-wrapper compact">
                    <table class="applicant-table">
                        <thead>
                            <tr><th>Program</th><th class="col-num">Allocation</th><th class="col-num">Released</th><th class="col-num">Remaining</th><th>Used</th><th>Status</th><th class="col-actions">Actions</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td>
                                    <span class="cell-main"><?= bd_e($row['program_name']) ?></span>
                                    <span class="cell-sub"><?= (int)$row['approved_count'] ?> approved · <?= (int)$row['pending_count'] ?> pending<?= $row['program_status'] !== 'Active' ? ' · Inactive program' : '' ?></span>
                                </td>
                                <td class="col-num"><?= $row['allocated_amount'] !== null ? bd_money($row['allocated_amount']) : '<span class="muted">Not set</span>' ?></td>
                                <td class="col-num"><?= bd_money($row['released_amount']) ?></td>
                                <td class="col-num"><strong style="color: <?= $row['remaining'] !== null && $row['remaining'] < 0 ? 'var(--danger)' : 'inherit' ?>"><?= $row['remaining'] !== null ? bd_money($row['remaining']) : '—' ?></strong></td>
                                <td>
                                    <div class="budget-bar budget-<?= bd_e(BudgetMonitor::flagClass($row['flag'])) ?>" role="img" aria-label="<?= round($row['used_percent']) ?>% used"><span style="width: <?= round($row['used_percent'], 1) ?>%"></span></div>
                                    <span class="cell-sub"><?= $row['allocated_amount'] !== null ? round($row['used_percent']) . '% used' : '' ?></span>
                                </td>
                                <td><span class="status-badge status-<?= bd_e(BudgetMonitor::flagClass($row['flag'])) ?>"><?= bd_e($row['flag']) ?></span></td>
                                <td class="col-actions"><div class="table-actions"><a class="ui-btn ui-btn-sm ui-btn-outline" href="budget.php?edit=<?= (int)$row['program_id'] ?>" data-no-icon><i data-icon="edit"></i>Set Budget</a></div></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$rows): ?><tr><td colspan="7" class="empty-message">No programs yet. Add programs under Programs first.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
