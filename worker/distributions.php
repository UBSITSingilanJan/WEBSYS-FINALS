<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';

function distribution_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$isSchedulesPage = basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'distribution_schedules.php';
$distributionPage = $isSchedulesPage ? 'distribution_schedules.php' : 'distributions.php';

if (!isset($_SESSION['distribution_csrf_token'])) {
    $_SESSION['distribution_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['distribution_csrf_token'];
$error = '';
$message = $_SESSION['distribution_flash'] ?? '';
unset($_SESSION['distribution_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Refresh the page and try again.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        $userId = (int)$_SESSION['user_id'];

        if ($action === 'schedule') {
            $applicantId = filter_var($_POST['applicant_id'] ?? null, FILTER_VALIDATE_INT);
            $date = trim((string)($_POST['scheduled_date'] ?? ''));
            $time = trim((string)($_POST['scheduled_time'] ?? ''));
            $location = trim((string)($_POST['location'] ?? ''));
            $notes = trim((string)($_POST['notes'] ?? ''));
            $validDate = DateTime::createFromFormat('!Y-m-d', $date);
            $dateErrors = DateTime::getLastErrors();
            $timeValue = $time === '' ? true : DateTime::createFromFormat('!H:i', $time);
            $timeErrors = DateTime::getLastErrors();
            $validTime = $time === ''
                || (
                    $timeValue !== false
                    && ($timeErrors === false || ($timeErrors['warning_count'] === 0 && $timeErrors['error_count'] === 0))
                    && $timeValue->format('H:i') === $time
                );
            $validDate = $validDate
                && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
                && $validDate->format('Y-m-d') === $date;

            if (!$applicantId || $applicantId < 1) {
                $error = 'Select an approved application to schedule.';
            } elseif (!$validDate || !$validTime || mb_strlen($location, 'UTF-8') > 180 || mb_strlen($notes, 'UTF-8') > 500) {
                $error = 'Check the date, time, location (maximum 180 characters), and notes (maximum 500 characters).';
            } else {
                $applicationCheck = $pdo->prepare(
                    "SELECT applicant_id FROM application WHERE applicant_id = :applicant_id AND status = 'Approved'"
                );
                $applicationCheck->execute([':applicant_id' => $applicantId]);
                if (!$applicationCheck->fetchColumn()) {
                    $error = 'Only approved applications can be scheduled.';
                } else {
                    try {
                        $pdo->beginTransaction();
                        $existingSchedule = $pdo->prepare(
                            'SELECT schedule_id FROM distribution_schedule WHERE applicant_id = :applicant_id FOR UPDATE'
                        );
                        $existingSchedule->execute([':applicant_id' => $applicantId]);
                        $isUpdate = (bool)$existingSchedule->fetchColumn();

                        $saveSchedule = $pdo->prepare(
                            "INSERT INTO distribution_schedule
                                (applicant_id, scheduled_date, scheduled_time, location, notes, created_by)
                             VALUES
                                (:applicant_id, :scheduled_date, :scheduled_time, :location, :notes, :created_by)
                             ON DUPLICATE KEY UPDATE
                                scheduled_date = VALUES(scheduled_date),
                                scheduled_time = VALUES(scheduled_time),
                                location = VALUES(location),
                                notes = VALUES(notes),
                                created_by = VALUES(created_by),
                                status = 'Scheduled'"
                        );
                        $saveSchedule->execute([
                            ':applicant_id' => $applicantId,
                            ':scheduled_date' => $date,
                            ':scheduled_time' => $time !== '' ? $time : null,
                            ':location' => $location !== '' ? $location : null,
                            ':notes' => $notes !== '' ? $notes : null,
                            ':created_by' => $userId,
                        ]);
                        $history = $pdo->prepare(
                            'INSERT INTO distribution_history (applicant_id, action, details, performed_by)
                             VALUES (:applicant_id, :action, :details, :performed_by)'
                        );
                        $history->execute([
                            ':applicant_id' => $applicantId,
                            ':action' => $isUpdate ? 'Schedule Updated' : 'Schedule Created',
                            ':details' => sprintf(
                                'Scheduled for %s%s%s%s',
                                $date,
                                $time !== '' ? ' at ' . $time : '',
                                $location !== '' ? ' at ' . $location : '',
                                $notes !== '' ? '. ' . $notes : ''
                            ),
                            ':performed_by' => $userId,
                        ]);
                        $pdo->commit();
                        $_SESSION['distribution_flash'] = $isUpdate
                            ? 'Distribution schedule updated and added to history.'
                            : 'Distribution scheduled and added to history.';
                        header('Location: ' . $distributionPage);
                        exit();
                    } catch (Throwable $exception) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        throw $exception;
                    }
                }
            }
        } elseif ($action === 'verify_release') {
            $releaseId = filter_var($_POST['release_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$releaseId || $releaseId < 1) {
                $error = 'Select a valid release to verify.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $verify = $pdo->prepare(
                        "UPDATE assistance_release
                         SET verification_status = 'Verified', verified_by = :user_id, verified_at = NOW()
                         WHERE release_id = :release_id AND verification_status <> 'Verified'"
                    );
                    $verify->execute([':user_id' => $userId, ':release_id' => $releaseId]);
                    if ($verify->rowCount() > 0) {
                        $releaseQuery = $pdo->prepare(
                            'SELECT applicant_id FROM assistance_release WHERE release_id = :release_id'
                        );
                        $releaseQuery->execute([':release_id' => $releaseId]);
                        $applicantId = (int)$releaseQuery->fetchColumn();
                        $history = $pdo->prepare(
                            "INSERT INTO distribution_history (applicant_id, release_id, action, details, performed_by)
                             VALUES (:applicant_id, :release_id, 'Release Verified', 'Release checked and verified by staff.', :performed_by)"
                        );
                        $history->execute([
                            ':applicant_id' => $applicantId,
                            ':release_id' => $releaseId,
                            ':performed_by' => $userId,
                        ]);
                        $pdo->commit();
                        $_SESSION['distribution_flash'] = 'Release verified and added to history.';
                        header('Location: ' . $distributionPage);
                        exit();
                    }
                    $pdo->commit();
                    $error = 'The release was already verified or could not be found.';
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $exception;
                }
            }
        } elseif ($action === 'acknowledge') {
            $releaseId = filter_var($_POST['release_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$releaseId || $releaseId < 1) {
                $error = 'Select a valid verified release.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $acknowledge = $pdo->prepare(
                        "UPDATE assistance_release
                         SET acknowledgment_no = CONCAT('ACK-', YEAR(CURDATE()), '-', LPAD(release_id, 6, '0')),
                             acknowledged_at = NOW()
                         WHERE release_id = :release_id
                           AND verification_status = 'Verified'
                           AND acknowledgment_no IS NULL"
                    );
                    $acknowledge->execute([':release_id' => $releaseId]);
                    if ($acknowledge->rowCount() > 0) {
                        $releaseQuery = $pdo->prepare(
                            'SELECT applicant_id FROM assistance_release WHERE release_id = :release_id'
                        );
                        $releaseQuery->execute([':release_id' => $releaseId]);
                        $applicantId = (int)$releaseQuery->fetchColumn();
                        $history = $pdo->prepare(
                            "INSERT INTO distribution_history (applicant_id, release_id, action, details, performed_by)
                             VALUES (:applicant_id, :release_id, 'Acknowledgment Recorded', 'Release acknowledgment recorded.', :performed_by)"
                        );
                        $history->execute([
                            ':applicant_id' => $applicantId,
                            ':release_id' => $releaseId,
                            ':performed_by' => $userId,
                        ]);
                        $completeSchedule = $pdo->prepare(
                            "UPDATE distribution_schedule
                             SET status = 'Completed'
                             WHERE applicant_id = :applicant_id"
                        );
                        $completeSchedule->execute([':applicant_id' => $applicantId]);
                        $pdo->commit();
                        $_SESSION['distribution_flash'] = 'Acknowledgment recorded and added to history.';
                        header('Location: ' . $distributionPage);
                        exit();
                    }
                    $pdo->commit();
                    $error = 'Verify the release first; an acknowledgment may already be recorded.';
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $exception;
                }
            }
        } else {
            $error = 'The requested distribution action is not available.';
        }
    }
}

