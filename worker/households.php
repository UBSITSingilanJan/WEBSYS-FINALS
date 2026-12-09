<?php
session_start();
require_once __DIR__ . '/auth.php';
if (!isset($_SESSION['user_id'], $_SESSION['role']) || $_SESSION['role'] !== 'worker') {
    header('Location: ../index.php');
    exit;
}
require_once '../dbconn.php';

function e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['household_csrf'])) {
    $_SESSION['household_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['household_csrf'];
$error = '';
$flash = $_SESSION['household_flash'] ?? '';
unset($_SESSION['household_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $head = trim($_POST['household_head'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $barangay = trim($_POST['barangay'] ?? '');
    $tenure = (string)($_POST['tenure_status'] ?? '');
    $landlordName = trim($_POST['landlord_name'] ?? '');
    $landlordContact = trim($_POST['landlord_contact'] ?? '');
    $size = filter_var($_POST['household_size'] ?? null, FILTER_VALIDATE_INT);
    $income = (string)($_POST['monthly_household_income'] ?? '');
    $emergencyName = trim($_POST['emergency_contact_name'] ?? '');
    $emergencyNumber = trim($_POST['emergency_contact_number'] ?? '');
    $notes = trim($_POST['vulnerability_notes'] ?? '');
    $members = trim($_POST['members'] ?? '');

    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif ($head === '' || $address === '' || $barangay === '') {
        $error = 'Enter the household head, barangay and complete address.';
    } elseif (!in_array($tenure, ['Owner', 'Tenant'], true)) {
        $error = 'Choose whether the household owns or rents the home.';
    } elseif ($tenure === 'Tenant' && $landlordName === '') {
        $error = 'Enter the landlord or property owner for a tenant household.';
    } elseif ($landlordContact !== '' && !preg_match('/^[0-9]{11}$/', $landlordContact)) {
        $error = 'Enter the landlord contact number using 11 digits.';
    } elseif (!$size || $size < 1 || $size > 99) {
        $error = 'Enter the number of household members (1 to 99).';
    } elseif ($income !== '' && (!is_numeric($income) || (float)$income < 0)) {
        $error = 'Enter a valid monthly household income.';
    } elseif ($emergencyNumber !== '' && !preg_match('/^[0-9]{11}$/', $emergencyNumber)) {
        $error = 'Enter the emergency contact number using 11 digits.';
    } else {
        $code = 'HH-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare(
                'INSERT INTO household_record (household_code, household_head, address, barangay, tenure_status, landlord_name, landlord_contact,
                    household_size, emergency_contact_name, emergency_contact_number, monthly_household_income, vulnerability_notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $isTenant = $tenure === 'Tenant';
            $q->execute([
                $code, $head, $address, $barangay, $tenure,
                $isTenant ? $landlordName : null, $isTenant && $landlordContact !== '' ? $landlordContact : null,
                $size, $emergencyName ?: null, $emergencyNumber ?: null, $income === '' ? null : $income, $notes ?: null,
                (int)$_SESSION['user_id'],
            ]);
            $hid = (int)$pdo->lastInsertId();
            $mi = $pdo->prepare('INSERT INTO household_member (household_id, member_name, relationship_to_head) VALUES (?, ?, ?)');
            foreach (preg_split('/\r\n|\r|\n/', $members) as $line) {
                $line = trim($line);
                if ($line !== '') {
                    $parts = array_map('trim', explode('|', $line, 2));
                    $mi->execute([$hid, mb_substr($parts[0], 0, 150), isset($parts[1]) && $parts[1] !== '' ? mb_substr($parts[1], 0, 80) : null]);
                }
            }
            $pdo->commit();
            $_SESSION['household_flash'] = 'Household ' . $code . ' was registered.';
            header('Location: households.php?id=' . $hid);
            exit;
        } catch (Throwable $exception) {
            $pdo->rollBack();
            error_log('Household save failed: ' . $exception->getMessage());
            $error = 'Unable to save the household record. Please try again.';
        }
    }
}

$detailId = (int)filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$view = $detailId > 0 ? 'detail' : ((($_GET['view'] ?? '') === 'new' || $error !== '') ? 'new' : 'list');
$search = trim((string)($_GET['q'] ?? ''));
$tenureFilter = in_array($_GET['tenure'] ?? '', ['Owner', 'Tenant'], true) ? $_GET['tenure'] : 'All';

$rows = $pdo->query(
    'SELECT h.*, COUNT(m.household_member_id) AS recorded_members
     FROM household_record h
     LEFT JOIN household_member m ON m.household_id = h.household_id
     GROUP BY h.household_id
     ORDER BY h.created_at DESC'
)->fetchAll(PDO::FETCH_ASSOC);
$counts = ['All' => count($rows), 'Owner' => 0, 'Tenant' => 0];
foreach ($rows as $row) {
    if (isset($counts[$row['tenure_status'] ?? ''])) {
        $counts[$row['tenure_status']]++;
    }
}
$listRows = array_values(array_filter($rows, static function ($row) use ($search, $tenureFilter) {
    if ($tenureFilter !== 'All' && ($row['tenure_status'] ?? '') !== $tenureFilter) {
        return false;
    }
    if ($search === '') {
        return true;
    }
    $haystack = implode(' ', [$row['household_code'], $row['household_head'], $row['address'], $row['barangay'], $row['landlord_name'] ?? '']);
    return mb_stripos($haystack, $search, 0, 'UTF-8') !== false;
}));

$detail = null;
$detailMembers = [];
if ($view === 'detail') {
    foreach ($rows as $row) {
        if ((int)$row['household_id'] === $detailId) {
            $detail = $row;
        }
    }
    if (!$detail) {
        header('Location: households.php');
        exit;
    }
    $memberQuery = $pdo->prepare('SELECT member_name, relationship_to_head, age FROM household_member WHERE household_id = ? ORDER BY household_member_id');
    $memberQuery->execute([$detailId]);
    $detailMembers = $memberQuery->fetchAll(PDO::FETCH_ASSOC);
}
$old = static fn($key, $default = '') => e($_POST[$key] ?? $default);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Household Registry</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'households'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">
            <div>
                <?php if ($view === 'detail'): ?><nav class="breadcrumb"><a href="households.php"><i data-icon="arrowLeft"></i>Household Registry</a></nav><?php endif; ?>
                <h2><?= $view === 'detail' ? e($detail['household_head']) . ' Household' : 'Household Registry' ?></h2>
                <p class="page-subtitle"><?= $view === 'detail' ? e($detail['household_code']) . ' · registered ' . e(date('M j, Y', strtotime($detail['created_at']))) : 'Register households and record whether they own or rent their home.' ?></p>
            </div>
            <?php if ($view === 'list'): ?>
                <div class="topbar-actions"><a class="ui-btn" href="households.php?view=new">Register Household</a></div>
            <?php endif; ?>
        </div>

        <?php if ($flash !== ''): ?><div class="ui-alert ui-alert-success" role="status"><?= e($flash) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="ui-alert ui-alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

        <?php if ($view !== 'detail'): ?>
            <nav class="page-tabs" aria-label="Household sections">
                <a href="households.php" class="<?= $view === 'list' ? 'is-active' : '' ?>"><i data-icon="list"></i>Registered Households <span class="tab-count"><?= (int)$counts['All'] ?></span></a>
                <a href="households.php?view=new" class="<?= $view === 'new' ? 'is-active' : '' ?>"><i data-icon="plus"></i>Register Household</a>
            </nav>
        <?php endif; ?>

        <?php if ($view === 'list'): ?>
            <section class="panel">
                <div class="toolbar">
                    <form method="get" class="search-form">
                        <?php if ($tenureFilter !== 'All'): ?><input type="hidden" name="tenure" value="<?= e($tenureFilter) ?>"><?php endif; ?>
                        <input class="search-input" type="search" name="q" value="<?= e($search) ?>" placeholder="Search code, head, address or landlord…">
                        <button class="search-btn" type="submit">Search</button>
                        <?php if ($search !== ''): ?><a class="search-clear" href="households.php<?= $tenureFilter !== 'All' ? '?tenure=' . e($tenureFilter) : '' ?>">Clear</a><?php endif; ?>
                    </form>
                    <div class="chip-group" role="group" aria-label="Filter by tenure">
                        <?php foreach ($counts as $key => $count): ?>
                            <a class="chip<?= $tenureFilter === $key ? ' is-active' : '' ?>" href="households.php?<?= $key !== 'All' ? 'tenure=' . e($key) : '' ?><?= $search !== '' ? '&amp;q=' . e(urlencode($search)) : '' ?>"><?= $key === 'Owner' ? 'Owners' : ($key === 'Tenant' ? 'Tenants' : 'All') ?> <span><?= (int)$count ?></span></a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="table-wrapper">
                    <table class="applicant-table">
                        <thead>
                        <tr>
                            <th scope="col">Household</th>
                            <th scope="col">Address</th>
                            <th scope="col">Tenure</th>
                            <th scope="col" class="col-num">Members</th>
                            <th scope="col" class="col-actions">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($listRows as $row): ?>
                            <tr>
                                <td><span class="cell-main"><?= e($row['household_head']) ?></span><span class="cell-sub"><?= e($row['household_code']) ?></span></td>
                                <td><?= e($row['address']) ?><span class="cell-sub"><?= e($row['barangay']) ?></span></td>
                                <td>
                                    <?php if (($row['tenure_status'] ?? '') === 'Tenant'): ?>
                                        <span class="status-badge status-pending">Tenant</span><span class="cell-sub">Landlord: <?= e($row['landlord_name'] ?: '—') ?></span>
                                    <?php elseif (($row['tenure_status'] ?? '') === 'Owner'): ?>
                                        <span class="status-badge status-approved">Owner</span>
                                    <?php else: ?>
                                        <span class="cell-sub">Not recorded</span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-num"><?= (int)$row['household_size'] ?></td>
                                <td class="col-actions"><div class="table-actions"><a class="ui-btn ui-btn-sm ui-btn-outline" href="households.php?id=<?= (int)$row['household_id'] ?>">View</a></div></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$listRows): ?>
                            <tr><td colspan="5" class="empty-message"><?= $rows ? 'No households match your search.' : 'No household records yet. Use Register Household to add one.' ?></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($view === 'new'): ?>
            <section class="panel">
                <div class="panel-header"><h3>Register Household</h3></div>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <div class="form-grid">
                        <label>Household head *<input name="household_head" maxlength="150" required value="<?= $old('household_head') ?>"></label>
                        <label>Barangay *<input name="barangay" maxlength="100" required value="<?= $old('barangay', 'Honeymoon-Holyghost') ?>"></label>
                        <label class="span-2">Complete address *<input name="address" maxlength="300" required placeholder="House no., street, purok" value="<?= $old('address') ?>"></label>
                        <label>Does the household own or rent the home? *
                            <select name="tenure_status" id="tenureStatus" required>
                                <option value="">Select one</option>
                                <option value="Owner" <?= ($_POST['tenure_status'] ?? '') === 'Owner' ? 'selected' : '' ?>>Owner (own or family home)</option>
                                <option value="Tenant" <?= ($_POST['tenure_status'] ?? '') === 'Tenant' ? 'selected' : '' ?>>Tenant (renting or boarding)</option>
                            </select>
                        </label>
                        <label>Number of household members *<input type="number" name="household_size" min="1" max="99" required value="<?= $old('household_size', '1') ?>"></label>
                    </div>
                    <fieldset class="form-fieldset" id="landlordFields" hidden>
                        <legend>Landlord / property owner</legend>
                        <div class="form-grid">
                            <label>Landlord name *<input name="landlord_name" id="landlordName" maxlength="150" value="<?= $old('landlord_name') ?>"></label>
                            <label>Landlord contact number<input name="landlord_contact" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" placeholder="09XXXXXXXXX" value="<?= $old('landlord_contact') ?>"></label>
                        </div>
                    </fieldset>
                    <div class="form-grid">
                        <label>Emergency contact name<input name="emergency_contact_name" maxlength="150" value="<?= $old('emergency_contact_name') ?>"></label>
                        <label>Emergency contact number<input name="emergency_contact_number" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" placeholder="09XXXXXXXXX" value="<?= $old('emergency_contact_number') ?>"></label>
                        <label>Monthly household income (₱)<input type="number" name="monthly_household_income" min="0" step="0.01" value="<?= $old('monthly_household_income') ?>"></label>
                        <label>Vulnerability notes<input name="vulnerability_notes" maxlength="500" placeholder="e.g. PWD member, senior citizen" value="<?= $old('vulnerability_notes') ?>"></label>
                        <label class="span-2">Household members <span class="form-hint">One per line, written as Name | Relationship</span>
                            <textarea name="members" rows="3" placeholder="Maria Dela Cruz | Spouse"><?= $old('members') ?></textarea>
                        </label>
                    </div>
                    <div class="form-actions">
                        <a class="ui-btn ui-btn-outline" href="households.php">Cancel</a>
                        <button type="submit" class="ui-btn">Save Household</button>
                    </div>
                </form>
            </section>

        <?php else: ?>
            <div class="detail-grid">
                <section class="panel">
                    <div class="panel-header"><h3>Household Details</h3></div>
                    <dl class="detail-list">
                        <dt>Household head</dt><dd><?= e($detail['household_head']) ?></dd>
                        <dt>Address</dt><dd><?= e($detail['address']) ?>, <?= e($detail['barangay']) ?></dd>
                        <dt>Tenure</dt><dd><?= e($detail['tenure_status'] ?: 'Not recorded') ?></dd>
                        <?php if (($detail['tenure_status'] ?? '') === 'Tenant'): ?>
                            <dt>Landlord</dt><dd><?= e($detail['landlord_name'] ?: '—') ?><?php if ($detail['landlord_contact']): ?><span class="cell-sub"><?= e($detail['landlord_contact']) ?></span><?php endif; ?></dd>
                        <?php endif; ?>
                        <dt>Members</dt><dd><?= (int)$detail['household_size'] ?> (<?= (int)$detail['recorded_members'] ?> listed)</dd>
                        <dt>Monthly income</dt><dd><?= $detail['monthly_household_income'] === null ? '—' : '₱' . number_format((float)$detail['monthly_household_income'], 2) ?></dd>
                        <dt>Emergency contact</dt><dd><?= e($detail['emergency_contact_name'] ?: '—') ?><?php if ($detail['emergency_contact_number']): ?><span class="cell-sub"><?= e($detail['emergency_contact_number']) ?></span><?php endif; ?></dd>
                        <dt>Vulnerability notes</dt><dd><?= e($detail['vulnerability_notes'] ?: '—') ?></dd>
                    </dl>
                </section>
                <section class="panel">
                    <div class="panel-header"><h3>Listed Members</h3></div>
                    <?php if (!$detailMembers): ?>
                        <p class="empty-message">No members were listed.</p>
                    <?php else: ?>
                        <ul class="detail-members">
                            <?php foreach ($detailMembers as $member): ?>
                                <li><span class="cell-main"><?= e($member['member_name']) ?></span><span class="cell-sub"><?= e($member['relationship_to_head'] ?: 'Relationship not given') ?><?= $member['age'] !== null ? ' · ' . (int)$member['age'] . ' yrs' : '' ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </div>
        <?php endif; ?>
    </main>
</div>
<script>
(function () {
    var tenure = document.getElementById('tenureStatus');
    if (!tenure) { return; }
    var box = document.getElementById('landlordFields');
    var name = document.getElementById('landlordName');
    function update() {
        var isTenant = tenure.value === 'Tenant';
        box.hidden = !isTenant;
        name.required = isTenant;
    }
    tenure.addEventListener('change', update);
    update();
})();
</script>
</body>
</html>
