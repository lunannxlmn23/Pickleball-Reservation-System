<?php

require_once __DIR__ . '/../../app/owner/schedule_calendar.php';
require_once __DIR__ . '/../../app/shared/reviews.php';
require_once __DIR__ . '/../../app/owner/settings.php';
requireRouteRole('owner', __FILE__, true);

runAuthPost(static function (): void {
    try {
        $ownerId = ownerSessionId();
        $db = ownerDb();
        ownerAccount($db, $ownerId);
        if (!is_string($_SESSION['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], postString('csrf_token'))) {
            throw new OwnerError('Invalid request token. Reload the dashboard and try again.', 403);
        }

        $action = postString('action');
        if (in_array($action, ['save_profile', 'change_password'], true)) {
            $fields = $action === 'save_profile' ? ['fullname','username','email'] :
                ['current_password','new_password','confirm_password'];
            if (array_diff(array_keys($_POST), ['action','csrf_token',...$fields]) || $_FILES) {
                throw new OwnerError('Unexpected account request fields.', 400);
            }
            $db->begin_transaction();
            try {
                $message = ownerSaveAccount($db, $ownerId, $action);
                if ($action === 'change_password' && !session_regenerate_id(true)) {
                    throw new OwnerError('The session could not be refreshed.', 503);
                }
                $db->commit();
            } catch (Throwable $error) {
                $db->rollback();
                throw $error;
            }
            if ($action === 'save_profile') $_SESSION['fullname'] = trim(postString('fullname'));
            $_SESSION['owner_notice'] = $message;
            if (!str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
                header('Location: dashboard.php?view=settings', true, 303);
                return;
            }
            authResponse(200, true, $message, ['redirect'=>'dashboard.php?view=settings']);
        }
        if (in_array($action, ['reply_to_review', 'report_review'], true)) {
            $id = ownerInteger($_POST['review_id'] ?? null);
            if ($id === null || $_FILES || array_diff(array_keys($_POST), ['action', 'csrf_token', 'review_id', 'text'])) {
                throw new ReviewError('Choose a valid review.', 400);
            }
            $reply = $action === 'reply_to_review';
            $text = reviewText('text', $reply ? 1000 : 500, $reply ? 'a reply' : 'a reason');
            $db->begin_transaction();
            try {
                $facility = ownerReviewAction($db, $ownerId, $id, $action, $text);
                ownerAudit($db, $ownerId, $action, 'review', $id, ['facility_id' => $facility]);
                $db->commit();
            } catch (Throwable $error) {
                $db->rollback();
                throw $error;
            }
            $message = $reply ? 'Reply posted.' : 'Review reported to Admin.';
            $_SESSION['owner_notice'] = $message;
            $redirect = 'dashboard.php?view=reviews&facility=' . $facility;
            if (!str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
                header_remove('Content-Type');
                header('Location: ' . $redirect, true, 303);
                return;
            }
            authResponse(200, true, $message, ['redirect' => $redirect]);
        }
        $fields = match ($action) {
            'create_schedule' => ['court_id', 'start'],
            'block_schedule' => ['schedule_id', 'reason'],
            'reopen_schedule' => ['schedule_id'],
            'confirm_reservation' => ['reservation_id'],
            'reject_reservation' => ['reservation_id', 'reason'],
            'cancel_reservation' => ['reservation_id', 'reason', 'cancellation_category', 'misconduct_rule'],
            'check_in', 'mark_completed', 'mark_no_show' => ['reservation_id'],
            'verify_full_payment' => ['reservation_id', 'payment_reference', 'collected_on_site'],
            'record_refund' => ['reservation_id', 'refund_reference'],
            'create_first_court' => ['barangay_id', 'address', 'facility_type', 'court_name', 'hourly_rate', 'deposit_percent', 'court_status'],
            'create_court' => ['facility_id', 'court_name', 'hourly_rate', 'deposit_percent', 'court_status', 'barangay_id', 'address'],
            'edit_court' => ['court_id', 'court_name', 'hourly_rate', 'court_status', 'disable_mode', 'disable_reason', 'deposit_percent', 'remove_photo_ids', 'barangay_id', 'address'],
            'set_court_status' => ['court_id', 'court_status'],
            'delete_court' => ['court_id'],
            'save_weekly_hours' => ['court_id', 'weekly'],
            'save_date_hours' => ['court_id', 'local_date', 'opens', 'closes'],
            'remove_date_hours' => ['court_id', 'local_date'],
            'save_no_show_grace' => ['facility_id', 'grace_minutes'],
            'save_payment_instructions' => ['facility_id', 'instructions'],
            'save_facility_profile' => ['facility_id','facility_name','barangay_id','address','contact_number','description','booking_rules'],
            'publish_listing' => ['facility_id'],
            default => throw new OwnerError('This Owner action is unavailable.', 400),
        };
        $allowsCourtPhoto = in_array($action, ['create_first_court', 'create_court', 'edit_court'], true);
        $unexpectedFiles = $allowsCourtPhoto
            ? array_diff(array_keys($_FILES), ['court_photo', 'court_photos'])
            : array_keys($_FILES);
        if (array_diff(array_keys($_POST), ['action', 'csrf_token', ...$fields]) || $unexpectedFiles) {
            throw new OwnerError('Unexpected schedule request fields.', 400);
        }
        $id = ownerInteger($_POST[$fields[0]] ?? null);
        if ($id === null && $action !== 'create_first_court') {
            throw new OwnerError('Select a valid court or schedule.', 400);
        }
        $start = $action === 'create_schedule' ? ownerManilaDate(postString('start'), 'Y-m-d\TH:i') : null;
        $reasonLimit = $action === 'block_schedule' ? 255 : 1000;
        $reason = in_array('reason', $fields, true) ? trim(postString('reason')) : null;
        $category = postString('cancellation_category');
        $misconductRule = postString('misconduct_rule');
        if ($action === 'record_refund') {
            $reason = ownerText('refund_reference', 500);
        }
        if ($action === 'verify_full_payment') {
            if (postString('collected_on_site') !== '1') {
                throw new OwnerError('Confirm that the balance was collected at the facility.', 400);
            }
            $reason = ownerText('payment_reference', 500);
        }
        if ($reason !== null && ($reason === '' || !mb_check_encoding($reason, 'UTF-8')
            || mb_strlen($reason, 'UTF-8') > $reasonLimit
            || preg_match('/[\x00-\x1F\x7F]/', $reason))) {
            $label = match ($action) {
                'reject_reservation' => 'rejection',
                'cancel_reservation' => 'cancellation',
                default => 'block',
            };
            throw new OwnerError("Enter a $label reason of 1 to $reasonLimit characters.", 400);
        }

        $db->begin_transaction();
        try {
            $context = match ($action) {
                'create_first_court' => ownerCreateFirstCourt($db, $ownerId),
                'create_court', 'edit_court', 'set_court_status' => ownerSaveCourt($db, $ownerId, $action, $id),
                'delete_court' => ownerDeleteCourt($db, $ownerId, $id),
                'save_weekly_hours', 'save_date_hours', 'remove_date_hours' => ownerSaveCalendar($db, $ownerId, $action, $id),
                'save_no_show_grace' => ownerSaveGrace($db, $ownerId, $id),
                'save_payment_instructions' => ownerSavePaymentInstructions($db, $ownerId, $id),
                'save_facility_profile' => ownerSaveFacilityProfile($db, $ownerId, $id),
                'publish_listing' => ownerPublishListing($db, $ownerId, $id),
                'create_schedule', 'block_schedule', 'reopen_schedule' => ownerChangeSchedule($db, $ownerId, $action, $id, $start, $reason),
                default => ownerReservationChange($db, $ownerId, $action, $id, $reason, $category, $misconductRule),
            };
            $db->commit();
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }

        foreach ($context['deleted_photo_paths'] ?? [] as $photoPath) {
            ownerDeleteCourtPhotoFile($photoPath);
        }
        unset($context['deleted_photo_paths']);

        $message = match ($action) {
            'create_schedule' => 'Schedule created.',
            'block_schedule' => 'Schedule blocked.',
            'reopen_schedule' => 'Schedule reopened.',
            default => $context['message'],
        };
        $_SESSION['owner_notice'] = $message;
        unset($context['message']);
        $context['view'] = match ($action) {
            'record_refund' => 'refunds_due',
            'edit_court', 'set_court_status', 'delete_court' => 'courts',
            'create_first_court', 'create_court' => 'schedules',
            'save_no_show_grace', 'save_payment_instructions', 'save_facility_profile' => 'settings',
            'publish_listing' => 'settings',
            default => in_array('reservation_id', $fields, true) ? 'reservations' : 'schedules',
        };
        if (in_array($action, ['create_first_court', 'create_court'], true)) {
            $context['mode'] = 'add';
        }
        if ($action === 'verify_full_payment') {
            $context['reservation'] = $id;
        }
        if ($action === 'save_facility_profile') {
            $context['tab'] = 'facility';
        }
        $redirect = 'dashboard.php?' . http_build_query($context);
        if (!str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            header_remove('Content-Type');
            header('Location: ' . $redirect, true, 303);
            return;
        }
        authResponse(200, true, $message, ['redirect' => $redirect]);
    } catch (OwnerError|ReviewError $error) {
        authResponse($error->getCode(), false, $error->getMessage());
    } catch (mysqli_sql_exception $error) {
        if (in_array($error->getCode(), [1062, 1205, 1213], true)) {
            authResponse(409, false, 'The schedule conflicts with another request. Reload and try again.');
        }
        throw $error;
    }
});
