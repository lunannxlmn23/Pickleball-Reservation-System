<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="PickleReserve makes booking your next pickleball court simple.">
    <title>PickleReserve | Book Your Court</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="landing_page.css">
</head>
<body>
    <header class="site-header">
        <nav class="navbar container" aria-label="Main navigation">
            <a class="wordmark" href="#home" aria-label="PickleReserve home">PickleReserve</a>
            <button class="menu-toggle" type="button" aria-label="Open navigation menu" aria-expanded="false">Menu</button>
            <div class="nav-links">
                <a class="active" href="#home">Home</a>
                <a href="#features">Features</a>
                <a href="#how-it-works">How It Works</a>
                <a href="#contact">Contact</a>
            </div>
            <a class="button button-primary nav-cta" href="register.php">Get Started</a>
        </nav>
    </header>

    <main>
        <section class="hero" id="home">
            <div class="hero-copy">
                <div class="hero-copy-inner">
                    <p class="eyebrow">Your court is waiting</p>
                    <h1>Book your pickleball court in seconds.</h1>
                    <p>Real-time availability, instant booking, and hassle-free reservations.</p>
                    <div class="hero-actions">
                        <a class="button button-light" href="register.php">Get Started</a>
                        <a class="button button-outline" href="login.php">Log In</a>
                    </div>
                </div>
            </div>
            <div class="hero-photo">
                <!-- <img src="images/pickleballplayers.jpg" alt="Indoor pickleball court"> -->
            </div>
        </section>

        <section class="stats" aria-label="PickleReserve benefits">
            <div class="container stats-grid">
                <p>Instant Booking</p>
                <p>Real-Time Availability</p>
                <p>Works on Any Device</p>
                <p>Secure Reservations</p>
            </div>
        </section>

        <section class="section features" id="features">
            <div class="container">
                <h2 class="section-title">Powerful Features</h2>
                <div class="feature-grid">
                    <article class="feature-card feature-card-image">
                        <img src="images/pickleball_courtpt2.jpg" alt="Pickleball paddle and ball ready for play">
                        <div class="card-copy">
                            <h3>Easy Booking</h3>
                            <p>Reserve courts in just a few clicks.</p>
                        </div>
                    </article>
                    <article class="feature-card text-card">
                        <span class="feature-number">01</span>
                        <h3>Live Availability</h3>
                        <p>See open time slots instantly across multiple locations without refreshing.</p>
                    </article>
                    <article class="feature-card text-card">
                        <span class="feature-number">02</span>
                        <h3>Reservation Management</h3>
                        <p>Manage or cancel bookings anytime through a streamlined user dashboard.</p>
                    </article>
                    <article class="feature-card feature-card-image">
                        <img src="images/pickleball_courtpt1.jpg" alt="Indoor pickleball court with players in action">
                        <div class="card-copy">
                            <h3>Admin Dashboard</h3>
                            <p>Manage courts and schedules efficiently.</p>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <section class="how-it-works" id="how-it-works">
            <div class="narrow-container">
                <h2 class="section-title">How It Works</h2>
                <ol class="steps">
                    <li>
                        <span class="step-label">Step 1</span>
                        <h3>Find a Court</h3>
                        <p>Browse courts near you and find the location that fits your game.</p>
                    </li>
                    <li>
                        <span class="step-label">Step 2</span>
                        <h3>Select Your Time</h3>
                        <p>Choose an open time slot that works for you and your playing partners.</p>
                    </li>
                    <li>
                        <span class="step-label">Step 3</span>
                        <h3>Play</h3>
                        <p>Confirm your reservation and get on the court with confidence.</p>
                    </li>
                </ol>
            </div>
        </section>

        <section class="elevate">
            <div class="elevate-image">
                <!-- <img src="images/pickleballplayers.jpg" alt="Indoor pickleball court"> -->
            </div>
            <div class="elevate-copy">
                <div>
                    <p class="eyebrow eyebrow-dark">Made for players</p>
                    <h2>Elevate Your Game</h2>
                    <p>Spend less time coordinating and more time competing. PickleReserve puts court availability, easy reservations, and your schedule in one seamless place.</p>
                </div>
            </div>
        </section>

        <section class="section testimonials">
            <div class="container">
                <h2 class="section-title">What Players Say</h2>
                <div class="testimonial-grid">
                    <blockquote>
                        <p>“PickleReserve makes it incredibly easy to find a court after work. I can book in under a minute.”</p>
                        <footer>— Maya R., League Player</footer>
                    </blockquote>
                    <blockquote>
                        <p>“Our club has fewer booking questions and our members love knowing exactly what is open.”</p>
                        <footer>— Daniel K., Club Manager</footer>
                    </blockquote>
                </div>
            </div>
        </section>

        <section class="cta" id="contact">
            <div class="container">
                <h2>Ready to play?</h2>
                <p>Join PickleReserve and start booking today.</p>
                <a class="button button-light" href="register.php">Create Account</a>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container footer-inner">
            <a class="wordmark" href="#home">PickleReserve</a>
            <p>© 2024 PickleReserve. All rights reserved.</p>
        </div>
    </footer>

    <script>
        const toggle = document.querySelector('.menu-toggle');
        const nav = document.querySelector('.nav-links');
        toggle.addEventListener('click', () => {
            const isOpen = nav.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', isOpen);
        });
    </script>
</body>
</html>
