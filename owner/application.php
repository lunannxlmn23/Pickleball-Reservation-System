<?php

require_once __DIR__ . '/owner_data.php';
requireRouteRole('owner', __FILE__);
require_once __DIR__ . '/../assets/icons.php';

startAuthSession();
header('Cache-Control: private, no-store');

function applicationEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$error = null;
$application = null;
$role = null;
try {
    $userId = ownerSessionId();
    $db = ownerDb();
    $account = ownerRows($db, 'SELECT role FROM users WHERE id = ?', [$userId])[0] ?? null;
    $role = $account['role'] ?? null;
    if (!in_array($role, routeRoles('owner', basename(__FILE__)), true)) {
        throw new OwnerError('Player or Owner access is required.', 403);
    }
    $application = ownerRows($db, 'SELECT * FROM owner_applications WHERE user_id = ?', [$userId])[0] ?? null;
    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
} catch (OwnerError $exception) {
    http_response_code($exception->getCode());
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    http_response_code(503);
    error_log('PickleReserve Owner application error (' . get_class($exception) . ').');
    $error = 'Owner application status is unavailable. Try again.';
}

$canApply = ownerApplicationCanSubmit($role, $application['application_status'] ?? null);
$backHref = $role === 'owner' ? 'dashboard.php' : '../player/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PickleReserve | Become an Owner</title>
    <link rel="stylesheet" href="../assets/ui.css">
    <style>
        .app-form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        .app-form-full {
            grid-column: 1 / -1;
        }
        .upload-box {
            padding: 14px;
            border: 1px dashed var(--pr-border-strong);
            border-radius: var(--pr-radius-md);
            background: var(--pr-surface-subtle);
        }
        .upload-box .pr-field {
            gap: 8px;
        }
        .status-hero {
            display: flex;
            align-items: flex-start;
            gap: 14px;
        }
        .status-hero-icon {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            display: grid;
            place-items: center;
            flex: 0 0 auto;
        }
        .status-hero-icon--success {
            background: var(--pr-success-bg);
            color: var(--pr-success-text);
        }
        .status-hero-icon--warn {
            background: var(--pr-warn-bg);
            color: var(--pr-warn-text);
        }
        .form-footer {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
            padding-top: 16px;
            margin-top: 8px;
            border-top: 1px solid var(--pr-border);
        }
        @media (max-width: 640px) {
            .app-form-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="pr-app">
<header class="pr-header">
    <div class="pr-wrap pr-header-inner">
        <a class="pr-brand" href="<?= applicationEscape($backHref) ?>">
            <?= pr_brand_mark('dark') ?>
            <span class="pr-brand-title">PickleReserve</span>
            <span class="pr-brand-role">Owner Application</span>
        </a>
        <div class="pr-header-actions">
            <a class="pr-header-link" href="<?= applicationEscape($backHref) ?>">
                <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                <span>Back to dashboard</span>
            </a>
        </div>
    </div>
</header>

<main class="pr-main">
    <div class="pr-wrap--narrow">
        <div class="pr-page-head">
            <div>
                <h1 class="pr-page-title">Become a PickleReserve Owner</h1>
                <p class="pr-page-subtitle">Apply to manage pickleball facilities, schedules, and player bookings.</p>
            </div>
        </div>

        <?php if ($error): ?>
            <div class="pr-notice pr-notice--error" role="alert">
                <?= pr_icon('alert-circle') ?>
                <span><?= applicationEscape($error) ?></span>
            </div>
        <?php elseif ($role === 'owner'): ?>
            <section class="pr-card">
                <div class="pr-card-body status-hero">
                    <div class="status-hero-icon status-hero-icon--success">
                        <?= pr_icon('check-circle', 'pr-icon pr-icon--lg') ?>
                    </div>
                    <div>
                        <h2 style="font-size:18px;margin-bottom:6px;">Application approved</h2>
                        <p class="pr-muted" style="margin-bottom:16px;">Your account has active Owner access. You can manage your assigned facilities and court schedules now.</p>
                        <a class="pr-btn pr-btn--primary" href="dashboard.php">
                            <span>Open Owner dashboard</span>
                            <?= pr_icon('arrow-right', 'pr-icon pr-icon--sm') ?>
                        </a>
                    </div>
                </div>
            </section>
        <?php elseif ($application && $application['application_status'] === 'pending'): ?>
            <section class="pr-card">
                <div class="pr-card-body status-hero">
                    <div class="status-hero-icon status-hero-icon--warn">
                        <?= pr_icon('clock', 'pr-icon pr-icon--lg') ?>
                    </div>
                    <div>
                        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:6px;">
                            <h2 style="font-size:18px;">Application submitted</h2>
                            <span class="pr-badge pr-badge--warn">Waiting for Admin review</span>
                        </div>
                        <p style="margin-bottom:6px;font-weight:600;color:var(--pr-ink);">
                            <?= applicationEscape($application['business_name'] ?? 'Business details submitted') ?>
                            <span class="pr-muted pr-mono" style="font-weight:400;"> · Submitted <?= applicationEscape($application['application_date']) ?></span>
                        </p>
                        <p class="pr-muted">You can continue booking courts with your Player account while our Admin team reviews your verification documents.</p>
                    </div>
                </div>
            </section>
        <?php elseif ($canApply): ?>
            <?php if ($application && $application['rejection_reason']): ?>
                <div class="pr-notice pr-notice--error" role="alert">
                    <?= pr_icon('alert-circle') ?>
                    <span><strong>Previous application decision:</strong> <?= applicationEscape($application['rejection_reason']) ?>. Update your details and resubmit below.</span>
                </div>
            <?php endif; ?>

            <section class="pr-card">
                <div class="pr-card-head">
                    <h2 class="pr-card-title">
                        <?= pr_icon('briefcase') ?>
                        <span>Application details</span>
                    </h2>
                </div>
                <div class="pr-card-body">
                    <div class="pr-notice pr-notice--info" style="margin-bottom:20px;">
                        <?= pr_icon('shield-check') ?>
                        <span>Upload one business document and one facility document. Files are kept in private storage and are only available to Admin reviewers.</span>
                    </div>

                    <div id="feedback" class="pr-notice pr-notice--error" role="alert" hidden>
                        <?= pr_icon('alert-circle') ?>
                        <span data-feedback-text></span>
                    </div>

                    <form method="post" action="application_action.php" enctype="multipart/form-data" data-application-form>
                        <input type="hidden" name="csrf_token" value="<?= applicationEscape($_SESSION['csrf_token']) ?>">

                        <div class="app-form-grid">
                            <label class="pr-field app-form-full">
                                <span>Business or organization name</span>
                                <input class="pr-input" name="business_name" required maxlength="150" placeholder="e.g. Metro Pickleball Club" value="<?= applicationEscape($application['business_name'] ?? '') ?>">
                            </label>

                            <label class="pr-field">
                                <span>Applicant type</span>
                                <select class="pr-select" name="business_type" required>
                                    <?php foreach (['individual' => 'Individual', 'company' => 'Company', 'community' => 'Community group', 'other' => 'Other'] as $value => $label): ?>
                                        <option value="<?= applicationEscape($value) ?>"<?= ($application['business_type'] ?? 'individual') === $value ? ' selected' : '' ?>><?= applicationEscape($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>

                            <label class="pr-field">
                                <span>Contact number</span>
                                <input class="pr-input" name="contact_number" required maxlength="30" autocomplete="tel" placeholder="e.g. 0917 123 4567" value="<?= applicationEscape($application['contact_number'] ?? '') ?>">
                            </label>

                            <label class="pr-field app-form-full">
                                <span>Business or facility address</span>
                                <textarea class="pr-textarea" name="business_address" required maxlength="500" placeholder="Street address, barangay, and city"><?= applicationEscape($application['business_address'] ?? '') ?></textarea>
                            </label>

                            <div class="upload-box">
                                <label class="pr-field">
                                    <span>Business document (JPG, PNG, or PDF · max 5 MB)</span>
                                    <input class="pr-input" type="file" name="business_document" accept="image/jpeg,image/png,application/pdf" required>
                                </label>
                            </div>

                            <div class="upload-box">
                                <label class="pr-field">
                                    <span>Facility document (JPG, PNG, or PDF · max 5 MB)</span>
                                    <input class="pr-input" type="file" name="facility_document" accept="image/jpeg,image/png,application/pdf" required>
                                </label>
                            </div>
                        </div>

                        <div class="form-footer">
                            <a class="pr-btn pr-btn--secondary" href="<?= applicationEscape($backHref) ?>">Cancel</a>
                            <button class="pr-btn pr-btn--primary" type="submit">
                                <?= pr_icon('upload', 'pr-icon pr-icon--sm') ?>
                                <span>Submit application</span>
                            </button>
                        </div>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </div>
</main>

<?php if ($canApply): ?>
<script>
    const form = document.querySelector('[data-application-form]');
    const feedback = document.querySelector('#feedback');
    const feedbackText = feedback ? feedback.querySelector('[data-feedback-text]') : null;
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        if (feedback) feedback.hidden = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json' }
            });
            const result = await response.json().catch(() => {
                if (response.status === 413) throw new Error('Files too large for this server. Each document must be 5 MB or smaller.');
                throw new SyntaxError();
            });
            if (!response.ok || !result.success) throw new Error(result.message || 'Application could not be submitted.');
            window.location.assign(result.redirect || 'application.php');
        } catch (error) {
            const msg = error instanceof SyntaxError
                ? 'The server could not confirm the submission. Reload before trying again.'
                : error.message;
            if (feedbackText) feedbackText.textContent = msg;
            if (feedback) feedback.hidden = false;
            button.disabled = false;
        }
    });
</script>
<?php endif; ?>
</body>
</html>
