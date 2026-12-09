<?php
/*
 * Serves the ID / proof of residency attached to a KP Form 7 complaint.
 * Only the resident who filed the complaint and barangay workers may view it.
 */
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
    exit('You are not authorized to view this file.');
}
require_once __DIR__ . '/classes/barangay_complaint.php';

$complaintId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$complaintId || $complaintId <= 0) {
    http_response_code(404);
    exit('File not found.');
}

$query = $pdo->prepare(
    'SELECT c.id_file_path, c.id_file_mime, c.id_file_original_name, ri.user_id
     FROM barangay_complaint c
     INNER JOIN resident_information ri ON ri.resident_id = c.resident_id
     WHERE c.complaint_id = :id'
);
$query->execute([':id' => $complaintId]);
$file = $query->fetch(PDO::FETCH_ASSOC);

if (!$file) {
    http_response_code(404);
    exit('File not found.');
}
if (($_SESSION['role'] ?? '') === 'resident' && (int)$file['user_id'] !== (int)$_SESSION['user_id']) {
    http_response_code(403);
    exit('You are not authorized to view this file.');
}

$mime = (string)$file['id_file_mime'];
$path = (string)$file['id_file_path'];
$types = BarangayComplaint::ID_FILE_TYPES;
if (!isset($types[$mime]) || preg_match('/\A[a-f0-9]{48}\.' . preg_quote($types[$mime], '/') . '\z/', $path) !== 1) {
    http_response_code(404);
    exit('File not found.');
}

$fullPath = __DIR__ . '/uploads/complaint_ids/' . $path;
if (!is_file($fullPath) || !is_readable($fullPath)) {
    http_response_code(404);
    exit('File not found.');
}

$originalName = (string)$file['id_file_original_name'];
$safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName) ?: ('proof-of-residency.' . $types[$mime]);

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . $safeName . '"; filename*=UTF-8\'\'' . rawurlencode($originalName));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Length: ' . (string)filesize($fullPath));
readfile($fullPath);
