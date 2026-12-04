<?php
if (!isset($view, $adminId, $account)) {
    http_response_code(404);
    exit;
}
?>

<?php if ($view === 'reports'): ?>
    <div class="pr-page-head">
        <div><h1 class="pr-page-title">Reviews &amp; Reports</h1>
            <p class="pr-page-subtitle">Review reports from facility Owners and record moderation decisions.</p></div>
    </div>
    <form class="pr-filter-bar" method="get">
        <input type="hidden" name="view" value="reports">
        <label class="pr-field"><span>Report status</span>
            <select class="pr-select" name="status">
                <?php foreach (['open'=>'Open','hidden'=>'Review hidden','dismissed'=>'Dismissed','all'=>'All reports'] as $key=>$label): ?>
                    <option value="<?= $key ?>" <?= $reportStatus === $key ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="pr-btn pr-btn--primary" type="submit">Filter</button>
    </form>
    <section class="pr-card">
        <?php adminTable($reviewReports, ['Review', 'Report', 'Decision'], $params, static function (array $item): void { ?>
            <td><strong><?= h($item['facility_name']) ?> · <?= h($item['court_name']) ?></strong>
                <p><?= h($item['reviewer']) ?> · <?= (int) $item['rating'] ?>/5 · <?= h($item['booking_reference']) ?></p>
                <p><?= nl2br(h($item['body'])) ?></p>
                <?php if ($item['owner_reply'] !== null): ?><p>Owner reply · <?= nl2br(h($item['owner_reply'])) ?></p><?php endif; ?>
            </td>
            <td><strong><?= h($item['reporter']) ?></strong><p><?= nl2br(h($item['reason'])) ?></p>
                <time><?= h(adminDate($item['created_at'])) ?></time></td>
            <td>
                <?php if ($item['decision'] === null): ?>
                    <form method="post" action="actions.php" class="pr-form-stack" data-admin-action>
                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="resolve_review_report">
                        <input type="hidden" name="id" value="<?= (int) $item['report_id'] ?>">
                        <label class="pr-field"><span>Decision</span><select class="pr-select" name="decision" required>
                            <option value="">Select a decision</option><option value="hidden">Hide review</option>
                            <option value="dismissed">Dismiss report</option>
                        </select></label>
                        <label class="pr-field"><span>Reason</span><textarea class="pr-textarea" name="reason" maxlength="500" required></textarea></label>
                        <button class="pr-btn pr-btn--primary" type="submit">Save decision</button>
                    </form>
                <?php else: ?>
                    <strong><?= $item['decision'] === 'hidden' ? 'Review hidden' : 'Report dismissed' ?></strong>
                    <p><?= nl2br(h($item['moderation_reason'])) ?></p>
                    <time><?= h(adminDate($item['resolved_at'])) ?></time>
                <?php endif; ?>
            </td>
        <?php }, 'No review reports match this filter.'); ?>
    </section>
<?php elseif ($view === 'disputes' && $dispute === null): ?>
    <div class="pr-page-head">
        <div>
            <h1 class="pr-page-title">Disputes</h1>
            <p class="pr-page-subtitle">Review Player disputes with read-only reservation context and record audited decisions.</p>
        </div>
    </div>

    <section class="pr-card">
        <div class="pr-card-head">
            <div style="display:flex;align-items:center;gap:10px;">
                <h2 class="pr-card-title">All Disputes</h2>
                <span class="pr-count-pill"><?= (int) $disputes['total'] ?> Total</span>
            </div>
        </div>
        <?php adminTable($disputes, ['Dispute', 'Player', 'Facility', 'Submitted (Manila)', 'Decision', 'Actions'], $params, static function ($row) { ?>
            <td class="pr-mono"><strong>#<?= (int) $row['dispute_id'] ?></strong></td>
            <td>
                <div class="pr-cell-entity">
                    <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                    <strong><?= h($row['fullname']) ?></strong>
                </div>
            </td>
            <td><?= h($row['facility_name']) ?></td>
            <td class="pr-mono"><?= h(adminDate($row['created_at'])) ?></td>
            <td><?= adminBadge($row['decision'] ? ucwords(str_replace('_', ' ', $row['decision'])) : 'Open') ?></td>
            <td>
                <a class="pr-action-icon pr-action-icon--view" href="?view=disputes&amp;dispute=<?= (int) $row['dispute_id'] ?>" title="View dispute details" aria-label="View dispute #<?= (int) $row['dispute_id'] ?>">
                    <?= pr_icon('eye') ?>
                </a>
            </td>
        <?php }, 'No disputes found.'); ?>
    </section>

