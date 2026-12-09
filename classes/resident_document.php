<?php

/**
 * Landlord document (acknowledgment letter or lease contract) for residents who are tenants.
 * Files are stored in uploads/resident_docs/ (direct access blocked) and served by resident_document.php.
 */
final class ResidentDocument
{
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
    public const MAX_SIZE = 10 * 1024 * 1024;

    /** True when the form sent a file in this field. */
    public static function wasSent(string $field): bool
    {
        return isset($_FILES[$field]['error']) && $_FILES[$field]['error'] !== UPLOAD_ERR_NO_FILE;
    }

    /** Validates and stores an upload. Returns [path, mime, name] or null with $error set. */
    public static function store(string $field, ?string &$error): ?array
    {
        $upload = $_FILES[$field] ?? null;
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$upload['tmp_name'])) {
            $error = 'Upload the landlord acknowledgment letter or lease contract (JPEG, PNG, WebP or PDF, up to 10 MB).';
            return null;
        }
        $size = filesize($upload['tmp_name']);
        if ($size === false || $size <= 0 || $size > self::MAX_SIZE) {
            $error = 'The landlord document must be no larger than 10 MB.';
            return null;
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
        if (!is_string($mime) || !isset(self::TYPES[$mime])) {
            $error = 'The landlord document must be a JPEG, PNG, WebP or PDF file.';
            return null;
        }
        $directory = __DIR__ . '/../uploads/resident_docs';
        if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
            $error = 'The landlord document could not be saved. Please try again.';
            return null;
        }
        $name = bin2hex(random_bytes(24)) . '.' . self::TYPES[$mime];
        if (!move_uploaded_file($upload['tmp_name'], $directory . '/' . $name)) {
            $error = 'The landlord document could not be saved. Please try again.';
            return null;
        }
        $original = substr(trim(preg_replace('/[\x00-\x1F\x7F]/', '', basename(str_replace('\\', '/', (string)$upload['name'])))), 0, 255);
        return ['path' => $name, 'mime' => $mime, 'name' => $original !== '' ? $original : 'landlord-document.' . self::TYPES[$mime]];
    }

    public static function attach(PDO $pdo, int $residentId, array $document): void
    {
        $pdo->prepare(
            'UPDATE resident_information SET landlord_doc_path = :path, landlord_doc_mime = :mime, landlord_doc_name = :name
             WHERE resident_id = :id'
        )->execute([':path' => $document['path'], ':mime' => $document['mime'], ':name' => $document['name'], ':id' => $residentId]);
    }

    /** Removes a stored file that was never attached (for example when saving failed). */
    public static function discard(?array $document): void
    {
        if ($document && preg_match('/\A[a-f0-9]{48}\.(jpg|png|webp|pdf)\z/', $document['path'])) {
            @unlink(__DIR__ . '/../uploads/resident_docs/' . $document['path']);
        }
    }
}
