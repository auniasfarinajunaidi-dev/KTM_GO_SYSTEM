<?php
session_start();
require_once '../config/databases.php';

// Ensure table exists automatically as safety fallback
$conn->query("CREATE TABLE IF NOT EXISTS lost_found_items (
    lf_id INT AUTO_INCREMENT PRIMARY KEY,
    lf_user_id INT NULL,
    lf_booking_id INT NULL,
    lf_type ENUM('lost', 'found') NOT NULL DEFAULT 'lost',
    lf_item_name VARCHAR(120) NOT NULL,
    lf_category VARCHAR(60) NOT NULL,
    lf_description TEXT NOT NULL,
    lf_train_info VARCHAR(150) NULL,
    lf_seat_coach VARCHAR(50) NULL,
    lf_incident_date DATE NULL,
    lf_contact_phone VARCHAR(30) NULL,
    lf_status ENUM('reported', 'searching', 'found_at_station', 'claim_pending', 'returned') NOT NULL DEFAULT 'reported',
    lf_claim_note TEXT NULL,
    lf_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$user_id   = isset($_SESSION['users_id']) ? intval($_SESSION['users_id']) : 0;
$user_phone = "";
$user_bookings = [];

if ($user_id > 0) {
    $u_res = $conn->query("SELECT users_phone_number FROM users WHERE users_id = $user_id LIMIT 1");
    if ($u_res && $u_row = $u_res->fetch_assoc()) {
        $user_phone = $u_row['users_phone_number'] ?? '';
    }

    // Fetch user's recent bookings + assigned seats for Smart Auto-Fill
    $bk_sql = "SELECT 
                    b.bookings_id,
                    t.trains_name,
                    dep.stations_code AS origin_code,
                    arr.stations_code AS dest_code,
                    s.schedules_departure_time
               FROM bookings b
               INNER JOIN schedules s ON b.bookings_schedule_id = s.schedules_id
               INNER JOIN trains t ON s.schedules_train_id = t.trains_id
               INNER JOIN stations dep ON s.schedules_departure_station = dep.stations_id
               INNER JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
               WHERE b.bookings_user_id = $user_id
               ORDER BY b.bookings_id DESC LIMIT 15";
    $bk_res = $conn->query($bk_sql);
    if ($bk_res) {
        while ($b = $bk_res->fetch_assoc()) {
            $bid = intval($b['bookings_id']);
            $seats = [];
            $s_res = $conn->query("SELECT bp_seat_number FROM booking_passengers WHERE bp_booking_id = $bid");
            if ($s_res) {
                while ($sr = $s_res->fetch_assoc()) {
                    $seats[] = $sr['bp_seat_number'];
                }
            }
            $b['seats_str'] = count($seats) > 0 ? implode(', ', $seats) : 'Not specified';
            $user_bookings[] = $b;
        }
    }
}

$success = "";
$error   = "";

// 1. HANDLE SUBMIT LOST ITEM REPORT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['submit_lost_report'])) {
    if ($user_id <= 0) {
        $error = "Please log in to submit a Lost Item report.";
    } else {
        $booking_id    = !empty($_POST['lf_booking_id']) ? intval($_POST['lf_booking_id']) : null;
        $item_name     = trim($_POST['lf_item_name']);
        $category      = trim($_POST['lf_category']);
        $description   = trim($_POST['lf_description']);
        $train_info    = trim($_POST['lf_train_info']);
        $seat_coach    = trim($_POST['lf_seat_coach']);
        $incident_date = !empty($_POST['lf_incident_date']) ? trim($_POST['lf_incident_date']) : date('Y-m-d');
        $contact_phone = trim($_POST['lf_contact_phone']);

        if (empty($item_name) || empty($description)) {
            $error = "Item name and detailed description are required.";
        } else {
            $stmt = $conn->prepare("INSERT INTO lost_found_items 
                (lf_user_id, lf_booking_id, lf_type, lf_item_name, lf_category, lf_description, lf_train_info, lf_seat_coach, lf_incident_date, lf_contact_phone, lf_status)
                VALUES (?, ?, 'lost', ?, ?, ?, ?, ?, ?, ?, 'reported')");
            $stmt->bind_param("iisssssss", $user_id, $booking_id, $item_name, $category, $description, $train_info, $seat_coach, $incident_date, $contact_phone);
            if ($stmt->execute()) {
                $success = "Your Lost Item report has been logged! Our station crew will notify you if a match is found.";
            } else {
                $error = "Failed to submit report. Please try again.";
            }
            $stmt->close();
        }
    }
}

// 2. HANDLE CLAIM FOUND ITEM
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['submit_claim_item'])) {
    if ($user_id <= 0) {
        $error = "Please log in to claim a found item.";
    } else {
        $claim_lf_id = intval($_POST['claim_lf_id']);
        $claim_ref   = trim($_POST['claim_booking_ref']);
        $claim_proof = trim($_POST['claim_proof']);

        if ($claim_lf_id <= 0 || empty($claim_proof)) {
            $error = "Please provide proof of ownership (unique marks, contents, or ticket reference).";
        } else {
            $full_note = "Claimed by User #$user_id | Booking Ref: " . ($claim_ref ?: 'N/A') . " | Proof: " . $claim_proof;
            $stmt = $conn->prepare("UPDATE lost_found_items SET lf_status = 'claim_pending', lf_claim_note = ? WHERE lf_id = ? AND lf_type = 'found'");
            $stmt->bind_param("si", $full_note, $claim_lf_id);
            if ($stmt->execute()) {
                $success = "Claim request submitted! Present your E-Ticket & IC at the station counter for verification.";
            } else {
                $error = "Unable to submit claim request.";
            }
            $stmt->close();
        }
    }
}

