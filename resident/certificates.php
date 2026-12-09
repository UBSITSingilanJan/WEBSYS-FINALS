<?php
require_once __DIR__ . '/auth.php';

function certificate_page_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function certificate_page_read_upload(string $field, string $label, string &$error): ?array
{
    $upload = $_FILES[$field] ?? null;
    if (
        !is_array($upload)
        || !isset($upload['error'], $upload['name'], $upload['tmp_name'])
        || !is_string($upload['name'])
        || !is_string($upload['tmp_name'])
    ) {
        $error = 'Upload the required document: ' . $label . '.';
        return null;
    }

    if ($upload['error'] !== UPLOAD_ERR_OK) {
        $error = 'Upload the required document: ' . $label . '. Files must be no larger than 5 MB.';
        return null;
    }

    $temporaryPath = $upload['tmp_name'];
    $fileSize = is_uploaded_file($temporaryPath) ? filesize($temporaryPath) : false;
    if ($fileSize === false || $fileSize <= 0 || $fileSize > 5 * 1024 * 1024) {
        $error = $label . ' must be a valid file no larger than 5 MB.';
        return null;
    }

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];
    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    if (!is_string($mimeType) || !isset($allowedTypes[$mimeType])) {
        $error = $label . ' must be a JPEG, PNG, WebP, or PDF file.';
        return null;
    }

    $fileData = file_get_contents($temporaryPath);
    if ($fileData === false) {
        $error = 'The required document could not be read: ' . $label . '.';
        return null;
    }

    $originalName = basename(str_replace('\\', '/', $upload['name']));
    $originalName = substr(trim(preg_replace('/[\x00-\x1F\x7F]/', '', $originalName)), 0, 255);
    if ($originalName === '') {
        $originalName = 'document.' . $allowedTypes[$mimeType];
    }

    return [
        'document_type' => $label,
        'original_name' => $originalName,
        'mime_type' => $mimeType,
        'file_data' => $fileData,
    ];
}

$userId = (int)$_SESSION['user_id'];
$profileQuery = $pdo->prepare(
    'SELECT resident_id, firstname, middlename, lastname, address
     FROM resident_information
     WHERE user_id = :user_id
     LIMIT 1'
);
$profileQuery->execute([':user_id' => $userId]);
$resident = $profileQuery->fetch(PDO::FETCH_ASSOC);

