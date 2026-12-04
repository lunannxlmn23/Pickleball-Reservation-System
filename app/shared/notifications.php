<?php

function notifyUser(mysqli $db, int $user, string $message): void
{
    $db->execute_query('INSERT INTO notifications (user_id, message) VALUES (?, ?)', [$user, $message]);
}

function notifyPlayerBooking(mysqli $db, int $user, string $event, string $message): void
{
    $column = match ($event) {
        'confirmation' => 'confirmations',
        'cancellation' => 'cancellations',
    };
    try {
        $preference = $db->execute_query("SELECT $column FROM player_notification_preferences WHERE user_id = ?", [$user])->fetch_assoc();
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() !== 1146) throw $error;
        $preference = null;
    }
    if ($preference === null || $preference[$column]) notifyUser($db, $user, $message);
}

function userNotifications(mysqli $db, int $user): array
{
    $count = $db->execute_query('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND read_at IS NULL',
        [$user])->fetch_assoc();
    $rows = $db->execute_query('SELECT notification_id, message, read_at FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT 10',
        [$user])->fetch_all(MYSQLI_ASSOC);
    return ['unread' => (int) $count['total'], 'rows' => $rows];
}

function dashboardNotifications(mysqli $db, int $user): array
{
    try {
        return userNotifications($db, $user);
    } catch (mysqli_sql_exception $error) {
        if (!databaseSchemaError($error)) {
            throw $error;
        }
        error_log('PickleReserve notifications unavailable code=' . $error->getCode());
        return ['unavailable' => true];
    }
}

function markUserNotificationsRead(mysqli $db, int $user, ?string $id): int
{
    $sql = 'UPDATE notifications SET read_at = UTC_TIMESTAMP() WHERE user_id = ? AND read_at IS NULL';
    $values = [$user];
    if ($id !== null) {
        $sql .= ' AND notification_id = ?';
        $values[] = $id;
    }
    $db->execute_query($sql, $values);
    return $db->affected_rows;
}

function notificationReadForm(?string $id): void
{
    ?>
    <form method="post" action="../notification_read.php" class="pr-notif-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="<?= $id === null ? 'mark_all' : 'mark_one' ?>">
        <?php if ($id !== null): ?><input type="hidden" name="notification_id" value="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
        <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit"><?= $id === null ? 'Mark all as read' : 'Mark as read' ?></button>
    </form>
    <?php
}

function notificationItems(array $items): void
{
    ?>
    <?php if (!$items['rows']): ?>
        <p class="pr-notif-empty">No notifications to display.</p>
    <?php else: ?>
        <?php if ($items['unread'] > 0): ?>
            <div class="pr-notif-toolbar">
                <span class="pr-small"><?= (int) $items['unread'] ?> unread</span>
                <?php notificationReadForm(null); ?>
            </div>
        <?php endif; ?>
        <ul class="pr-notif-list">
            <?php foreach ($items['rows'] as $item): ?>
                <li class="<?= $item['read_at'] === null ? 'is-unread' : '' ?>">
                    <p><?= htmlspecialchars($item['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
                    <?php if ($item['read_at'] === null) notificationReadForm((string) $item['notification_id']); ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php
}

function notificationBell(array $items): void
{
    if ($items['unavailable'] ?? false) {
        echo '<span class="pr-small">Notifications unavailable until the database is upgraded.</span>';
        return;
    }
    $unread = (int) ($items['unread'] ?? 0);
    ?>
    <details class="pr-tool-popover pr-notification-bell">
        <summary class="pr-tool-btn pr-bell-btn" aria-label="Notifications, <?= $unread ?> unread">
            <?= pr_icon('bell', 'pr-icon') ?>
            <?php if ($unread > 0): ?>
                <span class="pr-unread-dot" aria-hidden="true"><?= $unread > 9 ? '9+' : $unread ?></span>
            <?php endif; ?>
        </summary>
        <div class="pr-popover-card pr-notification-panel">
            <strong>Notifications</strong>
            <p class="pr-small" role="alert" data-notification-feedback hidden></p>
            <?php notificationItems($items); ?>
        </div>
    </details>
    <?php
}
