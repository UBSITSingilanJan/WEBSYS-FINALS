<?php
$activePage = $activePage ?? '';
$navigation = [
    'dashboard' => ['index.php', 'My Dashboard', '<path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/>'],
    'profile' => ['profile.php', 'My Profile', '<circle cx="12" cy="8" r="3.5"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/>'],
    'programs' => ['programs.php', 'Programs', '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v17H6.5A2.5 2.5 0 0 0 4 22zM4 5.5V22M8 7h8M8 10.5h7"/>'],
    'application' => ['../application/index.php', 'Apply Now', '<path d="M6 3.5h8l4 4V20H6zM14 3.5v4h4M9 12h6M9 15.5h6"/>'],
    'certificates' => ['certificates.php', 'Certificates / Clearance', '<path d="M6 3.5h8l4 4V20H6zM14 3.5v4h4M9 12h6M9 15.5h4"/>'],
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
