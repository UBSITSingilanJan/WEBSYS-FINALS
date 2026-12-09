<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../classes/barangay_complaint.php';
require_once __DIR__ . '/../classes/notification.php';

function kp_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$userId = (int)$_SESSION['user_id'];
$profileQuery = $pdo->prepare(
    'SELECT resident_id, firstname, middlename, lastname, suffix, address, barangay
     FROM resident_information WHERE user_id = :user_id LIMIT 1'
);
$profileQuery->execute([':user_id' => $userId]);
$profile = $profileQuery->fetch(PDO::FETCH_ASSOC) ?: null;
$residentId = $profile ? (int)$profile['resident_id'] : 0;

if (!isset($_SESSION['kp_complaint_csrf'])) {
    $_SESSION['kp_complaint_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['kp_complaint_csrf'];
$error = '';
$success = $_SESSION['kp_complaint_flash'] ?? '';
unset($_SESSION['kp_complaint_flash']);

$view = ($_GET['view'] ?? '') === 'new' || $_SERVER['REQUEST_METHOD'] === 'POST' ? 'new' : 'list';
$defaultComplainant = $profile ? BarangayComplaint::residentName($profile) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $complainants = BarangayComplaint::lines($_POST['complainants'] ?? '');
    $respondents = BarangayComplaint::lines($_POST['respondents'] ?? '');
    $respondentAddress = trim((string)($_POST['respondent_address'] ?? ''));
    $complaintFor = trim((string)($_POST['complaint_for'] ?? ''));
    $body = trim((string)($_POST['complaint_body'] ?? ''));
    $reliefs = trim((string)($_POST['reliefs'] ?? ''));
    $idType = (string)($_POST['id_type'] ?? '');
    $upload = $_FILES['id_file'] ?? null;
    $storedName = null;
    $mime = null;
    $originalName = null;

    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Refresh the page and submit the complaint again.';
    } elseif (!$residentId) {
        $error = 'A resident profile is required before you can file a complaint online.';
    } elseif (!$complainants || count($complainants) > 10) {
        $error = 'List at least one complainant (one name per line, up to 10).';
    } elseif (!$respondents || count($respondents) > 10) {
        $error = 'List at least one respondent (one name per line, up to 10).';
    } elseif ($complaintFor === '' || mb_strlen($complaintFor, 'UTF-8') > 255) {
        $error = 'Enter what the complaint is for (up to 255 characters).';
    } elseif (mb_strlen($respondentAddress, 'UTF-8') > 255) {
        $error = 'The respondent\'s address must be no longer than 255 characters.';
    } elseif ($body === '' || mb_strlen($body, 'UTF-8') > 5000) {
        $error = 'Describe how your rights and interests were violated (up to 5,000 characters).';
    } elseif ($reliefs === '' || mb_strlen($reliefs, 'UTF-8') > 3000) {
        $error = 'State the relief(s) you are asking for (up to 3,000 characters).';
    } elseif (!in_array($idType, BarangayComplaint::ID_TYPES, true)) {
        $error = 'Choose the type of ID or proof of residency you are uploading.';
    } elseif (empty($_POST['certify'])) {
        $error = 'Please confirm that you currently live in the barangay and that the statements are true.';
    } elseif (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $error = 'Upload a valid ID or proof of residency so the barangay can verify that you live here.';
    } elseif ((int)$upload['error'] !== UPLOAD_ERR_OK) {
        $error = in_array((int)$upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'The ID file is too large. Upload a file no larger than 10 MB.'
            : 'The ID file could not be uploaded. Please try again.';
    } else {
        $tmp = (string)$upload['tmp_name'];
        $size = is_uploaded_file($tmp) ? filesize($tmp) : false;
        $mime = ($size !== false && $size > 0 && $size <= BarangayComplaint::MAX_ID_FILE_SIZE)
            ? (new finfo(FILEINFO_MIME_TYPE))->file($tmp)
            : false;
        if ($size === false || $size <= 0 || $size > BarangayComplaint::MAX_ID_FILE_SIZE) {
            $error = 'Upload an ID or proof of residency no larger than 10 MB.';
        } elseif (!is_string($mime) || !isset(BarangayComplaint::ID_FILE_TYPES[$mime])) {
            $error = 'The ID must be a JPEG, PNG or WebP photo, or a PDF file.';
        } else {
            $originalName = basename(str_replace('\\', '/', (string)($upload['name'] ?? '')));
            $originalName = substr(trim((string)preg_replace('/[\x00-\x1F\x7F]/', '', $originalName)), 0, 255);
            if ($originalName === '') {
                $originalName = 'proof-of-residency.' . BarangayComplaint::ID_FILE_TYPES[$mime];
            }
            $storedName = bin2hex(random_bytes(24)) . '.' . BarangayComplaint::ID_FILE_TYPES[$mime];
        }
    }

    if ($error === '') {
        $directory = __DIR__ . '/../uploads/complaint_ids';
        $storedPath = $directory . '/' . $storedName;
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            $error = 'The ID could not be saved because the upload folder is unavailable.';
        } elseif (!move_uploaded_file((string)$upload['tmp_name'], $storedPath)) {
            $error = 'The ID could not be saved. Please try uploading it again.';
        } else {
            try {
                $reference = BarangayComplaint::nextReference($pdo);
                $insert = $pdo->prepare(
                    'INSERT INTO barangay_complaint
                        (reference_no, resident_id, complainants, respondents, respondent_address, complaint_for,
                         complaint_body, reliefs, id_type, id_file_path, id_file_mime, id_file_original_name)
                     VALUES
                        (:reference_no, :resident_id, :complainants, :respondents, :respondent_address, :complaint_for,
                         :complaint_body, :reliefs, :id_type, :id_file_path, :id_file_mime, :id_file_original_name)'
                );
                $insert->execute([
                    ':reference_no' => $reference,
                    ':resident_id' => $residentId,
                    ':complainants' => implode("\n", $complainants),
                    ':respondents' => implode("\n", $respondents),
                    ':respondent_address' => $respondentAddress !== '' ? $respondentAddress : null,
                    ':complaint_for' => $complaintFor,
                    ':complaint_body' => $body,
                    ':reliefs' => $reliefs,
                    ':id_type' => $idType,
                    ':id_file_path' => $storedName,
                    ':id_file_mime' => $mime,
                    ':id_file_original_name' => $originalName,
                ]);
                Notification::toRole($pdo, 'worker', 'New KP complaint ' . $reference, 'Complaint for ' . $complaintFor . '. Verify the uploaded ID and residency.', 'worker/kp_complaints.php', 'Complaint');
                $_SESSION['kp_complaint_flash'] = 'Complaint ' . $reference . ' was submitted. A barangay worker will verify your residency before it is filed.';
                header('Location: kp_complaints.php');
                exit();
            } catch (PDOException $exception) {
                if (is_file($storedPath)) {
                    @unlink($storedPath);
                }
                error_log('KP complaint submission failed: ' . $exception->getMessage());
                $error = 'Your complaint could not be saved. Please try again later.';
            }
        }
    }
}

