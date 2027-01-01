<?php
session_start();
require_once '../config/databases.php';

if (!isset($_SESSION['users_id'])) {
    header("Location: login.php");
    exit();
}

$user_id    = intval($_SESSION['users_id']);
$booking_id = isset($_GET['booking_id']) ? intval($_GET['booking_id']) : 0;

if ($booking_id <= 0) {
    header("Location: my_bookings.php");
    exit();
}

// Fetch booking + schedule + train + stations + payment
$stmt = $conn->prepare("SELECT 
                            b.*,
                            s.schedules_departure_time,
                            s.schedules_arrival_time,
                            s.schedules_ticket_price,
                            t.trains_name,
                            t.trains_type,
                            dep.stations_name AS origin_name,
                            dep.stations_code AS origin_code,
                            arr.stations_name AS dest_name,
                            arr.stations_code AS dest_code,
                            p.payments_transaction_id,
                            p.payments_method
                        FROM bookings b
                        INNER JOIN schedules s ON b.bookings_schedule_id = s.schedules_id
                        INNER JOIN trains t ON s.schedules_train_id = t.trains_id
                        INNER JOIN stations dep ON s.schedules_departure_station = dep.stations_id
                        INNER JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
                        LEFT JOIN payments p ON p.payments_booking_id = b.bookings_id
                        WHERE b.bookings_id = ? AND b.bookings_user_id = ?");
$stmt->bind_param("ii", $booking_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    header("Location: my_bookings.php");
    exit();
}
$ticket = $res->fetch_assoc();

// Kira harga asal & diskaun baucar
$original_total  = floatval($ticket['schedules_ticket_price']) * intval($ticket['bookings_quantity']);
$total_paid      = floatval($ticket['bookings_total_price']);
$discount_amount = max(0, $original_total - $total_paid);
$has_discount    = ($discount_amount > 0.009);

// Fetch passenger & seat list
$pax_list = [];
$pax_stmt = $conn->prepare("SELECT * FROM booking_passengers WHERE bp_booking_id = ? ORDER BY bp_id ASC");
$pax_stmt->bind_param("i", $booking_id);
$pax_stmt->execute();
$pax_res = $pax_stmt->get_result();
while ($prow = $pax_res->fetch_assoc()) {
    $pax_list[] = $prow;
}
$pax_stmt->close();

$booking_ref = "KTM-" . str_pad($booking_id, 5, '0', STR_PAD_LEFT);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>E-Ticket <?php echo $booking_ref; ?> | KTM GO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        .eticket-wrapper {
            padding: 45px 0 80px;
        }
        .eticket-actions {
            max-width: 760px;
            margin: 0 auto 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }
        .boarding-pass {
            max-width: 760px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 18px;
            border: 1px solid #cbd5e1;
            box-shadow: 0 18px 40px rgba(15, 31, 92, 0.1);
            overflow: hidden;
        }
        .bp-header {
            background: linear-gradient(135deg, #0b1644 0%, #1d3587 100%);
            color: #ffffff;
            padding: 24px 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 4px solid var(--accent);
        }
        .bp-brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .bp-brand img {
            height: 36px;
            background: #ffffff;
            padding: 4px 8px;
            border-radius: 6px;
        }
        .bp-body {
            padding: 32px;
        }
        .bp-route {
            display: grid;
            grid-template-columns: 1fr auto 1fr;
            align-items: center;
            gap: 20px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 22px 26px;
            margin-bottom: 24px;
        }
        .station-code {
            font-size: 2rem;
            font-weight: 800;
            color: var(--primary);
            line-height: 1.1;
        }
        .station-full {
            font-size: 0.88rem;
            color: #475569;
            font-weight: 600;
            margin-top: 4px;
        }
        .bp-time {
            font-size: 0.95rem;
            font-weight: 800;
            color: #0f172a;
            margin-top: 8px;
        }
        .bp-meta-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            padding-bottom: 24px;
            border-bottom: 2px dashed #cbd5e1;
            margin-bottom: 24px;
        }
        .meta-item span {
            display: block;
            font-size: 0.74rem;
            text-transform: uppercase;
            color: #64748b;
            font-weight: 700;
            margin-bottom: 4px;
        }
        .meta-item strong {
            font-size: 0.95rem;
            color: #0f172a;
        }
        .pax-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
        }
        .pax-table th {
            text-align: left;
            font-size: 0.76rem;
            text-transform: uppercase;
            color: #64748b;
            padding: 10px 12px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        .pax-table td {
            padding: 12px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.92rem;
        }
        .seat-pill {
            background: var(--primary);
            color: #ffffff;
            padding: 4px 12px;
            border-radius: 50px;
            font-weight: 800;
            font-size: 0.82rem;
        }
        .payment-summary-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 16px 20px;
            margin-top: 10px;
        }
        .pay-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.9rem;
            padding: 4px 0;
            color: #475569;
        }
        .pay-row.discount {
            color: #15803d;
            font-weight: 700;
        }
        .pay-row.total {
            border-top: 1px dashed #cbd5e1;
            margin-top: 8px;
            padding-top: 10px;
            font-size: 1.05rem;
            font-weight: 800;
            color: var(--primary);
        }
        .voucher-badge-inline {
            display: inline-block;
            background: #dcfce7;
            color: #15803d;
            font-size: 0.72rem;
            font-weight: 800;
            padding: 2px 8px;
            border-radius: 50px;
            margin-left: 6px;
        }
        .bp-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            background: #f8fafc;
            padding: 20px 32px;
            border-top: 1px solid #e2e8f0;
        }
        .qr-box {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        @media print {
            .navbar, .eticket-actions { display: none !important; }
            body { background: #ffffff; }
            .eticket-wrapper { padding: 0; }
            .boarding-pass { box-shadow: none; border: 1.5px solid #000000; }
        }
        @media (max-width: 700px) {
            .bp-route { grid-template-columns: 1fr; text-align: center; }
            .bp-meta-grid { grid-template-columns: repeat(2, 1fr); }
            .bp-footer { flex-direction: column; text-align: center; }
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <section class="eticket-wrapper">
        <div class="container">
            <div class="eticket-actions">
                <a href="my_bookings.php" class="btn-outline btn-sm">← Back to My Bookings</a>
                <button type="button" onclick="window.print()" class="btn-primary btn-sm">🖨️ Print / Save PDF E-Ticket</button>
            </div>

            <div class="boarding-pass">
                <div class="bp-header">
                    <div class="bp-brand">
                        <img src="../assets/images/ktmb-logo.png" alt="KTMB" onerror="this.style.display='none'">
                        <div>
                            <div style="font-weight:800; font-size:1.15rem;">KTM GO E-TICKET</div>
                            <div style="font-size:0.78rem; color:#cbd5e1;">Official Electronic Boarding Pass</div>
                        </div>
                    </div>
                    <div style="text-align:right;">
                        <div style="font-size:0.74rem; color:#fde68a; font-weight:700; text-transform:uppercase;">Booking Ref</div>
                        <div style="font-size:1.25rem; font-weight:800;"><?php echo $booking_ref; ?></div>
                    </div>
                </div>

                <div class="bp-body">
                    <div class="bp-route">
                        <div>
                            <div class="station-code"><?php echo htmlspecialchars($ticket['origin_code']); ?></div>
                            <div class="station-full"><?php echo htmlspecialchars($ticket['origin_name']); ?></div>
                            <div class="bp-time"><?php echo date('d M Y, h:i A', strtotime($ticket['schedules_departure_time'])); ?></div>
                        </div>

                        <div style="text-align:center;">
                            <div style="font-size:0.78rem; font-weight:700; color:#64748b; text-transform:uppercase;">Direct Train</div>
                            <div style="font-size:1.5rem; color:var(--accent); font-weight:800;">➔</div>
                            <div style="font-size:0.82rem; font-weight:700; color:var(--primary);"><?php echo htmlspecialchars($ticket['trains_name']); ?></div>
                        </div>

                        <div style="text-align:right;">
                            <div class="station-code"><?php echo htmlspecialchars($ticket['dest_code']); ?></div>
                            <div class="station-full"><?php echo htmlspecialchars($ticket['dest_name']); ?></div>
                            <div class="bp-time"><?php echo date('d M Y, h:i A', strtotime($ticket['schedules_arrival_time'])); ?></div>
                        </div>
                    </div>

                    <div class="bp-meta-grid">
                        <div class="meta-item">
                            <span>Service Type</span>
                            <strong><?php echo htmlspecialchars($ticket['trains_type']); ?></strong>
                        </div>
                        <div class="meta-item">
                            <span>Transaction ID</span>
                            <strong><?php echo htmlspecialchars($ticket['payments_transaction_id'] ?? '-'); ?></strong>
                        </div>
                        <div class="meta-item">
                            <span>Total Paid</span>
                            <strong>
                                <?php if ($has_discount): ?>
                                    <span style="text-decoration:line-through; color:#94a3b8; font-size:0.8rem; display:block;">RM <?php echo number_format($original_total, 2); ?></span>
                                <?php endif; ?>
                                RM <?php echo number_format($total_paid, 2); ?>
                            </strong>
                        </div>
                        <div class="meta-item">
                            <span>Ticket Status</span>
                            <strong style="color:#15803d; text-transform:uppercase;"><?php echo htmlspecialchars($ticket['bookings_status']); ?></strong>
                        </div>
                    </div>

                    <h3 style="color:var(--primary); font-size:1rem; margin-bottom:12px;">Passenger &amp; Seat Manifest</h3>
                    <table class="pax-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Passenger Full Name</th>
                                <th>MyKad / Passport</th>
                                <th>Coach &amp; Seat</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($pax_list) > 0): ?>
                                <?php foreach ($pax_list as $i => $pax): ?>
                                    <tr>
                                        <td><?php echo $i + 1; ?></td>
                                        <td><strong><?php echo htmlspecialchars($pax['bp_passenger_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($pax['bp_passenger_ic']); ?></td>
                                        <td><span class="seat-pill">Seat <?php echo htmlspecialchars($pax['bp_seat_number']); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td>1</td>
                                    <td><strong><?php echo htmlspecialchars($_SESSION['users_full_name']); ?></strong></td>
                                    <td>-</td>
                                    <td><span class="seat-pill"><?php echo intval($ticket['bookings_quantity']); ?> Ticket(s)</span></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>

                    <div class="payment-summary-box">
                        <div class="pay-row">
                            <span>Ticket Subtotal (<?php echo intval($ticket['bookings_quantity']); ?> pax × RM <?php echo number_format(floatval($ticket['schedules_ticket_price']), 2); ?>)</span>
                            <span>RM <?php echo number_format($original_total, 2); ?></span>
                        </div>
                        <?php if ($has_discount): ?>
                            <div class="pay-row discount">
                                <span>🎟️ Reward Voucher Discount <span class="voucher-badge-inline">APPLIED</span></span>
                                <span>- RM <?php echo number_format($discount_amount, 2); ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="pay-row total">
                            <span>Total Paid (<?php echo htmlspecialchars($ticket['payments_method'] ?? 'Online Payment'); ?>)</span>
                            <span>RM <?php echo number_format($total_paid, 2); ?></span>
                        </div>
                    </div>
                </div>

                <div class="bp-footer">
                    <div class="qr-box">
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=76x76&data=<?php echo urlencode($booking_ref . '|' . ($ticket['payments_transaction_id'] ?? 'KTMGO')); ?>" alt="Gate QR" style="border-radius:6px; border:1px solid #cbd5e1; padding:3px; background:#ffffff;">
                        <div style="text-align:left;">
                            <strong style="font-size:0.88rem; color:#0f172a; display:block;">Gate Boarding QR Code</strong>
                            <span style="font-size:0.78rem; color:#64748b;">Scan this code at the KTMB departure gate 20 minutes prior to departure.</span>
                        </div>
                    </div>
                    <div style="font-size:0.78rem; color:#64748b; text-align:right;">
                        Issued on <?php echo date('d M Y, h:i A', strtotime($ticket['bookings_booking_date'])); ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <script src="../assets/js/script.js"></script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>