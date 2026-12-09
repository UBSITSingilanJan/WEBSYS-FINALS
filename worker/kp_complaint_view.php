<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';
require_once __DIR__ . '/../classes/barangay_complaint.php';
require_once __DIR__ . '/../classes/resident_profile.php';
require_once __DIR__ . '/../classes/notification.php';

function kp_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (!isset($_SESSION['kp_worker_csrf'])) {
    $_SESSION['kp_worker_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['kp_worker_csrf'];

$complaintId = (int)filter_var($_GET['id'] ?? $_POST['complaint_id'] ?? 0, FILTER_VALIDATE_INT);
$complaint = $complaintId > 0 ? BarangayComplaint::find($pdo, $complaintId) : null;
$error = '';
$flash = $_SESSION['kp_worker_flash'] ?? '';
unset($_SESSION['kp_worker_flash']);

if ($complaint && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $workerId = (int)$_SESSION['user_id'];

    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif ($action === 'accept' || $action === 'reject') {
        $checks = array_intersect(array_keys(BarangayComplaint::VERIFICATION_CHECKS), (array)($_POST['checks'] ?? []));
        $remarks = trim((string)($_POST['verification_remarks'] ?? ''));

        if ($complaint['status'] !== 'Pending') {
            $error = 'This complaint has already been reviewed.';
        } elseif (mb_strlen($remarks, 'UTF-8') > 2000) {
            $error = 'Verification notes must be no longer than 2,000 characters.';
        } elseif ($action === 'accept' && count($checks) !== count(BarangayComplaint::VERIFICATION_CHECKS)) {
            $error = 'Tick every verification item before receiving and filing the complaint. If the complainant does not live in the barangay, return the complaint instead.';
        } elseif ($action === 'reject' && $remarks === '') {
            $error = 'Write the reason for returning the complaint so the resident knows what to fix.';
        } else {
            try {
                $pdo->beginTransaction();
                if ($action === 'accept') {
                    $caseNo = BarangayComplaint::nextCaseNumber($pdo);
                    $update = $pdo->prepare(
                        "UPDATE barangay_complaint
                         SET status = 'Filed', residency_status = 'Verified', case_no = :case_no,
                             verification_checklist = :checklist, verification_remarks = :remarks,
                             verified_by = :worker, verified_at = NOW(), received_at = NOW()
                         WHERE complaint_id = :id AND status = 'Pending'"
                    );
                    $update->execute([
                        ':case_no' => $caseNo,
                        ':checklist' => json_encode(array_values($checks)),
                        ':remarks' => $remarks !== '' ? $remarks : null,
                        ':worker' => $workerId,
                        ':id' => $complaintId,
                    ]);
                    $message = 'Residency verified. Complaint received and filed as Barangay Case No. ' . $caseNo . '.';
                } else {
                    $update = $pdo->prepare(
                        "UPDATE barangay_complaint
                         SET status = 'Rejected', residency_status = 'Not Verified',
                             verification_checklist = :checklist, verification_remarks = :remarks,
                             verified_by = :worker, verified_at = NOW()
                         WHERE complaint_id = :id AND status = 'Pending'"
                    );
                    $update->execute([
                        ':checklist' => json_encode(array_values($checks)),
                        ':remarks' => $remarks,
                        ':worker' => $workerId,
                        ':id' => $complaintId,
                    ]);
                    $message = 'Complaint ' . $complaint['reference_no'] . ' was returned to the resident.';
                }
                if ($update->rowCount() !== 1) {
                    $pdo->rollBack();
                    $error = 'This complaint has already been reviewed.';
                } else {
                    $pdo->commit();
                    Notification::toResident($pdo, (int)$complaint['resident_id'],
                        $action === 'accept' ? 'Complaint filed: ' . $complaint['reference_no'] : 'Complaint returned: ' . $complaint['reference_no'],
                        $action === 'accept' ? 'Your residency was verified and your complaint is now a barangay case. Wait for the summons from the Lupon.' : 'Your residency could not be verified. Reason: ' . $remarks,
                        'resident/kp_complaints.php', 'Complaint');
                    $_SESSION['kp_worker_flash'] = $message;
                    header('Location: kp_complaint_view.php?id=' . $complaintId);
                    exit();
                }
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('KP complaint review failed: ' . $exception->getMessage());
                $error = 'The review could not be saved. Please try again.';
            }
        }
    } elseif ($action === 'update_case') {
        $newStatus = (string)($_POST['case_status'] ?? '');
        $caseRemarks = trim((string)($_POST['case_remarks'] ?? ''));
        $allowed = array_merge(['Filed'], BarangayComplaint::CLOSING_STATUSES);
        if (in_array($complaint['status'], ['Pending', 'Rejected'], true)) {
            $error = 'Only filed cases can be updated.';
        } elseif (!in_array($newStatus, $allowed, true)) {
            $error = 'Choose a valid case status.';
        } elseif (mb_strlen($caseRemarks, 'UTF-8') > 3000) {
            $error = 'Case notes must be no longer than 3,000 characters.';
        } else {
            $update = $pdo->prepare(
                'UPDATE barangay_complaint
                 SET status = :status, case_remarks = :remarks,
                     closed_at = CASE WHEN :closing = 1 THEN COALESCE(closed_at, NOW()) ELSE NULL END
                 WHERE complaint_id = :id'
            );
            $update->execute([
                ':status' => $newStatus,
                ':remarks' => $caseRemarks !== '' ? $caseRemarks : null,
                ':closing' => $newStatus === 'Filed' ? 0 : 1,
                ':id' => $complaintId,
            ]);
            Notification::toResident($pdo, (int)$complaint['resident_id'],
                'Case ' . ($complaint['case_no'] ?: $complaint['reference_no']) . ': ' . $newStatus,
                $caseRemarks !== '' ? $caseRemarks : 'The status of your barangay case was updated.', 'resident/kp_complaints.php', 'Complaint');
            $_SESSION['kp_worker_flash'] = 'Case ' . ($complaint['case_no'] ?: $complaint['reference_no']) . ' updated.';
            header('Location: kp_complaint_view.php?id=' . $complaintId);
            exit();
        }
    } else {
        $error = 'The requested action is not available.';
    }
    $complaint = BarangayComplaint::find($pdo, $complaintId);
}

if ($complaint) {
    $status = (string)$complaint['status'];
    $isPending = $status === 'Pending';
    $isImage = strpos((string)$complaint['id_file_mime'], 'image/') === 0;
    $savedChecks = json_decode((string)($complaint['verification_checklist'] ?? '[]'), true) ?: [];
    $postedChecks = (array)($_POST['checks'] ?? $savedChecks);
    $residentName = BarangayComplaint::residentName($complaint);
    $eligibilityDate = ResidentProfile::aid_eligibility_date($complaint['move_in_date'] ?? null);
    $barangayMatches = stripos(str_replace([' ', '-'], '', (string)$complaint['barangay'] . ' ' . $complaint['address']), 'honeymoon') !== false;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Complaint Review</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'kp_complaints'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <nav class="breadcrumb" aria-label="Breadcrumb"><a href="kp_complaints.php"><i data-icon="arrowLeft"></i>Barangay Complaints</a></nav>
                <h2><?= $complaint ? 'For: ' . kp_e($complaint['complaint_for']) : 'Complaint not found' ?></h2>
                <?php if ($complaint): ?>
                    <p class="page-subtitle">
                        <?= kp_e($complaint['reference_no']) ?>
                        <?php if ($complaint['case_no']): ?> · Barangay Case No. <strong><?= kp_e($complaint['case_no']) ?></strong><?php endif; ?>
                        · Submitted <?= kp_e(date('M j, Y g:i A', strtotime($complaint['created_at']))) ?>
                    </p>
                <?php endif; ?>
            </div>
            <?php if ($complaint): ?>
                <div class="topbar-actions">
                    <span class="status-badge status-<?= kp_e(BarangayComplaint::statusClass($status)) ?>"><?= kp_e(BarangayComplaint::STATUS_LABELS[$status] ?? $status) ?></span>
                    <a class="ui-btn ui-btn-outline" href="../kp_form7.php?id=<?= (int)$complaint['complaint_id'] ?>" target="_blank" rel="noopener">Print KP Form 7</a>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($flash !== ''): ?><div class="ui-alert ui-alert-success" role="status"><?= kp_e($flash) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="ui-alert ui-alert-error" role="alert"><?= kp_e($error) ?></div><?php endif; ?>

        <?php if (!$complaint): ?>
            <section class="panel"><p class="empty-message">This complaint could not be found. <a href="kp_complaints.php">Back to the list</a>.</p></section>
        <?php else: ?>
        <div class="detail-grid">
            <div class="stack">
                <section class="panel">
                    <div class="panel-header"><h3>Complaint (KP Form No. 7)</h3></div>
                    <div class="kp-parties">
                        <div><strong>Complainant/s</strong><p><?= kp_e(implode("\n", BarangayComplaint::lines($complaint['complainants']))) ?></p></div>
                        <div>
                            <strong>Respondent/s</strong><p><?= kp_e(implode("\n", BarangayComplaint::lines($complaint['respondents']))) ?></p>
                            <?php if ($complaint['respondent_address']): ?><span class="cell-sub"><?= kp_e($complaint['respondent_address']) ?></span><?php endif; ?>
                        </div>
                    </div>
                    <h4 style="margin: 18px 0 8px; font-size: 13px; color: var(--muted)">Manner of violation</h4>
                    <p class="kp-quote"><?= kp_e($complaint['complaint_body']) ?></p>
                    <h4 style="margin: 18px 0 8px; font-size: 13px; color: var(--muted)">Relief/s requested</h4>
                    <p class="kp-quote"><?= kp_e($complaint['reliefs']) ?></p>
                </section>

                <?php if (!$isPending): ?>
                <section class="panel">
                    <div class="panel-header"><h3>Verification Result</h3></div>
                    <dl class="detail-list">
                        <dt>Residency</dt>
                        <dd><span class="status-badge status-<?= $complaint['residency_status'] === 'Verified' ? 'verified' : 'not-verified' ?>"><?= kp_e($complaint['residency_status']) ?></span></dd>
                        <dt>Checked by</dt>
                        <dd><?= kp_e(trim(($complaint['verifier_firstname'] ?? '') . ' ' . ($complaint['verifier_lastname'] ?? '')) ?: '—') ?><?= $complaint['verified_at'] ? ' · ' . kp_e(date('M j, Y g:i A', strtotime($complaint['verified_at']))) : '' ?></dd>
                        <?php if ($complaint['received_at']): ?>
                            <dt>Received &amp; filed</dt>
                            <dd><?= kp_e(date('F j, Y', strtotime($complaint['received_at']))) ?></dd>
                        <?php endif; ?>
                        <?php if ($complaint['verification_remarks']): ?>
                            <dt>Notes</dt>
                            <dd><?= nl2br(kp_e($complaint['verification_remarks'])) ?></dd>
                        <?php endif; ?>
                    </dl>
                </section>
                <?php endif; ?>
            </div>

            <div class="stack">
                <section class="panel">
                    <div class="panel-header"><h3>Complainant's Resident Record</h3></div>
                    <dl class="detail-list">
                        <dt>Name</dt>
                        <dd><a href="resident_management.php?edit=<?= (int)$complaint['resident_id'] ?>"><?= kp_e($residentName) ?></a></dd>
                        <dt>Address</dt>
                        <dd>
                            <?= kp_e($complaint['address'] ?: '—') ?>
                            <?php if (!$barangayMatches): ?><span class="cell-sub" style="color: var(--danger)">Address on record does not mention Honeymoon-Holyghost.</span><?php endif; ?>
                        </dd>
                        <dt>Residency</dt>
                        <dd>
                            <?= kp_e(($complaint['residency_type'] ?? '') === 'Temporary Resident' ? 'Tenant' : (($complaint['residency_type'] ?? '') === 'Permanent Resident' ? 'Permanent resident (owner)' : 'Not recorded')) ?>
                            <?php if ($complaint['move_in_date']): ?><span class="cell-sub">Moved in <?= kp_e(date('M j, Y', strtotime($complaint['move_in_date']))) ?></span><?php endif; ?>
                        </dd>
                        <dt>Contact</dt>
                        <dd><?= kp_e($complaint['contact'] ?: '—') ?></dd>
                        <dt>Account</dt>
                        <dd><span class="account-status <?= ($complaint['account_status'] ?? 'Active') === 'Inactive' ? 'inactive' : 'active' ?>"><?= kp_e($complaint['account_status'] ?? 'Active') ?></span></dd>
                    </dl>
                </section>

                <section class="panel">
                    <div class="panel-header">
                        <h3>Proof of Residency</h3>
                        <a class="complaint-overview-link" href="../complaint_id_file.php?id=<?= (int)$complaint['complaint_id'] ?>" target="_blank" rel="noopener">Open full size</a>
                    </div>
                    <p class="cell-sub" style="margin-bottom: 10px"><?= kp_e($complaint['id_type']) ?> · <?= kp_e($complaint['id_file_original_name']) ?></p>
                    <?php if ($isImage): ?>
                        <img class="id-preview" src="../complaint_id_file.php?id=<?= (int)$complaint['complaint_id'] ?>" alt="Uploaded ID or proof of residency">
                    <?php else: ?>
                        <ul class="doc-list"><li><a href="../complaint_id_file.php?id=<?= (int)$complaint['complaint_id'] ?>" target="_blank" rel="noopener"><i data-icon="file"></i>View PDF document</a></li></ul>
                    <?php endif; ?>
                </section>

                <?php if ($isPending): ?>
                <section class="panel">
                    <div class="panel-header"><h3>Verify Residency</h3></div>
                    <form method="post" class="form-stack">
                        <input type="hidden" name="csrf_token" value="<?= kp_e($csrfToken) ?>">
                        <input type="hidden" name="complaint_id" value="<?= (int)$complaint['complaint_id'] ?>">
                        <ul class="check-list">
                            <?php foreach (BarangayComplaint::VERIFICATION_CHECKS as $key => $label): ?>
                                <li><label><input type="checkbox" name="checks[]" value="<?= kp_e($key) ?>" <?= in_array($key, $postedChecks, true) ? 'checked' : '' ?>><span><?= kp_e($label) ?></span></label></li>
                            <?php endforeach; ?>
                        </ul>
                        <label>Notes <span class="form-hint">Required when returning the complaint.</span>
                            <textarea name="verification_remarks" rows="3" maxlength="2000"><?= kp_e($_POST['verification_remarks'] ?? '') ?></textarea>
                        </label>
                        <div class="form-row-actions">
                            <button type="submit" name="action" value="accept" class="ui-btn ui-btn-success" onclick="return confirm('Receive and file this complaint? A Barangay Case No. will be assigned.');">Accept &amp; File Case</button>
                            <button type="submit" name="action" value="reject" class="ui-btn ui-btn-danger" onclick="return confirm('Return this complaint to the resident as not verified?');">Reject – Not a Resident</button>
                        </div>
                    </form>
                </section>
                <?php elseif ($status !== 'Rejected'): ?>
                <section class="panel">
                    <div class="panel-header"><h3>Case Status</h3></div>
                    <form method="post" class="form-stack">
                        <input type="hidden" name="csrf_token" value="<?= kp_e($csrfToken) ?>">
                        <input type="hidden" name="complaint_id" value="<?= (int)$complaint['complaint_id'] ?>">
                        <input type="hidden" name="action" value="update_case">
                        <label>Status
                            <select name="case_status">
                                <?php foreach (array_merge(['Filed'], BarangayComplaint::CLOSING_STATUSES) as $option): ?>
                                    <option value="<?= kp_e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= kp_e($option === 'Filed' ? 'Filed – ongoing mediation' : $option) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Case notes <span class="form-hint">Hearing dates, settlement terms, referral details. Visible to the complainant.</span>
                            <textarea name="case_remarks" rows="4" maxlength="3000"><?= kp_e($complaint['case_remarks']) ?></textarea>
                        </label>
                        <div class="form-row-actions"><button type="submit" class="ui-btn">Save Case Update</button></div>
                    </form>
                </section>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
