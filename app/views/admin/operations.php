<?php
require_once __DIR__ . '/../../shared/auth.php';
denyDirectAccess(__FILE__);

function renderAdminReports(array $reviewReports, string $reportStatus, array $params): void
{
?>
    <nav class="pr-pill-strip" aria-label="Filter review reports by status">
        <?php foreach (['open' => 'Open', 'hidden' => 'Review Hidden', 'dismissed' => 'Dismissed', 'all' => 'All Reports'] as $key => $label): ?>
            <a class="pr-pill-tab<?= $reportStatus === $key ? ' is-active' : '' ?>" href="<?= h(adminUrl(['view' => 'reports', 'status' => $key])) ?>">
                <?= h($label) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="pr-card">
        <div class="pr-card-head">
            <div style="display:flex;align-items:center;gap:10px;">
                <h2 class="pr-card-title">Review Reports</h2>
                <span class="pr-count-pill"><?= number_format((int) $reviewReports['total']) ?> Total</span>
            </div>
        </div>
        <?php adminTable($reviewReports, ['Review', 'Report', 'Decision'], $params, static function (array $item): void { ?>
            <td>
                <strong><?= h($item['facility_name']) ?> · <?= h($item['court_name']) ?></strong>
                <div class="pr-small pr-mono" style="margin-top:2px;"><?= h($item['reviewer']) ?> · <?= (int) $item['rating'] ?>/5 · <?= h($item['booking_reference']) ?></div>
                <p style="margin-top:6px;"><?= nl2br(h($item['body'])) ?></p>
                <?php if ($item['owner_reply'] !== null): ?>
                    <p class="pr-small" style="margin-top:6px;padding-left:10px;border-left:2px solid var(--pr-forest);"><strong>Owner reply:</strong> <?= nl2br(h($item['owner_reply'])) ?></p>
                <?php endif; ?>
            </td>
            <td>
                <strong><?= h($item['reporter']) ?></strong>
                <p style="margin-top:4px;"><?= nl2br(h($item['reason'])) ?></p>
                <time class="pr-small pr-mono" style="display:block;margin-top:4px;"><?= h(adminDate($item['created_at'])) ?></time>
            </td>
            <td style="min-width:220px;">
                <?php if ($item['decision'] === null): ?>
                    <form method="post" action="actions.php" class="pr-form-stack" style="gap:8px;" data-admin-action>
                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="resolve_review_report">
                        <input type="hidden" name="id" value="<?= (int) $item['report_id'] ?>">
                        <label class="pr-field">
                            <span class="pr-sr-only">Decision</span>
                            <select class="pr-select" name="decision" aria-label="Moderation decision" required>
                                <option value="">Select decision…</option>
                                <option value="hidden">Hide review</option>
                                <option value="dismissed">Dismiss report</option>
                            </select>
                        </label>
                        <label class="pr-field">
                            <span class="pr-sr-only">Reason</span>
                            <textarea class="pr-textarea" style="min-height:68px;" name="reason" maxlength="500" placeholder="Moderation reason…" required></textarea>
                        </label>
                        <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">Save Decision</button>
                    </form>
                <?php else: ?>
                    <?= adminBadge($item['decision'] === 'hidden' ? 'Hidden' : 'Dismissed') ?>
                    <p class="pr-small" style="margin-top:6px;"><?= nl2br(h($item['moderation_reason'])) ?></p>
                    <time class="pr-small pr-mono" style="display:block;margin-top:4px;"><?= h(adminDate($item['resolved_at'])) ?></time>
                <?php endif; ?>
            </td>
        <?php }, 'No review reports match this filter.'); ?>
    </section>

<?php
}

