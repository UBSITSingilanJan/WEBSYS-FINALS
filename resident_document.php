<?php
/*
 * Serves a resident's landlord document (tenants only).
 * Only the resident who owns the record and barangay workers may view it.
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
require_once __DIR__ . '/classes/resident_document.php';

$residentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$query = $pdo->prepare('SELECT user_id, landlord_doc_path, landlord_doc_mime, landlord_doc_name FROM resident_information WHERE resident_id = :id');
$query->execute([':id' => $residentId ?: 0]);
$file = $query->fetch(PDO::FETCH_ASSOC);
if (!$file || !$file['landlord_doc_path']) {
    http_response_code(404);
    exit('File not found.');
}
if (($_SESSION['role'] ?? '') === 'resident' && (int)$file['user_id'] !== (int)$_SESSION['user_id']) {
    http_response_code(403);
    exit('You are not authorized to view this file.');
}
$mime = (string)$file['landlord_doc_mime'];
$path = (string)$file['landlord_doc_path'];
$types = ResidentDocument::TYPES;
if (!isset($types[$mime]) || preg_match('/\A[a-f0-9]{48}\.' . preg_quote($types[$mime], '/') . '\z/', $path) !== 1) {
    http_response_code(404);
    exit('File not found.');
}
$fullPath = __DIR__ . '/uploads/resident_docs/' . $path;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('File not found.');
}
$original = (string)$file['landlord_doc_name'];
$safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $original) ?: ('landlord-document.' . $types[$mime]);
header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . $safe . '"; filename*=UTF-8\'\'' . rawurlencode($original));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Length: ' . (string)filesize($fullPath));
readfile($fullPath);
