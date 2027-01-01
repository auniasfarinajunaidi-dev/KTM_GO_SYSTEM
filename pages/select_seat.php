<?php
session_start();
require_once '../config/databases.php';

if (!isset($_SESSION['users_id'])) {
    header("Location: login.php");
    exit();
}

$schedule_id = isset($_GET['schedule_id']) ? intval($_GET['schedule_id']) : 0;

// Detect passenger count regardless of parameter name
$passengers = 1;
if (isset($_GET['passengers'])) {
    $passengers = intval($_GET['passengers']);
} elseif (isset($_GET['pax'])) {
    $passengers = intval($_GET['pax']);
} elseif (isset($_GET['quantity'])) {
    $passengers = intval($_GET['quantity']);
}

if ($passengers < 1) $passengers = 1;
if ($passengers > 4) $passengers = 4;

if ($schedule_id <= 0) {
    header("Location: booking.php");
    exit();
}

// Fetch schedule details
$stmt = $conn->prepare("SELECT 
                            s.schedules_id,
                            s.schedules_departure_station,
                            s.schedules_arrival_station,
                            s.schedules_departure_time,
                            s.schedules_arrival_time,
                            s.schedules_ticket_price,
                            t.trains_name,
                            t.trains_type,
                            dep.stations_name AS origin_name,
                            dep.stations_code AS origin_code,
                            arr.stations_name AS dest_name,
                            arr.stations_code AS dest_code
                        FROM schedules s
                        INNER JOIN trains t ON s.schedules_train_id = t.trains_id
                        INNER JOIN stations dep ON s.schedules_departure_station = dep.stations_id
                        INNER JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
                        WHERE s.schedules_id = ? AND s.schedules_status = 'available'");
$stmt->bind_param("i", $schedule_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    header("Location: booking.php");
    exit();
}
$schedule = $res->fetch_assoc();
$stmt->close();

// Smart Sun-Side & CO2 calculation based on departure timestamp
$dep_ts       = strtotime($schedule['schedules_departure_time']);
$arr_ts       = strtotime($schedule['schedules_arrival_time']);
$dep_hour     = intval(date('G', $dep_ts));
$is_morning   = ($dep_hour >= 6 && $dep_hour < 13);
$left_sun_txt = $is_morning ? "☀️ Morning Sun Side" : "🌤️ Shaded Side";
$right_sun_txt= $is_morning ? "🌤️ Shaded Side" : "☀️ Afternoon Sun Side";

$diff_mins    = max(30, round(($arr_ts - $dep_ts) / 60));
$co2_per_pax  = round(($diff_mins / 60) * 14.5, 1);

// Build back URL preserving route, date, and passenger count
$dep_date_only = date('Y-m-d', $dep_ts);
$back_to_schedule_url = "booking.php?origin=" . intval($schedule['schedules_departure_station'])
                      . "&destination=" . intval($schedule['schedules_arrival_station'])
                      . "&travel_date=" . urlencode($dep_date_only)
                      . "&passengers=" . $passengers;

// Fetch already booked seats for this schedule (only confirmed bookings lock seats)
$booked_seats = [];
$seat_stmt = $conn->prepare("SELECT bp.bp_seat_number 
                             FROM booking_passengers bp
                             INNER JOIN bookings b ON bp.bp_booking_id = b.bookings_id
                             WHERE b.bookings_schedule_id = ? AND b.bookings_status = 'confirmed'");
$seat_stmt->bind_param("i", $schedule_id);
$seat_stmt->execute();
$seat_res = $seat_stmt->get_result();
while ($srow = $seat_res->fetch_assoc()) {
    $booked_seats[] = $srow['bp_seat_number'];
}
$seat_stmt->close();

$error = "";
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $posted_pax   = isset($_POST['passengers_count']) ? intval($_POST['passengers_count']) : $passengers;
    if ($posted_pax < 1) $posted_pax = 1;
    if ($posted_pax > 4) $posted_pax = 4;

    $selected_raw = isset($_POST['selected_seats']) ? trim($_POST['selected_seats']) : '';
    $selected_arr = array_filter(array_map('trim', explode(',', $selected_raw)));

    if (count($selected_arr) !== $posted_pax) {
        $error = "Please select exactly $posted_pax seat(s) before proceeding.";
    } else {
        $conflict = array_intersect($selected_arr, $booked_seats);
        if (!empty($conflict)) {
            $error = "Seat(s) " . implode(', ', $conflict) . " were just reserved. Please pick other available seats.";
        } else {
            $seats_query = urlencode(implode(',', $selected_arr));
            header("Location: checkout.php?schedule_id=$schedule_id&passengers=$posted_pax&selected_seats=$seats_query");
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Seat Selection | KTM GO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        .step-bar {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 16px 0;
        }
        .steps-list {
            display: flex;
            justify-content: center;
            gap: 24px;
            flex-wrap: wrap;
            font-size: 0.86rem;
            font-weight: 700;
        }
        .step-item {
            color: #94a3b8;
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        .step-item.done { color: #15803d; }
        .step-item.done:hover { text-decoration: underline; }
        .step-item.active { color: var(--primary); }
        .step-num {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: #e2e8f0;
            color: #475569;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.78rem;
        }
        .step-item.done .step-num { background: #dcfce7; color: #15803d; }
        .step-item.active .step-num { background: var(--primary); color: #ffffff; }

        .seat-section { padding: 30px 0 80px; }
        .top-nav-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 12px;
        }
        .btn-back-schedule {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #ffffff;
            color: var(--primary);
            border: 1.5px solid #cbd5e1;
            padding: 9px 16px;
            border-radius: 9px;
            font-size: 0.88rem;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.2s;
        }
        .btn-back-schedule:hover {
            background: #eef2ff;
            border-color: var(--primary);
        }
        .seat-layout-grid {
            display: grid;
            grid-template-columns: 1.55fr 1fr;
            gap: 28px;
            align-items: start;
        }
        .coach-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 28px;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.04);
        }
        .coach-header-flex {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }
        .btn-auto-seat {
            background: linear-gradient(135deg, #1e296b 0%, #312e81 100%);
            color: #ffffff;
            border: none;
            padding: 9px 14px;
            border-radius: 9px;
            font-size: 0.82rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 4px 10px rgba(30, 41, 107, 0.2);
            transition: transform 0.15s;
        }
        .btn-auto-seat:hover {
            transform: translateY(-1px);
            background: #131b4d;
        }
        .coach-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 14px;
        }
        .coach-tab {
            flex: 1;
            padding: 10px 8px;
            border: 1.5px solid #cbd5e1;
            background: #f8fafc;
            border-radius: 10px;
            font-weight: 700;
            color: #334155;
            cursor: pointer;
            transition: all 0.2s;
            text-align: center;
        }
        .coach-tab small {
            display: block;
            font-size: 0.7rem;
            font-weight: 600;
            opacity: 0.85;
            margin-top: 2px;
        }
        .coach-tab.active {
            background: var(--primary);
            color: #ffffff;
            border-color: var(--primary);
        }
        .coach-vibe-banner {
            background: #eef2ff;
            border: 1px solid #c7d2fe;
            color: #1e296b;
            border-radius: 10px;
            padding: 10px 14px;
            font-size: 0.82rem;
            font-weight: 600;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
        }
        .seat-legend {
            display: flex;
            justify-content: center;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 18px;
            padding: 10px;
            background: #f8fafc;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .legend-item { display: flex; align-items: center; gap: 6px; }
        .legend-box {
            width: 16px;
            height: 16px;
            border-radius: 4px;
            border: 1.5px solid #cbd5e1;
        }
        .cabin-wrapper {
            display: flex;
            align-items: stretch;
            justify-content: center;
            gap: 10px;
            max-width: 440px;
            margin: 0 auto;
        }
        .sun-strip {
            writing-mode: vertical-rl;
            transform: rotate(180deg);
            text-align: center;
            font-size: 0.72rem;
            font-weight: 800;
            color: #64748b;
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 10px;
            padding: 10px 5px;
            letter-spacing: 0.5px;
        }
        .train-cabin {
            flex: 1;
            max-width: 350px;
            background: #f8fafc;
            border: 2px solid #cbd5e1;
            border-radius: 24px 24px 12px 12px;
            padding: 20px 18px;
        }
        .cabin-front {
            text-align: center;
            font-size: 0.74rem;
            font-weight: 800;
            color: #1e296b;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            padding-bottom: 12px;
            margin-bottom: 14px;
            border-bottom: 1px dashed #cbd5e1;
        }
        .seat-row {
            display: grid;
            grid-template-columns: 1fr 1fr 30px 1fr 1fr;
            gap: 7px;
            margin-bottom: 9px;
            align-items: center;
        }
        .aisle-label {
            text-align: center;
            font-size: 0.7rem;
            color: #94a3b8;
            font-weight: 700;
        }
        .seat-btn {
            padding: 8px 3px;
            border-radius: 7px;
            border: 1.5px solid #cbd5e1;
            background: #ffffff;
            color: #0f172a;
            font-weight: 700;
            font-size: 0.78rem;
            cursor: pointer;
            transition: all 0.15s;
            display: flex;
            flex-direction: column;
            align-items: center;
            line-height: 1.15;
        }
        .seat-btn small {
            font-size: 0.62rem;
            font-weight: 600;
            color: #64748b;
        }
        .seat-btn:hover:not(:disabled) {
            border-color: var(--primary);
            background: #eef2ff;
        }
        .seat-btn.selected {
            background: var(--accent);
            border-color: #d97706;
            color: #0f172a;
        }
        .seat-btn.selected small {
            color: #0f172a;
        }
        .seat-btn:disabled {
            background: #e2e8f0;
            border-color: #cbd5e1;
            color: #94a3b8;
            cursor: not-allowed;
            text-decoration: line-through;
        }
        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 11px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.92rem;
        }
        .pax-switcher {
            padding: 5px 10px;
            border-radius: 6px;
            border: 1.5px solid #cbd5e1;
            font-weight: 700;
            color: var(--primary);
            background: #f8fafc;
            cursor: pointer;
        }
        .selected-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin: 14px 0;
            min-height: 36px;
        }
        .seat-chip {
            background: #eef2ff;
            color: var(--primary);
            border: 1px solid #c7d2fe;
            padding: 5px 12px;
            border-radius: 50px;
            font-size: 0.84rem;
            font-weight: 800;
        }
        .eco-summary-card {
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            border-radius: 10px;
            padding: 12px 14px;
            margin-top: 14px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.83rem;
            color: #065f46;
        }
        .btn-proceed {
            width: 100%;
            background: var(--accent);
            color: #0f172a;
            border: none;
            padding: 14px;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 800;
            cursor: pointer;
            margin-top: 16px;
        }
        .btn-proceed:hover {
            background: var(--accent-hover);
            color: #ffffff;
        }
        .btn-secondary-back {
            display: block;
            width: 100%;
            text-align: center;
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
            padding: 11px;
            border-radius: 10px;
            font-weight: 700;
            font-size: 0.9rem;
            text-decoration: none;
            margin-top: 10px;
            transition: all 0.2s;
        }
        .btn-secondary-back:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        @media (max-width: 850px) {
            .seat-layout-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="step-bar">
        <div class="container">
            <div class="steps-list">
                <a href="<?php echo htmlspecialchars($back_to_schedule_url); ?>" class="step-item done"><span class="step-num">✓</span> 1. Select Schedule</a>
                <div class="step-item active"><span class="step-num">2</span> 2. Smart Seat Map</div>
                <div class="step-item"><span class="step-num">3</span> 3. Passenger Details &amp; Payment</div>
                <div class="step-item"><span class="step-num">4</span> 4. E-Ticket</div>
            </div>
        </div>
    </div>

    <section class="seat-section">
        <div class="container">

            <div class="top-nav-row">
                <a href="<?php echo htmlspecialchars($back_to_schedule_url); ?>" class="btn-back-schedule">
                    ← Back to Train Schedules
                </a>
                <span style="font-size:0.84rem; color:#64748b;">
                    Smart Seat Map shows coach vibes, power sockets, and sunlight direction.
                </span>
            </div>

            <?php if ($error): ?>
                <div style="background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; padding:14px 18px; border-radius:10px; margin-bottom:20px; font-weight:600;">
                    ⚠️ <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <div class="seat-layout-grid">
                <!-- SMART COACH SEAT MAP -->
                <div class="coach-box">
                    <div class="coach-header-flex">
                        <div>
                            <h2 style="color:var(--primary); margin-bottom:4px;">Smart Seat Selection</h2>
                            <p style="color:#64748b; font-size:0.9rem;">
                                Select <strong id="paxTextLabel"><?php echo $passengers; ?> seat(s)</strong> across Coach A, B, or C.
                            </p>
                        </div>
                        <button type="button" id="autoSeatBtn" class="btn-auto-seat" onclick="autoPickSeatsTogether()">
                            ✨ Auto-Seat Together
                        </button>
                    </div>

                    <div class="coach-tabs">
                        <button type="button" class="coach-tab active" data-coach="A">
                            Coach A
                            <small>🤫 Quiet Zone</small>
                        </button>
                        <button type="button" class="coach-tab" data-coach="B">
                            Coach B
                            <small>🔌 Power Plugs</small>
                        </button>
                        <button type="button" class="coach-tab" data-coach="C">
                            Coach C
                            <small>🧳 Family &amp; Space</small>
                        </button>
                    </div>

                    <div class="coach-vibe-banner" id="coachVibeBanner">
                        <span>🤫 <strong>Coach A (Quiet Zone):</strong> Low-noise cabin ideal for rest, reading &amp; remote work.</span>
                        <span>🔌 Under-seat Sockets</span>
                    </div>

                    <div class="seat-legend">
                        <div class="legend-item"><span class="legend-box" style="background:#ffffff;"></span> Available</div>
                        <div class="legend-item"><span class="legend-box" style="background:var(--accent); border-color:#d97706;"></span> Selected</div>
                        <div class="legend-item"><span class="legend-box" style="background:#e2e8f0;"></span> Occupied</div>
                        <div class="legend-item">🔌 Power Plug</div>
                    </div>

                    <?php
                    $coaches = ['A', 'B', 'C'];
                    foreach ($coaches as $idx => $coach):
                    ?>
                        <div class="cabin-wrapper coach-panel" id="coach-<?php echo $coach; ?>" style="<?php echo $idx === 0 ? '' : 'display:none;'; ?>">
                            <div class="sun-strip"><?php echo $left_sun_txt; ?></div>

                            <div class="train-cabin">
                                <div class="cabin-front">▲ Front of Train • Direction of Travel ▲</div>
                                <?php for ($row = 1; $row <= 8; $row++):
                                    $r_pad = str_pad($row, 2, '0', STR_PAD_LEFT);
                                    $s1 = "$coach-$r_pad" . "A";
                                    $s2 = "$coach-$r_pad" . "B";
                                    $s3 = "$coach-$r_pad" . "C";
                                    $s4 = "$coach-$r_pad" . "D";
                                    $has_plug = ($coach === 'B' || $row % 2 === 1);
                                    $dir_icon = ($row <= 4) ? "↑" : "↓";
                                ?>
                                    <div class="seat-row">
                                        <button type="button" class="seat-btn" data-seat="<?php echo $s1; ?>" <?php echo in_array($s1, $booked_seats) ? 'disabled' : ''; ?> title="Window Seat • <?php echo $row <= 4 ? 'Forward Facing' : 'Rear Facing'; ?>">
                                            <?php echo $r_pad; ?>A
                                            <small><?php echo $has_plug ? '🔌' : $dir_icon; ?></small>
                                        </button>
                                        <button type="button" class="seat-btn" data-seat="<?php echo $s2; ?>" <?php echo in_array($s2, $booked_seats) ? 'disabled' : ''; ?> title="Aisle Seat • <?php echo $row <= 4 ? 'Forward Facing' : 'Rear Facing'; ?>">
                                            <?php echo $r_pad; ?>B
                                            <small><?php echo $dir_icon; ?></small>
                                        </button>
                                        <div class="aisle-label"><?php echo $row; ?></div>
                                        <button type="button" class="seat-btn" data-seat="<?php echo $s3; ?>" <?php echo in_array($s3, $booked_seats) ? 'disabled' : ''; ?> title="Aisle Seat • <?php echo $row <= 4 ? 'Forward Facing' : 'Rear Facing'; ?>">
                                            <?php echo $r_pad; ?>C
                                            <small><?php echo $dir_icon; ?></small>
                                        </button>
                                        <button type="button" class="seat-btn" data-seat="<?php echo $s4; ?>" <?php echo in_array($s4, $booked_seats) ? 'disabled' : ''; ?> title="Window Seat • <?php echo $row <= 4 ? 'Forward Facing' : 'Rear Facing'; ?>">
                                            <?php echo $r_pad; ?>D
                                            <small><?php echo $has_plug ? '🔌' : $dir_icon; ?></small>
                                        </button>
                                    </div>
                                <?php endfor; ?>
                            </div>

                            <div class="sun-strip"><?php echo $right_sun_txt; ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- SELECTION SUMMARY + GREEN CO2 TRACKER -->
                <div class="coach-box">
                    <h3 style="color:var(--primary); margin-bottom:14px;">Selection Summary</h3>
                    <div class="summary-row">
                        <span style="color:#64748b;">Train</span>
                        <strong><?php echo htmlspecialchars($schedule['trains_name']); ?></strong>
                    </div>
                    <div class="summary-row">
                        <span style="color:#64748b;">Route</span>
                        <strong><?php echo htmlspecialchars($schedule['origin_code'] . ' ➔ ' . $schedule['dest_code']); ?></strong>
                    </div>
                    <div class="summary-row">
                        <span style="color:#64748b;">Departure</span>
                        <strong><?php echo date('d M Y, h:i A', $dep_ts); ?></strong>
                    </div>
                    <div class="summary-row">
                        <span style="color:#64748b;">Passengers</span>
                        <select id="paxSwitcher" class="pax-switcher">
                            <?php for ($i = 1; $i <= 4; $i++): ?>
                                <option value="<?php echo $i; ?>" <?php echo ($passengers == $i) ? 'selected' : ''; ?>>
                                    <?php echo $i . ($i > 1 ? ' Adults' : ' Adult'); ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="summary-row">
                        <span style="color:#64748b;">Seat Progress</span>
                        <strong><span id="selectedCount">0</span> / <span id="maxPaxDisplay"><?php echo $passengers; ?></span> Selected</strong>
                    </div>

                    <div style="margin-top:14px; font-size:0.84rem; font-weight:700; color:#334155;">Selected Seat Numbers:</div>
                    <div class="selected-chips" id="selectedChips">
                        <span style="color:#94a3b8; font-size:0.85rem;">No seat selected yet</span>
                    </div>

                    <!-- Green Carbon Footprint Savings Card -->
                    <div class="eco-summary-card">
                        <span style="font-size:1.5rem;">🌱</span>
                        <div>
                            <strong>Green Commute Impact:</strong><br>
                            Your trip saves ~<strong id="co2SavedDisplay"><?php echo number_format($co2_per_pax * $passengers, 1); ?></strong> <strong>kg CO₂</strong> compared to driving!
                        </div>
                    </div>

                    <div class="summary-row" style="border-top:2px solid #e2e8f0; margin-top:14px; font-size:1.15rem; font-weight:800; color:var(--primary);">
                        <span>Total Fare</span>
                        <span>RM <span id="totalFareDisplay"><?php echo number_format(floatval($schedule['schedules_ticket_price']) * $passengers, 2); ?></span></span>
                    </div>

                    <form method="POST" action="" id="seatForm">
                        <input type="hidden" name="passengers_count" id="passengersCountInput" value="<?php echo $passengers; ?>">
                        <input type="hidden" name="selected_seats" id="selectedSeatsInput" value="">
                        <button type="submit" class="btn-proceed">Continue to Passenger Details →</button>
                    </form>

                    <a href="<?php echo htmlspecialchars($back_to_schedule_url); ?>" class="btn-secondary-back">
                        ← Change Train Schedule
                    </a>
                </div>
            </div>
        </div>
    </section>

    <script>
        const unitPrice = <?php echo floatval($schedule['schedules_ticket_price']); ?>;
        const co2PerPax = <?php echo floatval($co2_per_pax); ?>;
        let maxPassengers = <?php echo $passengers; ?>;
        let selectedSeats = [];
        let activeCoach = 'A';

        const coachDescriptions = {
            'A': '<span>🤫 <strong>Coach A (Quiet Zone):</strong> Low-noise cabin ideal for rest, reading &amp; remote work.</span><span>🔌 Window Sockets</span>',
            'B': '<span>🔌 <strong>Coach B (Connected Cabin):</strong> Equipped with power outlets on every row for laptops &amp; phones.</span><span>⚡ Full Power</span>',
            'C': '<span>🧳 <strong>Coach C (Family &amp; Luggage):</strong> Closest to overhead racks &amp; boarding doors for groups.</span><span>👨‍👩‍👧‍👦 Group Friendly</span>'
        };

        // Switch passenger count dynamically
        document.getElementById('paxSwitcher').addEventListener('change', function () {
            maxPassengers = parseInt(this.value, 10);
            document.getElementById('maxPaxDisplay').textContent = maxPassengers;
            document.getElementById('paxTextLabel').textContent = maxPassengers + ' seat(s)';
            document.getElementById('passengersCountInput').value = maxPassengers;
            document.getElementById('totalFareDisplay').textContent = (unitPrice * maxPassengers).toFixed(2);
            document.getElementById('co2SavedDisplay').textContent = (co2PerPax * maxPassengers).toFixed(1);

            while (selectedSeats.length > maxPassengers) {
                const removed = selectedSeats.pop();
                const btn = document.querySelector(`.seat-btn[data-seat="${removed}"]`);
                if (btn) btn.classList.remove('selected');
            }
            updateSeatUI();
        });

        // Coach tab switcher
        document.querySelectorAll('.coach-tab').forEach(tab => {
            tab.addEventListener('click', function () {
                document.querySelectorAll('.coach-tab').forEach(t => t.classList.remove('active'));
                document.querySelectorAll('.coach-panel').forEach(p => p.style.display = 'none');
                this.classList.add('active');
                activeCoach = this.dataset.coach;
                document.getElementById('coach-' + activeCoach).style.display = 'flex';
                document.getElementById('coachVibeBanner').innerHTML = coachDescriptions[activeCoach];
            });
        });

        // Smart Auto-Seat Together Feature
        function autoPickSeatsTogether() {
            // Clear current selections
            selectedSeats.forEach(s => {
                const oldBtn = document.querySelector(`.seat-btn[data-seat="${s}"]`);
                if (oldBtn) oldBtn.classList.remove('selected');
            });
            selectedSeats = [];

            const panel = document.getElementById('coach-' + activeCoach);
            const rows = panel.querySelectorAll('.seat-row');
            let foundSeats = [];

            // 1. Try finding adjacent seats in the exact same row first
            for (let row of rows) {
                const availBtns = Array.from(row.querySelectorAll('.seat-btn:not(:disabled)'));
                if (availBtns.length >= maxPassengers) {
                    foundSeats = availBtns.slice(0, maxPassengers).map(b => b.dataset.seat);
                    break;
                }
            }

            // 2. Fallback: pick closest available seats in the active coach
            if (foundSeats.length < maxPassengers) {
                const allAvail = Array.from(panel.querySelectorAll('.seat-btn:not(:disabled)'));
                foundSeats = allAvail.slice(0, maxPassengers).map(b => b.dataset.seat);
            }

            if (foundSeats.length < maxPassengers) {
                alert("Not enough empty seats together in Coach " + activeCoach + ". Try switching to Coach B or C!");
                updateSeatUI();
                return;
            }

            foundSeats.forEach(seatCode => {
                selectedSeats.push(seatCode);
                const btn = document.querySelector(`.seat-btn[data-seat="${seatCode}"]`);
                if (btn) btn.classList.add('selected');
            });

            updateSeatUI();
        }

        // Seat toggle logic
        document.querySelectorAll('.seat-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const seatCode = this.dataset.seat;
                const index = selectedSeats.indexOf(seatCode);

                if (index > -1) {
                    selectedSeats.splice(index, 1);
                    this.classList.remove('selected');
                } else {
                    if (selectedSeats.length >= maxPassengers) {
                        alert("You can only select " + maxPassengers + " seat(s). Deselect a seat first or increase Passengers count.");
                        return;
                    }
                    selectedSeats.push(seatCode);
                    this.classList.add('selected');
                }
                updateSeatUI();
            });
        });

        function updateSeatUI() {
            document.getElementById('selectedCount').textContent = selectedSeats.length;
            document.getElementById('selectedSeatsInput').value = selectedSeats.join(',');

            const chipsBox = document.getElementById('selectedChips');
            if (selectedSeats.length === 0) {
                chipsBox.innerHTML = '<span style="color:#94a3b8; font-size:0.85rem;">No seat selected yet</span>';
            } else {
                chipsBox.innerHTML = selectedSeats.map(s => `<span class="seat-chip">💺 ${s}</span>`).join('');
            }
        }

        document.getElementById('seatForm').addEventListener('submit', function (e) {
            if (selectedSeats.length !== maxPassengers) {
                e.preventDefault();
                alert("Please select " + maxPassengers + " seat(s) before continuing.");
            }
        });
    </script>
    <script src="../assets/js/script.js"></script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>