$approved = $isSchedulesPage ? $pdo->query(
    "SELECT applicant_id, reference_no, firstname, lastname, aid_type
     FROM application
     WHERE status = 'Approved'
     ORDER BY lastname, firstname"
)->fetchAll(PDO::FETCH_ASSOC) : [];

$schedules = $isSchedulesPage ? $pdo->query(
    'SELECT s.*, a.reference_no, a.firstname, a.lastname, a.aid_type
     FROM distribution_schedule s
     INNER JOIN application a ON a.applicant_id = s.applicant_id
     ORDER BY s.scheduled_date DESC, s.scheduled_time'
)->fetchAll(PDO::FETCH_ASSOC) : [];

$releases = $isSchedulesPage ? $pdo->query(
    'SELECT r.*, a.reference_no, a.firstname, a.lastname, a.aid_type
     FROM assistance_release r
     INNER JOIN application a ON a.applicant_id = r.applicant_id
     ORDER BY r.release_date DESC, r.release_id DESC'
)->fetchAll(PDO::FETCH_ASSOC) : [];

$history = !$isSchedulesPage ? $pdo->query(
    'SELECT h.*, a.reference_no, a.firstname, a.lastname, u.firstname AS staff_firstname, u.lastname AS staff_lastname
     FROM distribution_history h
     LEFT JOIN application a ON a.applicant_id = h.applicant_id
     LEFT JOIN `user` u ON u.user_id = h.performed_by
     ORDER BY h.created_at DESC, h.history_id DESC
     LIMIT 200'
)->fetchAll(PDO::FETCH_ASSOC) : [];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $isSchedulesPage ? 'Schedules and Release Verification' : 'Assistance Distribution' ?></title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'distributions'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <h2><?= $isSchedulesPage ? 'Schedules and Release Verification' : 'Assistance Distribution' ?></h2>
            <div class="topbar-actions">
                <a class="btn-primary" href="<?= $isSchedulesPage ? 'distributions.php' : 'distribution_schedules.php' ?>">
                    <?= $isSchedulesPage ? 'Distribution History' : 'Schedules and Release Verification' ?>
                </a>
            </div>
        </div>
        <?php if ($message !== ''): ?><div class="alert-message" role="status"><?= distribution_escape($message) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="alert-message" role="alert"><?= distribution_escape($error) ?></div><?php endif; ?>

        <?php if ($isSchedulesPage): ?>
        <section class="panel">
            <h3>Schedule an Approved Distribution</h3>
            <p>Choose an approved application and enter when and where assistance will be distributed.</p>
            <form method="post" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= distribution_escape($csrfToken) ?>">
                <input type="hidden" name="action" value="schedule">
                <label class="form-field">
                    <span>Approved application</span>
                    <select name="applicant_id" required>
                        <option value="">Select applicant</option>
                        <?php foreach ($approved as $application): ?>
                            <option value="<?= (int)$application['applicant_id'] ?>">
                                <?= distribution_escape(($application['reference_no'] ?: '#' . $application['applicant_id']) . ' — ' . $application['firstname'] . ' ' . $application['lastname'] . ' (' . $application['aid_type'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field"><span>Date</span><input type="date" name="scheduled_date" required></label>
                <label class="form-field"><span>Time</span><input type="time" name="scheduled_time"></label>
                <label class="form-field"><span>Location</span><input type="text" name="location" maxlength="180"></label>
                <label class="form-field"><span>Notes</span><input type="text" name="notes" maxlength="500"></label>
                <button class="btn-primary" type="submit">Save Schedule</button>
            </form>
        </section>

        <section class="panel distribution-panel">
            <h3>Schedules and Release Verification</h3>
            <p>Manage the distribution schedule, verify completed assistance releases, and record acknowledgments here.</p>
            <div class="table-wrapper">
                <table class="applicant-table">
                    <thead>
                    <tr><th>Reference</th><th>Beneficiary</th><th>Program</th><th>Schedule</th><th>Location / Notes</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($schedules as $schedule): ?>
                        <tr>
                            <td><?= distribution_escape($schedule['reference_no'] ?: '#' . $schedule['applicant_id']) ?></td>
                            <td><?= distribution_escape($schedule['firstname'] . ' ' . $schedule['lastname']) ?></td>
                            <td><?= distribution_escape($schedule['aid_type']) ?></td>
                            <td>
                                <?= distribution_escape(date('M j, Y', strtotime($schedule['scheduled_date']))) ?>
                                <?= $schedule['scheduled_time'] ? distribution_escape(date('g:i A', strtotime($schedule['scheduled_time']))) : '' ?>
                            </td>
                            <td><?= distribution_escape(implode(' · ', array_filter([$schedule['location'], $schedule['notes']]))) ?: '—' ?></td>
                            <td><?= distribution_escape($schedule['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$schedules): ?><tr><td colspan="6">No distribution schedules yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="table-wrapper">
                <table class="applicant-table">
                    <thead>
                    <tr><th>Release</th><th>Beneficiary</th><th>Program</th><th>Amount</th><th>Release Date</th><th>Verification</th><th>Acknowledgment</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($releases as $release): ?>
                        <tr>
                            <td>#<?= (int)$release['release_id'] ?></td>
                            <td><?= distribution_escape($release['firstname'] . ' ' . $release['lastname']) ?></td>
                            <td><?= distribution_escape($release['aid_type']) ?></td>
                            <td>₱<?= number_format((float)$release['amount'], 2) ?></td>
                            <td><?= distribution_escape($release['release_date']) ?></td>
                            <td><?= distribution_escape($release['verification_status']) ?></td>
                            <td><?= distribution_escape($release['acknowledgment_no'] ?: 'Not recorded') ?></td>
                            <td>
                                <?php if ($release['verification_status'] !== 'Verified'): ?>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= distribution_escape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="verify_release">
                                        <input type="hidden" name="release_id" value="<?= (int)$release['release_id'] ?>">
                                        <button class="btn-primary" type="submit">Verify Release</button>
                                    </form>
                                <?php elseif (!$release['acknowledgment_no']): ?>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= distribution_escape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="acknowledge">
                                        <input type="hidden" name="release_id" value="<?= (int)$release['release_id'] ?>">
                                        <button class="btn-primary" type="submit">Record Acknowledgment</button>
                                    </form>
                                <?php else: ?>
                                    <span>Complete</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$releases): ?><tr><td colspan="8">No release records yet. Record releases from Manage Applications.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php else: ?>

        <section class="panel distribution-panel">
            <h3>Distribution History</h3>
            <p>Schedule changes, release entries, verification, and acknowledgments are recorded here.</p>
            <div class="table-wrapper">
                <table class="applicant-table">
                    <thead><tr><th>Date and Time</th><th>Reference</th><th>Beneficiary</th><th>Activity</th><th>Details</th><th>Recorded By</th></tr></thead>
                    <tbody>
                    <?php foreach ($history as $entry): ?>
                        <tr>
                            <td><?= distribution_escape(date('M j, Y g:i A', strtotime($entry['created_at']))) ?></td>
                            <td><?= distribution_escape($entry['reference_no'] ?: '#' . $entry['applicant_id']) ?></td>
                            <td><?= distribution_escape(trim(($entry['firstname'] ?? '') . ' ' . ($entry['lastname'] ?? ''))) ?: 'Resident record unavailable' ?></td>
                            <td><?= distribution_escape($entry['action']) ?></td>
                            <td><?= nl2br(distribution_escape($entry['details'] ?: '—')) ?></td>
                            <td><?= distribution_escape(trim(($entry['staff_firstname'] ?? '') . ' ' . ($entry['staff_lastname'] ?? ''))) ?: 'System / legacy record' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$history): ?><tr><td colspan="6">No distribution activity has been recorded.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
