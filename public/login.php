<?php
require_once __DIR__ . '/../app/shared/auth.php';
require_once __DIR__ . '/../app/views/shared/icons.php';
startAuthSession();
header('Cache-Control: no-store');
$ownerOnboarding = ownerOnboardingRequested($_GET['onboarding'] ?? null);
session_write_close();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PickleReserve | Sign In</title>
    <link rel="stylesheet" href="assets/css/auth.css">
</head>

<body>

    <div class="page">

        <!-- LEFT — BRAND PANEL -->
        <section class="brand-panel">
            <div class="brand-top">
                <a class="brand-mark" href="landing_page.php">
                    <?= pr_brand_mark('dark') ?>
                    <span>PickleReserve</span>
                </a>
            </div>

            <div class="brand-content">
                <h1>PickleReserve</h1>
                <p class="tagline">Play. Reserve. Enjoy.</p>
                <p class="brand-footnote">
                    Your simple place to find an open court, hold a one-hour session, and get back to playing.
                </p>
            </div>

            <ul class="brand-highlights">
                <li><?= pr_icon('clock') ?><span>Live one-hour schedules in Manila time</span></li>
                <li><?= pr_icon('shield-check') ?><span>Admin-verified facilities and courts</span></li>
                <li><?= pr_icon('calendar') ?><span>Clear reservation &amp; receipt tracking</span></li>
            </ul>
        </section>

        <!-- RIGHT — LOGIN FORM -->
        <section class="login-panel">
            <!-- Container used to demonstrate event capturing and bubbling. -->
            <div class="login-form-wrap" id="loginContainer">

                <a class="back-home" href="landing_page.php">
                    <?= pr_icon('arrow-left') ?>
                    <span>Back to home</span>
                </a>

                <p class="form-eyebrow">Welcome back</p>
                <h2>Sign in to PickleReserve</h2>
                <p class="form-subtext"><?= $ownerOnboarding ? 'Sign in or create an account to continue to the Owner application.' : 'Access your court reservations, schedules, or management dashboard.' ?></p>

                <form id="loginForm" class="login-form" method="post" action="login_process.php" novalidate>
                    <?php if ($ownerOnboarding): ?><input type="hidden" name="owner_onboarding" value="1"><?php endif; ?>

                    <div class="form-group">
                        <label for="username">Username</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            placeholder="Enter your username"
                            autocomplete="username"
                            maxlength="50"
                            pattern="[A-Za-z0-9_]{3,50}"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="password-field">
                            <input
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >
                            <button
                                type="button"
                                class="toggle-password"
                                id="togglePassword"
                                aria-label="Show password"
                                aria-pressed="false"
                            >
                                <svg id="eyeIcon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path
                                        d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z"
                                        stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" />
                                    <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.75" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- This button is the login click event source. -->
                    <button type="submit" class="btn-login" id="loginButton">Log In</button>
                    <p class="form-switch">New to PickleReserve? <a href="register.php<?= $ownerOnboarding ? '?as=owner' : '' ?>">Create an account</a></p>

                </form>

                <p id="passwordHint" class="password-hint" aria-live="polite"></p>

                <?php if (!empty($message)): ?>
                    <div class="message" role="alert">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

            </div>
        </section>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="assets/js/login.js"></script>

</body>

</html>
