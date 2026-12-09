<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../classes/complaint_report.php';
require_once __DIR__ . '/../classes/notification.php';

function complaint_resident_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$userId = (int)$_SESSION['user_id'];
$profileQuery = $pdo->prepare(
    'SELECT resident_id
     FROM resident_information
     WHERE user_id = :user_id
     LIMIT 1'
);
$profileQuery->execute([':user_id' => $userId]);
$residentId = $profileQuery->fetchColumn();

if (!isset($_SESSION['complaint_csrf_token'])) {
    $_SESSION['complaint_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['complaint_csrf_token'];
$error = '';
$success = $_SESSION['complaint_flash'] ?? '';
unset($_SESSION['complaint_flash']);
$requestedTab = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['active_tab'] ?? 'submit')
    : ($_GET['tab'] ?? 'submit');
$activeTab = is_string($requestedTab) && in_array($requestedTab, ['submit', 'history'], true)
    ? $requestedTab
    : 'submit';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Refresh the page and submit your complaint again.';
    } elseif (!$residentId) {
        $error = 'A resident profile is required before you can submit a complaint online.';
    } else {
        $category = (string)($_POST['category'] ?? '');
        $description = trim((string)($_POST['description'] ?? ''));
        $location = trim((string)($_POST['location'] ?? ''));
        $mediaPath = null;
        $mediaMime = null;
        $mediaName = null;
        $upload = $_FILES['evidence'] ?? null;

        if (!in_array($category, ComplaintReport::CATEGORIES, true)) {
            $error = 'Choose a valid complaint category.';
        } elseif ($description === '' || mb_strlen($description, 'UTF-8') > 5000) {
            $error = 'Describe what happened in 1 to 5,000 characters.';
        } elseif (mb_strlen($location, 'UTF-8') > 255) {
            $error = 'The location must be no longer than 255 characters.';
        } elseif (is_array($upload) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadError = (int)$upload['error'];
            if ($uploadError !== UPLOAD_ERR_OK) {
                $error = $uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE
                    ? 'The evidence file is too large. Upload a video or image no larger than 35 MB.'
                    : 'The evidence file could not be uploaded. Please try again.';
            } else {
                $temporaryPath = (string)($upload['tmp_name'] ?? '');
                $fileSize = is_uploaded_file($temporaryPath) ? filesize($temporaryPath) : false;
                $mimeType = $fileSize !== false && $fileSize > 0 && $fileSize <= ComplaintReport::MAX_MEDIA_SIZE
                    ? (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath)
                    : false;

                if ($fileSize === false || $fileSize <= 0 || $fileSize > ComplaintReport::MAX_MEDIA_SIZE) {
                    $error = 'Choose a valid image or video no larger than 35 MB.';
                } elseif (!is_string($mimeType) || !isset(ComplaintReport::MEDIA_TYPES[$mimeType])) {
                    $error = 'Evidence must be a JPEG, PNG, GIF, or WebP image, or an MP4, WebM, MOV, or AVI video.';
                } else {
                    $mediaName = basename(str_replace('\\', '/', (string)($upload['name'] ?? '')));
                    $mediaName = substr(trim((string)preg_replace('/[\x00-\x1F\x7F]/', '', $mediaName)), 0, 255);
                    if ($mediaName === '') {
                        $mediaName = 'evidence.' . ComplaintReport::MEDIA_TYPES[$mimeType];
                    }
                    $mediaMime = $mimeType;
                    $mediaPath = bin2hex(random_bytes(24)) . '.' . ComplaintReport::MEDIA_TYPES[$mimeType];
                }
            }
        } elseif ($upload !== null) {
            $error = 'The evidence upload was invalid. Please try selecting the file again.';
        }

        if ($error === '') {
            $storedPath = null;
            if ($mediaPath !== null) {
                $uploadDirectory = __DIR__ . '/../uploads/complaints';
                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0750, true) && !is_dir($uploadDirectory)) {
                    $error = 'The evidence could not be saved because the upload folder is unavailable.';
                } elseif (!move_uploaded_file((string)$upload['tmp_name'], $uploadDirectory . '/' . $mediaPath)) {
                    $error = 'The evidence could not be saved. Please try uploading it again.';
                } else {
                    $storedPath = $uploadDirectory . '/' . $mediaPath;
                }
            }

            if ($error === '') {
                try {
                    $insert = $pdo->prepare(
                        'INSERT INTO complaint_report
                            (resident_id, category, title, description, location, media_path, media_mime, media_original_name)
                         VALUES
                            (:resident_id, :category, :title, :description, :location, :media_path, :media_mime, :media_original_name)'
                    );
                    $insert->execute([
                        ':resident_id' => (int)$residentId,
                        ':category' => $category,
                        ':title' => $category,
                        ':description' => $description,
                        ':location' => $location !== '' ? $location : null,
                        ':media_path' => $mediaPath,
                        ':media_mime' => $mediaMime,
                        ':media_original_name' => $mediaName,
                    ]);
                    Notification::toRole($pdo, 'worker', 'New community report: ' . $category, mb_strimwidth($description, 0, 140, '…', 'UTF-8'), 'worker/reports.php', 'Report');
                    $_SESSION['complaint_flash'] = 'Your complaint has been submitted to the barangay for review.';
                    header('Location: report_complaint.php?tab=history');
                    exit();
                } catch (PDOException $exception) {
                    if ($storedPath !== null && is_file($storedPath) && !unlink($storedPath)) {
                        error_log('Unable to remove evidence after complaint submission failed: ' . $storedPath);
                    }
                    error_log('Complaint submission failed: ' . $exception->getMessage());
                    $error = 'Your complaint could not be saved. Please try again later.';
                }
            }
        }
    }
}

