<?php
if (!isset($report, $reportTotals, $params)) {
    http_response_code(404);
    exit;
}

$isRefundReport = $view === 'refunds_due';
$hasActiveFilters = $search !== ''
    || ($params['from'] ?? null) !== null
    || ($params['to'] ?? null) !== null
    || ($isRefundReport ? $reportStatus !== 'Due' : $reportStatus !== '');
$resetHref = '?view=' . $view . '&facility=' . $facilityId;
?>

<?php if ($isRefundReport): ?>
    <section class="pr-metrics" aria-label="Refund summary metrics">
        <article class="pr-metric-card">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Total Refunds Due</span>
                <span class="pr-metric-icon"><?= pr_icon('clock') ?></span>
            </div>
            <div>
                <p class="pr-metric-value"><?= number_format((int) $reportTotals['due']) ?></p>
                <p class="pr-metric-sub">Awaiting manual refund recording</p>
            </div>
        </article>

        <article class="pr-metric-card">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Outstanding Refund Amount</span>
                <span class="pr-metric-icon"><?= pr_icon('credit-card') ?></span>
            </div>
            <div>
                <p class="pr-metric-value pr-metric-value--money"><?= ownerEscape(ownerAmount((string) $reportTotals['outstanding'])) ?></p>
                <p class="pr-metric-sub">Verified payments due back</p>
            </div>
        </article>

        <article class="pr-metric-card">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Overdue Refunds</span>
                <span class="pr-metric-icon"><?= pr_icon('alert-circle') ?></span>
            </div>
            <div>
                <p class="pr-metric-value<?= (int) $reportTotals['overdue'] > 0 ? ' pr-metric-value--danger' : '' ?>"><?= number_format((int) $reportTotals['overdue']) ?></p>
                <p class="pr-metric-sub">Past refund threshold window</p>
            </div>
        </article>

        <article class="pr-metric-card pr-metric-card--highlight">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Completed Refunds</span>
                <span class="pr-metric-icon"><?= pr_icon('check-circle') ?></span>
            </div>
            <div>
                <p class="pr-metric-value"><?= number_format((int) $reportTotals['completed']) ?></p>
                <p class="pr-metric-sub">Manually recorded completions</p>
            </div>
        </article>
    </section>
<?php else: ?>
    <section class="pr-metrics" aria-label="Recorded payment summary metrics">
        <article class="pr-metric-card">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Total Verified Payments</span>
                <span class="pr-metric-icon"><?= pr_icon('check-circle') ?></span>
            </div>
            <div>
                <p class="pr-metric-value"><?= number_format((int) $reportTotals['verified']) ?></p>
                <p class="pr-metric-sub">Manually verified receipts</p>
            </div>
        </article>

        <article class="pr-metric-card">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Payments This Month</span>
                <span class="pr-metric-icon"><?= pr_icon('calendar') ?></span>
            </div>
            <div>
                <p class="pr-metric-value pr-metric-value--money"><?= ownerEscape(ownerAmount((string) $reportTotals['month'])) ?></p>
                <p class="pr-metric-sub">Gross verified (Manila month)</p>
            </div>
        </article>

        <article class="pr-metric-card">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Completed Refunds</span>
                <span class="pr-metric-icon"><?= pr_icon('rotate-ccw') ?></span>
            </div>
            <div>
                <p class="pr-metric-value"><?= number_format((int) $reportTotals['completed']) ?></p>
                <p class="pr-metric-sub">Manually recorded refunds</p>
            </div>
        </article>

        <article class="pr-metric-card pr-metric-card--highlight">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Net Recorded Payments</span>
                <span class="pr-metric-icon"><?= pr_icon('chart') ?></span>
            </div>
            <div>
                <p class="pr-metric-value pr-metric-value--money"><?= ownerEscape(ownerAmount((string) $reportTotals['net'])) ?></p>
                <p class="pr-metric-sub">Verified payments minus refunds</p>
            </div>
        </article>
    </section>

    <div class="pr-notice pr-notice--info">
        <?= pr_icon('info') ?>
        <span>Figures represent manually verified reservation payments and recorded refunds for this facility only. Pending receipts, rejected submissions, and unpaid balances are excluded. PickleReserve does not hold wallet balances or process automated payouts.</span>
    </div>
