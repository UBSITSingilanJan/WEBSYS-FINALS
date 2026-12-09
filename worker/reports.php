<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';
require_once __DIR__ . '/../classes/complaint_report.php';
require_once __DIR__ . '/../classes/notification.php';

function complaint_worker_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function complaint_worker_resident_name(array $complaint): string
{
    $name = trim(implode(' ', array_filter([
        $complaint['firstname'] ?? null,
        $complaint['middlename'] ?? null,
        $complaint['lastname'] ?? null,
        $complaint['suffix'] ?? null,
    ], static fn($part) => $part !== null && $part !== '')));

    return $name !== '' ? $name : 'Resident record unavailable';
}

if (!isset($_SESSION['complaint_review_csrf_token'])) {
    $_SESSION['complaint_review_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['complaint_review_csrf_token'];
$error = '';
$success = $_SESSION['complaint_review_flash'] ?? '';
unset($_SESSION['complaint_review_flash']);
$sidebarOverviewRequest = $_SERVER['REQUEST_METHOD'] !== 'POST'
    && ($_GET['open'] ?? '') === 'overview';
$requestedTab = $sidebarOverviewRequest
    ? 'overview'
    : ($_SERVER['REQUEST_METHOD'] === 'POST'
        ? ($_POST['active_tab'] ?? $_GET['tab'] ?? 'reports')
        : ($_GET['tab'] ?? 'reports'));
$activeTab = is_string($requestedTab) && in_array($requestedTab, ['overview', 'categories', 'reports'], true)
    ? $requestedTab
    : 'reports';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (($_POST['action'] ?? '') !== 'review_complaint') {
        $error = 'The requested action is not available.';
    } else {
        $complaintId = filter_var($_POST['complaint_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($_POST['status'] ?? '');
        $remarks = trim((string)($_POST['worker_remarks'] ?? ''));

        if (!$complaintId || $complaintId <= 0) {
            $error = 'Choose a valid complaint to review.';
        } elseif (!in_array($status, ['Valid', 'Invalid'], true)) {
            $error = 'Choose whether the complaint is valid or invalid.';
        } elseif (mb_strlen($remarks, 'UTF-8') > 5000) {
            $error = 'Review remarks must be no longer than 5,000 characters.';
        } else {
            $exists = $pdo->prepare('SELECT status FROM complaint_report WHERE complaint_id = :complaint_id');
            $exists->execute([':complaint_id' => $complaintId]);
            $currentStatus = $exists->fetchColumn();
            if ($currentStatus === false) {
                $error = 'The selected complaint could not be found.';
            } elseif ($currentStatus !== 'Pending') {
                $error = 'This complaint has already been reviewed and can no longer be changed.';
            } else {
                $update = $pdo->prepare(
                    'UPDATE complaint_report
                     SET status = :status, worker_remarks = :worker_remarks,
                         reviewed_by = :reviewed_by, reviewed_at = CURRENT_TIMESTAMP
                     WHERE complaint_id = :complaint_id AND status = \'Pending\''
                );
                $update->execute([
                    ':status' => $status,
                    ':worker_remarks' => $remarks !== '' ? $remarks : null,
                    ':reviewed_by' => (int)$_SESSION['user_id'],
                    ':complaint_id' => $complaintId,
                ]);
                if ($update->rowCount() !== 1) {
                    $error = 'This complaint has already been reviewed and can no longer be changed.';
                } else {
                    $owner = $pdo->prepare('SELECT resident_id, category FROM complaint_report WHERE complaint_id = :id');
                    $owner->execute([':id' => $complaintId]);
                    $ownerRow = $owner->fetch(PDO::FETCH_ASSOC);
                    if ($ownerRow) {
                        Notification::toResident($pdo, (int)$ownerRow['resident_id'], 'Your report was ' . strtolower($status),
                            ($ownerRow['category'] ?? 'Report') . ($remarks !== '' ? ': ' . $remarks : '.'), 'resident/report_complaint.php?tab=history', 'Report');
                    }
                    $_SESSION['complaint_review_flash'] = 'Complaint #' . $complaintId . ' marked ' . strtolower($status) . '.';
                    header('Location: reports.php?tab=reports');
                    exit();
                }
            }
        }
    }
}

$summary = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'Pending'), 0) AS pending,
            COALESCE(SUM(status = 'Valid'), 0) AS valid,
            COALESCE(SUM(status = 'Invalid'), 0) AS invalid
     FROM complaint_report"
)->fetch(PDO::FETCH_ASSOC);

