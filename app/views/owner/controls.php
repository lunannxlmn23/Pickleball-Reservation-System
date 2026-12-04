<?php

require_once __DIR__ . '/../../owner/owner_data.php';
denyDirectAccess(__FILE__);

function ownerActionFields(string $action, string $idName, int $id): void
{
    ?>
    <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
    <input type="hidden" name="action" value="<?= ownerEscape($action) ?>">
    <input type="hidden" name="<?= ownerEscape($idName) ?>" value="<?= $id ?>">
    <?php
}

function ownerFormFeedback(): void
{
    ?>
    <div class="pr-inline-feedback" data-form-feedback role="alert" hidden>
        <?= pr_icon('alert-circle', 'pr-icon pr-icon--sm') ?>
        <span data-form-feedback-text></span>
    </div>
    <?php
}

function ownerEmptyState(string $icon, string $title, string $message, array $actions = [], string $tone = 'default'): void
{
    $iconClass = 'pr-empty-icon' . ($tone !== 'default' ? ' pr-empty-icon--' . ownerEscape($tone) : '');
    ?>
    <div class="pr-empty">
        <div class="<?= $iconClass ?>"><?= pr_icon($icon, 'pr-icon pr-icon--lg') ?></div>
        <h3 class="pr-empty-title"><?= ownerEscape($title) ?></h3>
        <p><?= ownerEscape($message) ?></p>
        <?php if ($actions): ?>
            <div class="pr-empty-actions">
                <?php foreach ($actions as $act): ?>
                    <?php
                    $variant = $act['variant'] ?? 'primary';
                    $btnClass = 'pr-btn pr-btn--' . $variant . ' pr-btn--sm';
                    ?>
                    <a class="<?= ownerEscape($btnClass) ?>" href="<?= ownerEscape($act['href']) ?>">
                        <?php if (!empty($act['icon'])): ?><?= pr_icon($act['icon'], 'pr-icon pr-icon--sm') ?><?php endif; ?>
                        <span><?= ownerEscape($act['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

function ownerManilaDateLabel(?string $value): string
{
    return $value === null ? '—' : (new DateTimeImmutable($value, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Asia/Manila'))->format('M j, Y');
}

function ownerManilaWeekday(?string $value): string
{
    return $value === null ? '' : (new DateTimeImmutable($value, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Asia/Manila'))->format('l');
}

function ownerManilaTimeRange(?string $start, ?string $end): string
{
    if ($start === null) {
        return '—';
    }
    $tz = new DateTimeZone('Asia/Manila');
    $s = (new DateTimeImmutable($start, new DateTimeZone('UTC')))->setTimezone($tz)->format('g:i A');
    if ($end === null) {
        return $s;
    }
    $e = (new DateTimeImmutable($end, new DateTimeZone('UTC')))->setTimezone($tz)->format('g:i A');
    return $s . ' – ' . $e;
}

function ownerCourtForm(
    int $facilityId,
    array $depositBounds,
    ?array $court = null,
    ?array $facility = null,
    ?string $cancelHref = null
): void {
    [$minimum, $maximum] = $depositBounds;
    $isEdit = $court !== null;
    ?>
    <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
        <?php if (!$isEdit): ?>
            <?php ownerActionFields('create_court', 'facility_id', $facilityId); ?>
        <?php else: ?>
            <?php ownerActionFields('edit_court', 'court_id', (int) $court['court_id']); ?>
        <?php endif; ?>

        <?php ownerFormFeedback(); ?>

        <?php if ($facility !== null): ?>
            <div class="pr-info-strip">
                <span style="display:inline-flex;align-items:center;gap:8px;">
                    <?= pr_icon('map-pin', 'pr-icon pr-icon--sm') ?>
                    <span><strong><?= ownerEscape($facility['facility_name']) ?></strong> · <?= ownerEscape($facility['address']) ?>, <?= ownerEscape($facility['barangay_name']) ?></span>
                </span>
                <span class="pr-tag"><?= ownerEscape($facility['facility_type']) ?> Facility</span>
            </div>
        <?php endif; ?>

        <label class="pr-field">
            <span>Court Name</span>
            <input class="pr-input" name="court_name" maxlength="100" placeholder="e.g. Court 1 — Main Court" required value="<?= ownerEscape($court['court_name'] ?? '') ?>">
        </label>

        <div class="pr-form-grid-2">
            <label class="pr-field">
                <span>Hourly Rate (₱)</span>
                <input class="pr-input pr-mono" type="number" name="hourly_rate" min="0" max="99999999.99" step=".01" required
                       placeholder="0.00" value="<?= ownerEscape($court['hourly_rate'] ?? '0.00') ?>">
                <span class="pr-field-help">Rate per fixed 1-hour slot in Philippine pesos (₱0.00 for free courts).</span>
            </label>
            <label class="pr-field">
                <span>Deposit Percentage (%)</span>
                <input class="pr-input pr-mono" type="number" name="deposit_percent" min="<?= $minimum ?>" max="<?= $maximum ?>" step="1"
                       placeholder="Platform default"
                       value="<?= $isEdit && $court['deposit_percent'] !== null ? (int) $court['deposit_percent'] : '' ?>">
                <span class="pr-field-help">Optional: <?= $minimum ?>–<?= $maximum ?>%, or leave blank for platform default. Applies to new bookings.</span>
            </label>
        </div>

        <div class="pr-form-grid-2">
            <label class="pr-field">
                <span>Availability Status</span>
                <select class="pr-select" name="court_status" data-court-status-select>
                    <?php foreach (['Active', 'Inactive', 'Maintenance'] as $status): ?>
                        <option value="<?= ownerEscape($status) ?>"<?= ($court['court_status'] ?? 'Active') === $status ? ' selected' : '' ?>><?= ownerEscape($status) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="pr-field-help">Active courts can generate bookable slots and accept Player reservations.</span>
            </label>
            <label class="pr-field">
                <span>Slot Duration</span>
                <input class="pr-input" value="1 Hour (Fixed Platform Standard)" readonly aria-readonly="true">
                <span class="pr-field-help">All PickleReserve courts use fixed 60-minute booking slots.</span>
            </label>
        </div>

        <?php if ($isEdit): ?>
            <div class="pr-dialog-section">
                <span class="pr-dialog-section-title">Conflict Handling When Disabling Court</span>
                <p class="pr-small">Only used when changing an Active court to Inactive or Maintenance while future bookings exist. Existing Pending receipts must always be reviewed before bulk cancellation.</p>
                <div class="pr-form-grid-2">
                    <label class="pr-field">
                        <span>If Future Bookings Exist</span>
                        <select class="pr-select" name="disable_mode">
                            <option value="">Ask before changing if conflicts exist</option>
                            <option value="block">Block new bookings and keep existing ones</option>
                            <option value="cancel">Cancel eligible future bookings and flag full refunds</option>
                        </select>
                    </label>
                    <label class="pr-field">
                        <span>Cancellation Reason (if cancelling future bookings)</span>
                        <input class="pr-input" name="disable_reason" maxlength="1000" placeholder="Required only when cancelling future bookings">
                    </label>
                </div>
            </div>
        <?php endif; ?>

        <div class="pr-form-actions" style="padding-top:16px;border-top:1px solid var(--pr-border);">
            <?php if ($cancelHref !== null): ?>
                <a class="pr-btn pr-btn--secondary" href="<?= ownerEscape($cancelHref) ?>">Cancel</a>
            <?php endif; ?>
            <button class="pr-btn pr-btn--primary" type="submit">
                <?= pr_icon($isEdit ? 'check' : 'plus', 'pr-icon pr-icon--sm') ?>
                <span><?= $isEdit ? 'Update Court' : 'Save Court' ?></span>
            </button>
        </div>
    </form>
    <?php
}

function ownerHourSelect(string $name, mixed $minutes, bool $closing, string $ariaLabel = '', string $extraAttrs = ''): void
{
    $aria = $ariaLabel !== '' ? ' aria-label="' . ownerEscape($ariaLabel) . '"' : '';
    ?>
    <select class="pr-select" name="<?= ownerEscape($name) ?>"<?= $aria ?><?= $extraAttrs !== '' ? ' ' . $extraAttrs : '' ?>>
        <option value="">Closed</option>
        <?php for ($hour = $closing ? 1 : 0; $hour <= ($closing ? 24 : 23); ++$hour): ?>
            <?php
            $time = sprintf('%02d:00', $hour);
            $display = $hour === 24 ? '12:00 AM (+1)' : date('g:i A', mktime($hour, 0));
            ?>
            <option value="<?= $time ?>" <?= $minutes !== null && (int) $minutes === $hour * 60 ? 'selected' : '' ?>><?= $display ?> (<?= $time ?>)</option>
        <?php endfor; ?>
    </select>
    <?php
}

function ownerScheduleAddForms(
    int $facilityId,
    array $courts,
    int $courtId,
    array $calendar,
    string $cancelHref,
    bool $canManage
): void {
    $todayManila = (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    $courtName = $courts[$courtId]['court_name'] ?? '';
    ?>
    <section class="pr-card pr-form-card" aria-labelledby="schedule-info-heading">
        <div class="pr-card-head">
            <div>
                <h2 id="schedule-info-heading" class="pr-card-title"><?= pr_icon('calendar') ?><span>Schedule Information</span></h2>
                <p class="pr-small" style="margin-top:2px;">Set custom opening hours or a full-day closure for a specific date (Asia/Manila). Existing holds and bookings remain protected.</p>
            </div>
            <span class="pr-tag">Date Override / Closure</span>
        </div>
        <div class="pr-card-body">
            <form method="post" action="actions.php" class="pr-form-stack" data-owner-action data-date-schedule-form>
                <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="save_date_hours">
                <?php ownerFormFeedback(); ?>

                <div class="pr-form-grid-2">
                    <label class="pr-field">
                        <span>Court</span>
                        <select class="pr-select" name="court_id" required data-schedule-court-switch data-facility-id="<?= $facilityId ?>">
                            <?php foreach ($courts as $cId => $courtItem): ?>
                                <option value="<?= (int) $cId ?>"<?= (int) $cId === $courtId ? ' selected' : '' ?>>
                                    <?= ownerEscape($courtItem['court_name']) ?> (<?= ownerEscape($courtItem['court_status']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="pr-field">
                        <span>Date (Manila)</span>
                        <input class="pr-input" type="date" name="local_date" min="<?= ownerEscape($todayManila) ?>" required>
                    </label>
                </div>

                <div class="pr-form-grid-2">
                    <label class="pr-field">
                        <span>Opening Time</span>
                        <?php ownerHourSelect('opens', 480, false, 'Opening time', 'data-date-opens'); ?>
                    </label>
                    <label class="pr-field">
                        <span>Closing Time</span>
                        <?php ownerHourSelect('closes', 1200, true, 'Closing time', 'data-date-closes'); ?>
                    </label>
                </div>

                <div class="pr-form-grid-2">
                    <label class="pr-field">
                        <span>Slot Duration</span>
                        <input class="pr-input" value="1 Hour (Fixed)" readonly aria-readonly="true">
                        <span class="pr-field-help">Whole hours only. Use 12:00 AM (+1 / 24:00) for midnight closing.</span>
                    </label>
                    <label class="pr-field">
                        <span>Status</span>
                        <select class="pr-select" data-date-status-mode aria-label="Date availability status">
                            <option value="open" selected>Available (Custom Operating Hours)</option>
                            <option value="closed">Closed (Full-Day Closure)</option>
                        </select>
                        <span class="pr-field-help">Choosing Closed sets both time fields to Closed to mark a full-day closure.</span>
                    </label>
                </div>

                <div class="pr-form-actions" style="padding-top:16px;border-top:1px solid var(--pr-border);">
                    <a class="pr-btn pr-btn--secondary" href="<?= ownerEscape($cancelHref) ?>">Cancel</a>
                    <button class="pr-btn pr-btn--primary" type="submit"<?= !$canManage ? ' disabled' : '' ?>>
                        <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                        <span>Save Schedule</span>
                    </button>
                </div>
            </form>

            <?php if ($calendar['dates']): ?>
                <div class="pr-override-list">
                    <span class="pr-dialog-section-title">Active Date Overrides for <?= ownerEscape($courtName) ?></span>
                    <?php foreach ($calendar['dates'] as $dateRow): ?>
                        <form method="post" action="actions.php" class="pr-override-item" data-owner-action>
                            <?php ownerActionFields('remove_date_hours', 'court_id', $courtId); ?>
                            <input type="hidden" name="local_date" value="<?= ownerEscape($dateRow['local_date']) ?>">
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <strong class="pr-mono"><?= ownerEscape($dateRow['local_date']) ?></strong>
                                <?php if ($dateRow['opens_minute'] === null): ?>
                                    <span class="pr-badge pr-badge--danger pr-badge--dot">Closed</span>
                                <?php else: ?>
                                    <span class="pr-badge pr-badge--info pr-badge--dot pr-mono">
                                        <?= sprintf('%02d:00 – %02d:00', (int) $dateRow['opens_minute'] / 60, (int) $dateRow['closes_minute'] / 60) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit"<?= !$canManage ? ' disabled' : '' ?>>Restore Weekly</button>
                        </form>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="pr-card pr-form-card" aria-labelledby="weekly-heading">
        <div class="pr-card-head">
            <div>
                <h2 id="weekly-heading" class="pr-card-title"><?= pr_icon('clock') ?><span>Weekly Operating Hours — <?= ownerEscape($courtName) ?></span></h2>
                <p class="pr-small" style="margin-top:2px;">Refreshes rolling 30-day one-hour slots for this court without altering existing holds or reservations.</p>
            </div>
            <span class="pr-tag">1 Hour Fixed</span>
        </div>
        <div class="pr-card-body">
            <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                <?php ownerActionFields('save_weekly_hours', 'court_id', $courtId); ?>
                <?php ownerFormFeedback(); ?>

                <div class="pr-weekly-grid">
                    <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $index => $day): ?>
                        <?php $weekday = $index + 1; $hours = $calendar['weekly'][$weekday] ?? []; ?>
                        <div class="pr-weekly-row">
                            <span class="pr-weekly-day"><?= $day ?></span>
                            <?php ownerHourSelect("weekly[$weekday][open]", $hours['opens_minute'] ?? null, false, "$day opening time"); ?>
                            <?php ownerHourSelect("weekly[$weekday][close]", $hours['closes_minute'] ?? null, true, "$day closing time"); ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="pr-form-actions" style="padding-top:16px;border-top:1px solid var(--pr-border);">
                    <a class="pr-btn pr-btn--secondary" href="<?= ownerEscape($cancelHref) ?>">Cancel</a>
                    <button class="pr-btn pr-btn--primary" type="submit"<?= !$canManage ? ' disabled' : '' ?>>
                        <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                        <span>Save Weekly Schedule</span>
                    </button>
                </div>
            </form>
        </div>
    </section>

    <section class="pr-card pr-form-card">
        <details style="padding:18px 22px;">
            <summary style="cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:12px;font-weight:700;color:var(--pr-ink);">
                <span style="display:inline-flex;align-items:center;gap:8px;">
                    <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                    <span>Add Individual 1-Hour Slot (Legacy Unconfigured Courts Only)</span>
                </span>
                <span class="pr-small">Optional</span>
            </summary>
            <div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--pr-border);">
                <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                    <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="create_schedule">
                    <?php ownerFormFeedback(); ?>
                    <p class="pr-small">Use only on courts that do not yet have weekly operating hours configured. Slots span exactly 60 minutes from the selected Manila start time.</p>
                    <div class="pr-form-grid-2">
                        <label class="pr-field">
                            <span>Court</span>
                            <select class="pr-select" name="court_id" required>
                                <?php foreach ($courts as $cId => $courtItem): ?>
                                    <option value="<?= (int) $cId ?>"<?= (int) $cId === $courtId ? ' selected' : '' ?>><?= ownerEscape($courtItem['court_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="pr-field">
                            <span>Start Date &amp; Time (Manila)</span>
                            <input class="pr-input" type="datetime-local" name="start" required>
                        </label>
                    </div>
                    <div class="pr-form-actions">
                        <button class="pr-btn pr-btn--secondary" type="submit"<?= !$canManage ? ' disabled' : '' ?>>Create Single 1-Hour Slot</button>
                    </div>
                </form>
            </div>
        </details>
    </section>
    <?php
}

function ownerCalendarForms(int $courtId, array $calendar, string $courtName): void
{
    ownerScheduleAddForms(0, [$courtId => ['court_name' => $courtName, 'court_status' => 'Active']], $courtId, $calendar, '?view=schedules', true);
}

function ownerRefundTable(array $refunds, array $params): void
{
    ?>
    <section class="pr-card" aria-labelledby="refund-heading">
        <div class="pr-card-head">
            <div style="display:flex;align-items:center;gap:10px;">
                <h2 id="refund-heading" class="pr-card-title">Refunds Due</h2>
                <span class="pr-count-pill"><?= (int) $refunds['total'] ?> Total</span>
            </div>
        </div>
        <?php if (!$refunds['rows']): ?>
            <?php ownerEmptyState('check-circle', 'No Outstanding Refunds', 'No outstanding refunds. All eligible refund records are up to date.'); ?>
        <?php else: ?>
            <div class="pr-table-wrap">
                <table class="pr-table">
                    <thead>
                        <tr>
                            <th scope="col">Booking Reference</th>
                            <th scope="col">Player</th>
                            <th scope="col">Court</th>
                            <th scope="col">Payment Recorded</th>
                            <th scope="col">Record Manual Refund</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($refunds['rows'] as $refund): ?>
                            <tr>
                                <td class="pr-mono"><strong><?= ownerEscape($refund['booking_reference']) ?></strong></td>
                                <td>
                                    <div class="pr-cell-entity">
                                        <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                                        <strong><?= ownerEscape($refund['fullname']) ?></strong>
                                    </div>
                                </td>
                                <td><?= ownerEscape($refund['court_name']) ?></td>
                                <td class="pr-mono">
                                    <strong><?= $refund['amount'] !== null ? ownerEscape(ownerAmount($refund['amount'])) : '—' ?></strong>
                                    <span class="pr-cell-sub"><?= ownerEscape($refund['payment_status'] ?? 'Recorded') ?></span>
                                </td>
                                <td>
                                    <form method="post" action="actions.php" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;" data-owner-action data-confirm="Mark this manual refund as completed?">
                                        <?php ownerActionFields('record_refund', 'reservation_id', (int) $refund['reservation_id']); ?>
                                        <input class="pr-input" name="refund_reference" required maxlength="500" placeholder="Transfer ref or completion note" aria-label="Refund reference or note" style="min-height:36px;width:220px;">
                                        <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">
                                            <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                            <span>Mark Done</span>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php ownerPagination($refunds, $params, 'reservation_page', 'Refund pages'); ?>
        <?php endif; ?>
    </section>
    <?php
}
