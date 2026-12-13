<?php
require_once __DIR__ . '/../app/shared/request_path.php';
require_once __DIR__ . '/../app/views/shared/icons.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="PickleReserve makes booking your next pickleball court simple.">
    <title>PickleReserve | Book Your Court</title>
    <link rel="icon" type="image/svg+xml" href="assets/images/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/landing_page.css">
</head>
<body>
    <header class="site-header">
        <nav class="navbar container" aria-label="Main navigation">
            <a class="wordmark" href="#home" aria-label="PickleReserve home">
                <?= pr_brand_mark('light') ?>
                <span>PickleReserve</span>
            </a>

            <div class="nav-links" id="primaryNav">
                <a class="active" href="#home">Home</a>
                <a href="#features">Features</a>
                <a href="#how-it-works">How It Works</a>
                <a href="#contact">Contact</a>
                <div class="nav-mobile-actions">
                    <a class="button button-ghost" href="login.php">Log In</a>
                    <a class="button button-primary" href="register.php">Get Started</a>
                </div>
            </div>

            <div class="nav-actions">
                <a class="nav-login" href="login.php">Log In</a>
                <a class="button button-primary nav-cta" href="register.php">
                    <span>Get Started</span>
                    <?= pr_icon('arrow-right', 'icon') ?>
                </a>
            </div>

            <button class="menu-toggle" type="button" aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="primaryNav">
                <?= pr_icon('menu', 'icon') ?>
            </button>
        </nav>
    </header>

    <main>
        <section class="hero" id="home">
            <div class="hero-copy">
                <div class="hero-copy-inner">
                    <p class="eyebrow">Court Reservations Made Simple</p>
                    <h1>Book your pickleball court in seconds.</h1>
                    <p class="hero-lead">Real-time court availability, one-hour time slots, and transparent reservations for players and facility owners.</p>
                    <div class="hero-actions">
                        <a class="button button-light" href="register.php">
                            <span>Get Started</span>
                            <?= pr_icon('arrow-right', 'icon') ?>
                        </a>
                    </div>
                </div>
            </div>
            <div class="hero-photo" role="img" aria-label="Players playing pickleball on an indoor court"></div>
        </section>

        <section class="stats" aria-label="PickleReserve benefits">
            <div class="container stats-grid">
                <div class="stat-pill">
                    <?= pr_icon('zap', 'icon') ?>
                    <span>Instant Slot Holds</span>
                </div>
                <div class="stat-pill">
                    <?= pr_icon('clock', 'icon') ?>
                    <span>Real-Time Availability</span>
                </div>
                <div class="stat-pill">
                    <?= pr_icon('smartphone', 'icon') ?>
                    <span>Works on Any Device</span>
                </div>
                <div class="stat-pill">
                    <?= pr_icon('shield-check', 'icon') ?>
                    <span>Verified Facilities</span>
                </div>
            </div>
        </section>

        <section class="section features" id="features">
            <div class="container">
                <div class="section-header">
                    <p class="eyebrow eyebrow-dark">Built for Every Match</p>
                    <h2 class="section-title">Everything you need to play or host.</h2>
                </div>
                <div class="feature-grid">
                    <article class="feature-card feature-card-image">
                        <div class="feature-media">
                            <img src="assets/images/pickleball_courtpt2.jpg" alt="Pickleball paddle and ball ready for play">
                        </div>
                        <div class="card-copy">
                            <h3>Easy Booking</h3>
                            <p>Browse verified local courts by date and lock in your one-hour session in a few clicks.</p>
                        </div>
                    </article>

                    <article class="feature-card feature-card-image">
                        <div class="feature-media">
                            <img src="assets/images/pickleball_availability.jpg" alt="Pickleball paddle and yellow ball on an outdoor court at sunset">
                        </div>
                        <div class="card-copy">
                            <h3>Live Availability</h3>
                            <p>See open one-hour time slots across published facilities in Manila time without guesswork or back-and-forth calls.</p>
                        </div>
                    </article>

                    <article class="feature-card feature-card-image">
                        <div class="feature-media">
                            <img src="assets/images/pickleball_tracking.jpg" alt="Players sitting courtside with pickleball paddles ready for their match">
                        </div>
                        <div class="card-copy">
                            <h3>Reservation Tracking</h3>
                            <p>Monitor active holds, submit deposit receipts securely, and view your full booking history from one player dashboard.</p>
                        </div>
                    </article>

                    <article class="feature-card feature-card-image">
                        <div class="feature-media">
                            <img src="assets/images/pickleball_courtpt1.jpg" alt="Indoor pickleball court with players in action">
                        </div>
                        <div class="card-copy">
                            <h3>Owner &amp; Admin Tools</h3>
                            <p>Manage court schedules, verify manual payments, and oversee facility listings with structured controls.</p>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <section class="section how-it-works" id="how-it-works">
            <div class="container">
                <div class="section-header">
                    <p class="eyebrow eyebrow-dark">Simple Workflow</p>
                    <h2 class="section-title">How It Works</h2>
                </div>
                <ol class="steps">
                    <li>
                        <div class="step-head">
                            <span class="step-icon"><?= pr_icon('search', 'icon') ?></span>
                            <span class="step-label">Step 01</span>
                        </div>
                        <h3>Find a Court</h3>
                        <p>Search published facilities by barangay, name, or play date to see open sessions near you.</p>
                    </li>
                    <li>
                        <div class="step-head">
                            <span class="step-icon"><?= pr_icon('clock', 'icon') ?></span>
                            <span class="step-label">Step 02</span>
                        </div>
                        <h3>Hold &amp; Confirm</h3>
                        <p>Reserve an available one-hour slot and upload your deposit receipt for owner verification.</p>
                    </li>
                    <li>
                        <div class="step-head">
                            <span class="step-icon"><?= pr_icon('check-circle', 'icon') ?></span>
                            <span class="step-label">Step 03</span>
                        </div>
                        <h3>Hit the Court</h3>
                        <p>Show up on schedule with your booking reference ready and spend more time playing.</p>
                    </li>
                </ol>
            </div>
        </section>

        <section class="elevate">
            <div class="elevate-image" role="img" aria-label="Pickleball player smiling on the court"></div>
            <div class="elevate-copy">
                <div class="elevate-copy-inner">
                    <p class="eyebrow eyebrow-dark">Made for Players &amp; Clubs</p>
                    <h2>Elevate Your Game</h2>
                    <p>Spend less time coordinating schedules and more time competing. PickleReserve keeps open courts, reservations, and facility operations in one clear, dependable place.</p>
                    <a class="inline-cta" href="register.php">
                        <span>Create your player account</span>
                        <?= pr_icon('arrow-right', 'icon') ?>
                    </a>
                </div>
            </div>
        </section>

        <section class="section testimonials">
            <div class="container">
                <div class="section-header">
                    <p class="eyebrow eyebrow-dark">Community Feedback</p>
                    <h2 class="section-title">What Players Say</h2>
                </div>
                <div class="testimonial-grid">
                    <blockquote>
                        <p>“PickleReserve makes it incredibly easy to find a court after work. I can check open slots and reserve in under a minute.”</p>
                        <footer>
                            <span class="quote-avatar">M</span>
                            <div>
                                <strong>Maya R.</strong>
                                <span>League Player</span>
                            </div>
                        </footer>
                    </blockquote>
                    <blockquote>
                        <p>“Our club has fewer booking questions and our members love knowing exactly which court times are open.”</p>
                        <footer>
                            <span class="quote-avatar">D</span>
                            <div>
                                <strong>Daniel K.</strong>
                                <span>Club Manager</span>
                            </div>
                        </footer>
                    </blockquote>
                </div>
            </div>
        </section>

        <section class="cta" id="contact">
            <div class="container cta-inner">
                <h2>Ready to play?</h2>
                <p>Join PickleReserve and reserve your next pickleball session today.</p>
                <div class="cta-actions">
                    <a class="button button-light" href="register.php">
                        <span>Get Started</span>
                        <?= pr_icon('arrow-right', 'icon') ?>
                    </a>
                </div>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container footer-inner">
            <a class="wordmark wordmark-light" href="#home">
                <?= pr_brand_mark('dark') ?>
                <span>PickleReserve</span>
            </a>
            <p>© <?= date('Y') ?> PickleReserve. All rights reserved.</p>
        </div>
    </footer>

    <script>
        const toggle = document.querySelector('.menu-toggle');
        const nav = document.querySelector('.nav-links');
        toggle.addEventListener('click', () => {
            const isOpen = nav.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', String(isOpen));
        });
        nav.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => {
                nav.classList.remove('is-open');
                toggle.setAttribute('aria-expanded', 'false');
            });
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && nav.classList.contains('is-open')) {
                nav.classList.remove('is-open');
                toggle.setAttribute('aria-expanded', 'false');
                toggle.focus();
            }
        });

        // One-shot subtle scroll reveal for landing cards & sections
        const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (!prefersReducedMotion && 'IntersectionObserver' in window) {
            const revealTargets = document.querySelectorAll('.feature-card, .steps li, .testimonial-grid blockquote, .elevate-copy-inner');
            try {
                const observer = new IntersectionObserver((entries) => {
                    entries.forEach((entry) => {
                        if (entry.isIntersecting) {
                            entry.target.classList.add('is-visible');
                            observer.unobserve(entry.target);
                        }
                    });
                }, { threshold: 0.12, rootMargin: '0px 0px -24px 0px' });
                revealTargets.forEach((el, idx) => {
                    observer.observe(el);
                    el.setAttribute('data-reveal', '');
                    const parent = el.parentElement;
                    const siblingIndex = parent ? Array.from(parent.children).indexOf(el) : idx;
                    el.style.setProperty('--reveal-delay', `${Math.min(siblingIndex, 3) * 40}ms`);
                });
                document.documentElement.classList.add('js-reveal');
            } catch {
                // Content remains visible if the observer cannot be initialized.
            }
        }
    </script>
</body>
</html>
