<?php
session_start();
require_once __DIR__ . '/../config/databases.php';
if (file_exists(__DIR__ . '/../includes/logger.php')) {
    require_once __DIR__ . '/../includes/logger.php';
}

// Security check: Only allow logged-in users
if (!isset($_SESSION['users_id'])) {
    header("Location: login.php");
    exit();
}

$user_id   = intval($_SESSION['users_id']);
$user_role = $_SESSION['users_role'] ?? 'user';
$success   = "";
$error     = "";

// Handle refund request submission
if (isset($_GET['request_refund'])) {
    $bk_id = intval($_GET['request_refund']);

    // Verify booking belongs to the logged-in user and is currently confirmed
    $chk = $conn->prepare("SELECT bookings_id, bookings_status FROM bookings WHERE bookings_id = ? AND bookings_user_id = ? LIMIT 1");
    $chk->bind_param("ii", $bk_id, $user_id);
    $chk->execute();
    $chk_res = $chk->get_result();

    if ($chk_res && $chk_res->num_rows === 1) {
        $bk_row = $chk_res->fetch_assoc();
        if ($bk_row['bookings_status'] === 'confirmed') {
            $upd = $conn->prepare("UPDATE bookings SET bookings_status = 'refund_requested' WHERE bookings_id = ? AND bookings_user_id = ?");
            $upd->bind_param("ii", $bk_id, $user_id);
            if ($upd->execute()) {
                $ref_code = '#KTM-' . str_pad($bk_id, 5, '0', STR_PAD_LEFT);
                if (function_exists('logActivity')) {
                    logActivity($conn, $user_id, $user_role, 'REFUND_REQUEST', "Submitted a refund request for booking {$ref_code}.");
                }
                $success = "Refund request submitted for booking {$ref_code}. An administrator will review your request shortly.";
            } else {
                $error = "Failed to submit refund request. Please try again.";
            }
            $upd->close();
        } else {
            $error = "Only confirmed bookings are eligible for a refund request.";
        }
    } else {
        $error = "Booking record not found or access denied.";
    }
    $chk->close();
}

