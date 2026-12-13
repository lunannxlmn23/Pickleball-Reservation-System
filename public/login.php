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
    <link rel="icon" type="image/svg+xml" href="assets/images/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="assets/css/auth.css">
</head>

<body>

    <div class="page">

        <!-- LEFT — INTERACTIVE EDITORIAL VISUAL PANEL -->
        <aside class="brand-panel" data-visual-panel data-auto-rotate="6500" aria-label="PickleReserve showcase">
            <div class="visual-stage" aria-hidden="true">
                <div class="visual-slide is-active" data-slide="courts">
                    <img src="assets/images/pickleball_court.jpg" alt="" loading="eager">
                </div>
                <div class="visual-slide" data-slide="play">
                    <img src="assets/images/pickleball_players.jpg" alt="" loading="lazy">
                </div>
                <div class="visual-slide" data-slide="venues">
                    <img src="assets/images/pickleball_courtpt1.jpg" alt="" loading="lazy">
                </div>
            </div>

            <div class="brand-top">
                <a class="brand-mark" href="landing_page.php" aria-label="PickleReserve home">
                    <?= pr_brand_mark('dark') ?>
                    <span>PickleReserve</span>
                </a>
                <span class="visual-pill">Live Court Schedules</span>
            </div>

            <div class="brand-bottom">
                <div class="brand-caption" data-visual-caption>
                    <p class="brand-kicker" data-caption-kicker>Play &middot; Reserve &middot; Enjoy</p>
                    <h1 data-caption-title>Every open court, ready when you are.</h1>
                    <p class="brand-footnote" data-caption-text>
                        Find verified local courts, reserve one-hour sessions in Manila time, and keep every booking organized in one place.
                    </p>
                </div>

                <div class="visual-switcher" role="tablist" aria-label="Featured scenes">
                    <button
                        type="button"
                        class="visual-tab is-active"
                        role="tab"
                        aria-selected="true"
                        data-scene-trigger="courts"
                        data-kicker="Play · Reserve · Enjoy"
                        data-title="Every open court, ready when you are."
                        data-text="Find verified local courts, reserve one-hour sessions in Manila time, and keep every booking organized in one place."
                    >
                        <span class="visual-tab__bar"></span>
                        <span class="visual-tab__label">Live Courts</span>
                    </button>
                    <button
                        type="button"
                        class="visual-tab"
                        role="tab"
                        aria-selected="false"
                        data-scene-trigger="play"
                        data-kicker="For Players"
                        data-title="Spend less time messaging, more time playing."
                        data-text="See real-time slot availability, hold your court cleanly, and track deposit confirmations without guesswork."
                    >
                        <span class="visual-tab__bar"></span>
                        <span class="visual-tab__label">Match Play</span>
                    </button>
                    <button
                        type="button"
                        class="visual-tab"
                        role="tab"
                        aria-selected="false"
                        data-scene-trigger="venues"
                        data-kicker="For Facility Owners"
                        data-title="Run your pickleball venue with clarity."
                        data-text="Publish admin-verified courts, set weekly schedules or closures, and verify player receipts from one dashboard."
                    >
                        <span class="visual-tab__bar"></span>
                        <span class="visual-tab__label">Verified Venues</span>
                    </button>
                </div>
            </div>
        </aside>

        <!-- RIGHT — SIGN IN FORM PANEL -->
        <main class="login-panel">
            <header class="auth-topbar">
                <a class="back-home" href="landing_page.php">
                    <?= pr_icon('arrow-left') ?>
                    <span>Back to home</span>
                </a>
            </header>

            <div class="auth-stage">
                <!-- Container used to demonstrate event capturing and bubbling. -->
                <div class="login-form-wrap" id="loginContainer">

                    <p class="form-eyebrow">Welcome back</p>
                    <h2>Sign in to your account</h2>
                    <p class="form-subtext"><?= $ownerOnboarding ? 'Sign in with your existing account to continue to the Owner facility application.' : 'Enter your credentials to access court bookings, schedules, or your dashboard.' ?></p>

                    <?php if ($ownerOnboarding): ?>
                        <div class="onboarding-banner" role="status">
                            <?= pr_icon('building') ?>
                            <span>Continuing Owner onboarding. Don't have an account yet? Switch to Register to create one and apply in one step.</span>
                        </div>
                    <?php endif; ?>

                    <form id="loginForm" class="login-form" method="post" action="login_process.php" novalidate>
                        <?php if ($ownerOnboarding): ?><input type="hidden" name="owner_onboarding" value="1"><?php endif; ?>

                        <div class="form-group">
                            <label for="username">Username</label>
                            <div class="input-wrap input-wrap--icon">
                                <?= pr_icon('user', 'pr-icon input-icon') ?>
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
                        </div>

                        <div class="form-group">
                            <label for="password">Password</label>
                            <div class="input-wrap input-wrap--icon password-field">
                                <?= pr_icon('lock', 'pr-icon input-icon') ?>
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
                        <button type="submit" class="btn-login" id="loginButton">Sign In</button>
                    </form>

                    <p id="passwordHint" class="password-hint" aria-live="polite"></p>

                    <?php if (!empty($message)): ?>
                        <div class="message" role="alert">
                            <?php echo htmlspecialchars($message); ?>
                        </div>
                    <?php endif; ?>

                    <div class="form-footer-links">
                        <p class="form-switch">New to PickleReserve? <a href="register.php<?= $ownerOnboarding ? '?as=owner' : '' ?>">Create an account</a></p>
                    </div>

                </div>
            </div>

            <footer class="auth-bottom-note">
                <span>PickleReserve &middot; Court Reservation System</span>
                <span>Asia/Manila (GMT+8)</span>
            </footer>
        </main>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="assets/js/login.js"></script>
    <script src="assets/js/auth_ui.js" defer></script>

</body>

</html>
