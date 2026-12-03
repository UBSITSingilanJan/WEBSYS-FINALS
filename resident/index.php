
<?php
session_start();
require_once __DIR__ . "/auth.php";

require_once "../dbconn.php";
require_once "../classes/applicant.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit();
}

if (!empty($_SESSION['must_change_password'])) {
    header("Location: change_password.php");
    exit();
}

$passwordChangedNotice = $_SESSION['password_changed_notice'] ?? '';
unset($_SESSION['password_changed_notice']);

$conn = new Applicant($pdo);

$applications = $conn->fetch_resident_applications($_SESSION['user_id']);
$summaryStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS applied_programs,
        COALESCE(SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END), 0) AS approved_programs,
        (SELECT COUNT(*) FROM assistance_program WHERE status = 'Active') AS active_programs
     FROM application
     WHERE user_id = :user_id"
);
$summaryStmt->execute([
    ':user_id' => (int)$_SESSION['user_id'],
]);
$programSummary = $summaryStmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Resident Dashboard</title>

    <link rel="stylesheet" href="../theme.css">
</head>

<body>

<div class="dashboard">

    <input type="checkbox" id="sidebar-toggle" class="sidebar-toggle">
    <label for="sidebar-toggle" class="hamburger">☰</label>

    <aside class="sidebar">

        <h3>Honeymoon Holyghost Barangay</h3>

        <a href="index.php" class="active">My Dashboard</a>
        <a href="profile.php">My Profile</a>
        <a href="programs.php">Programs</a>
        <a href="../application/index.php">Apply Now</a>
        <a href="certificates.php">Certificates / Clearance</a>
        <a href="logout.php">Logout</a>

    </aside>

    <main class="main-content">

        <div class="topbar">
            <h2>My Aid Application</h2>
        </div>

        <?php if ($passwordChangedNotice !== ''): ?>
            <div class="alert-message" role="status">
                <?= htmlspecialchars($passwordChangedNotice, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <div class="stats-container">
            <section class="stat-card">
                <p>Total Applied Programs</p>
                <h1><?php echo (int)$programSummary['applied_programs']; ?></h1>
            </section>

            <section class="stat-card">
                <p>Total Active Programs</p>
                <h1><?php echo (int)$programSummary['active_programs']; ?></h1>
            </section>

            <section class="stat-card">
                <p>Approved Programs</p>
                <h1><?php echo (int)$programSummary['approved_programs']; ?></h1>
            </section>
        </div>

        <div class="resident-dashboard-content">

            <section class="resident-dashboard">

                <div class="resident-dashboard-list">

                <?php if (!empty($applications)) { ?>

                    <?php foreach ($applications as $application) { ?>

                        <?php
                        $status = strtolower($application['status']);

                        if ($status == "pending") {
                            $statusClass = "pending";
                        } elseif ($status == "approved") {
                            $statusClass = "approved";
                        } elseif ($status == "rejected") {
                            $statusClass = "rejected";
                        } else {
                            $statusClass = "unknown";
                        }
                        ?>

                        <div class="application-item">

                            <h4>
                                <?php
                                echo htmlspecialchars($application['aid_type']);
                                ?>
                            </h4>

                            <p>
                                Applicant:
                                <?php
                                echo htmlspecialchars(
                                    $application['firstname'] . " " .
                                    $application['lastname']
                                );
                                ?>
                            </p>

                            <p>
                                Email:
                                <?php
                                echo htmlspecialchars($application['email']);
                                ?>
                            </p>
                            <p>Reference Number: <strong><?php echo htmlspecialchars($application['reference_no'] ?? ('Application #' . $application['applicant_id'])); ?></strong></p>
                            <p>Document Verification: <?php echo htmlspecialchars($application['document_verification'] ?? 'Pending'); ?></p>
                            <?php if (!empty($application['assessment_remarks'])): ?><p>Assessment Remarks: <?php echo htmlspecialchars($application['assessment_remarks']); ?></p><?php endif; ?>

                            <p>Application Status:</p>

                            <span class="status-badge <?php echo htmlspecialchars($statusClass, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php
                                echo htmlspecialchars($application['status']);
                                ?>
                            </span>

                        </div>

                    <?php } ?>

                <?php } else { ?>

                    <div class="empty-message">

                        You haven't submitted any applications yet.

                        <br><br>

                        <a href="../application/index.php" class="btn-primary">
                            Apply Now
                        </a>

                    </div>

                <?php } ?>
                </div>

            </section>

        </div>

    </main>

</div>

</body>
</html>