// Fetch user's bookings with schedule, train, station, and payment details
$bookings = [];
$stmt = $conn->prepare("
    SELECT b.*,
           t.trains_name, t.trains_type,
           dep.stations_name AS origin_name, dep.stations_code AS origin_code,
           arr.stations_name AS dest_name, arr.stations_code AS dest_code,
           s.schedules_departure_time, s.schedules_arrival_time,
           p.payments_transaction_id, p.payments_method, p.payments_status
    FROM bookings b
    LEFT JOIN schedules s ON b.bookings_schedule_id = s.schedules_id
    LEFT JOIN trains t ON s.schedules_train_id = t.trains_id
    LEFT JOIN stations dep ON s.schedules_departure_station = dep.stations_id
    LEFT JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
    LEFT JOIN payments p ON p.payments_booking_id = b.bookings_id
    WHERE b.bookings_user_id = ?
    ORDER BY b.bookings_id DESC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res) {
    $px_stmt = $conn->prepare("SELECT bp_seat_number, bp_passenger_name FROM booking_passengers WHERE bp_booking_id = ? ORDER BY bp_id ASC");
    while ($row = $res->fetch_assoc()) {
        $bid = intval($row['bookings_id']);
        $seats = [];
        $px_stmt->bind_param("i", $bid);
        $px_stmt->execute();
        $px_res = $px_stmt->get_result();
        if ($px_res) {
            while ($px = $px_res->fetch_assoc()) {
                $seats[] = $px['bp_seat_number'] . ' (' . $px['bp_passenger_name'] . ')';
            }
        }
        $row['seat_list'] = $seats;
        $bookings[] = $row;
    }
    $px_stmt->close();
}
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookings | KTM GO</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .page-wrap { max-width: 1120px; margin: 40px auto; padding: 0 20px 60px; }
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 24px;
        }
        .page-header h1 { color: #0f1f5c; font-size: 1.65rem; font-weight: 800; margin: 0; }
        .page-header p { color: #64748b; font-size: 0.92rem; margin: 4px 0 0; }
        .alert-success {
            background: #f0fdf4;
            color: #15803d;
            border: 1px solid #bbf7d0;
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 18px;
            font-weight: 600;
            font-size: 0.9rem;
        }
        .alert-error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 18px;
            font-weight: 600;
            font-size: 0.9rem;
        }
        .booking-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 22px 24px;
            margin-bottom: 18px;
            box-shadow: 0 6px 20px rgba(15, 31, 92, 0.05);
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .booking-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            border-bottom: 1px dashed #cbd5e1;
            padding-bottom: 12px;
        }
        .ref-badge { font-weight: 800; color: #0f1f5c; font-size: 1rem; }
        .status-badge {
            padding: 4px 12px;
            border-radius: 50px;
            font-size: 0.74rem;
            font-weight: 800;
            text-transform: uppercase;
        }
        .st-confirmed { background: #dcfce7; color: #15803d; }
        .st-refund_requested { background: #fef3c7; color: #92400e; }
        .st-refunded { background: #e0e7ff; color: #1e40af; }
        .st-cancelled { background: #fee2e2; color: #b91c1c; }
        .booking-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            font-size: 0.88rem;
        }
        .meta-label { color: #64748b; font-size: 0.74rem; text-transform: uppercase; font-weight: 700; display: block; margin-bottom: 2px; }
        .booking-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
            padding-top: 8px;
            border-top: 1px solid #f1f5f9;
        }
        .btn-sm-act {
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 0.82rem;
            font-weight: 700;
            text-decoration: none;
            display: inline-block;
        }
        .btn-pdf { background: #0f1f5c; color: #ffffff; }
        .btn-pdf:hover { background: #2b4cb8; }
        .btn-refund { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .btn-refund:hover { background: #fee2e2; }
        .empty-state {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 48px 24px;
            text-align: center;
            color: #64748b;
        }
    </style>
</head>
<body>

    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <main class="page-wrap">
        <div class="page-header">
            <div>
                <h1>My Bookings</h1>
                <p>View your upcoming train journeys, download e-tickets, or request a refund.</p>
            </div>
            <a href="booking.php" class="btn-primary btn-sm">+ Book New Ticket</a>
        </div>

        <?php if (!empty($success)): ?>
            <div class="alert-success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if (!empty($error)): ?>
            <div class="alert-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <?php if (count($bookings) > 0): ?>
            <?php foreach ($bookings as $bk): 
                $ref    = '#KTM-' . str_pad($bk['bookings_id'], 5, '0', STR_PAD_LEFT);
                $status = $bk['bookings_status'];
                $st_cls = 'st-' . preg_replace('/[^a-z_]/', '', strtolower($status));
                $dep_dt = !empty($bk['schedules_departure_time']) ? date('d M Y, h:i A', strtotime($bk['schedules_departure_time'])) : '-';
                $arr_dt = !empty($bk['schedules_arrival_time']) ? date('d M Y, h:i A', strtotime($bk['schedules_arrival_time'])) : '-';
            ?>
                <div class="booking-card">
                    <div class="booking-top">
                        <div>
                            <span class="ref-badge"><?php echo $ref; ?></span>
                            <span style="color:#64748b; font-size:0.84rem; margin-left:8px;">
                                <?php echo htmlspecialchars($bk['trains_name'] ?? 'Train', ENT_QUOTES, 'UTF-8'); ?>
                                <?php if (!empty($bk['trains_type'])): ?>
                                    (<?php echo htmlspecialchars($bk['trains_type'], ENT_QUOTES, 'UTF-8'); ?>)
                                <?php endif; ?>
                            </span>
                        </div>
                        <span class="status-badge <?php echo $st_cls; ?>">
                            <?php echo htmlspecialchars(strtoupper(str_replace('_', ' ', $status)), ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>

                    <div class="booking-grid">
                        <div>
                            <span class="meta-label">Route</span>
                            <strong><?php echo htmlspecialchars(($bk['origin_name'] ?? '-') . ' (' . ($bk['origin_code'] ?? '-') . ')', ENT_QUOTES, 'UTF-8'); ?></strong>
                            →
                            <strong><?php echo htmlspecialchars(($bk['dest_name'] ?? '-') . ' (' . ($bk['dest_code'] ?? '-') . ')', ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                        <div>
                            <span class="meta-label">Departure</span>
                            <?php echo $dep_dt; ?>
                        </div>
                        <div>
                            <span class="meta-label">Arrival</span>
                            <?php echo $arr_dt; ?>
                        </div>
                        <div>
                            <span class="meta-label">Passengers &amp; Total</span>
                            <?php echo intval($bk['bookings_quantity']); ?> pax • <strong>RM <?php echo number_format(floatval($bk['bookings_total_price']), 2); ?></strong>
                        </div>
                    </div>

                    <?php if (!empty($bk['seat_list'])): ?>
                        <div style="font-size:0.83rem; color:#334155;">
                            <span class="meta-label" style="display:inline; margin-right:6px;">Seats:</span>
                            <?php echo htmlspecialchars(implode(', ', $bk['seat_list']), ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>

                    <div class="booking-actions">
                        <a href="ticket_pdf.php?booking_id=<?php echo intval($bk['bookings_id']); ?>" class="btn-sm-act btn-pdf" target="_blank">
                            Download E-Ticket (PDF)
                        </a>
                        <?php if ($status === 'confirmed'): ?>
                            <a href="my_bookings.php?request_refund=<?php echo intval($bk['bookings_id']); ?>"
                               class="btn-sm-act btn-refund"
                               onclick="return confirm('Are you sure you want to request a refund for <?php echo $ref; ?>?');">
                                Request Refund
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-state">
                <h3 style="color:#0f1f5c; margin-bottom:8px;">No Bookings Yet</h3>
                <p style="margin-bottom:18px;">You haven't booked any train tickets yet. Start planning your journey today.</p>
                <a href="booking.php" class="btn-primary btn-sm">Search Train Schedules</a>
            </div>
        <?php endif; ?>
    </main>

    <script src="../assets/js/script.js"></script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>