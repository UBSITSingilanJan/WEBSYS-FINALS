<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';
require_once __DIR__ . '/../classes/notification.php';

function cv_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cv_datetime(string $value, bool &$valid): ?string
{
    if ($value === '') {
        return null;
    }
    $parsed = DateTime::createFromFormat('Y-m-d\TH:i', $value);
    $errors = DateTime::getLastErrors();
    if (!$parsed || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
        $valid = false;
        return null;
    }
    return $parsed->format('Y-m-d H:i:s');
}

function cv_load(PDO $pdo, int $requestId): ?array
{
    $query = $pdo->prepare(
        'SELECT cr.*, ri.firstname, ri.middlename, ri.lastname, ri.suffix, ri.address,
                ri.contact, ri.email, ri.user_id, ri.residency_type
         FROM certificate_request cr
         INNER JOIN resident_information ri ON ri.resident_id = cr.resident_id
         WHERE cr.request_id = :id'
    );
    $query->execute([':id' => $requestId]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

if (!isset($_SESSION['certificate_csrf_token'])) {
    $_SESSION['certificate_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['certificate_csrf_token'];
$requestId = (int)filter_var($_GET['id'] ?? $_POST['request_id'] ?? 0, FILTER_VALIDATE_INT);
$request = $requestId > 0 ? cv_load($pdo, $requestId) : null;
if (!$request) {
    header('Location: certificates.php');
    exit();
}

$error = '';
$success = $_SESSION['certificate_worker_flash'] ?? '';
unset($_SESSION['certificate_worker_flash']);
$openPanel = (string)($_GET['action'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $openPanel = $action;
    $status = $request['status'];
    $valid = true;
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif ($action === 'interview') {
        $interviewAt = cv_datetime(trim((string)($_POST['interview_at'] ?? '')), $valid);
        $remarks = trim((string)($_POST['interview_remarks'] ?? ''));
        if (!$valid || !$interviewAt) {
            $error = 'Enter a valid interview date and time.';
        } elseif (!in_array($status, ['Pending', 'Approved'], true)) {
            $error = 'Only pending or approved requests can be scheduled for an interview.';
        } else {
            $pdo->prepare(
                "UPDATE certificate_request SET interview_at = :at, interview_remarks = :remarks
                 WHERE request_id = :id AND status IN ('Pending', 'Approved')"
            )->execute([':at' => $interviewAt, ':remarks' => $remarks !== '' ? $remarks : null, ':id' => $requestId]);
            Notification::toUser($pdo, (int)$request['user_id'] ?: null, 'Interview scheduled',
                sprintf('Your %s interview is on %s. Bring your valid ID%s.', $request['certificate_type'],
                    date('F j, Y g:i A', strtotime($interviewAt)), (int)$request['is_tenant'] === 1 ? ' and landlord letter' : ''),
                'resident/certificates.php', 'Certificate');
            $_SESSION['certificate_worker_flash'] = 'Interview schedule saved. The resident was notified.';
            header('Location: certificate_view.php?id=' . $requestId);
            exit();
        }
    } elseif ($action === 'release') {
        $releaseAt = cv_datetime(trim((string)($_POST['release_at'] ?? '')), $valid);
        $remarks = trim((string)($_POST['release_remarks'] ?? ''));
        $idVerified = ($_POST['id_verified'] ?? '') === '1' ? 1 : 0;
        $addressVerified = ($_POST['address_verified'] ?? '') === '1' ? 1 : 0;
        $landlord = ($_POST['landlord_acknowledgment_received'] ?? '') === '1' ? 1 : 0;
        if (!$valid || !$releaseAt) {
            $error = 'Enter a valid release date and time.';
        } elseif (!in_array($status, ['Pending', 'Approved'], true)) {
            $error = 'Only pending or approved requests can be released.';
        } elseif (!$idVerified || !$addressVerified) {
            $error = 'Check the valid ID and confirm that its address is in the barangay before release.';
        } elseif ((int)$request['is_tenant'] === 1 && !$landlord) {
            $error = 'Check the landlord acknowledgment letter before release.';
        } else {
            $pdo->prepare(
                "UPDATE certificate_request
                 SET id_verified = :idv, address_verified = :addr, landlord_acknowledgment_received = :landlord,
                     status = 'Released', release_at = :at, release_remarks = :remarks, issued_at = COALESCE(issued_at, NOW())
                 WHERE request_id = :id AND status IN ('Pending', 'Approved')"
            )->execute([
                ':idv' => $idVerified, ':addr' => $addressVerified, ':landlord' => $landlord,
                ':at' => $releaseAt, ':remarks' => $remarks !== '' ? $remarks : null, ':id' => $requestId,
            ]);
            Notification::toUser($pdo, (int)$request['user_id'] ?: null, $request['certificate_type'] . ' released',
                'Your ' . $request['certificate_type'] . ' is ready. Claim it at the barangay hall on ' . date('F j, Y g:i A', strtotime($releaseAt)) . '.',
                'resident/certificates.php', 'Certificate');
            $_SESSION['certificate_worker_flash'] = 'Request accepted and marked as released. The resident was notified.';
            header('Location: certificate_view.php?id=' . $requestId);
            exit();
        }
    } elseif ($action === 'reject') {
        $remarks = trim((string)($_POST['worker_remarks'] ?? ''));
        if ($remarks === '' || mb_strlen($remarks, 'UTF-8') > 2000) {
            $error = 'Enter a rejection reason of up to 2,000 characters.';
        } elseif (!in_array($status, ['Pending', 'Approved', 'Rejected'], true)) {
            $error = 'A released request cannot be rejected.';
        } else {
            $pdo->prepare(
                "UPDATE certificate_request SET status = 'Rejected', worker_remarks = :remarks
                 WHERE request_id = :id AND status IN ('Pending', 'Approved', 'Rejected')"
            )->execute([':remarks' => $remarks, ':id' => $requestId]);
            Notification::toUser($pdo, (int)$request['user_id'] ?: null, $request['certificate_type'] . ' request rejected',
                'Reason: ' . $remarks, 'resident/certificates.php', 'Certificate');
            $_SESSION['certificate_worker_flash'] = 'Request rejected. The resident was notified with the reason.';
            header('Location: certificate_view.php?id=' . $requestId);
            exit();
        }
    } else {
        $error = 'The requested action is not available.';
    }
}

$documentQuery = $pdo->prepare(
    'SELECT document_id, document_type, original_name, mime_type, created_at
     FROM certificate_request_document WHERE request_id = :id ORDER BY document_id'
);
$documentQuery->execute([':id' => $requestId]);
$documents = $documentQuery->fetchAll(PDO::FETCH_ASSOC);

$name = trim(implode(' ', array_filter([$request['firstname'], $request['middlename'], $request['lastname'], $request['suffix']])));
$canAct = in_array($request['status'], ['Pending', 'Approved'], true);
$canReject = in_array($request['status'], ['Pending', 'Approved', 'Rejected'], true);
$captions = [
    'Valid ID' => 'Valid government-issued ID',
    'Landlord Acknowledgment Letter' => 'Landlord acknowledgment letter (tenant)',
];
$fmt = static fn($value) => $value ? date('M j, Y g:i A', strtotime($value)) : null;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Certificate Request #<?= $requestId ?></title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'certificates'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <nav class="breadcrumb"><a href="certificates.php"><i data-icon="arrowLeft"></i>Certificate Requests</a></nav>
                <h2>Request #<?= $requestId ?>: <?= cv_e($request['certificate_type']) ?></h2>
                <p class="page-subtitle">Submitted <?= cv_e($fmt($request['created_at'])) ?> by <?= cv_e($name) ?></p>
            </div>
            <div class="topbar-actions">
                <span class="status-badge status-<?= cv_e(strtolower($request['status'])) ?>"><?= cv_e($request['status']) ?></span>
            </div>
        </div>

        <?php if ($success !== ''): ?><div class="ui-alert ui-alert-success" role="status"><?= cv_e($success) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="ui-alert ui-alert-error" role="alert"><?= cv_e($error) ?></div><?php endif; ?>

        <div class="detail-grid">
            <section class="panel">
                <div class="panel-header"><h3>Request Details</h3></div>
                <dl class="detail-list">
                    <dt>Resident</dt><dd><?= cv_e($name) ?></dd>
                    <dt>Address on profile</dt><dd><?= cv_e($request['address'] ?: 'Not recorded') ?></dd>
                    <dt>Address on valid ID</dt><dd><?= $request['id_address'] ?? '' ? cv_e($request['id_address']) : '<span class="cell-sub">Not provided (walk-in or older request)</span>' ?></dd>
                    <dt>Residency</dt><dd><?= (int)$request['is_tenant'] === 1 ? 'Tenant (landlord letter required)' : 'Resident / owner' ?></dd>
                    <dt>Contact</dt><dd><?= cv_e($request['contact'] ?: '—') ?></dd>
                    <dt>Purpose</dt><dd><?= nl2br(cv_e($request['purpose'])) ?></dd>
                    <dt>Interview</dt><dd><?= $fmt($request['interview_at']) ? cv_e($fmt($request['interview_at'])) : 'Not scheduled' ?><?php if ($request['interview_remarks']): ?><span class="cell-sub"><?= cv_e($request['interview_remarks']) ?></span><?php endif; ?></dd>
                    <dt>Release</dt><dd><?= $fmt($request['release_at']) ? cv_e($fmt($request['release_at'])) : 'Not released' ?><?php if ($request['release_remarks']): ?><span class="cell-sub"><?= cv_e($request['release_remarks']) ?></span><?php endif; ?></dd>
                    <?php if ($request['worker_remarks']): ?><dt>Staff remarks</dt><dd><?= nl2br(cv_e($request['worker_remarks'])) ?></dd><?php endif; ?>
                </dl>
            </section>

            <section class="panel">
                <div class="panel-header"><h3>Submitted Documents</h3></div>
                <?php if (!$documents): ?>
                    <p class="empty-message">No files were uploaded. Check the original documents in person.</p>
                <?php else: ?>
                    <div class="doc-gallery">
                        <?php foreach ($documents as $document):
                            $url = 'view_certificate_document.php?document_id=' . (int)$document['document_id'];
                            $isImage = str_starts_with((string)$document['mime_type'], 'image/'); ?>
                            <figure class="doc-figure">
                                <a href="<?= cv_e($url) ?>" target="_blank" rel="noopener" class="doc-thumb">
                                    <?php if ($isImage): ?>
                                        <img src="<?= cv_e($url) ?>" alt="<?= cv_e($captions[$document['document_type']] ?? $document['document_type']) ?> uploaded by <?= cv_e($name) ?>">
                                    <?php else: ?>
                                        <span class="doc-thumb-file"><i data-icon="file"></i>PDF</span>
                                    <?php endif; ?>
                                </a>
                                <figcaption>
                                    <strong><?= cv_e($captions[$document['document_type']] ?? $document['document_type']) ?></strong>
                                    <span><?= cv_e($document['original_name']) ?></span>
                                    <a href="<?= cv_e($url) ?>" target="_blank" rel="noopener">Open full size</a>
                                </figcaption>
                            </figure>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <?php if ($canAct || $canReject): ?>
        <section class="panel">
            <div class="panel-header"><h3>Staff Actions</h3></div>
            <nav class="page-tabs" aria-label="Choose an action">
                <?php if ($canAct): ?>
                    <a href="certificate_view.php?id=<?= $requestId ?>&amp;action=interview" class="<?= $openPanel === 'interview' || $openPanel === '' ? 'is-active' : '' ?>">Schedule Interview</a>
                    <a href="certificate_view.php?id=<?= $requestId ?>&amp;action=release" class="<?= $openPanel === 'release' ? 'is-active' : '' ?>">Verify &amp; Release</a>
                <?php endif; ?>
                <?php if ($canReject): ?>
                    <a href="certificate_view.php?id=<?= $requestId ?>&amp;action=reject" class="<?= $openPanel === 'reject' || (!$canAct && $openPanel === '') ? 'is-active' : '' ?>">Reject</a>
                <?php endif; ?>
            </nav>

            <?php if ($canAct && ($openPanel === 'interview' || $openPanel === '')): ?>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= cv_e($csrfToken) ?>">
                    <input type="hidden" name="request_id" value="<?= $requestId ?>">
                    <input type="hidden" name="action" value="interview">
                    <div class="form-grid">
                        <label>Interview date and time
                            <input type="datetime-local" name="interview_at" required value="<?= $request['interview_at'] ? cv_e(date('Y-m-d\TH:i', strtotime($request['interview_at']))) : '' ?>">
                        </label>
                        <label>Remarks for the resident (optional)
                            <input type="text" name="interview_remarks" maxlength="255" placeholder="e.g. Bring the original ID" value="<?= cv_e($request['interview_remarks']) ?>">
                        </label>
                    </div>
                    <p class="form-hint">The release date is set later, after the ID and address are verified.</p>
                    <div class="form-actions">
                        <a class="ui-btn ui-btn-outline" href="certificates.php">Cancel</a>
                        <button type="submit" class="ui-btn">Save Interview</button>
                    </div>
                </form>
            <?php elseif ($canAct && $openPanel === 'release'): ?>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= cv_e($csrfToken) ?>">
                    <input type="hidden" name="request_id" value="<?= $requestId ?>">
                    <input type="hidden" name="action" value="release">
                    <div class="check-list">
                        <label class="inline-check"><input type="checkbox" name="id_verified" value="1" <?= (int)$request['id_verified'] === 1 ? 'checked' : '' ?>> The valid ID is genuine and belongs to the resident</label>
                        <label class="inline-check"><input type="checkbox" name="address_verified" value="1" <?= (int)$request['address_verified'] === 1 ? 'checked' : '' ?>> The address on the ID is in Barangay Honeymoon-Holyghost</label>
                        <?php if ((int)$request['is_tenant'] === 1): ?>
                            <label class="inline-check"><input type="checkbox" name="landlord_acknowledgment_received" value="1" <?= (int)$request['landlord_acknowledgment_received'] === 1 ? 'checked' : '' ?>> The landlord acknowledgment letter was checked</label>
                        <?php endif; ?>
                    </div>
                    <div class="form-grid">
                        <label>Release date and time
                            <input type="datetime-local" name="release_at" required value="<?= cv_e(date('Y-m-d\TH:i', strtotime($request['release_at'] ?? 'now'))) ?>">
                        </label>
                        <label>Release remarks (optional)
                            <input type="text" name="release_remarks" maxlength="255" value="<?= cv_e($request['release_remarks']) ?>">
                        </label>
                    </div>
                    <div class="form-actions">
                        <a class="ui-btn ui-btn-outline" href="certificates.php">Cancel</a>
                        <button type="submit" class="ui-btn ui-btn-success">Accept &amp; Release</button>
                    </div>
                </form>
            <?php elseif ($canReject): ?>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= cv_e($csrfToken) ?>">
                    <input type="hidden" name="request_id" value="<?= $requestId ?>">
                    <input type="hidden" name="action" value="reject">
                    <label>Reason for rejection (shown to the resident)
                        <textarea name="worker_remarks" rows="3" maxlength="2000" required><?= cv_e($request['worker_remarks']) ?></textarea>
                    </label>
                    <div class="form-actions">
                        <a class="ui-btn ui-btn-outline" href="certificates.php">Cancel</a>
                        <button type="submit" class="ui-btn ui-btn-danger" data-confirm="Reject this request? The resident will see your reason.">Reject Request</button>
                    </div>
                </form>
            <?php endif; ?>
        </section>
        <?php else: ?>
            <div class="ui-alert ui-alert-success" role="status">This request was released on <?= cv_e($fmt($request['issued_at'])) ?>. Its record is locked.</div>
        <?php endif; ?>
    </main>
</div>
<script src="../assets/ui.js?v=<?= (int)filemtime(__DIR__ . '/../assets/ui.js') ?>"></script>
</body>
</html>
