<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';

function certificate_worker_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
        // Staff review now happens on the request's own page.
        header('Location: certificate_view.php?id=' . (int)($_POST['request_id'] ?? 0) . '&action=' . urlencode((string)$_POST['action']));
        exit();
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

$view = ($_GET['view'] ?? '') === 'walkin' || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_walkin' && $error !== '')
    ? 'walkin'
    : 'requests';
$statusCounts = ['All' => count($requests), 'Pending' => 0, 'Approved' => 0, 'Released' => 0, 'Rejected' => 0];
foreach ($requests as $countedRequest) {
    if (isset($statusCounts[$countedRequest['status']])) {
        $statusCounts[$countedRequest['status']]++;
    }
}
$statusFilter = (string)($_GET['status'] ?? ($statusCounts['Pending'] > 0 ? 'Pending' : 'All'));
if (!isset($statusCounts[$statusFilter])) {
    $statusFilter = 'All';
}
$certificateSearch = trim((string)($_GET['q'] ?? ''));
$requests = array_values(array_filter($requests, static function ($request) use ($statusFilter, $certificateSearch) {
    if ($statusFilter !== 'All' && $request['status'] !== $statusFilter) {
        return false;
    }
    if ($certificateSearch === '') {
        return true;
    }
    $haystack = implode(' ', [$request['firstname'], $request['middlename'] ?? '', $request['lastname'], $request['certificate_type'], $request['purpose'], '#' . $request['request_id']]);
    return mb_stripos($haystack, $certificateSearch, 0, 'UTF-8') !== false;
}));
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
                <h2>Certificate / Clearance Requests</h2>
                <p class="page-subtitle">Open a request to see the uploaded ID, schedule the interview, then verify and release.</p>
            </div>
        </div>
        <?php if ($success !== ''): ?><div class="ui-alert ui-alert-success" role="status"><?= certificate_worker_escape($success) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="ui-alert ui-alert-error" role="alert"><?= certificate_worker_escape($error) ?></div><?php endif; ?>

        <nav class="page-tabs" aria-label="Certificate sections">
            <a href="certificates.php" class="<?= $view === 'requests' ? 'is-active' : '' ?>"><i data-icon="list"></i>Requests <span class="tab-count"><?= (int)$statusCounts['All'] ?></span></a>
            <a href="certificates.php?view=walkin" class="<?= $view === 'walkin' ? 'is-active' : '' ?>"><i data-icon="plus"></i>Record Walk-in</a>
        </nav>

        <?php if ($view === 'walkin'): ?>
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
                    <div class="form-actions">
                        <a class="ui-btn ui-btn-outline" href="certificates.php">Cancel</a>
                        <button class="ui-btn" type="submit">Record Walk-in</button>
                    </div>
                </form>
            <?php endif; ?>
        </section>

        <?php endif; ?>

        <?php if ($view === 'requests'): ?>
        <section class="panel">
            <h3>Certificate Requests and Staff Review</h3>
            <div class="toolbar">
                <form method="get" class="search-form">
                    <input type="hidden" name="status" value="<?= certificate_worker_escape($statusFilter) ?>">
                    <input class="search-input" type="search" name="q" value="<?= certificate_worker_escape($certificateSearch) ?>" placeholder="Search name, document or purpose…">
                    <button class="search-btn" type="submit">Search</button>
                    <?php if ($certificateSearch !== ''): ?><a class="search-clear" href="certificates.php?status=<?= certificate_worker_escape($statusFilter) ?>">Clear</a><?php endif; ?>
                </form>
                <div class="chip-group" role="group" aria-label="Filter by status">
                    <?php foreach ($statusCounts as $statusKey => $statusCount): ?>
                        <a class="chip<?= $statusFilter === $statusKey ? ' is-active' : '' ?>" href="certificates.php?status=<?= certificate_worker_escape($statusKey) ?><?= $certificateSearch !== '' ? '&amp;q=' . certificate_worker_escape(urlencode($certificateSearch)) : '' ?>"><?= certificate_worker_escape($statusKey) ?> <span><?= (int)$statusCount ?></span></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php if (!$requests): ?>
                <p class="empty-message">No requests in this list.</p>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="applicant-table">
                        <thead>
                        <tr>
                            <th scope="col">Resident</th>
                            <th scope="col">Document / Purpose</th>
                            <th scope="col">Submitted</th>
                            <th scope="col">Interview</th>
                            <th scope="col">Files</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="col-actions">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($requests as $request): $requestId = (int)$request['request_id']; ?>
                            <tr>
                                <td>
                                    <span class="cell-main"><?= certificate_worker_escape(trim($request['firstname'] . ' ' . $request['lastname'])) ?></span>
                                    <span class="cell-sub">#<?= $requestId ?> · <?= (int)$request['is_tenant'] === 1 ? 'Tenant' : 'Resident' ?></span>
                                </td>
                                <td>
                                    <span class="cell-main"><?= certificate_worker_escape($request['certificate_type']) ?></span>
                                    <span class="cell-sub"><?= certificate_worker_escape(mb_strimwidth($request['purpose'], 0, 60, '…', 'UTF-8')) ?></span>
                                </td>
                                <td><?= certificate_worker_escape(date('M j, Y', strtotime($request['created_at']))) ?></td>
                                <td><?= $request['interview_at'] ? certificate_worker_escape(date('M j, g:i A', strtotime($request['interview_at']))) : '<span class="cell-sub">Not set</span>' ?></td>
                                <td><?= count($documentsByRequest[$requestId] ?? []) ?: '<span class="cell-sub">Walk-in</span>' ?></td>
                                <td><span class="status-badge status-<?= certificate_worker_escape(strtolower($request['status'])) ?>"><?= certificate_worker_escape($request['status']) ?></span></td>
                                <td class="col-actions">
                                    <div class="table-actions">
                                        <a class="ui-btn ui-btn-sm<?= in_array($request['status'], ['Pending', 'Approved'], true) ? '' : ' ui-btn-outline' ?>" href="certificate_view.php?id=<?= $requestId ?>"><?= in_array($request['status'], ['Pending', 'Approved'], true) ? 'Review' : 'View' ?></a>
                                    </div>
                                </td>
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
