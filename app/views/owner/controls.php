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

function ownerCourtForm(int $facilityId, array $depositBounds, ?array $court = null): void
{
    [$minimum, $maximum] = $depositBounds;
    ?>
    <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
        <?php if ($court === null): ?>
            <?php ownerActionFields('create_court', 'facility_id', $facilityId); ?>
        <?php else: ?>
            <?php ownerActionFields('edit_court', 'court_id', (int) $court['court_id']); ?>
        <?php endif; ?>

        <div class="pr-form-grid-2">
            <label class="pr-field">
                <span>Court Name</span>
                <input class="pr-input" name="court_name" maxlength="100" placeholder="e.g. Court A" required value="<?= ownerEscape($court['court_name'] ?? '') ?>">
            </label>
            <label class="pr-field">
                <span>Hourly Rate (₱)</span>
                <input class="pr-input pr-mono" type="number" name="hourly_rate" min="0" max="99999999.99" step=".01" required
                       value="<?= ownerEscape($court['hourly_rate'] ?? '0.00') ?>">
            </label>
            <label class="pr-field">
                <span>Deposit (%)</span>
                <input class="pr-input pr-mono" type="number" name="deposit_percent" min="<?= $minimum ?>" max="<?= $maximum ?>" step="1"
                       placeholder="Platform default"
                       value="<?= $court !== null && $court['deposit_percent'] !== null ? (int) $court['deposit_percent'] : '' ?>">
                <span class="pr-field-help">Enter <?= $minimum ?>–<?= $maximum ?>%, or leave blank for platform default. Applies to new bookings.</span>
            </label>

            <?php if ($court !== null): ?>
                <label class="pr-field">
                    <span>Availability Status</span>
                    <select class="pr-select" name="court_status">
                        <?php foreach (['Active', 'Inactive', 'Maintenance'] as $status): ?>
                            <option value="<?= ownerEscape($status) ?>"<?= $court['court_status'] === $status ? ' selected' : '' ?>><?= ownerEscape($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="pr-field">
                    <span>If Disabling with Future Bookings</span>
                    <select class="pr-select" name="disable_mode">
                        <option value="">Ask for a decision</option>
                        <option value="block">Block new bookings and keep existing ones</option>
                        <option value="cancel">Cancel future bookings and flag full refunds</option>
                    </select>
                </label>
                <label class="pr-field">
                    <span>Reason (if cancelling future bookings)</span>
                    <input class="pr-input" name="disable_reason" maxlength="1000" placeholder="Required only when cancelling future bookings">
                </label>
            <?php endif; ?>
        </div>

        <div class="pr-form-actions" style="padding-top:12px;border-top:1px solid var(--pr-border);">
            <button class="pr-btn pr-btn--primary" type="submit">
                <?= pr_icon($court === null ? 'plus' : 'check', 'pr-icon pr-icon--sm') ?>
                <span><?= $court === null ? 'Create Court' : 'Save Changes' ?></span>
            </button>
        </div>
    </form>
    <?php
}

function ownerHourSelect(string $name, mixed $minutes, bool $closing): void
{
    ?>
    <select class="pr-select" name="<?= ownerEscape($name) ?>">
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

function ownerCalendarForms(int $courtId, array $calendar, string $courtName): void
{
    ?>
    <div class="pr-two-col" style="margin-bottom:20px;">
        <section class="pr-card" aria-labelledby="date-heading">
            <div class="pr-card-head">
                <div>
                    <h2 id="date-heading" class="pr-card-title"><?= pr_icon('calendar') ?><span>Date Override / Closure</span></h2>
                    <p class="pr-small" style="margin-top:2px;">Configure custom hours or close a specific date for <strong><?= ownerEscape($courtName) ?></strong>.</p>
                </div>
            </div>
            <div class="pr-card-body">
                <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                    <?php ownerActionFields('save_date_hours', 'court_id', $courtId); ?>
                    <label class="pr-field">
                        <span>Date (Manila)</span>
                        <input class="pr-input" type="date" name="local_date" required>
                    </label>
                    <div class="pr-form-grid-2">
                        <label class="pr-field"><span>Opening Time</span><?php ownerHourSelect('opens', null, false); ?></label>
                        <label class="pr-field"><span>Closing Time</span><?php ownerHourSelect('closes', null, true); ?></label>
                    </div>
                    <div class="pr-form-grid-2">
                        <label class="pr-field">
                            <span>Slot Duration</span>
                            <input class="pr-input" value="1 Hour (Fixed)" readonly>
                        </label>
                        <div class="pr-field">
                            <span>Closure Hint</span>
                            <span class="pr-small" style="padding-top:10px;">Leave Opening and Closing set to Closed for a full-day closure.</span>
                        </div>
                    </div>
                    <div class="pr-form-actions" style="padding-top:12px;border-top:1px solid var(--pr-border);">
                        <button class="pr-btn pr-btn--primary" type="submit">
                            <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                            <span>Save Schedule Override</span>
                        </button>
                    </div>
                </form>

                <?php if ($calendar['dates']): ?>
                    <div style="margin-top:18px;padding-top:16px;border-top:1px solid var(--pr-border);display:grid;gap:8px;">
                        <p class="pr-small" style="font-weight:700;text-transform:uppercase;letter-spacing:0.04em;">Active Date Overrides</p>
                        <?php foreach ($calendar['dates'] as $date): ?>
                            <form method="post" action="actions.php" style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:8px 12px;background:var(--pr-surface-subtle);border-radius:8px;" data-owner-action>
                                <?php ownerActionFields('remove_date_hours', 'court_id', $courtId); ?>
                                <input type="hidden" name="local_date" value="<?= ownerEscape($date['local_date']) ?>">
                                <span class="pr-mono" style="font-size:13px;">
                                    <strong><?= ownerEscape($date['local_date']) ?></strong> ·
                                    <?= $date['opens_minute'] === null ? 'Closed' : sprintf('%02d:00 – %02d:00', (int) $date['opens_minute'] / 60, (int) $date['closes_minute'] / 60) ?>
                                </span>
                                <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit">Restore Weekly</button>
                            </form>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="pr-card" aria-labelledby="weekly-heading">
            <div class="pr-card-head">
                <div>
                    <h2 id="weekly-heading" class="pr-card-title"><?= pr_icon('clock') ?><span>Weekly Operating Hours</span></h2>
                    <p class="pr-small" style="margin-top:2px;">Refreshes rolling 30-day one-hour slots for <strong><?= ownerEscape($courtName) ?></strong> without altering booked slots.</p>
                </div>
                <span class="pr-tag">1 Hour Fixed</span>
            </div>
            <div class="pr-card-body">
                <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                    <?php ownerActionFields('save_weekly_hours', 'court_id', $courtId); ?>
                    <div style="display:grid;gap:8px;">
                        <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $index => $day): ?>
                            <?php $weekday = $index + 1; $hours = $calendar['weekly'][$weekday] ?? []; ?>
                            <div style="display:grid;grid-template-columns:92px 1fr 1fr;gap:8px;align-items:center;">
                                <span style="font-size:13px;font-weight:600;color:var(--pr-ink);"><?= $day ?></span>
                                <?php ownerHourSelect("weekly[$weekday][open]", $hours['opens_minute'] ?? null, false); ?>
                                <?php ownerHourSelect("weekly[$weekday][close]", $hours['closes_minute'] ?? null, true); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="pr-form-actions" style="padding-top:12px;border-top:1px solid var(--pr-border);">
                        <button class="pr-btn pr-btn--primary" type="submit">
                            <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                            <span>Save Weekly Schedule</span>
                        </button>
                    </div>
                </form>
            </div>
        </section>
    </div>
    <?php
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
            <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?<?= ownerEscape(http_build_query(['view' => 'reservations', 'facility' => $params['facility']])) ?>">
                <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                <span>Reservations</span>
            </a>
        </div>
        <?php if (!$refunds['rows']): ?>
            <div class="pr-empty">
                <div class="pr-empty-icon"><?= pr_icon('check-circle', 'pr-icon pr-icon--lg') ?></div>
                <p>No refunds are pending for this facility.</p>
            </div>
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
                                    <form method="post" action="actions.php" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;" data-owner-action data-confirm="Mark this refund as completed?">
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