<?php elseif ($view === 'disputes'): ?>
    <div class="pr-page-head">
        <div>
            <h1 class="pr-page-title">Dispute #<?= (int) $dispute['dispute_id'] ?></h1>
            <p class="pr-page-subtitle">Read-only reservation context and evidence for governance review.</p>
        </div>
        <a class="pr-btn pr-btn--secondary" href="?view=disputes">
            <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
            <span>Back to Disputes</span>
        </a>
    </div>

    <div class="pr-review-columns">
        <section class="pr-card pr-card-body">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:16px;">
                <h2 class="pr-card-title"><?= pr_icon('file-text') ?><span>Reservation Context (Read-Only)</span></h2>
                <?= adminBadge($dispute['decision'] ? ucwords(str_replace('_', ' ', $dispute['decision'])) : 'Open') ?>
            </div>

            <dl class="pr-dl">
                <dt>Player</dt><dd><strong><?= h($dispute['fullname']) ?></strong></dd>
                <dt>Dispute Reason</dt><dd><?= h($dispute['reason']) ?></dd>
                <dt>Booking Reference</dt><dd class="pr-mono"><strong><?= h($dispute['booking_reference']) ?></strong></dd>
                <dt>Facility &amp; Court</dt><dd><?= h($dispute['facility_name']) ?> · <?= h($dispute['court_name']) ?></dd>
                <dt>Reservation Status</dt><dd><?= adminBadge($dispute['reservation_status']) ?></dd>
                <dt>Slot (Manila)</dt><dd class="pr-mono"><?= h(adminDate($dispute['start_time'])) ?> – <?= h(adminDate($dispute['end_time'], 'g:i A')) ?></dd>
                <dt>Payment Recorded</dt><dd class="pr-mono"><?= h($dispute['payment_status'] ?? 'No payment recorded') ?> <?= $dispute['amount'] !== null ? '· ₱' . number_format((float) $dispute['amount'], 2) : '' ?></dd>
                <dt>Attendance</dt><dd class="pr-mono">Check-in: <?= h(adminDate($dispute['check_in'])) ?> · Checkout: <?= h(adminDate($dispute['check_out'])) ?></dd>
                <dt>Result Recorded By</dt><dd><?= h($dispute['result_actor'] ?? 'Unavailable') ?> · <span class="pr-mono"><?= h(adminDate($dispute['result_time'])) ?></span></dd>
                <dt>Refund Status</dt>
                <dd>
                    <?php if ($dispute['refund_done_at'] !== null): ?>
                        <?= h($dispute['refund_reference'] ? 'Completion recorded: ' . $dispute['refund_reference'] : 'Refund completed') ?>
                    <?php elseif ($dispute['completed_refund_id'] !== null): ?>
                        Refund completed
                    <?php else: ?>
                        <?= $dispute['refund_required'] ? 'Refund required' : 'No refund due' ?>
                    <?php endif; ?>
                </dd>
            </dl>

            <div class="pr-step-actions" style="margin-top:20px;">
                <?php foreach (['receipt' => 'has_receipt', 'evidence' => 'evidence_key'] as $kind => $key): ?>
                    <?php if ($dispute[$key]): ?>
                        <a class="pr-btn pr-btn--secondary pr-btn--sm" href="dispute_file.php?id=<?= (int) $dispute['dispute_id'] ?>&amp;kind=<?= $kind ?>">
                            <?= pr_icon('download', 'pr-icon pr-icon--sm') ?>
                            <span>Download <?= h(ucfirst($kind)) ?></span>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="pr-card pr-card-body">
            <h2 class="pr-card-title" style="margin-bottom:14px;"><?= pr_icon('shield-check') ?><span>Admin Decision</span></h2>
            <?php if ($dispute['decision'] === null): ?>
                <?php adminForm('decide_dispute', (int) $dispute['dispute_id'], 'admin-stack-form', 'Record this dispute decision? Both the Player and Owner will be notified.'); ?>
                    <label class="pr-field">
                        <span>Decision</span>
                        <select class="pr-select" name="decision" required>
                            <option value="uphold">Uphold Owner result</option>
                            <?php if ($dispute['reservation_status'] === 'No-Show'): ?>
                                <option value="overturn_no_show">Overturn no-show (cancel &amp; flag refund if paid)</option>
                            <?php endif; ?>
                            <option value="require_refund">Require refund</option>
                        </select>
                    </label>
                    <?php adminReason('Explain the governance decision'); ?>
                    <button class="pr-btn pr-btn--primary" type="submit">Record Decision</button>
                </form>
            <?php else: ?>
                <div class="pr-notice pr-notice--info" style="margin-bottom:0;">
                    <?= pr_icon('check-circle') ?>
                    <div>
                        <strong><?= h(ucwords(str_replace('_', ' ', $dispute['decision']))) ?></strong>
                        <p style="margin-top:4px;color:inherit;"><?= h($dispute['decision_reason']) ?></p>
                        <p class="pr-small pr-mono" style="margin-top:6px;">Decided <?= h(adminDate($dispute['decided_at'])) ?></p>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </div>

