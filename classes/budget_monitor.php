<?php

/**
 * Program budget monitoring. Balances are always calculated from the
 * recorded assistance releases, so they update automatically after every release.
 */
final class BudgetMonitor
{
    public const LOW_BUDGET_PERCENT = 20;

    /** One row per program with allocation, released, remaining and a status flag. */
    public static function summary(PDO $pdo, int $year): array
    {
        try {
            $query = $pdo->prepare(
                "SELECT p.program_id, p.program_name, p.status AS program_status,
                        b.allocated_amount, b.fiscal_year,
                        (SELECT COUNT(*) FROM application a
                          WHERE a.aid_type = p.program_name AND a.status = 'Approved'
                            AND YEAR(a.application_date) = :y1) AS approved_count,
                        (SELECT COUNT(*) FROM application a
                          WHERE a.aid_type = p.program_name AND a.status = 'Pending'
                            AND YEAR(a.application_date) = :y2) AS pending_count,
                        (SELECT COALESCE(SUM(r.amount), 0) FROM assistance_release r
                          INNER JOIN application a ON a.applicant_id = r.applicant_id
                          WHERE a.aid_type = p.program_name AND YEAR(r.release_date) = :y3) AS released_amount,
                        (SELECT COUNT(*) FROM assistance_release r
                          INNER JOIN application a ON a.applicant_id = r.applicant_id
                          WHERE a.aid_type = p.program_name AND YEAR(r.release_date) = :y4) AS release_count
                 FROM assistance_program p
                 LEFT JOIN program_budget b ON b.program_id = p.program_id AND b.fiscal_year = :y5
                 ORDER BY p.status = 'Active' DESC, p.program_name"
            );
            $query->execute([':y1' => $year, ':y2' => $year, ':y3' => $year, ':y4' => $year, ':y5' => $year]);
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            error_log('Budget summary failed: ' . $exception->getMessage());
            return [];
        }

        foreach ($rows as &$row) {
            $allocated = $row['allocated_amount'] !== null ? (float)$row['allocated_amount'] : null;
            $released = (float)$row['released_amount'];
            $row['remaining'] = $allocated !== null ? $allocated - $released : null;
            $row['used_percent'] = $allocated && $allocated > 0 ? min(100, ($released / $allocated) * 100) : ($released > 0 ? 100 : 0);
            if ($allocated === null) {
                $row['flag'] = 'No budget';
            } elseif ($row['remaining'] < 0) {
                $row['flag'] = 'Over budget';
            } elseif ($allocated > 0 && ($row['remaining'] / $allocated) * 100 <= self::LOW_BUDGET_PERCENT) {
                $row['flag'] = 'Low budget';
            } else {
                $row['flag'] = 'On track';
            }
        }
        return $rows;
    }

    /** Remaining balance for the program of an application, or null if no budget is set. */
    public static function forApplication(PDO $pdo, int $applicantId): ?array
    {
        try {
            $query = $pdo->prepare('SELECT aid_type FROM application WHERE applicant_id = :id');
            $query->execute([':id' => $applicantId]);
            $program = (string)$query->fetchColumn();
        } catch (PDOException $exception) {
            return null;
        }
        foreach (self::summary($pdo, (int)date('Y')) as $row) {
            if ($row['program_name'] === $program && $row['allocated_amount'] !== null) {
                return $row;
            }
        }
        return null;
    }

    /** Notifies workers when a release leaves the program low on budget or over budget. */
    public static function alertAfterRelease(PDO $pdo, int $applicantId): void
    {
        $row = self::forApplication($pdo, $applicantId);
        if (!$row || !in_array($row['flag'], ['Low budget', 'Over budget'], true) || !class_exists('Notification')) {
            return;
        }
        Notification::toRole(
            $pdo,
            'worker',
            $row['flag'] . ': ' . $row['program_name'],
            sprintf('Remaining balance is PHP %s of PHP %s allocated (%d%% used).',
                number_format((float)$row['remaining'], 2), number_format((float)$row['allocated_amount'], 2), round($row['used_percent'])),
            'worker/budget.php',
            'Budget'
        );
    }

    public static function flagClass(string $flag): string
    {
        return [
            'On track' => 'approved',
            'Low budget' => 'pending',
            'Over budget' => 'rejected',
            'No budget' => 'inactive',
        ][$flag] ?? 'inactive';
    }
}
