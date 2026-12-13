<?php

require_once __DIR__ . '/player_data.php';
denyDirectAccess(__FILE__);

const PLAYER_REMINDER_OPTIONS = [15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 1440 => '1 day'];

function playerProfile(mysqli $db, int $id): array
{
    return $db->execute_query('SELECT fullname, username, email FROM users WHERE id = ?', [$id])->fetch_assoc();
}

function playerPreferences(mysqli $db, int $id): array
{
    return $db->execute_query('SELECT confirmations, reminders, cancellations, reminder_minutes
        FROM player_notification_preferences WHERE user_id = ?', [$id])->fetch_assoc()
        ?? ['confirmations' => 1, 'reminders' => 0, 'cancellations' => 1, 'reminder_minutes' => 60];
}

function playerSaveAccount(mysqli $db, int $id, string $action): string
{
    $account = $db->execute_query("SELECT password FROM users WHERE id=? AND role='player' AND account_status='Active' FOR UPDATE",
        [$id])->fetch_assoc();
    if (!$account) throw new PlayerError('Player access is required.', 403);
    if ($action === 'profile') {
        $name = trim(postString('fullname'));
        $username = trim(postString('username'));
        $email = trim(postString('email'));
        if ($name === '' || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > 150 || preg_match('/[\x00-\x1f\x7f]/', $name)
            || !preg_match('/\A[A-Za-z0-9_]{3,50}\z/', $username) || strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new PlayerError('Enter a valid name, username and email address.', 400);
        }
        $db->execute_query('UPDATE users SET fullname=?, username=?, email=? WHERE id=?', [$name,$username,$email,$id]);
        return 'Profile saved.';
    }
    if ($action === 'password') {
        $current = postString('current_password');
        $new = postString('new_password');
        if (strlen($current) > 4096 || !password_verify($current, $account['password'])) {
            throw new PlayerError('The current password is incorrect.', 400);
        }
        if (strlen($new) < 8 || strlen($new) > AUTH_BCRYPT_MAX_BYTES || str_contains($new, "\0") || $new !== postString('confirm_password')) {
            throw new PlayerError('Enter matching new passwords of 8 to 72 bytes.', 400);
        }
        $db->execute_query('UPDATE users SET password=? WHERE id=?', [password_hash($new, AUTH_PASSWORD_ALGORITHM),$id]);
        return 'Password updated.';
    }
    $minutes = filter_var(postString('reminder_minutes'), FILTER_VALIDATE_INT);
    if (!isset(PLAYER_REMINDER_OPTIONS[$minutes])) throw new PlayerError('Select a supported reminder time.', 400);
    $values = array_map(static fn(string $key): int => (int) (postString($key) === '1'),
        ['confirmations','reminders','cancellations']);
    $db->execute_query('INSERT INTO player_notification_preferences
        (user_id,confirmations,reminders,cancellations,reminder_minutes) VALUES (?,?,?,?,?) AS incoming
        ON DUPLICATE KEY UPDATE confirmations=incoming.confirmations, reminders=incoming.reminders,
        cancellations=incoming.cancellations, reminder_minutes=incoming.reminder_minutes',
        [$id,...$values,$minutes]);
    return 'Notification preferences saved.';
}
