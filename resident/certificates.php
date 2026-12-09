<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../classes/notification.php';

function certificate_page_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function certificate_page_read_upload(string $field, string $documentType, string $label, string &$error): ?array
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
        'document_type' => $documentType,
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
        $idAddress = trim((string)($_POST['id_address'] ?? ''));
        $documents = [];

        if (!in_array($certificateType, ['Barangay Certificate', 'Barangay Clearance'], true)) {
            $error = 'Choose a valid certificate type.';
        } elseif ($purpose === '' || mb_strlen($purpose, 'UTF-8') > 255) {
            $error = 'Enter a purpose of 1 to 255 characters.';
        } elseif (!in_array($tenancy, ['resident', 'tenant'], true)) {
            $error = 'Choose whether you are a resident or tenant at this address.';
        } elseif ($idAddress === '' || mb_strlen($idAddress, 'UTF-8') > 255) {
            $error = 'Type the address exactly as it appears on your valid ID.';
        } else {
            $idDocument = certificate_page_read_upload('valid_id', 'Valid ID', 'a valid ID', $error);
            if ($idDocument !== null) {
                $documents[] = $idDocument;
            }
            if ($error === '' && $tenancy === 'tenant') {
                $landlordDocument = certificate_page_read_upload(
                    'landlord_letter',
                    'Landlord Acknowledgment Letter',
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
                            (resident_id, created_by, certificate_type, purpose, is_tenant, id_address)
                         VALUES
                            (:resident_id, :created_by, :certificate_type, :purpose, :is_tenant, :id_address)'
                    );
                    $insert->execute([
                        ':resident_id' => (int)$resident['resident_id'],
                        ':created_by' => $userId,
                        ':certificate_type' => $certificateType,
                        ':purpose' => $purpose,
                        ':is_tenant' => $tenancy === 'tenant' ? 1 : 0,
                        ':id_address' => $idAddress,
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

                Notification::toRole($pdo, 'worker', 'New ' . $certificateType . ' request',
                    trim($resident['firstname'] . ' ' . $resident['lastname']) . ' uploaded documents for verification.',
                    'worker/certificate_view.php?id=' . $requestId, 'Certificate');
                $_SESSION['certificate_flash'] = 'Your request and required documents were submitted for staff verification.';
                header('Location: certificates.php');
                exit();
            }
        }
    }
}

