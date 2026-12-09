<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';

function certificate_worker_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function certificate_parse_schedule(string $value, bool &$valid): ?string
{
    if ($value === '') {
        return null;
    }

    $schedule = DateTime::createFromFormat('Y-m-d\TH:i', $value);
    $dateErrors = DateTime::getLastErrors();
    if (
        !$schedule
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
    ) {
        $valid = false;
        return null;
    }

    return $schedule->format('Y-m-d H:i:s');
}

if (!isset($_SESSION['certificate_csrf_token'])) {
    $_SESSION['certificate_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['certificate_csrf_token'];
$error = '';
$success = $_SESSION['certificate_worker_flash'] ?? '';
unset($_SESSION['certificate_worker_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (($_POST['action'] ?? '') === 'create_walkin') {
        $residentId = filter_var($_POST['resident_id'] ?? null, FILTER_VALIDATE_INT);
        $certificateType = (string)($_POST['certificate_type'] ?? '');
        $purpose = trim((string)($_POST['purpose'] ?? ''));
        $tenancy = (string)($_POST['tenancy'] ?? '');

        if (!$residentId) {
            $error = 'Choose a resident for the walk-in request.';
        } elseif (!in_array($certificateType, ['Barangay Certificate', 'Barangay Clearance'], true)) {
            $error = 'Choose a valid certificate type.';
        } elseif ($purpose === '' || mb_strlen($purpose, 'UTF-8') > 255) {
            $error = 'Enter a purpose of 1 to 255 characters.';
        } elseif (!in_array($tenancy, ['resident', 'tenant'], true)) {
            $error = 'Choose whether the resident is a tenant.';
        } else {
            $residentCheck = $pdo->prepare('SELECT resident_id FROM resident_information WHERE resident_id = :resident_id');
            $residentCheck->execute([':resident_id' => $residentId]);
            if (!$residentCheck->fetchColumn()) {
                $error = 'The selected resident could not be found.';
            } else {
                $insert = $pdo->prepare(
                    'INSERT INTO certificate_request
                        (resident_id, created_by, certificate_type, purpose, is_tenant)
                     VALUES
                        (:resident_id, :created_by, :certificate_type, :purpose, :is_tenant)'
                );
                $insert->execute([
                    ':resident_id' => $residentId,
                    ':created_by' => (int)$_SESSION['user_id'],
                    ':certificate_type' => $certificateType,
                    ':purpose' => $purpose,
                    ':is_tenant' => $tenancy === 'tenant' ? 1 : 0,
                ]);
                $_SESSION['certificate_worker_flash'] = 'Walk-in request recorded.';
                header('Location: certificates.php');
                exit();
            }
        }
    } elseif (in_array($_POST['action'] ?? '', ['interview', 'release', 'reject'], true)) {
        $action = (string)$_POST['action'];
        $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
        $requestQuery = $pdo->prepare(
            'SELECT status, is_tenant
             FROM certificate_request
             WHERE request_id = :request_id'
        );
        $requestQuery->execute([':request_id' => $requestId ?: 0]);
        $currentRequest = $requestQuery->fetch(PDO::FETCH_ASSOC);

        if (!$requestId || !$currentRequest) {
            $error = 'The selected request could not be found.';
        } else {
            $workerRemarks = trim((string)($_POST['worker_remarks'] ?? ''));
            $interviewRemarks = trim((string)($_POST['interview_remarks'] ?? ''));
            $releaseRemarks = trim((string)($_POST['release_remarks'] ?? ''));
            $scheduleValid = true;
            $interviewAt = certificate_parse_schedule(trim((string)($_POST['interview_at'] ?? '')), $scheduleValid);
            $releaseAt = certificate_parse_schedule(trim((string)($_POST['release_at'] ?? '')), $scheduleValid);
            $idVerified = ($_POST['id_verified'] ?? '0') === '1' ? 1 : 0;
            $addressVerified = ($_POST['address_verified'] ?? '0') === '1' ? 1 : 0;
            $landlordAcknowledgment = ($_POST['landlord_acknowledgment_received'] ?? '0') === '1' ? 1 : 0;

            if (!$scheduleValid) {
                $error = 'Enter valid interview and release dates and times.';
            } elseif ($action === 'interview' && (
                !$interviewAt || !$releaseAt
                || !in_array($currentRequest['status'], ['Pending', 'Approved'], true)
            )) {
                $error = 'Enter both interview and release dates for a pending or approved request.';
            } elseif ($action === 'release' && (
                !$releaseAt || !in_array($currentRequest['status'], ['Pending', 'Approved'], true)
            )) {
                $error = 'Enter a release date. Only pending or approved requests can be accepted and released.';
            } elseif ($action === 'release' && (!$idVerified || !$addressVerified)) {
                $error = 'Verify the resident’s valid ID and confirm that its address matches the resident profile before release.';
            } elseif (
                $action === 'release'
                && (int)$currentRequest['is_tenant'] === 1
                && !$landlordAcknowledgment
            ) {
                $error = 'Check and record the tenant’s landlord acknowledgment letter before release.';
            } elseif ($action === 'reject' && (
                $workerRemarks === ''
                || mb_strlen($workerRemarks, 'UTF-8') > 2000
                || !in_array($currentRequest['status'], ['Pending', 'Approved', 'Rejected'], true)
            )) {
                $error = 'Enter a rejection reason of no more than 2,000 characters for a request that has not been released.';
            } else {
                if ($action === 'interview') {
                    $update = $pdo->prepare(
                        "UPDATE certificate_request
                         SET interview_at = :interview_at,
                             interview_remarks = :interview_remarks,
                             release_at = :release_at,
                             release_remarks = :release_remarks
                         WHERE request_id = :request_id
                           AND status IN ('Pending', 'Approved')"
                    );
                    $update->execute([
                        ':interview_at' => $interviewAt,
                        ':interview_remarks' => $interviewRemarks !== '' ? $interviewRemarks : null,
                        ':release_at' => $releaseAt,
                        ':release_remarks' => $releaseRemarks !== '' ? $releaseRemarks : null,
                        ':request_id' => $requestId,
                    ]);
                    $_SESSION['certificate_worker_flash'] = 'Interview and release dates saved.';
                } elseif ($action === 'release') {
                    $update = $pdo->prepare(
                        "UPDATE certificate_request
                         SET id_verified = :id_verified,
                             address_verified = :address_verified,
                             landlord_acknowledgment_received = :landlord_acknowledgment_received,
                             status = 'Released',
                             release_at = :release_at,
                             release_remarks = :release_remarks,
                             issued_at = COALESCE(issued_at, NOW())
                         WHERE request_id = :request_id
                           AND status IN ('Pending', 'Approved')"
                    );
                    $update->execute([
                        ':id_verified' => $idVerified,
                        ':address_verified' => $addressVerified,
                        ':landlord_acknowledgment_received' => $landlordAcknowledgment,
                        ':release_at' => $releaseAt,
                        ':release_remarks' => $releaseRemarks !== '' ? $releaseRemarks : null,
                        ':request_id' => $requestId,
                    ]);
                    $_SESSION['certificate_worker_flash'] = 'Request accepted and marked as released.';
                } else {
                    $update = $pdo->prepare(
                        "UPDATE certificate_request
                         SET status = 'Rejected', worker_remarks = :worker_remarks
                         WHERE request_id = :request_id
                           AND status IN ('Pending', 'Approved', 'Rejected')"
                    );
                    $update->execute([
                        ':worker_remarks' => $workerRemarks,
                        ':request_id' => $requestId,
                    ]);
                    $_SESSION['certificate_worker_flash'] = 'Request rejected with the staff reason saved.';
                }
                header('Location: certificates.php');
                exit();
            }
        }
    } else {
        $error = 'The requested action is not available.';
    }
}

$residentQuery = $pdo->query(
    'SELECT resident_id, firstname, middlename, lastname, address
     FROM resident_information
     ORDER BY lastname, firstname, resident_id'
);
$residents = $residentQuery->fetchAll(PDO::FETCH_ASSOC);

$requestQuery = $pdo->query(
    'SELECT cr.*, ri.firstname, ri.middlename, ri.lastname, ri.address
     FROM certificate_request cr
     INNER JOIN resident_information ri ON ri.resident_id = cr.resident_id
     ORDER BY FIELD(cr.status, \'Pending\', \'Approved\', \'Rejected\', \'Released\'),
              cr.created_at DESC, cr.request_id DESC'
);
$requests = $requestQuery->fetchAll(PDO::FETCH_ASSOC);
$documentQuery = $pdo->query(
    'SELECT document_id, request_id, document_type, original_name
     FROM certificate_request_document
     ORDER BY request_id, document_id'
);
$documentsByRequest = [];
foreach ($documentQuery->fetchAll(PDO::FETCH_ASSOC) as $document) {
    $documentsByRequest[(int)$document['request_id']][] = $document;
}
?>
<!doctype html>
<html lang="en" class="certificate-requests-page">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Certificate Requests</title>
    <link rel="stylesheet" href="../theme.css?v=<?= filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'certificates'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar"><h2>Certificate / Clearance Requests</h2></div>
        <?php if ($success !== ''): ?><div class="panel" role="status"><?= certificate_worker_escape($success) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="panel" role="alert"><?= certificate_worker_escape($error) ?></div><?php endif; ?>

        <section class="panel">
            <h3>Record a walk-in request</h3>
            <?php if (!$residents): ?>
                <p>No resident records.</p>
            <?php else: ?>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= certificate_worker_escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="create_walkin">
                    <div class="form-grid">
                        <label class="form-field">
                            <span>Resident</span>
                            <select name="resident_id" required>
                                <option value="">Select resident</option>
                                <?php foreach ($residents as $resident): ?>
                                    <option value="<?= (int)$resident['resident_id'] ?>">
                                        <?= certificate_worker_escape(trim($resident['lastname'] . ', ' . $resident['firstname'] . ' ' . ($resident['middlename'] ?? ''))) ?>
                                        (ID <?= (int)$resident['resident_id'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="form-field">
                            <span>Document</span>
                            <select name="certificate_type" required>
                                <option value="">Select a document</option>
                                <option value="Barangay Certificate">Barangay Certificate</option>
                                <option value="Barangay Clearance">Barangay Clearance</option>
                            </select>
                        </label>
                        <label class="form-field">
                            <span>Resident is a tenant</span>
                            <select name="tenancy" required>
                                <option value="">Select one</option>
                                <option value="resident">No</option>
                                <option value="tenant">Yes</option>
                            </select>
                        </label>
                        <label class="form-field">
                            <span>Purpose</span>
                            <input type="text" name="purpose" maxlength="255" required>
                        </label>
                    </div>
                    <button class="btn-primary" type="submit">Record Walk-in</button>
                </form>
            <?php endif; ?>
        </section>

        <section class="panel certificate-review-panel">
            <h3>Certificate Requests and Staff Review</h3>
            <?php if (!$requests): ?>
                <p>No certificate or clearance requests have been submitted.</p>
            <?php else: ?>
                <?php foreach ($requests as $request): ?>
                    <?php
                    $requestId = (int)$request['request_id'];
                    $canInterview = in_array($request['status'], ['Pending', 'Approved'], true);
                    $canRelease = in_array($request['status'], ['Pending', 'Approved'], true);
                    $canReject = in_array($request['status'], ['Pending', 'Approved', 'Rejected'], true);
                    ?>
                    <article class="certificate-review-item">
                        <div class="certificate-review-heading">
                            <?php if ($canInterview || $canRelease || $canReject): ?>
                            <div class="certificate-review-actions">
                                <div class="certificate-review-action-control">
                                    <select class="form-control certificate-review-action-select" data-action-select aria-label="Choose request action">
                                        <option value="">Choose action</option>
                                    <?php if ($canInterview): ?>
                                        <option value="interview-panel-<?= $requestId ?>">Interview</option>
                                    <?php endif; ?>
                                    <?php if ($canRelease): ?>
                                        <option value="release-panel-<?= $requestId ?>">Release</option>
                                    <?php endif; ?>
                                    <?php if ($canReject): ?>
                                        <option value="reject-panel-<?= $requestId ?>">Reject</option>
                                    <?php endif; ?>
                                    </select>
                                </div>
                                <?php if ($canInterview): ?>
                                    <div id="interview-panel-<?= $requestId ?>" class="certificate-review-form" data-action-panel hidden>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= certificate_worker_escape($csrfToken) ?>">
                                            <input type="hidden" name="request_id" value="<?= $requestId ?>">
                                            <input type="hidden" name="action" value="interview">
                                            <div class="form-grid">
                                                <label class="form-field">
                                                    <span>Interview date and time</span>
                                                    <input type="datetime-local" name="interview_at" value="<?= $request['interview_at'] ? certificate_worker_escape(date('Y-m-d\TH:i', strtotime($request['interview_at']))) : '' ?>" required>
                                                </label>
                                                <label class="form-field">
                                                    <span>Release date and time</span>
                                                    <input type="datetime-local" name="release_at" value="<?= $request['release_at'] ? certificate_worker_escape(date('Y-m-d\TH:i', strtotime($request['release_at']))) : '' ?>" required>
                                                </label>
                                                <label class="form-field">
                                                    <span>Interview remarks</span>
                                                    <textarea name="interview_remarks" rows="2"><?= certificate_worker_escape($request['interview_remarks']) ?></textarea>
                                                </label>
                                            </div>
                                            <button class="btn-primary" type="submit">Save Interview &amp; Release Dates</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                                <?php if ($canRelease): ?>
                                    <div id="release-panel-<?= $requestId ?>" class="certificate-review-form" data-action-panel hidden>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= certificate_worker_escape($csrfToken) ?>">
                                            <input type="hidden" name="request_id" value="<?= $requestId ?>">
                                            <input type="hidden" name="action" value="release">
                                            <div class="form-grid">
                                                <label><input type="checkbox" name="id_verified" value="1" <?= (int)$request['id_verified'] === 1 ? 'checked' : '' ?>> Valid ID checked</label>
                                                <label><input type="checkbox" name="address_verified" value="1" <?= (int)$request['address_verified'] === 1 ? 'checked' : '' ?>> ID address matches profile</label>
                                                <?php if ((int)$request['is_tenant'] === 1): ?>
                                                    <label><input type="checkbox" name="landlord_acknowledgment_received" value="1" <?= (int)$request['landlord_acknowledgment_received'] === 1 ? 'checked' : '' ?>> Landlord letter checked</label>
                                                <?php endif; ?>
                                                <label class="form-field">
                                                    <span>Release date and time</span>
                                                    <input type="datetime-local" name="release_at" value="<?= $request['release_at'] ? certificate_worker_escape(date('Y-m-d\TH:i', strtotime($request['release_at']))) : '' ?>" required>
                                                </label>
                                                <label class="form-field">
                                                    <span>Release remarks</span>
                                                    <textarea name="release_remarks" rows="2"><?= certificate_worker_escape($request['release_remarks']) ?></textarea>
                                                </label>
                                            </div>
                                            <button class="btn-primary" type="submit">Accept &amp; Release</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                                <?php if ($canReject): ?>
                                    <div id="reject-panel-<?= $requestId ?>" class="certificate-review-form" data-action-panel hidden>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= certificate_worker_escape($csrfToken) ?>">
                                            <input type="hidden" name="request_id" value="<?= $requestId ?>">
                                            <input type="hidden" name="action" value="reject">
                                            <label class="form-field">
                                                <span>Why is this request being rejected?</span>
                                                <textarea name="worker_remarks" rows="3" maxlength="2000" required><?= certificate_worker_escape($request['worker_remarks']) ?></textarea>
                                            </label>
                                            <button class="btn-primary" type="submit">Submit Rejection</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            <div>
                                <h4><?= certificate_worker_escape(trim($request['firstname'] . ' ' . ($request['middlename'] ?? '') . ' ' . $request['lastname'])) ?></h4>
                                <span class="status-badge status-<?= certificate_worker_escape(strtolower($request['status'])) ?>"><?= certificate_worker_escape($request['status']) ?></span>
                                <p>Request #<?= $requestId ?> · <?= certificate_worker_escape($request['certificate_type']) ?></p>
                                <?php if (mb_strlen($request['purpose'], 'UTF-8') > 100): ?>
                                    <div class="certificate-purpose">
                                        <p><strong>Purpose:</strong> <?= certificate_worker_escape(mb_substr($request['purpose'], 0, 100, 'UTF-8')) ?>…</p>
                                        <details class="certificate-purpose-more">
                                            <summary>See more</summary>
                                            <p><?= nl2br(certificate_worker_escape($request['purpose'])) ?></p>
                                        </details>
                                    </div>
                                <?php else: ?>
                                    <p><strong>Purpose:</strong> <?= certificate_worker_escape($request['purpose']) ?></p>
                                <?php endif; ?>
                                <p>Address on resident profile: <?= certificate_worker_escape($request['address'] ?: 'Not recorded') ?></p>
                                <?php if (!empty($documentsByRequest[$requestId])): ?>
                                    <p><strong>Submitted documents:</strong></p>
                                    <ul>
                                        <?php foreach ($documentsByRequest[$requestId] as $document): ?>
                                            <li>
                                                <a href="view_certificate_document.php?document_id=<?= (int)$document['document_id'] ?>" target="_blank" rel="noopener">
                                                    <?= certificate_worker_escape($document['document_type']) ?> — <?= certificate_worker_escape($document['original_name']) ?>
                                                </a>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                                <?php if ($request['worker_remarks']): ?>
                                    <p><strong>Staff remarks:</strong> <?= nl2br(certificate_worker_escape($request['worker_remarks'])) ?></p>
                                <?php endif; ?>
                                <?php if ($request['issued_at']): ?>
                                    <p><strong>Issued:</strong> <?= certificate_worker_escape(date('M j, Y g:i A', strtotime($request['issued_at']))) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if (!$canInterview && !$canRelease && !$canReject && $request['status'] === 'Released'): ?>
                            <p>This request has been released. Its issuance record is locked.</p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </main>
</div>
<script>
document.addEventListener('change', function (event) {
    const select = event.target.closest('[data-action-select]');
    if (!select) {
        return;
    }

    const request = select.closest('.certificate-review-item');
    if (!request) {
        return;
    }

    request.querySelectorAll('[data-action-panel]').forEach(function (actionPanel) {
        actionPanel.hidden = true;
    });

    const panel = select.value ? document.getElementById(select.value) : null;
    if (panel && request.contains(panel)) {
        panel.hidden = false;
    }
});
</script>
</body>
</html>
