<?php
require_once __DIR__ . '/../app/shared/request_path.php';
require_once __DIR__ . '/../app/views/shared/icons.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PickleReserve | Create Account</title>
    <link rel="stylesheet" href="assets/css/auth.css">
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
                <h2>Create your account</h2>
                <p class="form-subtext">Join PickleReserve and start booking pickleball courts in minutes.</p>

                <div class="role-note">
                    <?= pr_icon('info') ?>
                    <span>New accounts start as Player accounts. Owner and Admin access is granted separately.</span>
                </div>

                <form id="registerForm" class="login-form" method="post" action="register_process.php" novalidate>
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

                    <button type="submit" class="btn-login" id="registerButton">Create Account</button>
                    <p class="form-switch">Already have an account? <a href="login.php">Log in</a></p>
                </form>
            </div>
        </section>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="assets/js/register.js"></script>
</body>
</html>
