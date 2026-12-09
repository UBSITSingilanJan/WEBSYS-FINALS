<?php
require_once __DIR__ . '/auth.php';
require_once "../dbconn.php";
require_once "../classes/beneficiary.php";

$conn = new Beneficiary($pdo);

$resident_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$resident = null;
$history = [];
$received = false;

if ($resident_id) {
    try {
        $resident = $conn->find_resident($resident_id);

        if ($resident) {
            $history = $conn->aid_history($resident['resident_id']);
            $received = $conn->has_received($resident['resident_id']);
        }
    } catch (Throwable $e) {
        $resident = null;
        $history = [];
        $received = false;
    }
}

$resident_name = '';
if (is_array($resident)) {
    $name_parts = [];
    foreach (['firstname', 'middlename', 'lastname'] as $field) {
        $value = $resident[$field] ?? '';
        if (trim((string) $value) !== '') {
            $name_parts[] = trim((string) $value);
        }
    }
    $resident_name = implode(' ', $name_parts);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Resident Record</title>
    <link rel="stylesheet" href="../theme.css">
</head>
<body>
<div class="dashboard">

    <?php $activePage = 'residents'; require __DIR__ . '/sidebar.php'; ?>

    <main class="main-content">
<div class="topbar">
        <div>
            <nav class="breadcrumb"><a href="resident_management.php"><i data-icon="arrowLeft"></i>Manage Residents</a></nav>
            <h2>Resident Record</h2>
            <p class="page-subtitle">Profile summary and the assistance this resident has received.</p>
        </div>
        <div class="topbar-actions"><button type="button" class="ui-btn ui-btn-outline" onclick="window.print()">Print Record</button></div>
    </div>

        <?php if (!$resident): ?>
            <section class="panel"><p class="empty-message">Record not found.</p></section>
        <?php else: ?>
            <section class="panel">
                <div class="panel-header">
                    <h3>
                        <?php echo htmlspecialchars($resident_name ?: 'Resident', ENT_QUOTES, 'UTF-8'); ?>
                        <span class="badge <?php echo $received ? 'badge-yes' : 'badge-no'; ?>">
                            <?php echo $received ? 'Already received aid' : 'No record yet'; ?>
                        </span>
                    </h3>
                </div>

                <div class="table-wrapper">
                    <table class="applicant-table">
                        <tbody>
                            <tr><th>Resident ID</th><td><?php echo htmlspecialchars((string)($resident['resident_id'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td></tr>
                            <tr><th>Age</th><td><?php echo htmlspecialchars((string)($resident['age'] ?? 'N/A')); ?></td></tr>
                            <tr><th>Gender</th><td><?php echo htmlspecialchars((string)($resident['gender'] ?? 'N/A')); ?></td></tr>
                            <tr><th>Contact Number</th><td><?php echo htmlspecialchars((string)($resident['contact'] ?? 'N/A')); ?></td></tr>
                            <tr><th>Address</th><td><?php echo htmlspecialchars((string)($resident['address'] ?? 'N/A')); ?></td></tr>
                            <?php
                                $residencyLabel = ($resident['tenure_status'] ?? '') === 'Tenant' ? 'Tenant'
                                    : ((($resident['tenure_status'] ?? '') === 'Owner') ? 'Permanent resident (owner)'
                                    : (($resident['residency_type'] ?? '') === 'Temporary Resident' ? 'Tenant' : (($resident['residency_type'] ?? '') === 'Permanent Resident' ? 'Permanent resident (owner)' : 'Not recorded')));
                            ?>
                            <tr><th>Residency type</th><td><?php echo htmlspecialchars($residencyLabel); ?></td></tr>
                            <?php if (!empty($resident['move_in_date'])): ?>
                                <tr><th>Moved in</th><td><?php echo htmlspecialchars(date('F j, Y', strtotime($resident['move_in_date']))); ?></td></tr>
                            <?php endif; ?>
                            <?php if (($resident['tenure_status'] ?? '') === 'Tenant'): ?>
                                <tr><th>Landlord</th><td><?php echo htmlspecialchars(trim(($resident['landlord_name'] ?? '') . ' ' . ($resident['landlord_contact'] ?? '')) ?: 'Not recorded'); ?></td></tr>
                                <tr><th>Landlord document</th><td><?php if (!empty($resident['landlord_doc_path'])): ?><a href="../resident_document.php?id=<?php echo (int)$resident['resident_id']; ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars((string)$resident['landlord_doc_name']); ?></a><?php else: ?><span class="status-badge status-rejected">Missing</span><?php endif; ?></td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="panel">
                <div class="panel-header"><h3>Aid History</h3></div>

                <?php if (empty($history)): ?>
                    <p class="empty-message">No record yet.</p>
                <?php else: ?>
                    <div class="table-wrapper">
                        <table class="applicant-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Assistance Program</th>
                                    <th>Amount Released</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($history as $fetch): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string)($fetch['release_date'] ?? 'N/A')); ?></td>
                                    <td><?php echo htmlspecialchars((string)($fetch['program'] ?? 'N/A')); ?></td>
                                    <td>₱<?php echo number_format((float)($fetch['amount'] ?? 0), 2); ?></td>
                                    <td><?php echo htmlspecialchars((string)($fetch['remarks'] ?? '—')); ?></td>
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