$view = (($_GET['view'] ?? '') === 'new' || ($_SERVER['REQUEST_METHOD'] === 'POST' && $error !== '')) ? 'new' : 'list';
$requests = [];
if ($resident) {
    $requestQuery = $pdo->prepare(
        'SELECT request_id, certificate_type, purpose, is_tenant, status,
                worker_remarks, interview_at, interview_remarks,
                release_at, release_remarks, issued_at, created_at, id_address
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
        <div class="topbar">
            <div>
                <h2>Barangay Certificate / Clearance</h2>
                <p class="page-subtitle">Request a certificate online. Staff check your valid ID and address, then schedule an interview.</p>
            </div>
            <?php if ($resident && $view === 'list'): ?>
                <div class="topbar-actions"><a class="ui-btn" href="certificates.php?view=new">New Request</a></div>
            <?php endif; ?>
        </div>

        <?php if ($success !== ''): ?><div class="ui-alert ui-alert-success" role="status"><?= certificate_page_escape($success) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="ui-alert ui-alert-error" role="alert"><?= certificate_page_escape($error) ?></div><?php endif; ?>

        <?php if (!$resident): ?>
            <section class="panel">
                <h3>Online requests unavailable</h3>
                <p>Your account is not linked to a resident profile. Please contact the barangay office to request a certificate.</p>
            </section>
        <?php else: ?>
            <nav class="page-tabs" aria-label="Certificate sections">
                <a href="certificates.php" class="<?= $view === 'list' ? 'is-active' : '' ?>"><i data-icon="list"></i>My Requests <span class="tab-count"><?= count($requests) ?></span></a>
                <a href="certificates.php?view=new" class="<?= $view === 'new' ? 'is-active' : '' ?>"><i data-icon="plus"></i>New Request</a>
            </nav>

            <?php if ($view === 'new'): ?>
            <section class="panel">
                <div class="panel-header"><h3>Request a Document</h3></div>
                <form method="post" enctype="multipart/form-data" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= certificate_page_escape($csrfToken) ?>">
                    <div class="form-grid">
                        <label>Document
                            <select name="certificate_type" required>
                                <option value="">Select a document</option>
                                <?php foreach (['Barangay Certificate', 'Barangay Clearance'] as $type): ?>
                                    <option value="<?= $type ?>" <?= ($_POST['certificate_type'] ?? '') === $type ? 'selected' : '' ?>><?= $type ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Purpose
                            <input type="text" name="purpose" maxlength="255" placeholder="e.g. Employment requirement" value="<?= certificate_page_escape($_POST['purpose'] ?? '') ?>" required>
                        </label>
                        <label>Are you a resident or a tenant at your address?
                            <select id="certificateTenancy" name="tenancy" required>
                                <option value="">Select one</option>
                                <option value="resident" <?= ($_POST['tenancy'] ?? '') === 'resident' ? 'selected' : '' ?>>Resident (own or family home)</option>
                                <option value="tenant" <?= ($_POST['tenancy'] ?? '') === 'tenant' ? 'selected' : '' ?>>Tenant (renting or boarding)</option>
                            </select>
                        </label>
                        <label>Address on your valid ID
                            <input type="text" name="id_address" maxlength="255" required placeholder="House no., street, barangay, city" value="<?= certificate_page_escape($_POST['id_address'] ?? '') ?>">
                            <span class="form-hint">Type it exactly as printed on the ID so staff can confirm where you are from.</span>
                        </label>
                    </div>
                    <fieldset id="certificateRequirements" class="form-fieldset" hidden aria-live="polite">
                        <legend>Required documents</legend>
                        <div class="form-grid">
                            <label id="validIdField">Valid government-issued ID (photo or PDF) *
                                <input id="validIdInput" type="file" name="valid_id" accept=".jpg,.jpeg,.png,.webp,.pdf">
                            </label>
                            <label id="landlordLetterField" hidden>Landlord acknowledgment letter *
                                <input id="landlordLetterInput" type="file" name="landlord_letter" accept=".jpg,.jpeg,.png,.webp,.pdf" disabled>
                                <span class="form-hint">Required for tenants. It must be signed by your landlord.</span>
                            </label>
                        </div>
                        <p class="form-hint">JPEG, PNG, WebP or PDF, up to 5 MB each.</p>
                    </fieldset>
                    <div class="form-actions">
                        <a class="ui-btn ui-btn-outline" href="certificates.php">Cancel</a>
                        <button class="ui-btn" type="submit">Submit Request</button>
                    </div>
                </form>
            </section>
            <?php else: ?>
            <section class="panel">
                <div class="panel-header"><h3>My Requests</h3></div>
                <?php if (!$requests): ?>
                    <p class="empty-message">You have not submitted any certificate or clearance requests. <a href="certificates.php?view=new">Request one now.</a></p>
                <?php else: ?>
                    <div class="table-wrapper">
                        <table class="applicant-table">
                            <thead>
                            <tr>
                                <th scope="col">Document / Purpose</th>
                                <th scope="col">Submitted</th>
                                <th scope="col">Interview</th>
                                <th scope="col">Release</th>
                                <th scope="col">Status</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($requests as $request): ?>
                                <tr>
                                    <td>
                                        <span class="cell-main"><?= certificate_page_escape($request['certificate_type']) ?></span>
                                        <span class="cell-sub"><?= certificate_page_escape($request['purpose']) ?><?= (int)$request['is_tenant'] === 1 ? ' · Tenant' : '' ?></span>
                                    </td>
                                    <td><?= certificate_page_escape(date('M j, Y', strtotime($request['created_at']))) ?></td>
                                    <td>
                                        <?= $request['interview_at'] ? certificate_page_escape(date('M j, Y g:i A', strtotime($request['interview_at']))) : '<span class="cell-sub">Not scheduled</span>' ?>
                                        <?php if ($request['interview_remarks']): ?><span class="cell-sub"><?= certificate_page_escape($request['interview_remarks']) ?></span><?php endif; ?>
                                    </td>
                                    <td>
                                        <?= $request['release_at'] ? certificate_page_escape(date('M j, Y g:i A', strtotime($request['release_at']))) : '<span class="cell-sub">After verification</span>' ?>
                                        <?php if ($request['release_remarks']): ?><span class="cell-sub"><?= certificate_page_escape($request['release_remarks']) ?></span><?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?= certificate_page_escape(strtolower($request['status'])) ?>"><?= certificate_page_escape($request['status']) ?></span>
                                        <?php if ($request['worker_remarks']): ?><span class="cell-sub"><?= certificate_page_escape($request['worker_remarks']) ?></span><?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</div>
<script>
(function () {
    const tenancySelect = document.getElementById('certificateTenancy');
    if (!tenancySelect) {
        return;
    }
    const requirements = document.getElementById('certificateRequirements');
    const validIdInput = document.getElementById('validIdInput');
    const landlordLetterField = document.getElementById('landlordLetterField');
    const landlordLetterInput = document.getElementById('landlordLetterInput');
    function update() {
        const isTenant = tenancySelect.value === 'tenant';
        const hasSelection = tenancySelect.value !== '';
        requirements.hidden = !hasSelection;
        validIdInput.required = hasSelection;
        landlordLetterField.hidden = !isTenant;
        landlordLetterInput.disabled = !isTenant;
        landlordLetterInput.required = isTenant;
    }
    tenancySelect.addEventListener('change', update);
    update();
})();
</script>
</body>
</html>
