<?php

require_once __DIR__ . '/owner_data.php';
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
    <form method="post" action="actions.php" class="toolbar-row" data-owner-action>
        <?php if ($court === null): ?>
            <?php ownerActionFields('create_court', 'facility_id', $facilityId); ?>
        <?php else: ?>
            <?php ownerActionFields('edit_court', 'court_id', (int) $court['court_id']); ?>
        <?php endif; ?>
        <label class="pr-field"><span>Court name</span>
            <input class="pr-input" name="court_name" maxlength="100" required value="<?= ownerEscape($court['court_name'] ?? '') ?>">
        </label>
        <label class="pr-field"><span>Deposit (%)</span>
            <input class="pr-input" type="number" name="deposit_percent" min="<?= $minimum ?>" max="<?= $maximum ?>" step="1"
                   value="<?= $court !== null && $court['deposit_percent'] !== null ? (int) $court['deposit_percent'] : '' ?>">
            <small>Enter <?= $minimum ?>–<?= $maximum ?>%, or leave blank for the platform default. Applies to new bookings.</small>
        </label>
        <label class="pr-field"><span>Hourly rate (₱)</span>
            <input class="pr-input" type="number" name="hourly_rate" min="0" max="99999999.99" step=".01" required
                   value="<?= ownerEscape($court['hourly_rate'] ?? '0.00') ?>">
        </label>
        <?php if ($court !== null): ?>
            <label class="pr-field"><span>Court status</span>
                <select class="pr-select" name="court_status">
                    <?php foreach (['Active', 'Inactive', 'Maintenance'] as $status): ?>
                        <option <?= $court['court_status'] === $status ? 'selected' : '' ?>><?= ownerEscape($status) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="pr-field"><span>If disabling with future bookings</span>
                <select class="pr-select" name="disable_mode">
                    <option value="">Ask for a decision</option>
                    <option value="block">Block new bookings and keep existing ones</option>
                    <option value="cancel">Cancel future bookings and flag full refunds</option>
                </select>
            </label>
            <label class="pr-field"><span>Reason if cancelling future bookings</span>
                <input class="pr-input" name="disable_reason" maxlength="1000">
            </label>
        <?php endif; ?>
        <button class="pr-btn pr-btn--primary" type="submit"><?= $court === null ? 'Create court' : 'Save court' ?></button>
    </form>
    <?php
}

function ownerHourSelect(string $name, mixed $minutes, bool $closing): void
{
    ?>
    <select class="pr-select" name="<?= ownerEscape($name) ?>">
        <option value="">Closed</option>
        <?php for ($hour = $closing ? 1 : 0; $hour <= ($closing ? 24 : 23); ++$hour): ?>
            <?php $time = sprintf('%02d:00', $hour); ?>
            <option value="<?= $time ?>" <?= $minutes !== null && (int) $minutes === $hour * 60 ? 'selected' : '' ?>><?= $time ?></option>
        <?php endfor; ?>
    </select>
    <?php
}

function ownerCalendarForms(int $courtId, array $calendar): void
{
    ?>
    <section class="pr-card" aria-labelledby="weekly-heading">
        <div class="pr-card-head"><h2 id="weekly-heading" class="pr-card-title">Weekly schedule</h2></div>
        <div class="pr-card-body toolbar-stack">
            <label class="pr-field"><span>Slot length</span><input class="pr-input" value="60 minutes" readonly></label>
            <p class="pr-small">Hours use Manila time. Leave both hours closed for a full-day closure. Saving refreshes the next 30 calendar days.</p>
            <form method="post" action="actions.php" data-owner-action>
                <?php ownerActionFields('save_weekly_hours', 'court_id', $courtId); ?>
                <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $index => $day): ?>
                    <?php $weekday = $index + 1; $hours = $calendar['weekly'][$weekday] ?? []; ?>
                    <fieldset class="toolbar-row">
                        <legend><?= $day ?></legend>
                        <label class="pr-field"><span>Opens</span><?php ownerHourSelect("weekly[$weekday][open]", $hours['opens_minute'] ?? null, false); ?></label>
                        <label class="pr-field"><span>Closes</span><?php ownerHourSelect("weekly[$weekday][close]", $hours['closes_minute'] ?? null, true); ?></label>
                    </fieldset>
                <?php endforeach; ?>
                <button class="pr-btn pr-btn--primary" type="submit">Save weekly schedule</button>
            </form>
        </div>
    </section>
    <section class="pr-card" aria-labelledby="date-heading">
        <div class="pr-card-head"><h2 id="date-heading" class="pr-card-title">Closures and date overrides</h2></div>
        <div class="pr-card-body toolbar-stack">
            <form method="post" action="actions.php" class="toolbar-row" data-owner-action>
                <?php ownerActionFields('save_date_hours', 'court_id', $courtId); ?>
                <label class="pr-field"><span>Date</span><input class="pr-input" type="date" name="local_date" required></label>
                <label class="pr-field"><span>Opens</span><?php ownerHourSelect('opens', null, false); ?></label>
                <label class="pr-field"><span>Closes</span><?php ownerHourSelect('closes', null, true); ?></label>
                <button class="pr-btn pr-btn--primary" type="submit">Save date override</button>
            </form>
            <?php foreach ($calendar['dates'] as $date): ?>
                <form method="post" action="actions.php" class="toolbar-row" data-owner-action>
                    <?php ownerActionFields('remove_date_hours', 'court_id', $courtId); ?>
                    <input type="hidden" name="local_date" value="<?= ownerEscape($date['local_date']) ?>">
                    <span><?= ownerEscape($date['local_date']) ?> · <?= $date['opens_minute'] === null ? 'Closed' :
                        sprintf('%02d:00 to %02d:00', (int) $date['opens_minute'] / 60, (int) $date['closes_minute'] / 60) ?></span>
                    <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit">Restore weekly hours</button>
                </form>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
}

function ownerRefundTable(array $refunds, array $params): void
{
    ?>
    <section class="pr-card" aria-labelledby="refund-heading">
        <div class="pr-card-head"><h2 id="refund-heading" class="pr-card-title">Refunds due</h2>
            <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?<?= ownerEscape(http_build_query(['view' => 'reservations', 'facility' => $params['facility']])) ?>">Reservations</a>
        </div>
        <?php if (!$refunds['rows']): ?>
            <div class="pr-empty"><p>No refunds to record for this facility.</p></div>
        <?php else: ?>
            <div class="pr-table-wrap">
                <table class="pr-table">
                    <thead><tr><th scope="col">Booking</th><th scope="col">Player</th><th scope="col">Court</th>
                        <th scope="col">Payment recorded</th><th scope="col">Record refund</th></tr></thead>
                    <tbody>
                        <?php foreach ($refunds['rows'] as $refund): ?>
                            <tr>
                                <td><?= ownerEscape($refund['booking_reference']) ?></td>
                                <td><?= ownerEscape($refund['fullname']) ?></td>
                                <td><?= ownerEscape($refund['court_name']) ?></td>
                                <td><?= $refund['amount'] !== null ? ownerEscape(ownerAmount($refund['amount'])) : '—' ?>
                                    <?= ownerEscape($refund['payment_status'] ?? '') ?></td>
                                <td><form method="post" action="actions.php" class="toolbar-row" data-owner-action>
                                    <?php ownerActionFields('record_refund', 'reservation_id', (int) $refund['reservation_id']); ?>
                                    <label class="pr-field"><span>Reference or note</span><input class="pr-input" name="refund_reference" required maxlength="500"></label>
                                    <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit">Mark refund done</button>
                                </form></td>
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
