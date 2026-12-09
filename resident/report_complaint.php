<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../classes/complaint_report.php';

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
                    $_SESSION['complaint_flash'] = 'Your complaint has been submitted to the barangay for review.';
                    header('Location: report_complaint.php');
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
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Report a Complaint</title>
    <link rel="stylesheet" href="../theme.css">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'complaints'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar"><h2>Report a Complaint</h2></div>

        <?php if ($success !== ''): ?>
            <div class="panel" role="status"><?= complaint_resident_escape($success) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="panel" role="alert"><?= complaint_resident_escape($error) ?></div>
        <?php endif; ?>

        <?php if (!$residentId): ?>
            <section class="panel">
                <h3>Online reporting unavailable</h3>
                <p>Your account is not linked to a resident profile. Please contact the barangay office to submit a complaint.</p>
            </section>
        <?php else: ?>
            <section class="panel">
                <h3>Submit a barangay complaint</h3>
                <p>Report an issue the barangay can help address. You may attach an image or video as evidence (up to 35 MB). For an immediate emergency, contact emergency services directly.</p>
                <form method="post" enctype="multipart/form-data" class="complaint-form">
                    <input type="hidden" name="csrf_token" value="<?= complaint_resident_escape($csrfToken) ?>">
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
                    <button class="btn-primary" type="submit">Submit Complaint</button>
                </form>
            </section>

            <section class="panel">
                <h3>My complaints</h3>
                <?php if (!$complaints): ?>
                    <p>You have not submitted any complaints yet.</p>
                <?php else: ?>
                    <div class="complaint-list">
                        <?php foreach ($complaints as $complaint): ?>
                            <article class="complaint-item">
                                <div class="complaint-item-heading">
                                    <div>
                                        <span class="benefit-badge"><?= complaint_resident_escape($complaint['category']) ?></span>
                                    </div>
                                    <span class="status-badge status-<?= complaint_resident_escape(strtolower($complaint['status'])) ?>"><?= complaint_resident_escape($complaint['status']) ?></span>
                                </div>
                                <p><?= nl2br(complaint_resident_escape($complaint['description'])) ?></p>
                                <?php if ($complaint['location']): ?><p><strong>Location:</strong> <?= complaint_resident_escape($complaint['location']) ?></p><?php endif; ?>
                                <?php if ($complaint['media_path']): ?>
                                    <p><a href="../complaint_media.php?complaint_id=<?= (int)$complaint['complaint_id'] ?>" target="_blank" rel="noopener">View attached <?= strpos((string)$complaint['media_mime'], 'video/') === 0 ? 'video' : 'image' ?>: <?= complaint_resident_escape($complaint['media_original_name']) ?></a></p>
                                <?php endif; ?>
                                <small>Submitted <?= complaint_resident_escape(date('M j, Y g:i A', strtotime($complaint['created_at']))) ?></small>
                                <?php if ($complaint['worker_remarks']): ?><p><strong>Barangay response:</strong><br><?= nl2br(complaint_resident_escape($complaint['worker_remarks'])) ?></p><?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