<?php elseif ($view === 'payments'): ?>
    <div class="pr-page-head">
        <div>
            <h1 class="pr-page-title">Payments &amp; Refunds Overview</h1>
            <p class="pr-page-subtitle">Read-only monitoring of recorded manual payments and facility refund compliance.</p>
        </div>
        <span class="pr-tag"><?= pr_icon('lock', 'pr-icon pr-icon--sm') ?>Read-Only Governance View</span>
    </div>

    <form class="pr-filter-bar" method="get">
        <input type="hidden" name="view" value="payments">
        <label class="pr-field pr-field--grow">
            <span>Filter by Facility</span>
            <select class="pr-select" name="facility">
                <option value="">All Facilities</option>
                <?php foreach ($facilityOptions as $option): ?>
                    <option value="<?= (int) $option['facility_id'] ?>" <?= $filterFacility === (int) $option['facility_id'] ? 'selected' : '' ?>><?= h($option['facility_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="pr-btn pr-btn--primary" type="submit">
            <?= pr_icon('filter', 'pr-icon pr-icon--sm') ?>
            <span>Filter</span>
        </button>
        <?php if ($filterFacility !== null): ?>
            <a class="pr-btn pr-btn--secondary" href="?view=payments">Reset</a>
        <?php endif; ?>
    </form>

    <section class="pr-metrics pr-payment-metrics" aria-label="Payment recording summary">
        <article class="pr-metric-card">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Verified Payments</span>
                <span class="pr-metric-icon"><?= pr_icon('check-circle') ?></span>
            </div>
            <div>
                <p class="pr-metric-value"><?= number_format((int) $paymentSummary['verified']) ?></p>
                <p class="pr-metric-sub">Manually verified by Owners</p>
            </div>
        </article>

        <article class="pr-metric-card">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Recorded Amount</span>
                <span class="pr-metric-icon"><?= pr_icon('credit-card') ?></span>
            </div>
            <div>
                <p class="pr-metric-value">₱<?= number_format((float) $paymentSummary['amount'], 2) ?></p>
                <p class="pr-metric-sub">Recorded only (no gateway payout)</p>
            </div>
        </article>

        <article class="pr-metric-card pr-metric-card--highlight">
            <div class="pr-metric-top">
                <span class="pr-metric-label">Awaiting Verification</span>
                <span class="pr-metric-icon"><?= pr_icon('clock') ?></span>
            </div>
            <div>
                <p class="pr-metric-value"><?= number_format((int) $paymentSummary['pending']) ?></p>
                <p class="pr-metric-sub">Pending Owner receipt check</p>
            </div>
        </article>
    </section>

    <?php if ($paymentSummary['overdue']): ?>
        <div class="pr-notice pr-notice--error" role="alert">
            <?= pr_icon('alert-circle') ?>
            <div>
                <strong>Facilities with Overdue Refunds</strong>
                <div style="margin-top:4px;">
                    <?php foreach ($paymentSummary['overdue'] as $row): ?>
                        <span class="pr-badge pr-badge--danger" style="margin-right:6px;margin-top:4px;"><?= h($row['facility_name']) ?> · <?= (int) $row['total'] ?> overdue</span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <section class="pr-card">
        <div class="pr-card-head">
            <div style="display:flex;align-items:center;gap:10px;">
                <h2 class="pr-card-title">Refunds Due</h2>
                <?php if ($refundOverview !== null): ?><span class="pr-count-pill"><?= (int) $refundOverview['total'] ?> Total</span><?php endif; ?>
            </div>
        </div>
        <?php if ($refundOverview === null): ?>
            <p class="pr-card-body" role="status">Refund tracking requires a database upgrade.</p>
        <?php else: adminTable($refundOverview, ['Facility', 'Recorded Payment', 'Age (Days)', 'Status'], $params, static function ($row) { ?>
            <td><strong><?= h($row['facility_name']) ?></strong></td>
            <td class="pr-mono"><?= $row['amount'] !== null ? '₱' . number_format((float) $row['amount'], 2) : '—' ?></td>
            <td class="pr-mono"><?= (int) $row['age_days'] ?> days</td>
            <td><?= adminBadge($row['overdue'] ? 'Overdue' : 'Due') ?></td>
        <?php }, 'No refunds due across facilities.'); endif; ?>
    </section>

<?php elseif ($view === 'audit_log'): ?>
    <div class="pr-page-head">
        <div>
            <h1 class="pr-page-title">Audit Log</h1>
            <p class="pr-page-subtitle">Immutable trail of Admin governance writes and Owner overrides.</p>
        </div>
    </div>

    <form class="pr-filter-bar" method="get">
        <input type="hidden" name="view" value="audit_log">
        <label class="pr-field">
            <span>Actor Name or ID</span>
            <input class="pr-input" name="actor" placeholder="Actor name or ID" value="<?= h(adminFilter('actor')) ?>">
        </label>
        <label class="pr-field">
            <span>Action Name</span>
            <input class="pr-input" name="operation" placeholder="e.g. approve_application" value="<?= h(adminFilter('operation')) ?>">
        </label>
        <?php adminDateFields(); ?>
        <button class="pr-btn pr-btn--primary" type="submit">
            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
            <span>Filter</span>
        </button>
    </form>

    <section class="pr-card">
        <div class="pr-card-head">
            <div style="display:flex;align-items:center;gap:10px;">
                <h2 class="pr-card-title">Audit Records</h2>
                <span class="pr-count-pill"><?= (int) $audit['total'] ?> Total</span>
            </div>
            <?php if (adminFilter('actor') !== '' || adminFilter('operation') !== '' || adminFilter('from') !== '' || adminFilter('to') !== ''): ?>
                <a class="pr-btn pr-btn--ghost pr-btn--sm" href="?view=audit_log">
                    <?= pr_icon('rotate-ccw', 'pr-icon pr-icon--sm') ?>
                    <span>Reset Filters</span>
                </a>
            <?php endif; ?>
        </div>
        <?php adminTable($audit, ['Actor', 'Action', 'Target', 'Details', 'Time (Manila)'], $params, static function ($row) { ?>
            <td><strong><?= h($row['fullname'] ?? ($row['actor_id'] ?? 'System')) ?></strong></td>
            <td><span class="pr-tag pr-mono"><?= h($row['action_name']) ?></span></td>
            <td class="pr-mono"><?= h($row['target_type']) ?> #<?= h($row['target_id']) ?></td>
            <td class="pr-small" style="max-width:320px;word-break:break-word;"><?= h($row['details']) ?></td>
            <td class="pr-mono"><?= h(adminDate($row['created_at'])) ?></td>
        <?php }, 'No matching audit records.'); ?>
    </section>

<?php else: ?>
    <div class="pr-page-head">
        <div>
            <h1 class="pr-page-title">Settings</h1>
            <p class="pr-page-subtitle">Manage your administrator account information and security.</p>
        </div>
    </div>

    <div class="pr-two-col">
        <section class="pr-card pr-card-body">
            <div class="pr-profile-banner">
                <span class="pr-profile-circle"><?= pr_icon('user', 'pr-icon pr-icon--lg') ?></span>
                <div>
                    <h2 style="font-size:17px;">Profile Information</h2>
                    <span class="pr-small">Update your administrator account details.</span>
                </div>
            </div>

            <?php adminForm('edit_profile', $adminId, 'pr-form-stack'); ?>
                <div class="pr-form-grid-2">
                    <label class="pr-field">
                        <span>Full Name</span>
                        <input class="pr-input" name="fullname" value="<?= h($account['fullname'] ?? '') ?>" required maxlength="200">
                    </label>
                    <label class="pr-field">
                        <span>Username</span>
                        <input class="pr-input" name="username" value="<?= h($account['username'] ?? '') ?>" required maxlength="50" pattern="[A-Za-z0-9_]{3,50}">
                    </label>
                </div>
                <label class="pr-field">
                    <span>Email Address</span>
                    <input class="pr-input" type="email" name="email" value="<?= h($account['email'] ?? '') ?>" required maxlength="200">
                </label>
                <div class="pr-form-actions">
                    <button class="pr-btn pr-btn--primary" type="submit">Save Changes</button>
                </div>
            </form>
        </section>

        <section class="pr-card pr-card-body">
            <h2 style="font-size:17px;margin-bottom:4px;">Change Password</h2>
            <p class="pr-small" style="margin-bottom:20px;">Update your account password. Use at least 8 characters.</p>

            <?php adminForm('change_password', $adminId, 'pr-form-stack'); ?>
                <?php foreach ([
                    'current_password' => ['Current Password', 'current-password'],
                    'new_password' => ['New Password', 'new-password'],
                    'confirm_password' => ['Confirm New Password', 'new-password'],
                ] as $key => [$label, $ac]): ?>
                    <label class="pr-field">
                        <span><?= h($label) ?></span>
                        <span class="pr-password-wrap">
                            <input class="pr-input" id="admin_<?= h($key) ?>" type="password" name="<?= h($key) ?>" autocomplete="<?= h($ac) ?>" placeholder="••••••••" required>
                            <button type="button" class="pr-eye-btn" data-toggle-password="admin_<?= h($key) ?>" aria-label="Show password" aria-pressed="false">
                                <?= pr_icon('eye', 'pr-icon pr-eye-on') ?>
                                <?= pr_icon('eye-off', 'pr-icon pr-eye-off') ?>
                            </button>
                        </span>
                    </label>
                <?php endforeach; ?>
                <div class="pr-form-actions">
                    <button class="pr-btn pr-btn--primary" type="submit">Update Password</button>
                </div>
            </form>
        </section>
    </div>
<?php endif; ?>