<?php endif; ?>

<form method="get" class="pr-filter-bar">
    <input type="hidden" name="view" value="<?= ownerEscape($view) ?>">
    <input type="hidden" name="facility" value="<?= $facilityId ?>">
    <label class="pr-field pr-field--grow">
        <span><?= $isRefundReport ? 'Search by Player or Reference' : 'Search by Player, Court, or Reference' ?></span>
        <span class="pr-input-icon-wrap">
            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
            <input class="pr-input" name="search" maxlength="100" placeholder="Player name, court, or booking ref…" value="<?= ownerEscape($search) ?>">
        </span>
    </label>
    <label class="pr-field">
        <span><?= $isRefundReport ? 'Refund Status' : 'Payment Status' ?></span>
        <select name="status" class="pr-select">
            <option value=""<?= $reportStatus === '' ? ' selected' : '' ?>>All Statuses</option>
            <?php foreach ($reportStatuses as $statusOption): ?>
                <option value="<?= ownerEscape($statusOption) ?>"<?= $statusOption === $reportStatus ? ' selected' : '' ?>><?= ownerEscape($statusOption) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="pr-field">
        <span>From Date</span>
        <input class="pr-input" name="from" type="date" value="<?= ownerEscape($params['from'] ?? '') ?>">
    </label>
    <label class="pr-field">
        <span>To Date</span>
        <input class="pr-input" name="to" type="date" value="<?= ownerEscape($params['to'] ?? '') ?>">
    </label>
    <button class="pr-btn pr-btn--primary" type="submit">
        <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
        <span>Search</span>
    </button>
</form>

