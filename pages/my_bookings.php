<?php
session_start();
require_once '../config/databases.php';

if (!isset($_SESSION['users_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = intval($_SESSION['users_id']);
$message = "";
$error   = "";

// Handle Cancel Booking & Refund Request
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['cancel_booking_id'])) {
    $cancel_id = intval($_POST['cancel_booking_id']);
    $reason    = trim($_POST['cancel_reason'] ?? 'Change of travel plans');

    // Verify booking belongs to user and is currently 'confirmed'
    $chk = $conn->prepare("SELECT bookings_id, bookings_status, bookings_total_price FROM bookings WHERE bookings_id = ? AND bookings_user_id = ?");
    $chk->bind_param("ii", $cancel_id, $user_id);
    $chk->execute();
    $res = $chk->get_result();

    if ($res->num_rows === 1) {
        $bk = $res->fetch_assoc();
        if ($bk['bookings_status'] === 'confirmed') {
            $upd = $conn->prepare("UPDATE bookings SET bookings_status = 'refund_requested', bookings_cancel_reason = ? WHERE bookings_id = ?");
            $upd->bind_param("si", $reason, $cancel_id);
            if ($upd->execute()) {
                $message = "Booking #KTM-" . str_pad($cancel_id, 5, '0', STR_PAD_LEFT) . " has been cancelled. Your seat(s) have been released and your refund request (RM " . number_format($bk['bookings_total_price'], 2) . ") is now pending Admin approval.";
            } else {
                $error = "Unable to cancel booking. Please try again.";
            }
            $upd->close();
        } else {
            $error = "Only confirmed bookings can be cancelled.";
        }
    } else {
        $error = "Booking record not found.";
    }
    $chk->close();
}

// Fetch all bookings belonging to the logged-in user along with assigned seats
$stmt = $conn->prepare("SELECT 
                            b.bookings_id,
                            b.bookings_booking_date,
                            b.bookings_quantity,
                            b.bookings_total_price,
                            b.bookings_status,
                            b.bookings_cancel_reason,
                            p.payments_transaction_id,
                            p.payments_method,
                            s.schedules_departure_time,
                            s.schedules_arrival_time,
                            t.trains_name,
                            t.trains_type,
                            dep.stations_name AS origin_name,
                            dep.stations_code AS origin_code,
                            arr.stations_name AS dest_name,
                            arr.stations_code AS dest_code,
                            GROUP_CONCAT(bp.bp_seat_number ORDER BY bp.bp_id ASC SEPARATOR ', ') AS seat_list
                        FROM bookings b
                        LEFT JOIN payments p ON p.payments_booking_id = b.bookings_id
                        LEFT JOIN booking_passengers bp ON bp.bp_booking_id = b.bookings_id
                        INNER JOIN schedules s ON b.bookings_schedule_id = s.schedules_id
                        INNER JOIN trains t ON s.schedules_train_id = t.trains_id
                        INNER JOIN stations dep ON s.schedules_departure_station = dep.stations_id
                        INNER JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
                        WHERE b.bookings_user_id = ?
                        GROUP BY b.bookings_id
                        ORDER BY b.bookings_booking_date DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$bookings_res = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookings | KTM GO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        .page-banner {
            background: linear-gradient(135deg, #0b1644 0%, #1d3587 100%);
            color: #ffffff;
            padding: 45px 0;
            border-bottom: 4px solid var(--accent);
        }
        .bookings-section {
            padding: 40px 0 80px;
        }
        .booking-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-left: 5px solid var(--primary);
            border-radius: 14px;
            padding: 24px 28px;
            margin-bottom: 18px;
            display: grid;
            grid-template-columns: 1.6fr 1fr auto;
            gap: 20px;
            align-items: center;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.04);
        }
        .ref-tag {
            font-size: 0.78rem;
            font-weight: 800;
            color: var(--primary);
            background: #eef2ff;
            padding: 4px 10px;
            border-radius: 6px;
            display: inline-block;
            margin-bottom: 8px;
        }
        .status-badge {
            font-size: 0.75rem;
            font-weight: 800;
            padding: 4px 10px;
            border-radius: 50px;
            text-transform: uppercase;
            margin-left: 6px;
        }
        .status-confirmed { background: #dcfce7; color: #15803d; }
        .status-refund_requested { background: #fef3c7; color: #b45309; }
        .status-refunded { background: #e0e7ff; color: #1e40af; }
        .status-cancelled { background: #fee2e2; color: #b91c1c; }

        .route-title {
            font-size: 1.2rem;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 6px;
        }
        .meta-text {
            font-size: 0.88rem;
            color: #64748b;
            line-height: 1.6;
        }
        .seat-badge {
            display: inline-block;
            margin-top: 6px;
            background: #fef3c7;
            color: #92400e;
            font-size: 0.8rem;
            font-weight: 700;
            padding: 3px 10px;
            border-radius: 6px;
        }
        .action-stack {
            display: flex;
            flex-direction: column;
            gap: 8px;
            min-width: 175px;
        }
        .btn-ticket {
            background: var(--accent);
            color: #0f172a;
            text-decoration: none;
            font-weight: 800;
            padding: 10px 16px;
            border-radius: 8px;
            font-size: 0.88rem;
            text-align: center;
            transition: background 0.2s;
        }
        .btn-ticket:hover {
            background: var(--accent-hover);
            color: #ffffff;
        }
        .btn-cancel-open {
            background: #fff1f2;
            color: #be123c;
            border: 1px solid #fecdd3;
            font-weight: 700;
            padding: 9px 16px;
            border-radius: 8px;
            font-size: 0.85rem;
            cursor: pointer;
            transition: background 0.2s;
        }
        .btn-cancel-open:hover {
            background: #ffe4e6;
        }

        /* Cancel Modal */
        .modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            z-index: 999;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .modal-box {
            background: #ffffff;
            border-radius: 16px;
            max-width: 440px;
            width: 100%;
            padding: 28px;
            box-shadow: 0 20px 40px rgba(15, 23, 42, 0.2);
        }
        .modal-box h3 { color: var(--primary); margin-bottom: 8px; }
        .modal-box select, .modal-box textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1.5px solid #cbd5e1;
            border-radius: 8px;
            margin-top: 6px;
            margin-bottom: 16px;
            font-size: 0.9rem;
        }
        @media (max-width: 850px) {
            .booking-card { grid-template-columns: 1fr; }
            .action-stack { width: 100%; }
        }
    </style>
</head>
<body>

    <?php include '../includes/navbar.php'; ?>

    <div class="page-banner">
        <div class="container">
            <h1>My Ticket Bookings</h1>
            <p style="color:#cbd5e1;">View your journey history, download electronic boarding passes, or request a cancellation &amp; refund.</p>
        </div>
    </div>

    <section class="bookings-section">
        <div class="container">
            <?php if ($message): ?>
                <div style="background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0; padding:14px 18px; border-radius:10px; margin-bottom:22px; font-weight:600;">
                    ✅ <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div style="background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; padding:14px 18px; border-radius:10px; margin-bottom:22px; font-weight:600;">
                    ⚠️ <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if ($bookings_res && $bookings_res->num_rows > 0): ?>
                <?php while ($b = $bookings_res->fetch_assoc()): 
                    $ref    = "KTM-" . str_pad($b['bookings_id'], 5, '0', STR_PAD_LEFT);
                    $status = $b['bookings_status'];
                    $status_label = str_replace('_', ' ', $status);
                ?>
                    <div class="booking-card">
                        <div>
                            <span class="ref-tag">#<?php echo $ref; ?></span>
                            <span class="status-badge status-<?php echo htmlspecialchars($status); ?>">
                                <?php echo htmlspecialchars($status_label); ?>
                            </span>
                            <div class="route-title">
                                <?php echo htmlspecialchars($b['origin_name']); ?> (<?php echo htmlspecialchars($b['origin_code']); ?>) ➔ <?php echo htmlspecialchars($b['dest_name']); ?> (<?php echo htmlspecialchars($b['dest_code']); ?>)
                            </div>
                            <div class="meta-text">
                                🚆 <strong><?php echo htmlspecialchars($b['trains_name']); ?></strong> (<?php echo htmlspecialchars($b['trains_type']); ?>) • 
                                📅 <?php echo date('d M Y, h:i A', strtotime($b['schedules_departure_time'])); ?>
                            </div>
                            <?php if (!empty($b['seat_list'])): ?>
                                <div class="seat-badge">💺 Assigned Seats: <?php echo htmlspecialchars($b['seat_list']); ?></div>
                            <?php endif; ?>
                            <?php if (!empty($b['bookings_cancel_reason'])): ?>
                                <div style="font-size:0.8rem; color:#b45309; margin-top:6px;">
                                    ℹ️ Cancellation Reason: <?php echo htmlspecialchars($b['bookings_cancel_reason']); ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div>
                            <div style="font-size:0.85rem; color:#64748b;">Total Paid (<?php echo intval($b['bookings_quantity']); ?> pax)</div>
                            <div style="font-size:1.3rem; font-weight:800; color:var(--primary);">RM <?php echo number_format(floatval($b['bookings_total_price']), 2); ?></div>
                            <div style="font-size:0.78rem; color:#64748b;"><?php echo htmlspecialchars($b['payments_method'] ?: 'Online Payment'); ?></div>
                        </div>

                        <div class="action-stack">
                            <?php if ($status === 'confirmed'): ?>
                                <a href="eticket.php?booking_id=<?php echo $b['bookings_id']; ?>" class="btn-ticket">
                                    🎫 View E-Ticket
                                </a>
                                <button type="button" class="btn-cancel-open" onclick="openCancelModal(<?php echo $b['bookings_id']; ?>, '<?php echo $ref; ?>', '<?php echo number_format(floatval($b['bookings_total_price']), 2); ?>')">
                                    ✕ Cancel &amp; Refund
                                </button>
                            <?php elseif ($status === 'refund_requested'): ?>
                                <span style="font-size:0.8rem; color:#b45309; font-weight:700; text-align:center; background:#fef3c7; padding:8px 12px; border-radius:8px;">
                                    ⏳ Refund Pending Admin Approval
                                </span>
                            <?php elseif ($status === 'refunded'): ?>
                                <span style="font-size:0.8rem; color:#1e40af; font-weight:700; text-align:center; background:#e0e7ff; padding:8px 12px; border-radius:8px;">
                                    💸 Refund Approved &amp; Processed
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:14px; padding:50px 20px; text-align:center;">
                    <h3 style="color:var(--primary); margin-bottom:8px;">No Bookings Yet</h3>
                    <p style="color:#64748b; margin-bottom:20px;">You haven't purchased any train tickets yet. Start exploring routes across Malaysia!</p>
                    <a href="booking.php" class="btn-primary">Book Your First Ticket</a>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- CANCEL & REFUND MODAL -->
    <div class="modal-backdrop" id="cancelModal">
        <div class="modal-box">
            <h3>Cancel Booking &amp; Request Refund</h3>
            <p style="font-size:0.88rem; color:#64748b; margin-bottom:16px;">
                Are you sure you want to cancel booking <strong id="modalRefLabel"></strong>? Your reserved seats will be released immediately, and a refund of <strong>RM <span id="modalRefundAmt"></span></strong> will be submitted to Admin.
            </p>
            <form method="POST" action="">
                <input type="hidden" name="cancel_booking_id" id="modalBookingId" value="">
                <label style="font-size:0.82rem; font-weight:700; color:#334155;">Reason for Cancellation</label>
                <select name="cancel_reason" required>
                    <option value="Change of travel plans">Change of travel plans</option>
                    <option value="Medical / Personal emergency">Medical / Personal emergency</option>
                    <option value="Booked wrong date or time">Booked wrong date or time</option>
                    <option value="Other personal reasons">Other personal reasons</option>
                </select>

                <div style="display:flex; gap:10px; justify-content:flex-end;">
                    <button type="button" onclick="closeCancelModal()" style="padding:10px 16px; border:1px solid #cbd5e1; background:#ffffff; border-radius:8px; font-weight:700; cursor:pointer;">Keep Ticket</button>
                    <button type="submit" style="padding:10px 16px; border:none; background:#dc2626; color:#ffffff; border-radius:8px; font-weight:700; cursor:pointer;">Confirm Cancel &amp; Refund</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openCancelModal(id, ref, amount) {
            document.getElementById('modalBookingId').value = id;
            document.getElementById('modalRefLabel').textContent = '#' + ref;
            document.getElementById('modalRefundAmt').textContent = amount;
            document.getElementById('cancelModal').style.display = 'flex';
        }
        function closeCancelModal() {
            document.getElementById('cancelModal').style.display = 'none';
        }
    </script>
    <script src="../assets/js/script.js"></script>
</body>
</html>