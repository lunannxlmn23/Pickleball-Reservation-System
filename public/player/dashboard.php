<?php

require_once __DIR__ . '/../../app/player/disputes.php';
require_once __DIR__ . '/../../app/player/account.php';
require_once __DIR__ . '/../../app/player/paymongo_demo.php';
require_once __DIR__ . '/../../app/shared/payment_receipt.php';
require_once __DIR__ . '/../../app/shared/notifications.php';
require_once __DIR__ . '/../../app/shared/reviews.php';
require_once __DIR__ . '/../../app/views/shared/dashboard_layout.php';
requireRouteRole('player', __FILE__);
header('Cache-Control: private, no-store');
ini_set('display_errors','0');

const PLAYER_STATUSES = ['Held','Pending','Approved','Confirmed','Checked In','Completed','No-Show','Cancelled','Expired','Rejected'];

function playerEscape(mixed $value): string { return dashboardEscape((string) $value); }
function playerLocal(string $value): DateTimeImmutable
{
    return (new DateTimeImmutable($value,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Manila'));
}
function playerMoney(?string $value): string
{
    return $value === null ? 'Unavailable' : '₱' . number_format((float) $value,2);
}
function playerUrl(string $view, array $params = []): string
{
    return playerEscape('dashboard.php?' . http_build_query(['view'=>$view]+$params));
}
function playerField(string $action, ?int $id = null, string $idName = 'reservation_id'): void
{
    ?>
    <input type="hidden" name="csrf_token" value="<?= playerEscape($_SESSION['csrf_token']) ?>">
    <input type="hidden" name="action" value="<?= playerEscape($action) ?>">
    <?php if ($id !== null): ?><input type="hidden" name="<?= playerEscape($idName) ?>" value="<?= $id ?>"><?php endif; ?>
    <?php
}

$view = dashboardView('player', $_GET['view'] ?? 'book');
$step = is_string($_GET['step'] ?? null) ? $_GET['step'] : 'courts';
$today = new DateTimeImmutable('today',new DateTimeZone('Asia/Manila'));
$signedIn = false;
$error = null;
try {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET','HEAD'], true)) {
        header('Allow: GET, HEAD');
        throw new PlayerError('Method not allowed.',405);
    }
    if ($view === null || ($view === 'book' && !in_array($step,['courts','time','review','pay','result'],true))) {
        throw new PlayerError('Page not found.',404);
    }
    $db = playerDb();
    $player = playerId($db);
    $signedIn = true;
    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
    $notifications = dashboardNotifications($db, $player);
    $application = $db->execute_query('SELECT application_status FROM owner_applications WHERE user_id=?',[$player])->fetch_assoc();
    $applicationLabel = match ($application['application_status'] ?? null) {
        'pending' => 'Application Pending', 'rejected' => 'Fix and Resubmit', 'approved' => 'View Owner Application',
        default => 'Become an Owner',
    };
    $feedback = $_SESSION['player_feedback'] ?? '';
    unset($_SESSION['player_feedback']);
    $schema = playerSchemaCapabilities($db);
    $rules = playerRules($db,$schema);
    $bookingReady = $schema['booking_ready'] && $rules['settings_available'];
    $search = is_string($_GET['search'] ?? null) ? mb_substr(trim($_GET['search']),0,100) : '';
    $type = in_array($_GET['type'] ?? '', ['Public','Private'],true) ? $_GET['type'] : '';
    $status = in_array($_GET['status'] ?? '',PLAYER_STATUSES,true) ? $_GET['status'] : '';
    $id = filter_var($_GET['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: null;
    $dashboardData = [];
    if ($view === 'dashboard') {
        $liveHold = playerHasColumn($schema, 'reservations', 'hold_expires_at')
            ? "OR (r.reservation_status='Held' AND r.hold_expires_at>UTC_TIMESTAMP())" : '';
        $metrics = $db->execute_query("SELECT COUNT(*) AS total, COALESCE(SUM(r.reservation_status='Cancelled'),0) AS cancelled,
            COALESCE(SUM(s.start_time>UTC_TIMESTAMP() AND (r.reservation_status IN ('Pending','Approved','Confirmed','Checked In')
             $liveHold)),0) AS upcoming
            FROM reservations r JOIN court_schedules s ON s.schedule_id=r.schedule_id WHERE r.player_id=?",[$player])->fetch_assoc();
        $todayCourts = [];
        foreach (playerAvailableSlots($db, '', $today, $schema) as $slot) {
            $courtId = (int) $slot['court_id'];
            $todayCourts[$courtId]['court'] ??= $slot;
            $todayCourts[$courtId]['slots'][] = $slot;
        }
        $available = count($todayCourts);
        $courtPreview = array_slice($todayCourts, 0, 5);
        $bookings = playerReservations($db,$player,$schema,limit:5);
        $dashboardData = compact('metrics', 'available', 'bookings', 'today', 'courtPreview');
    } elseif ($view === 'reservations') {
        $perPage = 5;
        $page = filter_var($_GET['page'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]) ?: 1;
        $total = (int) $db->execute_query("SELECT COUNT(*) FROM reservations r JOIN court_schedules s ON s.schedule_id=r.schedule_id
            JOIN courts c ON c.court_id=s.court_id WHERE r.player_id=? AND LOCATE(?,c.court_name)>0 AND (?='' OR r.reservation_status=?)",
            [$player,$search,$status,$status])->fetch_row()[0];
        $pages = max(1,(int) ceil($total/$perPage));
        $page = min($page,$pages);
        $bookings = playerReservations($db,$player,$schema,$search,$status,($page-1)*$perPage,$perPage);
        $dashboardData = compact('page', 'total', 'pages', 'bookings', 'search', 'status', 'perPage');
    } elseif ($view === 'profile') {
        $dashboardData = ['profile' => playerProfile($db,$player)];
    } elseif ($view === 'settings') {
        $settingsReady = playerHasColumn($schema,'player_notification_preferences','user_id');
        $preferences = $settingsReady ? playerPreferences($db,$player) : [];
        $dashboardData = compact('settingsReady', 'preferences');
    }
    if ($view === 'book' && in_array($step,['courts','time','review'],true)) {
        $dateInput = $_GET['date'] ?? '';
        $allUpcoming = $step === 'courts' ? $dateInput === '' : ($_GET['all_dates'] ?? null) === '1';
        $date = $dateInput === '' ? $today : playerManilaDate($dateInput);
        $court = filter_var($_GET['court'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: null;
        $filters = ['date'=>$date->format('Y-m-d'),'search'=>$search,'type'=>$type];
        if ($allUpcoming) $filters['all_dates'] = '1';
        $barangay = null;
        if (isset($_GET['barangay']) && $_GET['barangay'] !== '') {
            $barangay = filter_var($_GET['barangay'], FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
            if ($barangay === false) throw new PlayerError('Select a valid barangay.', 400);
            $filters['barangay'] = $barangay;
        }
        if ($step === 'courts') {
            $locations = array_column(barangayOptions($db), 'barangay_name', 'barangay_id');
            if ($barangay !== null && !isset($locations[$barangay])) {
                throw new PlayerError('Select a valid barangay.', 400);
            }
            $slots = playerAvailableSlots($db,$search,$date,$schema,$type,barangay:$barangay,allUpcoming:$allUpcoming);
            $courts = [];
            $courtSlotCounts = [];
            foreach ($slots as $slot) {
                $cId = (int) $slot['court_id'];
                $courts[$cId] ??= $slot;
                $courtSlotCounts[$cId] = ($courtSlotCounts[$cId] ?? 0) + 1;
            }
            $ratings = playerHasColumn($schema, 'reservation_reviews', 'rating')
                && playerHasColumn($schema, 'review_reports', 'decision') && playerDisputesAvailable($schema)
                ? playerCourtRatings($db, array_keys($courts)) : [];
            $courtPhotos = playerCourtPhotosByCourt($db, array_keys($courts), $schema);
            $dashboardData = compact('date', 'filters', 'search', 'type', 'barangay', 'locations', 'courts', 'courtSlotCounts', 'ratings', 'courtPhotos', 'allUpcoming');
        } else {
            if ($court === null) throw new PlayerError('Select an available court.',404);
            $month = $date->modify('first day of this month');
            $slots = playerAvailableSlots($db,'',$month,$schema,'',$court,$month->modify('+1 month'));
            $slotsByDay = [];
            foreach ($slots as $slot) $slotsByDay[playerLocal($slot['start_time'])->format('Y-m-d')][] = $slot;
            $photoCol = playerHasColumn($schema, 'courts', 'photo_path') ? 'c.photo_path' : 'NULL';
            $courtRow = $slots[0] ?? $db->execute_query("SELECT c.court_id,c.court_name,c.hourly_rate,$photoCol AS photo_path,f.facility_name,c.address,f.facility_type,f.description,b.barangay_name
                FROM courts c JOIN facilities f ON f.facility_id=c.facility_id JOIN barangays b ON b.barangay_id=c.barangay_id
                WHERE c.court_id=? AND c.court_status='Active' AND CHAR_LENGTH(TRIM(c.address)) > 0
                AND f.listing_status='Active' AND EXISTS (SELECT 1 FROM facility_owners a
                WHERE a.facility_id=f.facility_id AND a.assignment_status='Active')",[$court])->fetch_assoc();
            if (!$courtRow) throw new PlayerError('Court not available.',404);
            $courtPhotos = playerCourtPhotosByCourt($db, [(int) $courtRow['court_id']], $schema)[(int) $courtRow['court_id']] ?? [];
            if ($step === 'review') {
                $selected = array_column($slotsByDay[$filters['date']] ?? [],null,'schedule_id')[$id] ?? null;
                if (!$selected) throw new PlayerError('That slot is no longer available. Choose a different time.',409);
                $rateCents = playerAmountCents($selected['hourly_rate']);
                $percent = (int) ($selected['deposit_percent'] ?? $rules['default_deposit_percent']);
                $depositCents = playerDepositCents($rateCents,$percent);
                $bookingReady = $bookingReady && $percent >= $rules['deposit_min_percent'] && $percent <= $rules['deposit_max_percent'];
                $demoAvailable = paymongoDemoKey() !== null && playerHasColumn($schema, 'paymongo_demo_checkouts', 'checkout_id');
                $disclosedRulesToken = null;
                if (!empty($selected['booking_rules'])) {
                    $_SESSION['booking_rules_key'] ??= bin2hex(random_bytes(32));
                    $disclosedRulesToken = playerBookingRulesToken((int) $selected['schedule_id'], $selected['booking_rules']);
                }
                $dashboardData = compact('selected', 'court', 'filters', 'rateCents', 'depositCents', 'percent', 'bookingReady', 'courtPhotos', 'demoAvailable', 'disclosedRulesToken');
            } elseif ($step === 'time') {
                $dayKey = $date->format('Y-m-d');
                $daySchedules = $db->execute_query('SELECT schedule_id,start_time,end_time FROM court_schedules
                    WHERE court_id=? AND start_time>=? AND start_time<? ORDER BY start_time LIMIT 48',
                    [$court,$date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                    $date->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')])->fetch_all(MYSQLI_ASSOC);
                $openSlots = array_column($slotsByDay[$dayKey] ?? [],null,'schedule_id');
                $dashboardData = compact('today', 'month', 'date', 'filters', 'court', 'courtRow', 'courtPhotos', 'slotsByDay', 'daySchedules', 'openSlots');
            }
        }
    }
    if (($view === 'book' && in_array($step,['pay','result'],true)) || ($view === 'reservations' && $id !== null)) {
        $booking = $id === null ? null : (playerReservations($db,$player,$schema,limit:1,id:$id)[0] ?? null);
        if (!$booking) throw new PlayerError('Reservation not available.',404);
        $demoKeyReady = paymongoDemoKey() !== null;
        $publicTestKey = $demoKeyReady && playerHasColumn($schema, 'paymongo_demo_checkouts', 'intent_id') ? paymongoPublicTestKey() : null;
        $demoAvailable = $booking['demo_checkout_id'] !== null
            || ($demoKeyReady && playerHasColumn($schema, 'paymongo_demo_checkouts', 'checkout_id'));
        $demoMessage = null;
        $paymentStatus = null;
        $requestedMethod = $_GET['method'] ?? null;
        $paymentMethod = in_array($requestedMethod, ['card', 'gcash', 'paymaya'], true) ? $requestedMethod : 'card';
        if ($view === 'book' && $step === 'pay' && $booking['demo_paid_at'] !== null) {
            header('Location: dashboard.php?view=book&step=result&id=' . $id, true, 303);
            exit;
        }
        if ($view === 'book' && $step === 'pay' && ($_GET['payment'] ?? null) === 'return'
            && $booking['demo_checkout_id'] !== null && $booking['reservation_status'] === 'Held'
            && $booking['hold_expires_at'] > gmdate('Y-m-d H:i:s') && $_SERVER['REQUEST_METHOD'] === 'GET') {
            try {
                if (paymongoDemoVerify($db, $booking['demo_checkout_id'], $paymentStatus)) {
                    header('Location: dashboard.php?view=book&step=result&id=' . $id, true, 303);
                    exit;
                }
                $demoMessage = match ($paymentStatus) {
                    'awaiting_next_action' => 'Authorization is incomplete. Continue to your payment provider to finish.',
                    'processing', 'succeeded' => 'We’re waiting for payment confirmation. Check the status again in a moment.',
                    'awaiting_payment_method', 'cancelled', 'expired' => 'The payment didn’t complete. You can try again while your court is held.',
                    default => 'Payment is still unpaid. Continue checkout or check the status again.',
                };
            } catch (PlayerError $exception) {
                $demoMessage = $exception->getMessage();
            }
        }
        if ($view === 'book' && $step === 'result' && $booking['reservation_status'] === 'Held') {
            header('Location: dashboard.php?view=book&step=pay&id=' . $id, true,303);
            exit;
        }
        $instructions = '';
        if ($view === 'book' && $step === 'pay' && playerHasColumn($schema,'facility_payment_instructions','facility_id')) {
            $instructions = $db->execute_query('SELECT instructions FROM facility_payment_instructions WHERE facility_id=?',
                [$booking['facility_id']])->fetch_assoc()['instructions'] ?? '';
        }
        $bookingReview = null;
        $canReview = false;
        if ($view === 'reservations' && $booking['reservation_status'] === 'Completed'
            && playerHasColumn($schema, 'reservation_reviews', 'review_id')) {
            $bookingReview = $db->execute_query('SELECT v.rating, v.body, v.owner_reply, q.decision
                FROM reservation_reviews v LEFT JOIN review_reports q ON q.review_id=v.review_id
                JOIN reservations r ON r.reservation_id=v.reservation_id WHERE r.reservation_id=? AND r.player_id=?',
                [$id, $player])->fetch_assoc();
            $canReview = !$bookingReview && playerDisputesAvailable($schema) && reviewEligible($db, $player, $id);
        }
        $dispute = $view === 'reservations' && playerDisputesAvailable($schema)
            ? (playerDisputeRows($db,$player)[$id] ?? null) : null;
        $refundCutoff = reservationRefundCutoff($booking['start_time']);
        $depositPaid = $booking['demo_paid_at'] !== null
            || ($booking['payment_status'] === 'Paid' && (float) $booking['recorded_payment'] > 0);
        $nowUtc = gmdate('Y-m-d H:i:s');
        $canRequestRefund = playerRefundRequestsAvailable($schema) && reservationRefundEligible($booking['reservation_status'],
            $booking['check_in'], $depositPaid, $booking['start_time'], $nowUtc);
        $refundWindowClosed = $depositPaid && $booking['check_in'] === null && $nowUtc >= $refundCutoff
            && in_array($booking['reservation_status'], ['Confirmed', 'No-Show'], true);
        $dashboardData = compact('booking', 'instructions', 'dispute', 'bookingReview', 'canReview', 'demoAvailable',
            'demoKeyReady', 'demoMessage', 'publicTestKey', 'paymentStatus', 'paymentMethod',
            'refundCutoff', 'canRequestRefund', 'refundWindowClosed');
    }
} catch (PlayerError $exception) {
    http_response_code($exception->getCode());
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    http_response_code(503);
    $error = dashboardLoadError($exception, 'Player', $view ?? 'unknown');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Player Dashboard | PickleReserve</title>
    <link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <?php if ($signedIn): ?>
        <link rel="stylesheet" href="../assets/css/dashboard-workspace.css?v=2">
    <?php endif; ?>
</head>
<body class="pr-app<?= $signedIn ? ' pr-workspace' : '' ?>">
<?php dashboardLayoutStart('player',$view ?? '',$signedIn,[],$_SESSION['fullname'] ?? null,$notifications ?? null,$applicationLabel ?? null); ?>
<div class="pr-wrap pr-player">
    <?php if ($error !== null): ?>
        <div class="pr-notice pr-notice--error" role="alert">
            <?= pr_icon('alert-circle') ?>
            <div>
                <p style="margin-bottom:10px;"><?= playerEscape($error) ?></p>
                <a class="pr-btn pr-btn--primary pr-btn--sm" href="<?= $signedIn ? playerUrl('book') : '../login.php' ?>"><?= $signedIn ? 'Browse courts' : 'Sign in' ?></a>
            </div>
        </div>
    <?php else: ?>
        <div class="pr-notice pr-notice--success" role="status" id="player-feedback" <?= empty($feedback) ? 'hidden' : '' ?>>
            <?= pr_icon('info') ?>
            <span data-feedback-text><?= playerEscape($feedback) ?></span>
        </div>
        <?php
        require_once __DIR__ . '/../../app/views/player/dashboard.php';
        renderPlayerDashboard($view, $step, $id, $dashboardData);
        ?>
    <?php endif; ?>
</div>
<?php dashboardLayoutEnd('player',$signedIn); ?>
<script src="../assets/js/player.js" defer></script>
</body>
</html>
