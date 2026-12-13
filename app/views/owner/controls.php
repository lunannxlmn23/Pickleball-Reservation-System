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
        <span class="pr-inline-feedback-icon" aria-hidden="true"><?= pr_icon('alert-circle', 'pr-icon pr-icon--sm') ?></span>
        <div class="pr-inline-feedback-body">
            <strong class="pr-inline-feedback-title" data-form-feedback-title hidden></strong>
            <span data-form-feedback-text></span>
        </div>
        <button type="button" class="pr-inline-feedback-close" data-dismiss-feedback aria-label="Dismiss message">
            <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
        </button>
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

function ownerShortHour(int $minutes): string
{
    $hour = intdiv($minutes, 60);
    if ($hour === 24 || $hour === 0) {
        return '12AM';
    }
    if ($hour === 12) {
        return '12PM';
    }
    return $hour > 12 ? ($hour - 12) . 'PM' : $hour . 'AM';
}

function ownerWeekSummaryStrip(array $calendar, string $courtName, ?string $configureHref = null): void
{
    $weekly = $calendar['weekly'] ?? [];
    $overrides = $calendar['dates'] ?? [];
    $days = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    ?>
    <section class="pr-week-summary-card" aria-label="Weekly operating hours summary">
        <div class="pr-week-summary-head">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <strong style="font-size:13.5px;color:var(--pr-ink);"><?= ownerEscape($courtName) ?> · Weekly Hours</strong>
                <span class="pr-tag">1-Hour Slots</span>
                <?php if ($overrides): ?>
                    <span class="pr-count-pill"><?= count($overrides) ?> special date<?= count($overrides) === 1 ? '' : 's' ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div class="pr-week-pills">
            <?php foreach ($days as $num => $short): ?>
                <?php
                $row = $weekly[$num] ?? null;
                $isOpen = $row !== null && $row['opens_minute'] !== null && $row['closes_minute'] !== null;
                ?>
                <div class="pr-day-pill<?= $isOpen ? ' is-open' : '' ?>">
                    <strong><?= $short ?></strong>
                    <span><?= $isOpen ? ownerShortHour((int) $row['opens_minute']) . '–' . ownerShortHour((int) $row['closes_minute']) : 'Closed' ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
}

