<?php

/**
 * In-app notifications for residents and barangay workers.
 * Every call is wrapped so that a missing table (migration not yet applied)
 * never breaks the page that triggers the notification.
 *
 * Links are stored relative to the project root, e.g. "resident/kp_complaints.php".
 */
final class Notification
{
    public static function toUser(PDO $pdo, ?int $userId, string $title, string $body = '', string $link = '', string $category = 'General'): void
    {
        if (!$userId) {
            return;
        }
        try {
            $insert = $pdo->prepare(
                'INSERT INTO notification (user_id, title, body, link, category)
                 VALUES (:user_id, :title, :body, :link, :category)'
            );
            $insert->execute([
                ':user_id' => $userId,
                ':title' => mb_substr($title, 0, 150, 'UTF-8'),
                ':body' => $body !== '' ? mb_substr($body, 0, 500, 'UTF-8') : null,
                ':link' => $link !== '' ? $link : null,
                ':category' => $category,
            ]);
        } catch (PDOException $exception) {
            error_log('Notification not saved: ' . $exception->getMessage());
        }
    }

    /** Notifies every active account with the given role ("worker" or "resident"). */
    public static function toRole(PDO $pdo, string $role, string $title, string $body = '', string $link = '', string $category = 'General'): void
    {
        try {
            $insert = $pdo->prepare(
                "INSERT INTO notification (user_id, title, body, link, category)
                 SELECT user_id, :title, :body, :link, :category
                 FROM `user` WHERE role = :role AND account_status = 'Active'"
            );
            $insert->execute([
                ':title' => mb_substr($title, 0, 150, 'UTF-8'),
                ':body' => $body !== '' ? mb_substr($body, 0, 500, 'UTF-8') : null,
                ':link' => $link !== '' ? $link : null,
                ':category' => $category,
                ':role' => $role,
            ]);
        } catch (PDOException $exception) {
            error_log('Notification not saved: ' . $exception->getMessage());
        }
    }

    /** Notifies the resident account that owns an application. */
    public static function toApplicant(PDO $pdo, int $applicantId, string $title, string $body = '', string $category = 'Application'): void
    {
        try {
            $query = $pdo->prepare(
                'SELECT COALESCE(a.user_id, ri.user_id) FROM application a
                 LEFT JOIN resident_information ri ON ri.resident_id = a.resident_id
                 WHERE a.applicant_id = :id'
            );
            $query->execute([':id' => $applicantId]);
            $userId = (int)$query->fetchColumn();
            self::toUser($pdo, $userId ?: null, $title, $body, 'resident/index.php', $category);
        } catch (PDOException $exception) {
            error_log('Notification not saved: ' . $exception->getMessage());
        }
    }

    /** Notifies the resident account linked to a resident record. */
    public static function toResident(PDO $pdo, int $residentId, string $title, string $body = '', string $link = '', string $category = 'General'): void
    {
        try {
            $query = $pdo->prepare('SELECT user_id FROM resident_information WHERE resident_id = :id');
            $query->execute([':id' => $residentId]);
            $userId = (int)$query->fetchColumn();
            self::toUser($pdo, $userId ?: null, $title, $body, $link, $category);
        } catch (PDOException $exception) {
            error_log('Notification not saved: ' . $exception->getMessage());
        }
    }

    public static function unreadCount(PDO $pdo, int $userId): int
    {
        try {
            $query = $pdo->prepare('SELECT COUNT(*) FROM notification WHERE user_id = :id AND is_read = 0');
            $query->execute([':id' => $userId]);
            return (int)$query->fetchColumn();
        } catch (PDOException $exception) {
            return 0;
        }
    }

    public static function latest(PDO $pdo, int $userId, int $limit = 50, bool $unreadOnly = false): array
    {
        try {
            $query = $pdo->prepare(
                'SELECT * FROM notification WHERE user_id = :id' . ($unreadOnly ? ' AND is_read = 0' : '') .
                ' ORDER BY created_at DESC, notification_id DESC LIMIT ' . max(1, min(200, $limit))
            );
            $query->execute([':id' => $userId]);
            return $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            return [];
        }
    }

    public static function markRead(PDO $pdo, int $userId, ?int $notificationId = null): void
    {
        try {
            if ($notificationId) {
                $update = $pdo->prepare('UPDATE notification SET is_read = 1 WHERE user_id = :user AND notification_id = :id');
                $update->execute([':user' => $userId, ':id' => $notificationId]);
            } else {
                $update = $pdo->prepare('UPDATE notification SET is_read = 1 WHERE user_id = :user AND is_read = 0');
                $update->execute([':user' => $userId]);
            }
        } catch (PDOException $exception) {
            error_log('Notification update failed: ' . $exception->getMessage());
        }
    }

    public static function timeAgo(string $timestamp): string
    {
        $seconds = time() - strtotime($timestamp);
        if ($seconds < 60) {
            return 'Just now';
        }
        if ($seconds < 3600) {
            return floor($seconds / 60) . ' min ago';
        }
        if ($seconds < 86400) {
            return floor($seconds / 3600) . ' hr ago';
        }
        if ($seconds < 7 * 86400) {
            return floor($seconds / 86400) . ' day' . (floor($seconds / 86400) > 1 ? 's' : '') . ' ago';
        }
        return date('M j, Y', strtotime($timestamp));
    }
}