// 3. HANDLE DELETE OWN LOST REPORT
if (isset($_GET['delete_report']) && $user_id > 0) {
    $del_id = intval($_GET['delete_report']);
    $conn->query("DELETE FROM lost_found_items WHERE lf_id = $del_id AND lf_user_id = $user_id AND lf_type = 'lost'");
    header("Location: lost_found.php?msg=deleted");
    exit();
}

if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $success = "Lost item report removed from your history.";
}

// Fetch Found Items Board (Items found by KTMB crew)
$search_q = trim($_GET['q'] ?? '');
$cat_filter = trim($_GET['cat'] ?? 'all');

$found_sql = "SELECT * FROM lost_found_items WHERE lf_type = 'found' AND lf_status IN ('found_at_station', 'claim_pending')";
if (!empty($search_q)) {
    $safe_q = $conn->real_escape_string($search_q);
    $found_sql .= " AND (lf_item_name LIKE '%$safe_q%' OR lf_description LIKE '%$safe_q%' OR lf_train_info LIKE '%$safe_q%')";
}
if ($cat_filter !== 'all' && !empty($cat_filter)) {
    $safe_c = $conn->real_escape_string($cat_filter);
    $found_sql .= " AND lf_category = '$safe_c'";
}
$found_sql .= " ORDER BY lf_id DESC";
$found_res = $conn->query($found_sql);
$found_items = [];
if ($found_res) {
    while ($f = $found_res->fetch_assoc()) {
        $found_items[] = $f;
    }
}

