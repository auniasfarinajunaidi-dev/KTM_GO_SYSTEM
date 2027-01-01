<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/databases.php';

$input = json_decode(file_get_contents('php://input'), true);
$msg   = trim($input['message'] ?? '');

if ($msg === '') {
    echo json_encode(['reply' => 'Please type your question, for example: **Schedule KL Sentral to Butterworth** or **Check my tickets**.']);
    exit();
}

$q = strtolower($msg);
$user_id = isset($_SESSION['users_id']) ? intval($_SESSION['users_id']) : 0;

// 1. Check user bookings (My Bookings)
if (strpos($q, 'ticket') !== false || strpos($q, 'booking') !== false || strpos($q, 'reservation') !== false) {
    if ($user_id <= 0) {
        echo json_encode([
            'reply' => "You are not signed in yet. Please [Login](pages/login.php) first to check your booking status."
        ]);
        exit();
    }

    $stmt = $conn->prepare("
        SELECT b.bookings_id, b.bookings_status, b.bookings_total_price, b.bookings_quantity,
               t.trains_name, dep.stations_code AS origin_code, arr.stations_code AS dest_code,
               s.schedules_departure_time
        FROM bookings b
        LEFT JOIN schedules s ON b.bookings_schedule_id = s.schedules_id
        LEFT JOIN trains t ON s.schedules_train_id = t.trains_id
        LEFT JOIN stations dep ON s.schedules_departure_station = dep.stations_id
        LEFT JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
        WHERE b.bookings_user_id = ?
        ORDER BY b.bookings_id DESC
        LIMIT 3
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res && $res->num_rows > 0) {
        $lines = ["Here are your **3 most recent bookings**:\n"];
        while ($row = $res->fetch_assoc()) {
            $ref  = '#KTM-' . str_pad($row['bookings_id'], 5, '0', STR_PAD_LEFT);
            $dt   = !empty($row['schedules_departure_time']) ? date('d M Y, h:i A', strtotime($row['schedules_departure_time'])) : '-';
            $stat = strtoupper(str_replace('_', ' ', $row['bookings_status']));
            $lines[] = "• **{$ref}** — {$row['trains_name']} ({$row['origin_code']} → {$row['dest_code']})\n  Date: {$dt} | Status: **{$stat}** | RM " . number_format(floatval($row['bookings_total_price']), 2);
        }
        $lines[] = "\nView all bookings & download your e-ticket in [My Bookings](pages/my_bookings.php).";
        echo json_encode(['reply' => implode("\n", $lines)]);
    } else {
        echo json_encode([
            'reply' => "You don't have any bookings yet. Start searching for trains on [Book Ticket](pages/booking.php)."
        ]);
    }
    $stmt->close();
    exit();
}

// 2. Promo & RailPoints Vouchers
if (strpos($q, 'promo') !== false || strpos($q, 'discount') !== false || strpos($q, 'voucher') !== false || strpos($q, 'reward') !== false || strpos($q, 'points') !== false || strpos($q, 'code') !== false) {
    echo json_encode([
        'reply' => "Discounts on **KTM GO** can be redeemed using **RailPoints** or the weekly **Spin Wheel**.\n\n"
                 . "• Earn points every time you purchase a ticket.\n"
                 . "• Redeem discount vouchers on the [Rewards](pages/rewards.php) page.\n"
                 . "• Apply your active voucher code during payment at **Checkout**."
    ]);
    exit();
}

// 3. Refund Policy
if (strpos($q, 'refund') !== false || strpos($q, 'cancel') !== false) {
    echo json_encode([
        'reply' => "**Cancellation & Refund Policy:**\n\n"
                 . "• You can request a refund for any **Confirmed** ticket via [My Bookings](pages/my_bookings.php).\n"
                 . "• All refund requests will be reviewed and approved by a **KTM GO Administrator**."
    ]);
    exit();
}

// 4. Lost & Found
if (strpos($q, 'lost') !== false || strpos($q, 'found') !== false || strpos($q, 'item') !== false || strpos($q, 'bag') !== false) {
    echo json_encode([
        'reply' => "If you lost an item on a train or at a station, please submit a report or browse recovered items on our [Lost & Found](pages/lost_found.php) page."
    ]);
    exit();
}