function ownerCourtForm(
    int $facilityId,
    array $depositBounds,
    ?array $court = null,
    ?array $facility = null,
    ?string $cancelHref = null,
    ?array $setupApplication = null,
    array $barangays = [],
    bool $inModal = false,
    array $existingPhotos = []
): void {
    [$minimum, $maximum] = $depositBounds;
    $isFirstSetup = $setupApplication !== null && $facilityId === 0;
    $isEdit = !$isFirstSetup && $court !== null;
    $initialRate = (float) ($court['hourly_rate'] ?? 0);
    $initialDeposit = $isEdit && $court['deposit_percent'] !== null ? (int) $court['deposit_percent'] : null;
    $initialStatus = (string) ($court['court_status'] ?? 'Active');
    $depositAmount = $initialDeposit !== null ? round($initialRate * $initialDeposit / 100, 2) : null;
    $balanceAmount = $depositAmount !== null ? max(0, round($initialRate - $depositAmount, 2)) : null;
    $stepOffset = $isFirstSetup ? 1 : 0;
    if (!$existingPhotos && is_string($court['photo_path'] ?? null) && $court['photo_path'] !== '') {
        $existingPhotos = [['photo_id' => 0, 'photo_path' => $court['photo_path']]];
    }
    static $photoFormSeq = 0;
    $photoInputId = 'court-photo-input-' . (++$photoFormSeq);
    ?>
    <form method="post" action="actions.php" enctype="multipart/form-data" class="pr-form-stack" data-owner-action data-court-form data-initial-status="<?= ownerEscape($initialStatus) ?>">
        <?php if ($isFirstSetup): ?>
            <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="create_first_court">
        <?php elseif (!$isEdit): ?>
            <?php ownerActionFields('create_court', 'facility_id', $facilityId); ?>
        <?php else: ?>
            <?php ownerActionFields('edit_court', 'court_id', (int) $court['court_id']); ?>
        <?php endif; ?>

        <?php ownerFormFeedback(); ?>

        <?php if ($isFirstSetup): ?>
            <div class="pr-form-section">
                <div class="pr-form-section-head">
                    <h3 class="pr-form-section-title">1. Facility Setup</h3>
                    <span class="pr-tag"><?= ownerEscape($setupApplication['business_name']) ?></span>
                </div>
                <div class="pr-form-grid-2">
                    <label class="pr-field">
                        <span>Facility Classification</span>
                        <select class="pr-select" name="facility_type" required>
                            <option value="">Choose type</option>
                            <option value="Public">Public</option>
                            <option value="Private">Private</option>
                        </select>
                    </label>
                </div>
            </div>
        <?php endif; ?>

        <div class="pr-form-section">
            <div class="pr-form-section-head">
                <h3 class="pr-form-section-title"><?= 1 + $stepOffset ?>. Court Details</h3>
                <span class="pr-tag">1-Hour Slots</span>
            </div>
            <div class="pr-form-grid-2">
                <label class="pr-field">
                    <span>Court Name</span>
                    <input class="pr-input" name="court_name" maxlength="100" placeholder="e.g. Court 1" required value="<?= ownerEscape($court['court_name'] ?? '') ?>">
                </label>
                <label class="pr-field">
                    <span>Status</span>
                    <select class="pr-select" name="court_status" data-court-status-select>
                        <?php foreach (['Active', 'Inactive', 'Maintenance'] as $status): ?>
                            <option value="<?= ownerEscape($status) ?>"<?= $initialStatus === $status ? ' selected' : '' ?>><?= ownerEscape($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="pr-form-grid-2">
                <label class="pr-field">
                    <span>Court Barangay (Sogod)</span>
                    <select class="pr-select" name="barangay_id" required>
                        <option value="">Choose barangay</option>
                        <?php foreach ($barangays as $barangay): ?>
                            <option value="<?= (int) $barangay['barangay_id'] ?>"<?= (int) ($court['barangay_id'] ?? 0) === (int) $barangay['barangay_id'] ? ' selected' : '' ?>><?= ownerEscape($barangay['barangay_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$barangays): ?><span class="pr-field-help">No barangays are configured. Contact an Admin.</span><?php endif; ?>
                </label>
                <label class="pr-field">
                    <span>Court Street Address</span>
                    <input class="pr-input" name="address" maxlength="500" required value="<?= ownerEscape($court['address'] ?? '') ?>" placeholder="Building, street, or nearby landmark">
                    <span class="pr-field-help">Players see this address in search and on their reservation.</span>
                </label>
            </div>
            <div class="pr-field">
                <span>Court Photos <small style="color:var(--pr-muted);font-weight:400;">(Optional · Up to 6)</small></span>
                <div class="pr-photo-gallery" data-court-photo-box data-max-photos="6">
                    <div class="pr-photo-gallery-head">
                        <div class="pr-photo-upload-actions">
                            <input class="pr-photo-file-input" id="<?= ownerEscape($photoInputId) ?>" type="file" name="court_photos[]" accept="image/jpeg,image/png,image/webp" multiple data-court-photo-input>
                            <label class="pr-btn pr-btn--secondary pr-btn--sm" for="<?= ownerEscape($photoInputId) ?>">
                                <?= pr_icon('upload', 'pr-icon pr-icon--sm') ?>
                                <span>Add Photos</span>
                            </label>
                            <button type="button" class="pr-btn pr-btn--ghost pr-btn--sm" data-court-photo-clear hidden>Clear New</button>
                        </div>
                        <span class="pr-small" data-court-photo-count style="margin:0;font-weight:600;"><?= count($existingPhotos) ?> / 6 photos</span>
                    </div>
                    <p class="pr-small" data-court-photo-note style="margin:0;">Show the court, amenities, and what you offer · JPG, PNG, or WebP (Max 5 MB each)</p>
                    <div class="pr-photo-grid" data-court-photo-grid<?= $existingPhotos ? '' : ' hidden' ?>>
                        <?php foreach ($existingPhotos as $idx => $photo): ?>
                            <?php $pid = (int) ($photo['photo_id'] ?? 0); ?>
                            <div class="pr-photo-tile" data-existing-photo-tile="<?= $pid ?>">
                                <img src="../<?= ownerEscape((string) $photo['photo_path']) ?>" alt="<?= ownerEscape(($court['court_name'] ?? 'Court') . ' photo ' . ($idx + 1)) ?>">
                                <?php if ($idx === 0): ?>
                                    <span class="pr-photo-tile-badge">Cover</span>
                                <?php endif; ?>
                                <?php if ($isEdit && $pid > 0): ?>
                                    <button type="button" class="pr-photo-tile-remove" data-toggle-remove-photo="<?= $pid ?>" title="Remove photo" aria-label="Remove photo <?= $idx + 1 ?>">×</button>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div data-removed-photo-inputs></div>
                </div>
            </div>
        </div>

        <div class="pr-form-section">
            <div class="pr-form-section-head">
                <h3 class="pr-form-section-title"><?= 2 + $stepOffset ?>. Pricing &amp; Deposit</h3>
            </div>
            <div class="pr-form-grid-2">
                <label class="pr-field">
                    <span>Hourly Rate (₱)</span>
                    <input class="pr-input pr-mono" type="number" name="hourly_rate" min="0" max="99999999.99" step=".01" required
                           placeholder="0.00 (Free)" value="<?= ownerEscape($court['hourly_rate'] ?? '0.00') ?>" data-rate-input>
                </label>
                <label class="pr-field">
                    <span>Deposit (%)</span>
                    <input class="pr-input pr-mono" type="number" name="deposit_percent" min="<?= $minimum ?>" max="<?= $maximum ?>" step="1"
                           placeholder="Default (<?= $minimum ?>–<?= $maximum ?>%)"
                           value="<?= $initialDeposit !== null ? $initialDeposit : '' ?>" data-deposit-input>
                </label>
            </div>

            <div class="pr-pricing-preview" aria-live="polite" data-pricing-preview>
                <div class="pr-pricing-preview-item">
                    <span>Rate / Hr</span>
                    <strong data-preview-rate>₱<?= number_format($initialRate, 2) ?></strong>
                </div>
                <div class="pr-pricing-preview-item">
                    <span>Deposit</span>
                    <strong data-preview-deposit><?= $initialRate <= 0 ? 'Free (₱0.00)' : ($depositAmount !== null ? '₱' . number_format($depositAmount, 2) . " ({$initialDeposit}%)" : 'Platform default') ?></strong>
                </div>
                <div class="pr-pricing-preview-item">
                    <span>Balance</span>
                    <strong data-preview-balance><?= $initialRate <= 0 ? '₱0.00' : ($balanceAmount !== null ? '₱' . number_format($balanceAmount, 2) : 'At booking') ?></strong>
                </div>
            </div>
        </div>

        <?php if ($isEdit): ?>
            <div class="pr-form-section" data-disable-panel hidden>
                <div class="pr-form-section-head">
                    <h3 class="pr-form-section-title">3. Existing Future Bookings</h3>
                    <span class="pr-badge pr-badge--warn">Disabling Active Court</span>
                </div>
                <p class="pr-small">Choose how to handle any existing future bookings on this court. Pending deposit receipts must be reviewed individually before bulk cancellation.</p>
                <div class="pr-form-grid-2">
                    <label class="pr-field">
                        <span>Action for Future Bookings</span>
                        <select class="pr-select" name="disable_mode" data-disable-mode>
                            <option value="">Ask me if future bookings exist</option>
                            <option value="block">Keep existing bookings &amp; block new ones</option>
                            <option value="cancel">Cancel eligible bookings &amp; record refunds due</option>
                        </select>
                    </label>
                    <label class="pr-field" data-disable-reason-wrap hidden>
                        <span>Cancellation Reason</span>
                        <input class="pr-input" name="disable_reason" maxlength="1000" placeholder="Required when cancelling future bookings">
                    </label>
                </div>
            </div>
        <?php endif; ?>

        <div class="pr-form-actions" style="padding-top:4px;">
            <?php if ($inModal): ?>
                <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>
            <?php elseif ($cancelHref !== null): ?>
                <a class="pr-btn pr-btn--secondary" href="<?= ownerEscape($cancelHref) ?>">Cancel</a>
            <?php endif; ?>
            <button class="pr-btn pr-btn--primary" type="submit">
                <?= pr_icon($isEdit ? 'check' : 'plus', 'pr-icon pr-icon--sm') ?>
                <span><?= $isEdit ? 'Update Court' : 'Save Court &amp; Set Schedule' ?></span>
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
            <option value="<?= $time ?>" <?= $minutes !== null && (int) $minutes === $hour * 60 ? 'selected' : '' ?>><?= $display ?></option>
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
    bool $canManage,
    ?string $overrideDate = null,
    bool $inModal = false,
    array $courtCalendars = []
): void {
    $todayManila = (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    $courtName = $courts[$courtId]['court_name'] ?? '';
    $startOnOverride = $overrideDate !== null && $overrideDate !== '';
    $calendarPayload = [];
    if ($inModal) {
        foreach ($courts as $cId => $courtItem) {
            $cal = $courtCalendars[$cId] ?? ($cId === $courtId ? $calendar : ['weekly' => [], 'dates' => []]);
            $weeklyMap = [];
            for ($d = 1; $d <= 7; ++$d) {
                $row = $cal['weekly'][$d] ?? null;
                $o = $row['opens_minute'] ?? null;
                $c = $row['closes_minute'] ?? null;
                $weeklyMap[$d] = [
                    'open' => $o !== null ? sprintf('%02d:00', intdiv((int) $o, 60)) : '',
                    'close' => $c !== null ? sprintf('%02d:00', intdiv((int) $c, 60)) : '',
                ];
            }
            $datesList = [];
            foreach ($cal['dates'] ?? [] as $dateRow) {
                $datesList[] = [
                    'local_date' => (string) $dateRow['local_date'],
                    'closed' => $dateRow['opens_minute'] === null,
                    'label' => $dateRow['opens_minute'] === null
                        ? 'Closed'
                        : ownerShortHour((int) $dateRow['opens_minute']) . ' – ' . ownerShortHour((int) $dateRow['closes_minute']),
                ];
            }
            $calendarPayload[(string) $cId] = [
                'name' => (string) $courtItem['court_name'],
                'weekly' => $weeklyMap,
                'dates' => $datesList,
            ];
        }
    }
    $renderCancel = static function () use ($inModal, $cancelHref): void {
        if ($inModal) {
            echo '<button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>';
        } else {
            echo '<a class="pr-btn pr-btn--secondary" href="' . ownerEscape($cancelHref) . '">Cancel</a>';
        }
    };
    ?>
    <?php if ($inModal): ?>
        <div data-schedule-studio data-schedule-modal="1" data-can-manage="<?= $canManage ? '1' : '0' ?>" data-csrf="<?= ownerEscape($_SESSION['csrf_token'] ?? '') ?>" data-court-calendars="<?= ownerEscape(json_encode($calendarPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
            <div class="pr-dialog-head">
                <div>
                    <h2 id="add-schedule-modal-title">Configure Schedule</h2>
                    <p class="pr-small" style="margin-top:2px;">Set weekly operating hours, special dates, or a single 1-hour slot.</p>
                </div>
                <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close schedule modal">
                    <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                </button>
            </div>
            <div class="pr-schedule-modal-bar">
                <label class="pr-field" style="min-width:200px;flex:1 1 220px;">
                    <span class="pr-sr-only">Select Court to Configure</span>
                    <select class="pr-select" data-schedule-court-switch data-facility-id="<?= $facilityId ?>" aria-label="Select court to configure">
                        <?php foreach ($courts as $cId => $courtItem): ?>
                            <option value="<?= (int) $cId ?>"<?= (int) $cId === $courtId ? ' selected' : '' ?>>
                                <?= ownerEscape($courtItem['court_name']) ?> (<?= ownerEscape($courtItem['court_status']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <div class="pr-tabs" role="tablist" aria-label="Schedule configuration modes">
                    <button type="button" class="pr-tab" role="tab" id="tab-weekly" aria-selected="<?= $startOnOverride ? 'false' : 'true' ?>" aria-controls="panel-weekly" data-tab-target="panel-weekly">
                        <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                        <span>Weekly Hours</span>
                    </button>
                    <button type="button" class="pr-tab" role="tab" id="tab-override" aria-selected="<?= $startOnOverride ? 'true' : 'false' ?>" aria-controls="panel-override" data-tab-target="panel-override">
                        <?= pr_icon('calendar', 'pr-icon pr-icon--sm') ?>
                        <span>Special Date / Closure</span>
                    </button>
                    <button type="button" class="pr-tab" role="tab" id="tab-single" aria-selected="false" aria-controls="panel-single" data-tab-target="panel-single">
                        <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                        <span>Single Slot</span>
                    </button>
                </div>
            </div>
            <div class="pr-dialog-body" style="padding:18px 22px;">
    <?php else: ?>
        <section class="pr-card pr-form-card" data-schedule-studio>
            <div class="pr-card-head" style="gap:14px;">
                <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;flex:1 1 auto;">
                    <label class="pr-field" style="min-width:220px;flex:0 1 280px;">
                        <span class="pr-sr-only">Select Court to Configure</span>
                        <select class="pr-select" data-schedule-court-switch data-facility-id="<?= $facilityId ?>" aria-label="Select court to configure">
                            <?php foreach ($courts as $cId => $courtItem): ?>
                                <option value="<?= (int) $cId ?>"<?= (int) $cId === $courtId ? ' selected' : '' ?>>
                                    <?= ownerEscape($courtItem['court_name']) ?> (<?= ownerEscape($courtItem['court_status']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <div class="pr-tabs" role="tablist" aria-label="Schedule configuration modes">
                        <button type="button" class="pr-tab" role="tab" id="tab-weekly" aria-selected="<?= $startOnOverride ? 'false' : 'true' ?>" aria-controls="panel-weekly" data-tab-target="panel-weekly">
                            <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                            <span>Weekly Hours</span>
                        </button>
                        <button type="button" class="pr-tab" role="tab" id="tab-override" aria-selected="<?= $startOnOverride ? 'true' : 'false' ?>" aria-controls="panel-override" data-tab-target="panel-override">
                            <?= pr_icon('calendar', 'pr-icon pr-icon--sm') ?>
                            <span>Special Date / Closure</span>
                        </button>
                        <button type="button" class="pr-tab" role="tab" id="tab-single" aria-selected="false" aria-controls="panel-single" data-tab-target="panel-single">
                            <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                            <span>Single Slot</span>
                        </button>
                    </div>
                </div>
            </div>
            <div class="pr-card-body">
    <?php endif; ?>
            <!-- Panel 1: Weekly Operating Hours (Primary Setup) -->
            <div id="panel-weekly" class="pr-tab-panel" role="tabpanel" aria-labelledby="tab-weekly"<?= $startOnOverride ? ' hidden' : '' ?>>
                <form method="post" action="actions.php" class="pr-form-stack" style="gap:12px;" data-owner-action data-weekly-form>
                    <?php ownerActionFields('save_weekly_hours', 'court_id', $courtId); ?>
                    <?php ownerFormFeedback(); ?>

                    <div class="pr-quick-fill-bar">
                        <span class="pr-small">Recurring hours for <strong data-schedule-court-name><?= ownerEscape($courtName) ?></strong> · Auto-generates rolling 30-day 1-hour slots.</span>
                        <div class="pr-quick-fill-actions">
                            <button type="button" class="pr-btn pr-btn--secondary pr-btn--sm" data-copy-monday="weekdays">Copy Mon → Mon–Fri</button>
                            <button type="button" class="pr-btn pr-btn--secondary pr-btn--sm" data-copy-monday="all">Copy Mon → All</button>
                            <button type="button" class="pr-btn pr-btn--ghost pr-btn--sm" data-close-weekends>Close Weekends</button>
                        </div>
                    </div>

                    <div class="pr-weekly-grid">
                        <div class="pr-weekly-head" aria-hidden="true">
                            <span>Day</span>
                            <span>Open</span>
                            <span>Opening Time</span>
                            <span>Closing Time</span>
                            <span>Slots</span>
                        </div>
                        <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $index => $day): ?>
                            <?php
                            $weekday = $index + 1;
                            $hours = $calendar['weekly'][$weekday] ?? [];
                            $openMin = $hours['opens_minute'] ?? null;
                            $closeMin = $hours['closes_minute'] ?? null;
                            $isOpen = $openMin !== null && $closeMin !== null;
                            $slotCount = $isOpen ? max(0, intdiv((int) $closeMin - (int) $openMin, 60)) : 0;
                            ?>
                            <div class="pr-weekly-day-row<?= $isOpen ? '' : ' is-closed' ?>" data-day-row="<?= $weekday ?>">
                                <span class="pr-weekly-day"><?= $day ?></span>
                                <label class="pr-switch" title="Toggle <?= $day ?> open or closed">
                                    <input type="checkbox" <?= $isOpen ? 'checked' : '' ?> data-day-toggle="<?= $weekday ?>" aria-label="<?= $day ?> open">
                                </label>
                                <?php ownerHourSelect("weekly[$weekday][open]", $openMin, false, "$day opening time", 'data-day-open="' . $weekday . '"'); ?>
                                <?php ownerHourSelect("weekly[$weekday][close]", $closeMin, true, "$day closing time", 'data-day-close="' . $weekday . '"'); ?>
                                <span class="pr-slot-count" data-day-count="<?= $weekday ?>"><?= $isOpen ? $slotCount . ' slot' . ($slotCount === 1 ? '' : 's') : 'Closed' ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="pr-form-actions" style="padding-top:12px;border-top:1px solid var(--pr-border);">
                        <?php $renderCancel(); ?>
                        <button class="pr-btn pr-btn--primary" type="submit"<?= !$canManage ? ' disabled' : '' ?>>
                            <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                            <span>Save Weekly Hours</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Panel 2: Specific Date Schedule / Full-Day Closure -->
            <div id="panel-override" class="pr-tab-panel" role="tabpanel" aria-labelledby="tab-override"<?= $startOnOverride ? '' : ' hidden' ?>>
                <form method="post" action="actions.php" class="pr-form-stack" data-owner-action data-date-schedule-form>
                    <?php ownerActionFields('save_date_hours', 'court_id', $courtId); ?>
                    <?php ownerFormFeedback(); ?>

                    <p class="pr-small">Set special operating hours or close <strong data-schedule-court-name><?= ownerEscape($courtName) ?></strong> for a specific date (holidays, events, or maintenance). Existing holds and bookings stay protected.</p>

                    <div class="pr-form-grid-2">
                        <label class="pr-field">
                            <span>Date</span>
                            <input class="pr-input" type="date" name="local_date" min="<?= ownerEscape($todayManila) ?>" value="<?= ownerEscape($overrideDate ?? '') ?>" required>
                        </label>
                        <label class="pr-field">
                            <span>Schedule Mode</span>
                            <select class="pr-select" data-date-status-mode aria-label="Schedule mode">
                                <option value="open" selected>Custom Operating Hours</option>
                                <option value="closed">Full-Day Closure</option>
                            </select>
                        </label>
                    </div>

                    <div class="pr-form-grid-2" data-date-hours-wrap>
                        <label class="pr-field">
                            <span>Opening Time</span>
                            <?php ownerHourSelect('opens', 480, false, 'Opening time', 'data-date-opens'); ?>
                        </label>
                        <label class="pr-field">
                            <span>Closing Time</span>
                            <?php ownerHourSelect('closes', 1200, true, 'Closing time', 'data-date-closes'); ?>
                        </label>
                    </div>

                    <div class="pr-info-strip">
                        <span><strong>Slot Duration:</strong> Fixed 1 Hour (60 minutes). Use 12:00 AM (+1) for midnight closing.</span>
                    </div>

                    <div class="pr-form-actions" style="padding-top:14px;border-top:1px solid var(--pr-border);">
                        <?php $renderCancel(); ?>
                        <button class="pr-btn pr-btn--primary" type="submit"<?= !$canManage ? ' disabled' : '' ?>>
                            <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                            <span>Save Special Date</span>
                        </button>
                    </div>
                </form>

                <div class="pr-override-list" data-override-list<?= $calendar['dates'] ? '' : ' hidden' ?>>
                    <span class="pr-dialog-section-title">Upcoming Special Dates for <span data-schedule-court-name><?= ownerEscape($courtName) ?></span></span>
                    <div data-override-items style="display:grid;gap:8px;">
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
                                            <?= ownerShortHour((int) $dateRow['opens_minute']) ?> – <?= ownerShortHour((int) $dateRow['closes_minute']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit"<?= !$canManage ? ' disabled' : '' ?>>Restore Weekly</button>
                            </form>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Panel 3: Single 1-Hour Slot (Legacy Unconfigured Courts) -->
            <div id="panel-single" class="pr-tab-panel" role="tabpanel" aria-labelledby="tab-single" hidden>
                <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                    <?php ownerActionFields('create_schedule', 'court_id', $courtId); ?>
                    <?php ownerFormFeedback(); ?>

                    <p class="pr-small">Add an individual future 1-hour slot for <strong data-schedule-court-name><?= ownerEscape($courtName) ?></strong>. Available only on courts without weekly operating hours configured.</p>

                    <div class="pr-form-grid-2">
                        <label class="pr-field">
                            <span>Start Date &amp; Time</span>
                            <input class="pr-input" type="datetime-local" name="start" required>
                        </label>
                        <label class="pr-field">
                            <span>Slot Duration</span>
                            <input class="pr-input" value="1 Hour (Fixed)" readonly aria-readonly="true">
                        </label>
                    </div>

                    <div class="pr-form-actions" style="padding-top:14px;border-top:1px solid var(--pr-border);">
                        <?php $renderCancel(); ?>
                        <button class="pr-btn pr-btn--primary" type="submit"<?= !$canManage ? ' disabled' : '' ?>>
                            <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                            <span>Create 1-Hour Slot</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php if ($inModal): ?>
        </div>
    <?php else: ?>
        </section>
    <?php endif; ?>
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
