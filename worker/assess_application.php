<?php
session_start();
require_once __DIR__ . '/auth.php';
if (!isset($_SESSION['user_id'], $_SESSION['role']) || $_SESSION['role'] !== 'worker') { header('Location: ../index.php'); exit; }
require_once '../dbconn.php';
function e($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'applicant_id', FILTER_VALIDATE_INT);
if (!$id) { header('Location: manage_applications.php'); exit; }
$stmt = $pdo->prepare('SELECT * FROM application WHERE applicant_id = ?'); $stmt->execute([$id]); $app = $stmt->fetch();
if (!$app) { header('Location: manage_applications.php'); exit; }
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $checks = $_POST['checks'] ?? [];
    if (!is_array($checks)) $checks = [];
    $allowed = ['Identity verified','Residency verified','Eligibility confirmed','Required documents complete','No duplicate assistance'];
    $checks = array_values(array_intersect($allowed, array_map('strval', $checks)));
    $verification = $_POST['document_verification'] ?? 'Pending';
    if (!in_array($verification, ['Pending','Verified','Incomplete','Invalid'], true)) $verification = 'Pending';
    $remarks = trim($_POST['assessment_remarks'] ?? '');
    $update = $pdo->prepare('UPDATE application SET eligibility_checklist=?, document_verification=?, assessment_remarks=?, assessed_by=?, assessed_at=NOW() WHERE applicant_id=?');
    $update->execute([json_encode($checks), $verification, $remarks, (int)$_SESSION['user_id'], $id]);
    $message = 'Assessment saved successfully.';
    $stmt->execute([$id]); $app = $stmt->fetch();
}
$selected = json_decode($app['eligibility_checklist'] ?? '[]', true); if (!is_array($selected)) $selected=[];
$checks = ['Identity verified','Residency verified','Eligibility confirmed','Required documents complete','No duplicate assistance'];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Application Assessment</title>
    <link rel="stylesheet" href="../theme.css">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'applications'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
<div class="topbar">
        <div>
            <nav class="breadcrumb"><a href="application_view.php?id=<?= (int)$id ?>"><i data-icon="arrowLeft"></i>Application details</a></nav>
            <h2>Application Assessment</h2>
            <p class="page-subtitle">Check eligibility and documents, then record your findings before approving or rejecting.</p>
        </div>
    </div>
        <?php if ($message): ?><div class="ui-alert ui-alert-success" role="status"><?= e($message) ?></div><?php endif; ?>
        <section class="panel">
            <h3><?= e($app['firstname'] . ' ' . $app['lastname']) ?> — <?= e($app['aid_type']) ?></h3>
            <p>Reference: <strong><?= e($app['reference_no'] ?: ('Application #' . $id)) ?></strong></p>
            <form method="post">
                <input type="hidden" name="applicant_id" value="<?= $id ?>">
                <h3>Eligibility checklist</h3>
                <div class="assessment-grid">
                    <?php foreach ($checks as $check): ?>
                        <label>
                            <input type="checkbox" name="checks[]" value="<?= e($check) ?>" <?= in_array($check, $selected, true) ? 'checked' : '' ?>>
                            <?= e($check) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="field">
                    <label>Document verification</label>
                    <select name="document_verification">
                        <?php foreach (['Pending', 'Verified', 'Incomplete', 'Invalid'] as $value): ?>
                            <option value="<?= e($value) ?>" <?= $app['document_verification'] === $value ? 'selected' : '' ?>><?= e($value) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Assessment remarks</label>
                    <textarea name="assessment_remarks" rows="5" placeholder="Enter assessment findings or reasons for rejection"><?= e($app['assessment_remarks'] ?? '') ?></textarea>
                </div>
                <div class="form-actions">
                    <a class="ui-btn ui-btn-outline" href="application_view.php?id=<?= (int)$id ?>">Cancel</a>
                    <button class="ui-btn" type="submit">Save Assessment</button>
                </div>
            </form>
        </section>
    </main>
</div>
</body>
</html>
