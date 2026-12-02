<?php

require_once __DIR__ . '/disputes.php';
require_once __DIR__ . '/../notifications.php';
requireRouteRole('player', __FILE__);
require_once __DIR__ . '/../private_storage.php';
require_once __DIR__ . '/../assets/dashboard_layout.php';

header('Cache-Control: private, no-store');

function playerEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function playerManilaTime(?string $value): string
{
    return $value === null ? '—' : (new DateTimeImmutable($value, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Asia/Manila'))->format('M j, Y g:i A');
}

function playerMoney(?string $value): string
{
    return $value === null ? '—' : '₱' . number_format((float) $value, 2);
}

function playerBadgeClass(string $status): string
{
    return match ($status) {
        'Confirmed', 'Approved', 'Paid' => 'pr-badge--success',
        'Held', 'Pending', 'Pending Verification' => 'pr-badge--warn',
        'Cancelled', 'Rejected', 'Expired', 'No-Show' => 'pr-badge--danger',
        default => '',
    };
}

$error = null;
$slots = [];
$bookings = [];
$rules = ['slot_hold_minutes' => 15, 'default_deposit_percent' => 20, 'settings_available' => false];
$schema = ['columns' => [], 'booking_ready' => false];
$bookingReady = false;
$search = '';
$date = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
try {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        throw new PlayerError('This dashboard accepts read-only requests.', 405);
    }
    $db = playerDb();
    $player = playerId($db);
    $searchInput = $_GET['search'] ?? '';
    $dateInput = $_GET['date'] ?? $date->format('Y-m-d');
    if (!is_string($searchInput) || !mb_check_encoding($searchInput, 'UTF-8')) {
        throw new PlayerError('Enter a valid facility search.', 400);
    }
    $search = mb_substr(trim($searchInput), 0, 100, 'UTF-8');
    $date = playerManilaDate($dateInput);
    $schema = playerSchemaCapabilities($db);
    $rules = playerRules($db, $schema);
    $bookingReady = $schema['booking_ready'] && $rules['settings_available'];
    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
    $notifications = userNotifications($db, $player);
    $disputes = playerDisputesAvailable($schema) ? playerDisputeRows($db, $player) : [];
    $slots = playerAvailableSlots($db, $search, $date, $schema);
    $bookings = playerReservations($db, $player, $schema);
} catch (PlayerError $exception) {
    http_response_code($exception->getCode());
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    http_response_code(503);
    error_log('PickleReserve Player dashboard error (' . get_class($exception) . ').');
    $error = 'The Player dashboard could not load its data. Please try again later.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PickleReserve | Find a Court</title>
    <link rel="stylesheet" href="../assets/ui.css">
    <style>
        .filters-bar {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 180px auto;
            gap: 12px;
            align-items: end;
            padding: 16px;
            background: var(--pr-surface-subtle);
            border: 1px solid var(--pr-border);
            border-radius: var(--pr-radius-md);
            margin-bottom: 14px;
        }
        .slot-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
            gap: 16px;
            margin-top: 16px;
        }
        .slot-card {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 16px;
            padding: 18px;
            border: 1px solid var(--pr-border);
            border-radius: var(--pr-radius-lg);
            background: var(--pr-surface);
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .slot-card:hover {
            border-color: var(--pr-border-strong);
            box-shadow: var(--pr-shadow-sm);
        }
        .slot-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
        }
        .slot-facility {
            font-size: 15.5px;
            font-weight: 700;
            line-height: 1.3;
        }
        .slot-court-tag {
            padding: 3px 9px;
            border-radius: 6px;
            background: var(--pr-green-soft);
            color: var(--pr-forest);
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }
        .slot-meta {
            display: grid;
            gap: 7px;
            color: var(--pr-ink-secondary);
            font-size: 13px;
        }
        .slot-meta-row {
            display: flex;
            align-items: flex-start;
            gap: 8px;
        }
        .slot-meta-row .pr-icon {
            margin-top: 2px;
            color: var(--pr-muted);
        }
        .slot-foot {
            padding-top: 14px;
            border-top: 1px solid var(--pr-border);
            display: grid;
            gap: 12px;
        }
        .slot-price-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }
        .slot-price {
            font-family: var(--pr-font-display);
            font-size: 18px;
            font-weight: 700;
            color: var(--pr-ink);
        }
        .slot-price small {
            font-family: var(--pr-font-sans);
            font-size: 12px;
            font-weight: 500;
            color: var(--pr-muted);
        }
        .slot-deposit {
            font-size: 12px;
            color: var(--pr-muted);
            font-weight: 500;
        }
        .slot-foot .pr-btn {
            width: 100%;
        }

        .booking-list {
            display: grid;
            gap: 14px;
        }
        .booking-card {
            padding: 18px 20px;
            border: 1px solid var(--pr-border);
            border-radius: var(--pr-radius-lg);
            background: var(--pr-surface);
        }
        .booking-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 10px;
        }
        .booking-title {
            font-size: 15.5px;
            font-weight: 700;
        }
        .booking-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 14px;
            color: var(--pr-ink-secondary);
            font-size: 13px;
        }
        .booking-meta span {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .booking-meta .pr-icon {
            color: var(--pr-muted);
        }
        .booking-ref {
            padding: 2px 8px;
            border-radius: 5px;
            background: var(--pr-surface-subtle);
            border: 1px solid var(--pr-border);
            font-size: 12px;
            font-weight: 600;
            color: var(--pr-ink-secondary);
        }
        .booking-panel {
            margin-top: 14px;
            padding: 14px 16px;
            border-radius: var(--pr-radius-md);
            background: var(--pr-surface-subtle);
            border: 1px solid var(--pr-border);
        }
        .booking-panel--warn {
            background: #FFFDF7;
            border-color: #F2DFAD;
        }
        .payment-form {
            display: grid;
            grid-template-columns: 180px minmax(0, 1fr) auto;
            gap: 12px;
            align-items: end;
            margin-top: 12px;
        }
        .booking-status-note {
            margin-top: 12px;
            display: flex;
            align-items: flex-start;
            gap: 8px;
            font-size: 13px;
            color: var(--pr-ink-secondary);
        }
        .booking-status-note .pr-icon {
            margin-top: 2px;
            color: var(--pr-green);
        }

        @media (max-width: 760px) {
            .filters-bar,
            .payment-form {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="pr-app">
<?php dashboardLayoutStart('player', 'dashboard', $error === null); ?>
    <div class="pr-wrap">
        <div class="pr-page-head">
            <div>
                <h1 class="pr-page-title">Find your next court</h1>
                <p class="pr-page-subtitle">
                    <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                    <span>One-hour pickleball sessions · All times shown in Asia/Manila</span>
                </p>
            </div>
        </div>
        <?php if (isset($notifications)) notificationBell($notifications); ?>

        <?php if ($error): ?>
            <div class="pr-notice pr-notice--error" role="alert">
                <?= pr_icon('alert-circle') ?>
                <div>
                    <?= playerEscape($error) ?>
                    <?php if (http_response_code() === 401): ?>
                        <div style="margin-top:8px;"><a class="pr-btn pr-btn--primary pr-btn--sm" href="../login.php">Sign in</a></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$error): ?>
            <div id="feedback" class="pr-notice pr-notice--error" role="status" hidden>
                <?= pr_icon('alert-circle') ?>
                <span data-feedback-text></span>
            </div>

            <?php if (!$bookingReady): ?>
                <div class="pr-notice pr-notice--info" role="status">
                    <?= pr_icon('info') ?>
                    <span>Court discovery and booking history are available. New holds are temporarily disabled while the booking database setup is completed.</span>
                </div>
            <?php endif; ?>

            <section class="pr-card" aria-labelledby="search-heading">
                <div class="pr-card-head">
                    <h2 class="pr-card-title" id="search-heading">
                        <?= pr_icon('court') ?>
                        <span>Available courts</span>
                    </h2>
                    <span class="pr-small pr-mono"><?= count($slots) ?> open <?= count($slots) === 1 ? 'slot' : 'slots' ?> · <?= playerEscape($date->format('M j, Y')) ?></span>
                </div>

                <div class="pr-card-body">
                    <form method="get" class="filters-bar">
                        <label class="pr-field">
                            <span>Facility or location</span>
                            <input class="pr-input" type="search" name="search" value="<?= playerEscape($search) ?>" maxlength="100" placeholder="Search facility, barangay, address, or court">
                        </label>
                        <label class="pr-field">
                            <span>Play date</span>
                            <input class="pr-input" type="date" name="date" value="<?= playerEscape($date->format('Y-m-d')) ?>" required>
                        </label>
                        <button class="pr-btn pr-btn--primary" type="submit">
                            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                            <span>Search courts</span>
                        </button>
                    </form>

                    <p class="pr-small">Only published facilities and currently open one-hour schedules appear here. Ratings are not available yet.<?= !$rules['settings_available'] ? ' Deposit settings are not configured yet.' : '' ?></p>

                    <?php if (!$slots): ?>
                        <div class="pr-empty">
                            <div class="pr-empty-icon"><?= pr_icon('calendar', 'pr-icon pr-icon--lg') ?></div>
                            <p>No available courts were found for <?= playerEscape($date->format('M j, Y')) ?>. Try another date or adjust your search.</p>
                        </div>
                    <?php else: ?>
                        <div class="slot-grid">
                            <?php foreach ($slots as $slot): ?>
                                <?php $depositPercent = $slot['deposit_percent'] === null ? $rules['default_deposit_percent'] : (int) $slot['deposit_percent']; ?>
                                <article class="slot-card">
                                    <div>
                                        <div class="slot-top">
                                            <h3 class="slot-facility"><?= playerEscape($slot['facility_name']) ?></h3>
                                            <span class="slot-court-tag"><?= playerEscape($slot['court_name']) ?></span>
                                        </div>

                                        <div class="slot-meta">
                                            <div class="slot-meta-row">
                                                <?= pr_icon('map-pin', 'pr-icon pr-icon--sm') ?>
                                                <span><?= playerEscape($slot['barangay_name']) ?> · <?= playerEscape($slot['address']) ?></span>
                                            </div>
                                            <?php if ($slot['contact_number']): ?>
                                                <div class="slot-meta-row">
                                                    <?= pr_icon('phone', 'pr-icon pr-icon--sm') ?>
                                                    <span><?= playerEscape($slot['contact_number']) ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <div class="slot-meta-row pr-mono">
                                                <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                                                <span><?= playerEscape(playerManilaTime($slot['start_time'])) ?>–<?= playerEscape((new DateTimeImmutable($slot['end_time'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Manila'))->format('g:i A')) ?></span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="slot-foot">
                                        <div class="slot-price-row">
                                            <span class="slot-price pr-mono"><?= playerEscape(playerMoney($slot['hourly_rate'])) ?> <small>/ hour</small></span>
                                            <span class="slot-deposit"><?= $slot['deposit_percent'] === null ? 'Proposed ' : '' ?><?= $depositPercent ?>% deposit</span>
                                        </div>

                                        <form method="post" action="actions.php" data-player-action>
                                            <input type="hidden" name="csrf_token" value="<?= playerEscape($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="create_hold">
                                            <input type="hidden" name="schedule_id" value="<?= (int) $slot['schedule_id'] ?>">
                                            <button class="pr-btn pr-btn--primary" type="submit" <?= $bookingReady ? '' : 'disabled title="Booking setup is still being completed"' ?>>
                                                <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                                                <span>Hold slot for <?= (int) $rules['slot_hold_minutes'] ?> minutes</span>
                                            </button>
                                        </form>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="pr-card" id="bookings" aria-labelledby="bookings-heading">
                <div class="pr-card-head">
                    <h2 class="pr-card-title" id="bookings-heading">
                        <?= pr_icon('calendar') ?>
                        <span>My reservations</span>
                    </h2>
                    <span class="pr-small pr-mono"><?= count($bookings) ?> <?= count($bookings) === 1 ? 'booking' : 'bookings' ?></span>
                </div>

                <div class="pr-card-body">
                    <?php if (!$bookings): ?>
                        <div class="pr-empty">
                            <div class="pr-empty-icon"><?= pr_icon('court', 'pr-icon pr-icon--lg') ?></div>
                            <p>You do not have any reservations yet. Search available courts above to hold your first slot.</p>
                        </div>
                    <?php else: ?>
                        <div class="booking-list">
                            <?php foreach ($bookings as $booking): ?>
                                <?php $held = $booking['reservation_status'] === 'Held'; ?>
                                <article class="booking-card" id="booking-<?= (int) $booking['reservation_id'] ?>">
                                    <div class="booking-top">
                                        <div>
                                            <h3 class="booking-title"><?= playerEscape($booking['facility_name']) ?> · <?= playerEscape($booking['court_name']) ?></h3>
                                        </div>
                                        <span class="pr-badge <?= playerBadgeClass((string) $booking['reservation_status']) ?>">
                                            <?= playerEscape($booking['reservation_status']) ?>
                                        </span>
                                    </div>

                                    <div class="booking-meta pr-mono">
                                        <span class="booking-ref">#<?= playerEscape($booking['booking_reference']) ?></span>
                                        <span><?= pr_icon('clock', 'pr-icon pr-icon--sm') ?><?= playerEscape(playerManilaTime($booking['start_time'])) ?></span>
                                        <span><?= pr_icon('credit-card', 'pr-icon pr-icon--sm') ?>Hourly: <strong><?= playerEscape(playerMoney($booking['agreed_amount'])) ?></strong> · Deposit: <strong><?= playerEscape(playerMoney($booking['deposit_amount_snapshot'])) ?></strong></span>
                                    </div>

                                    <?php if ($held): ?>
                                        <div class="booking-panel booking-panel--warn">
                                            <p class="pr-small" style="color:var(--pr-warn-text);">
                                                <strong>Unpaid hold expires <?= playerEscape(playerManilaTime($booking['hold_expires_at'])) ?>.</strong>
                                                PickleReserve does not store facility payment account details. Confirm the destination with the facility before sending a deposit, then upload your receipt. An Owner must verify it before the booking is confirmed.
                                            </p>
                                            <?php if ((float) $booking['deposit_amount_snapshot'] > 0): ?>
                                                <form method="post" action="actions.php" enctype="multipart/form-data" class="payment-form" data-player-action>
                                                    <input type="hidden" name="csrf_token" value="<?= playerEscape($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="action" value="submit_receipt">
                                                    <input type="hidden" name="reservation_id" value="<?= (int) $booking['reservation_id'] ?>">
                                                    <label class="pr-field">
                                                        <span>Payment method</span>
                                                        <select class="pr-select" name="payment_method" required>
                                                            <option value="GCash">GCash</option>
                                                            <option value="Bank Transfer">Bank transfer</option>
                                                        </select>
                                                    </label>
                                                    <label class="pr-field">
                                                        <span>Receipt (JPG, PNG, or PDF; max 5 MB)</span>
                                                        <input class="pr-input" type="file" name="receipt" accept="image/jpeg,image/png,application/pdf" required>
                                                    </label>
                                                    <button class="pr-btn pr-btn--primary" type="submit">
                                                        <?= pr_icon('upload', 'pr-icon pr-icon--sm') ?>
                                                        <span>Submit receipt</span>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <p class="pr-small" style="margin-top:8px;">No deposit is due for this court. The Owner still needs to confirm the reservation.</p>
                                            <?php endif; ?>
                                        </div>
                                    <?php elseif ($booking['payment_status'] === 'Pending Verification'): ?>
                                        <div class="booking-status-note">
                                            <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                                            <span>Deposit receipt submitted; waiting for the facility Owner to verify it. The booking is not confirmed yet.</span>
                                        </div>
                                    <?php elseif ($booking['payment_status'] === 'Paid'): ?>
                                        <div class="booking-status-note">
                                            <?= pr_icon('check-circle', 'pr-icon pr-icon--sm') ?>
                                            <span>Deposit verified and recorded. Payment status: applied according to the current manual process.</span>
                                        </div>
                                    <?php endif; ?>
                                    <?php $dispute = $disputes[$booking['reservation_id']] ?? null; ?>
                                    <?php if ($dispute && $dispute['dispute_id'] !== null): ?>
                                        <p>Dispute: <?= playerEscape($dispute['decision'] === null ? 'Open' : str_replace('_', ' ', $dispute['decision'])) ?></p>
                                        <?php if ($dispute['decision_reason'] !== null): ?><p><?= playerEscape($dispute['decision_reason']) ?></p><?php endif; ?>
                                    <?php elseif ($dispute && playerDisputeEligible($dispute['reservation_status'],
                                        (bool) $dispute['refund_required'] && $dispute['refund_done_at'] === null,
                                        $dispute['end_time'], (int) ($dispute['dispute_window_snapshot'] ?? 48), gmdate('Y-m-d H:i:s'))): ?>
                                        <form method="post" action="actions.php" enctype="multipart/form-data" data-player-action>
                                            <input type="hidden" name="action" value="open_dispute">
                                            <input type="hidden" name="csrf_token" value="<?= playerEscape($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="reservation_id" value="<?= (int) $booking['reservation_id'] ?>">
                                            <label class="pr-field"><span>Dispute reason</span><textarea class="pr-textarea" name="reason" maxlength="500" required></textarea></label>
                                            <label class="pr-field"><span>Optional evidence (JPG, PNG, or PDF)</span>
                                                <input class="pr-input" type="file" name="evidence" accept="image/jpeg,image/png,application/pdf"></label>
                                            <button class="pr-btn pr-btn--secondary" type="submit">Open dispute</button>
                                        </form>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>
<?php dashboardLayoutEnd('player'); ?>

<script>
    const feedback = document.querySelector('#feedback');
    const feedbackText = feedback ? feedback.querySelector('[data-feedback-text]') : null;
    for (const form of document.querySelectorAll('[data-player-action]')) {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = form.querySelector('button');
            if (button.disabled) return;
            button.disabled = true;
            if (feedback) feedback.hidden = true;
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'application/json' }
                });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'The request could not be completed.');
                window.location.assign(result.redirect || 'dashboard.php#bookings');
            } catch (error) {
                const msg = error instanceof SyntaxError
                    ? 'The server could not confirm the request. Reload before trying again.'
                    : error.message;
                if (feedbackText) feedbackText.textContent = msg;
                if (feedback) {
                    feedback.hidden = false;
                    feedback.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
                button.disabled = false;
            }
        });
    }
</script>
</body>
</html>
