<?php
session_start();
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
                        <svg class="service-item-icon" aria-hidden="true" viewBox="0 0 24 24">
                            <circle cx="12" cy="8" r="3.5"></circle>
                            <path d="M4.5 21a7.5 7.5 0 0 1 15 0"></path>
                        </svg>
                        <strong>Resident profile</strong>
                        <p>Review your contact and household information.</p>
                    </div>
                    <div class="service-item">
                        <svg class="service-item-icon" aria-hidden="true" viewBox="0 0 24 24">
                            <path d="M6 3.5h8l4 4V20H6z"></path>
                            <path d="M14 3.5v4h4M9 12h6M9 15.5h6"></path>
                        </svg>
                        <strong>Assistance applications</strong>
                        <p>View programs and send an application online.</p>
                    </div>
                    <div class="service-item">
                        <svg class="service-item-icon" aria-hidden="true" viewBox="0 0 24 24">
                            <circle cx="12" cy="12" r="9"></circle>
                            <path d="m8 12 2.5 2.5L16 9"></path>
                        </svg>
                        <strong>Application updates</strong>
                        <p>Follow the status of your submitted requests.</p>
                    </div>
                </div>
            </section>

            <section class="sign-in-card" id="sign-in" aria-labelledby="sign-in-heading">
                <h2 id="sign-in-heading">
                    <span class="sign-in-heading-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M12 3 19 6v5c0 4.5-2.9 7.6-7 10-4.1-2.4-7-5.5-7-10V6z"></path>
                            <path d="m9.5 12 1.7 1.7 3.5-3.5"></path>
                        </svg>
                    </span>
                    <span>Sign in to your account</span>
                </h2>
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
