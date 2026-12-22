<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once '../config/databases.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['reply' => 'Invalid request method.']);
    exit();
}

$raw_input = file_get_contents('php://input');
$data      = json_decode($raw_input, true);
$msg       = trim($data['message'] ?? '');

if ($msg === '') {
    echo json_encode(['reply' => 'Sila taip soalan anda / Please type your question.']);
    exit();
}

$msg_lower = mb_strtolower($msg, 'UTF-8');
$is_logged_in = isset($_SESSION['users_id']);
$user_id      = $is_logged_in ? intval($_SESSION['users_id']) : 0;
$user_name    = $_SESSION['users_full_name'] ?? ($_SESSION['users_username'] ?? 'Penumpang');

// 1. FETCH ALL ACTIVE STATIONS FROM DATABASE FOR SMART ROUTE MATCHING
$stations = [];
$st_res = $conn->query("SELECT stations_id, stations_name, stations_code, stations_location FROM stations WHERE stations_status = 'active'");
if ($st_res) {
    while ($row = $st_res->fetch_assoc()) {
        $stations[] = $row;
    }
}

// Detect which stations are mentioned in the user's message
$matched_stations = [];
foreach ($stations as $st) {
    $s_name = mb_strtolower($st['stations_name'], 'UTF-8');
    $s_code = mb_strtolower($st['stations_code'], 'UTF-8');
    $s_loc  = mb_strtolower($st['stations_location'] ?? '', 'UTF-8');

    // Match full name, code (whole word), or short city keywords
    $short_name = trim(str_replace(['sentral', 'station', 'stesen'], '', $s_name));
    $pos = false;

    if ($s_name !== '' && mb_strpos($msg_lower, $s_name) !== false) {
        $pos = mb_strpos($msg_lower, $s_name);
    } elseif ($short_name !== '' && mb_strlen($short_name) >= 3 && mb_strpos($msg_lower, $short_name) !== false) {
        $pos = mb_strpos($msg_lower, $short_name);
    } elseif ($s_loc !== '' && mb_strlen($s_loc) >= 3 && mb_strpos($msg_lower, $s_loc) !== false) {
        $pos = mb_strpos($msg_lower, $s_loc);
    } elseif ($s_code !== '' && preg_match('/\b' . preg_quote($s_code, '/') . '\b/i', $msg_lower, $m, PREG_OFFSET_CAPTURE)) {
        $pos = $m[0][1];
    }

    if ($pos !== false) {
        $matched_stations[] = [
            'pos'     => $pos,
            'station' => $st
        ];
    }
}

// Sort matched stations by order of appearance in user's sentence (Origin first, Destination second)
usort($matched_stations, function ($a, $b) {
    return $a['pos'] <=> $b['pos'];
});

// Remove duplicate station IDs
$unique_matched = [];
$seen_ids = [];
foreach ($matched_stations as $item) {
    $sid = intval($item['station']['stations_id']);
    if (!in_array($sid, $seen_ids)) {
        $seen_ids[] = $sid;
        $unique_matched[] = $item['station'];
    }
}

