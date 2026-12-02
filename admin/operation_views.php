<?php
if (!isset($view, $adminId, $account)) {
    http_response_code(404);
    exit;
}
?>
<?php if ($view === 'disputes' && $dispute === null): ?>
    <section class="pr-card">
        <?php adminTable($disputes, ['Dispute', 'Player', 'Facility', 'Submitted', 'Decision'], $params, static function ($row) { ?>
            <td><a href="?view=disputes&amp;dispute=<?= (int) $row['dispute_id'] ?>">#<?= (int) $row['dispute_id'] ?></a></td>
            <td><?= h($row['fullname']) ?></td><td><?= h($row['facility_name']) ?></td>
            <td><?= h(adminDate($row['created_at'])) ?></td><td><?= h($row['decision'] ?? 'Open') ?></td>
        <?php }, 'No disputes found.'); ?>
    </section>
<?php elseif ($view === 'disputes'): ?>
    <section class="pr-card pr-card-body">
        <a href="?view=disputes">Back to disputes</a>
        <h2>Dispute #<?= (int) $dispute['dispute_id'] ?></h2>
        <dl>
            <dt>Player and reason</dt><dd><?= h($dispute['fullname']) ?> · <?= h($dispute['reason']) ?></dd>
            <dt>Reservation</dt><dd><?= h($dispute['booking_reference']) ?> · <?= h($dispute['facility_name']) ?> · <?= h($dispute['court_name']) ?>
                · <?= h($dispute['reservation_status']) ?></dd>
            <dt>Slot (Manila)</dt><dd><?= h(adminDate($dispute['start_time'])) ?> to <?= h(adminDate($dispute['end_time'])) ?></dd>
            <dt>Payment</dt><dd><?= h($dispute['payment_status'] ?? 'No payment recorded') ?> <?= h($dispute['amount'] ?? '') ?></dd>
            <dt>Attendance</dt><dd>Check-in <?= h(adminDate($dispute['check_in'])) ?> · Checkout <?= h(adminDate($dispute['check_out'])) ?></dd>
            <dt>Result recorded by</dt><dd><?= h($dispute['result_actor'] ?? 'Unavailable') ?> · <?= h(adminDate($dispute['result_time'])) ?></dd>
            <dt>Refund</dt><dd><?= h($dispute['refund_done_at'] !== null ? 'Completion recorded: ' . $dispute['refund_reference']
                : ($dispute['refund_required'] ? 'Refund required' : 'No refund due')) ?></dd>
        </dl>
        <?php foreach (['receipt' => 'has_receipt', 'evidence' => 'evidence_key'] as $kind => $key): ?>
            <?php if ($dispute[$key]): ?><p><a href="dispute_file.php?id=<?= (int) $dispute['dispute_id'] ?>&amp;kind=<?= $kind ?>">Download <?= h($kind) ?></a></p><?php endif; ?>
        <?php endforeach; ?>
        <?php if ($dispute['decision'] === null): ?>
            <?php adminForm('decide_dispute', (int) $dispute['dispute_id'], 'admin-stack-form'); ?>
                <label class="pr-field"><span>Decision</span><select class="pr-select" name="decision" required>
                    <option value="uphold">Uphold result</option>
                    <?php if ($dispute['reservation_status'] === 'No-Show'): ?><option value="overturn_no_show">Overturn no-show</option><?php endif; ?>
                    <option value="require_refund">Require refund</option>
                </select></label>
                <?php adminReason(); ?><button class="pr-btn pr-btn--primary" type="submit">Record decision</button>
            </form>
        <?php else: ?>
            <p><?= h(str_replace('_', ' ', $dispute['decision'])) ?> · <?= h($dispute['decision_reason']) ?> · <?= h(adminDate($dispute['decided_at'])) ?></p>
        <?php endif; ?>
    </section>
