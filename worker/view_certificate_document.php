<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';

$documentId = filter_input(INPUT_GET, 'document_id', FILTER_VALIDATE_INT);
if ($documentId === false || $documentId === null || $documentId <= 0) {
    http_response_code(404);
    exit('Document not found.');
}

$documentQuery = $pdo->prepare(
    'SELECT original_name, mime_type, file_data
     FROM certificate_request_document
     WHERE document_id = :document_id'
);
$documentQuery->execute([':document_id' => $documentId]);
$document = $documentQuery->fetch(PDO::FETCH_ASSOC);
$allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
if (!$document || !in_array($document['mime_type'], $allowedTypes, true)) {
    http_response_code(404);
    exit('Document not found.');
}

$fileData = $document['file_data'];
if (is_resource($fileData)) {
    $fileData = stream_get_contents($fileData);
}
if (!is_string($fileData)) {
    http_response_code(404);
    exit('Document not found.');
}

$safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', $document['original_name']);
if ($safeFilename === '') {
    $safeFilename = 'certificate-document';
}

header('Content-Type: ' . $document['mime_type']);
header(
    'Content-Disposition: inline; filename="' . $safeFilename .
    '"; filename*=UTF-8\'\'' . rawurlencode($document['original_name'])
);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Length: ' . strlen($fileData));

echo $fileData;
