<?php
session_start();
require_once '../config/databases.php';

// Fetch active stations for the filter dropdown
$stations_res = $conn->query("SELECT stations_id, stations_name, stations_state FROM stations WHERE stations_status = 'active' ORDER BY stations_name ASC");
$stations = [];
if ($stations_res) {
    while ($row = $stations_res->fetch_assoc()) {
        $stations[] = $row;
    }
}

// Get filter parameters from GET request (support both 'travel_date' and 'date')
$origin      = isset($_GET['origin']) ? intval($_GET['origin']) : 0;
$destination = isset($_GET['destination']) ? intval($_GET['destination']) : 0;
$travel_date = isset($_GET['travel_date']) ? trim($_GET['travel_date']) : (isset($_GET['date']) ? trim($_GET['date']) : '');
$passengers  = isset($_GET['passengers']) ? intval($_GET['passengers']) : 1;
$train_type  = isset($_GET['type']) ? trim($_GET['type']) : '';

if ($passengers < 1) $passengers = 1;
if ($passengers > 4) $passengers = 4;

// Build SQL query joining schedules, trains, and stations
$sql = "SELECT 
            s.schedules_id,
            s.schedules_departure_time,
            s.schedules_arrival_time,
            s.schedules_ticket_price,
            t.trains_name,
            t.trains_type,
            t.trains_capacity,
            dep.stations_name AS origin_name,
            dep.stations_code AS origin_code,
            arr.stations_name AS dest_name,
            arr.stations_code AS dest_code
        FROM schedules s
        INNER JOIN trains t ON s.schedules_train_id = t.trains_id
        INNER JOIN stations dep ON s.schedules_departure_station = dep.stations_id
        INNER JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
        WHERE s.schedules_status = 'available' 
          AND t.trains_status = 'active'";

$params = [];
$types  = "";

if ($origin > 0) {
    $sql .= " AND s.schedules_departure_station = ?";
    $params[] = $origin;
    $types .= "i";
}
if ($destination > 0) {
    $sql .= " AND s.schedules_arrival_station = ?";
    $params[] = $destination;
    $types .= "i";
}
if (!empty($travel_date)) {
    $sql .= " AND DATE(s.schedules_departure_time) = ?";
    $params[] = $travel_date;
    $types .= "s";
}
if (!empty($train_type)) {
    $sql .= " AND LOWER(t.trains_type) = LOWER(?)";
    $params[] = $train_type;
    $types .= "s";
}

