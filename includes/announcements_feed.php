<?php
/** Active announcements (start/end dates respected). Returns [] if the table is missing. */
function active_announcements(PDO $pdo, bool $publicOnly = false, int $limit = 5): array
{
    try {
        $query = $pdo->prepare(
            'SELECT announcement_id, title, body, category, created_at
             FROM announcement
             WHERE (starts_at IS NULL OR starts_at <= CURDATE())
               AND (ends_at IS NULL OR ends_at >= CURDATE())' .
            ($publicOnly ? ' AND is_public = 1' : '') .
            ' ORDER BY created_at DESC, announcement_id DESC LIMIT ' . max(1, min(20, $limit))
        );
        $query->execute();
        return $query->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $exception) {
        return [];
    }
}

function render_announcements(array $items): void
{
    if (!$items) {
        echo '<p class="empty-message">No announcements right now.</p>';
        return;
    }
    echo '<ul class="announcement-list">';
    foreach ($items as $item) {
        $category = htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8');
        echo '<li class="announcement-' . strtolower(str_replace(' ', '-', $category)) . '">';
        echo '<div class="announcement-meta"><span class="benefit-badge">' . $category . '</span><time>' .
            htmlspecialchars(date('M j, Y', strtotime($item['created_at'])), ENT_QUOTES, 'UTF-8') . '</time></div>';
        echo '<strong>' . htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') . '</strong>';
        echo '<p>' . nl2br(htmlspecialchars($item['body'], ENT_QUOTES, 'UTF-8')) . '</p>';
        echo '</li>';
    }
    echo '</ul>';
}
