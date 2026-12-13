<?php

require_once __DIR__ . '/../app/player/player_data.php';
require_once __DIR__ . '/../app/player/disputes.php';
require_once __DIR__ . '/../app/owner/owner_data.php';
require_once __DIR__ . '/../app/shared/private_storage.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

check(playerAmountCents('65.00') === 6500, 'Rate converts to integer cents.');
check(playerAmountCents('0.00') === 0, 'Zero-rate court remains supported.');
check(playerDepositCents(6500, 20) === 1300, '20 percent deposit is calculated exactly.');
check(playerDepositCents(6500, 100) === 6500, '100 percent deposit is calculated exactly.');
check(playerDepositCents(1, 50) === 1, 'Half-cent deposit rounds half up.');
check(playerFormatMoneyCents(1300) === '13.00', 'Integer cents format as a decimal amount.');
check(ownerMoneyCompare('150.00', '20.00') === 1, 'Decimal money comparison handles different whole lengths.');
check(ownerMoneyCompare('20.00', '20.00') === 0, 'Decimal money comparison detects equality.');
check(ownerMoneyCompare('19.99', '20.00') === -1, 'Decimal money comparison handles cents.');
check(ownerMoneyCompare('20', '20.00') === null, 'Decimal money comparison rejects malformed values.');
check(playerManilaDate('2026-12-01')->getTimezone()->getName() === 'Asia/Manila', 'Player dates use Manila time.');
$bookingStart = '2026-12-09 08:00:00';
check(reservationRefundCutoff($bookingStart) === '2026-12-09 08:15:00', '4:00 PM Manila has a 4:15 PM refund cutoff.');
check(reservationRefundEligible('Confirmed', null, true, $bookingStart, '2026-12-09 08:14:59'), 'Refund is allowed before cutoff.');
check(!reservationRefundEligible('Confirmed', null, true, $bookingStart, '2026-12-09 08:15:00'), 'Refund is blocked at the exact cutoff.');
check(!reservationRefundEligible('Confirmed', $bookingStart, true, $bookingStart, '2026-12-09 08:10:00'), 'Checked-in players cannot request a no-show refund.');
check(playerDisputeEligible('No-Show', false, '2026-12-09 09:00:00', 48, '2026-12-13 09:00:00', '2026-12-12 09:00:00'),
    'A delayed Owner decision preserves the full No-Show dispute window.');
check(!reservationRefundEligible('Confirmed', null, false, $bookingStart, '2026-12-09 08:10:00'), 'Unpaid reservations have no refundable deposit.');

foreach (['65', '65.0', '65.000', '-1.00', '100000000.00'] as $invalid) {
    try {
        playerAmountCents($invalid);
        throw new RuntimeException('Invalid amount was accepted: ' . $invalid);
    } catch (PlayerError) {
    }
}

foreach ([19, 101] as $invalidPercent) {
    try {
        playerDepositCents(6500, $invalidPercent);
        throw new RuntimeException('Invalid deposit percent was accepted: ' . $invalidPercent);
    } catch (PlayerError) {
    }
}

try {
    privateStoredFile('../config/database.php');
    throw new RuntimeException('A path traversal storage key was accepted.');
} catch (PrivateStorageError) {
}

echo "Booking money and deposit checks passed.\n";
