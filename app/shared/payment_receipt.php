<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/private_storage.php';
denyDirectAccess(__FILE__);

final class PaymentReceiptError extends RuntimeException {}

function paymentReceiptRow(mysqli $db, int $id, int $user, string $role, bool $byPaymentId = false): array
{
    $hasDemo = (bool) $db->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='paymongo_demo_checkouts' AND COLUMN_NAME='paid_at'")->fetch_assoc();
    $demoFields = $hasDemo ? 'd.paid_at AS demo_paid_at, d.payment_method AS demo_method, d.payment_id AS provider_reference'
        : 'NULL AS demo_paid_at, NULL AS demo_method, NULL AS provider_reference';
    $demoJoin = $hasDemo ? 'LEFT JOIN paymongo_demo_checkouts d ON d.reservation_id=r.reservation_id' : '';
    $scope = match ($role) {
        'player' => 'r.player_id=?',
        'owner' => "EXISTS (SELECT 1 FROM facility_owners a WHERE a.facility_id=c.facility_id
                     AND a.owner_id=? AND a.assignment_status='Active')",
    };
    $lookup = $byPaymentId ? 'p.payment_id' : 'r.reservation_id';
    $row = $db->execute_query("SELECT r.booking_reference, r.agreed_amount, r.deposit_amount_snapshot,
            u.fullname AS player_name, c.court_name, f.facility_name, s.start_time, s.end_time,
            p.payment_status, p.payment_method, p.amount AS payment_amount, p.verified_at, p.submitted_at,
            p.created_at AS payment_created_at, p.receipt_path, $demoFields
        FROM reservations r
        JOIN users u ON u.id=r.player_id
        JOIN court_schedules s ON s.schedule_id=r.schedule_id
        JOIN courts c ON c.court_id=s.court_id
        JOIN facilities f ON f.facility_id=c.facility_id
        LEFT JOIN payments p ON p.reservation_id=r.reservation_id
        $demoJoin
        WHERE $lookup=? AND $scope", [$id, $user])->fetch_assoc();
    if (!$row || !paymentReceiptAvailable($row['payment_status'], (bool) $row['receipt_path'], $row['demo_paid_at'])) {
        throw new PaymentReceiptError('Receipt not found.', 404);
    }
    return $row;
}

function paymentReceiptAvailable(?string $status, bool $hasProof, ?string $testPaidAt): bool
{
    return $testPaidAt !== null || $hasProof || in_array($status, ['Paid', 'Refund Pending', 'Refunded'], true);
}

function sendPaymentReceipt(array $row, bool $download, bool $original): void
{
    $reference = preg_replace('/[^a-zA-Z0-9-]/', '', (string) $row['booking_reference']) ?: 'reservation';
    $disposition = $download ? 'attachment' : 'inline';
    if ($original) {
        $key = (string) $row['receipt_path'];
        if (!str_starts_with($key, 'payment-receipts/')) {
            throw new PaymentReceiptError('Uploaded payment proof not found.', 404);
        }
        $file = privateStoredFile($key);
        header('Content-Type: ' . $file['mime']);
        header('Content-Disposition: attachment; filename="payment-proof-' . $reference . '.' . pathinfo($file['path'], PATHINFO_EXTENSION) . '"');
        header('Content-Length: ' . (string) filesize($file['path']));
        readfile($file['path']);
        return;
    }
    $pdf = renderPaymentReceiptPdf($row);
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . $disposition . '; filename="receipt-' . $reference . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
}

