<?php
$activePage = $activePage ?? '';
$navigation = [
    'dashboard' => ['index.php', 'My Dashboard'],
    'profile' => ['profile.php', 'My Profile'],
    'programs' => ['programs.php', 'Programs'],
    'application' => ['../application/index.php', 'Apply Now'],
    'complaints' => ['report_complaint.php', 'Report a Complaint'],
    'certificates' => ['certificates.php', 'Certificates / Clearance'],
    'logout' => ['logout.php', 'Logout'],
];
?>
<input type="checkbox" id="sidebar-toggle" class="sidebar-toggle">
<label for="sidebar-toggle" class="hamburger" aria-label="Toggle navigation">☰</label>
<aside class="sidebar">
    <h3>Honeymoon Holyghost Barangay</h3>
    <?php foreach ($navigation as $page => $item): ?>
        <a href="<?php echo htmlspecialchars($item[0], ENT_QUOTES, 'UTF-8'); ?>"<?php echo $activePage === $page ? ' class="active"' : ''; ?>>
            <?php echo htmlspecialchars($item[1], ENT_QUOTES, 'UTF-8'); ?>
        </a>
    <?php endforeach; ?>
</aside>
