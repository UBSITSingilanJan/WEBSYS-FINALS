<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../dbconn.php';
require_once __DIR__ . '/../classes/notification.php';

function an_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

const ANNOUNCEMENT_CATEGORIES = ['Announcement', 'Advisory', 'Reminder', 'Program Update'];

if (!isset($_SESSION['announcement_csrf'])) {
    $_SESSION['announcement_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['announcement_csrf'];
$error = '';
$flash = $_SESSION['announcement_flash'] ?? '';
unset($_SESSION['announcement_flash']);
$view = ($_GET['view'] ?? '') === 'new' ? 'new' : 'list';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif ($action === 'create') {
        $view = 'new';
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        $category = (string)($_POST['category'] ?? '');
        $startsAt = (string)($_POST['starts_at'] ?? '');
        $endsAt = (string)($_POST['ends_at'] ?? '');
        $isPublic = !empty($_POST['is_public']) ? 1 : 0;
        $validDate = static fn($d) => $d === '' || (($x = DateTime::createFromFormat('!Y-m-d', $d)) && $x->format('Y-m-d') === $d);

        if ($title === '' || mb_strlen($title, 'UTF-8') > 150) {
            $error = 'Enter a title of up to 150 characters.';
        } elseif ($body === '' || mb_strlen($body, 'UTF-8') > 5000) {
            $error = 'Write the announcement (up to 5,000 characters).';
        } elseif (!in_array($category, ANNOUNCEMENT_CATEGORIES, true)) {
            $error = 'Choose a category.';
        } elseif (!$validDate($startsAt) || !$validDate($endsAt) || ($startsAt !== '' && $endsAt !== '' && $endsAt < $startsAt)) {
            $error = 'Enter valid display dates. The end date must be on or after the start date.';
        } else {
            $insert = $pdo->prepare(
                'INSERT INTO announcement (title, body, category, is_public, posted_by, starts_at, ends_at)
                 VALUES (:title, :body, :category, :is_public, :posted_by, :starts_at, :ends_at)'
            );
            $insert->execute([
                ':title' => $title,
                ':body' => $body,
                ':category' => $category,
                ':is_public' => $isPublic,
                ':posted_by' => (int)$_SESSION['user_id'],
                ':starts_at' => $startsAt !== '' ? $startsAt : null,
                ':ends_at' => $endsAt !== '' ? $endsAt : null,
            ]);
            if (!empty($_POST['notify'])) {
                Notification::toRole($pdo, 'resident', $category . ': ' . $title, mb_substr($body, 0, 180, 'UTF-8'), 'resident/index.php', 'Announcement');
            }
            $_SESSION['announcement_flash'] = 'Announcement posted' . (!empty($_POST['notify']) ? ' and residents were notified.' : '.');
            header('Location: announcements.php');
            exit();
        }
    } elseif ($action === 'delete') {
        $delete = $pdo->prepare('DELETE FROM announcement WHERE announcement_id = :id');
        $delete->execute([':id' => (int)($_POST['announcement_id'] ?? 0)]);
        $_SESSION['announcement_flash'] = 'Announcement removed.';
        header('Location: announcements.php');
        exit();
    }
}

$announcements = $pdo->query(
    'SELECT a.*, u.firstname, u.lastname FROM announcement a
     LEFT JOIN `user` u ON u.user_id = a.posted_by
     ORDER BY a.created_at DESC, a.announcement_id DESC'
)->fetchAll(PDO::FETCH_ASSOC);
$today = date('Y-m-d');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Announcements</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'announcements'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <h2>Announcements</h2>
                <p class="page-subtitle">Post advisories and reminders. Residents see them on their dashboard and on the sign-in page.</p>
            </div>
            <div class="topbar-actions"><a class="ui-btn" href="announcements.php?view=new">New Announcement</a></div>
        </div>

        <?php if ($flash !== ''): ?><div class="ui-alert ui-alert-success" role="status"><?= an_e($flash) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="ui-alert ui-alert-error" role="alert"><?= an_e($error) ?></div><?php endif; ?>

        <nav class="page-tabs" aria-label="Announcement sections">
            <a href="announcements.php" class="<?= $view === 'list' ? 'is-active' : '' ?>"><i data-icon="list"></i>Posted <span class="tab-count"><?= count($announcements) ?></span></a>
            <a href="announcements.php?view=new" class="<?= $view === 'new' ? 'is-active' : '' ?>"><i data-icon="plus"></i>New Announcement</a>
        </nav>

        <?php if ($view === 'new'): ?>
            <section class="panel">
                <div class="panel-header"><h3>New Announcement</h3></div>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= an_e($csrf) ?>">
                    <input type="hidden" name="action" value="create">
                    <div class="form-grid">
                        <label>Title<input type="text" name="title" maxlength="150" required value="<?= an_e($_POST['title'] ?? '') ?>"></label>
                        <label>Category
                            <select name="category" required>
                                <?php foreach (ANNOUNCEMENT_CATEGORIES as $category): ?>
                                    <option value="<?= an_e($category) ?>" <?= ($_POST['category'] ?? '') === $category ? 'selected' : '' ?>><?= an_e($category) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Show from <span class="form-hint">(optional)</span><input type="date" name="starts_at" value="<?= an_e($_POST['starts_at'] ?? '') ?>"></label>
                        <label>Show until <span class="form-hint">(optional)</span><input type="date" name="ends_at" value="<?= an_e($_POST['ends_at'] ?? '') ?>"></label>
                    </div>
                    <label>Message<textarea name="body" rows="6" maxlength="5000" required><?= an_e($_POST['body'] ?? '') ?></textarea></label>
                    <label class="inline-check"><input type="checkbox" name="is_public" value="1" <?= $_SERVER['REQUEST_METHOD'] !== 'POST' || !empty($_POST['is_public']) ? 'checked' : '' ?>><span>Also show on the public sign-in page</span></label>
                    <label class="inline-check"><input type="checkbox" name="notify" value="1" <?= $_SERVER['REQUEST_METHOD'] !== 'POST' || !empty($_POST['notify']) ? 'checked' : '' ?>><span>Send a notification to all residents</span></label>
                    <div class="form-actions">
                        <a class="ui-btn ui-btn-outline" href="announcements.php">Cancel</a>
                        <button type="submit" class="ui-btn">Post Announcement</button>
                    </div>
                </form>
            </section>
        <?php else: ?>
            <section class="panel">
                <div class="table-wrapper compact">
                    <table class="applicant-table">
                        <thead><tr><th>Announcement</th><th>Category</th><th>Showing</th><th>Posted</th><th class="col-actions">Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($announcements as $item): ?>
                            <?php
                            $active = ($item['starts_at'] === null || $item['starts_at'] <= $today) && ($item['ends_at'] === null || $item['ends_at'] >= $today);
                            ?>
                            <tr>
                                <td>
                                    <span class="cell-main"><?= an_e($item['title']) ?></span>
                                    <span class="cell-sub"><?= an_e(mb_strimwidth($item['body'], 0, 110, '…', 'UTF-8')) ?></span>
                                </td>
                                <td><span class="benefit-badge"><?= an_e($item['category']) ?></span></td>
                                <td>
                                    <span class="status-badge <?= $active ? 'status-active' : 'status-inactive' ?>"><?= $active ? 'Active' : 'Not showing' ?></span>
                                    <span class="cell-sub"><?= $item['ends_at'] ? 'Until ' . an_e(date('M j, Y', strtotime($item['ends_at']))) : 'No end date' ?><?= (int)$item['is_public'] === 1 ? ' · Public' : '' ?></span>
                                </td>
                                <td><?= an_e(date('M j, Y', strtotime($item['created_at']))) ?><span class="cell-sub"><?= an_e(trim(($item['firstname'] ?? '') . ' ' . ($item['lastname'] ?? ''))) ?></span></td>
                                <td class="col-actions">
                                    <div class="table-actions">
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= an_e($csrf) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="announcement_id" value="<?= (int)$item['announcement_id'] ?>">
                                            <button type="submit" class="ui-btn ui-btn-sm ui-btn-outline" data-confirm="Delete this announcement? Residents will no longer see it.">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$announcements): ?><tr><td colspan="5" class="empty-message">No announcements yet.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
