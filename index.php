<?php
session_start();
require_once __DIR__ . '/dbconn.php';
require_once __DIR__ . '/includes/announcements_feed.php';
$publicAnnouncements = active_announcements($pdo, true, 3);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b3d6b">
    <title>Barangay Services Portal</title>
    <link rel="stylesheet" href="theme.css?v=<?= filemtime(__DIR__ . '/theme.css') ?>">
</head>
<body class="portal-page">
    <header class="portal-header">
        <a class="portal-brand" href="index.php">
            <img src="logo.jpg" alt="">
            <span>
                <strong>Honeymoon Holyghost Barangay</strong>
                <span>Services Portal</span>
            </span>
        </a>
    </header>

    <main class="portal-main">
        <div class="portal-layout">
            <section class="welcome-copy" aria-labelledby="welcome-heading">
                <p class="section-label">Barangay Services</p>
                <h1 id="welcome-heading">Welcome to your barangay portal</h1>
                <p class="welcome-description">
                    Sign in to manage your resident profile, submit assistance applications,
                    and check for updates from the barangay.
                </p>

                <div class="service-list" aria-label="Portal services">
                    <div class="service-item">
                        <strong>Resident profile</strong>
                        <p>Review your contact and household information.</p>
                    </div>
                    <div class="service-item">
                        <strong>Assistance applications</strong>
                        <p>View programs and send an application online.</p>
                    </div>
                    <div class="service-item">
                        <strong>Application updates</strong>
                        <p>Follow the status of your submitted requests.</p>
                    </div>
                </div>

                <?php if ($publicAnnouncements): ?>
                    <div class="portal-announcements" aria-label="Barangay announcements">
                        <p class="section-label">Barangay Announcements</p>
                        <?php render_announcements($publicAnnouncements); ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="sign-in-card" id="sign-in" aria-labelledby="sign-in-heading">
                <h2 id="sign-in-heading">Sign in to your account</h2>
                <p class="sign-in-intro">Use the email address and password registered with the barangay.</p>

                <form method="post" action="login.php">
                    <div class="sign-in-field">
                        <label for="email">Email address</label>
                        <input type="email" id="email" name="email" placeholder="name@example.com" autocomplete="username" required>
                    </div>
                    <div class="sign-in-field">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                    </div>
                    <button type="submit" name="login_btn" class="sign-in-button">Sign in</button>
                </form>

                <p class="access-note">Need an account or help signing in? Please contact barangay staff.</p>
            </section>
        </div>
    </main>

    <footer class="portal-footer">Honeymoon Holyghost Barangay</footer>
</body>
</html>
