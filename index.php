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
    <link rel="stylesheet" href="theme.css">
    <style>
        body.portal-page {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background: var(--bg);
        }

        .portal-header {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 20px;
            padding: 15px max(24px, calc((100% - 1200px) / 2));
            border-bottom: 1px solid var(--border);
            background: var(--surface);
            box-shadow: 0 3px 14px rgba(26, 42, 36, 0.035);
        }

        .portal-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--text);
            text-decoration: none;
        }

        .portal-brand img {
            width: 48px;
            height: 48px;
            padding: 2px;
            object-fit: contain;
            border: 1px solid var(--border);
            border-radius: 50%;
            background: var(--surface);
        }

        .portal-brand strong,
        .portal-brand span {
            display: block;
        }

        .portal-brand strong {
            color: var(--primary);
            font-size: 15px;
        }

        .portal-brand span {
            margin-top: 2px;
            color: var(--muted);
            font-size: 12px;
        }

        .portal-main {
            display: flex;
            flex: 1;
            align-items: center;
            width: min(1200px, calc(100% - 48px));
            margin: 0 auto;
            padding: clamp(32px, 6vh, 68px) 0;
        }

        .portal-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(340px, 420px);
            align-items: center;
            gap: clamp(30px, 5vw, 70px);
            width: 100%;
        }

        .welcome-copy {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            max-width: none;
            padding: clamp(28px, 4vw, 48px);
            border: 1px solid color-mix(in srgb, white 20%, transparent);
            border-left: 4px solid var(--accent);
            border-radius: var(--radius-xl);
            background-color: var(--primary);
            background-image: radial-gradient(circle at 100% 0%, color-mix(in srgb, var(--accent) 23%, transparent), transparent 36%);
            box-shadow: var(--shadow);
        }

        .section-label {
            margin-bottom: 12px;
            color: #f0c77e;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
        }

        .welcome-copy h1 {
            margin: 0;
            color: #fffefa;
            font-size: clamp(34px, 4vw, 46px);
            line-height: 1.15;
            letter-spacing: -.025em;
        }

        .welcome-description {
            max-width: 520px;
            margin: 16px 0 0;
            color: color-mix(in srgb, white 78%, transparent);
            font-size: 16px;
            line-height: 1.7;
        }

        .service-list {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            margin-top: 32px;
            border-top: 1px solid color-mix(in srgb, white 22%, transparent);
        }

        .service-item {
            padding: 16px 14px 0 0;
        }

        .service-item + .service-item {
            padding-left: 14px;
            border-left: 1px solid color-mix(in srgb, white 22%, transparent);
        }

        .service-item strong {
            display: block;
            margin-bottom: 5px;
            color: #fffefa;
            font-size: 13px;
        }

        .service-item strong::before {
            display: inline-block;
            width: 6px;
            height: 6px;
            margin: 0 7px 2px 0;
            border-radius: 50%;
            background: #edbd6c;
            content: "";
        }

        .service-item p {
            margin: 0;
            color: color-mix(in srgb, white 72%, transparent);
            font-size: 12px;
            line-height: 1.5;
        }

        .sign-in-card {
            padding: 30px;
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            background: var(--surface);
            box-shadow: var(--shadow);
        }

        .sign-in-card h2 {
            margin: 0;
            color: var(--text);
            font-size: 23px;
        }

        .sign-in-intro {
            margin: 7px 0 22px;
            color: var(--muted);
            font-size: 14px;
        }

        .sign-in-field {
            display: grid;
            gap: 6px;
            margin-bottom: 16px;
        }

        .sign-in-field label {
            color: var(--text);
            font-size: 13px;
            font-weight: 600;
        }

        .sign-in-field input {
            width: 100%;
            height: 44px;
            padding: 9px 12px;
            border: 1px solid var(--input-border);
            border-radius: var(--radius);
            background: var(--input-bg);
            color: var(--text);
        }

        .sign-in-field input:focus {
            outline: 0;
            border-color: var(--primary);
            background: var(--surface);
            box-shadow: 0 0 0 3px var(--primary-ring);
        }

        .sign-in-button {
            width: 100%;
            min-height: 45px;
            margin-top: 3px;
            border: 0;
            border-radius: var(--radius);
            background: var(--primary);
            color: var(--on-primary);
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
        }

        .sign-in-button:hover {
            background: var(--primary-dark);
        }

        .access-note {
            margin: 16px 0 0;
            padding: 11px 12px;
            border-radius: var(--radius-sm);
            background: var(--primary-soft);
            color: var(--muted);
            font-size: 12px;
            line-height: 1.5;
        }

        .portal-footer {
            padding: 16px 24px;
            border-top: 1px solid var(--border);
            background: var(--surface);
            color: var(--muted);
            font-size: 12px;
            text-align: center;
        }

        @media (max-width: 820px) {
            .portal-main {
                width: min(560px, calc(100% - 36px));
                padding: 38px 0;
            }

            .portal-layout {
                grid-template-columns: 1fr;
                gap: 28px;
            }

            .welcome-copy h1 {
                font-size: clamp(32px, 7vw, 40px);
            }
        }

        @media (max-width: 480px) {
            .portal-header {
                padding-right: 16px;
                padding-left: 16px;
            }

            .portal-brand {
                gap: 8px;
            }

            .portal-brand img {
                width: 42px;
                height: 42px;
            }

            .portal-brand strong {
                font-size: 13px;
            }

            .portal-main {
                width: calc(100% - 32px);
                padding: 30px 0;
            }

            .welcome-copy h1 {
                font-size: 32px;
            }

            .welcome-description {
                font-size: 14px;
            }

            .service-list {
                grid-template-columns: 1fr;
                margin-top: 22px;
            }

            .service-item,
            .service-item + .service-item {
                padding: 12px 0;
                border-left: 0;
                border-bottom: 1px solid var(--border);
            }

            .sign-in-card {
                padding: 24px 20px;
            }
        }
    </style>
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
