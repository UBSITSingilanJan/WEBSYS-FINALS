
<?php
session_start();
require_once __DIR__ . '/auth.php';

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'worker'
) {
    header("Location: ../index.php");
    exit();
}

require_once "../dbconn.php";
require_once "../classes/application_manager.php";
require_once "../classes/resident.php";
require_once "../classes/resident_profile.php";
require_once "../classes/notification.php";
require_once "../classes/budget_monitor.php";

$manager = new ApplicationManager($pdo);
$residentManager = new Resident($pdo);


function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}


function redirect_page($openApplicantId = null) {

    $returnTo = $_POST['return_to'] ?? '';
    $postedApplicantId = filter_var($_POST['applicant_id'] ?? null, FILTER_VALIDATE_INT);

    if ($returnTo === 'view' && $postedApplicantId && $postedApplicantId > 0) {
        header("Location: application_view.php?id=" . (int)$postedApplicantId);
        exit();
    }

    $search = trim($_POST['q'] ?? $_GET['q'] ?? "");
    $params = [];

    if ($search !== "") {
        $params['q'] = $search;
    }

    if ($returnTo === 'link') {
        $params['view'] = 'link';
    }

    if ($openApplicantId !== null && $openApplicantId > 0) {
        header("Location: application_view.php?id=" . (int)$openApplicantId);
        exit();
    }

    $query = !empty($params)
        ? "?" . http_build_query($params)
        : "";

    header("Location: manage_applications.php" . $query);
    exit();
}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? "";

    $applicant_id = filter_var(
        $_POST['applicant_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$applicant_id || $applicant_id <= 0) {
        $_SESSION['flash'] = "Invalid applicant record.";
        redirect_page();
    }

    if ($action === "link_resident") {
        $resident_id = filter_var(
            $_POST['resident_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            !$resident_id ||
            $resident_id <= 0 ||
            !$manager->link_application_to_resident($applicant_id, $resident_id)
        ) {
            $_SESSION['flash'] = "Unable to link this application to that resident. Verify the record and account association.";
        } else {
            $_SESSION['flash'] = "Application linked to the resident profile.";
        }

        redirect_page();
    }

    
    if ($action === "update_status") {

        $status = $_POST['status'] ?? "";

        if (!in_array($status, ["Pending", "Approved", "Rejected"], true)) {

            $_SESSION['flash'] = "Invalid application status.";

        } else {

            if ($manager->update_status($applicant_id, $status)) {
                $_SESSION['flash'] = "Application status updated successfully.";
                $statusMessages = [
                    'Approved' => 'Your financial aid application was approved. Watch for the release schedule.',
                    'Rejected' => 'Your financial aid application was not approved. See the remarks or visit the barangay hall for details.',
                    'Pending' => 'Your financial aid application is back under review.',
                ];
                Notification::toApplicant($pdo, (int)$applicant_id, 'Application ' . $status, $statusMessages[$status]);
            } else {
                $_SESSION['flash'] = "Unable to update application status.";
            }
        }

        redirect_page();
    }

    
    if ($action === "record_release") {

        $amount = $_POST['amount'] ?? "";
        $release_date = $_POST['release_date'] ?? "";
        $remarks = trim($_POST['remarks'] ?? "");

        $result = $manager->record_release(
            $applicant_id,
            $amount,
            $release_date,
            $remarks,
            (int)$_SESSION['user_id']
        );

        $_SESSION['flash'] = $result['message'];
        if (!empty($result['success'])) {
            Notification::toApplicant($pdo, (int)$applicant_id, 'Assistance released',
                sprintf('PHP %s was recorded as released to you on %s.', number_format((float)$amount, 2), $release_date), 'Distribution');
            BudgetMonitor::alertAfterRelease($pdo, (int)$applicant_id);
        }

        
        redirect_page($applicant_id);
    }

    
    if ($action === "update_release") {

        $release_id = filter_var(
            $_POST['release_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $amount = $_POST['amount'] ?? "";
        $release_date = $_POST['release_date'] ?? "";
        $remarks = trim($_POST['remarks'] ?? "");

        if (!$release_id || $release_id <= 0) {

            $_SESSION['flash'] = "Invalid release record.";

        } else {

            $result = $manager->update_release(
                $release_id,
                $applicant_id,
                $amount,
                $release_date,
                $remarks,
                (int)$_SESSION['user_id']
            );

            $_SESSION['flash'] = $result['message'];
            if (!empty($result['success'])) {
                Notification::toApplicant($pdo, (int)$applicant_id, 'Release details updated',
                    sprintf('Your assistance release was updated: PHP %s on %s.', number_format((float)$amount, 2), $release_date), 'Distribution');
                BudgetMonitor::alertAfterRelease($pdo, (int)$applicant_id);
            }
        }

        
        redirect_page($applicant_id);
    }

    $_SESSION['flash'] = "Invalid action.";

    redirect_page();
}


$search = trim($_GET['q'] ?? "");

// Older links (for example from Beneficiaries) open the application detail page.
$legacyEditId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
if ($legacyEditId && $legacyEditId > 0) {
    header("Location: application_view.php?id=" . (int)$legacyEditId);
    exit();
}

$view = $_GET['view'] ?? 'list';
if (!in_array($view, ['list', 'link', 'releases'], true)) {
    $view = 'list';
}
$statusFilter = $_GET['status'] ?? 'All';
if (!in_array($statusFilter, ['All', 'Pending', 'Approved', 'Rejected'], true)) {
    $statusFilter = 'All';
}

$applicants = $manager->fetch_applications($search);
$unlinkedApplications = array_values(array_filter($applicants, function ($applicant) {
    return empty($applicant['resident_id']);
}));
$residentRecords = ($view === 'link' && $unlinkedApplications)
    ? $residentManager->fetch_data()
    : [];
$applicationDocuments = $manager->fetch_application_documents(
    array_column($applicants, 'applicant_id')
);
$releases = $view === 'releases' ? $manager->fetch_recent_releases() : [];
$counts = $manager->count_applications();

$visibleApplicants = $statusFilter === 'All'
    ? $applicants
    : array_values(array_filter($applicants, function ($applicant) use ($statusFilter) {
        return $applicant['status'] === $statusFilter;
    }));

$flash = $_SESSION['flash'] ?? "";
unset($_SESSION['flash']);

function list_url(array $overrides = []) {
    global $search, $statusFilter, $view;
    $params = array_merge(
        ['view' => $view, 'status' => $statusFilter, 'q' => $search],
        $overrides
    );
    $params = array_filter($params, function ($value, $key) {
        return !($value === '' || ($key === 'view' && $value === 'list') || ($key === 'status' && $value === 'All'));
    }, ARRAY_FILTER_USE_BOTH);
    return 'manage_applications.php' . ($params ? '?' . http_build_query($params) : '');
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Applications</title>
    <link rel="stylesheet" href="../theme.css?v=<?php echo (int)filemtime(__DIR__ . '/../theme.css'); ?>">
    <link rel="stylesheet" href="manage_applications.css?v=<?php echo filemtime(__DIR__ . '/manage_applications.css'); ?>">
</head>
<body>
<div class="dashboard">

    <?php $activePage = 'applications'; require __DIR__ . '/sidebar.php'; ?>

    <main class="main-content">

        <div class="topbar">
            <div>
                <h2>Manage Applications</h2>
                <p class="page-subtitle">Review applications, then open one to assess, update its status or record assistance.</p>
            </div>
        </div>

        <?php if ($flash !== "") { ?>
            <div class="alert-message" role="status"><?php echo e($flash); ?></div>
        <?php } ?>

        <div class="stats-container worker-stats">
            <div class="stat-card"><p>Total Applicants</p><h1><?php echo (int)($counts['total'] ?? 0); ?></h1></div>
            <div class="stat-card"><p>Pending</p><h1><?php echo (int)($counts['pending'] ?? 0); ?></h1></div>
            <div class="stat-card"><p>Approved</p><h1><?php echo (int)($counts['approved'] ?? 0); ?></h1></div>
            <div class="stat-card"><p>Rejected</p><h1><?php echo (int)($counts['rejected'] ?? 0); ?></h1></div>
        </div>

        <nav class="page-tabs" aria-label="Application sections">
            <a href="manage_applications.php" class="<?php echo $view === 'list' ? 'is-active' : ''; ?>"><i data-icon="clipboard"></i>Applications <span class="tab-count"><?php echo (int)($counts['total'] ?? 0); ?></span></a>
            <a href="manage_applications.php?view=link" class="<?php echo $view === 'link' ? 'is-active' : ''; ?>"><i data-icon="link"></i>Link to Resident <span class="tab-count"><?php echo count($unlinkedApplications); ?></span></a>
            <a href="manage_applications.php?view=releases" class="<?php echo $view === 'releases' ? 'is-active' : ''; ?>"><i data-icon="money"></i>Recent Releases</a>
        </nav>

        <?php if ($view === 'list') { ?>
        <section class="panel application-panel">
            <div class="panel-header">
                <h3>Applicant Records</h3>
                <span class="muted"><?php echo count($visibleApplicants); ?> shown</span>
            </div>

            <div class="toolbar">
                <form method="GET" class="search-form">
                    <?php if ($statusFilter !== 'All') { ?><input type="hidden" name="status" value="<?php echo e($statusFilter); ?>"><?php } ?>
                    <input type="search" name="q" class="search-input" placeholder="Search name, reference no. or program…" value="<?php echo e($search); ?>">
                    <button type="submit" class="search-btn">Search</button>
                    <?php if ($search !== "") { ?>
                        <a href="<?php echo e(list_url(['q' => ''])); ?>" class="search-clear">Clear</a>
                    <?php } ?>
                </form>
                <div class="chip-group" role="group" aria-label="Filter by status">
                    <?php foreach (['All' => 'total', 'Pending' => 'pending', 'Approved' => 'approved', 'Rejected' => 'rejected'] as $label => $countKey) { ?>
                        <a class="chip<?php echo $statusFilter === $label ? ' is-active' : ''; ?>" href="<?php echo e(list_url(['status' => $label])); ?>">
                            <?php echo e($label); ?> <span><?php echo (int)($counts[$countKey] ?? 0); ?></span>
                        </a>
                    <?php } ?>
                </div>
            </div>

            <div class="table-wrapper compact">
                <table class="applicant-table">
                    <colgroup>
                        <col style="width: 26%">
                        <col style="width: 17%">
                        <col style="width: 12%">
                        <col style="width: 15%">
                        <col style="width: 8%">
                        <col style="width: 10%">
                        <col style="width: 12%">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col">Applicant</th>
                            <th scope="col">Program</th>
                            <th scope="col">Applied</th>
                            <th scope="col">Residency</th>
                            <th scope="col">Docs</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="col-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($visibleApplicants as $applicant) { ?>
                        <?php
                        $documents = $applicationDocuments[(int)$applicant['applicant_id']] ?? [];
                        $eligibilityDate = ResidentProfile::aid_eligibility_date($applicant['move_in_date'] ?? null);
                        $isFullResident = $eligibilityDate !== null && $eligibilityDate <= new DateTimeImmutable('today');
                        $fullName = trim(preg_replace('/\s+/', ' ', $applicant['firstname'] . ' ' . $applicant['middlename'] . ' ' . $applicant['lastname']));
                        $applicationDate = $applicant['application_date'] ?? '';
                        ?>
                        <tr>
                            <td>
                                <span class="cell-main"><a href="application_view.php?id=<?php echo (int)$applicant['applicant_id']; ?>"><?php echo e($fullName); ?></a></span>
                                <span class="cell-sub"><?php echo e($applicant['reference_no'] ?? ('#' . $applicant['applicant_id'])); ?><?php if (empty($applicant['resident_id'])) { ?> · <span style="color: var(--danger)">Not linked</span><?php } ?></span>
                            </td>
                            <td><span class="benefit-badge"><?php echo e($applicant['aid_type']); ?></span></td>
                            <td><?php echo $applicationDate !== '' ? e(date('M j, Y', strtotime($applicationDate))) : '—'; ?></td>
                            <td>
                                <?php if ($eligibilityDate === null) { ?>
                                    <span class="muted">No move-in date</span>
                                <?php } elseif ($isFullResident) { ?>
                                    Full resident
                                <?php } else { ?>
                                    Under assessment
                                    <span class="cell-sub">Eligible <?php echo e($eligibilityDate->format('M j, Y')); ?></span>
                                <?php } ?>
                            </td>
                            <td class="col-num"><?php echo count($documents); ?></td>
                            <td><span class="status-badge status-<?php echo e(strtolower($applicant['status'])); ?>"><?php echo e($applicant['status']); ?></span></td>
                            <td class="col-actions">
                                <div class="table-actions">
                                    <a class="ui-btn ui-btn-sm" href="application_view.php?id=<?php echo (int)$applicant['applicant_id']; ?>">Manage</a>
                                </div>
                            </td>
                        </tr>
                    <?php } ?>
                    <?php if (empty($visibleApplicants)) { ?>
                        <tr><td colspan="7" class="empty-message"><?php echo $search !== '' ? 'No applicants match your search.' : 'No applicants found.'; ?></td></tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php } ?>

        <?php if ($view === 'link') { ?>
        <section class="panel">
            <div class="panel-header"><h3>Link an Application to a Resident Profile</h3></div>
            <?php if ($unlinkedApplications) { ?>
                <p class="muted" style="margin-bottom: 12px">These applications were filed without a resident profile. Link each one to the matching resident so aid history stays complete.</p>
                <form method="post" class="resident-link-form">
                    <input type="hidden" name="action" value="link_resident">
                    <input type="hidden" name="return_to" value="link">
                    <label>
                        Unlinked application
                        <select name="applicant_id" required>
                            <option value="">Select application</option>
                            <?php foreach ($unlinkedApplications as $unlinkedApplication) { ?>
                                <option value="<?php echo e($unlinkedApplication['applicant_id']); ?>">
                                    <?php echo e(($unlinkedApplication['reference_no'] ?: '#' . $unlinkedApplication['applicant_id']) . ' — ' . trim($unlinkedApplication['firstname'] . ' ' . $unlinkedApplication['lastname']) . ' (' . $unlinkedApplication['aid_type'] . ')'); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </label>
                    <label>
                        Existing resident
                        <select name="resident_id" required>
                            <option value="">Select resident</option>
                            <?php foreach ($residentRecords as $residentRecord) { ?>
                                <option value="<?php echo e($residentRecord['resident_id']); ?>">
                                    <?php echo e('#' . $residentRecord['resident_id'] . ' — ' . trim(($residentRecord['firstname'] ?? '') . ' ' . ($residentRecord['lastname'] ?? '')) . (!empty($residentRecord['contact']) ? ' — ' . $residentRecord['contact'] : '')); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </label>
                    <button type="submit">Link Application</button>
                </form>
            <?php } else { ?>
                <p class="empty-message">All applications are linked to a resident profile.</p>
            <?php } ?>
        </section>
        <?php } ?>

        <?php if ($view === 'releases') { ?>
        <section class="panel release-history-panel">
            <div class="panel-header"><h3>Recent Assistance Releases</h3></div>
            <div class="table-wrapper compact">
                <table class="applicant-table">
                    <thead>
                        <tr>
                            <th>Beneficiary</th>
                            <th class="col-num">Amount</th>
                            <th>Release Date</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($releases as $release) { ?>
                        <tr>
                            <td>
                                <span class="cell-main"><?php echo e($release['firstname'] . " " . $release['lastname']); ?></span>
                                <span class="cell-sub"><?php echo e($release['aid_type']); ?></span>
                            </td>
                            <td class="amount-cell col-num">₱<?php echo number_format((float)$release['amount'], 2); ?></td>
                            <td><?php echo e(date('M j, Y', strtotime($release['release_date']))); ?></td>
                            <td><?php echo e($release['remarks'] ?: "—"); ?></td>
                        </tr>
                    <?php } ?>
                    <?php if (empty($releases)) { ?>
                        <tr><td colspan="4" class="empty-message">No assistance releases recorded yet.</td></tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php } ?>

    </main>
</div>
</body>
</html>