// Fetch Logged-in User's Lost Reports
$my_reports = [];
if ($user_id > 0) {
    $mr_res = $conn->query("SELECT * FROM lost_found_items WHERE lf_user_id = $user_id ORDER BY lf_id DESC");
    if ($mr_res) {
        while ($m = $mr_res->fetch_assoc()) {
            $my_reports[] = $m;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Lost &amp; Found Portal | KTM GO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        .lf-banner {
            background: linear-gradient(135deg, #091133 0%, #1e296b 100%);
            color: #ffffff;
            padding: 46px 0;
            border-bottom: 3px solid var(--accent);
        }
        .lf-banner h1 { font-size: 2rem; margin-bottom: 6px; }
        .lf-banner p { color: #cbd5e1; max-width: 680px; }

        .lf-section { padding: 38px 0 80px; }
        .lf-grid {
            display: grid;
            grid-template-columns: 390px 1fr;
            gap: 28px;
            align-items: start;
        }
        .lf-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.04);
            margin-bottom: 24px;
        }
        .lf-card h2 {
            font-size: 1.15rem;
            color: var(--primary);
            margin-bottom: 4px;
        }
        .lf-card p.sub {
            font-size: 0.84rem;
            color: #64748b;
            margin-bottom: 18px;
        }
        .lf-card .form-group { margin-bottom: 14px; }
        .lf-card label {
            display: block;
            font-size: 0.82rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 5px;
        }
        .lf-card input, .lf-card select, .lf-card textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1.5px solid #cbd5e1;
            border-radius: 9px;
            font-size: 0.9rem;
            background: #f8fafc;
            color: #0f172a;
            font-family: inherit;
        }
        .smart-autofill-box {
            background: #eef2ff;
            border: 1px solid #c7d2fe;
            border-radius: 10px;
            padding: 12px;
            margin-bottom: 16px;
        }
        .smart-autofill-box label {
            color: var(--primary);
            margin-bottom: 6px;
        }
        .btn-lf-submit {
            width: 100%;
            background: var(--primary);
            color: #ffffff;
            border: none;
            padding: 13px;
            border-radius: 10px;
            font-weight: 800;
            font-size: 0.94rem;
            cursor: pointer;
        }
        .btn-lf-submit:hover { background: var(--primary-light); }

        /* FOUND ITEMS BOARD */
        .board-filter {
            display: flex;
            gap: 10px;
            margin-bottom: 18px;
            flex-wrap: wrap;
        }
        .board-filter input { flex: 1; min-width: 200px; }
        .board-filter select { width: 170px; }

        .found-list {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }
        .found-item-box {
            border: 1.5px solid #e2e8f0;
            border-radius: 14px;
            padding: 18px;
            background: #f8fafc;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: border-color 0.2s;
        }
        .found-item-box:hover { border-color: var(--primary); background: #ffffff; }
        .cat-tag {
            display: inline-block;
            background: #e0e7ff;
            color: #1e40af;
            font-size: 0.72rem;
            font-weight: 800;
            padding: 3px 9px;
            border-radius: 50px;
            text-transform: uppercase;
        }
        .found-title {
            font-size: 1.05rem;
            font-weight: 800;
            color: #0f172a;
            margin: 8px 0 6px;
        }
        .found-meta {
            font-size: 0.8rem;
            color: #475569;
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px dashed #cbd5e1;
            line-height: 1.5;
        }
        .btn-claim {
            width: 100%;
            margin-top: 12px;
            background: var(--accent);
            color: #0f172a;
            border: none;
            padding: 9px 14px;
            border-radius: 8px;
            font-weight: 800;
            font-size: 0.85rem;
            cursor: pointer;
        }
        .btn-claim:hover { background: #d97706; color: #ffffff; }

        .status-pill {
            padding: 4px 10px;
            border-radius: 50px;
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            display: inline-block;
        }
        .st-reported { background: #fef3c7; color: #92400e; }
        .st-searching { background: #e0e7ff; color: #1e40af; }
        .st-found { background: #dcfce7; color: #15803d; }
        .st-pending { background: #ffedd5; color: #c2410c; }

        .lf-table { width: 100%; border-collapse: collapse; font-size: 0.86rem; }
        .lf-table th {
            text-align: left;
            padding: 10px 12px;
            background: #f8fafc;
            border-bottom: 2px solid #e2e8f0;
            color: #475569;
            font-size: 0.76rem;
            text-transform: uppercase;
        }
        .lf-table td {
            padding: 11px 12px;
            border-bottom: 1px solid #f1f5f9;
        }

        /* CLAIM MODAL */
        .modal-bg {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.6);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .modal-box {
            background: #ffffff;
            border-radius: 16px;
            max-width: 460px;
            width: 100%;
            overflow: hidden;
            box-shadow: 0 20px 40px rgba(15, 23, 42, 0.25);
        }
        .modal-head {
            background: var(--primary);
            color: #ffffff;
            padding: 18px 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 3px solid var(--accent);
        }
        .modal-body { padding: 22px; }
        .modal-body .form-group { margin-bottom: 14px; }
        .modal-body label { display: block; font-size: 0.82rem; font-weight: 700; margin-bottom: 5px; }
        .modal-body input, .modal-body textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1.5px solid #cbd5e1;
            border-radius: 8px;
            font-family: inherit;
        }

        @media (max-width: 900px) {
            .lf-grid, .found-list { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="lf-banner">
        <div class="container">
            <h1>🧳 Smart Lost &amp; Found Portal</h1>
            <p>Left something onboard an ETS or KTM train? Log a quick report auto-linked to your ticket or browse items recovered by our station crew.</p>
        </div>
    </div>

    <section class="lf-section">
        <div class="container">
            <?php if ($success): ?>
                <div style="background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0; padding:14px 18px; border-radius:10px; margin-bottom:22px; font-weight:600;">
                    ✅ <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div style="background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; padding:14px 18px; border-radius:10px; margin-bottom:22px; font-weight:600;">
                    ⚠️ <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <div class="lf-grid">
                <!-- LEFT COLUMN: SMART LOST ITEM REPORT FORM -->
                <div class="lf-card">
                    <h2>Report a Lost Item</h2>
                    <p class="sub">Select a recent trip to auto-fill your train &amp; seat details.</p>

                    <?php if ($user_id <= 0): ?>
                        <div style="background:#fffbeb; border:1px solid #fde68a; padding:16px; border-radius:10px; font-size:0.88rem; color:#92400e;">
                            Please <a href="login.php" style="font-weight:800; color:var(--primary);">Log In</a> to submit a lost item report and auto-fill your booking details.
                        </div>
                    <?php else: ?>
                        <form method="POST" action="">
                            <?php if (count($user_bookings) > 0): ?>
                                <div class="smart-autofill-box">
                                    <label for="bookingAutoSelect">✨ Quick Auto-Fill from My Bookings</label>
                                    <select id="bookingAutoSelect" name="lf_booking_id" onchange="autoFillTripDetails(this)">
                                        <option value="">-- Select a trip (Optional) --</option>
                                        <?php foreach ($user_bookings as $ub): 
                                            $ref_txt = '#KTM-' . str_pad($ub['bookings_id'], 5, '0', STR_PAD_LEFT);
                                            $t_str   = $ub['trains_name'] . ' (' . $ub['origin_code'] . ' -> ' . $ub['dest_code'] . ')';
                                            $d_str   = date('Y-m-d', strtotime($ub['schedules_departure_time']));
                                        ?>
                                            <option value="<?php echo $ub['bookings_id']; ?>"
                                                data-train="<?php echo htmlspecialchars($t_str, ENT_QUOTES); ?>"
                                                data-seat="<?php echo htmlspecialchars($ub['seats_str'], ENT_QUOTES); ?>"
                                                data-date="<?php echo $d_str; ?>">
                                                <?php echo htmlspecialchars("$ref_txt • $t_str (" . date('d M', strtotime($d_str)) . ")"); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>

                            <div class="form-group">
                                <label>Item Name *</label>
                                <input type="text" name="lf_item_name" placeholder="e.g. Navy Blue Laptop Bag, Wallet" required>
                            </div>

                            <div class="form-group">
                                <label>Item Category *</label>
                                <select name="lf_category" required>
                                    <option value="Electronics">Electronics (Phone, Laptop, Earbuds)</option>
                                    <option value="Bag / Luggage">Bag / Backpack / Luggage</option>
                                    <option value="Wallet / ID / Documents">Wallet / MyKad / Passport</option>
                                    <option value="Clothing / Accessories">Clothing / Glasses / Umbrella</option>
                                    <option value="Other">Other Personal Belongings</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label>Train &amp; Route</label>
                                <input type="text" name="lf_train_info" id="lfTrainInfo" placeholder="e.g. ETS Platinum 9321 (KLS -> BTW)">
                            </div>

                            <div class="form-group">
                                <label>Coach &amp; Seat Number</label>
                                <input type="text" name="lf_seat_coach" id="lfSeatCoach" placeholder="e.g. Coach B - 05A">
                            </div>

                            <div class="form-group">
                                <label>Date Lost</label>
                                <input type="date" name="lf_incident_date" id="lfIncidentDate" value="<?php echo date('Y-m-d'); ?>">
                            </div>

                            <div class="form-group">
                                <label>Contact Phone *</label>
                                <input type="text" name="lf_contact_phone" value="<?php echo htmlspecialchars($user_phone); ?>" placeholder="e.g. 012-3456789" required>
                            </div>

                            <div class="form-group">
                                <label>Detailed Description *</label>
                                <textarea name="lf_description" rows="3" placeholder="Color, brand, stickers, or specific items inside..." required></textarea>
                            </div>

                            <button type="submit" name="submit_lost_report" class="btn-lf-submit">Submit Lost Report</button>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- RIGHT COLUMN: FOUND ITEMS BOARD + MY REPORTS -->
                <div>
                    <!-- FOUND ITEMS BOARD -->
                    <div class="lf-card">
                        <h2>📦 Found Items Board (Station &amp; Train Crew)</h2>
                        <p class="sub">Items safely recovered by KTMB staff. Recognize your item? Click <strong>Claim This Item</strong>.</p>

                        <form method="GET" action="lost_found.php" class="board-filter">
                            <input type="text" name="q" value="<?php echo htmlspecialchars($search_q); ?>" placeholder="Search found items, train, or station...">
                            <select name="cat">
                                <option value="all">All Categories</option>
                                <option value="Electronics" <?php echo ($cat_filter === 'Electronics') ? 'selected' : ''; ?>>Electronics</option>
                                <option value="Bag / Luggage" <?php echo ($cat_filter === 'Bag / Luggage') ? 'selected' : ''; ?>>Bag / Luggage</option>
                                <option value="Wallet / ID / Documents" <?php echo ($cat_filter === 'Wallet / ID / Documents') ? 'selected' : ''; ?>>Wallet / Documents</option>
                                <option value="Clothing / Accessories" <?php echo ($cat_filter === 'Clothing / Accessories') ? 'selected' : ''; ?>>Clothing / Accessories</option>
                                <option value="Other" <?php echo ($cat_filter === 'Other') ? 'selected' : ''; ?>>Other</option>
                            </select>
                            <button type="submit" class="btn-primary btn-sm">Filter</button>
                        </form>

                        <?php if (count($found_items) > 0): ?>
                            <div class="found-list">
                                <?php foreach ($found_items as $fi): 
                                    $is_claimed = ($fi['lf_status'] === 'claim_pending');
                                ?>
                                    <div class="found-item-box">
                                        <div>
                                            <div style="display:flex; justify-content:space-between; align-items:center;">
                                                <span class="cat-tag"><?php echo htmlspecialchars($fi['lf_category']); ?></span>
                                                <span class="status-pill <?php echo $is_claimed ? 'st-pending' : 'st-found'; ?>">
                                                    <?php echo $is_claimed ? 'Verification Pending' : 'At Station Counter'; ?>
                                                </span>
                                            </div>
                                            <div class="found-title"><?php echo htmlspecialchars($fi['lf_item_name']); ?></div>
                                            <p style="font-size:0.84rem; color:#475569; line-height:1.45;">
                                                <?php echo htmlspecialchars($fi['lf_description']); ?>
                                            </p>
                                        </div>

                                        <div>
                                            <div class="found-meta">
                                                🚄 <strong>Train:</strong> <?php echo htmlspecialchars($fi['lf_train_info'] ?: 'KTMB Service'); ?><br>
                                                💺 <strong>Location:</strong> <?php echo htmlspecialchars($fi['lf_seat_coach'] ?: 'Cabin Area'); ?><br>
                                                📅 <strong>Found Date:</strong> <?php echo !empty($fi['lf_incident_date']) ? date('d M Y', strtotime($fi['lf_incident_date'])) : '-'; ?>
                                            </div>

                                            <?php if (!$is_claimed): ?>
                                                <button type="button" class="btn-claim"
                                                    data-id="<?php echo $fi['lf_id']; ?>"
                                                    data-name="<?php echo htmlspecialchars($fi['lf_item_name'], ENT_QUOTES); ?>"
                                                    onclick="openClaimModal(this)">
                                                    🙋 Claim This Item
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="btn-claim" style="background:#e2e8f0; color:#64748b; cursor:not-allowed;" disabled>
                                                    Claim Under Review
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div style="text-align:center; padding:30px; color:#64748b; background:#f8fafc; border-radius:12px;">
                                No found items match your search filter right now.
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- MY LOST ITEM REPORTS TRACKER -->
                    <?php if ($user_id > 0): ?>
                        <div class="lf-card">
                            <h2>📋 My Lost Item Reports (<?php echo count($my_reports); ?>)</h2>
                            <p class="sub">Track investigation updates from KTM GO Station Operations.</p>

                            <?php if (count($my_reports) > 0): ?>
                                <div style="overflow-x:auto;">
                                    <table class="lf-table">
                                        <thead>
                                            <tr>
                                                <th>Report ID</th>
                                                <th>Item</th>
                                                <th>Train &amp; Seat</th>
                                                <th>Status</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($my_reports as $mr): 
                                                $st = $mr['lf_status'];
                                                $st_cls = ($st === 'returned' || $st === 'found_at_station') ? 'st-found' : (($st === 'searching') ? 'st-searching' : 'st-reported');
                                            ?>
                                                <tr>
                                                    <td><strong>#LF-<?php echo str_pad($mr['lf_id'], 4, '0', STR_PAD_LEFT); ?></strong></td>
                                                    <td>
                                                        <strong><?php echo htmlspecialchars($mr['lf_item_name']); ?></strong><br>
                                                        <small style="color:#64748b;"><?php echo htmlspecialchars($mr['lf_category']); ?></small>
                                                    </td>
                                                    <td>
                                                        <?php echo htmlspecialchars($mr['lf_train_info'] ?: '-'); ?><br>
                                                        <small style="color:#64748b;"><?php echo htmlspecialchars($mr['lf_seat_coach'] ?: ''); ?></small>
                                                    </td>
                                                    <td><span class="status-pill <?php echo $st_cls; ?>"><?php echo htmlspecialchars(str_replace('_', ' ', $st)); ?></span></td>
                                                    <td>
                                                        <a href="lost_found.php?delete_report=<?php echo $mr['lf_id']; ?>"
                                                           style="color:#b91c1c; font-weight:700; font-size:0.8rem; text-decoration:none;"
                                                           onclick="return confirm('Delete this lost item report?');">
                                                            Delete
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p style="color:#64748b; font-size:0.88rem;">You have no active lost item reports.</p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- CLAIM VERIFICATION MODAL -->
    <div class="modal-bg" id="claimModal">
        <div class="modal-box">
            <div class="modal-head">
                <strong style="font-size:1.05rem;">🙋 Verify Ownership &amp; Claim</strong>
                <button type="button" onclick="closeClaimModal()" style="background:none; border:none; color:#ffffff; font-size:1.3rem; cursor:pointer;">✕</button>
            </div>
            <div class="modal-body">
                <p style="font-size:0.86rem; color:#475569; margin-bottom:14px;">
                    Claiming: <strong id="claimItemTitle" style="color:var(--primary);">-</strong>
                </p>
                <form method="POST" action="">
                    <input type="hidden" name="claim_lf_id" id="claimLfId">
                    <div class="form-group">
                        <label>Your Ticket / Booking Reference</label>
                        <input type="text" name="claim_booking_ref" placeholder="e.g. #KTM-00012">
                    </div>
                    <div class="form-group">
                        <label>Proof of Ownership *</label>
                        <textarea name="claim_proof" rows="3" placeholder="Describe wallpaper, serial number, contents inside bag, or unique marks..." required></textarea>
                    </div>
                    <button type="submit" name="submit_claim_item" class="btn-lf-submit">Submit Claim Verification</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function autoFillTripDetails(sel) {
            const opt = sel.options[sel.selectedIndex];
            if (!opt || !opt.value) return;
            document.getElementById('lfTrainInfo').value    = opt.getAttribute('data-train') || '';
            document.getElementById('lfSeatCoach').value    = opt.getAttribute('data-seat') || '';
            document.getElementById('lfIncidentDate').value = opt.getAttribute('data-date') || '';
        }

        function openClaimModal(btn) {
            <?php if ($user_id <= 0): ?>
                alert("Please log in first to submit an item claim.");
                window.location.href = "login.php";
                return;
            <?php endif; ?>
            document.getElementById('claimLfId').value = btn.getAttribute('data-id');
            document.getElementById('claimItemTitle').textContent = btn.getAttribute('data-name');
            document.getElementById('claimModal').style.display = 'flex';
        }

        function closeClaimModal() {
            document.getElementById('claimModal').style.display = 'none';
        }
    </script>
    <script src="../assets/js/script.js"></script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>