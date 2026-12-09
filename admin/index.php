
<?php
    require_once __DIR__ . "/auth.php";
    require_once "../dbconn.php";
    require_once "../classes/worker.php";

    $conn = new Worker($pdo);
    $rows = $conn -> fetch_data();
    $totalWorkers = $conn -> count_workers();

    $roleSummary = [];
    foreach ($rows as $row) {
        $position = $row['position'];

        if (!isset($roleSummary[$position])) {
            $roleSummary[$position] = 0;
        }

        $roleSummary[$position]++;
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Admin Dashboard</title>
    <link rel="stylesheet" href="../theme.css">
    <script src="sidebar.js" defer></script>
	<script src="../assets/ui.js" defer></script>
</head>

<body>

<div class="dashboard">

    <input type="checkbox" id="sidebar-toggle" class="sidebar-toggle">
    <label for="sidebar-toggle" class="hamburger">☰</label>

    <aside class="sidebar">

        <h3>Honeymoon Holyghost Barangay</h3>

        <a href="index.php" class="active">Dashboard</a>
        <a href="add_worker.php">Add Worker</a>
        <a href="logout.php">Logout</a>

    </aside>

    <main class="main-content">
<div class="topbar">
        <div>
            <h2>Admin Dashboard</h2>
            <p class="page-subtitle">Manage barangay worker accounts and their positions.</p>
        </div>
        <div class="topbar-actions"><a href="add_worker.php" class="ui-btn">Add Worker</a></div>
    </div>

        <div class="stats-container">
            <div class="stat-card">
                <p>Total Workers</p>

                <h1>
                    <?php echo (int)($totalWorkers['total'] ?? 0); ?>
                </h1>
            </div>

            <div class="stat-card" id="benefits">
                <p>Worker Roles</p>

                <h1>
                    <?php echo count($roleSummary); ?>
                </h1>
            </div>
        </div>

        <div class="content-grid">
            <section class="panel" id="applicants">

                <div class="panel-header">
                    <h3>Worker List</h3>
                </div>

                <div class="table-wrapper compact">

                    <table class="applicant-table">

                        <thead>
                            <tr>
                                <th>Worker</th>
                                <th>Contact</th>
                                <th>Position</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach($rows as $row){ ?>

                                <tr>
                                    <td>
                                        <span class="cell-main"><?php echo htmlspecialchars(trim($row['firstname'] . ' ' . $row['lastname'])); ?></span>
                                        <span class="cell-sub"><?php echo htmlspecialchars($row['email']); ?></span>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars((string)$row['contact']) ?: '<span class="muted">—</span>'; ?>
                                        <?php if (!empty($row['address'])) { ?><span class="cell-sub"><?php echo htmlspecialchars($row['address']); ?></span><?php } ?>
                                    </td>

                                    <td>
                                        <?php if (!empty($row['position'])) { ?>
                                            <span class="benefit-badge"><?php echo htmlspecialchars($row['position']); ?></span>
                                        <?php } else { ?>
                                            <span class="muted">Not set</span>
                                        <?php } ?>
                                    </td>

                                    <td class="col-actions">
                                        <div class="table-actions">
                                            <a href="update.php?id=<?php echo urlencode((string)(int)$row['user_id']); ?>" class="ui-btn ui-btn-sm ui-btn-outline">Edit</a>
                                            <a href="delete.php?id=<?php echo urlencode((string)(int)$row['user_id']); ?>"
                                               class="ui-btn ui-btn-sm ui-btn-outline ui-btn-danger"
                                               onclick="return confirm('Are you sure you want to delete this worker?');">Delete</a>
                                        </div>
                                    </td>
                                </tr>

                            <?php } ?>

                            <?php if(empty($rows)){ ?>

                                <tr>
                                    <td colspan="4" class="empty-message">
                                        No workers found.
                                    </td>
                                </tr>

                            <?php } ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <section class="panel">

                <h3>Roles Overview</h3>

                <div class="recent-list">

                    <?php if(!empty($roleSummary)){ ?>

                        <?php foreach($roleSummary as $role => $count){ ?>

                            <div class="recent-item">
                                <strong>
                                    <?php echo htmlspecialchars($role, ENT_QUOTES, 'UTF-8'); ?>
                                </strong>

                                <small>
                                    <?php echo htmlspecialchars((string)$count, ENT_QUOTES, 'UTF-8'); ?> assigned worker(s)
                                </small>

                                <br>

                                <span class="benefit-badge">
                                    <?php echo htmlspecialchars((string)$count, ENT_QUOTES, 'UTF-8'); ?> Staff
                                </span>
                            </div>

                        <?php } ?>

                    <?php } else { ?>

                        <p class="empty-message">
                            No worker roles available.
                        </p>

                    <?php } ?>

                </div>

            </section>

        </div>
    </main>

</div>

</body>
</html>