<section class="pr-card">
    <div class="pr-card-head">
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <h2 class="pr-card-title"><?= $isRefundReport ? 'Refund Records' : 'Recorded Payments' ?></h2>
            <span class="pr-count-pill"><?= number_format((int) $report['total']) ?> Total</span>
        </div>
        <?php if ($hasActiveFilters): ?>
            <a class="pr-btn pr-btn--ghost pr-btn--sm" href="<?= ownerEscape($resetHref) ?>">
                <?= pr_icon('rotate-ccw', 'pr-icon pr-icon--sm') ?>
                <span>Reset Filters</span>
            </a>
        <?php endif; ?>
    </div>

    <?php if (!$report['rows']): ?>
        <?php if ($isRefundReport): ?>
            <?php if ($search !== '' || ($params['from'] ?? null) !== null || ($params['to'] ?? null) !== null): ?>
                <?php ownerEmptyState(
                    'search',
                    'No Matching Refund Records',
                    'No refund records match your current search or date filters.',
                    [['label' => 'Reset Filters', 'href' => $resetHref, 'variant' => 'secondary', 'icon' => 'rotate-ccw']]
                ); ?>
            <?php elseif ($reportStatus === 'Due'): ?>
                <?php ownerEmptyState(
                    'check-circle',
                    'No Outstanding Refunds',
                    'No outstanding refunds. All eligible refund records are up to date.',
                    [['label' => 'View All Refund History', 'href' => $resetHref . '&status=', 'variant' => 'secondary', 'icon' => 'clock']]
                ); ?>
            <?php else: ?>
                <?php ownerEmptyState(
                    'credit-card',
                    'No Refund Records',
                    'No refund records have been created for this facility yet.'
                ); ?>
            <?php endif; ?>
        <?php else: ?>
            <?php if ($hasActiveFilters): ?>
                <?php ownerEmptyState(
                    'search',
                    'No Matching Payments',
                    'No payment records match your current search, status, or date filters.',
                    [['label' => 'Reset Filters', 'href' => $resetHref, 'variant' => 'secondary', 'icon' => 'rotate-ccw']]
                ); ?>
            <?php else: ?>
                <?php ownerEmptyState(
                    'chart',
                    'No Recorded Payments Yet',
                    'No recorded payments yet. Verified reservation payments will appear here.',
                    [['label' => 'View Reservations', 'href' => '?view=reservations&facility=' . $facilityId, 'variant' => 'secondary', 'icon' => 'calendar']]
                ); ?>
            <?php endif; ?>
        <?php endif; ?>
    <?php else: ?>
        <?php $dialogs = []; ?>
        <div class="pr-table-wrap">
            <table class="pr-table pr-table--compact">
                <thead>
                    <tr>
                        <?php if ($isRefundReport): ?>
                            <th scope="col">Reference</th>
                            <th scope="col">Player</th>
                            <th scope="col">Court</th>
                            <th scope="col">Refund Amount</th>
                            <th scope="col">Date Created</th>
                            <th scope="col">Status</th>
                            <th scope="col" style="text-align:right;">Actions</th>
                        <?php else: ?>
                            <th scope="col">Payment Ref</th>
                            <th scope="col">Player</th>
                            <th scope="col">Court</th>
                            <th scope="col">Amount</th>
                            <th scope="col">Verified</th>
                            <th scope="col">Status</th>
                            <th scope="col" style="text-align:right;">Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report['rows'] as $record): ?>
                        <?php
                        $dialogId = ($isRefundReport ? 'refund-dialog-' : 'payment-dialog-') . (int) $record['reservation_id'] . '-' . (int) ($record['payment_id'] ?? 0);
                        $dialogs[] = [$dialogId, $record];
                        ?>
                        <?php if ($isRefundReport): ?>
                            <?php
                            $refundLabel = $record['is_completed']
                                ? 'Completed'
                                : ($record['refund_required'] ? ($record['overdue'] ? 'Overdue' : 'Due') : 'Historical record');
                            $refundBadge = match ($refundLabel) {
                                'Completed' => 'pr-badge--success',
                                'Overdue' => 'pr-badge--danger',
                                'Due' => 'pr-badge--warn',
                                default => 'pr-badge--neutral',
                            };
                            $canRecord = !empty($record['refund_required']) && empty($record['is_completed']);
                            ?>
                            <tr>
                                <td>
                                    <strong class="pr-mono"><?= ownerEscape($record['booking_reference']) ?></strong>
                                    <span class="pr-cell-sub pr-mono">
                                        <?= ownerEscape($record['refund_reference'] ?: ($record['refund_id'] ? 'Refund #' . $record['refund_id'] : 'Reservation #' . $record['reservation_id'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="pr-cell-entity">
                                        <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                                        <strong><?= ownerEscape($record['fullname']) ?></strong>
                                    </div>
                                </td>
                                <td><?= ownerEscape($record['court_name']) ?></td>
                                <td class="pr-mono">
                                    <?php if ($record['refund_amount'] !== null): ?>
                                        <strong><?= ownerEscape(ownerAmount($record['refund_amount'])) ?></strong>
                                    <?php else: ?>
                                        <span class="amount-unknown">Unavailable</span>
                                    <?php endif; ?>
                                </td>
                                <td class="pr-mono">
                                    <strong><?= ownerEscape(ownerManilaDateLabel($record['opened'])) ?></strong>
                                    <?php if ($record['completed']): ?>
                                        <span class="pr-cell-sub">Done <?= ownerEscape(ownerManilaDateLabel($record['completed'])) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="pr-badge <?= $refundBadge ?> pr-badge--dot"><?= ownerEscape($refundLabel) ?></span>
                                </td>
                                <td style="text-align:right;">
                                    <div class="pr-action-group">
                                        <button type="button" class="pr-action-icon pr-action-icon--view" data-dialog-open="<?= ownerEscape($dialogId) ?>" title="View Refund Details" aria-label="View refund details for <?= ownerEscape($record['booking_reference']) ?>">
                                            <?= pr_icon('eye') ?>
                                        </button>
                                        <?php if ($canRecord): ?>
                                            <button type="button" class="pr-btn pr-btn--primary pr-btn--sm" data-dialog-open="<?= ownerEscape($dialogId) ?>">
                                                <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                                <span>Record Refund</span>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php
                            $isVerifiedPayment = $record['payment_status'] === 'Paid'
                                || (in_array($record['payment_status'], ['Refunded', 'Refund Pending'], true) && $record['verified_at'] !== null);
                            $payBadge = match ($record['payment_status']) {
                                'Paid' => 'pr-badge--success',
                                'Pending Verification', 'Refund Pending' => 'pr-badge--warn',
                                'Rejected' => 'pr-badge--rejected',
                                'Refunded' => 'pr-badge--info',
                                default => 'pr-badge--neutral',
                            };
                            ?>
                            <tr>
                                <td>
                                    <strong class="pr-mono">Payment #<?= (int) $record['payment_id'] ?></strong>
                                    <span class="pr-cell-sub pr-mono"><?= ownerEscape($record['booking_reference']) ?></span>
                                </td>
                                <td>
                                    <div class="pr-cell-entity">
                                        <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                                        <strong><?= ownerEscape($record['fullname']) ?></strong>
                                    </div>
                                </td>
                                <td><?= ownerEscape($record['court_name']) ?></td>
                                <td class="pr-mono">
                                    <strong><?= ownerEscape(ownerAmount($record['amount'])) ?></strong>
                                    <span class="pr-cell-sub"><?= $isVerifiedPayment ? 'Verified payment' : 'Not counted in net total' ?></span>
                                </td>
                                <td class="pr-mono">
                                    <?php if ($record['verified_at']): ?>
                                        <strong><?= ownerEscape(ownerManilaDateLabel($record['verified_at'])) ?></strong>
                                        <span class="pr-cell-sub"><?= ownerEscape((new DateTimeImmutable($record['verified_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Manila'))->format('g:i A')) ?></span>
                                    <?php else: ?>
                                        <span class="pr-muted">Not verified</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="pr-badge <?= $payBadge ?> pr-badge--dot"><?= ownerEscape($record['payment_status']) ?></span>
                                </td>
                                <td style="text-align:right;">
                                    <div class="pr-action-group">
                                        <button type="button" class="pr-action-icon pr-action-icon--view" data-dialog-open="<?= ownerEscape($dialogId) ?>" title="View Payment Details" aria-label="View payment #<?= (int) $record['payment_id'] ?> details">
                                            <?= pr_icon('eye') ?>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php ownerPagination($report, $params, 'page', $isRefundReport ? 'Refund pages' : 'Recorded payment pages', $isRefundReport ? 'refund records' : 'payments'); ?>

        <?php foreach ($dialogs as [$dialogId, $record]): ?>
            <dialog id="<?= ownerEscape($dialogId) ?>" class="pr-dialog" aria-labelledby="<?= ownerEscape($dialogId) ?>-title">
                <div class="pr-dialog-head">
                    <div>
                        <h3 id="<?= ownerEscape($dialogId) ?>-title"><?= $isRefundReport ? 'Refund Details' : 'Recorded Payment Details' ?></h3>
                        <p class="pr-small pr-mono" style="margin-top:2px;"><?= ownerEscape($record['booking_reference']) ?></p>
                    </div>
                    <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog">
                        <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                    </button>
                </div>
                <div class="pr-dialog-body">
                    <?php if ($isRefundReport): ?>
                        <?php
                        $refundLabel = $record['is_completed']
                            ? 'Completed'
                            : ($record['refund_required'] ? ($record['overdue'] ? 'Overdue' : 'Due') : 'Historical record');
                        $refundBadge = match ($refundLabel) {
                            'Completed' => 'pr-badge--success',
                            'Overdue' => 'pr-badge--danger',
                            'Due' => 'pr-badge--warn',
                            default => 'pr-badge--neutral',
                        };
                        ?>
                        <dl class="pr-dl">
                            <dt>Reservation Ref</dt><dd class="pr-mono"><strong><?= ownerEscape($record['booking_reference']) ?></strong></dd>
                            <dt>Player</dt><dd><?= ownerEscape($record['fullname']) ?></dd>
                            <dt>Court</dt><dd><?= ownerEscape($record['court_name']) ?></dd>
                            <dt>Refund Amount</dt><dd class="pr-mono"><strong><?= ownerEscape(ownerAmount($record['refund_amount'])) ?></strong></dd>
                            <dt>Refund Status</dt><dd><span class="pr-badge <?= $refundBadge ?> pr-badge--dot"><?= ownerEscape($refundLabel) ?></span></dd>
                            <dt>Date Created</dt><dd class="pr-mono"><?= ownerEscape(ownerManilaTime($record['opened'])) ?></dd>
                            <dt>Refund Reason</dt><dd><?= ownerEscape($record['reason'] ?: 'No reason recorded.') ?></dd>
                            <?php if ($record['completed']): ?>
                                <dt>Completed At</dt><dd class="pr-mono"><?= ownerEscape(ownerManilaTime($record['completed'])) ?></dd>
                            <?php endif; ?>
                            <?php if ($record['refund_reference']): ?>
                                <dt>Completion Ref / Note</dt><dd class="pr-mono"><?= ownerEscape($record['refund_reference']) ?></dd>
                            <?php endif; ?>
                        </dl>

                        <?php if ($record['refund_required'] && !$record['is_completed']): ?>
                            <div class="pr-dialog-section">
                                <span class="pr-dialog-section-title">Record Completed Refund</span>
                                <div class="pr-notice pr-notice--info" style="margin-bottom:0;">
                                    <?= pr_icon('info') ?>
                                    <span>Record this only after sending the refund externally (e.g., GCash or bank transfer). PickleReserve does not transfer funds automatically.</span>
                                </div>
                                <form method="post" action="actions.php" class="pr-form-stack" data-owner-action data-confirm="Confirm that this manual refund has been completed and notify the Player?">
                                    <?php ownerActionFields('record_refund', 'reservation_id', (int) $record['reservation_id']); ?>
                                    <?php ownerFormFeedback(); ?>
                                    <label class="pr-field">
                                        <span>Refund Reference or Completion Note</span>
                                        <input name="refund_reference" class="pr-input" maxlength="500" placeholder="e.g. GCash Ref #1234567890 — refunded full deposit" required>
                                    </label>
                                    <div class="pr-form-actions">
                                        <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>
                                        <button class="pr-btn pr-btn--primary" type="submit">
                                            <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                            <span>Record Completed Refund</span>
                                        </button>
                                    </div>
                                </form>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <dl class="pr-dl">
                            <dt>Payment Reference</dt><dd class="pr-mono"><strong>Payment #<?= (int) $record['payment_id'] ?></strong></dd>
                            <dt>Booking Reference</dt><dd class="pr-mono"><?= ownerEscape($record['booking_reference']) ?></dd>
                            <dt>Player</dt><dd><?= ownerEscape($record['fullname']) ?></dd>
                            <dt>Court</dt><dd><?= ownerEscape($record['court_name']) ?></dd>
                            <dt>Recorded Amount</dt><dd class="pr-mono"><strong><?= ownerEscape(ownerAmount($record['amount'])) ?></strong></dd>
                            <dt>Payment Status</dt><dd><span class="pr-badge <?= ownerBadgeClass((string) $record['payment_status']) ?> pr-badge--dot"><?= ownerEscape($record['payment_status']) ?></span></dd>
                            <dt>Verification Date</dt><dd class="pr-mono"><?= $record['verified_at'] ? ownerEscape(ownerManilaTime($record['verified_at'])) : 'Not verified' ?></dd>
                            <dt>Related Refund</dt><dd class="pr-mono"><?= $record['refund_amount'] !== null ? ownerEscape(ownerAmount($record['refund_amount'])) : 'None' ?></dd>
                        </dl>
                        <?php if ($record['receipt_path']): ?>
                            <div class="pr-dialog-section">
                                <a class="pr-btn pr-btn--secondary pr-btn--sm" style="justify-self:start;" href="payment_receipt.php?id=<?= (int) $record['payment_id'] ?>">
                                    <?= pr_icon('file-text', 'pr-icon pr-icon--sm') ?>
                                    <span>View Uploaded Receipt</span>
                                </a>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <?php if (!$isRefundReport || !($record['refund_required'] && !$record['is_completed'])): ?>
                    <div class="pr-dialog-foot">
                        <button type="button" class="pr-btn pr-btn--secondary pr-btn--sm" data-dialog-close>Close</button>
                    </div>
                <?php endif; ?>
            </dialog>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
