<?php
require_once __DIR__ . '/auth.php';
$activePage = $activePage ?? '';
$navigation = [
    'dashboard' => ['index.php', 'Dashboard'],
    'residents' => ['resident_management.php', 'Manage Residents'],
    'applications' => ['manage_applications.php', 'Manage Applications'],
    'programs' => ['manage_programs.php', 'Manage Programs'],
    'beneficiaries' => ['beneficiaries.php', 'Beneficiaries'],
    'households' => ['households.php', 'Household Registry'],
    'budget' => ['budget.php', 'Budget Monitoring'],
    'distributions' => ['distributions.php', 'Distributions'],
    'reports' => ['reports.php', 'Reports'],
    'certificates' => ['certificates.php', 'Certificate Requests'],
    'certificate_reports' => ['certificate_reports.php', 'Certificate Reports'],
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
