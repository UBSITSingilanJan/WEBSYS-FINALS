<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';

function beneficiaries_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$rows = $pdo->query(
    "SELECT a.applicant_id, a.resident_id, a.reference_no, a.firstname, a.middlename, a.lastname,
            a.aid_type, a.email, a.contact, a.application_date,
            COALESCE((
                SELECT SUM(r.amount)
                FROM assistance_release r
                WHERE r.applicant_id = a.applicant_id
            ), 0) AS total_received,
            (
                SELECT MAX(r.release_date)
                FROM assistance_release r
                WHERE r.applicant_id = a.applicant_id
            ) AS last_release
     FROM application a
     WHERE a.status = 'Approved'
     ORDER BY a.lastname, a.firstname"
)->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Beneficiaries</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
    <link rel="stylesheet" href="beneficiaries.css?v=<?= (int)filemtime(__DIR__ . '/beneficiaries.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'beneficiaries'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <h2>Approved Beneficiaries</h2>
        </div>
        <section class="panel">
            <p>Find approved applicants and open their application or aid history for more details.</p>
            <div class="beneficiary-toolbar">
                <label class="beneficiary-search">
                    <svg aria-hidden="true" viewBox="0 0 24 24">
                        <circle cx="10.8" cy="10.8" r="6.8"></circle>
                        <path d="m16 16 5 5"></path>
                    </svg>
                    <input id="beneficiary-search" type="search" autocomplete="off"
                           placeholder="Search name, reference, program, or contact"
                           aria-label="Search approved beneficiaries">
                </label>
                <button id="beneficiary-search-clear" class="btn-secondary beneficiary-search-clear"
                        type="button" hidden>Clear</button>
                <p id="beneficiary-result-count" class="beneficiary-result-count" aria-live="polite">
                    <?= count($rows) ?> beneficiaries
                </p>
            </div>
            <div class="table-wrapper">
                <table class="applicant-table beneficiaries-table">
                    <thead>
                    <tr>
                        <th>Reference No.</th>
                        <th>Beneficiary</th>
                        <th>Program</th>
                        <th>Assistance</th>
                        <th>Details</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $reference = $row['reference_no'] ?: '#' . $row['applicant_id'];
                        $name = trim($row['firstname'] . ' ' . ($row['middlename'] ?? '') . ' ' . $row['lastname']);
                        $contact = $row['contact'] ?: $row['email'];
                        $applicationDate = $row['application_date']
                            ? date('M j, Y', strtotime($row['application_date']))
                            : 'Date unavailable';
                        $lastRelease = $row['last_release']
                            ? date('M j, Y', strtotime($row['last_release']))
                            : 'Not yet released';
                        $searchText = implode(' ', [
                            $reference,
                            $name,
                            $row['aid_type'],
                            $contact,
                            $applicationDate,
                            $lastRelease,
                        ]);
                        ?>
                        <tr data-search="<?= beneficiaries_escape($searchText) ?>">
                            <td data-label="Reference">
                                <span class="beneficiary-value" data-searchable><?= beneficiaries_escape($reference) ?></span>
                                <small class="beneficiary-meta" data-searchable>Applied <?= beneficiaries_escape($applicationDate) ?></small>
                            </td>
                            <td data-label="Beneficiary">
                                <strong class="beneficiary-value" data-searchable><?= beneficiaries_escape($name) ?></strong>
                                <small class="beneficiary-meta" data-searchable><?= beneficiaries_escape($contact ?: 'No contact information') ?></small>
                            </td>
                            <td data-label="Program">
                                <span class="beneficiary-program" data-searchable><?= beneficiaries_escape($row['aid_type']) ?></span>
                            </td>
                            <td data-label="Assistance">
                                <strong class="beneficiary-amount">₱<?= number_format((float)$row['total_received'], 2) ?></strong>
                                <small class="beneficiary-meta" data-searchable>Last release: <?= beneficiaries_escape($lastRelease) ?></small>
                            </td>
                            <td data-label="Details">
                                <div class="beneficiary-actions">
                                    <a class="open-record-btn" href="manage_applications.php?edit=<?= (int)$row['applicant_id'] ?>">
                                        <svg aria-hidden="true" viewBox="0 0 24 24">
                                            <path d="M7 3.75h7l4 4v12.5H7z"></path>
                                            <path d="M14 3.75v4h4M10 12h5M10 15.5h5"></path>
                                        </svg>
                                        <span>Application</span>
                                    </a>
                                <?php if (!empty($row['resident_id'])): ?>
                                    <a class="open-record-btn" href="resident_record.php?id=<?= (int)$row['resident_id'] ?>">
                                        <svg aria-hidden="true" viewBox="0 0 24 24">
                                            <path d="M4 12a8 8 0 1 0 2.35-5.65"></path>
                                            <path d="M4 5v4h4M12 7v5l3 2"></path>
                                        </svg>
                                        <span>Aid history</span>
                                    </a>
                                <?php else: ?>
                                    <span class="beneficiary-unlinked">Resident not linked</span>
                                <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?>
                        <tr>
                            <td colspan="5" class="empty-message">No approved beneficiaries yet.</td>
                        </tr>
                    <?php endif; ?>
                    <tr id="beneficiary-no-results" class="beneficiary-no-results" hidden>
                        <td colspan="5" class="empty-message">No beneficiaries match your search.</td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
<script src="beneficiaries.js?v=<?= (int)filemtime(__DIR__ . '/beneficiaries.js') ?>"></script>
</body>
</html>
