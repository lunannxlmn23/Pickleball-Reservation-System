<?php

function playerReceiptLinks(int $id, array $booking): void
{
    if (!paymentReceiptAvailable($booking['payment_status'] ?? null, !empty($booking['has_receipt']), $booking['demo_paid_at'] ?? null)) {
        return;
    }
    ?>
    <a class="pr-btn pr-btn--secondary" href="payment_receipt.php?id=<?= $id ?>" target="_blank" rel="noopener">
        <?= pr_icon('file-text', 'pr-icon pr-icon--sm') ?><span>View Receipt</span>
    </a>
    <a class="pr-btn pr-btn--secondary" href="payment_receipt.php?id=<?= $id ?>&amp;download=1">
        <?= pr_icon('download', 'pr-icon pr-icon--sm') ?><span>Download PDF</span>
    </a>
    <?php if (!empty($booking['has_receipt'])): ?>
        <a class="pr-btn pr-btn--ghost" href="payment_receipt.php?id=<?= $id ?>&amp;original=1">
            <span>Download Uploaded Proof</span>
        </a>
    <?php endif; ?>
    <?php
}

function playerRefundRequest(int $id, array $data): void
{
    $booking = $data['booking'];
    if (($booking['cancelled_by'] ?? null) === 'player') {
        $message = $booking['demo_paid_at'] !== null ? 'Test refund request recorded.'
            : (($booking['refund_done_at'] ?? null) === null ? 'Refund requested. The facility will review it.' : 'Refund recorded by the facility.');
        echo '<p class="pr-small" role="status">' . playerEscape($message) . '</p>';
        return;
    }
    if (empty($data['canRequestRefund'])) {
        if (!empty($data['refundWindowClosed'])) {
            echo '<p class="pr-small">The refund request window has closed.</p>';
        }
        return;
    }
    ?>
    <form method="post" action="actions.php" class="pr-form-stack" data-player-action
        data-player-confirm="Cancel this reservation and request a refund? The court slot will be released.">
        <?php playerField('request_refund', $id); ?>
        <p class="pr-small">Request a refund before <strong><?= playerEscape(playerLocal($data['refundCutoff'])->format('M j, g:i A')) ?></strong> (Manila), while you haven’t checked in.</p>
        <button class="pr-btn pr-btn--secondary" type="submit">Request Refund</button>
    </form>
    <?php
}
denyDirectAccess(__FILE__);

function playerStatus(string $status): void
{
    $class = match ($status) {
        'Confirmed', 'Approved', 'Checked In' => 'success',
        'Completed' => 'completed',
        'Pending' => 'warn',
        'Held' => 'info',
        'No-Show' => 'noshow',
        'Rejected' => 'rejected',
        'Cancelled' => 'danger',
        'Expired' => 'neutral',
        default => 'neutral',
    };
    ?><span class="pr-badge pr-badge--<?= $class ?>"><?= playerEscape($status) ?></span><?php
}

function playerHeading(string $title, string $subtitle, bool $book = false, string $eyebrow = '', string $rightBadge = ''): void
{
    ?>
    <div class="pr-page-head">
        <div>
            <?php if ($eyebrow !== ''): ?>
                <p class="pr-eyebrow"><?= pr_icon('calendar', 'pr-icon pr-icon--sm') ?><span><?= playerEscape($eyebrow) ?></span></p>
            <?php endif; ?>
            <h1 class="pr-page-title"><?= playerEscape($title) ?></h1>
            <p class="pr-page-subtitle"><?= playerEscape($subtitle) ?></p>
        </div>
        <?php if ($book): ?>
            <a class="pr-btn pr-btn--primary" href="<?= playerUrl('book') ?>"><?= pr_icon('plus', 'pr-icon pr-icon--sm') ?><span>Book New Court</span></a>
        <?php elseif ($rightBadge !== ''): ?>
            <span class="pr-badge pr-badge--success pr-badge--dot"><?= playerEscape($rightBadge) ?></span>
        <?php endif; ?>
    </div>
    <?php
}

function playerCourtPhotosList(array $court, array $gallery = []): array
{
    $valid = [];
    $seen = [];
    foreach ($gallery as $item) {
        $path = is_array($item) ? ($item['photo_path'] ?? null) : (is_string($item) ? $item : null);
        if (is_string($path) && !isset($seen[$path])
            && preg_match('#\Aassets/uploads/courts/court_\d+_[a-f0-9]+\.(jpg|png|webp)\z#', $path) === 1) {
            $seen[$path] = true;
            $valid[] = $path;
        }
    }
    if (!$valid && is_string($court['photo_path'] ?? null)
        && preg_match('#\Aassets/uploads/courts/court_\d+_[a-f0-9]+\.(jpg|png|webp)\z#', $court['photo_path']) === 1) {
        $valid[] = $court['photo_path'];
    }
    return $valid;
}

