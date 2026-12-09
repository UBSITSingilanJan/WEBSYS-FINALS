<?php

/**
 * Barangay complaints filed through KP Form No. 7
 * (Office of the Lupong Tagapamayapa).
 *
 * Flow:
 *  1. A resident files the complaint online and uploads a valid ID or proof of residency.
 *  2. A barangay worker checks the ID against the resident record and confirms the
 *     complainant currently lives in the barangay.
 *  3. If verified, the complaint is received and filed and gets a Barangay Case No.
 *     If not, it is returned (Rejected) with the reason.
 *  4. Filed cases can later be closed as Settled, Dismissed or Referred.
 */
final class BarangayComplaint
{
    /** Printed on KP Form No. 7. */
    public const CITY = 'Baguio';
    public const BARANGAY = 'Honeymoon-Holyghost';
    /** Leave blank to print an empty signature line for the Punong Barangay / Lupon Chairman. */
    public const LUPON_CHAIRMAN_NAME = '';

    public const ID_TYPES = [
        'Barangay ID',
        'Voter\'s ID / Voter\'s Certification',
        'PhilSys National ID',
        'Driver\'s License',
        'Postal ID',
        'Senior Citizen / PWD ID',
        'Utility bill (proof of address)',
        'Lease contract / Certificate from landlord',
        'Other government-issued ID',
    ];

    public const ID_FILE_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public const MAX_ID_FILE_SIZE = 10 * 1024 * 1024;

    /** What the worker must confirm before a complaint can be accepted. */
    public const VERIFICATION_CHECKS = [
        'id_valid' => 'The uploaded ID / document is valid and readable.',
        'name_matches' => 'The name on the ID matches the complainant\'s resident record.',
        'address_in_barangay' => 'The address shown is within Barangay Honeymoon-Holyghost.',
        'currently_residing' => 'The complainant currently lives in the barangay (resident record is active and up to date).',
    ];

    public const CLOSING_STATUSES = ['Settled', 'Dismissed', 'Referred'];

    public const STATUS_LABELS = [
        'Pending' => 'Pending verification',
        'Filed' => 'Received & filed',
        'Rejected' => 'Returned',
        'Settled' => 'Settled',
        'Dismissed' => 'Dismissed',
        'Referred' => 'Referred',
    ];

    public static function statusClass(string $status): string
    {
        $map = [
            'Pending' => 'pending',
            'Filed' => 'filed',
            'Rejected' => 'rejected',
            'Settled' => 'settled',
            'Dismissed' => 'dismissed',
            'Referred' => 'referred',
        ];
        return $map[$status] ?? 'pending';
    }

    /** Splits a textarea with one name per line into a clean list. */
    public static function lines(?string $value): array
    {
        $lines = preg_split('/\r\n|\r|\n/', (string)$value) ?: [];
        return array_values(array_filter(array_map('trim', $lines), static fn($line) => $line !== ''));
    }

    public static function nextReference(PDO $pdo): string
    {
        $year = date('Y');
        $prefix = 'CMP-' . $year . '-';
        $query = $pdo->prepare(
            'SELECT reference_no FROM barangay_complaint
             WHERE reference_no LIKE :prefix
             ORDER BY reference_no DESC LIMIT 1'
        );
        $query->execute([':prefix' => $prefix . '%']);
        $last = (string)$query->fetchColumn();
        $number = $last !== '' ? ((int)substr($last, strlen($prefix)) + 1) : 1;
        return $prefix . str_pad((string)$number, 4, '0', STR_PAD_LEFT);
    }

    public static function nextCaseNumber(PDO $pdo): string
    {
        $year = date('Y');
        $prefix = 'BC-' . $year . '-';
        $query = $pdo->prepare(
            'SELECT case_no FROM barangay_complaint
             WHERE case_no LIKE :prefix
             ORDER BY case_no DESC LIMIT 1'
        );
        $query->execute([':prefix' => $prefix . '%']);
        $last = (string)$query->fetchColumn();
        $number = $last !== '' ? ((int)substr($last, strlen($prefix)) + 1) : 1;
        return $prefix . str_pad((string)$number, 4, '0', STR_PAD_LEFT);
    }

    public static function find(PDO $pdo, int $complaintId): ?array
    {
        $query = $pdo->prepare(
            'SELECT c.*,
                    ri.user_id AS resident_user_id, ri.firstname, ri.middlename, ri.lastname, ri.suffix,
                    ri.contact, ri.email AS resident_email, ri.address, ri.barangay, ri.city,
                    ri.residency_type, ri.move_in_date,
                    u.account_status,
                    v.firstname AS verifier_firstname, v.lastname AS verifier_lastname
             FROM barangay_complaint c
             INNER JOIN resident_information ri ON ri.resident_id = c.resident_id
             LEFT JOIN `user` u ON u.user_id = ri.user_id
             LEFT JOIN `user` v ON v.user_id = c.verified_by
             WHERE c.complaint_id = :id'
        );
        $query->execute([':id' => $complaintId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function residentName(array $row): string
    {
        return trim(preg_replace('/\s+/', ' ', implode(' ', [
            $row['firstname'] ?? '', $row['middlename'] ?? '', $row['lastname'] ?? '', $row['suffix'] ?? '',
        ])));
    }

    /** "9th" style day for "Made this ___ day of ___". */
    public static function ordinalDay(string $date): string
    {
        $day = (int)date('j', strtotime($date));
        if ($day % 100 >= 11 && $day % 100 <= 13) {
            return $day . 'th';
        }
        return $day . (['th', 'st', 'nd', 'rd', 'th', 'th', 'th', 'th', 'th', 'th'][$day % 10]);
    }
}