$sql .= " ORDER BY s.schedules_departure_time ASC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$schedules_result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Train Schedules & Ticket Booking | KTM GO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        .page-banner {
            background: linear-gradient(135deg, #131b4d 0%, #25368a 100%);
            color: #ffffff;
            padding: 45px 0;
        }
        .page-banner h1 {
            font-size: 2rem;
            margin-bottom: 6px;
        }
        .page-banner p {
            color: #cbd5e1;
        }
        .booking-section {
            padding: 40px 0 80px;
        }
        .filter-box {
            background: #ffffff;
            padding: 22px;
            border-radius: 14px;
            border: 1px solid #e2e8f0;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.04);
        }
        .schedule-list {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .schedule-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 24px 28px;
            display: grid;
            grid-template-columns: 1.35fr 2fr 1fr;
            align-items: center;
            gap: 20px;
            transition: box-shadow 0.2s, border-color 0.2s;
        }
        .schedule-card:hover {
            border-color: #1e296b;
            box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.08);
        }
        .train-badge {
            display: inline-block;
            background: #eef2ff;
            color: #1e296b;
            font-size: 0.78rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 6px;
            margin-bottom: 6px;
            text-transform: uppercase;
        }
        .eco-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            font-size: 0.75rem;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 50px;
            margin-top: 8px;
        }
        .train-name {
            font-size: 1.15rem;
            font-weight: 800;
            color: #0f172a;
        }
        .route-info {
            display: flex;
            align-items: center;
            justify-content: space-between;
            text-align: center;
            background: #f8fafc;
            padding: 14px 20px;
            border-radius: 10px;
        }
        .time-big {
            font-size: 1.25rem;
            font-weight: 800;
            color: #1e296b;
        }
        .station-sub {
            font-size: 0.85rem;
            color: #64748b;
            font-weight: 600;
        }
        .duration-pill {
            font-size: 0.74rem;
            font-weight: 700;
            color: #475569;
            background: #e2e8f0;
            padding: 2px 9px;
            border-radius: 50px;
            display: inline-block;
            margin-top: 4px;
        }
        .route-arrow {
            color: #f59e0b;
            font-weight: 800;
            font-size: 1.1rem;
        }
        .price-action {
            text-align: right;
        }
        .ticket-price {
            font-size: 1.4rem;
            font-weight: 800;
            color: #1e296b;
            margin-bottom: 10px;
        }
        .ticket-price span {
            font-size: 0.8rem;
            color: #64748b;
            font-weight: 500;
        }
        .btn-select {
            display: inline-block;
            background: #f59e0b;
            color: #0f172a;
            text-decoration: none;
            font-weight: 700;
            padding: 10px 20px;
            border-radius: 8px;
            font-size: 0.92rem;
            transition: background 0.2s;
        }
        .btn-select:hover {
            background: #d97706;
            color: #ffffff;
        }
        .empty-state {
            text-align: center;
            background: #ffffff;
            padding: 50px 20px;
            border-radius: 14px;
            border: 1px solid #e2e8f0;
        }
        @media (max-width: 850px) {
            .schedule-card {
                grid-template-columns: 1fr;
                text-align: left;
            }
            .price-action {
                text-align: left;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="page-banner">
        <div class="container">
            <h1>Available Train Schedules</h1>
            <p>Compare departure times, check eco-savings, and pick your preferred seat in seconds.</p>
        </div>
    </div>

    <section class="booking-section">
        <div class="container">
            <!-- Filter Form -->
            <div class="filter-box">
                <form action="booking.php" method="GET" class="search-form">
                    <div class="form-group">
                        <label for="origin">From</label>
                        <select name="origin" id="origin">
                            <option value="0">All Departure Stations</option>
                            <?php foreach ($stations as $st): ?>
                                <option value="<?php echo $st['stations_id']; ?>" <?php echo ($origin == $st['stations_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($st['stations_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="destination">To</label>
                        <select name="destination" id="destination">
                            <option value="0">All Arrival Stations</option>
                            <?php foreach ($stations as $st): ?>
                                <option value="<?php echo $st['stations_id']; ?>" <?php echo ($destination == $st['stations_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($st['stations_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="travel_date">Travel Date</label>
                        <input type="date" name="travel_date" id="travel_date" value="<?php echo htmlspecialchars($travel_date); ?>">
                    </div>

                    <div class="form-group">
                        <label for="passengers">Passengers</label>
                        <select name="passengers" id="passengers">
                            <?php for ($i = 1; $i <= 4; $i++): ?>
                                <option value="<?php echo $i; ?>" <?php echo ($passengers == $i) ? 'selected' : ''; ?>>
                                    <?php echo $i . ($i > 1 ? ' Adults' : ' Adult'); ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="form-action">
                        <button type="submit" class="btn-search">Update Search 🔍</button>
                    </div>
                </form>
            </div>

            <!-- Schedule Results -->
            <div class="schedule-list">
                <?php if ($schedules_result && $schedules_result->num_rows > 0): ?>
                    <?php while ($row = $schedules_result->fetch_assoc()): 
                        $dep_ts   = strtotime($row['schedules_departure_time']);
                        $arr_ts   = strtotime($row['schedules_arrival_time']);
                        $dep_time = date('h:i A', $dep_ts);
                        $arr_time = date('h:i A', $arr_ts);
                        $dep_date = date('d M Y', $dep_ts);

                        // Calculate trip duration & estimated CO2 saved vs petrol car (~14.5 kg CO2 saved per travel hour)
                        $diff_mins = max(30, round(($arr_ts - $dep_ts) / 60));
                        $hrs       = floor($diff_mins / 60);
                        $mins      = $diff_mins % 60;
                        $dur_label = ($hrs > 0 ? "{$hrs}h " : "") . "{$mins}m";
                        $co2_saved = number_format(($diff_mins / 60) * 14.5, 1);
                    ?>
                        <div class="schedule-card">
                            <div>
                                <span class="train-badge"><?php echo htmlspecialchars($row['trains_type']); ?></span>
                                <div class="train-name"><?php echo htmlspecialchars($row['trains_name']); ?></div>
                                <div class="station-sub" style="margin-top:4px;">📅 <?php echo $dep_date; ?></div>
                                <div class="eco-pill" title="Estimated carbon footprint reduction compared to driving a petrol car">
                                    🌱 Saves ~<?php echo $co2_saved; ?> kg CO₂
                                </div>
                            </div>

                            <div class="route-info">
                                <div>
                                    <div class="time-big"><?php echo $dep_time; ?></div>
                                    <div class="station-sub"><?php echo htmlspecialchars($row['origin_name']); ?> (<?php echo htmlspecialchars($row['origin_code']); ?>)</div>
                                </div>
                                <div>
                                    <div class="route-arrow">➔</div>
                                    <span class="duration-pill">⏱ <?php echo $dur_label; ?></span>
                                </div>
                                <div>
                                    <div class="time-big"><?php echo $arr_time; ?></div>
                                    <div class="station-sub"><?php echo htmlspecialchars($row['dest_name']); ?> (<?php echo htmlspecialchars($row['dest_code']); ?>)</div>
                                </div>
                            </div>

                            <div class="price-action">
                                <div class="ticket-price">
                                    RM <?php echo number_format($row['schedules_ticket_price'], 2); ?> <span>/ pax</span>
                                </div>
                                <a href="select_seat.php?schedule_id=<?php echo $row['schedules_id']; ?>&passengers=<?php echo $passengers; ?>" class="btn-select">
                                    Select Seat →
                                </a>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <h3 style="color:#1e296b; margin-bottom:8px;">No Trains Found</h3>
                        <p style="color:#64748b; margin-bottom:18px;">No scheduled trains match your selected route or date. Try clearing the filters to view all available schedules.</p>
                        <a href="booking.php" class="btn-primary">View All Schedules</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <script src="../assets/js/script.js"></script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>