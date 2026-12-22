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
    header("Location: booking.php");
    exit();
}

// Fetch complete booking, user, payment, schedule, train, and station details
$stmt = $conn->prepare("SELECT 
                            b.bookings_id,
                            b.bookings_booking_date,
                            b.bookings_quantity,
                            b.bookings_total_price,
                            b.bookings_status,
                            u.users_full_name,
                            u.users_ic_number,
                            u.users_email,
                            p.payments_transaction_id,
                            p.payments_method,
                            s.schedules_departure_time,
                            s.schedules_arrival_time,
                            t.trains_name,
                            t.trains_type,
                            dep.stations_name AS origin_name,
                            dep.stations_code AS origin_code,
                            arr.stations_name AS dest_name,
                            arr.stations_code AS dest_code
                        FROM bookings b
                        INNER JOIN users u ON b.bookings_user_id = u.users_id
                        LEFT JOIN payments p ON p.payments_booking_id = b.bookings_id
                        INNER JOIN schedules s ON b.bookings_schedule_id = s.schedules_id
                        INNER JOIN trains t ON s.schedules_train_id = t.trains_id
                        INNER JOIN stations dep ON s.schedules_departure_station = dep.stations_id
                        INNER JOIN stations arr ON s.schedules_arrival_station = arr.stations_id
                        WHERE b.bookings_id = ? AND b.bookings_user_id = ?");
$stmt->bind_param("ii", $booking_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Ticket not found or unauthorized access.");
}

$ticket = $result->fetch_assoc();
$booking_ref = "KTM-" . str_pad($ticket['bookings_id'], 5, '0', STR_PAD_LEFT);
$qr_data = urlencode("KTMGO|" . $booking_ref . "|" . $ticket['users_ic_number'] . "|" . $ticket['origin_code'] . "-" . $ticket['dest_code']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>E-Ticket <?php echo $booking_ref; ?> | KTM GO</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
        body {
            background: #f1f5f9;
            padding: 30px 20px;
            color: #0f172a;
        }
        .action-bar {
            max-width: 720px;
            margin: 0 auto 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .btn {
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 700;
            text-decoration: none;
            font-size: 0.92rem;
            cursor: pointer;
            border: none;
        }
        .btn-back {
            background: #ffffff;
            color: #1e296b;
            border: 1.5px solid #1e296b;
        }
        .btn-print {
            background: #f59e0b;
            color: #0f172a;
        }
        .btn-print:hover {
            background: #d97706;
            color: #ffffff;
        }

        /* BOARDING PASS DESIGN */
        .ticket-container {
            max-width: 720px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.1);
            border: 1px solid #cbd5e1;
        }
        .ticket-top {
            background: #1e296b;
            color: #ffffff;
            padding: 24px 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .brand {
            font-size: 1.5rem;
            font-weight: 800;
        }
        .brand strong {
            color: #f59e0b;
        }
        .ticket-type {
            text-align: right;
        }
        .ticket-type span {
            display: block;
            font-size: 0.78rem;
            color: #cbd5e1;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .ticket-type strong {
            font-size: 1.1rem;
            color: #f59e0b;
        }

        /* ROUTE BANNER */
        .route-banner {
            background: #f8fafc;
            padding: 28px 32px;
            border-bottom: 2px dashed #cbd5e1;
            display: grid;
            grid-template-columns: 1fr auto 1fr;
            align-items: center;
            gap: 20px;
        }
        .station-code {
            font-size: 2.2rem;
            font-weight: 800;
            color: #1e296b;
            line-height: 1.1;
        }
        .station-full {
            font-size: 0.92rem;
            font-weight: 600;
            color: #475569;
            margin-top: 4px;
        }
        .time-tag {
            font-size: 0.88rem;
            color: #0f172a;
            font-weight: 700;
            margin-top: 6px;
        }
        .train-middle {
            text-align: center;
        }
        .train-pill {
            background: #eef2ff;
            color: #1e296b;
            padding: 5px 12px;
            border-radius: 50px;
            font-size: 0.8rem;
            font-weight: 700;
            display: inline-block;
            margin-bottom: 6px;
        }

        /* DETAILS GRID */
        .ticket-details {
            padding: 28px 32px;
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 24px;
            align-items: center;
        }
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }
        .info-item label {
            display: block;
            font-size: 0.75rem;
            text-transform: uppercase;
            color: #64748b;
            font-weight: 700;
            margin-bottom: 3px;
        }
        .info-item p {
            font-size: 0.98rem;
            font-weight: 700;
            color: #0f172a;
        }
        .qr-box {
            text-align: center;
            border-left: 1px solid #e2e8f0;
            padding-left: 20px;
        }
        .qr-box img {
            width: 135px;
            height: 135px;
            border: 1px solid #e2e8f0;
            padding: 6px;
            border-radius: 10px;
        }
        .qr-box span {
            display: block;
            font-size: 0.75rem;
            color: #64748b;
            margin-top: 6px;
        }

        .ticket-footer {
            background: #f8fafc;
            padding: 16px 32px;
            border-top: 1px solid #e2e8f0;
            font-size: 0.8rem;
            color: #64748b;
            display: flex;
            justify-content: space-between;
        }

        /* PRINT / SAVE AS PDF SETTINGS */
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .action-bar {
                display: none !important;
            }
            .ticket-container {
                box-shadow: none;
                border: 1.5px solid #1e296b;
                max-width: 100%;
            }
            .ticket-top, .route-banner, .ticket-footer {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>

    <div class="action-bar">
        <a href="../index.php" class="btn btn-back">← Back to Home</a>
        <button onclick="window.print()" class="btn btn-print">🖨️ Download / Save as PDF</button>
    </div>

    <div class="ticket-container">
        <div class="ticket-top">
            <div class="brand">🚆 KTM <strong>GO</strong></div>
            <div class="ticket-type">
                <span>Official Railway E-Ticket</span>
                <strong>#<?php echo $booking_ref; ?></strong>
            </div>
        </div>

        <div class="route-banner">
            <div>
                <div class="station-code"><?php echo htmlspecialchars($ticket['origin_code']); ?></div>
                <div class="station-full"><?php echo htmlspecialchars($ticket['origin_name']); ?></div>
                <div class="time-tag"><?php echo date('d M Y • h:i A', strtotime($ticket['schedules_departure_time'])); ?></div>
            </div>

            <div class="train-middle">
                <div class="train-pill"><?php echo htmlspecialchars($ticket['trains_type']); ?></div>
                <div style="font-weight:800; color:#1e296b;"><?php echo htmlspecialchars($ticket['trains_name']); ?></div>
                <div style="color:#f59e0b; font-size:1.3rem; font-weight:800;">➔</div>
            </div>

            <div style="text-align: right;">
                <div class="station-code"><?php echo htmlspecialchars($ticket['dest_code']); ?></div>
                <div class="station-full"><?php echo htmlspecialchars($ticket['dest_name']); ?></div>
                <div class="time-tag"><?php echo date('d M Y • h:i A', strtotime($ticket['schedules_arrival_time'])); ?></div>
            </div>
        </div>

        <div class="ticket-details">
            <div class="info-grid">
                <div class="info-item">
                    <label>Passenger Name</label>
                    <p><?php echo htmlspecialchars($ticket['users_full_name']); ?></p>
                </div>
                <div class="info-item">
                    <label>IC / Passport No.</label>
                    <p><?php echo htmlspecialchars($ticket['users_ic_number'] ?: 'N/A'); ?></p>
                </div>
                <div class="info-item">
                    <label>Passengers</label>
                    <p><?php echo $ticket['bookings_quantity']; ?> Adult(s)</p>
                </div>
                <div class="info-item">
                    <label>Booking Status</label>
                    <p style="color:#15803d; text-transform:uppercase;"><?php echo htmlspecialchars($ticket['bookings_status']); ?></p>
                </div>
                <div class="info-item">
                    <label>Total Paid</label>
                    <p>RM <?php echo number_format($ticket['bookings_total_price'], 2); ?></p>
                </div>
                <div class="info-item">
                    <label>Transaction Ref</label>
                    <p><?php echo htmlspecialchars($ticket['payments_transaction_id'] ?: 'N/A'); ?></p>
                </div>
            </div>

            <div class="qr-box">
                <img src="https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=<?php echo $qr_data; ?>" alt="Ticket QR Code">
                <span>Scan at boarding gate</span>
            </div>
        </div>

        <div class="ticket-footer">
            <span>Issued on: <?php echo date('d M Y, h:i A', strtotime($ticket['bookings_booking_date'])); ?></span>
            <span>Please arrive 30 minutes prior to departure.</span>
        </div>
    </div>

</body>
</html>