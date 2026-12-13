<?php
require_once __DIR__ . '/../app/shared/auth.php';
require_once __DIR__ . '/../app/views/shared/icons.php';
startAuthSession();
header('Cache-Control: no-store');
$ownerOnboarding = ownerOnboardingRequested($_GET['onboarding'] ?? null);
$mode = $_GET['as'] ?? null;
$isOwner = $mode === 'owner';
$showForm = $isOwner || $mode === 'player';
if ($isOwner && !empty($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? '';
    header('Location: ' . ($role === 'admin' ? DASHBOARD_ROUTES['admin'] : OWNER_APPLICATION_ROUTE), true, 303);
    exit;
}
if ($isOwner) {
    $_SESSION['owner_registration_csrf'] ??= bin2hex(random_bytes(32));
    $ownerToken = $_SESSION['owner_registration_csrf'];
    $ownerError = $_SESSION['owner_registration_error'] ?? '';
    unset($_SESSION['owner_registration_error']);
}
session_write_close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PickleReserve | <?= $isOwner ? 'Owner Registration' : ($mode === 'player' ? 'Player Registration' : 'Create Account') ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/images/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>
    <div class="page">

        <!-- LEFT — ROLE-AWARE INTERACTIVE VISUAL PANEL -->
        <aside class="brand-panel" data-visual-panel aria-label="PickleReserve visual preview">
            <div class="visual-stage" aria-hidden="true">
                <?php if (!$showForm): ?>
                    <div class="visual-slide is-active" data-slide="overview">
                        <img src="assets/images/pickleball_courtpt2.jpg" alt="" loading="eager">
                    </div>
                    <div class="visual-slide" data-slide="player">
                        <img src="assets/images/pickleball_players.jpg" alt="" loading="lazy">
                    </div>
                    <div class="visual-slide" data-slide="owner">
                        <img src="assets/images/pickleball_court.jpg" alt="" loading="lazy">
                    </div>
                <?php elseif ($isOwner): ?>
                    <div class="visual-slide is-active" data-slide="owner">
                        <img src="assets/images/pickleball_court.jpg" alt="" loading="eager">
                    </div>
                    <div class="visual-slide" data-slide="venues">
                        <img src="assets/images/pickleball_courtpt1.jpg" alt="" loading="lazy">
                    </div>
                <?php else: ?>
                    <div class="visual-slide is-active" data-slide="player">
                        <img src="assets/images/pickleball_players.jpg" alt="" loading="eager">
                    </div>
                    <div class="visual-slide" data-slide="action" data-focus="top">
                        <img src="assets/images/pickleballgirl.jpg" alt="" loading="lazy">
                    </div>
                <?php endif; ?>
            </div>

            <div class="brand-top">
                <a class="brand-mark" href="landing_page.php" aria-label="PickleReserve home">
                    <?= pr_brand_mark('dark') ?>
                    <span>PickleReserve</span>
                </a>
                <span class="visual-pill"><?= $isOwner ? 'Owner Partner' : ($mode === 'player' ? 'Player Account' : 'Choose Your Role') ?></span>
            </div>

            <div class="brand-bottom">
                <?php if (!$showForm): ?>
                    <div class="brand-caption" data-visual-caption>
                        <p class="brand-kicker" data-caption-kicker>Get Started</p>
                        <h1 data-caption-title>One platform for players and venues.</h1>
                        <p class="brand-footnote" data-caption-text>
                            Choose how you want to join PickleReserve—book open courts as a player or list your facility as an owner.
                        </p>
                    </div>

                    <div class="visual-switcher" role="tablist" aria-label="Role previews">
                        <button
                            type="button"
                            class="visual-tab is-active"
                            role="tab"
                            aria-selected="true"
                            data-scene-trigger="overview"
                            data-kicker="Get Started"
                            data-title="One platform for players and venues."
                            data-text="Choose how you want to join PickleReserve—book open courts as a player or list your facility as an owner."
                        >
                            <span class="visual-tab__bar"></span>
                            <span class="visual-tab__label">Overview</span>
                        </button>
                        <button
                            type="button"
                            class="visual-tab"
                            role="tab"
                            aria-selected="false"
                            data-scene-trigger="player"
                            data-kicker="Player Account"
                            data-title="Find open courts and play on your schedule."
                            data-text="Browse published facilities, reserve clean one-hour sessions, and track deposit confirmations with ease."
                        >
                            <span class="visual-tab__bar"></span>
                            <span class="visual-tab__label">Player</span>
                        </button>
                        <button
                            type="button"
                            class="visual-tab"
                            role="tab"
                            aria-selected="false"
                            data-scene-trigger="owner"
                            data-kicker="Facility Owner"
                            data-title="Turn open hours into smooth bookings."
                            data-text="Verify your venue once, control court availability and hourly rates, and manage every reservation from one dashboard."
                        >
                            <span class="visual-tab__bar"></span>
                            <span class="visual-tab__label">Owner</span>
                        </button>
                    </div>
                <?php elseif ($isOwner): ?>
                    <div class="brand-caption" data-visual-caption>
                        <p class="brand-kicker">Facility Onboarding</p>
                        <h1>Bring your courts online with confidence.</h1>
                        <p class="brand-footnote">
                            Create your account and submit your business and facility documents together. Owner dashboard access unlocks right after Admin approval.
                        </p>
                    </div>

                    <ul class="brand-highlights">
                        <li><?= pr_icon('shield-check') ?><span>Admin-verified facility listings for player trust</span></li>
                        <li><?= pr_icon('calendar') ?><span>Weekly operating hours, overrides &amp; slot controls</span></li>
                        <li><?= pr_icon('credit-card') ?><span>Clear deposit receipts and reservation tracking</span></li>
                    </ul>
                <?php else: ?>
                    <div class="brand-caption" data-visual-caption>
                        <p class="brand-kicker">Player Account</p>
                        <h1>Reserve your next match in seconds.</h1>
                        <p class="brand-footnote">
                            Set up your free player profile to browse published courts, hold one-hour slots, and manage upcoming games effortlessly.
                        </p>
                    </div>

                    <ul class="brand-highlights">
                        <li><?= pr_icon('search') ?><span>Discover published courts by date &amp; barangay</span></li>
                        <li><?= pr_icon('clock') ?><span>Live one-hour time slots in Manila time</span></li>
                        <li><?= pr_icon('briefcase') ?><span>Apply for Owner access anytime from your dashboard</span></li>
                    </ul>
                <?php endif; ?>
            </div>
        </aside>

        <!-- RIGHT — ROLE SELECTOR OR REGISTRATION FORM -->
        <main class="login-panel">
            <header class="auth-topbar">
                <a class="back-home" href="landing_page.php">
                    <?= pr_icon('arrow-left') ?>
                    <span>Back to home</span>
                </a>
            </header>

            <div class="auth-stage">
                <div class="login-form-wrap<?= $isOwner ? ' login-form-wrap--wide' : '' ?>">

                    <?php if (!$showForm): ?>
                        <p class="form-eyebrow">Create your account</p>
                        <h2>How will you use PickleReserve?</h2>
                        <p class="form-subtext">Select the experience that fits you best. Hover or tap a role to preview.</p>

                        <div class="registration-options" role="list">
                            <a
                                class="role-card"
                                href="register.php?as=player"
                                data-role-preview="player"
                                role="listitem"
                            >
                                <span class="role-card__icon" aria-hidden="true">
                                    <?= pr_icon('paddle') ?>
                                </span>
                                <span class="role-card__body">
                                    <span class="role-card__title">Register as a Player</span>
                                    <span class="role-card__desc">Discover verified courts, book one-hour time slots, and manage your reservations.</span>
                                    <span class="role-card__tags">
                                        <span class="role-card__tag">Instant access</span>
                                        <span class="role-card__tag">1-hour slots</span>
                                    </span>
                                </span>
                                <span class="role-card__arrow" aria-hidden="true">
                                    <?= pr_icon('arrow-right') ?>
                                </span>
                            </a>

                            <a
                                class="role-card"
                                href="register.php?as=owner"
                                data-role-preview="owner"
                                role="listitem"
                            >
                                <span class="role-card__icon" aria-hidden="true">
                                    <?= pr_icon('building') ?>
                                </span>
                                <span class="role-card__body">
                                    <span class="role-card__title">Register as an Owner</span>
                                    <span class="role-card__desc">List your pickleball facility, configure court schedules, and verify player bookings.</span>
                                    <span class="role-card__tags">
                                        <span class="role-card__tag">Admin verified</span>
                                        <span class="role-card__tag">Venue dashboard</span>
                                    </span>
                                </span>
                                <span class="role-card__arrow" aria-hidden="true">
                                    <?= pr_icon('arrow-right') ?>
                                </span>
                            </a>
                        </div>

                        <div class="role-helper-note">
                            <?= pr_icon('info') ?>
                            <span>Not sure yet? Start as a <strong>Player</strong>&mdash;you can apply for Owner access anytime from your dashboard.</span>
                        </div>

                        <div class="form-footer-links">
                            <p class="form-switch">Already have an account? <a href="login.php">Log in</a></p>
                        </div>

                    <?php else: ?>
                        <div class="role-tabs" role="navigation" aria-label="Account role">
                            <a href="register.php?as=player" class="role-tab<?= !$isOwner ? ' is-active' : '' ?>"<?= !$isOwner ? ' aria-current="page"' : '' ?>>
                                <?= pr_icon('paddle') ?>
                                <span>Player</span>
                            </a>
                            <a href="register.php?as=owner" class="role-tab<?= $isOwner ? ' is-active' : '' ?>"<?= $isOwner ? ' aria-current="page"' : '' ?>>
                                <?= pr_icon('building') ?>
                                <span>Facility Owner</span>
                            </a>
                        </div>

                        <p class="form-eyebrow"><?= $isOwner ? 'Owner application' : 'Player signup' ?></p>
                        <h2><?= $isOwner ? 'Register as an Owner' : 'Register as a Player' ?></h2>
                        <p class="form-subtext"><?= $isOwner ? 'Create your account and submit your facility application in one step. Owner access starts after Admin approval.' : 'Create an account to find and book courts.' ?></p>

                        <?php if ($isOwner && $ownerError !== ''): ?>
                            <p class="role-note" role="alert"><?= htmlspecialchars($ownerError, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
                        <?php endif; ?>

                        <form id="registerForm" class="login-form" method="post" action="<?= $isOwner ? 'owner_register_process.php' : 'register_process.php' ?>" <?= $isOwner ? 'enctype="multipart/form-data"' : 'novalidate' ?>>
                            <?php if ($isOwner): ?><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($ownerToken, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>

                            <?php if ($isOwner): ?>
                                <div class="form-section-head form-section-head--first">
                                    <span class="form-section-step">01</span>
                                    <span class="form-section-title">Account Credentials</span>
                                </div>
                            <?php endif; ?>

                            <div class="form-row-2">
                                <div class="form-group">
                                    <label for="fullname">Full name</label>
                                    <div class="input-wrap input-wrap--icon">
                                        <?= pr_icon('user', 'pr-icon input-icon') ?>
                                        <input type="text" id="fullname" name="fullname" placeholder="Your full name" autocomplete="name" maxlength="200" required>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="username">Username</label>
                                    <div class="input-wrap input-wrap--icon">
                                        <?= pr_icon('user-circle', 'pr-icon input-icon') ?>
                                        <input type="text" id="username" name="username" placeholder="Choose a username" autocomplete="username" maxlength="50" pattern="[A-Za-z0-9_]{3,50}" required>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="email">Email address</label>
                                <div class="input-wrap input-wrap--icon">
                                    <?= pr_icon('mail', 'pr-icon input-icon') ?>
                                    <input type="email" id="email" name="email" placeholder="you@example.com" autocomplete="email" maxlength="200" required>
                                </div>
                            </div>

                            <?php if ($isOwner): ?>
                            <div class="form-row-2">
                                <div class="form-group">
                                    <label for="password">Password</label>
                                    <div class="input-wrap input-wrap--icon password-field">
                                        <?= pr_icon('lock', 'pr-icon input-icon') ?>
                                        <input type="password" id="password" name="password" placeholder="At least 8 characters" autocomplete="new-password" minlength="8" required>
                                        <button type="button" class="toggle-password" id="togglePassword" aria-label="Show password" aria-pressed="false">
                                            <svg id="eyeIcon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                <path d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" />
                                                <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.75" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="confirm_password">Confirm password</label>
                                    <div class="input-wrap input-wrap--icon password-field">
                                        <?= pr_icon('lock', 'pr-icon input-icon') ?>
                                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter password" autocomplete="new-password" minlength="8" required>
                                        <button type="button" class="toggle-password" id="toggleConfirmPassword" aria-label="Show password" aria-pressed="false">
                                            <svg id="confirmEyeIcon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                <path d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" />
                                                <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.75" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="password-meter" data-password-meter data-strength="0" aria-live="polite">
                                <div class="password-meter__bars" aria-hidden="true">
                                    <span></span><span></span><span></span><span></span>
                                </div>
                                <span class="password-meter__label" data-password-label>Min. 8 characters</span>
                            </div>
                            <?php else: ?>
                            <div class="form-group">
                                <label for="password">Password</label>
                                <div class="input-wrap input-wrap--icon password-field">
                                    <?= pr_icon('lock', 'pr-icon input-icon') ?>
                                    <input type="password" id="password" name="password" placeholder="At least 8 characters" autocomplete="new-password" minlength="8" required>
                                    <button type="button" class="toggle-password" id="togglePassword" aria-label="Show password" aria-pressed="false">
                                        <svg id="eyeIcon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" />
                                            <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.75" />
                                        </svg>
                                    </button>
                                </div>
                                <div class="password-meter" data-password-meter data-strength="0" aria-live="polite">
                                    <div class="password-meter__bars" aria-hidden="true">
                                        <span></span><span></span><span></span><span></span>
                                    </div>
                                    <span class="password-meter__label" data-password-label>Min. 8 characters</span>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="confirm_password">Confirm password</label>
                                <div class="input-wrap input-wrap--icon password-field">
                                    <?= pr_icon('lock', 'pr-icon input-icon') ?>
                                    <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter your password" autocomplete="new-password" minlength="8" required>
                                    <button type="button" class="toggle-password" id="toggleConfirmPassword" aria-label="Show password" aria-pressed="false">
                                        <svg id="confirmEyeIcon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" />
                                            <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.75" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if ($isOwner): ?>
                                <div class="form-section-head">
                                    <span class="form-section-step">02</span>
                                    <span class="form-section-title">Facility &amp; Verification Documents</span>
                                </div>
                                <div class="owner-fields-group">
                                    <?php $applicationFields = []; ?>
                                    <?php require __DIR__ . '/../app/views/owner/application_fields.php'; ?>
                                </div>
                            <?php endif; ?>

                            <button type="submit" class="btn-login" id="registerButton"><?= $isOwner ? 'Submit Owner Application' : 'Create Account' ?></button>
                        </form>

                        <div class="form-footer-links">
                            <p class="form-switch"><a href="register.php">Change registration option</a></p>
                            <p class="form-switch">Already have an account? <a href="<?= $isOwner || $ownerOnboarding ? 'list_your_courts.php' : 'login.php' ?>">Log in</a></p>
                        </div>
                    <?php endif; ?>

                </div>
            </div>

            <footer class="auth-bottom-note">
                <span>PickleReserve &middot; Court Reservation System</span>
                <span>Asia/Manila (GMT+8)</span>
            </footer>
        </main>

    </div>

    <?php if ($mode === 'player'): ?>
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script src="assets/js/register.js"></script>
    <?php elseif ($isOwner): ?>
        <script src="assets/js/owner_registration.js" defer></script>
    <?php endif; ?>
    <script src="assets/js/auth_ui.js" defer></script>
</body>
</html>