// =========================================================================
// INTENT A: LIVE SCHEDULE & FARE LOOKUP (When 1 or 2 stations are detected)
// =========================================================================
if (count($unique_matched) >= 1) {
    $origin = $unique_matched[0];
    $dest   = count($unique_matched) >= 2 ? $unique_matched[1] : null;

    if ($dest !== null) {
        $o_id = intval($origin['stations_id']);
        $d_id = intval($dest['stations_id']);
        $sql = "SELECT s.schedules_id, s.schedules_departure_time, s.schedules_arrival_time, s.schedules_ticket_price,
                       t.trains_name, t.trains_type, t.trains_capacity,
                       dep.stations_name AS origin_name, dep.stations_code AS origin_code,
                       arr.stations_name AS dest_name, arr.stations_code AS dest_code,
                       COALESCE((SELECT SUM(b.bookings_quantity) FROM bookings b WHERE b.bookings_schedule_id = s.schedules_id AND b.bookings_status = 'confirmed'), 0) AS booked_qty
                FROM schedules s
                INNER JOIN trains t ON s.schedules_train_id = t.trains_id
                INNER JOIN stations dep ON s.schedules_departure_station = dep.stations_id
                INNER JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
                WHERE s.schedules_status = 'available'
                  AND s.schedules_departure_station = $o_id
                  AND s.schedules_arrival_station = $d_id
                ORDER BY s.schedules_departure_time ASC LIMIT 5";
        $header_txt = "🚄 Jadual tren dari **{$origin['stations_name']} ({$origin['stations_code']})** ke **{$dest['stations_name']} ({$dest['stations_code']})**:\n\n";
    } else {
        $s_id = intval($origin['stations_id']);
        $sql = "SELECT s.schedules_id, s.schedules_departure_time, s.schedules_arrival_time, s.schedules_ticket_price,
                       t.trains_name, t.trains_type, t.trains_capacity,
                       dep.stations_name AS origin_name, dep.stations_code AS origin_code,
                       arr.stations_name AS dest_name, arr.stations_code AS dest_code,
                       COALESCE((SELECT SUM(b.bookings_quantity) FROM bookings b WHERE b.bookings_schedule_id = s.schedules_id AND b.bookings_status = 'confirmed'), 0) AS booked_qty
                FROM schedules s
                INNER JOIN trains t ON s.schedules_train_id = t.trains_id
                INNER JOIN stations dep ON s.schedules_departure_station = dep.stations_id
                INNER JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
                WHERE s.schedules_status = 'available'
                  AND (s.schedules_departure_station = $s_id OR s.schedules_arrival_station = $s_id)
                ORDER BY s.schedules_departure_time ASC LIMIT 5";
        $header_txt = "🚉 Jadual tren melibatkan stesen **{$origin['stations_name']} ({$origin['stations_code']})**:\n\n";
    }

    $sc_res = $conn->query($sql);
    if ($sc_res && $sc_res->num_rows > 0) {
        $reply = $header_txt;
        while ($sc = $sc_res->fetch_assoc()) {
            $dep_fmt = date('d M Y, h:i A', strtotime($sc['schedules_departure_time']));
            $price   = number_format(floatval($sc['schedules_ticket_price']), 2);
            $left    = max(0, intval($sc['trains_capacity']) - intval($sc['booked_qty']));
            $reply .= "• **{$sc['trains_name']}** ({$sc['trains_type']})\n";
            $reply .= "  Laluan: {$sc['origin_code']} ➔ {$sc['dest_code']}\n";
            $reply .= "  Berlepas: {$dep_fmt}\n";
            $reply .= "  Tambang: **RM {$price}** | Baki kerusi: {$left}\n\n";
        }
        $reply .= "👉 Klik [Semak & Tempah Tiket](pages/schedules.php) untuk memilih tempat duduk anda.";
        echo json_encode(['reply' => $reply]);
        exit();
    } else {
        $route_label = $dest ? "{$origin['stations_name']} ke {$dest['stations_name']}" : $origin['stations_name'];
        echo json_encode([
            'reply' => "Maaf, tiada jadual tren aktif ditemui buat masa ini untuk **{$route_label}**.\n\nAnda boleh lihat semua laluan tersedia di [Jadual Tren Penuh](pages/schedules.php)."
        ]);
        exit();
    }
}

// =========================================================================
// INTENT B: CHECK USER'S PERSONAL BOOKINGS
// =========================================================================
if (preg_match('/(tiket saya|tempahan saya|booking saya|my booking|my ticket|status tiket|semak tiket|check ticket)/i', $msg_lower)) {
    if (!$is_logged_in) {
        echo json_encode([
            'reply' => "Untuk menyemak status E-Ticket peribadi anda, sila [Log Masuk ke Akaun](pages/login.php) terlebih dahulu."
        ]);
        exit();
    }

    $bk_sql = "SELECT b.bookings_id, b.bookings_status, b.bookings_total_price,
                      dep.stations_code AS o_code, arr.stations_code AS d_code,
                      s.schedules_departure_time
               FROM bookings b
               LEFT JOIN schedules s ON b.bookings_schedule_id = s.schedules_id
               LEFT JOIN stations dep ON s.schedules_departure_station = dep.stations_id
               LEFT JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
               WHERE b.bookings_user_id = $user_id
               ORDER BY b.bookings_id DESC LIMIT 3";
    $bk_res = $conn->query($bk_sql);

    if ($bk_res && $bk_res->num_rows > 0) {
        $reply = "🎟️ Berikut adalah 3 tempahan terkini untuk **{$user_name}**:\n\n";
        while ($b = $bk_res->fetch_assoc()) {
            $ref  = '#KTM-' . str_pad($b['bookings_id'], 5, '0', STR_PAD_LEFT);
            $stat = strtoupper(str_replace('_', ' ', $b['bookings_status']));
            $dt   = !empty($b['schedules_departure_time']) ? date('d M Y, h:i A', strtotime($b['schedules_departure_time'])) : '-';
            $amt  = number_format(floatval($b['bookings_total_price']), 2);
            $reply .= "• **{$ref}** ({$b['o_code']} ➔ {$b['d_code']})\n";
            $reply .= "  Tarikh: {$dt} | RM {$amt} — **[{$stat}]**\n\n";
        }
        $reply .= "👉 Buka [Tempahan Saya](pages/my_bookings.php) untuk muat turun E-Ticket PDF.";
    } else {
        $reply = "Anda belum mempunyai sebarang rekod tempahan tiket lagi, **{$user_name}**.\n\nMulakan perjalanan anda di [Jadual Tren](pages/schedules.php).";
    }
    echo json_encode(['reply' => $reply]);
    exit();
}

