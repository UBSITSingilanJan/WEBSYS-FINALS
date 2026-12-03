<?php
require_once __DIR__ . '/auth.php';

function certificate_page_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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

        if (!in_array($certificateType, ['Barangay Certificate', 'Barangay Clearance'], true)) {
            $error = 'Choose a valid certificate type.';
        } elseif ($purpose === '' || mb_strlen($purpose, 'UTF-8') > 255) {
            $error = 'Enter a purpose of 1 to 255 characters.';
        } elseif (!in_array($tenancy, ['resident', 'tenant'], true)) {
            $error = 'Choose whether you are a resident or tenant at this address.';
        } else {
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
            $_SESSION['certificate_flash'] = 'Your request was submitted. Staff will verify your ID and address.';
            header('Location: certificates.php');
            exit();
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
    <link rel="stylesheet" href="../theme.css">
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
                <p>Staff will verify your valid ID and address before approval. Tenants must present a landlord acknowledgment letter.</p>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= certificate_page_escape($csrfToken) ?>">
                    <div class="form-grid">
                        <label class="form-field">
                            <span>Document</span>
                            <select name="certificate_type" required>
                                <option value="">Select a document</option>
                                <option value="Barangay Certificate">Barangay Certificate</option>
                                <option value="Barangay Clearance">Barangay Clearance</option>
                            </select>
                        </label>
                        <label class="form-field">
                            <span>Are you a tenant at this address?</span>
                            <select name="tenancy" required>
                                <option value="">Select one</option>
                                <option value="resident">Resident</option>
                                
                                <option value="tenant">Tenant</option>
                            </select>
                        </label>
                        <label class="form-field">
                            <span>Purpose</span>
                            <input type="text" name="purpose" maxlength="255" required>
                        </label>
                    </div>
                    <button class="btn-primary" type="submit">Submit Request</button>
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
</body>
</html>
