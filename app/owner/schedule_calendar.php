<?php

require_once __DIR__ . '/court_operations.php';
denyDirectAccess(__FILE__);

function ownerCalendarSettings(mysqli $db, int $ownerId, int $courtId, string $today): array
{
    $scope = " JOIN courts c ON c.court_id = h.court_id JOIN facility_owners a ON a.facility_id = c.facility_id
        WHERE h.court_id = ? AND a.owner_id = ? AND a.assignment_status = 'Active'";
    $weekly = ownerRows($db, 'SELECT h.weekday, h.opens_minute, h.closes_minute FROM court_weekly_hours h' . $scope,
        [$courtId, $ownerId]);
    $dates = ownerRows($db, 'SELECT h.local_date, h.opens_minute, h.closes_minute FROM court_date_hours h' . $scope
        . ' AND h.local_date >= ? ORDER BY h.local_date', [$courtId, $ownerId, $today]);
    return ['weekly' => array_column($weekly, null, 'weekday'), 'dates' => $dates];
}

function ownerWindow(string $opens, string $closes): ?array
{
    if ($opens === '' && $closes === '') {
        return null;
    }
    if (!preg_match('/\A(?:[01]\d|2[0-3]):00\z/', $opens)
        || !preg_match('/\A(?:[01]\d|2[0-4]):00\z/', $closes) || $opens >= $closes) {
        throw new OwnerError('Use whole hours with closing after opening. Use 24:00 for midnight.', 400);
    }
    return [(int) substr($opens, 0, 2) * 60, (int) substr($closes, 0, 2) * 60];
}

function ownerReadWeekly(mixed $posted): array
{
    $days = range(1, 7);
    if (!is_array($posted) || count($posted) !== count($days) || array_diff($days, array_keys($posted))) {
        throw new OwnerError('Provide hours for each day of the week.', 400);
    }
    $weekly = [];
    foreach ($days as $day) {
        $values = $posted[$day];
        if (!is_array($values) || count($values) !== 2
            || !is_string($values['open'] ?? null) || !is_string($values['close'] ?? null)) {
            throw new OwnerError('Provide an opening and closing hour for each day.', 400);
        }
        $weekly[$day] = ownerWindow($values['open'], $values['close']);
    }
    return $weekly;
}