// 5. Check Train Schedules & Fares
if (strpos($q, 'schedule') !== false || strpos($q, 'fare') !== false || strpos($q, 'price') !== false || strpos($q, 'train') !== false || strpos($q, 'time') !== false) {
    $st_res = $conn->query("SELECT stations_id, stations_name, stations_code FROM stations WHERE stations_status = 'active'");
    $matched = [];
    if ($st_res) {
        while ($st = $st_res->fetch_assoc()) {
            $name_l = strtolower($st['stations_name']);
            $code_l = strtolower($st['stations_code']);
            if (strpos($q, $name_l) !== false || strpos($q, $code_l) !== false) {
                $matched[] = $st;
            }
        }
    }

    if (count($matched) >= 2) {
        $o_id = intval($matched[0]['stations_id']);
        $d_id = intval($matched[1]['stations_id']);

        $stmt = $conn->prepare("
            SELECT s.schedules_departure_time, s.schedules_arrival_time, s.schedules_ticket_price,
                   t.trains_name, dep.stations_code AS origin_code, arr.stations_code AS dest_code
            FROM schedules s
            INNER JOIN trains t ON s.schedules_train_id = t.trains_id
            INNER JOIN stations dep ON s.schedules_departure_station = dep.stations_id
            INNER JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
            WHERE s.schedules_departure_station = ? AND s.schedules_arrival_station = ?
              AND s.schedules_status = 'available'
            ORDER BY s.schedules_departure_time ASC
            LIMIT 5
        ");
        $stmt->bind_param("ii", $o_id, $d_id);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($res && $res->num_rows > 0) {
            $lines = ["Available schedules for **{$matched[0]['stations_name']} → {$matched[1]['stations_name']}**:\n"];
            while ($sc = $res->fetch_assoc()) {
                $dep_t = date('d M Y, h:i A', strtotime($sc['schedules_departure_time']));
                $fare  = number_format(floatval($sc['schedules_ticket_price']), 2);
                $lines[] = "• **{$sc['trains_name']}** — {$dep_t} (**RM {$fare}**)";
            }
            $lines[] = "\nBook your seats directly on [Book Ticket](pages/booking.php).";
            echo json_encode(['reply' => implode("\n", $lines)]);
        } else {
            echo json_encode([
                'reply' => "No schedules are currently available for **{$matched[0]['stations_name']} → {$matched[1]['stations_name']}**. You can explore other routes on [Book Ticket](pages/booking.php)."
            ]);
        }
        $stmt->close();
        exit();
    }

    // Fallback: Show upcoming available schedules
    $res = $conn->query("
        SELECT s.schedules_departure_time, s.schedules_ticket_price,
               t.trains_name, dep.stations_code AS origin_code, arr.stations_code AS dest_code
        FROM schedules s
        INNER JOIN trains t ON s.schedules_train_id = t.trains_id
        INNER JOIN stations dep ON s.schedules_departure_station = dep.stations_id
        INNER JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
        WHERE s.schedules_status = 'available'
        ORDER BY s.schedules_departure_time ASC
        LIMIT 4
    ");
    $lines = ["Here are some **upcoming available train schedules**:\n"];
    if ($res && $res->num_rows > 0) {
        while ($sc = $res->fetch_assoc()) {
            $dep_t = date('d M Y, h:i A', strtotime($sc['schedules_departure_time']));
            $fare  = number_format(floatval($sc['schedules_ticket_price']), 2);
            $lines[] = "• **{$sc['trains_name']}** ({$sc['origin_code']} → {$sc['dest_code']}) — {$dep_t} (**RM {$fare}**)";
        }
    } else {
        $lines[] = "No schedules are currently available.";
    }
    $lines[] = "\nFor full search options, visit [Book Ticket](pages/booking.php).";
    echo json_encode(['reply' => implode("\n", $lines)]);
    exit();
}

// Default fallback reply
echo json_encode([
    'reply' => "I'm sorry, I didn't quite catch that. You can ask me about:\n\n"
             . "• **Schedule KL Sentral to Butterworth**\n"
             . "• **Check my tickets**\n"
             . "• **Vouchers & RailPoints**\n"
             . "• **Refund policy**\n"
             . "• **Lost & Found**\n\n"
             . "Or head straight to [Book Ticket](pages/booking.php)."
]);
?>