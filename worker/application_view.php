<?php
session_start();
require_once __DIR__ . '/auth.php';
require_once "../dbconn.php";
require_once "../classes/application_manager.php";
require_once "../classes/resident_profile.php";
require_once "../classes/budget_monitor.php";

$manager = new ApplicationManager($pdo);

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$applicantId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$applicant = null;
if ($applicantId && $applicantId > 0) {
    foreach ($manager->fetch_applications() as $row) {
        if ((int)$row['applicant_id'] === (int)$applicantId) {
            $applicant = $row;
            break;
        }
    }
}

$flash = $_SESSION['flash'] ?? "";
unset($_SESSION['flash']);

if ($applicant) {
    $documents = $manager->fetch_application_documents([(int)$applicant['applicant_id']])[(int)$applicant['applicant_id']] ?? [];
    $previousRequests = [];
    if (!empty($applicant['previous_requests'])) {
        foreach (explode('||', $applicant['previous_requests']) as $request) {
            $parts = explode('::', $request, 2);
            if (count($parts) === 2) {
                $previousRequests[] = ['aid_type' => $parts[0], 'status' => $parts[1]];
            }
        }
    }
    $eligibilityDate = ResidentProfile::aid_eligibility_date($applicant['move_in_date'] ?? null);
    $isFullResident = $eligibilityDate !== null && $eligibilityDate <= new DateTimeImmutable('today');
    $hasRelease = !empty($applicant['latest_release_id']);
    $releaseDate = $hasRelease ? $applicant['latest_release_date'] : date('Y-m-d');
    $fullName = trim(preg_replace('/\s+/', ' ', $applicant['firstname'] . ' ' . $applicant['middlename'] . ' ' . $applicant['lastname']));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Application Details</title>
    <link rel="stylesheet" href="../theme.css?v=<?php echo (int)filemtime(__DIR__ . '/../theme.css'); ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'applications'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <nav class="breadcrumb" aria-label="Breadcrumb">
                    <a href="manage_applications.php"><i data-icon="arrowLeft"></i>Manage Applications</a>
                </nav>
                <h2><?php echo $applicant ? e($fullName) : 'Application not found'; ?></h2>
                <?php if ($applicant) { ?>
                    <p class="page-subtitle"><?php echo e($applicant['reference_no'] ?: '#' . $applicant['applicant_id']); ?> · <?php echo e($applicant['aid_type']); ?></p>
                <?php } ?>
            </div>
            <?php if ($applicant) { ?>
                <div class="topbar-actions">
                    <span class="status-badge status-<?php echo e(strtolower($applicant['status'])); ?>"><?php echo e($applicant['status']); ?></span>
                    <a class="ui-btn ui-btn-outline" href="assess_application.php?id=<?php echo (int)$applicant['applicant_id']; ?>">Assess / Verify</a>
                </div>
            <?php } ?>
        </div>

        <?php if ($flash !== "") { ?>
            <div class="alert-message" role="status"><?php echo e($flash); ?></div>
        <?php } ?>

        <?php if (!$applicant) { ?>
            <section class="panel"><p class="empty-message">This application could not be found. <a href="manage_applications.php">Return to the list</a>.</p></section>
        <?php } else { ?>
        <div class="detail-grid">
            <div class="stack">
                <section class="panel">
                    <div class="panel-header"><h3>Applicant</h3></div>
                    <dl class="detail-list">
                        <dt>Name</dt>
                        <dd>
                            <?php echo e($fullName); ?>
                            <?php if (!empty($applicant['resident_id'])) { ?>
                                · <a href="resident_management.php?edit=<?php echo (int)$applicant['resident_id']; ?>">Resident #<?php echo (int)$applicant['resident_id']; ?></a>
                            <?php } else { ?>
                                · <a href="manage_applications.php?view=link">Not linked – link now</a>
                            <?php } ?>
                        </dd>
                        <dt>Email</dt>
                        <dd><?php echo e($applicant['email'] ?: '—'); ?></dd>
                        <dt>Program</dt>
                        <dd><span class="benefit-badge"><?php echo e($applicant['aid_type']); ?></span></dd>
                        <dt>Applied</dt>
                        <dd><?php echo !empty($applicant['application_date']) ? e(date('F j, Y', strtotime($applicant['application_date']))) : '—'; ?></dd>
                        <dt>Residency</dt>
                        <dd>
                            <?php if ($eligibilityDate === null) { ?>
                                Move-in date not recorded
                            <?php } elseif ($isFullResident) { ?>
                                Full resident since <?php echo e($eligibilityDate->format('M j, Y')); ?>
                            <?php } else { ?>
                                Under assessment – eligible on <?php echo e($eligibilityDate->format('M j, Y')); ?>
                            <?php } ?>
                        </dd>
                        <dt>Documents check</dt>
                        <dd><?php echo e($applicant['document_verification'] ?? 'Pending'); ?></dd>
                        <?php if (!empty($applicant['assessment_remarks'])) { ?>
                            <dt>Assessment notes</dt>
                            <dd><?php echo nl2br(e($applicant['assessment_remarks'])); ?></dd>
                        <?php } ?>
                    </dl>
                </section>

                <section class="panel">
                    <div class="panel-header"><h3>Submitted Documents</h3><span class="muted"><?php echo count($documents); ?> file(s)</span></div>
                    <?php if ($documents) { ?>
                        <div class="doc-gallery">
                            <?php foreach ($documents as $document) {
                                $docUrl = 'view_application_document.php?applicant_id=' . (int)$applicant['applicant_id']
                                    . ($document['document_id'] !== null ? '&document_id=' . (int)$document['document_id'] : '&legacy_index=' . (int)$document['legacy_index']);
                                $caption = $document['requirement_label'] ?? 'Supporting Document'; ?>
                                <figure class="doc-figure">
                                    <a class="doc-thumb" href="<?php echo e($docUrl); ?>" target="_blank" rel="noopener noreferrer">
                                        <?php if (!empty($document['is_image'])) { ?>
                                            <img src="<?php echo e($docUrl); ?>" alt="<?php echo e($caption); ?> submitted by the applicant">
                                        <?php } else { ?>
                                            <span class="doc-thumb-file"><i data-icon="file"></i>PDF</span>
                                        <?php } ?>
                                    </a>
                                    <figcaption>
                                        <strong><?php echo e($caption); ?></strong>
                                        <span><?php echo e($document['filename']); ?></span>
                                        <a href="<?php echo e($docUrl); ?>" target="_blank" rel="noopener noreferrer">Open full size</a>
                                    </figcaption>
                                </figure>
                            <?php } ?>
                        </div>
                    <?php } else { ?>
                        <p class="empty-message">No documents were submitted.</p>
                    <?php } ?>
                </section>

                <section class="panel">
                    <div class="panel-header">
                        <h3>Previous Requests</h3>
                        <?php if ((int)$applicant['other_active_aid_count'] > 0) { ?>
                            <span class="active-aid-indicator"><?php echo (int)$applicant['other_active_aid_count']; ?> other pending / approved aid</span>
                        <?php } ?>
                    </div>
                    <?php if ($previousRequests) { ?>
                        <div class="table-wrapper compact" data-no-filter>
                            <table class="applicant-table">
                                <thead><tr><th>Program</th><th>Status</th></tr></thead>
                                <tbody>
                                <?php foreach ($previousRequests as $request) { ?>
                                    <tr>
                                        <td><?php echo e($request['aid_type']); ?></td>
                                        <td><span class="status-badge status-<?php echo e(strtolower($request['status'])); ?>"><?php echo e($request['status']); ?></span></td>
                                    </tr>
                                <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    <?php } else { ?>
                        <p class="empty-message">No previous requests.</p>
                    <?php } ?>
                </section>
            </div>

            <div class="stack">
                <section class="panel">
                    <div class="panel-header"><h3>Update Status</h3></div>
                    <form method="POST" action="manage_applications.php" class="form-stack">
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="return_to" value="view">
                        <input type="hidden" name="applicant_id" value="<?php echo (int)$applicant['applicant_id']; ?>">
                        <label>Application status
                            <select name="status" required>
                                <?php foreach (['Pending', 'Approved', 'Rejected'] as $status) { ?>
                                    <option value="<?php echo $status; ?>" <?php echo $applicant['status'] === $status ? 'selected' : ''; ?>><?php echo $status; ?></option>
                                <?php } ?>
                            </select>
                        </label>
                        <div class="form-row-actions">
                            <button type="submit" class="ui-btn">Save Status</button>
                        </div>
                    </form>
                </section>

                <section class="panel">
                    <div class="panel-header">
                        <h3>Record Assistance</h3>
                        <?php if (!empty($applicant['total_released']) && (float)$applicant['total_released'] > 0) { ?>
                            <span class="amount-cell">₱<?php echo number_format((float)$applicant['total_released'], 2); ?> released</span>
                        <?php } ?>
                    </div>
                    <?php if ($applicant['status'] === 'Approved') { ?>
                        <?php $budgetRow = BudgetMonitor::forApplication($pdo, (int)$applicant['applicant_id']); ?>
                        <?php if ($budgetRow): ?>
                            <div class="ui-alert <?php echo in_array($budgetRow['flag'], ['Low budget', 'Over budget'], true) ? 'ui-alert-warning' : 'ui-alert-success'; ?>" data-no-dismiss>
                                <i data-icon="wallet"></i><span><?php echo e($budgetRow['program_name']); ?> budget: ₱<?php echo number_format((float)$budgetRow['remaining'], 2); ?> remaining of ₱<?php echo number_format((float)$budgetRow['allocated_amount'], 2); ?> (<?php echo e($budgetRow['flag']); ?>)</span>
                            </div>
                        <?php else: ?>
                            <p class="form-hint">No budget is set for this program yet. <a href="budget.php">Set it in Budget Monitoring.</a></p>
                        <?php endif; ?>
                        <form method="POST" action="manage_applications.php" class="form-stack">
                            <input type="hidden" name="action" value="<?php echo $hasRelease ? 'update_release' : 'record_release'; ?>">
                            <input type="hidden" name="return_to" value="view">
                            <input type="hidden" name="applicant_id" value="<?php echo (int)$applicant['applicant_id']; ?>">
                            <?php if ($hasRelease) { ?>
                                <input type="hidden" name="release_id" value="<?php echo (int)$applicant['latest_release_id']; ?>">
                            <?php } ?>
                            <label>Amount (₱)
                                <input type="number" name="amount" min="0.01" max="99999999.99" step="0.01" placeholder="0.00" value="<?php echo $hasRelease ? e($applicant['latest_release_amount']) : ''; ?>" required>
                            </label>
                            <label>Release date
                                <input type="date" name="release_date" value="<?php echo e($releaseDate); ?>" required>
                            </label>
                            <label><span>Remarks <span class="form-hint">(optional)</span></span>
                                <textarea name="remarks" rows="2" maxlength="255"><?php echo $hasRelease ? e($applicant['latest_release_remarks']) : ''; ?></textarea>
                            </label>
                            <div class="form-row-actions">
                                <button type="submit" class="ui-btn"><?php echo $hasRelease ? 'Save Release Changes' : 'Save Release'; ?></button>
                            </div>
                        </form>
                    <?php } else { ?>
                        <p class="empty-message">Approve the application first to record a release.</p>
                    <?php } ?>
                </section>
            </div>
        </div>
        <?php } ?>
    </main>
</div>
</body>
</html>