function ownerSaveCalendar(mysqli $db, int $ownerId, string $action, int $courtId): array
{
    $court = ownerLockCourt($db, $ownerId, $courtId);
    if (!in_array($court['listing_status'], ['Active', 'Pending Approval'], true)) {
        throw new OwnerError('An Admin must reinstate this facility before its schedule can change.', 409);
    }
    if ($action === 'save_weekly_hours') {
        $weekly = ownerReadWeekly($_POST['weekly'] ?? null);
        $db->execute_query('DELETE FROM court_weekly_hours WHERE court_id = ?', [$courtId]);
        foreach ($weekly as $day => $window) {
            if ($window !== null) {
                $db->execute_query('INSERT INTO court_weekly_hours (court_id, weekday, opens_minute, closes_minute)
                    VALUES (?, ?, ?, ?)', [$courtId, $day, ...$window]);
            }
        }
        $db->execute_query('UPDATE courts SET weekly_hours_configured = 1 WHERE court_id = ?', [$courtId]);
        $court['weekly_hours_configured'] = 1;
        $details = ['weekly' => $weekly];
    } else {
        $day = ownerManilaDate(postString('local_date'), 'Y-m-d')->format('Y-m-d');
        $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
        if ($day < $today->format('Y-m-d')) {
            throw new OwnerError('Choose today or a future date.', 400);
        }
        $details = ['date' => $day];
        if ($action === 'remove_date_hours') {
            if (!$court['weekly_hours_configured']) {
                throw new OwnerError('Save weekly hours before removing an override.', 409);
            }
            $db->execute_query('DELETE FROM court_date_hours WHERE court_id = ? AND local_date = ?', [$courtId, $day]);
        } else {
            [$open, $close] = ownerWindow(postString('opens'), postString('closes')) ?? [null, null];
            $db->execute_query('INSERT INTO court_date_hours (court_id, local_date, opens_minute, closes_minute)
                VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE opens_minute = ?, closes_minute = ?',
                [$courtId, $day, $open, $close, $open, $close]);
            $details['hours'] = [$open, $close];
        }
    }

    $counts = ownerGenerateCalendar($db, $court);
    ownerAudit($db, $ownerId, $action, 'court', $courtId, $details + $counts);
    return ['facility' => (int) $court['facility_id'], 'court' => $courtId, 'message' =>
        "Calendar saved. Added {$counts['added']} slots and left {$counts['held']} booked slots unchanged."];
}

function ownerCalendarHours(array $court, array $weekly, array $dates, DateTimeImmutable $day): ?array
{
    $date = $day->format('Y-m-d');
    if (isset($dates[$date])) {
        return $dates[$date];
    }
    // Preserve existing schedules on days without policy for a legacy court.
    if (!$court['weekly_hours_configured']) {
        return null;
    }
    return $weekly[(int) $day->format('N')] ?? ['opens_minute' => null, 'closes_minute' => null];
}

// Called only after locking the facility and court rows in the surrounding transaction.
function ownerGenerateCalendar(mysqli $db, array $court): array
{
    $total = ['added' => 0, 'held' => 0, 'changed' => 0];
    if ($court['court_status'] !== 'Active' || !in_array($court['listing_status'], ['Active', 'Pending Approval'], true)) {
        return $total;
    }
    $courtId = (int) $court['court_id'];
    $localNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
    $today = $localNow->setTime(0, 0);
    $future = $today->modify('+30 days');
    $dayKey = $today->format('Y-m-d');
    $weekly = array_column(ownerRows($db, 'SELECT weekday, opens_minute, closes_minute FROM court_weekly_hours WHERE court_id = ?', [$courtId]),
        null, 'weekday');
    $dates = array_column(ownerRows($db, 'SELECT local_date, opens_minute, closes_minute FROM court_date_hours
        WHERE court_id = ? AND local_date >= ? AND local_date < ?', [$courtId, $dayKey, $future->format('Y-m-d')]), null, 'local_date');
    $rows = ownerRows($db, 'SELECT s.schedule_id, s.start_time, s.end_time, s.calendar_closed,
        EXISTS (SELECT 1 FROM reservations r WHERE r.active_schedule_id = s.schedule_id) AS held
        FROM court_schedules s WHERE s.court_id = ? AND s.start_time >= ? AND s.start_time < ?
        ORDER BY s.start_time FOR UPDATE OF s',
        [$courtId, ownerUtc($today->modify('-1 hour')), ownerUtc($future->modify('+1 hour'))]);
    $byStart = array_column($rows, null, 'start_time');
    $now = ownerUtc($localNow);
    $wanted = [];
    $policyDays = [];
    for ($day = $today; $day < $future; $day = $day->modify('+1 day')) {
        $window = ownerCalendarHours($court, $weekly, $dates, $day);
        if ($window === null) {
            continue;
        }
        $policyDays[$day->format('Y-m-d')] = true;
        if ($window['opens_minute'] === null) {
            continue;
        }
        for ($minute = (int) $window['opens_minute']; $minute < (int) $window['closes_minute']; $minute += 60) {
            $start = ownerUtc($day->modify("+$minute minutes"));
            if ($start > $now) {
                $wanted[$start] = ownerUtc($day->modify('+' . ($minute + 60) . ' minutes'));
            }
        }
    }
    $closedByPolicy = [];
    foreach ($rows as $slot) {
        $start = $slot['start_time'];
        $localDate = (new DateTimeImmutable($start, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d');
        if ($start <= $now || !isset($policyDays[$localDate])) {
            continue;
        }
        if ($slot['held']) {
            ++$total['held'];
            continue;
        }
        $closed = !isset($wanted[$start]);
        if ($closed) {
            $closedByPolicy[$start] = true;
        }
        if ($closed !== (bool) $slot['calendar_closed']) {
            $db->execute_query('UPDATE court_schedules SET calendar_closed = ? WHERE schedule_id = ?', [(int) $closed, (int) $slot['schedule_id']]);
            ++$total['changed'];
        }
    }
    foreach ($wanted as $start => $end) {
        if (isset($byStart[$start])) {
            continue;
        }
        // An unavailable legacy slot may remain in history beside the new grid.
        foreach ($rows as $slot) {
            if ($slot['start_time'] >= $end) {
                break;
            }
            if ($slot['end_time'] > $start && !isset($closedByPolicy[$slot['start_time']])) {
                continue 2;
            }
        }
        $db->execute_query('INSERT INTO court_schedules (court_id, start_time, end_time, schedule_status)
            VALUES (?, ?, ?, \'Available\')', [$courtId, $start, $end]);
        ++$total['added'];
    }
    return $total;
}