$categorySummary = $pdo->query(
    "SELECT category, COUNT(*) AS total,
            COALESCE(SUM(status = 'Pending'), 0) AS pending,
            COALESCE(SUM(status = 'Valid'), 0) AS valid,
            COALESCE(SUM(status = 'Invalid'), 0) AS invalid
     FROM complaint_report
     GROUP BY category"
)->fetchAll(PDO::FETCH_ASSOC);
$categoryCounts = [];
$displayCategories = ComplaintReport::CATEGORIES;
$categoryTotal = 0;
foreach ($categorySummary as $row) {
    $category = trim((string)($row['category'] ?? ''));
    if ($category === '') {
        $category = 'Uncategorized';
    }
    $categoryCounts[$category] = $row;
    $categoryTotal += (int)$row['total'];
    if (!in_array($category, $displayCategories, true)) {
        $displayCategories[] = $category;
    }
}
$classifiedTotal = (int)$summary['pending'] + (int)$summary['valid'] + (int)$summary['invalid'];
$initialReportFilter = (int)$summary['pending'] > 0 ? 'Pending' : 'All';
$statusPercentages = [];
foreach (['pending', 'valid', 'invalid'] as $statusKey) {
    $statusPercentages[$statusKey] = (int)$summary['total'] > 0
        ? ((int)$summary[$statusKey] / (int)$summary['total']) * 100
        : 0;
}

$complaints = $pdo->query(
    'SELECT cr.complaint_id, cr.category, cr.description, cr.location,
            cr.media_path, cr.media_mime, cr.media_original_name, cr.status,
            cr.worker_remarks, cr.created_at, cr.reviewed_at,
            ri.firstname, ri.middlename, ri.lastname, ri.suffix, ri.contact
     FROM complaint_report cr
     LEFT JOIN resident_information ri ON ri.resident_id = cr.resident_id
     ORDER BY CASE cr.status WHEN \'Pending\' THEN 0 ELSE 1 END,
              cr.created_at DESC, cr.complaint_id DESC'
)->fetchAll(PDO::FETCH_ASSOC);

