<?php

function notifyUser(mysqli $db, int $user, string $message): void
{
    $db->execute_query('INSERT INTO notifications (user_id, message) VALUES (?, ?)', [$user, $message]);
}

function userNotifications(mysqli $db, int $user): array
{
    $count = $db->execute_query('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND read_at IS NULL',
        [$user])->fetch_assoc();
    $rows = $db->execute_query('SELECT message FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT 10',
        [$user])->fetch_all(MYSQLI_ASSOC);
    return ['unread' => (int) $count['total'], 'rows' => $rows];
}

function notificationBell(array $items): void
{
    ?>
    <details>
        <summary class="pr-btn pr-btn--secondary pr-btn--sm"><?= pr_icon('bell', 'pr-icon pr-icon--sm') ?> Notifications (<?= $items['unread'] ?> unread)</summary>
        <?php if (!$items['rows']): ?><p>No notifications.</p><?php endif; ?>
        <ul>
            <?php foreach ($items['rows'] as $item): ?>
                <li><?= htmlspecialchars($item['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></li>
            <?php endforeach; ?>
        </ul>
    </details>
    <?php
}
