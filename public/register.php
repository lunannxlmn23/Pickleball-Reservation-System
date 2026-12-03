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
    <title>PickleReserve | Create Account</title>
    <link rel="stylesheet" href="assets/css/auth.css">
    <?php if ($isOwner): ?><link rel="stylesheet" href="assets/css/dashboard.css"><?php endif; ?>
</head>
<body>
    <div class="page">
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
                <p class="brand-footnote">Find your rhythm, reserve your court, and make more time for the game.</p>
            </div>

            <ul class="brand-highlights">
                <li><?= pr_icon('search') ?><span>Discover published courts by date &amp; barangay</span></li>
                <li><?= pr_icon('credit-card') ?><span>Transparent hourly rates &amp; deposit tracking</span></li>
                <li><?= pr_icon('briefcase') ?><span>Apply for Owner access anytime from your dashboard</span></li>
            </ul>
        </section>

        <section class="login-panel">
            <div class="login-form-wrap">
                <a class="back-home" href="landing_page.php">
                    <?= pr_icon('arrow-left') ?>
                    <span>Back to home</span>
                </a>

                <p class="form-eyebrow">Get started</p>
                <?php if (!$showForm): ?>
                <h2>How will you use PickleReserve?</h2>
                <p class="form-subtext">Choose how you want to get started.</p>
                <div class="registration-options">
                    <a class="btn-login" href="register.php?as=player">Register as a Player</a>
                    <a class="btn-login" href="register.php?as=owner">Register as an Owner</a>
                </div>
                <p class="form-switch">Already have an account? <a href="login.php">Log in</a></p>
                <?php else: ?>
                <h2><?= $isOwner ? 'Register as an Owner' : 'Register as a Player' ?></h2>
                <p class="form-subtext"><?= $isOwner ? 'Create your account and submit your facility application in one step. Owner access starts after Admin approval.' : 'Create an account to find and book courts.' ?></p>

                <?php if ($isOwner && $ownerError !== ''): ?><p class="role-note" role="alert"><?= htmlspecialchars($ownerError, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p><?php endif; ?>

                <form id="registerForm" class="login-form" method="post" action="<?= $isOwner ? 'owner_register_process.php' : 'register_process.php' ?>" <?= $isOwner ? 'enctype="multipart/form-data"' : 'novalidate' ?>>
                    <?php if ($isOwner): ?><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($ownerToken, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
                    <div class="form-group">
                        <label for="fullname">Full name</label>
                        <input type="text" id="fullname" name="fullname" placeholder="Your full name" autocomplete="name" maxlength="200" required>
                    </div>

                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" placeholder="Choose a username" autocomplete="username" maxlength="50" pattern="[A-Za-z0-9_]{3,50}" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email address</label>
                        <input type="email" id="email" name="email" placeholder="you@example.com" autocomplete="email" maxlength="200" required>
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="password-field">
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
                        <div class="password-field">
                            <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter your password" autocomplete="new-password" minlength="8" required>
                            <button type="button" class="toggle-password" id="toggleConfirmPassword" aria-label="Show password" aria-pressed="false">
                                <svg id="confirmEyeIcon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" />
                                    <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.75" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <?php if ($isOwner): ?>
                        <?php $applicationFields = []; ?>
                        <?php require __DIR__ . '/../app/views/owner/application_fields.php'; ?>
                    <?php endif; ?>
                    <button type="submit" class="btn-login" id="registerButton"><?= $isOwner ? 'Submit Owner Application' : 'Create Account' ?></button>
                    <p class="form-switch"><a href="register.php">Change registration option</a></p>
                    <p class="form-switch">Already have an account? <a href="<?= $isOwner || $ownerOnboarding ? 'list_your_courts.php' : 'login.php' ?>">Log in</a></p>
                </form>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <?php if ($mode === 'player'): ?>
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script src="assets/js/register.js"></script>
    <?php elseif ($isOwner): ?>
        <script src="assets/js/owner_registration.js" defer></script>
    <?php endif; ?>
</body>
</html>
