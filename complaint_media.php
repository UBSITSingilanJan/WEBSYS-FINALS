<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (($_SESSION['role'] ?? '') === 'resident') {
    require_once __DIR__ . '/resident/auth.php';
} elseif (($_SESSION['role'] ?? '') === 'worker') {
    require_once __DIR__ . '/worker/auth.php';
    require_once __DIR__ . '/dbconn.php';
} else {
    http_response_code(403);
    exit('You are not authorized to view this evidence.');
}

$complaintId = filter_input(INPUT_GET, 'complaint_id', FILTER_VALIDATE_INT);
if ($complaintId === false || $complaintId === null || $complaintId <= 0) {
    http_response_code(404);
    exit('Evidence not found.');
}

$query = $pdo->prepare(
    'SELECT cr.media_path, cr.media_mime, cr.media_original_name, ri.user_id
     FROM complaint_report cr
     INNER JOIN resident_information ri ON ri.resident_id = cr.resident_id
     WHERE cr.complaint_id = :complaint_id'
);
$query->execute([':complaint_id' => $complaintId]);
$evidence = $query->fetch(PDO::FETCH_ASSOC);

if (!$evidence || !$evidence['media_path']) {
    http_response_code(404);
    exit('Evidence not found.');
}
if (
    ($_SESSION['role'] ?? '') === 'resident'
    && (int)$evidence['user_id'] !== (int)$_SESSION['user_id']
) {
    http_response_code(403);
    exit('You are not authorized to view this evidence.');
}

$allowedTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/gif' => 'gif',
    'video/mp4' => 'mp4',
    'video/webm' => 'webm',
    'video/quicktime' => 'mov',
    'video/x-msvideo' => 'avi',
];
$mediaPath = (string)$evidence['media_path'];
$mediaMime = (string)$evidence['media_mime'];
if (
    !isset($allowedTypes[$mediaMime])
    || preg_match('/\A[a-f0-9]{48}\.' . preg_quote($allowedTypes[$mediaMime], '/') . '\z/', $mediaPath) !== 1
) {
    http_response_code(404);
    exit('Evidence not found.');
}

$filePath = __DIR__ . '/uploads/complaints/' . $mediaPath;
if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit('Evidence not found.');
}

$originalName = (string)$evidence['media_original_name'];
$safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);
if (!is_string($safeFilename) || $safeFilename === '') {
    $safeFilename = 'complaint-evidence.' . $allowedTypes[$mediaMime];
}

header('Content-Type: ' . $mediaMime);
header(
    'Content-Disposition: inline; filename="' . $safeFilename .
    '"; filename*=UTF-8\'\'' . rawurlencode($originalName)
);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Length: ' . (string)filesize($filePath));
readfile($filePath);
