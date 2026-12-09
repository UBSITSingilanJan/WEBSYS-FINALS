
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
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
    <script src="sidebar.js" defer></script>
</head>

<body>

<div class="dashboard">

    <input type="checkbox" id="sidebar-toggle" class="sidebar-toggle">
    <label for="sidebar-toggle" class="hamburger" aria-label="Toggle navigation">☰</label>

    <aside class="sidebar">

        <h3>Honeymoon Holyghost Barangay</h3>

        <a href="index.php" class="active" aria-current="page">
            <span class="sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/></svg></span>
            <span>Dashboard</span>
        </a>
        <a href="add_worker.php">
            <span class="sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3.5 20v-1.5a5.5 5.5 0 0 1 11 0V20zM18 8v6M15 11h6"/></svg></span>
            <span>Add Worker</span>
        </a>
        <a href="logout.php">
            <span class="sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 4H5v16h5M14 8l4 4-4 4M8 12h10"/></svg></span>
            <span>Logout</span>
        </a>

    </aside>

    <main class="main-content">
        <div class="topbar">

            <h2>Admin Dashboard</h2>
            <a href="add_worker.php" class="search-clear">+ Add Worker</a>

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

                <div class="table-wrapper">

                    <table class="applicant-table">

                        <thead>
                            <tr>
                                <th>Firstname</th>
                                <th>Lastname</th>
                                <th>Email</th>
                                <th>Contact Number</th>
                                <th>Address</th>
                                <th>Position</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach($rows as $row){ ?>

                                <tr>
                                    <td>
                                        <?php echo htmlspecialchars($row['firstname']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($row['lastname']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($row['email']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($row['contact']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($row['address']); ?>
                                    </td>

                                    <td>
                                        <span class="benefit-badge">
                                            <?php echo htmlspecialchars($row['position']); ?>
                                        </span>
                                    </td>

                                    <td class="record-actions">
                                        <a href="update.php?id=<?php echo urlencode((string)(int)$row['user_id']); ?>"
                                           class="open-record-btn">
                                            Update
                                        </a>

                                        <a href="delete.php?id=<?php echo urlencode((string)(int)$row['user_id']); ?>"
                                           class="open-record-btn btn-danger"
                                           onclick="return confirm('Are you sure you want to delete this worker?');">
                                            <svg aria-hidden="true" viewBox="0 0 24 24">
                                                <path d="M4 7h16M9 7V4h6v3M7 7l1 14h8l1-14M10 11v6M14 11v6"></path>
                                            </svg>
                                            <span>Delete</span>
                                        </a>
                                    </td>
                                </tr>

                            <?php } ?>

                            <?php if(empty($rows)){ ?>

                                <tr>
                                    <td colspan="7" class="empty-message">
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
<script src="../search-highlight.js?v=<?= (int)filemtime(__DIR__ . '/../search-highlight.js') ?>"></script>
</body>
</html>
