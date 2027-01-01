<?php
session_start();
require_once __DIR__ . '/../config/databases.php';

// Security check: Only allow logged-in users
if (!isset($_SESSION['users_id'])) {
    header("Location: login.php");
    exit();
}

$user_id    = intval($_SESSION['users_id']);
$user_role  = $_SESSION['users_role'] ?? 'user';
$booking_id = isset($_GET['booking_id']) ? intval($_GET['booking_id']) : 0;

if ($booking_id <= 0) {
    die("Invalid booking reference.");
}

// Fetch booking details (admins can view any ticket; users can only view their own)
if ($user_role === 'admin') {
    $stmt = $conn->prepare("
        SELECT b.*,
               u.users_full_name, u.users_email,
               t.trains_name, t.trains_type,
               dep.stations_name AS origin_name, dep.stations_code AS origin_code,
               arr.stations_name AS dest_name, arr.stations_code AS dest_code,
               s.schedules_departure_time, s.schedules_arrival_time,
               p.payments_transaction_id, p.payments_method, p.payments_status
        FROM bookings b
        LEFT JOIN users u ON b.bookings_user_id = u.users_id
        LEFT JOIN schedules s ON b.bookings_schedule_id = s.schedules_id
        LEFT JOIN trains t ON s.schedules_train_id = t.trains_id
        LEFT JOIN stations dep ON s.schedules_departure_station = dep.stations_id
        LEFT JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
        LEFT JOIN payments p ON p.payments_booking_id = b.bookings_id
        WHERE b.bookings_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $booking_id);
} else {
    $stmt = $conn->prepare("
        SELECT b.*,
               u.users_full_name, u.users_email,
               t.trains_name, t.trains_type,
               dep.stations_name AS origin_name, dep.stations_code AS origin_code,
               arr.stations_name AS dest_name, arr.stations_code AS dest_code,
               s.schedules_departure_time, s.schedules_arrival_time,
               p.payments_transaction_id, p.payments_method, p.payments_status
        FROM bookings b
        LEFT JOIN users u ON b.bookings_user_id = u.users_id
        LEFT JOIN schedules s ON b.bookings_schedule_id = s.schedules_id
        LEFT JOIN trains t ON s.schedules_train_id = t.trains_id
        LEFT JOIN stations dep ON s.schedules_departure_station = dep.stations_id
        LEFT JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
        LEFT JOIN payments p ON p.payments_booking_id = b.bookings_id
        WHERE b.bookings_id = ? AND b.bookings_user_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("ii", $booking_id, $user_id);
}

$stmt->execute();
$res = $stmt->get_result();

if (!$res || $res->num_rows !== 1) {
    $stmt->close();
    die("E-ticket not found or access denied.");
}

$bk = $res->fetch_assoc();
$stmt->close();

// Fetch passenger & seat details from booking_passengers
$passengers = [];
$px_stmt = $conn->prepare("SELECT bp_seat_number, bp_passenger_name, bp_passenger_ic FROM booking_passengers WHERE bp_booking_id = ? ORDER BY bp_seat_number ASC");
if ($px_stmt) {
    $px_stmt->bind_param("i", $booking_id);
    $px_stmt->execute();
    $px_res = $px_stmt->get_result();
    if ($px_res) {
        while ($px = $px_res->fetch_assoc()) {
            $passengers[] = $px;
        }
    }
    $px_stmt->close();
}

// Helper: Escape PDF text strings safely
function pdfEsc($str) {
    $clean = preg_replace('/[^\x20-\x7E]/', '?', (string)$str);
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
}

// Prepare ticket fields
$ref_code  = 'KTM-' . str_pad($bk['bookings_id'], 5, '0', STR_PAD_LEFT);
$status    = strtoupper(str_replace('_', ' ', $bk['bookings_status'] ?? 'PENDING'));
$train     = ($bk['trains_name'] ?? 'Train') . (!empty($bk['trains_type']) ? ' (' . $bk['trains_type'] . ')' : '');
$origin    = ($bk['origin_name'] ?? '-') . ' (' . ($bk['origin_code'] ?? '-') . ')';
$dest      = ($bk['dest_name'] ?? '-') . ' (' . ($bk['dest_code'] ?? '-') . ')';
$dep_time  = !empty($bk['schedules_departure_time']) ? date('d M Y, h:i A', strtotime($bk['schedules_departure_time'])) : '-';
$arr_time  = !empty($bk['schedules_arrival_time']) ? date('d M Y, h:i A', strtotime($bk['schedules_arrival_time'])) : '-';
$total_rm  = 'RM ' . number_format(floatval($bk['bookings_total_price']), 2);
$txn_id    = $bk['payments_transaction_id'] ?? 'N/A';
$pay_mthd  = strtoupper($bk['payments_method'] ?? '-');
$booked_by = $bk['users_full_name'] ?? 'Passenger';

// Clear any accidental output buffering
while (ob_get_level() > 0) {
    ob_end_clean();
}

// Build PDF content stream (A4 Portrait: 595 x 842 pt)
$y = 780;
$stream  = "0.06 0.12 0.36 rg 40 725 515 78 re f\n";
$stream .= "0.96 0.62 0.04 rg 40 721 515 4 re f\n";

$stream .= "BT\n";
$stream .= "1 1 1 rg /F2 20 Tf 56 765 Td (KTM GO - OFFICIAL E-TICKET) Tj\n";
$stream .= "/F1 10 Tf 0 -18 Td (Railway Ticketing & Operations Portal | Boarding Pass) Tj\n";
$stream .= "0.06 0.12 0.36 rg /F2 12 Tf 345 12 Td (" . pdfEsc('REF: ' . $ref_code) . ") Tj\n";
$stream .= "ET\n";

// White header box fallback for Ref on right
$stream .= "BT\n";
$stream .= "1 1 1 rg /F2 12 Tf 420 765 Td (" . pdfEsc($ref_code) . ") Tj\n";
$stream .= "0.96 0.85 0.55 rg /F1 9 Tf 420 749 Td (" . pdfEsc('STATUS: ' . $status) . ") Tj\n";
$stream .= "ET\n";

$y = 695;
$stream .= "0.1 0.12 0.16 rg\n";
$stream .= "BT\n/F2 11 Tf 45 $y Td (JOURNEY DETAILS) Tj\nET\n";
$y -= 8;
$stream .= "0.8 0.84 0.88 RG 0.8 w 45 $y m 550 $y l S\n";
$y -= 20;

$details = [
    ['Train Service', $train],
    ['From (Origin)', $origin],
    ['To (Destination)', $dest],
    ['Departure', $dep_time],
    ['Arrival', $arr_time],
    ['Account Holder', $booked_by],
    ['Total Passengers', intval($bk['bookings_quantity']) . ' passenger(s)'],
    ['Total Fare Paid', $total_rm],
    ['Payment Method', $pay_mthd],
    ['Transaction ID', $txn_id],
];

foreach ($details as $pair) {
    $stream .= "BT\n";
    $stream .= "0.39 0.45 0.55 rg /F2 9.5 Tf 45 $y Td (" . pdfEsc($pair[0]) . ":) Tj\n";
    $stream .= "0.06 0.09 0.16 rg /F1 9.5 Tf 175 $y Td (" . pdfEsc($pair[1]) . ") Tj\n";
    $stream .= "ET\n";
    $y -= 18;
}

// Passenger & Seat Assignment Table
$y -= 16;
$stream .= "BT\n0.06 0.12 0.36 rg /F2 11 Tf 45 $y Td (PASSENGER & SEAT ASSIGNMENTS) Tj\nET\n";
$y -= 8;
$stream .= "0.8 0.84 0.88 RG 0.8 w 45 $y m 550 $y l S\n";
$y -= 16;

$stream .= "BT\n/F3 8.5 Tf 0.3 0.35 0.45 rg 45 $y Td (" . pdfEsc(sprintf("%-10s %-32s %-20s", "SEAT NO", "PASSENGER NAME", "IC / PASSPORT")) . ") Tj\nET\n";
$y -= 6;
$stream .= "0.85 0.88 0.92 RG 0.5 w 45 $y m 550 $y l S\n";
$y -= 15;

if (count($passengers) > 0) {
    foreach ($passengers as $p) {
        if ($y < 90) break;
        $seat = $p['bp_seat_number'] ?? '-';
        $name = substr($p['bp_passenger_name'] ?? 'Passenger', 0, 30);
        $ic   = !empty($p['bp_passenger_ic']) ? $p['bp_passenger_ic'] : '-';
        $line = sprintf("%-10s %-32s %-20s", $seat, $name, $ic);
        $stream .= "BT\n/F3 9 Tf 0.06 0.09 0.16 rg 45 $y Td (" . pdfEsc($line) . ") Tj\nET\n";
        $y -= 16;
    }
} else {
    $stream .= "BT\n/F1 9 Tf 0.39 0.45 0.55 rg 45 $y Td (No individual seat records found for this booking.) Tj\nET\n";
    $y -= 16;
}

// Footer Note
$stream .= "0.8 0.84 0.88 RG 0.6 w 45 72 m 550 72 l S\n";
$stream .= "BT\n";
$stream .= "0.39 0.45 0.55 rg /F1 8 Tf 45 58 Td (Please arrive at the station at least 30 minutes before departure with a valid ID matching this e-ticket.) Tj\n";
$stream .= "0.39 0.45 0.55 rg /F1 8 Tf 45 45 Td (Generated by KTM GO Railway Ticketing & Operations Portal on " . pdfEsc(date('d M Y, h:i A')) . ") Tj\n";
$stream .= "ET\n";

// Assemble minimal PDF 1.4 document
$objects = [
    1 => "<< /Type /Catalog /Pages 2 0 R >>",
    2 => "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
    3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R /F3 6 0 R >> >> /Contents 7 0 R >>",
    4 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
    5 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>",
    6 => "<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>",
    7 => "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream",
];

$pdf = "%PDF-1.4\n";
$offsets = [0];
foreach ($objects as $id => $body) {
    $offsets[$id] = strlen($pdf);
    $pdf .= "$id 0 obj\n$body\nendobj\n";
}
$xref_pos = strlen($pdf);
$pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
for ($i = 1; $i <= count($objects); $i++) {
    $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
}
$pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref_pos\n%%EOF";

$filename = 'KTM_GO_ETicket_' . $ref_code . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
header('Pragma: no-cache');
header('Expires: 0');
echo $pdf;
exit();
?>