function playerCourtCarousel(array $court, array $gallery = [], string $variant = 'hero', bool $showThumbs = false): void
{
    $photos = playerCourtPhotosList($court, $gallery);
    $count = count($photos);
    if ($count === 0) {
        ?>
        <div class="pr-carousel pr-carousel--<?= playerEscape($variant) ?>">
            <div class="pr-carousel-viewport">
                <figure class="pr-carousel-slide pr-court-thumb" style="width:100%;height:100%;border-radius:0;">
                    <img src="../assets/images/pickleball_court.jpg" alt="<?= playerEscape($court['court_name'] . ' illustrative court view') ?>">
                    <figcaption>Illustrative photo</figcaption>
                </figure>
            </div>
        </div>
        <?php
        return;
    }
    ?>
    <div class="pr-carousel pr-carousel--<?= playerEscape($variant) ?>" data-carousel tabindex="0" aria-label="<?= playerEscape($court['court_name'] . ' photo gallery') ?>">
        <div class="pr-carousel-viewport">
            <div class="pr-carousel-track" data-carousel-track>
                <?php foreach ($photos as $idx => $path): ?>
                    <figure class="pr-carousel-slide">
                        <img src="../<?= playerEscape($path) ?>" alt="<?= playerEscape($court['court_name'] . ' photo ' . ($idx + 1) . ' of ' . $count) ?>">
                    </figure>
                <?php endforeach; ?>
            </div>
            <?php if ($count > 1): ?>
                <button type="button" class="pr-carousel-btn pr-carousel-btn--prev" data-carousel-prev aria-label="Previous photo">
                    <?= pr_icon('chevron-left', 'pr-icon pr-icon--sm') ?>
                </button>
                <button type="button" class="pr-carousel-btn pr-carousel-btn--next" data-carousel-next aria-label="Next photo">
                    <?= pr_icon('chevron-right', 'pr-icon pr-icon--sm') ?>
                </button>
                <span class="pr-carousel-counter" data-carousel-counter>1 / <?= $count ?></span>
                <div class="pr-carousel-dots" role="tablist" aria-label="Court photos">
                    <?php foreach ($photos as $idx => $_): ?>
                        <button type="button" class="pr-carousel-dot" data-carousel-dot="<?= $idx ?>" aria-selected="<?= $idx === 0 ? 'true' : 'false' ?>" aria-label="Show photo <?= $idx + 1 ?>"></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($showThumbs && $count > 1): ?>
            <div class="pr-carousel-thumbs" role="tablist" aria-label="Court photo thumbnails">
                <?php foreach ($photos as $idx => $path): ?>
                    <button type="button" class="pr-carousel-thumb" data-carousel-thumb="<?= $idx ?>" aria-selected="<?= $idx === 0 ? 'true' : 'false' ?>" aria-label="View photo <?= $idx + 1 ?>">
                        <img src="../<?= playerEscape($path) ?>" alt="">
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

function playerCourtMedia(array $court, bool $showBadge = true, array $gallery = []): void
{
    $photos = playerCourtPhotosList($court, $gallery);
    ?>
    <div class="pr-court-main">
        <?php if (count($photos) > 1): ?>
            <?php playerCourtCarousel($court, $gallery, 'card', false); ?>
        <?php else: ?>
            <figure class="pr-court-thumb">
                <?php if ($photos): ?>
                    <img src="../<?= playerEscape($photos[0]) ?>" alt="<?= playerEscape($court['court_name']) ?>" width="176" height="112">
                <?php else: ?>
                    <img src="../assets/images/pickleball_court.jpg" alt="<?= playerEscape($court['court_name'] . ' illustrative court view') ?>" width="176" height="112">
                    <figcaption>Illustrative photo</figcaption>
                <?php endif; ?>
            </figure>
        <?php endif; ?>
        <div class="pr-court-copy">
            <div class="pr-court-title-row">
                <h3><?= playerEscape($court['court_name']) ?></h3>
                <?php if ($showBadge): ?>
                    <span class="pr-badge pr-badge--success pr-badge--dot">Available</span>
                <?php endif; ?>
                <?php if (!empty($court['facility_type'])): ?>
                    <span class="pr-tag"><?= pr_icon('building', 'pr-icon pr-icon--sm') ?><?= playerEscape($court['facility_type']) ?></span>
                <?php endif; ?>
            </div>
            <p class="pr-court-loc">
                <?= pr_icon('map-pin', 'pr-icon pr-icon--sm') ?>
                <span><?= playerEscape($court['facility_name']) ?> · <?= !empty($court['barangay_name']) && !empty($court['address'])
                    ? playerEscape($court['address'] . ' · ' . $court['barangay_name']) : 'Court address unavailable' ?></span>
            </p>
            <?php if (!empty($court['description'])): ?>
                <p class="pr-small"><?= playerEscape($court['description']) ?></p>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

function playerBookingTable(array $rows): void
{
    if (!$rows) {
        ?>
        <div class="pr-empty">
            <div class="pr-empty-icon"><?= pr_icon('calendar', 'pr-icon pr-icon--lg') ?></div>
            <p>No reservations to show yet. Browse available courts to book your next one-hour session.</p>
        </div>
        <?php
        return;
    }
    ?>
    <div class="pr-table-wrap">
        <table class="pr-table pr-player-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Court</th>
                    <th scope="col" role="columnheader">Date &amp; Time</th>
                    <th scope="col" role="columnheader">Status</th>
                    <th scope="col" role="columnheader" style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                <?php foreach ($rows as $row): ?>
                    <?php
                    $start = playerLocal($row['start_time']);
                    $end = playerLocal($row['end_time']);
                    $liveHold = $row['reservation_status'] === 'Held'
                        && !empty($row['hold_expires_at'])
                        && $row['hold_expires_at'] > gmdate('Y-m-d H:i:s')
                        && (float) ($row['deposit_amount_snapshot'] ?? 0) > 0;
                    ?>
                    <tr role="row">
                        <td role="cell" data-label="Court">
                            <strong><?= playerEscape($row['court_name']) ?></strong>
                            <span class="pr-cell-sub"><?= playerEscape($row['facility_name']) ?></span>
                        </td>
                        <td role="cell" data-label="Date &amp; Time" class="pr-mono">
                            <strong><?= playerEscape($start->format('M j, Y')) ?></strong>
                            <span class="pr-cell-sub"><?= playerEscape($start->format('g:i A') . ' – ' . $end->format('g:i A')) ?></span>
                        </td>
                        <td role="cell" data-label="Status">
                            <?php playerStatus($row['reservation_status']); ?>
                            <span class="pr-cell-sub"><?= playerEscape(reservationPaymentLabel($row)) ?></span>
                        </td>
                        <td role="cell" data-label="Actions" style="text-align:right;">
                            <div style="display:inline-flex;align-items:center;gap:6px;justify-content:flex-end;">
                                <?php if ($liveHold): ?>
                                    <a class="pr-btn pr-btn--primary pr-btn--sm" href="<?= playerUrl('book', ['step' => 'pay', 'id' => $row['reservation_id']]) ?>">Pay Deposit</a>
                                <?php endif; ?>
                                <a class="pr-action-icon pr-action-icon--view" href="<?= playerUrl('reservations', ['id' => $row['reservation_id']]) ?>" title="View reservation details" aria-label="View details for <?= playerEscape($row['court_name']) ?>">
                                    <?= pr_icon('eye') ?>
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function playerReservationTime(array $row): string
{
    return playerEscape(playerLocal($row['start_time'])->format('D, M j, Y · g:i A') . ' – ' . playerLocal($row['end_time'])->format('g:i A'));
}

function playerPasswordField(string $id, string $name, string $label, string $autocomplete): void
{
    ?>
    <label class="pr-field">
        <span><?= playerEscape($label) ?></span>
        <span class="pr-password-wrap">
            <input class="pr-input" type="password" id="<?= playerEscape($id) ?>" name="<?= playerEscape($name) ?>" required autocomplete="<?= playerEscape($autocomplete) ?>" placeholder="••••••••">
            <button type="button" class="pr-eye-btn" data-toggle-password="<?= playerEscape($id) ?>" aria-label="Show password" aria-pressed="false">
                <?= pr_icon('eye', 'pr-icon pr-eye-on') ?>
                <?= pr_icon('eye-off', 'pr-icon pr-eye-off') ?>
            </button>
        </span>
    </label>
    <?php
}

function playerCourtTimes(array $court, array $slots, array $filters): void
{
    ?>
    <ul class="pr-discovery-times">
        <?php foreach ($slots as $slot): ?>
            <?php $start = playerLocal($slot['start_time'])->format('g:i A');
            $end = playerLocal($slot['end_time'])->format('g:i A'); ?>
            <li><a class="pr-btn pr-btn--secondary pr-btn--sm"
                href="<?= playerUrl('book', ['step' => 'review', 'court' => $court['court_id'], 'id' => $slot['schedule_id']] + $filters) ?>"
                aria-label="<?= playerEscape('Reserve ' . $court['court_name'] . ' from ' . $start . ' to ' . $end) ?>">
                <?= playerEscape($start . ' – ' . $end) ?>
            </a></li>
        <?php endforeach; ?>
    </ul>
    <?php
}

function renderPlayerDashboard(string $view, string $step, ?int $id, array $data): void
{
?>
<?php if ($view === 'dashboard'): ?>
    <?php ['metrics' => $metrics, 'available' => $available, 'bookings' => $bookings, 'today' => $today,
        'courtPreview' => $courtPreview] = $data;
    $todayFilter = ['date' => $today->format('Y-m-d')]; ?>
    <header class="pr-workspace-heading">
        <h1 class="pr-page-title">Player Dashboard</h1>
    </header>

    <section class="pr-metrics pr-workspace-metrics" aria-label="Booking activity">
        <article class="pr-metric-card">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Upcoming Reservations</span>
            </div>
            <div>
                <p class="pr-metric-value"><?= number_format((int) $metrics['upcoming']) ?></p>
            </div>
        </article>

        <article class="pr-metric-card">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Total Bookings</span>
            </div>
            <div>
                <p class="pr-metric-value"><?= number_format((int) $metrics['total']) ?></p>
            </div>
        </article>

        <article class="pr-metric-card">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Available Courts Today</span>
            </div>
            <div>
                <p class="pr-metric-value"><?= number_format((int) $available) ?></p>
                <p class="pr-metric-sub"><?= (int) $available === 1 ? 'Court' : 'Courts' ?></p>
            </div>
        </article>

        <article class="pr-metric-card">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Cancelled Bookings</span>
            </div>
            <div>
                <p class="pr-metric-value"><?= number_format((int) $metrics['cancelled']) ?></p>
            </div>
        </article>
    </section>

    <section class="pr-card pr-workspace-focus pr-today-courts-section" aria-labelledby="player-today-courts">
        <div class="pr-card-head">
            <div>
                <h2 class="pr-card-title" id="player-today-courts">Available Courts Today</h2>
                <p class="pr-small"><?= playerEscape($today->format('D, M j, Y')) ?></p>
            </div>
            <a class="pr-btn pr-btn--primary pr-btn--sm" href="<?= playerUrl('book') ?>">
                View All Courts <?= pr_icon('arrow-right', 'pr-icon pr-icon--sm') ?>
            </a>
        </div>
        <div class="pr-card-body">
            <?php if (!$courtPreview): ?>
                <p class="pr-muted">No courts have open slots left today. View all courts to check another date.</p>
            <?php else: ?>
                <div class="pr-today-courts-grid">
                    <?php foreach ($courtPreview as ['court' => $court, 'slots' => $slots]): ?>
                        <article class="pr-court-card pr-discovery-card pr-today-court-card" data-court-preview>
                            <div class="pr-discovery-overview">
                                <div class="pr-today-court-info">
                                    <h3><?= playerEscape($court['court_name']) ?></h3>
                                    <p class="pr-small"><?= playerEscape(implode(' · ', array_filter([
                                        $court['facility_name'], $court['barangay_name'], $court['address'],
                                    ]))) ?></p>
                                </div>
                                <span class="pr-discovery-price"><strong><?= playerMoney($court['hourly_rate']) ?></strong> / hr</span>
                            </div>
                            <?php playerCourtTimes($court, $slots, $todayFilter); ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="pr-card pr-workspace-recent">
        <div class="pr-card-head">
            <h2 class="pr-card-title">Recent Reservations</h2>
            <a class="pr-btn pr-btn--secondary" href="<?= playerUrl('book') ?>">
                <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                <span>Book New Court</span>
            </a>
        </div>
        <?php playerBookingTable($bookings); ?>
        <footer class="pr-table-footer">
            <span class="pr-mono">Showing <?= $bookings ? '1 to ' . count($bookings) : '0' ?> of <?= count($bookings) ?> recent results</span>
            <a href="<?= playerUrl('reservations') ?>" style="font-weight:600;display:inline-flex;align-items:center;gap:5px;">
                <span>View all reservations</span>
                <?= pr_icon('arrow-right', 'pr-icon pr-icon--sm') ?>
            </a>
        </footer>
    </section>

<?php elseif ($view === 'book'): ?>
    <?php
    $steps = [
        'courts' => 'View Available Courts',
        'time' => 'Select Date & Time',
        'review' => 'Reserve Court',
        'pay' => 'Pay Deposit',
        'result' => 'Booking Confirmation',
    ];
    $stepKeys = array_keys($steps);
    $currentIdx = array_search($step, $stepKeys, true);
    ?>
    <?php if ($step !== 'courts'): ?>
    <ol class="pr-book-steps" aria-label="Booking progress">
        <?php foreach ($steps as $key => $label): ?>
            <?php $idx = array_search($key, $stepKeys, true); ?>
            <li class="<?= $idx < $currentIdx ? 'is-done' : '' ?>"<?= $key === $step ? ' aria-current="step"' : '' ?>>
                <span class="pr-step-num" aria-hidden="true"><?= $idx < $currentIdx ? '✓' : ($idx + 1) ?></span>
                <span><?= playerEscape($label) ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php endif; ?>

    <?php if ($step === 'courts'): ?>
        <?php
        ['date' => $date, 'filters' => $filters, 'search' => $search, 'type' => $type,
            'barangay' => $barangay, 'locations' => $locations, 'courts' => $courts, 'ratings' => $ratings,
            'allUpcoming' => $allUpcoming] = $data;
        $courtSlotCounts = $data['courtSlotCounts'] ?? [];
        $courtPhotos = $data['courtPhotos'] ?? [];
        $hasFilters = $search !== '' || $barangay !== null || $type !== '' || !$allUpcoming;
        ?>
        <header class="pr-discovery-heading" aria-labelledby="available-courts-title">
            <h1 class="pr-page-title" id="available-courts-title">Available Courts</h1>
            <div class="pr-discovery-results">
                <p><strong><?= count($courts) ?></strong> available <?= count($courts) === 1 ? 'court' : 'courts' ?></p>
                <p><?= $allUpcoming ? 'All upcoming dates' : playerEscape($date->format('D, M j, Y')) ?></p>
            </div>
        </header>

        <form class="pr-filter-bar pr-filter-bar--compact pr-discovery-filters" method="get" aria-label="Court filters">
            <input type="hidden" name="view" value="book">
            <?php if (!$allUpcoming): ?><input type="hidden" name="date" value="<?= playerEscape($filters['date']) ?>"><?php endif; ?>
            <label class="pr-field pr-field--grow">
                <span class="pr-sr-only">Search</span>
                <span class="pr-input-icon-wrap">
                    <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                    <input class="pr-input" name="search" maxlength="100" placeholder="Search court, facility, or barangay…" value="<?= playerEscape($search) ?>">
                </span>
            </label>
            <label class="pr-field">
                <span class="pr-sr-only">Barangay</span>
                <select class="pr-select" name="barangay" aria-label="Filter by barangay">
                    <option value="">All Barangays</option>
                    <?php foreach ($locations as $locationId => $locationName): ?>
                        <option value="<?= (int) $locationId ?>"<?= $barangay === (int) $locationId ? ' selected' : '' ?>><?= playerEscape($locationName) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="pr-field">
                <span class="pr-sr-only">Facility Classification</span>
                <select class="pr-select" name="type" aria-label="Filter by facility classification">
                    <option value="">All Facilities</option>
                    <?php foreach (['Public', 'Private'] as $option): ?>
                        <option value="<?= $option ?>"<?= $type === $option ? ' selected' : '' ?>><?= $option ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="pr-btn pr-btn--primary" type="submit">
                <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                <span>Find Courts</span>
            </button>
            <?php if (!$allUpcoming): ?>
                <a class="pr-btn pr-btn--secondary" href="<?= playerUrl('book', array_diff_key($filters, ['date' => true])) ?>">Show All Dates</a>
            <?php elseif ($hasFilters): ?>
                <a class="pr-btn pr-btn--ghost" href="<?= playerUrl('book') ?>">Reset</a>
            <?php endif; ?>
        </form>

        <?php if (!$courts): ?>
            <div class="pr-card pr-discovery-empty">
                <div class="pr-empty">
                    <h2 class="pr-empty-title">No Available Courts Found</h2>
                    <p>No available courts match these filters. Try clearing your filters or checking another date.</p>
                </div>
            </div>
        <?php else: ?>
            <div class="pr-court-list pr-discovery-grid">
                <?php foreach ($courts as $row): ?>
                    <?php
                    $cId = (int) $row['court_id'];
                    $rating = $ratings[$cId] ?? null;
                    $slotStart = playerLocal($row['start_time']);
                    $slotEnd = playerLocal($row['end_time']);
                    $openCount = (int) ($courtSlotCounts[$cId] ?? 1);
                    ?>
                    <article class="pr-court-card pr-discovery-card">
                        <div class="pr-discovery-overview">
                            <?php playerCourtMedia($row, true, $courtPhotos[$cId] ?? []); ?>
                        </div>
                        <div class="pr-discovery-card-meta">
                            <div class="pr-discovery-rating">
                                <?= pr_icon($rating ? 'star-filled' : 'star', 'pr-icon pr-icon--sm') ?>
                                <?php if ($rating): ?>
                                    <span><strong><?= number_format((float) $rating['rating'], 1) ?></strong> / 5</span>
                                    <span class="pr-small">· <?= (int) $rating['review_count'] ?> <?= (int) $rating['review_count'] === 1 ? 'review' : 'reviews' ?></span>
                                <?php else: ?>
                                    <span class="pr-small">No ratings yet</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="pr-discovery-booking">
                            <div class="pr-discovery-fare">
                                <div class="pr-discovery-price">
                                    <strong><?= playerMoney($row['hourly_rate']) ?></strong><span> / hr</span>
                                </div>
                                <span class="pr-count-pill"><?= $openCount ?> <?= $openCount === 1 ? 'slot' : 'slots' ?></span>
                            </div>
                            <div class="pr-discovery-schedule">
                                <span class="pr-discovery-schedule-time">
                                    <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                                    <span>
                                        <strong><?= playerEscape($slotStart->format('D, M j')) ?></strong> ·
                                        <span class="pr-mono"><?= playerEscape($slotStart->format('g:i A') . ' – ' . $slotEnd->format('g:i A')) ?></span>
                                    </span>
                                </span>
                            </div>
                            <a class="pr-btn pr-btn--primary pr-discovery-reserve"
                               href="<?= playerUrl('book', ['step' => 'time', 'court' => $row['court_id'],
                                   'date' => $slotStart->format('Y-m-d')] + $filters) ?>"
                               aria-label="<?= playerEscape('Reserve ' . $row['court_name']) ?>">
                                <span>Reserve</span>
                                <?= pr_icon('arrow-right', 'pr-icon pr-icon--sm') ?>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php elseif ($step === 'time'): ?>
        <?php
        ['today' => $today, 'month' => $month, 'date' => $date, 'filters' => $filters, 'court' => $court,
            'courtRow' => $courtRow, 'slotsByDay' => $slotsByDay, 'daySchedules' => $daySchedules, 'openSlots' => $openSlots] = $data;
        $courtPhotos = $data['courtPhotos'] ?? [];
        $photoTotal = count(playerCourtPhotosList($courtRow, $courtPhotos));
        ?>
        <h1 class="pr-sr-only">Select Date &amp; Time</h1>

        <section class="pr-court-showcase" aria-label="Selected court showcase">
            <?php playerCourtCarousel($courtRow, $courtPhotos, 'hero', true); ?>
            <div class="pr-court-showcase-info">
                <div class="pr-court-showcase-header">
                    <div class="pr-court-title-row">
                        <h2 class="pr-court-showcase-title"><?= playerEscape($courtRow['court_name']) ?></h2>
                        <span class="pr-badge pr-badge--success pr-badge--dot">Available</span>
                        <?php if (!empty($courtRow['facility_type'])): ?>
                            <span class="pr-tag"><?= pr_icon('building', 'pr-icon pr-icon--sm') ?><?= playerEscape($courtRow['facility_type']) ?></span>
                        <?php endif; ?>
                    </div>
                    <p class="pr-court-loc" style="margin:0;">
                        <?= pr_icon('map-pin', 'pr-icon pr-icon--sm') ?>
                        <span><?= playerEscape($courtRow['facility_name']) ?><?php if (!empty($courtRow['barangay_name'])): ?> · <?= playerEscape($courtRow['barangay_name']) ?><?php endif; ?><?php if (!empty($courtRow['address'])): ?> · <?= playerEscape($courtRow['address']) ?><?php endif; ?></span>
                    </p>
                </div>

                <div class="pr-court-showcase-highlights">
                    <?php if (isset($courtRow['hourly_rate'])): ?>
                        <div class="pr-court-rate-box">
                            <span class="pr-court-rate-label">Hourly Rate</span>
                            <strong class="pr-court-rate-value"><?= playerMoney((string) $courtRow['hourly_rate']) ?><small> / hr</small></strong>
                        </div>
                    <?php endif; ?>
                    <div class="pr-court-chips">
                        <span class="pr-court-chip"><?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>1-Hour Slots</span>
                        <span class="pr-court-chip"><?= pr_icon('check-circle', 'pr-icon pr-icon--sm') ?><?= count($openSlots) ?> Open on <?= playerEscape($date->format('M j')) ?></span>
                        <?php if ($photoTotal > 0): ?>
                            <span class="pr-court-chip"><?= pr_icon('court', 'pr-icon pr-icon--sm') ?><?= $photoTotal ?> <?= $photoTotal === 1 ? 'Photo' : 'Photos' ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($courtRow['description'])): ?>
                    <p class="pr-court-showcase-desc"><?= playerEscape($courtRow['description']) ?></p>
                <?php endif; ?>

                <div class="pr-court-showcase-foot">
                    <a class="pr-btn pr-btn--secondary pr-btn--sm" href="<?= playerUrl('book', isset($filters['all_dates']) ? array_diff_key($filters, ['date' => true, 'all_dates' => true]) : $filters) ?>">
                        <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                        <span>Change Court</span>
                    </a>
                </div>
            </div>
        </section>

        <form method="get" data-slot-form>
            <?php foreach (['view' => 'book', 'step' => 'review', 'court' => $court] + $filters as $key => $value): ?>
                <input type="hidden" name="<?= playerEscape($key) ?>" value="<?= playerEscape($value) ?>">
            <?php endforeach; ?>

            <div class="pr-slot-columns">
                <section class="pr-card pr-card-body pr-date-card">
                    <div class="pr-calendar-nav">
                        <div>
                            <p class="pr-small" style="font-weight:700;letter-spacing:0.05em;text-transform:uppercase;font-size:10.5px;">Date Selection</p>
                            <h2 style="font-size:16px;margin:0;"><?= $month->format('F Y') ?></h2>
                        </div>
                        <div class="pr-calendar-nav-btns">
                            <a class="pr-btn pr-btn--secondary pr-btn--sm" aria-label="Previous month"
                               href="<?= playerUrl('book', ['step' => 'time', 'court' => $court, 'date' => $month->modify('-1 month')->format('Y-m-d')] + $filters) ?>">
                                <?= pr_icon('chevron-left', 'pr-icon pr-icon--sm') ?>
                            </a>
                            <a class="pr-btn pr-btn--secondary pr-btn--sm" aria-label="Next month"
                               href="<?= playerUrl('book', ['step' => 'time', 'court' => $court, 'date' => $month->modify('+1 month')->format('Y-m-d')] + $filters) ?>">
                                <?= pr_icon('chevron-right', 'pr-icon pr-icon--sm') ?>
                            </a>
                        </div>
                    </div>

                    <div class="pr-calendar">
                        <?php foreach (['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'] as $weekday): ?>
                            <span class="pr-calendar-dow"><?= $weekday ?></span>
                        <?php endforeach; ?>
                        <?php for ($i = 1; $i < (int) $month->format('N'); $i++): ?>
                            <span></span>
                        <?php endfor; ?>
                        <?php for ($day = $month; $day->format('m') === $month->format('m'); $day = $day->modify('+1 day')): ?>
                            <?php $key = $day->format('Y-m-d'); $count = count($slotsByDay[$key] ?? []); ?>
                            <a href="<?= playerUrl('book', ['step' => 'time', 'court' => $court, 'date' => $key] + $filters) ?>"
                               <?= $key === $filters['date'] ? 'aria-current="date"' : '' ?>
                               data-has-slots="<?= $count > 0 ? '1' : '0' ?>"
                               aria-label="<?= $day->format('M j') ?>, <?= $count ?> open slots">
                                <span><?= $day->format('j') ?></span>
                                <small><?= $count > 0 ? $count : '–' ?></small>
                            </a>
                        <?php endfor; ?>
                    </div>

                    <?php if ($daySchedules): ?>
                        <div class="pr-hours-strip">
                            <span style="display:inline-flex;align-items:center;gap:6px;">
                                <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                                <span>Hours: <strong><?= playerEscape(playerLocal($daySchedules[0]['start_time'])->format('g:i A')) ?> – <?= playerEscape(playerLocal(end($daySchedules)['end_time'])->format('g:i A')) ?></strong></span>
                            </span>
                            <span class="pr-tag">1 Hr / Slot</span>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="pr-card pr-card-body pr-slots-card">
                    <div class="pr-slots-head">
                        <div>
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <h2 style="font-size:16px;margin:0;">Available Time Slots</h2>
                                <span class="pr-count-pill"><?= count($openSlots) ?> Open</span>
                            </div>
                            <p class="pr-small" style="margin:2px 0 0;"><?= $date->format('D, M j, Y') ?> · 60-min sessions</p>
                        </div>
                        <div class="pr-slot-legend" aria-hidden="true">
                            <span class="pr-legend-dot"><i style="background:var(--pr-sidebar-bg);"></i>Selected</span>
                            <span class="pr-legend-dot"><i style="background:#FFFFFF;border:1px solid var(--pr-border-strong);"></i>Open</span>
                            <span class="pr-legend-dot"><i style="background:#EAECEC;"></i>Taken</span>
                        </div>
                    </div>

                    <?php
                    $groups = [
                        'Morning' => [0, 12, 'sun'],
                        'Afternoon' => [12, 18, 'sunset'],
                        'Evening' => [18, 24, 'clock'],
                    ];
                    foreach ($groups as $label => [$startHour, $endHour, $groupIcon]):
                        $group = array_filter($daySchedules, static function ($slot) use ($startHour, $endHour) {
                            $hour = (int) playerLocal($slot['start_time'])->format('G');
                            return $hour >= $startHour && $hour < $endHour;
                        });
                        if (!$group) continue;
                    ?>
                        <fieldset class="pr-slot-group">
                            <legend><?= pr_icon($groupIcon, 'pr-icon pr-icon--sm') ?><span><?= $label ?></span></legend>
                            <div class="pr-slot-grid">
                                <?php foreach ($group as $slot): ?>
                                    <?php
                                    $open = isset($openSlots[$slot['schedule_id']]);
                                    $sLocal = playerLocal($slot['start_time']);
                                    $eLocal = playerLocal($slot['end_time']);
                                    $fullRange = $sLocal->format('g:i A') . ' – ' . $eLocal->format('g:i A');
                                    $shortRange = $sLocal->format('A') === $eLocal->format('A')
                                        ? $sLocal->format('g:i') . '–' . $eLocal->format('g:i A')
                                        : $fullRange;
                                    ?>
                                    <label class="pr-slot-tile" title="<?= playerEscape($fullRange) ?>">
                                        <input type="radio" name="id" value="<?= (int) $slot['schedule_id'] ?>"
                                               data-time="<?= playerEscape($date->format('l, M j, Y') . ' · ' . $fullRange . ' · ' . $courtRow['court_name']) ?>"
                                               <?= $open ? 'required' : 'disabled' ?>>
                                        <strong class="pr-mono"><?= playerEscape($shortRange) ?></strong>
                                        <span class="pr-slot-state-icon" aria-hidden="true">
                                            <?= pr_icon($open ? 'check-circle' : 'lock', 'pr-icon pr-icon--sm') ?>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>

                    <?php if (!$daySchedules): ?>
                        <div class="pr-empty">
                            <div class="pr-empty-icon"><?= pr_icon('clock', 'pr-icon pr-icon--lg') ?></div>
                            <p>No time slots are scheduled for <?= $date->format('M j, Y') ?>. Select another date on the calendar.</p>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <div class="pr-sticky-bar">
                <div class="pr-sticky-summary">
                    <span class="pr-sticky-icon"><?= pr_icon('calendar') ?></span>
                    <div>
                        <p class="pr-small" style="font-size:11px;font-weight:700;letter-spacing:0.04em;text-transform:uppercase;">Current Selection</p>
                        <strong data-slot-summary aria-live="polite"><?= playerEscape($date->format('l, M j, Y') . ' · Choose a time slot · ' . $courtRow['court_name']) ?></strong>
                    </div>
                </div>
                <div class="pr-step-actions">
                    <a class="pr-btn pr-btn--secondary" href="<?= playerUrl('book', isset($filters['all_dates']) ? array_diff_key($filters, ['date' => true, 'all_dates' => true]) : $filters) ?>">Cancel</a>
                    <?php if ($openSlots): ?>
                        <button class="pr-btn pr-btn--primary" type="submit">
                            <span>Continue to Reservation</span>
                            <?= pr_icon('arrow-right', 'pr-icon pr-icon--sm') ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </form>

    <?php elseif ($step === 'review'): ?>
        <?php
        ['selected' => $selected, 'court' => $court, 'filters' => $filters, 'rateCents' => $rateCents,
            'depositCents' => $depositCents, 'percent' => $percent, 'bookingReady' => $bookingReady] = $data;
        ?>
        <h1 class="pr-sr-only">Review Your Reservation</h1>

        <form method="post" action="actions.php" data-player-action>
            <?php if ($bookingReady): ?>
                <?php playerField('create_hold', (int) $selected['schedule_id'], 'schedule_id'); ?>
                <?php if (!empty($data['disclosedRulesToken'])): ?>
                    <input type="hidden" name="disclosed_rules_token" value="<?= playerEscape($data['disclosedRulesToken']) ?>">
                <?php endif; ?>
            <?php endif; ?>

            <div class="pr-review-columns">
                <div style="display:grid;gap:18px;">
                    <?php if (!empty($selected['booking_rules'])): ?>
                        <section class="pr-card pr-card-body">
                            <h2 class="pr-card-title">Facility Rules</h2>
                            <ul><?php foreach (explode("\n", $selected['booking_rules']) as $facilityRule): ?>
                                <li><?= playerEscape($facilityRule) ?></li>
                            <?php endforeach; ?></ul>
                            <p class="pr-small">Documented in-slot violations of these rules can affect a refund. You can dispute the decision after the scheduled slot ends.</p>
                        </section>
                    <?php endif; ?>
                    <section class="pr-card pr-card-body" style="margin-bottom:0;">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
                            <h2 class="pr-card-title"><?= pr_icon('court') ?><span>Selected Court &amp; Slot</span></h2>
                            <a class="pr-btn pr-btn--secondary pr-btn--sm" href="<?= playerUrl('book', ['step' => 'time', 'court' => $court] + $filters) ?>">
                                <?= pr_icon('calendar', 'pr-icon pr-icon--sm') ?>
                                <span>Change Date &amp; Time</span>
                            </a>
                        </div>

                        <?php playerCourtMedia($selected, true); ?>

                        <div class="pr-meta-tiles">
                            <div class="pr-meta-tile">
                                <span><?= pr_icon('calendar', 'pr-icon pr-icon--sm') ?>Date</span>
                                <strong><?= playerEscape(playerLocal($selected['start_time'])->format('D, M j')) ?></strong>
                                <small><?= playerEscape(playerLocal($selected['start_time'])->format('Y')) ?></small>
                            </div>
                            <div class="pr-meta-tile">
                                <span><?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>Time Slot</span>
                                <strong class="pr-mono"><?= playerEscape(playerLocal($selected['start_time'])->format('g:i A') . ' – ' . playerLocal($selected['end_time'])->format('g:i A')) ?></strong>
                                <small>Manila time</small>
                            </div>
                            <div class="pr-meta-tile">
                                <span><?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>Duration</span>
                                <strong>1 Hour</strong>
                                <small>Fixed single slot</small>
                            </div>
                            <div class="pr-meta-tile">
                                <span><?= pr_icon('building', 'pr-icon pr-icon--sm') ?>Facility</span>
                                <strong><?= playerEscape($selected['facility_type']) ?></strong>
                                <small><?= playerEscape($selected['facility_name']) ?></small>
                            </div>
                        </div>
                    </section>

                    <div class="pr-notice pr-notice--info" style="margin-bottom:0;">
                        <?= pr_icon('info') ?>
                        <div>
                            <strong style="display:block;margin-bottom:2px;font-size:12px;text-transform:uppercase;letter-spacing:0.04em;">Important Reservation Notice</strong>
                            <span>
                            <?php if ($depositCents > 0 && $data['demoAvailable']): ?>
                                Submit the deposit through checkout for Owner review.
                            <?php elseif ($depositCents > 0): ?>
                                Upload your deposit receipt for the facility to verify and confirm your booking.
                            <?php else: ?>
                                No deposit is due for this court. The assigned facility Owner will still confirm your booking.
                            <?php endif; ?></span>
                            <?php if ($depositCents > 0): ?>
                                <p class="pr-small" style="margin-top:6px;">Before check-in, request a refund before
                                    <strong><?= playerEscape(playerLocal(reservationRefundCutoff($selected['start_time']))->format('g:i A')) ?></strong> (Manila).
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <section class="pr-card pr-card-body" style="margin-bottom:0;">
                    <h2 class="pr-card-title" style="margin-bottom:6px;"><?= pr_icon('check-circle') ?><span>Reservation Summary</span></h2>
                    <dl class="pr-breakdown">
                        <dt>Court</dt><dd><?= playerEscape($selected['court_name']) ?></dd>
                        <dt>Date</dt><dd><?= playerEscape(playerLocal($selected['start_time'])->format('l, M j, Y')) ?></dd>
                        <dt>Time</dt><dd class="pr-mono"><?= playerEscape(playerLocal($selected['start_time'])->format('g:i A') . ' – ' . playerLocal($selected['end_time'])->format('g:i A')) ?></dd>
                        <dt class="pr-breakdown-total">Hourly rate</dt><dd class="pr-breakdown-total"><?= playerMoney($selected['hourly_rate']) ?></dd>
                        <dt>Required deposit (<?= $percent ?>%)</dt><dd><?= playerMoney(playerFormatMoneyCents($depositCents)) ?></dd>
                        <?php if ($rateCents > $depositCents): ?>
                            <dt>Pay at the facility</dt><dd><?= playerMoney(playerFormatMoneyCents($rateCents - $depositCents)) ?></dd>
                        <?php endif; ?>
                    </dl>
                    <?php if (!$bookingReady): ?>
                        <div class="pr-notice pr-notice--warn" style="margin-top:16px;margin-bottom:0;">
                            <?= pr_icon('alert-circle') ?>
                            <span>Booking is temporarily unavailable for this slot. Contact the facility or try another court.</span>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <div class="pr-sticky-bar">
                <div class="pr-sticky-summary">
                    <span class="pr-sticky-icon"><?= pr_icon('calendar') ?></span>
                    <div>
                        <strong><?= playerEscape($selected['court_name']) ?></strong>
                        <p class="pr-small pr-mono"><?= playerReservationTime($selected) ?> · Deposit <?= playerMoney(playerFormatMoneyCents($depositCents)) ?></p>
                    </div>
                </div>
                <div class="pr-step-actions">
                    <a class="pr-btn pr-btn--secondary" href="<?= playerUrl('book', ['step' => 'time', 'court' => $court] + $filters) ?>">
                        <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                        <span>Back</span>
                    </a>
                    <?php if ($bookingReady): ?>
                        <button class="pr-btn pr-btn--primary" type="submit">
                            <span>Confirm Reservation</span>
                            <?= pr_icon('arrow-right', 'pr-icon pr-icon--sm') ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </form>

    <?php elseif ($step === 'pay'): ?>
        <?php ['booking' => $booking, 'instructions' => $instructions] = $data; ?>
        <h1 class="pr-checkout-title">Checkout</h1>

        <?php
        $expires = strtotime(($booking['hold_expires_at'] ?? '1970-01-01 00:00:00') . ' UTC');
        $live = $booking['reservation_status'] === 'Held' && $expires > time();
        $hasCourtLocation = !empty($booking['barangay_name']) && !empty($booking['address']);
        $inAppCheckout = $live && $hasCourtLocation && (float) $booking['deposit_amount_snapshot'] > 0 && $data['demoAvailable'];
        ?>

        <div class="pr-review-columns pr-checkout-columns" <?= $live ? 'data-hold-expires="' . $expires . '"' : '' ?>>
            <section class="pr-card pr-card-body">
                <?php if (!$inAppCheckout): ?>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
                    <span class="pr-ref-code pr-mono"><?= playerEscape($booking['booking_reference']) ?></span>
                    <?php playerStatus($booking['reservation_status']); ?>
                </div>

                <?php playerCourtMedia($booking, false); ?>
                <p class="pr-small pr-mono" style="margin-top:14px;display:flex;align-items:center;gap:6px;">
                    <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                    <span><?= playerReservationTime($booking) ?> · 60 minutes</span>
                </p>
                <?php endif; ?>

                <?php if ($live && !$hasCourtLocation): ?>
                    <div class="pr-notice pr-notice--warn"><?= pr_icon('alert-circle') ?><span>Contact the facility for the court address before paying.</span></div>
                <?php elseif ($live): ?>
                    <?php if ($inAppCheckout): ?>
                        <?php
                        $publicKey = $data['publicTestKey'];
                        $legacyCheckout = !$publicKey && str_starts_with($booking['demo_checkout_id'] ?? '', 'cs_');
                        $paymentMethod = $data['paymentMethod'] ?? 'card';
                        $paymentStatus = $data['paymentStatus'] ?? null;
                        $processing = in_array($paymentStatus, ['processing', 'succeeded'], true);
                        $payLabel = 'Pay ' . playerMoney($booking['deposit_amount_snapshot']);
                        ?>
                        <form method="post" action="actions.php" autocomplete="off" data-hold-form
                            <?= $legacyCheckout ? 'data-player-action' : 'data-paymongo-checkout data-public-key="' . playerEscape($publicKey) . '"' ?>>
                            <?php playerField('start_demo_checkout', $id); ?>
                        <section class="pr-checkout-payment" aria-labelledby="checkout-payment-heading">
                            <h2 class="pr-card-title" id="checkout-payment-heading">Payment method</h2>
                            <p class="pr-small pr-payment-provider"><?= pr_icon('shield-check', 'pr-icon pr-icon--sm') ?> Processed by PayMongo · Test payment, no charge</p>
                            <?php if (!$legacyCheckout): ?>
                                <p class="pr-payment-feedback" role="alert" tabindex="-1" data-payment-feedback hidden></p>
                                <fieldset class="pr-payment-options">
                                    <legend class="pr-sr-only">Payment method</legend>
                                    <div class="pr-payment-group">
                                    <label class="pr-payment-option">
                                        <input type="radio" value="card" name="checkout_method" <?= $paymentMethod === 'card' ? 'checked' : '' ?>>
                                        <span class="pr-payment-option-copy"><strong>Credit or debit card</strong></span>
                                        <span class="pr-payment-logos">
                                            <span class="pr-payment-logo"><img src="../assets/images/payments/visa.svg" alt="Visa" width="30" height="19"></span>
                                            <span class="pr-payment-logo"><img src="../assets/images/payments/mastercard.svg" alt="Mastercard" width="30" height="19"></span>
                                        </span>
                                    </label>
                                <fieldset class="pr-payment-card-fields" data-card-fields <?= $paymentMethod === 'card' ? '' : 'hidden disabled' ?>>
                                    <legend class="pr-sr-only">Test card details</legend>
                                    <label class="pr-field pr-payment-card-number">
                                        <span>Card number</span>
                                        <input class="pr-input" data-card-number inputmode="numeric" autocomplete="off" maxlength="19" placeholder="•••• •••• •••• ••••" required>
                                    </label>
                                    <label class="pr-field">
                                        <span>Expiry date</span>
                                        <input class="pr-input" data-card-expiry inputmode="numeric" autocomplete="off" maxlength="7" placeholder="MM / YY" required>
                                    </label>
                                    <label class="pr-field">
                                        <span>Security code</span>
                                        <input class="pr-input" data-card-cvc inputmode="numeric" autocomplete="off" maxlength="3" placeholder="•••" required>
                                    </label>
                                </fieldset>
                                    </div>
                                    <label class="pr-payment-option pr-payment-group">
                                        <input type="radio" value="gcash" name="checkout_method" <?= $paymentMethod === 'gcash' ? 'checked' : '' ?>>
                                        <span class="pr-payment-option-copy"><strong>GCash</strong><small>Pay with your GCash wallet</small></span>
                                        <span class="pr-payment-logo pr-payment-logo--wallet"><img src="../assets/images/payments/gcash.svg" alt="" width="64" height="20"></span>
                                    </label>
                                    <label class="pr-payment-option pr-payment-group">
                                        <input type="radio" value="paymaya" name="checkout_method" <?= $paymentMethod === 'paymaya' ? 'checked' : '' ?>>
                                        <span class="pr-payment-option-copy"><strong>Maya</strong><small>Pay with your Maya wallet</small></span>
                                        <span class="pr-payment-logo pr-payment-logo--wallet pr-payment-logo--maya"><img src="../assets/images/payments/maya.svg" alt="" width="56" height="20"></span>
                                    </label>
                                </fieldset>
                                <div class="pr-wallet-instructions" data-wallet-instructions <?= $paymentMethod === 'card' ? 'hidden' : '' ?>>
                                    <?= pr_icon('info', 'pr-icon pr-icon--sm') ?>
                                    <p>Review the amount and authorize in <strong data-wallet-name><?= $paymentMethod === 'paymaya' ? 'Maya' : 'GCash' ?></strong>. You’ll return here to check your booking.</p>
                                </div>
                            <?php endif; ?>
                            <?php if (!$data['demoKeyReady'] || (!$legacyCheckout && !$publicKey)): ?>
                                <p class="pr-small" role="status">Payment checkout is currently unavailable.</p>
                            <?php elseif ($data['demoMessage'] !== null): ?>
                                <p class="pr-wallet-instructions" role="status"><?= playerEscape($data['demoMessage']) ?></p>
                            <?php endif; ?>
                        </section>
                            <div class="pr-form-actions pr-checkout-form">
                                <?php if ($booking['demo_checkout_id'] !== null): ?>
                                    <a class="pr-btn pr-btn--secondary" href="<?= playerUrl('book', ['step' => 'pay', 'id' => $id, 'payment' => 'return', 'method' => $paymentMethod]) ?>">Check Payment Status</a>
                                <?php else: ?>
                                    <a class="pr-btn pr-btn--secondary" href="<?= playerUrl('reservations', ['id' => $id]) ?>">View Reservation</a>
                                <?php endif; ?>
                                <button class="pr-btn pr-btn--primary" type="submit" <?= $data['demoKeyReady'] && ($legacyCheckout || $publicKey) && !$processing ? '' : 'disabled' ?>>
                                    <?= pr_icon('credit-card', 'pr-icon pr-icon--sm') ?>
                                    <span data-payment-button-label data-card-label="<?= playerEscape($payLabel) ?>">
                                        <?= match (true) {
                                            $processing => 'Awaiting confirmation',
                                            $legacyCheckout => 'Resume Checkout',
                                            $paymentMethod === 'gcash' => 'Continue to GCash',
                                            $paymentMethod === 'paymaya' => 'Continue to Maya',
                                            default => $payLabel,
                                        } ?>
                                    </span>
                                </button>
                            </div>
                        </form>
                    <?php elseif ((float) $booking['deposit_amount_snapshot'] > 0): ?>
                        <div class="pr-notice pr-notice--info" style="margin-top:18px;">
                            <?= pr_icon('credit-card') ?>
                            <div>
                                <strong style="display:block;margin-bottom:4px;">Deposit Payment Instructions</strong>
                                <p style="color:inherit;"><?= nl2br(playerEscape($instructions !== '' ? $instructions : 'Contact the facility directly for their official payment destination before sending your deposit.')) ?></p>
                            </div>
                        </div>

                        <form method="post" action="actions.php" enctype="multipart/form-data" class="pr-form-stack" style="margin-top:18px;" data-player-action data-hold-form>
                            <?php playerField('submit_receipt', $id); ?>
                            <label class="pr-field">
                                <span>Payment Method</span>
                                <select class="pr-select" name="payment_method">
                                    <option value="GCash">GCash</option>
                                    <option value="Bank Transfer">Bank Transfer</option>
                                </select>
                            </label>
                            <div class="pr-upload-zone">
                                <label class="pr-field">
                                    <span>Deposit Receipt</span>
                                    <input class="pr-input" type="file" name="receipt" accept="image/jpeg,image/png,application/pdf" required>
                                    <span class="pr-field-help">Upload a clear screenshot or document (JPG, PNG, or PDF · max 5 MB). Stored securely for Owner verification.</span>
                                </label>
                            </div>
                            <div class="pr-form-actions">
                                <a class="pr-btn pr-btn--secondary" href="<?= playerUrl('reservations', ['id' => $id]) ?>">View Reservation</a>
                                <button class="pr-btn pr-btn--primary" type="submit">
                                    <?= pr_icon('upload', 'pr-icon pr-icon--sm') ?>
                                    <span>Submit Deposit Receipt</span>
                                </button>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="pr-notice pr-notice--info" style="margin-top:18px;">
                            <?= pr_icon('info') ?>
                            <span>No deposit receipt is required for this booking. Check My Reservations for the Owner's confirmation.</span>
                        </div>
                    <?php endif; ?>
                <?php elseif ($booking['reservation_status'] === 'Held' || $booking['reservation_status'] === 'Expired'): ?>
                    <div class="pr-notice pr-notice--error" style="margin-top:18px;">
                        <?= pr_icon('alert-circle') ?>
                        <div>
                            <p style="margin-bottom:10px;">This temporary hold has expired and the slot has been released. Please choose a new slot.</p>
                            <a class="pr-btn pr-btn--primary pr-btn--sm" href="<?= playerUrl('book') ?>">Find a New Slot</a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="pr-step-actions" style="margin-top:18px;">
                        <a class="pr-btn pr-btn--primary" href="<?= playerUrl('book', ['step' => 'result', 'id' => $id]) ?>">View Booking Status</a>
                        <a class="pr-btn pr-btn--secondary" href="<?= playerUrl('reservations', ['id' => $id]) ?>">Reservation Details</a>
                    </div>
                <?php endif; ?>
            </section>

            <section class="pr-card pr-card-body pr-checkout-summary">
                <h2 class="pr-card-title" style="margin-bottom:12px;"><span>Order Summary</span></h2>
                <?php if ($inAppCheckout): ?>
                    <div class="pr-checkout-reservation">
                        <?php playerCourtMedia($booking, false); ?>
                        <p class="pr-small"><?= playerReservationTime($booking) ?> · 60 minutes</p>
                        <span class="pr-ref-code pr-mono"><?= playerEscape($booking['booking_reference']) ?></span>
                    </div>
                <?php endif; ?>
                <?php if ($live): ?>
                    <dl class="pr-breakdown">
                        <dt>Reservation total</dt><dd><?= playerMoney($booking['agreed_amount']) ?></dd>
                        <?php $remainingCents = playerAmountCents($booking['agreed_amount']) - playerAmountCents($booking['deposit_amount_snapshot']); ?>
                        <?php if ($remainingCents > 0): ?>
                            <dt><?= $inAppCheckout ? 'Remaining in test booking' : 'Pay at the facility' ?></dt>
                            <dd><?= playerMoney(playerFormatMoneyCents($remainingCents)) ?></dd>
                        <?php endif; ?>
                        <dt class="pr-breakdown-total">Due now (<?= (int) $booking['deposit_percent_snapshot'] ?>% deposit)</dt>
                        <dd class="pr-breakdown-total"><?= playerMoney($booking['deposit_amount_snapshot']) ?></dd>
                    </dl>
                <?php else: ?>
                    <p class="pr-small">Current status: <strong><?= playerEscape($booking['reservation_status']) ?></strong></p>
                <?php endif; ?>
            </section>
        </div>

    <?php else: ?>
        <?php
        $booking = $data['booking'];
        $isConfirmed = $booking['reservation_status'] === 'Confirmed';
        $isPending = $booking['reservation_status'] === 'Pending';
        $isDemoPaid = $booking['demo_paid_at'] !== null;
        $heroTitle = $isConfirmed ? 'Reservation Confirmed!' : ($isPending ? 'Reservation Submitted!' : 'Reservation Status');
        $heroSubtitle = $isDemoPaid
            ? ($isPending ? 'Your test deposit is awaiting Owner review before confirmation.' : 'PayMongo verified your test deposit. No money was charged.')
            : ($isConfirmed
            ? 'Your pickleball court reservation has been verified and confirmed.'
            : ($isPending ? 'Your payment receipt was submitted and is awaiting Owner verification before confirmation.' : 'Review the current status of your reservation below.'));
        ?>
        <div class="pr-confirm-wrap">
            <h1 class="pr-sr-only"><?= playerEscape($heroTitle) ?></h1>

            <section class="pr-card">
                <div class="pr-ref-bar">
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <span class="pr-small" style="font-weight:700;letter-spacing:0.05em;text-transform:uppercase;">Reservation Reference</span>
                        <span class="pr-ref-code pr-mono"><?= playerEscape($booking['booking_reference']) ?></span>
                        <button class="pr-btn pr-btn--secondary pr-btn--sm" type="button" data-copy="<?= playerEscape($booking['booking_reference']) ?>">
                            <?= pr_icon('copy', 'pr-icon pr-icon--sm') ?>
                            <span>Copy</span>
                        </button>
                    </div>
                    <?php if ($isPending): ?>
                        <span class="pr-badge pr-badge--warn pr-badge--dot">Pending Verification</span>
                    <?php else: ?>
                        <?php playerStatus($booking['reservation_status']); ?>
                    <?php endif; ?>
                </div>

                <div class="pr-card-body">
                    <?php playerCourtMedia($booking, false); ?>

                    <div class="pr-meta-tiles">
                        <div class="pr-meta-tile">
                            <span><?= pr_icon('calendar', 'pr-icon pr-icon--sm') ?>Date</span>
                            <strong><?= playerEscape(playerLocal($booking['start_time'])->format('D, M j, Y')) ?></strong>
                            <small>Manila time</small>
                        </div>
                        <div class="pr-meta-tile">
                            <span><?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>Time Slot</span>
                            <strong class="pr-mono"><?= playerEscape(playerLocal($booking['start_time'])->format('g:i A') . ' – ' . playerLocal($booking['end_time'])->format('g:i A')) ?></strong>
                            <small>Duration: 1 Hour</small>
                        </div>
                        <div class="pr-meta-tile">
                            <span><?= pr_icon('credit-card', 'pr-icon pr-icon--sm') ?>Hourly Rate</span>
                            <strong class="pr-mono"><?= playerMoney($booking['agreed_amount']) ?></strong>
                            <small>Deposit: <?= playerMoney($booking['deposit_amount_snapshot']) ?></small>
                        </div>
                        <div class="pr-meta-tile">
                            <span><?= pr_icon('shield-check', 'pr-icon pr-icon--sm') ?>Payment</span>
                            <strong><?= playerEscape(reservationPaymentLabel($booking)) ?></strong>
                            <?php if (($booking['on_site_balance'] ?? null) !== null): ?>
                                <small>Pay <?= playerMoney($booking['on_site_balance']) ?> at the facility.</small>
                            <?php elseif ($isPending): ?>
                                <small>Owner review pending</small>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>

            <div class="pr-step-actions" style="justify-content:center;margin-top:20px;">
                <?php playerReceiptLinks($id, $booking); ?>
                <a class="pr-btn pr-btn--primary" href="<?= playerUrl('reservations') ?>">
                    <span>View My Reservations</span>
                    <?= pr_icon('arrow-right', 'pr-icon pr-icon--sm') ?>
                </a>
                <a class="pr-btn pr-btn--secondary" href="<?= playerUrl('dashboard') ?>">
                    <?= pr_icon('grid', 'pr-icon pr-icon--sm') ?>
                    <span>Back to Dashboard</span>
                </a>
            </div>
            <?php playerRefundRequest($id, $data); ?>
        </div>
    <?php endif; ?>

<?php elseif ($view === 'reservations'): ?>
    <?php if ($id === null): ?>
        <?php ['page' => $page, 'total' => $total, 'pages' => $pages, 'bookings' => $bookings, 'search' => $search, 'status' => $status] = $data;
        $perPage = (int) ($data['perPage'] ?? 5); ?>
        <h1 class="pr-sr-only">My Reservations</h1>
        <form class="pr-filter-bar pr-filter-bar--compact" style="margin-bottom:12px;" method="get">
            <input type="hidden" name="view" value="reservations">
            <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= playerEscape($status) ?>"><?php endif; ?>
            <label class="pr-field pr-field--grow">
                <span class="pr-sr-only">Search by court name</span>
                <span class="pr-input-icon-wrap">
                    <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                    <input class="pr-input" name="search" value="<?= playerEscape($search) ?>" maxlength="100" placeholder="Search by court name…">
                </span>
            </label>
            <button class="pr-btn pr-btn--primary" type="submit">
                <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                <span>Search</span>
            </button>
            <?php if ($search !== '' || $status !== ''): ?>
                <a class="pr-btn pr-btn--ghost" href="<?= playerUrl('reservations') ?>">Reset</a>
            <?php endif; ?>
        </form>

        <nav class="pr-pill-strip" aria-label="Quick reservation status filter">
            <?php foreach (['' => 'All', 'Held' => 'Held', 'Pending' => 'Pending', 'Confirmed' => 'Confirmed', 'Completed' => 'Completed', 'Cancelled' => 'Cancelled'] as $stVal => $stLabel): ?>
                <?php $pillParams = array_filter(['search' => $search, 'status' => $stVal], static fn ($v) => $v !== ''); ?>
                <a class="pr-pill-tab<?= $status === $stVal ? ' is-active' : '' ?>" href="<?= playerUrl('reservations', $pillParams) ?>">
                    <?= playerEscape($stLabel) ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <section class="pr-card">
            <div class="pr-card-head">
                <div style="display:flex;align-items:center;gap:10px;">
                    <h2 class="pr-card-title">My Reservations</h2>
                    <span class="pr-count-pill"><?= (int) $total ?> Total</span>
                </div>
                <a class="pr-btn pr-btn--primary pr-btn--sm" href="<?= playerUrl('book') ?>">
                    <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                    <span>Book New Court</span>
                </a>
            </div>

            <?php playerBookingTable($bookings); ?>

            <footer class="pr-table-footer">
                <span class="pr-mono">
                    <?php if ($total === 0): ?>
                        Showing <strong>0</strong> reservations
                    <?php else: ?>
                        Showing <strong><?= number_format(($page - 1) * $perPage + 1) ?></strong> to <strong><?= number_format(min($page * $perPage, $total)) ?></strong> of <strong><?= number_format($total) ?></strong> reservations
                    <?php endif; ?>
                </span>
                <?php if ($total > 0): ?>
                    <nav class="pr-pagination" aria-label="Reservation pages">
                        <?php if ($page > 1): ?>
                            <a class="pr-page-btn" aria-label="Previous page" href="<?= playerUrl('reservations', ['search' => $search, 'status' => $status, 'page' => $page - 1]) ?>">
                                <?= pr_icon('chevron-left', 'pr-icon pr-icon--sm') ?>
                            </a>
                        <?php else: ?>
                            <span class="pr-page-btn is-disabled" aria-disabled="true" aria-label="Previous page">
                                <?= pr_icon('chevron-left', 'pr-icon pr-icon--sm') ?>
                            </span>
                        <?php endif; ?>
                        <?php
                        if ($pages <= 5) {
                            $windowStart = 1;
                            $windowEnd = $pages;
                        } else {
                            $windowStart = max(1, $page - 1);
                            $windowEnd = min($pages, $page + 1);
                        }
                        if ($windowStart > 1): ?>
                            <a class="pr-page-btn" href="<?= playerUrl('reservations', ['search' => $search, 'status' => $status, 'page' => 1]) ?>">1</a>
                            <?php if ($windowStart > 2): ?><span class="pr-page-ellipsis" aria-hidden="true">…</span><?php endif; ?>
                        <?php endif; ?>
                        <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
                            <a class="pr-page-btn<?= $p === $page ? ' is-active' : '' ?>" <?= $p === $page ? 'aria-current="page"' : '' ?>
                               href="<?= playerUrl('reservations', ['search' => $search, 'status' => $status, 'page' => $p]) ?>"><?= $p ?></a>
                        <?php endfor; ?>
                        <?php if ($windowEnd < $pages): ?>
                            <?php if ($windowEnd < $pages - 1): ?><span class="pr-page-ellipsis" aria-hidden="true">…</span><?php endif; ?>
                            <a class="pr-page-btn" href="<?= playerUrl('reservations', ['search' => $search, 'status' => $status, 'page' => $pages]) ?>"><?= $pages ?></a>
                        <?php endif; ?>
                        <?php if ($page < $pages): ?>
                            <a class="pr-page-btn" aria-label="Next page" href="<?= playerUrl('reservations', ['search' => $search, 'status' => $status, 'page' => $page + 1]) ?>">
                                <?= pr_icon('chevron-right', 'pr-icon pr-icon--sm') ?>
                            </a>
                        <?php else: ?>
                            <span class="pr-page-btn is-disabled" aria-disabled="true" aria-label="Next page">
                                <?= pr_icon('chevron-right', 'pr-icon pr-icon--sm') ?>
                            </span>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            </footer>
        </section>

    <?php else: ?>
        <?php ['booking' => $booking, 'dispute' => $dispute, 'bookingReview' => $bookingReview, 'canReview' => $canReview] = $data; ?>
        <section class="pr-card">
            <div class="pr-ref-bar">
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <span class="pr-ref-code pr-mono"><?= playerEscape($booking['booking_reference']) ?></span>
                    <?php playerStatus($booking['reservation_status']); ?>
                </div>
                <a class="pr-btn pr-btn--secondary pr-btn--sm" href="<?= playerUrl('reservations') ?>">
                    <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                    <span>Back to Reservations</span>
                </a>
            </div>

            <div class="pr-card-body" style="display:grid;gap:20px;">
                <?php playerCourtMedia($booking, false); ?>

                <dl class="pr-dl">
                    <dt>Schedule (Manila)</dt><dd class="pr-mono"><?= playerReservationTime($booking) ?></dd>
                    <dt>Hourly Rate</dt><dd class="pr-mono"><?= playerMoney($booking['agreed_amount']) ?></dd>
                    <dt>Deposit Snapshot</dt><dd class="pr-mono"><?= playerMoney($booking['deposit_amount_snapshot']) ?></dd>
                    <dt>Payment Status</dt><dd><?= playerEscape(reservationPaymentLabel($booking)) ?></dd>
                    <?php if (($booking['on_site_balance'] ?? null) !== null): ?>
                        <dt>Pay at the facility</dt><dd><?= playerMoney($booking['on_site_balance']) ?></dd>
                    <?php endif; ?>
                    <?php if (($booking['refund_due_amount'] ?? null) !== null): ?>
                        <dt>Refund Due</dt><dd><?= playerMoney($booking['refund_due_amount']) ?></dd>
                    <?php endif; ?>
                    <?php if (($booking['refund_paid_amount'] ?? null) !== null): ?>
                        <dt>Refund Recorded</dt><dd><?= playerMoney($booking['refund_paid_amount']) ?></dd>
                    <?php elseif (!empty($booking['refund_done_at'])): ?>
                        <dt>Refund</dt><dd>Recorded</dd>
                    <?php endif; ?>
                    <?php if (!empty($booking['check_out'])): ?>
                        <dt>Checked Out (Manila)</dt><dd><?= playerEscape(playerLocal($booking['check_out'])->format('M j, Y, g:i A')) ?></dd>
                    <?php endif; ?>
                    <?php $cancellation = json_decode($booking['cancellation_details'] ?? '', true) ?: []; ?>
                    <?php if ($booking['reservation_status'] === 'Cancelled' && isset(RESERVATION_CANCELLATION_CATEGORIES[$cancellation['category'] ?? ''])): ?>
                        <dt>Cancellation Category</dt><dd><?= playerEscape(RESERVATION_CANCELLATION_CATEGORIES[$cancellation['category']]) ?></dd>
                        <?php if (!empty($cancellation['misconduct_rule'])): ?>
                            <dt>Disclosed Rule Cited</dt><dd><?= playerEscape($cancellation['misconduct_rule']) ?></dd>
                        <?php endif; ?>
                        <?php if (!empty($cancellation['refund_withheld'])): ?>
                            <dt>Original Refund Decision</dt><dd>No new refund was recorded at cancellation.</dd>
                        <?php endif; ?>
                        <?php if ($cancellation['category'] === 'misconduct'): ?>
                            <dt>Dispute Review</dt><dd>You can request Admin review after the scheduled slot ends, within your booking’s dispute window.</dd>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php foreach (['rejection_reason' => 'Rejection Reason', 'cancellation_reason' => 'Cancellation Reason', 'cancellation_policy_snapshot' => 'Booking Terms'] as $key => $label): ?>
                        <?php if (!empty($booking[$key])): ?>
                            <dt><?= $label ?></dt><dd><?= playerEscape($booking[$key]) ?></dd>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </dl>

                <div class="pr-step-actions">
                    <?php playerReceiptLinks($id, $booking); ?>
                    <?php if ($booking['reservation_status'] === 'Held' && $booking['hold_expires_at'] > gmdate('Y-m-d H:i:s') && (float) $booking['deposit_amount_snapshot'] > 0): ?>
                        <a class="pr-btn pr-btn--primary" href="<?= playerUrl('book', ['step' => 'pay', 'id' => $id]) ?>">
                            <?= pr_icon('upload', 'pr-icon pr-icon--sm') ?>
                            <span>Continue Payment</span>
                        </a>
                    <?php endif; ?>
                </div>
                <?php playerRefundRequest($id, $data); ?>

                <?php if (!empty($bookingReview)): ?>
                    <section class="pr-player-review-box">
                        <h2>Your review</h2>
                        <?php if ($bookingReview['decision'] === 'hidden'): ?>
                            <p>An Admin hid this review after moderation.</p>
                        <?php else: ?>
                            <?php $reviewScore = max(1, min(5, (int) $bookingReview['rating'])); ?>
                            <div class="pr-stars" role="img" aria-label="<?= $reviewScore ?> out of 5 stars" style="margin:6px 0 8px;">
                                <?php for ($s = 1; $s <= 5; ++$s): ?>
                                    <?= pr_icon($s <= $reviewScore ? 'star-filled' : 'star', 'pr-icon pr-icon--sm' . ($s > $reviewScore ? ' is-empty' : '')) ?>
                                <?php endfor; ?>
                                <span class="pr-small pr-mono" style="margin-left:6px;color:var(--pr-muted);"><?= $reviewScore ?>/5</span>
                            </div>
                            <?php if (trim((string) ($bookingReview['body'] ?? '')) !== ''): ?>
                                <p><?= nl2br(playerEscape($bookingReview['body'])) ?></p>
                            <?php endif; ?>
                            <?php if ($bookingReview['owner_reply'] !== null): ?><p class="pr-small" style="margin-top:6px;padding-left:10px;border-left:2px solid var(--pr-forest);"><strong>Owner reply:</strong> <?= nl2br(playerEscape($bookingReview['owner_reply'])) ?></p><?php endif; ?>
                        <?php endif; ?>
                    </section>
                <?php elseif (!empty($canReview)): ?>
                    <form method="post" action="actions.php" class="pr-form-stack" data-player-action>
                        <?php playerField('submit_review', $id); ?>
                        <fieldset class="pr-field pr-star-fieldset" data-star-field>
                            <legend class="pr-star-legend">Rating</legend>
                            <div class="pr-star-input-row">
                                <div class="pr-star-picker" role="radiogroup" aria-label="Select a star rating">
                                    <?php for ($score = 5; $score >= 1; --$score): ?>
                                        <input class="pr-sr-only" type="radio" id="review-rating-<?= $id ?>-<?= $score ?>" name="rating" value="<?= $score ?>" required>
                                        <label class="pr-star-option" for="review-rating-<?= $id ?>-<?= $score ?>" data-star-value="<?= $score ?>" title="<?= $score ?> <?= $score === 1 ? 'star' : 'stars' ?>" aria-label="<?= $score ?> out of 5 stars">
                                            <?= pr_icon('star-filled', 'pr-icon') ?>
                                        </label>
                                    <?php endfor; ?>
                                </div>
                                <span class="pr-star-caption pr-small" data-star-caption>Select a rating</span>
                            </div>
                        </fieldset>
                        <label class="pr-field"><span>Review <span class="pr-small" style="font-weight:400;color:var(--pr-muted);">(optional)</span></span><textarea class="pr-textarea" name="body" maxlength="1000" placeholder="Share your experience (optional)…"></textarea></label>
                        <button class="pr-btn pr-btn--primary" type="submit">Submit review</button>
                    </form>
                <?php endif; ?>
                <?php if ($dispute && $dispute['dispute_id'] !== null): ?>
                    <div class="pr-notice pr-notice--info" style="margin-bottom:0;">
                        <?= pr_icon('alert-circle') ?>
                        <div>
                            <strong>Dispute Status: <?= playerEscape($dispute['decision'] ? ucwords(str_replace('_', ' ', $dispute['decision'])) : 'Open') ?></strong>
                            <?php if (!empty($dispute['decision_reason'])): ?>
                                <p style="margin-top:4px;color:inherit;"><?= playerEscape($dispute['decision_reason']) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php elseif ($dispute && playerDisputeEligible($dispute['reservation_status'], !empty($dispute['misconduct_cancellation'])
                    || ((bool) $dispute['refund_required'] && $dispute['refund_done_at'] === null), $dispute['end_time'],
                    (int) ($dispute['dispute_window_snapshot'] ?? 48), gmdate('Y-m-d H:i:s'), $dispute['no_show_confirmed_at'])): ?>
                    <details class="pr-details">
                        <summary class="pr-btn pr-btn--danger">
                            <?= pr_icon('alert-circle', 'pr-icon pr-icon--sm') ?>
                            <span>Open Dispute</span>
                        </summary>
                        <div class="pr-details-panel" style="max-width:540px;">
                            <form method="post" action="actions.php" enctype="multipart/form-data" class="pr-form-stack" data-player-action>
                                <?php playerField('open_dispute', $id); ?>
                                <label class="pr-field">
                                    <span>Dispute Reason</span>
                                    <textarea class="pr-textarea" name="reason" maxlength="500" required placeholder="Explain what happened and why you are disputing this result"></textarea>
                                </label>
                                <label class="pr-field">
                                    <span>Supporting Evidence (optional, JPG/PNG/PDF)</span>
                                    <input class="pr-input" type="file" name="evidence" accept="image/jpeg,image/png,application/pdf">
                                </label>
                                <button class="pr-btn pr-btn--primary" type="submit">Submit Dispute</button>
                            </form>
                        </div>
                    </details>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

<?php elseif ($view === 'profile'): ?>
    <?php $profile = $data['profile']; ?>
    <?php playerHeading('My Profile', 'Manage your personal information and account password.'); ?>

    <div class="pr-settings-grid">
        <section class="pr-card" aria-labelledby="player-profile-heading">
            <div class="pr-card-head">
                <div>
                    <h2 id="player-profile-heading" class="pr-card-title"><?= pr_icon('user') ?><span>Profile Information</span></h2>
                    <p class="pr-small" style="margin-top:2px;">Player Account · @<?= playerEscape($profile['username']) ?></p>
                </div>
            </div>
            <div class="pr-card-body">
                <form method="post" action="account_action.php" class="pr-form-stack" data-player-action>
                    <?php playerField('profile'); ?>
                    <div class="pr-form-grid-2">
                        <label class="pr-field">
                            <span>Full Name</span>
                            <input class="pr-input" name="fullname" maxlength="150" required value="<?= playerEscape($profile['fullname']) ?>">
                        </label>
                        <label class="pr-field">
                            <span>Username</span>
                            <input class="pr-input" name="username" minlength="3" maxlength="50" required value="<?= playerEscape($profile['username']) ?>">
                        </label>
                    </div>
                    <label class="pr-field">
                        <span>Email Address</span>
                        <input class="pr-input" type="email" name="email" maxlength="200" required value="<?= playerEscape($profile['email']) ?>">
                    </label>
                    <div class="pr-form-actions">
                        <button class="pr-btn pr-btn--primary" type="submit">Save Changes</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="pr-card" aria-labelledby="player-password-heading">
            <div class="pr-card-head">
                <div>
                    <h2 id="player-password-heading" class="pr-card-title"><?= pr_icon('lock') ?><span>Change Password</span></h2>
                    <p class="pr-small" style="margin-top:2px;">Update your account password. Use at least 8 characters.</p>
                </div>
            </div>
            <div class="pr-card-body">
                <form method="post" action="account_action.php" class="pr-form-stack" data-player-action>
                    <?php playerField('password'); ?>
                    <?php playerPasswordField('current_password', 'current_password', 'Current Password', 'current-password'); ?>
                    <?php playerPasswordField('new_password', 'new_password', 'New Password', 'new-password'); ?>
                    <?php playerPasswordField('confirm_password', 'confirm_password', 'Confirm New Password', 'new-password'); ?>
                    <div class="pr-form-actions">
                        <button class="pr-btn pr-btn--primary" type="submit">Update Password</button>
                    </div>
                </form>
            </div>
        </section>
    </div>

<?php elseif ($view === 'settings'): ?>
    <?php ['settingsReady' => $settingsReady, 'preferences' => $preferences] = $data; ?>
    <?php playerHeading('Settings', 'Manage your in-app notification and booking reminder preferences.'); ?>

    <section class="pr-card pr-card-body" style="max-width:860px;">
        <h2 style="font-size:17px;margin-bottom:4px;">Notification Preferences</h2>
        <p class="pr-small" style="margin-bottom:16px;">Choose which reservation updates you want to receive in your notifications.</p>

        <?php if (!$settingsReady): ?>
            <div class="pr-notice pr-notice--info" style="margin-bottom:0;">
                <?= pr_icon('info') ?>
                <span>Notification preferences are unavailable until the database update is applied.</span>
            </div>
        <?php else: ?>
            <form method="post" action="account_action.php" data-player-action>
                <?php playerField('preferences'); ?>
                <?php
                $prefMeta = [
                    'confirmations' => ['Booking Confirmation', 'Receive a notification when your court reservation is verified and confirmed.'],
                    'reminders' => ['Booking Reminder', 'Receive an in-app reminder before an upcoming court reservation.'],
                    'cancellations' => ['Cancellations', 'Receive notifications when a reservation is cancelled or affected by a facility change.'],
                ];
                foreach ($prefMeta as $key => [$prefLabel, $prefDesc]):
                ?>
                    <div class="pr-preference-row">
                        <div>
                            <strong><?= playerEscape($prefLabel) ?></strong>
                            <span class="pr-small"><?= playerEscape($prefDesc) ?></span>
                        </div>
                        <label class="pr-switch" aria-label="<?= playerEscape($prefLabel) ?>">
                            <input type="checkbox" role="switch" name="<?= $key ?>" value="1" <?= !empty($preferences[$key]) ? 'checked' : '' ?>>
                        </label>
                    </div>
                <?php endforeach; ?>

                <div style="padding-top:18px;max-width:340px;">
                    <label class="pr-field">
                        <span>Reminder Time</span>
                        <span class="pr-field-help">Choose when you want to be reminded before your reservation.</span>
                        <select class="pr-select" name="reminder_minutes">
                            <?php foreach (PLAYER_REMINDER_OPTIONS as $minutes => $label): ?>
                                <option value="<?= $minutes ?>"<?= (int) $preferences['reminder_minutes'] === $minutes ? ' selected' : '' ?>><?= playerEscape($label) ?> before</option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>

                <div class="pr-form-actions" style="margin-top:22px;">
                    <button class="pr-btn pr-btn--primary" type="submit">Save Settings</button>
                </div>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php
}