$complaints = [];
if ($residentId) {
    $list = $pdo->prepare(
        'SELECT complaint_id, reference_no, case_no, respondents, complaint_for, status, residency_status,
                verification_remarks, case_remarks, created_at, received_at
         FROM barangay_complaint
         WHERE resident_id = :resident_id
         ORDER BY created_at DESC, complaint_id DESC'
    );
    $list->execute([':resident_id' => $residentId]);
    $complaints = $list->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Barangay Complaints</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'kp_complaints'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <h2>Barangay Complaints</h2>
                <p class="page-subtitle">File a complaint with the Office of the Lupong Tagapamayapa (KP Form No. 7).</p>
            </div>
            <?php if ($view === 'list' && $residentId): ?>
                <div class="topbar-actions"><a class="ui-btn" href="kp_complaints.php?view=new">File a Complaint</a></div>
            <?php endif; ?>
        </div>

        <?php if ($success !== ''): ?><div class="ui-alert ui-alert-success" role="status"><?= kp_e($success) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="ui-alert ui-alert-error" role="alert"><?= kp_e($error) ?></div><?php endif; ?>

        <?php if (!$residentId): ?>
            <section class="panel">
                <h3>Online filing unavailable</h3>
                <p>Your account is not linked to a resident profile. Please visit the barangay hall to file a complaint.</p>
            </section>
        <?php else: ?>
        <nav class="page-tabs" aria-label="Complaint sections">
            <a href="kp_complaints.php" class="<?= $view === 'list' ? 'is-active' : '' ?>"><i data-icon="list"></i>My Complaints <span class="tab-count"><?= count($complaints) ?></span></a>
            <a href="kp_complaints.php?view=new" class="<?= $view === 'new' ? 'is-active' : '' ?>"><i data-icon="plus"></i>File a Complaint</a>
        </nav>

        <?php if ($view === 'new'): ?>
            <div class="ui-alert ui-alert-warning">
                <i data-icon="info"></i>
                <span>Only residents who <strong>currently live in Barangay Honeymoon-Holyghost</strong> can file here. Upload a valid ID or proof of residency; a barangay worker will verify it before your complaint is received and given a case number.</span>
            </div>
            <form method="post" enctype="multipart/form-data" class="kp-form">
                <input type="hidden" name="csrf_token" value="<?= kp_e($csrfToken) ?>">
                <input type="hidden" name="MAX_FILE_SIZE" value="<?= BarangayComplaint::MAX_ID_FILE_SIZE ?>">

                <fieldset class="form-stack">
                    <legend>1. Parties</legend>
                    <div class="kp-grid">
                        <label>Complainant/s <span class="form-hint">One name per line. You are listed first.</span>
                            <textarea name="complainants" rows="3" required><?= kp_e($_POST['complainants'] ?? $defaultComplainant) ?></textarea>
                        </label>
                        <label>Respondent/s <span class="form-hint">Full name of each person complained against, one per line.</span>
                            <textarea name="respondents" rows="3" required><?= kp_e($_POST['respondents'] ?? '') ?></textarea>
                        </label>
                        <label class="full">Respondent's address <span class="form-hint">(optional, helps the barangay send the summons)</span>
                            <input type="text" name="respondent_address" maxlength="255" value="<?= kp_e($_POST['respondent_address'] ?? '') ?>">
                        </label>
                        <label class="full">For <span class="form-hint">Nature of the complaint, e.g. "Unpaid debt", "Damage to property", "Slander"</span>
                            <input type="text" name="complaint_for" maxlength="255" required value="<?= kp_e($_POST['complaint_for'] ?? '') ?>">
                        </label>
                    </div>
                </fieldset>

                <fieldset class="form-stack">
                    <legend>2. Complaint</legend>
                    <p class="kp-lead">I/WE hereby complain against the above named respondent/s for violating my/our rights and interests in the following manner:</p>
                    <label><span class="sr-only">Statement of the complaint</span>
                        <textarea name="complaint_body" rows="6" maxlength="5000" required placeholder="Describe what happened, when and where."><?= kp_e($_POST['complaint_body'] ?? '') ?></textarea>
                    </label>
                    <p class="kp-lead">THEREFORE, I/WE pray that the following relief/s be granted to me/us in accordance with law and/or equity:</p>
                    <label><span class="sr-only">Relief/s requested</span>
                        <textarea name="reliefs" rows="4" maxlength="3000" required placeholder="What do you want the barangay to help you obtain? e.g. payment, apology, repair."><?= kp_e($_POST['reliefs'] ?? '') ?></textarea>
                    </label>
                </fieldset>

                <fieldset class="form-stack">
                    <legend>3. Proof of Residency</legend>
                    <div class="kp-grid">
                        <label>Type of ID / document
                            <select name="id_type" required>
                                <option value="">Select one</option>
                                <?php foreach (BarangayComplaint::ID_TYPES as $type): ?>
                                    <option value="<?= kp_e($type) ?>" <?= ($_POST['id_type'] ?? '') === $type ? 'selected' : '' ?>><?= kp_e($type) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="kp-upload">Upload ID or proof of residency
                            <input type="file" name="id_file" accept="image/jpeg,image/png,image/webp,application/pdf" required>
                            <span class="form-hint">JPEG, PNG, WebP or PDF, up to 10 MB. Make sure your name and address are readable.</span>
                        </label>
                        <label class="kp-certify full">
                            <input type="checkbox" name="certify" value="1" required <?= !empty($_POST['certify']) ? 'checked' : '' ?>>
                            <span>I certify that I currently reside in Barangay Honeymoon-Holyghost, <?= kp_e(BarangayComplaint::CITY) ?> City, and that the statements in this complaint are true.</span>
                        </label>
                    </div>
                </fieldset>

                <div class="kp-form-actions">
                    <a class="ui-btn ui-btn-outline" href="kp_complaints.php">Cancel</a>
                    <button type="submit" class="ui-btn">Submit Complaint</button>
                </div>
            </form>
        <?php else: ?>
            <?php if (!$complaints): ?>
                <section class="panel">
                    <div class="complaint-empty-state">
                        <span class="complaint-empty-mark" aria-hidden="true">i</span>
                        <h4>No complaints filed</h4>
                        <p>When you file a complaint, you can follow its verification and case status here.</p>
                        <a class="ui-btn" href="kp_complaints.php?view=new">File a Complaint</a>
                    </div>
                </section>
            <?php else: ?>
                <div class="card-list">
                    <?php foreach ($complaints as $complaint): ?>
                        <?php
                        $status = (string)$complaint['status'];
                        $isRejected = $status === 'Rejected';
                        $isFiled = !in_array($status, ['Pending', 'Rejected'], true);
                        $isClosed = in_array($status, BarangayComplaint::CLOSING_STATUSES, true);
                        ?>
                        <article class="case-card tone-<?= kp_e(BarangayComplaint::statusClass($status)) ?>">
                            <header>
                                <div>
                                    <h4>For: <?= kp_e($complaint['complaint_for']) ?></h4>
                                    <span class="cell-sub">
                                        <?= kp_e($complaint['reference_no']) ?>
                                        <?php if ($complaint['case_no']): ?> · Barangay Case No. <strong><?= kp_e($complaint['case_no']) ?></strong><?php endif; ?>
                                    </span>
                                </div>
                                <span class="status-badge status-<?= kp_e(BarangayComplaint::statusClass($status)) ?>"><?= kp_e(BarangayComplaint::STATUS_LABELS[$status] ?? $status) ?></span>
                            </header>
                            <p><strong>Against:</strong> <?= kp_e(implode(', ', BarangayComplaint::lines($complaint['respondents']))) ?></p>
                            <ol class="steps" aria-label="Progress">
                                <li class="done">Submitted</li>
                                <li class="<?= $isRejected ? 'failed' : ($complaint['residency_status'] === 'Verified' ? 'done' : 'current') ?>">
                                    <?= $isRejected ? 'Residency not verified' : ($complaint['residency_status'] === 'Verified' ? 'Residency verified' : 'Verifying residency') ?>
                                </li>
                                <li class="<?= $isFiled ? 'done' : '' ?>">Received &amp; filed</li>
                                <li class="<?= $isClosed ? 'done' : ($isFiled ? 'current' : '') ?>"><?= $isClosed ? kp_e($status) : 'Mediation / hearing' ?></li>
                            </ol>
                            <?php if ($isRejected && $complaint['verification_remarks']): ?>
                                <p class="resident-complaint-status-note" style="background: var(--danger-bg); color: var(--danger)"><strong>Reason:</strong> <?= kp_e($complaint['verification_remarks']) ?></p>
                            <?php endif; ?>
                            <?php if ($complaint['case_remarks']): ?>
                                <p class="kp-quote"><?= kp_e($complaint['case_remarks']) ?></p>
                            <?php endif; ?>
                            <footer>
                                <span>Submitted <?= kp_e(date('M j, Y g:i A', strtotime($complaint['created_at']))) ?><?php if ($complaint['received_at']): ?> · Filed <?= kp_e(date('M j, Y', strtotime($complaint['received_at']))) ?><?php endif; ?></span>
                                <span class="table-actions">
                                    <a class="ui-btn ui-btn-sm ui-btn-outline" href="../complaint_id_file.php?id=<?= (int)$complaint['complaint_id'] ?>" target="_blank" rel="noopener">View my ID</a>
                                    <a class="ui-btn ui-btn-sm" href="../kp_form7.php?id=<?= (int)$complaint['complaint_id'] ?>" target="_blank" rel="noopener">Print KP Form 7</a>
                                </span>
                            </footer>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
