<?php
require_once __DIR__ . '/auth.php';
$activePage = $activePage ?? '';
$navigation = [
    'dashboard' => ['index.php', 'Dashboard', '<path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/>'],
    'residents' => ['resident_management.php', 'Manage Residents', '<circle cx="9" cy="8" r="3"/><path d="M3.5 20v-1.5a5.5 5.5 0 0 1 11 0V20zM16 5.5a3 3 0 0 1 0 5.8M18 15a4.5 4.5 0 0 1 2.5 4v1"/>'],
    'applications' => ['manage_applications.php', 'Manage Applications', '<path d="M6 3.5h8l4 4V20H6zM14 3.5v4h4M9 12h6M9 15.5h6"/>'],
    'programs' => ['manage_programs.php', 'Manage Programs', '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v17H6.5A2.5 2.5 0 0 0 4 22zM4 5.5V22M8 7h8M8 10.5h7"/>'],
    'beneficiaries' => ['beneficiaries.php', 'Beneficiaries', '<circle cx="9" cy="8" r="3"/><path d="M3.5 20v-1.5a5.5 5.5 0 0 1 11 0V20zM16 8h5M18.5 5.5v5"/>'],
    'households' => ['households.php', 'Household Registry', '<path d="m3 10 9-7 9 7v10H3zM9 20v-6h6v6"/>'],
    'distributions' => ['distributions.php', 'Distributions', '<rect x="3.5" y="5" width="17" height="16" rx="2"/><path d="M7.5 3v4M16.5 3v4M3.5 10h17M8 14h3M8 17h7"/>'],
    'reports' => ['reports.php', 'Reports', '<path d="M4 20V11h4v9M10 20V4h4v16M16 20v-7h4v7"/>'],
    'certificates' => ['certificates.php', 'Certificate Requests', '<path d="M6 3.5h8l4 4V20H6zM14 3.5v4h4M9 12h6M9 15.5h4"/>'],
    'logout' => ['logout.php', 'Logout', '<path d="M10 4H5v16h5M14 8l4 4-4 4M8 12h10"/>'],
];
?>
<input type="checkbox" id="sidebar-toggle" class="sidebar-toggle">
<label for="sidebar-toggle" class="hamburger" aria-label="Toggle navigation">☰</label>
<aside class="sidebar">
    <h3>Honeymoon Holyghost Barangay</h3>
    <?php foreach ($navigation as $page => $item): ?>
        <a href="<?php echo htmlspecialchars($item[0], ENT_QUOTES, 'UTF-8'); ?>"<?php echo $activePage === $page ? ' class="active" aria-current="page"' : ''; ?>>
            <span class="sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><?php echo $item[2]; ?></svg></span>
            <span><?php echo htmlspecialchars($item[1], ENT_QUOTES, 'UTF-8'); ?></span>
        </a>
    <?php endforeach; ?>
</aside>
<script src="../search-highlight.js?v=<?= (int)filemtime(__DIR__ . '/../search-highlight.js') ?>"></script>
