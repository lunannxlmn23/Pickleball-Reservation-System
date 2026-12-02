<?php

function notifyUser(mysqli $db, int $user, string $message): void
{
    $db->execute_query('INSERT INTO notifications (user_id, message) VALUES (?, ?)', [$user, $message]);
}

function userNotifications(mysqli $db, int $user): array
{
    $count = $db->execute_query('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND read_at IS NULL',
        [$user])->fetch_assoc();
    $rows = $db->execute_query('SELECT notification_id, message, read_at FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT 10',
        [$user])->fetch_all(MYSQLI_ASSOC);
    return ['unread' => (int) $count['total'], 'rows' => $rows];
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
    <form method="post" action="../notification_read.php">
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
    <?php if (!$items['rows']): ?><p>No notifications.</p><?php endif; ?>
    <?php if ($items['unread'] > 0) notificationReadForm(null); ?>
    <ul>
        <?php foreach ($items['rows'] as $item): ?>
            <li><?= htmlspecialchars($item['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                <?php if ($item['read_at'] === null) notificationReadForm((string) $item['notification_id']); ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}

function notificationBell(array $items): void
{
    ?>
    <details>
        <summary class="pr-btn pr-btn--secondary pr-btn--sm"><?= pr_icon('bell', 'pr-icon pr-icon--sm') ?> Notifications (<?= $items['unread'] ?> unread)</summary>
        <?php notificationItems($items); ?>
    </details>
    <?php
}