if (!isset($_SESSION['certificate_csrf_token'])) {
    $_SESSION['certificate_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['certificate_csrf_token'];
$error = '';
$success = $_SESSION['certificate_flash'] ?? '';
unset($_SESSION['certificate_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $submittedToken)) {
        $error = 'Your session expired. Refresh the page and submit your request again.';
    } elseif (!$resident) {
        $error = 'A resident profile is required before requesting a certificate online.';
    } else {
        $certificateType = (string)($_POST['certificate_type'] ?? '');
        $purpose = trim((string)($_POST['purpose'] ?? ''));
        $tenancy = (string)($_POST['tenancy'] ?? '');
        $documents = [];

        if (!in_array($certificateType, ['Barangay Certificate', 'Barangay Clearance'], true)) {
            $error = 'Choose a valid certificate type.';
        } elseif ($purpose === '' || mb_strlen($purpose, 'UTF-8') > 255) {
            $error = 'Enter a purpose of 1 to 255 characters.';
        } elseif (!in_array($tenancy, ['resident', 'tenant'], true)) {
            $error = 'Choose whether you are a resident or tenant at this address.';
        } else {
            $idDocument = certificate_page_read_upload('valid_id', 'a valid ID', $error);
            if ($idDocument !== null) {
                $documents[] = $idDocument;
            }
            if ($error === '' && $tenancy === 'tenant') {
                $landlordDocument = certificate_page_read_upload(
                    'landlord_letter',
                    'the landlord acknowledgment letter',
                    $error
                );
                if ($landlordDocument !== null) {
                    $documents[] = $landlordDocument;
                }
            }

            if ($error === '') {
                $pdo->beginTransaction();
                try {
                    $insert = $pdo->prepare(
                        'INSERT INTO certificate_request
                            (resident_id, created_by, certificate_type, purpose, is_tenant)
                         VALUES
                            (:resident_id, :created_by, :certificate_type, :purpose, :is_tenant)'
                    );
                    $insert->execute([
                        ':resident_id' => (int)$resident['resident_id'],
                        ':created_by' => $userId,
                        ':certificate_type' => $certificateType,
                        ':purpose' => $purpose,
                        ':is_tenant' => $tenancy === 'tenant' ? 1 : 0,
                    ]);
                    $requestId = (int)$pdo->lastInsertId();
                    $documentInsert = $pdo->prepare(
                        'INSERT INTO certificate_request_document
                            (request_id, document_type, original_name, mime_type, file_data)
                         VALUES
                            (:request_id, :document_type, :original_name, :mime_type, :file_data)'
                    );
                    foreach ($documents as $document) {
                        $documentInsert->bindValue(':request_id', $requestId, PDO::PARAM_INT);
                        $documentInsert->bindValue(':document_type', $document['document_type']);
                        $documentInsert->bindValue(':original_name', $document['original_name']);
                        $documentInsert->bindValue(':mime_type', $document['mime_type']);
                        $documentInsert->bindValue(':file_data', $document['file_data'], PDO::PARAM_LOB);
                        $documentInsert->execute();
                    }
                    $pdo->commit();
                } catch (PDOException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $exception;
                }

                $_SESSION['certificate_flash'] = 'Your request and required documents were submitted for staff verification.';
                header('Location: certificates.php');
                exit();
            }
        }
    }
}

$requests = [];
if ($resident) {
    $requestQuery = $pdo->prepare(
        'SELECT request_id, certificate_type, purpose, is_tenant, status,
                worker_remarks, interview_at, interview_remarks,
                release_at, release_remarks, issued_at, created_at
         FROM certificate_request
         WHERE resident_id = :resident_id
         ORDER BY created_at DESC, request_id DESC'
    );
    $requestQuery->execute([':resident_id' => (int)$resident['resident_id']]);
    $requests = $requestQuery->fetchAll(PDO::FETCH_ASSOC);
}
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
        <div class="topbar"><h2>Barangay Certificate / Clearance</h2></div>

        <?php if ($success !== ''): ?>
            <div class="panel" role="status"><?= certificate_page_escape($success) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="panel" role="alert"><?= certificate_page_escape($error) ?></div>
        <?php endif; ?>

        <?php if (!$resident): ?>
            <section class="panel">
                <h3>Online requests unavailable</h3>
                <p>Your account is not linked to a resident profile. Please contact the barangay office to request a certificate.</p>
            </section>
        <?php else: ?>
            <section class="panel">
                <h3>Submit a request</h3>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= certificate_page_escape($csrfToken) ?>">
                    <div class="certificate-request-columns">
                        <div class="certificate-request-column certificate-request-left">
                            <label class="form-field certificate-request-document">
                                <span>Document</span>
                                <select name="certificate_type" required>
                                    <option value="">Select a document</option>
                                    <option value="Barangay Certificate" <?= ($_POST['certificate_type'] ?? '') === 'Barangay Certificate' ? 'selected' : '' ?>>Barangay Certificate</option>
                                    <option value="Barangay Clearance" <?= ($_POST['certificate_type'] ?? '') === 'Barangay Clearance' ? 'selected' : '' ?>>Barangay Clearance</option>
                                </select>
                            </label>
                            <label class="form-field certificate-request-purpose">
                                <span>Purpose</span>
                                <input type="text" name="purpose" maxlength="255" value="<?= certificate_page_escape($_POST['purpose'] ?? '') ?>" required>
                            </label>
                            <button class="btn-primary certificate-request-submit" type="submit">Submit Request</button>
                        </div>
                        <div class="certificate-request-column certificate-request-right">
                            <div class="form-field certificate-request-tenancy">
                                <label for="certificateTenancy">Are you a tenant at this address?</label>
                                <select id="certificateTenancy" name="tenancy" required>
                                    <option value="">Select one</option>
                                    <option value="resident" <?= ($_POST['tenancy'] ?? '') === 'resident' ? 'selected' : '' ?>>Resident</option>
                                    <option value="tenant" <?= ($_POST['tenancy'] ?? '') === 'tenant' ? 'selected' : '' ?>>Tenant</option>
                                </select>
                            </div>
                            <div id="certificateRequirements" class="certificate-requirements" hidden aria-live="polite">
                                <h4>Required documents</h4>
                                <label id="validIdField" class="form-field">
                                    <span>Upload a valid government-issued ID *</span>
                                    <input id="validIdInput" type="file" name="valid_id" accept=".jpg,.jpeg,.png,.webp,.pdf" required>
                                </label>
                                <label id="landlordLetterField" class="form-field" hidden>
                                    <span>Upload the landlord's acknowledgment letter *</span>
                                    <input id="landlordLetterInput" type="file" name="landlord_letter" accept=".jpg,.jpeg,.png,.webp,.pdf" disabled>
                                </label>
                            </div>
                        </div>
                    </div>
                </form>
            </section>

            <section class="panel">
                <h3>My requests</h3>
                <?php if (!$requests): ?>
                    <p>You have not submitted any certificate or clearance requests.</p>
                <?php else: ?>
                    <div class="table-wrapper">
                        <table class="applicant-table">
                            <thead>
                            <tr>
                                <th>Document / Purpose</th>
                                <th>Submitted</th>
                                <th>Status</th>
                                <th>Interview</th>
                                <th>Release</th>
                                <th>Staff Remarks</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($requests as $request): ?>
                                <tr>
                                    <td>
                                        <strong><?= certificate_page_escape($request['certificate_type']) ?></strong><br>
                                        <?= certificate_page_escape($request['purpose']) ?>
                                        <?php if ((int)$request['is_tenant'] === 1): ?>
                                            <br><small>Tenant: landlord acknowledgment required</small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= certificate_page_escape(date('M j, Y', strtotime($request['created_at']))) ?></td>
                                    <td><span class="status-badge status-<?= certificate_page_escape(strtolower($request['status'])) ?>"><?= certificate_page_escape($request['status']) ?></span></td>
                                    <td>
                                        <?= $request['interview_at'] ? certificate_page_escape(date('M j, Y g:i A', strtotime($request['interview_at']))) : 'Not scheduled' ?>
                                        <?php if ($request['interview_remarks']): ?><br><small><?= nl2br(certificate_page_escape($request['interview_remarks'])) ?></small><?php endif; ?>
                                    </td>
                                    <td>
                                        <?= $request['release_at'] ? certificate_page_escape(date('M j, Y g:i A', strtotime($request['release_at']))) : ($request['issued_at'] ? 'Released' : 'Not scheduled') ?>
                                        <?php if ($request['release_remarks']): ?><br><small><?= nl2br(certificate_page_escape($request['release_remarks'])) ?></small><?php endif; ?>
                                    </td>
                                    <td><?= $request['worker_remarks'] ? nl2br(certificate_page_escape($request['worker_remarks'])) : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>
</div>
<script>
const tenancySelect = document.getElementById('certificateTenancy');
const requestColumns = document.querySelector('.certificate-request-columns');
const requirements = document.getElementById('certificateRequirements');
const validIdField = document.getElementById('validIdField');
const validIdInput = document.getElementById('validIdInput');
const landlordLetterField = document.getElementById('landlordLetterField');
const landlordLetterInput = document.getElementById('landlordLetterInput');

function updateCertificateRequirements() {
    const tenancy = tenancySelect.value;
    const isTenant = tenancy === 'tenant';
    const hasSelection = tenancy === 'resident' || isTenant;

    requirements.hidden = !hasSelection;
    requestColumns.classList.toggle('has-certificate-requirements', hasSelection);
    validIdField.hidden = !hasSelection;
    validIdInput.disabled = !hasSelection;
    validIdInput.required = hasSelection;
    landlordLetterField.hidden = !isTenant;
    landlordLetterInput.disabled = !isTenant;
    landlordLetterInput.required = isTenant;

}

tenancySelect.addEventListener('change', updateCertificateRequirements);
updateCertificateRequirements();
</script>
</body>
</html>