function renderPaymentReceiptPdf(array $row): string
{
    $test = $row['demo_paid_at'] !== null;
    $status = $test ? 'Paid (Test)' : ($row['payment_status'] ?? 'Unverified');
    $paid = $test || $status === 'Paid';
    $title = $paid ? 'Payment receipt' : 'Payment record';
    $method = ($test ? $row['demo_method'] : $row['payment_method']) ?: 'Unavailable';
    $amount = $test ? $row['deposit_amount_snapshot'] : $row['payment_amount'];
    $total = $row['agreed_amount'];
    $recordedAt = $test ? $row['demo_paid_at'] : ($row['verified_at'] ?? $row['submitted_at'] ?? $row['payment_created_at']);
    $manila = static fn (string $date) => (new DateTimeImmutable($date, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Asia/Manila'));
    $start = $manila($row['start_time']);
    $end = $manila($row['end_time']);
    $schedule = $start->format('M j, Y, g:i A') . ' - '
        . $end->format($start->format('Y-m-d') === $end->format('Y-m-d') ? 'g:i A' : 'M j, Y, g:i A');
    $money = static fn (?string $amount): string => $amount === null ? 'Unavailable' : 'PHP ' . number_format((float) $amount, 2);

    $stream = '';
    $text = static function (string $value, int $x, int $y, int $size = 11, bool $bold = false, string $color = '0.09 0.19 0.15') use (&$stream): void {
        $bytes = mb_convert_encoding($value, 'Windows-1252', 'UTF-8');
        $font = $bold ? 'F2' : 'F1';
        $stream .= "BT /$font $size Tf $color rg $x $y Td <" . bin2hex($bytes) . "> Tj ET\n";
    };
    $rect = static function (int $x, int $y, int $w, int $h, string $color) use (&$stream): void {
        $stream .= "$color rg $x $y $w $h re f\n";
    };
    // Helvetica advance widths for printable ASCII. Other WinAnsi glyphs use a conservative width.
    $widths = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];
    $field = static function (string $label, string $value, int $x, int $y, int $width) use ($text, $widths): int {
        $text($label, $x, $y, 9, true, '0.28 0.37 0.33');
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?: 'Unavailable';
        $bytes = mb_convert_encoding($value, 'Windows-1252', 'UTF-8');
        $line = 0;
        while ($bytes !== '') {
            $points = 0;
            $lastSpace = 0;
            $length = strlen($bytes);
            for ($end = 0; $end < $length; ++$end) {
                $points += ($widths[ord($bytes[$end]) - 32] ?? 1000) * 11;
                if ($points > $width * 1000) {
                    $end = $lastSpace ?: $end;
                    break;
                }
                if ($bytes[$end] === ' ') {
                    $lastSpace = $end + 1;
                }
            }
            $text(mb_convert_encoding(rtrim(substr($bytes, 0, $end)), 'UTF-8', 'Windows-1252'), $x, $y - 17 - $line * 14);
            $bytes = ltrim(substr($bytes, $end));
            ++$line;
        }
        return $y - 33 - ($line - 1) * 14;
    };

    $rect(0, 710, 595, 132, '0.047 0.22 0.16');
    $text('PickleReserve', 45, 801, 14, true, '1 1 1');
    $text($title, 45, 759, 29, true, '1 1 1');
    $text('Court reservation', 46, 733, 12, false, '0.83 0.92 0.87');
    $field('RESERVATION REFERENCE', $row['booking_reference'], 45, 679, 245);
    $field('PAYMENT STATUS', $status, 337, 679, 210);

    $rect(45, 626, 505, 1, '0.87 0.91 0.88');
    $text('Reservation details', 45, 601, 15, true);
    $y = min($field('FACILITY', $row['facility_name'], 45, 575, 245),
        $field('COURT', $row['court_name'], 316, 575, 229)) - 10;
    $y = min($field('PLAYER', $row['player_name'], 45, $y, 245),
        $field('SCHEDULE (MANILA)', $schedule, 316, $y, 229)) - 10;

    $text('Payment details', 45, $y, 15, true);
    $y = min($field('PAYMENT METHOD', $method, 45, $y - 27, 245),
        $field($paid ? 'RECORDED AT (MANILA)' : 'PAYMENT RECORD DATE (MANILA)',
            $recordedAt ? $manila($recordedAt)->format('M j, Y, g:i A') : 'Unavailable', 316, $y - 27, 229)) - 9;
    if ($test && !empty($row['provider_reference'])) {
        $y = $field('PAYMENT REFERENCE', $row['provider_reference'], 45, $y, 505) - 9;
    }

    $rect(45, $y - 87, 505, 96, '0.94 0.97 0.95');
    $text($paid ? 'AMOUNT PAID' : 'AMOUNT RECORDED', 60, $y - 14, 9, true);
    $text($money($amount), 60, $y - 41, 21, true);
    $text('Reservation total  ' . $money($total), 316, $y - 22);
    if ($paid && $total !== null && $amount !== null) {
        $text('Remaining balance  ' . $money(number_format(max(0, (float) $total - (float) $amount), 2, '.', '')), 316, $y - 43);
    }
    if ($test || !$paid) {
        $text($test ? 'Test transaction. No money was charged.' : 'This record reflects the payment status shown above.', 60, $y - 69, 10);
    }
    $rect(45, 51, 505, 1, '0.87 0.91 0.88');
    $text('Generated by PickleReserve', 45, 33, 9, false, '0.28 0.37 0.33');

    // Base PDF fonts keep receipt generation independent of browsers and server font packages.
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> >>',
        '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n$object\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 7\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    return $pdf . "trailer\n<< /Size 7 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}