function renderAdminAuditLog(array $audit, array $params): void
{
?>
    <?php
    $formatAuditSetting = static function (string $key, mixed $value): string {
        $labels = [
            'slot_hold_minutes' => ['Slot Hold', ' min'],
            'deposit_min_percent' => ['Min Deposit', '%'],
            'deposit_max_percent' => ['Max Deposit', '%'],
            'default_deposit_percent' => ['Default Deposit', '%'],
            'cancellation_window_hours' => ['Cancellation Window', ' hrs'],
            'default_no_show_grace_minutes' => ['No-Show Grace', ' min'],
            'dispute_window_hours' => ['Dispute Window', ' hrs'],
            'overdue_refund_days' => ['Overdue Refund', ' days'],
        ];
        if (isset($labels[$key])) {
            [$label, $suffix] = $labels[$key];
            return '<span class="audit-detail-item"><span class="audit-detail-label">' . h($label) . ':</span> ' . h((string) $value . $suffix) . '</span>';
        }
        $label = ucwords(str_replace('_', ' ', $key));
        return '<span class="audit-detail-item"><span class="audit-detail-label">' . h($label) . ':</span> ' . h((string) $value) . '</span>';
    };

    $formatAuditDetails = static function (?string $raw) use ($formatAuditSetting): string {
        if ($raw === null || trim($raw) === '') {
            return '<span class="pr-muted">—</span>';
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return '<span>' . h($raw) . '</span>';
        }

        $items = [];
        $hasStatus = array_key_exists('status', $decoded) && $decoded['status'] !== null && $decoded['status'] !== '';
        $hasPrev = array_key_exists('previous_status', $decoded) && $decoded['previous_status'] !== null && $decoded['previous_status'] !== '';
        if ($hasStatus) {
            $statusText = $hasPrev
                ? h((string) $decoded['previous_status']) . ' → ' . h((string) $decoded['status'])
                : h((string) $decoded['status']);
            $items[] = '<div class="audit-detail-item"><span class="audit-detail-label">Status:</span> ' . $statusText . '</div>';
        }

        $labelMap = [
            'reason' => 'Reason',
            'source' => 'Source',
            'decision' => 'Decision',
            'refund_required' => 'Refund Required',
            'owner_id' => 'Owner ID',
            'facility_id' => 'Facility ID',
            'dispute_id' => 'Dispute ID',
            'previous_status' => 'Previous Status',
        ];

        foreach ($decoded as $key => $value) {
            if ($key === 'status' || ($key === 'previous_status' && $hasStatus)) {
                continue;
            }
            if ($value === null || $value === '') {
                continue;
            }
            if ($key === 'settings' && is_array($value)) {
                foreach ($value as $sKey => $sVal) {
                    if ($sVal === null || $sVal === '') continue;
                    $items[] = $formatAuditSetting((string) $sKey, $sVal);
                }
                continue;
            }
            $label = $labelMap[$key] ?? ucwords(str_replace('_', ' ', (string) $key));
            if (is_bool($value)) {
                $formatted = $value ? 'Yes' : 'No';
            } elseif (is_array($value)) {
                $parts = [];
                foreach ($value as $subK => $subV) {
                    if ($subV === null || $subV === '') continue;
                    $text = is_array($subV) ? json_encode($subV, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $subV;
                    $parts[] = is_int($subK) ? $text : ucwords(str_replace('_', ' ', (string) $subK)) . ': ' . $text;
                }
                $formatted = implode(', ', $parts);
            } elseif (in_array($key, ['source', 'decision'], true)) {
                $formatted = ucwords(str_replace('_', ' ', (string) $value));
            } elseif (in_array($key, ['owner_id', 'facility_id', 'dispute_id'], true)) {
                $formatted = '#' . (string) $value;
            } else {
                $formatted = (string) $value;
            }
            if ($formatted === '') continue;
            $items[] = '<div class="audit-detail-item"><span class="audit-detail-label">' . h($label) . ':</span> ' . h($formatted) . '</div>';
        }

        if (!$items) {
            return '<span class="pr-muted">—</span>';
        }
        $visibleItems = array_slice($items, 0, 2);
        $extraItems = array_slice($items, 2);
        $output = '<div class="audit-details-list">' . implode('', $visibleItems) . '</div>';
        if ($extraItems) {
            $output .= '<details class="pr-admin-audit-disclosure"><summary>'
                . '<span class="pr-admin-audit-show">Show ' . count($extraItems) . ' more</span>'
                . '<span class="pr-admin-audit-hide">Hide details</span></summary>'
                . '<div class="audit-details-list">' . implode('', $extraItems) . '</div></details>';
        }
        return $output;
    };
    ?>
    <?php $hasAuditFilters = adminFilter('actor') !== '' || adminFilter('operation') !== '' || adminFilter('from') !== '' || adminFilter('to') !== ''; ?>
    <form class="pr-filter-bar pr-filter-bar--compact" method="get">
        <input type="hidden" name="view" value="audit_log">
        <label class="pr-field pr-field--grow">
            <span class="pr-sr-only">Actor Name or ID</span>
            <span class="pr-input-icon-wrap">
                <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                <input class="pr-input" name="actor" placeholder="Actor name or ID…" value="<?= h(adminFilter('actor')) ?>">
            </span>
        </label>
        <label class="pr-field">
            <span class="pr-sr-only">Action Name</span>
            <input class="pr-input" name="operation" placeholder="Action (e.g. approve_application)" value="<?= h(adminFilter('operation')) ?>">
        </label>
        <?php adminDateFields(); ?>
        <button class="pr-btn pr-btn--primary" type="submit">
            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
            <span>Search</span>
        </button>
        <?php if ($hasAuditFilters): ?>
            <a class="pr-btn pr-btn--ghost" href="?view=audit_log">Reset</a>
        <?php endif; ?>
    </form>

    <section class="pr-card pr-admin-records pr-admin-audit" aria-labelledby="admin-audit-records-title">
        <div class="pr-card-head">
            <div style="display:flex;align-items:center;gap:10px;">
                <h2 class="pr-card-title" id="admin-audit-records-title">Audit Records</h2>
                <span class="pr-count-pill"><?= number_format((int) $audit['total']) ?> Total</span>
            </div>
        </div>
        <?php adminTable($audit, ['Actor', 'Action', 'Target', 'Time', 'Details'], $params, static function ($row) use ($formatAuditDetails) { ?>
            <td role="cell">
                <span class="pr-admin-cell-label" aria-hidden="true">Actor</span>
                <strong><?= h($row['fullname'] ?? ($row['actor_id'] ?? 'System')) ?></strong>
            </td>
            <td role="cell">
                <span class="pr-admin-cell-label" aria-hidden="true">Action</span>
                <strong class="pr-admin-audit-action" title="<?= h($row['action_name']) ?>"><?= h(ucfirst(str_replace('_', ' ', $row['action_name']))) ?></strong>
            </td>
            <td role="cell">
                <span class="pr-admin-cell-label" aria-hidden="true">Target</span>
                <span class="pr-mono"><?= h(ucfirst(str_replace('_', ' ', $row['target_type']))) ?><?= $row['target_id'] !== null && $row['target_id'] !== '' ? ' #' . h($row['target_id']) : '' ?></span>
            </td>
            <td role="cell">
                <span class="pr-admin-cell-label" aria-hidden="true">Time</span>
                <?php adminRecordTime($row['created_at']); ?>
            </td>
            <td role="cell" class="pr-admin-audit-details">
                <span class="pr-admin-cell-label" aria-hidden="true">Details</span>
                <?= $formatAuditDetails($row['details'] ?? null) ?>
            </td>
        <?php }, 'No matching audit records.'); ?>
    </section>

<?php
}

function renderAdminSettings(int $adminId, array $account): void
{
?>
    <div class="pr-settings-grid">
        <section class="pr-card" aria-labelledby="admin-profile-heading">
            <div class="pr-card-head">
                <div>
                    <h2 id="admin-profile-heading" class="pr-card-title"><?= pr_icon('user') ?><span>Profile Information</span></h2>
                    <p class="pr-small" style="margin-top:2px;">Update your administrator account details.</p>
                </div>
            </div>
            <div class="pr-card-body">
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
            </div>
        </section>

        <section class="pr-card" aria-labelledby="admin-password-heading">
            <div class="pr-card-head">
                <div>
                    <h2 id="admin-password-heading" class="pr-card-title"><?= pr_icon('lock') ?><span>Change Password</span></h2>
                    <p class="pr-small" style="margin-top:2px;">Update your account password. Use at least 8 characters.</p>
                </div>
            </div>
            <div class="pr-card-body">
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
            </div>
        </section>
    </div>
<?php
}