<?php elseif ($view === 'payments'): ?>
    <section class="pr-card pr-card-body">
        <form class="search-bar" method="get">
            <input type="hidden" name="view" value="payments">
            <label class="pr-field"><span>Facility</span><select class="pr-select" name="facility"><option value="">All facilities</option>
                <?php foreach ($facilityOptions as $option): ?>
                    <option value="<?= (int) $option['facility_id'] ?>" <?= $filterFacility === (int) $option['facility_id'] ? 'selected' : '' ?>><?= h($option['facility_name']) ?></option>
                <?php endforeach; ?>
            </select></label><button class="pr-btn pr-btn--secondary">Filter</button>
        </form>
        <h2>Recorded payments</h2>
        <p><?= (int) $paymentSummary['verified'] ?> verified · ₱<?= number_format((float) $paymentSummary['amount'], 2) ?> recorded
            · <?= (int) $paymentSummary['pending'] ?> awaiting Owner verification</p>
        <h2>Facilities with overdue refunds</h2>
        <?php if (!$paymentSummary['overdue']): ?><p>No overdue refunds.</p><?php endif; ?>
        <ul><?php foreach ($paymentSummary['overdue'] as $row): ?><li><?= h($row['facility_name']) ?> · <?= (int) $row['total'] ?> overdue</li><?php endforeach; ?></ul>
        <h2>Refunds due</h2>
        <?php adminTable($refundOverview, ['Facility', 'Recorded payment', 'Age (days)', 'Status'], $params, static function ($row) { ?>
            <td><?= h($row['facility_name']) ?></td><td><?= h($row['amount'] ?? '—') ?></td><td><?= (int) $row['age_days'] ?></td>
            <td><?= $row['overdue'] ? 'Overdue' : 'Due' ?></td>
        <?php }, 'No refunds due.'); ?>
    </section>
<?php elseif ($view === 'audit_log'): ?>
    <section class="pr-card pr-card-body">
        <form class="search-bar" method="get">
            <input type="hidden" name="view" value="audit_log">
            <label class="pr-field"><span>Actor name or ID</span><input class="pr-input" name="actor" value="<?= h(adminFilter('actor')) ?>"></label>
            <label class="pr-field"><span>Action</span><input class="pr-input" name="operation" value="<?= h(adminFilter('operation')) ?>"></label>
            <?php adminDateFields(); ?><button class="pr-btn pr-btn--secondary">Filter</button>
        </form>
        <?php adminTable($audit, ['Actor', 'Action', 'Target', 'Details', 'Time (Manila)'], $params, static function ($row) { ?>
            <td><?= h($row['fullname'] ?? ($row['actor_id'] ?? 'System')) ?></td><td><?= h($row['action_name']) ?></td>
            <td><?= h($row['target_type']) ?> <?= h($row['target_id']) ?></td><td><?= h($row['details']) ?></td>
            <td><?= h(adminDate($row['created_at'])) ?></td>
        <?php }, 'No matching audit records.'); ?>
    </section>
<?php else: ?>
    <section class="pr-card pr-card-body">
        <h2>Profile</h2>
        <?php adminForm('edit_profile', $adminId, 'admin-stack-form'); ?>
            <?php foreach (['fullname' => 'Full name', 'username' => 'Username', 'email' => 'Email'] as $key => $label): ?>
                <label class="pr-field"><span><?= h($label) ?></span><input class="pr-input" name="<?= h($key) ?>" value="<?= h($account[$key] ?? '') ?>" required></label>
            <?php endforeach; ?>
            <button class="pr-btn pr-btn--primary">Save profile</button>
        </form>
        <h2>Change password</h2>
        <?php adminForm('change_password', $adminId, 'admin-stack-form'); ?>
            <?php foreach (['current_password' => 'Current password', 'new_password' => 'New password', 'confirm_password' => 'Confirm new password'] as $key => $label): ?>
                <label class="pr-field"><span><?= h($label) ?></span><input class="pr-input" type="password" name="<?= h($key) ?>"
                    autocomplete="<?= $key === 'current_password' ? 'current-password' : 'new-password' ?>" required></label>
            <?php endforeach; ?>
            <button class="pr-btn pr-btn--primary">Change password</button>
        </form>
    </section>
<?php endif; ?>
