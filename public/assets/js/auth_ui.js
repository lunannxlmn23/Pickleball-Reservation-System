document.addEventListener('DOMContentLoaded', () => {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------------------------------------------------------
       1. Interactive Visual Showcase & Role-Synced Photo Preview
       --------------------------------------------------------- */
    const visualPanel = document.querySelector('[data-visual-panel]');
    if (visualPanel) {
        const slides = Array.from(visualPanel.querySelectorAll('[data-slide]'));
        const triggers = Array.from(visualPanel.querySelectorAll('[data-scene-trigger]'));
        const caption = visualPanel.querySelector('[data-visual-caption]');
        const kickerEl = visualPanel.querySelector('[data-caption-kicker]');
        const titleEl = visualPanel.querySelector('[data-caption-title]');
        const textEl = visualPanel.querySelector('[data-caption-text]');
        let currentKey = slides.find((s) => s.classList.contains('is-active'))?.dataset.slide || '';
        let swapTimer = null;
        let rotateTimer = null;
        let userLocked = false;

        const activateScene = (key) => {
            if (!key || key === currentKey) return;
            const targetSlide = slides.find((s) => s.dataset.slide === key);
            if (!targetSlide) return;

            currentKey = key;
            slides.forEach((slide) => {
                slide.classList.toggle('is-active', slide === targetSlide);
            });

            const activeTrigger = triggers.find((t) => t.dataset.sceneTrigger === key);
            triggers.forEach((btn) => {
                const isActive = btn === activeTrigger;
                btn.classList.toggle('is-active', isActive);
                btn.setAttribute('aria-selected', String(isActive));
            });

            if (activeTrigger && caption && kickerEl && titleEl && textEl) {
                const nextKicker = activeTrigger.dataset.kicker || '';
                const nextTitle = activeTrigger.dataset.title || '';
                const nextText = activeTrigger.dataset.text || '';

                if (prefersReducedMotion) {
                    kickerEl.textContent = nextKicker;
                    titleEl.textContent = nextTitle;
                    textEl.textContent = nextText;
                } else {
                    window.clearTimeout(swapTimer);
                    caption.classList.add('is-swapping');
                    swapTimer = window.setTimeout(() => {
                        kickerEl.textContent = nextKicker;
                        titleEl.textContent = nextTitle;
                        textEl.textContent = nextText;
                        caption.classList.remove('is-swapping');
                    }, 170);
                }
            }
        };

        triggers.forEach((btn) => {
            btn.addEventListener('click', () => {
                userLocked = true;
                window.clearInterval(rotateTimer);
                activateScene(btn.dataset.sceneTrigger);
            });
        });

        // Role cards hover/focus preview sync on register.php
        const roleCards = Array.from(document.querySelectorAll('[data-role-preview]'));
        if (roleCards.length > 0) {
            roleCards.forEach((card) => {
                const preview = card.dataset.rolePreview;
                card.addEventListener('mouseenter', () => activateScene(preview));
                card.addEventListener('focus', () => activateScene(preview));
            });

            const roleGroup = document.querySelector('.registration-options');
            if (roleGroup) {
                roleGroup.addEventListener('mouseleave', () => {
                    if (!userLocked) activateScene('overview');
                });
            }
        }

        // Gentle auto-rotation for login visual showcase
        const rotateMs = Number(visualPanel.dataset.autoRotate || 0);
        if (rotateMs >= 3000 && triggers.length > 1 && !prefersReducedMotion) {
            const startRotation = () => {
                window.clearInterval(rotateTimer);
                if (userLocked) return;
                rotateTimer = window.setInterval(() => {
                    const idx = triggers.findIndex((t) => t.dataset.sceneTrigger === currentKey);
                    const next = triggers[(idx + 1) % triggers.length];
                    if (next) activateScene(next.dataset.sceneTrigger);
                }, rotateMs);
            };

            startRotation();
            visualPanel.addEventListener('mouseenter', () => window.clearInterval(rotateTimer));
            visualPanel.addEventListener('mouseleave', startRotation);
        }

        // Subtle pointer parallax on fine-pointer desktops
        if (!prefersReducedMotion && window.matchMedia('(pointer: fine)').matches) {
            visualPanel.addEventListener('mousemove', (event) => {
                const rect = visualPanel.getBoundingClientRect();
                const nx = ((event.clientX - rect.left) / rect.width - 0.5) * 2;
                const ny = ((event.clientY - rect.top) / rect.height - 0.5) * 2;
                const activeSlide = visualPanel.querySelector('.visual-slide.is-active');
                if (activeSlide) {
                    activeSlide.style.transform = `scale(1.02) translate3d(${(-nx * 5).toFixed(2)}px, ${(-ny * 5).toFixed(2)}px, 0)`;
                }
            });

            visualPanel.addEventListener('mouseleave', () => {
                slides.forEach((slide) => {
                    slide.style.transform = '';
                });
            });
        }
    }

    /* ---------------------------------------------------------
       2. Minimalist Password Strength Meter (Register views)
       --------------------------------------------------------- */
    const meter = document.querySelector('[data-password-meter]');
    const passwordInput = document.getElementById('password');
    if (meter && passwordInput) {
        const label = meter.querySelector('[data-password-label]');
        const labels = ['Min. 8 characters', 'Weak password', 'Fair password', 'Good password', 'Strong password'];

        const evaluateStrength = (value) => {
            if (!value) return 0;
            let score = 0;
            if (value.length >= 8) score += 1;
            if (value.length >= 12) score += 1;
            if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score += 1;
            if (/\d/.test(value) || /[^A-Za-z0-9]/.test(value)) score += 1;
            return Math.min(4, Math.max(value.length > 0 ? 1 : 0, score));
        };

        const updateMeter = () => {
            const score = evaluateStrength(passwordInput.value);
            meter.dataset.strength = String(score);
            if (label) {
                label.textContent = labels[score];
            }
        };

        passwordInput.addEventListener('input', updateMeter);
        updateMeter();
    }

    /* ---------------------------------------------------------
       3. Owner Verification File Dropzone Visual State
       --------------------------------------------------------- */
    document.querySelectorAll('.pr-upload-zone input[type="file"]').forEach((fileInput) => {
        const zone = fileInput.closest('.pr-upload-zone');
        if (!zone) return;
        fileInput.addEventListener('change', () => {
            zone.classList.toggle('has-file', Boolean(fileInput.files && fileInput.files.length > 0));
        });
    });
});