$recentComplaints = $pdo->query(
    'SELECT cr.complaint_id, cr.category, cr.description, cr.location,
            cr.status, cr.created_at,
            ri.firstname, ri.middlename, ri.lastname, ri.suffix
     FROM complaint_report cr
     LEFT JOIN resident_information ri ON ri.resident_id = cr.resident_id
     ORDER BY cr.created_at DESC, cr.complaint_id DESC
     LIMIT 5'
)->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Community Reports</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'reports'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <h2>Community Reports</h2>
                <p class="page-subtitle">Issues reported by residents (noise, sanitation, roads and more). For formal complaints against a person, see Complaints (KP Form 7).</p>
            </div>
            <div class="topbar-actions">
                <a class="ui-btn ui-btn-outline" href="print_report.php?sections[]=reports">Print Report</a>
            </div>
        </div>

        <?php if ($success !== ''): ?>
            <div class="panel complaint-alert complaint-alert-success" role="status"><?= complaint_worker_escape($success) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="panel complaint-alert complaint-alert-error" role="alert"><?= complaint_worker_escape($error) ?></div>
        <?php endif; ?>

        <section class="complaint-metrics" aria-label="Complaint summary">
            <?php foreach ([
                ['All reports', 'total', 'Across all categories', 'total'],
                ['Pending review', 'pending', 'Awaiting worker review', 'pending'],
                ['Verified valid', 'valid', 'Confirmed complaints', 'valid'],
                ['Verified invalid', 'invalid', 'Closed as invalid', 'invalid'],
            ] as [$label, $key, $description, $tone]): ?>
                <article class="complaint-metric-card complaint-metric-<?= complaint_worker_escape($tone) ?>">
                    <div class="complaint-metric-label">
                        <span class="complaint-metric-dot" aria-hidden="true"></span>
                        <span><?= complaint_worker_escape($label) ?></span>
                    </div>
                    <strong><?= number_format((int)$summary[$key]) ?></strong>
                    <p><?= complaint_worker_escape($description) ?></p>
                </article>
            <?php endforeach; ?>
        </section>

        <div class="complaint-dashboard-tabs" role="tablist" aria-label="Complaint report sections">
            <button
                type="button"
                id="complaint-tab-overview"
                class="complaint-dashboard-tab<?= $activeTab === 'overview' ? ' is-active' : '' ?>"
                role="tab"
                aria-controls="complaint-panel-overview"
                aria-selected="<?= $activeTab === 'overview' ? 'true' : 'false' ?>"
                tabindex="<?= $activeTab === 'overview' ? '0' : '-1' ?>"
            >Overview</button>
            <button
                type="button"
                id="complaint-tab-categories"
                class="complaint-dashboard-tab<?= $activeTab === 'categories' ? ' is-active' : '' ?>"
                role="tab"
                aria-controls="complaint-panel-categories"
                aria-selected="<?= $activeTab === 'categories' ? 'true' : 'false' ?>"
                tabindex="<?= $activeTab === 'categories' ? '0' : '-1' ?>"
            >Categories <span class="complaint-tab-count"><?= count(ComplaintReport::CATEGORIES) ?></span></button>
            <button
                type="button"
                id="complaint-tab-reports"
                class="complaint-dashboard-tab<?= $activeTab === 'reports' ? ' is-active' : '' ?>"
                role="tab"
                aria-controls="complaint-panel-reports"
                aria-selected="<?= $activeTab === 'reports' ? 'true' : 'false' ?>"
                tabindex="<?= $activeTab === 'reports' ? '0' : '-1' ?>"
            >Resident reports <span class="complaint-tab-count"><?= number_format((int)$summary['total']) ?></span></button>
        </div>

        <div class="complaint-dashboard-panels">
        <section
            id="complaint-panel-overview"
            class="complaint-tab-panel"
            role="tabpanel"
            aria-labelledby="complaint-tab-overview"
            tabindex="0"
            <?= $activeTab !== 'overview' ? 'hidden' : '' ?>
        >
        <section class="panel complaint-dashboard-panel">
            <div class="complaint-panel-heading">
                <div>
                    <span class="complaint-section-kicker">REPORT OVERVIEW</span>
                    <h3>Review status</h3>
                </div>
                <span class="complaint-total-pill"><?= number_format((int)$summary['total']) ?> total</span>
            </div>
            <div
                class="complaint-status-track"
                role="img"
                aria-label="Pending: <?= (int)$summary['pending'] ?>, valid: <?= (int)$summary['valid'] ?>, invalid: <?= (int)$summary['invalid'] ?>"
            >
                <span class="complaint-status-segment complaint-segment-pending" style="width: <?= $statusPercentages['pending'] ?>%"></span>
                <span class="complaint-status-segment complaint-segment-valid" style="width: <?= $statusPercentages['valid'] ?>%"></span>
                <span class="complaint-status-segment complaint-segment-invalid" style="width: <?= $statusPercentages['invalid'] ?>%"></span>
            </div>
            <div class="complaint-status-legend">
                <?php foreach ([
                    ['Pending review', 'pending'],
                    ['Valid', 'valid'],
                    ['Invalid', 'invalid'],
                ] as [$label, $key]): ?>
                    <div class="complaint-status-legend-item">
                        <span class="complaint-status-dot complaint-dot-<?= complaint_worker_escape($key) ?>" aria-hidden="true"></span>
                        <span><?= complaint_worker_escape($label) ?></span>
                        <strong><?= number_format((int)$summary[$key]) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="panel complaint-dashboard-panel">
            <div class="complaint-panel-heading">
                <div>
                    <span class="complaint-section-kicker">LATEST SUBMISSIONS</span>
                    <h3>Recent complaints</h3>
                </div>
                <a class="complaint-overview-link" href="reports.php?tab=reports">View all reports</a>
            </div>
            <?php if (!$recentComplaints): ?>
                <div class="complaint-empty-state">
                    <span class="complaint-empty-mark" aria-hidden="true">✓</span>
                    <h4>No recent reports</h4>
                    <p>New resident complaints will appear here.</p>
                </div>
            <?php else: ?>
                <div class="complaint-overview-recent-list">
                    <?php foreach ($recentComplaints as $recentComplaint): ?>
                        <?php $submittedAt = strtotime($recentComplaint['created_at']); ?>
                        <article class="complaint-overview-recent-item complaint-report-<?= complaint_worker_escape(strtolower($recentComplaint['status'])) ?>">
                            <div class="complaint-overview-recent-main">
                                <div class="complaint-report-tags">
                                    <span class="benefit-badge"><?= complaint_worker_escape($recentComplaint['category']) ?></span>
                                    <span class="complaint-reference">Report #<?= (int)$recentComplaint['complaint_id'] ?></span>
                                    <span class="status-badge status-<?= complaint_worker_escape(strtolower($recentComplaint['status'])) ?>"><?= complaint_worker_escape($recentComplaint['status']) ?></span>
                                </div>
                                <p class="complaint-overview-recent-description"><?= nl2br(complaint_worker_escape($recentComplaint['description'])) ?></p>
                                <div class="complaint-overview-recent-meta">
                                    <span><strong>Resident</strong><?= complaint_worker_escape(complaint_worker_resident_name($recentComplaint)) ?></span>
                                    <?php if ($recentComplaint['location']): ?>
                                        <span><strong>Location</strong><?= complaint_worker_escape($recentComplaint['location']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <time datetime="<?= complaint_worker_escape(date(DATE_ATOM, $submittedAt)) ?>">
                                <?= complaint_worker_escape(date('M j, Y g:i A', $submittedAt)) ?>
                            </time>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        </section>

        <section
            id="complaint-panel-categories"
            class="complaint-tab-panel"
            role="tabpanel"
            aria-labelledby="complaint-tab-categories"
            tabindex="0"
            <?= $activeTab !== 'categories' ? 'hidden' : '' ?>
        >
        <section class="panel complaint-dashboard-panel">
            <div class="complaint-panel-heading">
                <div>
                    <span class="complaint-section-kicker">WHAT RESIDENTS ARE REPORTING</span>
                    <h3>Complaints by category</h3>
                </div>
                <span class="complaint-total-pill"><?= count($displayCategories) ?> categories</span>
            </div>
            <div class="complaint-category-grid">
                <?php foreach ($displayCategories as $categoryIndex => $category): ?>
                    <?php $count = $categoryCounts[$category] ?? ['total' => 0, 'pending' => 0, 'valid' => 0, 'invalid' => 0]; ?>
                    <article class="complaint-category-card">
                        <div class="complaint-category-topline">
                            <span class="complaint-category-mark" aria-hidden="true"><?= str_pad((string)($categoryIndex + 1), 2, '0', STR_PAD_LEFT) ?></span>
                            <span class="complaint-category-caption">CATEGORY</span>
                        </div>
                        <h4><?= complaint_worker_escape($category) ?></h4>
                        <div class="complaint-category-total">
                            <strong><?= number_format((int)$count['total']) ?></strong>
                            <span><?= (int)$count['total'] === 1 ? 'report' : 'reports' ?></span>
                        </div>
                        <div class="complaint-category-breakdown">
                            <span><i class="complaint-status-dot complaint-dot-pending"></i><?= number_format((int)$count['pending']) ?> pending</span>
                            <span><i class="complaint-status-dot complaint-dot-valid"></i><?= number_format((int)$count['valid']) ?> valid</span>
                            <span><i class="complaint-status-dot complaint-dot-invalid"></i><?= number_format((int)$count['invalid']) ?> invalid</span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="complaint-category-total-summary">
                <strong><?= number_format($categoryTotal) ?> reports across all categories</strong>
                <span><?= number_format((int)$summary['pending']) ?> pending + <?= number_format((int)$summary['valid']) ?> valid + <?= number_format((int)$summary['invalid']) ?> invalid = <?= number_format($classifiedTotal) ?> status-counted</span>
                <?php if ($categoryTotal !== (int)$summary['total'] || $classifiedTotal !== (int)$summary['total']): ?>
                    <small>Some reports have an unrecognized category or status. Check the report records for details.</small>
                <?php else: ?>
                    <small>Category and status counts match the total report count.</small>
                <?php endif; ?>
            </div>
        </section>
        </section>

        <section
            id="complaint-panel-reports"
            class="complaint-tab-panel"
            role="tabpanel"
            aria-labelledby="complaint-tab-reports"
            tabindex="0"
            <?= $activeTab !== 'reports' ? 'hidden' : '' ?>
        >
        <section class="panel complaint-dashboard-panel">
            <div class="complaint-panel-heading">
                <div>
                    <span class="complaint-section-kicker">ACTION REQUIRED</span>
                    <h3>Resident reports</h3>
                </div>
                <span class="complaint-total-pill"><?= number_format((int)$summary['pending']) ?> pending</span>
            </div>
            <?php if ($complaints): ?>
                <div class="complaint-report-filters" role="group" aria-label="Filter resident reports by status" data-default-filter="<?= complaint_worker_escape($initialReportFilter) ?>">
                    <span class="complaint-report-filters-label">Show</span>
                    <?php foreach ([
                        ['All', 'All reports', 'total'],
                        ['Pending', 'Needs review', 'pending'],
                        ['Valid', 'Valid', 'valid'],
                        ['Invalid', 'Invalid', 'invalid'],
                    ] as [$filter, $label, $countKey]): ?>
                        <button
                            type="button"
                            class="complaint-report-filter"
                            data-complaint-filter="<?= complaint_worker_escape($filter) ?>"
                            aria-pressed="<?= $initialReportFilter === $filter ? 'true' : 'false' ?>"
                        >
                            <?= complaint_worker_escape($label) ?>
                            <span><?= number_format((int)$summary[$countKey]) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if (!$complaints): ?>
                <div class="complaint-empty-state">
                    <span class="complaint-empty-mark" aria-hidden="true">✓</span>
                    <h4>No complaints yet</h4>
                    <p>No resident complaints have been submitted yet.</p>
                </div>
            <?php else: ?>
                <div class="complaint-list">
                    <?php foreach ($complaints as $complaint): ?>
                        <article
                            class="complaint-item complaint-report-<?= complaint_worker_escape(strtolower($complaint['status'])) ?>"
                            data-complaint-status="<?= complaint_worker_escape($complaint['status']) ?>"
                        >
                            <div class="complaint-item-heading">
                                <div>
                                    <div class="complaint-report-tags">
                                        <span class="benefit-badge"><?= complaint_worker_escape($complaint['category']) ?></span>
                                        <span class="complaint-reference">Report #<?= (int)$complaint['complaint_id'] ?></span>
                                    </div>
                                </div>
                                <span class="status-badge status-<?= complaint_worker_escape(strtolower($complaint['status'])) ?>"><?= complaint_worker_escape($complaint['status']) ?></span>
                            </div>
                            <div class="complaint-resident-meta">
                                <span><strong>Resident</strong><?= complaint_worker_escape(complaint_worker_resident_name($complaint)) ?></span>
                                <?php if ($complaint['contact']): ?><span><strong>Contact</strong><?= complaint_worker_escape($complaint['contact']) ?></span><?php endif; ?>
                                <span><strong>Submitted</strong><?= complaint_worker_escape(date('M j, Y g:i A', strtotime($complaint['created_at']))) ?></span>
                                <?php if ($complaint['location']): ?><span><strong>Location</strong><?= complaint_worker_escape($complaint['location']) ?></span><?php endif; ?>
                            </div>
                            <p class="complaint-description"><?= nl2br(complaint_worker_escape($complaint['description'])) ?></p>
                            <?php if ($complaint['media_path']): ?>
                                <a class="complaint-evidence-link" href="../complaint_media.php?complaint_id=<?= (int)$complaint['complaint_id'] ?>" target="_blank" rel="noopener">
                                    <span aria-hidden="true"><?= strpos((string)$complaint['media_mime'], 'video/') === 0 ? '▶' : '▧' ?></span>
                                    View attached <?= strpos((string)$complaint['media_mime'], 'video/') === 0 ? 'video' : 'image' ?>:
                                    <?= complaint_worker_escape($complaint['media_original_name']) ?>
                                </a>
                            <?php endif; ?>
                            <?php if ($complaint['status'] === 'Pending'): ?>
                                <form method="post" class="complaint-review-form">
                                    <input type="hidden" name="active_tab" value="reports">
                                    <input type="hidden" name="csrf_token" value="<?= complaint_worker_escape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="review_complaint">
                                    <input type="hidden" name="complaint_id" value="<?= (int)$complaint['complaint_id'] ?>">
                                    <label class="form-field">
                                        <span>Review notes <small>(optional)</small></span>
                                        <textarea name="worker_remarks" rows="2" maxlength="5000"><?= complaint_worker_escape($complaint['worker_remarks']) ?></textarea>
                                    </label>
                                    <div class="complaint-review-actions">
                                        <button
                                            class="btn-primary complaint-valid-action"
                                            type="submit"
                                            name="status"
                                            value="Valid"
                                            onclick="return window.confirm('Verify this complaint as valid? This decision cannot be changed.')"
                                        >Verify as valid</button>
                                        <button
                                            class="btn-danger complaint-invalid-action"
                                            type="submit"
                                            name="status"
                                            value="Invalid"
                                            onclick="return window.confirm('Mark this complaint as invalid? This decision cannot be changed.')"
                                        >Mark invalid</button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <div class="complaint-review-closed">
                                    <strong>Review complete</strong>
                                    <?php if ($complaint['worker_remarks']): ?>
                                        <p><?= nl2br(complaint_worker_escape($complaint['worker_remarks'])) ?></p>
                                    <?php else: ?>
                                        <p>No review notes were added.</p>
                                    <?php endif; ?>
                                    <?php if ($complaint['reviewed_at']): ?>
                                        <small>Reviewed <?= complaint_worker_escape(date('M j, Y g:i A', strtotime($complaint['reviewed_at']))) ?></small>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
                <div class="complaint-filter-empty complaint-empty-state" hidden>
                    <span class="complaint-empty-mark" aria-hidden="true">✓</span>
                    <h4>No reports in this status</h4>
                    <p>Choose another status above to view more complaints.</p>
                </div>
            <?php endif; ?>
        </section>
        </section>
        </div>
    </main>
</div>
<script>
const complaintTabs = Array.from(document.querySelectorAll('[role="tab"]'));
const complaintFilterGroup = document.querySelector('.complaint-report-filters');
const complaintFilters = Array.from(document.querySelectorAll('[data-complaint-filter]'));
const complaintCards = Array.from(document.querySelectorAll('[data-complaint-status]'));
const complaintFilterEmpty = document.querySelector('.complaint-filter-empty');

const currentUrl = new URL(window.location.href);
if (currentUrl.searchParams.get('open') === 'overview') {
    currentUrl.searchParams.delete('open');
    window.history.replaceState(null, '', currentUrl);
}

function filterComplaintReports(status) {
    let visibleCount = 0;
    complaintCards.forEach((card) => {
        const visible = status === 'All' || card.dataset.complaintStatus === status;
        card.hidden = !visible;
        if (visible) {
            visibleCount += 1;
        }
    });

    complaintFilters.forEach((filter) => {
        filter.setAttribute('aria-pressed', filter.dataset.complaintFilter === status ? 'true' : 'false');
    });

    if (complaintFilterEmpty) {
        complaintFilterEmpty.hidden = visibleCount > 0;
    }
}

if (complaintFilterGroup) {
    complaintFilters.forEach((filter) => {
        filter.addEventListener('click', () => filterComplaintReports(filter.dataset.complaintFilter));
    });
    filterComplaintReports(complaintFilterGroup.dataset.defaultFilter);
}

function activateComplaintTab(tab, moveFocus) {
    complaintTabs.forEach((currentTab) => {
        const selected = currentTab === tab;
        currentTab.setAttribute('aria-selected', selected ? 'true' : 'false');
        currentTab.tabIndex = selected ? 0 : -1;
        currentTab.classList.toggle('is-active', selected);
        document.getElementById(currentTab.getAttribute('aria-controls')).hidden = !selected;
    });

    const tabName = tab.id.replace('complaint-tab-', '');
    const currentUrl = new URL(window.location.href);
    currentUrl.searchParams.set('tab', tabName);
    window.history.replaceState(null, '', currentUrl);

    if (moveFocus) {
        tab.focus();
    }
}

complaintTabs.forEach((tab, index) => {
    tab.addEventListener('click', () => activateComplaintTab(tab, false));
    tab.addEventListener('keydown', (event) => {
        let nextIndex = index;
        if (event.key === 'ArrowRight') {
            nextIndex = (index + 1) % complaintTabs.length;
        } else if (event.key === 'ArrowLeft') {
            nextIndex = (index - 1 + complaintTabs.length) % complaintTabs.length;
        } else if (event.key === 'Home') {
            nextIndex = 0;
        } else if (event.key === 'End') {
            nextIndex = complaintTabs.length - 1;
        } else {
            return;
        }

        event.preventDefault();
        activateComplaintTab(complaintTabs[nextIndex], true);
    });
});
</script>
</body>
</html>
