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
    } elseif (($_POST['action'] ?? '') === 'update_request') {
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
            $status = (string)($_POST['status'] ?? '');
            $idVerified = isset($_POST['id_verified']) && $_POST['id_verified'] === '1' ? 1 : 0;
            $addressVerified = isset($_POST['address_verified']) && $_POST['address_verified'] === '1' ? 1 : 0;
            $landlordAcknowledgment = isset($_POST['landlord_acknowledgment_received'])
                && $_POST['landlord_acknowledgment_received'] === '1' ? 1 : 0;
            $workerRemarks = trim((string)($_POST['worker_remarks'] ?? ''));
            $interviewRemarks = trim((string)($_POST['interview_remarks'] ?? ''));
            $releaseRemarks = trim((string)($_POST['release_remarks'] ?? ''));
            $scheduleValid = true;
            $interviewAt = certificate_parse_schedule(trim((string)($_POST['interview_at'] ?? '')), $scheduleValid);
            $releaseAt = certificate_parse_schedule(trim((string)($_POST['release_at'] ?? '')), $scheduleValid);

            if (!in_array($status, ['Pending', 'Approved', 'Rejected', 'Released'], true)) {
                $error = 'Choose a valid request status.';
            } elseif (!$scheduleValid) {
                $error = 'Enter a valid interview and release date and time.';
            } elseif ($currentRequest['status'] === 'Released' && $status !== 'Released') {
                $error = 'Released requests cannot be reopened or changed to another status.';
            } elseif ($status === 'Released' && !in_array($currentRequest['status'], ['Approved', 'Released'], true)) {
                $error = 'Approve the request before marking it released.';
            } elseif (in_array($status, ['Approved', 'Released'], true) && (!$idVerified || !$addressVerified)) {
                $error = 'Verify the resident ID and address before approving or releasing this request.';
            } elseif (
                in_array($status, ['Approved', 'Released'], true)
                && (int)$currentRequest['is_tenant'] === 1
                && !$landlordAcknowledgment
            ) {
                $error = 'Record receipt of the tenant landlord acknowledgment before approval or release.';
            } elseif ($status === 'Released' && !$releaseAt) {
                $error = 'Set the release schedule before marking the document as released.';
            } elseif ($status === 'Rejected' && $workerRemarks === '') {
                $error = 'Add a staff remark explaining the rejection.';
            } else {
                $update = $pdo->prepare(
                    'UPDATE certificate_request
                     SET id_verified = :id_verified,
                         address_verified = :address_verified,
                         landlord_acknowledgment_received = :landlord_acknowledgment_received,
                         status = :status,
                         worker_remarks = :worker_remarks,
                         interview_at = :interview_at,
                         interview_remarks = :interview_remarks,
                         release_at = :release_at,
                         release_remarks = :release_remarks,
                         issued_at = CASE WHEN :issued = 1 THEN COALESCE(issued_at, NOW()) ELSE NULL END
                     WHERE request_id = :request_id'
                );
                $update->execute([
                    ':id_verified' => $idVerified,
                    ':address_verified' => $addressVerified,
                    ':landlord_acknowledgment_received' => $landlordAcknowledgment,
                    ':status' => $status,
                    ':worker_remarks' => $workerRemarks !== '' ? $workerRemarks : null,
                    ':interview_at' => $interviewAt,
                    ':interview_remarks' => $interviewRemarks !== '' ? $interviewRemarks : null,
                    ':release_at' => $releaseAt,
                    ':release_remarks' => $releaseRemarks !== '' ? $releaseRemarks : null,
                    ':issued' => $status === 'Released' ? 1 : 0,
                    ':request_id' => $requestId,
                ]);
                $_SESSION['certificate_worker_flash'] = 'Request review and schedule saved.';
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
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Certificate Requests</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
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
                <p>Add the resident to the resident registry before recording a walk-in certificate request.</p>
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

        <section class="panel">
            <h3>Requests and staff review</h3>
            <?php if (!$requests): ?>
                <p>No certificate or clearance requests have been submitted.</p>
            <?php else: ?>
                <?php foreach ($requests as $request): ?>
                    <details class="panel">
                        <summary>
                            <strong><?= certificate_worker_escape(trim($request['firstname'] . ' ' . ($request['middlename'] ?? '') . ' ' . $request['lastname'])) ?></strong>
                            — <?= certificate_worker_escape($request['certificate_type']) ?>
                            <span class="status-badge status-<?= certificate_worker_escape(strtolower($request['status'])) ?>"><?= certificate_worker_escape($request['status']) ?></span>
                        </summary>
                        <p>
                            Request #<?= (int)$request['request_id'] ?> · <?= certificate_worker_escape($request['purpose']) ?>
                            · Submitted <?= certificate_worker_escape(date('M j, Y', strtotime($request['created_at']))) ?>
                        </p>
                        <p>Address on resident profile: <?= certificate_worker_escape($request['address'] ?: 'Not recorded') ?></p>
                        <?php if (!empty($request['resident_document_path'])): ?>
                            <p><a href="../<?= certificate_worker_escape($request['resident_document_path']) ?>" target="_blank" rel="noopener">View uploaded supporting document</a></p>
                        <?php endif; ?>
                        <?php if ((int)$request['is_tenant'] === 1): ?>
                            <p>Tenant request: landlord acknowledgment must be received before approval.</p>
                            <?php if (!empty($request['landlord_document_path'])): ?>
                                <p><a href="../<?= certificate_worker_escape($request['landlord_document_path']) ?>" target="_blank" rel="noopener">View landlord acknowledgment document</a></p>
                            <?php endif; ?>
                        <?php endif; ?>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= certificate_worker_escape($csrfToken) ?>">
                            <input type="hidden" name="action" value="update_request">
                            <input type="hidden" name="request_id" value="<?= (int)$request['request_id'] ?>">
                            <div class="form-grid">
                                <label class="form-field">
                                    <span>Status</span>
                                    <select name="status" required>
                                        <?php foreach (['Pending', 'Approved', 'Rejected', 'Released'] as $status): ?>
                                            <option value="<?= $status ?>" <?= $request['status'] === $status ? 'selected' : '' ?>><?= $status ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="form-field">
                                    <span>Interview schedule</span>
                                    <input type="datetime-local" name="interview_at" value="<?= $request['interview_at'] ? certificate_worker_escape(date('Y-m-d\TH:i', strtotime($request['interview_at']))) : '' ?>">
                                </label>
                                <label class="form-field">
                                    <span>Interview remarks</span>
                                    <textarea name="interview_remarks" rows="2"><?= certificate_worker_escape($request['interview_remarks']) ?></textarea>
                                </label>
                                <label class="form-field">
                                    <span>Release schedule</span>
                                    <input type="datetime-local" name="release_at" value="<?= $request['release_at'] ? certificate_worker_escape(date('Y-m-d\TH:i', strtotime($request['release_at']))) : '' ?>">
                                </label>
                                <label class="form-field">
                                    <span>Release remarks</span>
                                    <textarea name="release_remarks" rows="2"><?= certificate_worker_escape($request['release_remarks']) ?></textarea>
                                </label>
                                <label class="form-field">
                                    <span>Staff remarks / rejection reason</span>
                                    <textarea name="worker_remarks" rows="2"><?= certificate_worker_escape($request['worker_remarks']) ?></textarea>
                                </label>
                            </div>
                            <div class="form-grid">
                                <label><input type="checkbox" name="id_verified" value="1" <?= (int)$request['id_verified'] === 1 ? 'checked' : '' ?>> Valid ID checked</label>
                                <label><input type="checkbox" name="address_verified" value="1" <?= (int)$request['address_verified'] === 1 ? 'checked' : '' ?>> ID address verified</label>
                                <?php if ((int)$request['is_tenant'] === 1): ?>
                                    <label><input type="checkbox" name="landlord_acknowledgment_received" value="1" <?= (int)$request['landlord_acknowledgment_received'] === 1 ? 'checked' : '' ?>> Landlord acknowledgment received</label>
                                <?php endif; ?>
                            </div>
                            <?php if ($request['issued_at']): ?>
                                <p>Issued <?= certificate_worker_escape(date('M j, Y g:i A', strtotime($request['issued_at']))) ?></p>
                            <?php endif; ?>
                            <button class="btn-primary" type="submit">Save Review</button>
                        </form>
                    </details>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </main>
</div>
</body>
</html>