$complaints = [];
if ($residentId) {
    $complaintQuery = $pdo->prepare(
        'SELECT complaint_id, category, description, location, media_path,
                media_mime, media_original_name, status, worker_remarks, created_at, reviewed_at
         FROM complaint_report
         WHERE resident_id = :resident_id
         ORDER BY created_at DESC, complaint_id DESC'
    );
    $complaintQuery->execute([':resident_id' => (int)$residentId]);
    $complaints = $complaintQuery->fetchAll(PDO::FETCH_ASSOC);
}
$complaintStatusCounts = ['All' => count($complaints), 'Pending' => 0, 'Valid' => 0, 'Invalid' => 0];
foreach ($complaints as $complaint) {
    if (isset($complaintStatusCounts[$complaint['status']])) {
        $complaintStatusCounts[$complaint['status']]++;
    }
}
$complaintStatusDescriptions = [
    'Pending' => 'Your report is waiting for review by a barangay worker.',
    'Valid' => 'A barangay worker reviewed this report and marked it valid.',
    'Invalid' => 'A barangay worker reviewed this report and marked it invalid.',
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Report an Issue</title>
    <link rel="stylesheet" href="../theme.css">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'complaints'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
        <div>
            <h2>Report an Issue</h2>
            <p class="page-subtitle">Tell the barangay about noise, garbage, damaged roads or other community problems.</p>
        </div>
    </div>
        <?php if ($success !== ''): ?>
            <div class="ui-alert ui-alert-success" role="status"><?= complaint_resident_escape($success) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="ui-alert ui-alert-error" role="alert"><?= complaint_resident_escape($error) ?></div>
        <?php endif; ?>

        <?php if (!$residentId): ?>
            <section class="panel">
                <h3>Online reporting unavailable</h3>
                <p>Your account is not linked to a resident profile. Please contact the barangay office to submit a complaint.</p>
            </section>
        <?php else: ?>
            <div class="complaint-dashboard-tabs resident-complaint-tabs" role="tablist" aria-label="Complaint reporting sections">
                <button
                    type="button"
                    id="resident-complaint-tab-submit"
                    class="complaint-dashboard-tab<?= $activeTab === 'submit' ? ' is-active' : '' ?>"
                    role="tab"
                    aria-controls="resident-complaint-panel-submit"
                    aria-selected="<?= $activeTab === 'submit' ? 'true' : 'false' ?>"
                    tabindex="<?= $activeTab === 'submit' ? '0' : '-1' ?>"
                    data-resident-complaint-tab="submit"
                >Report an Issue</button>
                <button
                    type="button"
                    id="resident-complaint-tab-history"
                    class="complaint-dashboard-tab<?= $activeTab === 'history' ? ' is-active' : '' ?>"
                    role="tab"
                    aria-controls="resident-complaint-panel-history"
                    aria-selected="<?= $activeTab === 'history' ? 'true' : 'false' ?>"
                    tabindex="<?= $activeTab === 'history' ? '0' : '-1' ?>"
                    data-resident-complaint-tab="history"
                >My Reports <span class="complaint-tab-count"><?= number_format(count($complaints)) ?></span></button>
            </div>
            <div class="complaint-dashboard-panels">
            <section
                id="resident-complaint-panel-submit"
                class="complaint-tab-panel"
                role="tabpanel"
                aria-labelledby="resident-complaint-tab-submit"
                tabindex="0"
                <?= $activeTab !== 'submit' ? 'hidden' : '' ?>
            >
            <section class="panel">
                <div class="resident-complaints-heading">
                    <div>
                        <span class="complaint-section-kicker">NEW REPORT</span>
                        <h3>Report an Issue</h3>
                        <p>Report a community issue the barangay can help address (noise, garbage, roads, stray animals). To file a formal complaint against a person, use <a href="kp_complaints.php?view=new">File a Complaint</a>. You may attach an image or video as evidence (up to 35 MB). For an immediate emergency, contact emergency services directly.</p>
                    </div>
                </div>
                <form method="post" enctype="multipart/form-data" class="complaint-form">
                    <input type="hidden" name="csrf_token" value="<?= complaint_resident_escape($csrfToken) ?>">
                    <input type="hidden" name="active_tab" value="submit">
                    <div class="complaint-form-grid">
                        <label class="form-field">
                            <span>Complaint category</span>
                            <select name="category" required>
                                <option value="">Select a category</option>
                                <?php foreach (ComplaintReport::CATEGORIES as $category): ?>
                                    <option value="<?= complaint_resident_escape($category) ?>" <?= ($_POST['category'] ?? '') === $category ? 'selected' : '' ?>><?= complaint_resident_escape($category) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="form-field">
                            <span>Location of the incident (optional)</span>
                            <input type="text" name="location" maxlength="255" value="<?= complaint_resident_escape($_POST['location'] ?? '') ?>">
                        </label>
                        <label class="form-field">
                            <span>Details</span>
                            <textarea name="description" rows="5" maxlength="5000" required><?= complaint_resident_escape($_POST['description'] ?? '') ?></textarea>
                        </label>
                        <label class="form-field">
                            <span>Photo or video evidence (optional, max 35 MB)</span>
                            <input type="hidden" name="MAX_FILE_SIZE" value="<?= ComplaintReport::MAX_MEDIA_SIZE ?>">
                            <input type="file" name="evidence" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime,video/x-msvideo">
                            <small>Videos are preferred when they help show what happened. Accepted: MP4, WebM, MOV, AVI, JPEG, PNG, WebP, GIF.</small>
                        </label>
                    </div>
                    <div class="form-actions">
                        <a class="ui-btn ui-btn-outline" href="index.php">Cancel</a>
                        <button class="ui-btn" type="submit">Submit Report</button>
                    </div>
                </form>
            </section>
            </section>

            <section
                id="resident-complaint-panel-history"
                class="complaint-tab-panel"
                role="tabpanel"
                aria-labelledby="resident-complaint-tab-history"
                tabindex="0"
                <?= $activeTab !== 'history' ? 'hidden' : '' ?>
            >
            <section class="panel">
                <div class="resident-complaints-heading">
                    <div>
                        <span class="complaint-section-kicker">REPORT HISTORY</span>
                        <h3>My complaints</h3>
                        <p>Check each report's review status and any response from the barangay.</p>
                    </div>
                    <span class="complaint-total-pill"><?= number_format(count($complaints)) ?> <?= count($complaints) === 1 ? 'report' : 'reports' ?></span>
                </div>
                <?php if (!$complaints): ?>
                    <div class="complaint-empty-state">
                        <span class="complaint-empty-mark" aria-hidden="true">+</span>
                        <h4>No complaints submitted</h4>
                        <p>Your submitted complaints and their review updates will appear here.</p>
                    </div>
                <?php else: ?>
                    <div class="resident-complaint-filters" role="group" aria-label="Filter your complaints by review status">
                        <?php foreach ([
                            ['All', 'All reports'],
                            ['Pending', 'Pending'],
                            ['Valid', 'Valid'],
                            ['Invalid', 'Invalid'],
                        ] as [$filter, $label]): ?>
                            <button
                                type="button"
                                class="resident-complaint-filter"
                                data-resident-complaint-filter="<?= complaint_resident_escape($filter) ?>"
                                aria-pressed="<?= $filter === 'All' ? 'true' : 'false' ?>"
                            >
                                <?= complaint_resident_escape($label) ?>
                                <span><?= number_format($complaintStatusCounts[$filter]) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="resident-complaint-list">
                        <?php foreach ($complaints as $complaint): ?>
                            <?php
                            $status = (string)$complaint['status'];
                            $createdAt = strtotime($complaint['created_at']);
                            $reviewedAt = $complaint['reviewed_at'] ? strtotime($complaint['reviewed_at']) : false;
                            ?>
                            <article
                                class="resident-complaint-item complaint-report-<?= complaint_resident_escape(strtolower($status)) ?>"
                                data-resident-complaint-status="<?= complaint_resident_escape($status) ?>"
                            >
                                <div class="complaint-item-heading">
                                    <div class="resident-complaint-heading-content">
                                        <div class="complaint-report-tags">
                                            <span class="benefit-badge"><?= complaint_resident_escape($complaint['category']) ?></span>
                                            <span class="complaint-reference">Report #<?= (int)$complaint['complaint_id'] ?></span>
                                        </div>
                                    </div>
                                    <span class="status-badge status-<?= complaint_resident_escape(strtolower($complaint['status'])) ?>"><?= complaint_resident_escape($complaint['status']) ?></span>
                                </div>
                                <div class="resident-complaint-content">
                                    <p class="resident-complaint-status-note"><?= complaint_resident_escape($complaintStatusDescriptions[$status] ?? 'The status of your report has been updated.') ?></p>
                                    <div class="resident-complaint-details">
                                        <strong>What happened</strong>
                                        <p><?= nl2br(complaint_resident_escape($complaint['description'])) ?></p>
                                    </div>
                                    <?php if ($complaint['location']): ?>
                                        <p class="resident-complaint-location"><strong>Location</strong><?= complaint_resident_escape($complaint['location']) ?></p>
                                    <?php endif; ?>
                                    <?php if ($complaint['media_path']): ?>
                                        <a class="resident-complaint-evidence" href="../complaint_media.php?complaint_id=<?= (int)$complaint['complaint_id'] ?>" target="_blank" rel="noopener">
                                            <span aria-hidden="true"><?= strpos((string)$complaint['media_mime'], 'video/') === 0 ? '▶' : '▧' ?></span>
                                            View attached <?= strpos((string)$complaint['media_mime'], 'video/') === 0 ? 'video' : 'image' ?>:
                                            <?= complaint_resident_escape($complaint['media_original_name']) ?>
                                        </a>
                                    <?php endif; ?>
                                    <div class="resident-complaint-timestamps">
                                        <span><strong>Submitted</strong><time datetime="<?= complaint_resident_escape(date(DATE_ATOM, $createdAt)) ?>"><?= complaint_resident_escape(date('M j, Y g:i A', $createdAt)) ?></time></span>
                                        <?php if ($reviewedAt !== false): ?>
                                            <span><strong>Reviewed</strong><time datetime="<?= complaint_resident_escape(date(DATE_ATOM, $reviewedAt)) ?>"><?= complaint_resident_escape(date('M j, Y g:i A', $reviewedAt)) ?></time></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($complaint['worker_remarks']): ?>
                                        <div class="resident-complaint-response">
                                            <strong>Barangay response</strong>
                                            <p><?= nl2br(complaint_resident_escape($complaint['worker_remarks'])) ?></p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <div class="resident-complaint-filter-empty complaint-empty-state" hidden>
                        <span class="complaint-empty-mark" aria-hidden="true">i</span>
                        <h4>No reports in this status</h4>
                        <p>Select another status above to view your complaints.</p>
                    </div>
                <?php endif; ?>
            </section>
            </section>
            </div>
        <?php endif; ?>
    </main>
</div>
<script>
const residentComplaintFilters = Array.from(document.querySelectorAll('[data-resident-complaint-filter]'));
const residentComplaintCards = Array.from(document.querySelectorAll('[data-resident-complaint-status]'));
const residentComplaintEmpty = document.querySelector('.resident-complaint-filter-empty');

function filterResidentComplaints(status) {
    let visibleCount = 0;
    residentComplaintCards.forEach((card) => {
        const visible = status === 'All' || card.dataset.residentComplaintStatus === status;
        card.hidden = !visible;
        if (visible) {
            visibleCount += 1;
        }
    });

    residentComplaintFilters.forEach((filter) => {
        filter.setAttribute('aria-pressed', filter.dataset.residentComplaintFilter === status ? 'true' : 'false');
    });

    if (residentComplaintEmpty) {
        residentComplaintEmpty.hidden = visibleCount > 0;
    }
}

residentComplaintFilters.forEach((filter) => {
    filter.addEventListener('click', () => filterResidentComplaints(filter.dataset.residentComplaintFilter));
});

const residentComplaintTabs = Array.from(document.querySelectorAll('[data-resident-complaint-tab]'));

function activateResidentComplaintTab(tab, moveFocus) {
    residentComplaintTabs.forEach((currentTab) => {
        const selected = currentTab === tab;
        currentTab.setAttribute('aria-selected', selected ? 'true' : 'false');
        currentTab.tabIndex = selected ? 0 : -1;
        currentTab.classList.toggle('is-active', selected);
        document.getElementById(currentTab.getAttribute('aria-controls')).hidden = !selected;
    });

    const currentUrl = new URL(window.location.href);
    currentUrl.searchParams.set('tab', tab.dataset.residentComplaintTab);
    window.history.replaceState(null, '', currentUrl);

    if (moveFocus) {
        tab.focus();
    }
}

residentComplaintTabs.forEach((tab, index) => {
    tab.addEventListener('click', () => activateResidentComplaintTab(tab, false));
    tab.addEventListener('keydown', (event) => {
        let nextIndex = index;
        if (event.key === 'ArrowRight') {
            nextIndex = (index + 1) % residentComplaintTabs.length;
        } else if (event.key === 'ArrowLeft') {
            nextIndex = (index - 1 + residentComplaintTabs.length) % residentComplaintTabs.length;
        } else if (event.key === 'Home') {
            nextIndex = 0;
        } else if (event.key === 'End') {
            nextIndex = residentComplaintTabs.length - 1;
        } else {
            return;
        }

        event.preventDefault();
        activateResidentComplaintTab(residentComplaintTabs[nextIndex], true);
    });
});
</script>
</body>
</html>