// =========================================================================
// INTENT C: REFUND & CANCELLATION POLICY
// =========================================================================
if (preg_match('/(refund|batal|cancel|pulang wang|tukar tarikh|reschedule)/i', $msg_lower)) {
    echo json_encode([
        'reply' => "💳 **Polisi Pembatalan & Refund KTM GO:**\n\n• Penumpang boleh menghantar permohonan *Refund* bagi tiket berstatus **Confirmed** melalui halaman [Tempahan Saya](pages/my_bookings.php).\n• Sila nyatakan sebab pembatalan; pasukan operasi kami akan mengesahkan bayaran balik dalam tempoh 24 jam bekerja.\n• Setelah diluluskan, tempat duduk akan dilepaskan semula secara automatik."
    ]);
    exit();
}

// =========================================================================
// INTENT D: LOST & FOUND INQUIRIES
// =========================================================================
if (preg_match('/(hilang|barang|lost|found|tertinggal|dompet|beg|telefon|luggage)/i', $msg_lower)) {
    echo json_encode([
        'reply' => "🧳 **Perkhidmatan Barang Hilang & Dijumpai (Lost & Found):**\n\n• Jika anda tertinggal barang di dalam tren ETS, Intercity, atau stesen, anda boleh membuat laporan terus atau menyemak papan barang yang telah dijumpai kru kami.\n• Layari [Portal Lost & Found](pages/lost_found.php) untuk membuat laporan atau tuntutan."
    ]);
    exit();
}

// =========================================================================
// INTENT E: PROMO CODES & DISCOUNTS
// =========================================================================
if (preg_match('/(diskaun|promo|kod|voucher|murah|student|pelajar|warga emas|senior|kanak)/i', $msg_lower)) {
    echo json_encode([
        'reply' => "🏷️ **Diskaun Konsesi & Kod Promo Semasa:**\n\n• **Kanak-kanak / Pelajar / Warga Emas / OKU:** Diskaun automatik sehingga **40% - 50%** apabila anda memilih kategori penumpang semasa tempahan.\n• **Kod Promo:** Gunakan kod **KTMGO10** atau **MERDEKA20** di halaman pembayaran untuk potongan tambahan!"
    ]);
    exit();
}

// =========================================================================
// INTENT F: GREETING OR FALLBACK HELP MENU
// =========================================================================
$station_names = array_slice(array_column($stations, 'stations_name'), 0, 5);
$sample_st     = count($station_names) > 0 ? implode(', ', $station_names) : 'KL Sentral, Butterworth, Ipoh';

echo json_encode([
    'reply' => "Hai **{$user_name}**! 👋 Saya **KTM GO Buddy**, pembantu perjalanan maya anda.\n\nAnda boleh tanya saya tentang:\n1️⃣ **Semak Jadual & Harga:** Contoh: *\"Tren dari KL Sentral ke Butterworth\"*\n2️⃣ **Status Tiket Anda:** Taip *\"Semak tiket saya\"*\n3️⃣ **Polisi Refund & Pembatalan:** Taip *\"Polisi refund\"*\n4️⃣ **Barang Hilang:** Taip *\"Barang hilang\"*\n\nStesen aktif semasa termasuk: *{$sample_st}*."
]);