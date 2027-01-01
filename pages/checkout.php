<?php
session_start();
require_once '../config/databases.php';
require_once '../includes/logger.php';

if (!isset($_SESSION['users_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = intval($_SESSION['users_id']);

// AJAX ENDPOINT: Check voucher code in real time
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['ajax_check_voucher'])) {
    header('Content-Type: application/json; charset=utf-8');
    $code = strtoupper(trim($_POST['voucher_code'] ?? ''));

    if ($code === '') {
        echo json_encode(['status' => 'empty', 'message' => 'Please enter the voucher code.']);
        exit();
    }

    $v_stmt = $conn->prepare("SELECT uv_title, uv_discount_amount, uv_status FROM user_vouchers WHERE uv_user_id = ? AND uv_code = ? LIMIT 1");
    $v_stmt->bind_param("is", $user_id, $code);
    $v_stmt->execute();
    $v_res = $v_stmt->get_result();

    if ($v_res->num_rows === 0) {
        echo json_encode(['status' => 'invalid', 'message' => 'No voucher code found for this account.']);
    } else {
        $v_row = $v_res->fetch_assoc();
        if ($v_row['uv_status'] !== 'active') {
            echo json_encode(['status' => 'used', 'message' => 'This voucher has already been used. Please redeem a new voucher under Rewards.']);
        } else {
            echo json_encode([
                'status'   => 'valid',
                'title'    => $v_row['uv_title'],
                'discount' => floatval($v_row['uv_discount_amount']),
                'message'  => 'Voucher valid! RM discount ' . number_format(floatval($v_row['uv_discount_amount']), 2) . ' used.'
            ]);
        }
    }
    $v_stmt->close();
    exit();
}

$schedule_id  = intval($_REQUEST['schedule_id'] ?? $_REQUEST['schedules_id'] ?? 0);
$seats_raw    = trim($_REQUEST['selected_seats'] ?? $_REQUEST['seats'] ?? '');
$seats_array  = array_values(array_filter(array_map('trim', explode(',', $seats_raw))));
$pax_count    = count($seats_array);

if ($schedule_id <= 0 || $pax_count <= 0) {
    header("Location: booking.php");
    exit();
}

// Fetch schedule details
$stmt = $conn->prepare("SELECT 
                            s.schedules_id,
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
$result = $stmt->get_result();

if ($result->num_rows !== 1) {
    header("Location: booking.php");
    exit();
}

$schedule   = $result->fetch_assoc();
$stmt->close();

$unit_price = floatval($schedule['schedules_ticket_price']);
$base_total = $unit_price * $pax_count;
$error      = "";

$back_to_seats_url = "select_seat.php?schedule_id=" . $schedule_id . "&passengers=" . $pax_count;

// Fetch user's active redeemed discount vouchers
$active_vouchers = [];
$vq = $conn->query("SELECT * FROM user_vouchers WHERE uv_user_id = $user_id AND uv_status = 'active' ORDER BY uv_created_at DESC");
if ($vq) {
    while ($vr = $vq->fetch_assoc()) {
        $active_vouchers[] = $vr;
    }
}

// Fetch user's default profile info to pre-fill Passenger 1
$u_stmt = $conn->prepare("SELECT users_full_name, users_ic_number FROM users WHERE users_id = ?");
$u_stmt->bind_param("i", $user_id);
$u_stmt->execute();
$user_profile = $u_stmt->get_result()->fetch_assoc();
$u_stmt->close();

// PROCESS PAYMENT & CREATE BOOKING
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['confirm_payment'])) {
    $pax_names      = $_POST['pax_name'] ?? [];
    $pax_ics        = $_POST['pax_ic'] ?? [];
    $payment_method = trim($_POST['payment_method'] ?? 'FPX Online Banking');
    $voucher_code   = strtoupper(trim($_POST['voucher_code'] ?? ''));

    $valid_pax = true;
    for ($i = 0; $i < $pax_count; $i++) {
        if (empty(trim($pax_names[$i] ?? '')) || empty(trim($pax_ics[$i] ?? ''))) {
            $valid_pax = false;
            break;
        }
    }

    $applied_voucher = null;
    $discount_amount = 0.00;
    if (!empty($voucher_code)) {
        $v_chk = $conn->prepare("SELECT * FROM user_vouchers WHERE uv_user_id = ? AND uv_code = ? AND uv_status = 'active' LIMIT 1");
        $v_chk->bind_param("is", $user_id, $voucher_code);
        $v_chk->execute();
        $v_res = $v_chk->get_result();
        if ($v_res->num_rows === 1) {
            $applied_voucher = $v_res->fetch_assoc();
            $discount_amount = min($base_total, floatval($applied_voucher['uv_discount_amount']));
        } else {
            $error = "Invalid or already used discount voucher code.";
        }
        $v_chk->close();
    }

    $final_total = max(0.00, $base_total - $discount_amount);

    if (!$valid_pax) {
        $error = "Please enter full name and MyKad / Passport number for every passenger.";
    } elseif (empty($error)) {
        $conn->begin_transaction();

        try {
            $placeholders = implode(',', array_fill(0, $pax_count, '?'));
            $chk_sql = "SELECT bp.bp_seat_number 
                        FROM booking_passengers bp
                        INNER JOIN bookings b ON bp.bp_booking_id = b.bookings_id
                        WHERE b.bookings_schedule_id = ? AND b.bookings_status = 'confirmed'
                        AND bp.bp_seat_number IN ($placeholders)";
            $chk_stmt = $conn->prepare($chk_sql);
            $types = "i" . str_repeat("s", $pax_count);
            $params = array_merge([$schedule_id], $seats_array);
            $chk_stmt->bind_param($types, ...$params);
            $chk_stmt->execute();
            $clash_res = $chk_stmt->get_result();

            if ($clash_res->num_rows > 0) {
                throw new Exception("One or more selected seats were just booked by another passenger. Please select new seats.");
            }
            $chk_stmt->close();

            $bk_stmt = $conn->prepare("INSERT INTO bookings (bookings_user_id, bookings_schedule_id, bookings_quantity, bookings_total_price, bookings_status) VALUES (?, ?, ?, ?, 'confirmed')");
            $bk_stmt->bind_param("iiid", $user_id, $schedule_id, $pax_count, $final_total);
            $bk_stmt->execute();
            $booking_id = $conn->insert_id;
            $bk_stmt->close();

            $px_stmt = $conn->prepare("INSERT INTO booking_passengers (bp_booking_id, bp_schedule_id, bp_seat_number, bp_passenger_name, bp_passenger_ic) VALUES (?, ?, ?, ?, ?)");
            for ($i = 0; $i < $pax_count; $i++) {
                $s_num  = $seats_array[$i];
                $p_name = trim($pax_names[$i]);
                $p_ic   = trim($pax_ics[$i]);
                $px_stmt->bind_param("iisss", $booking_id, $schedule_id, $s_num, $p_name, $p_ic);
                $px_stmt->execute();
            }
            $px_stmt->close();

            $txn_id = "TXN-" . date("Ymd") . "-" . strtoupper(substr(md5(uniqid()), 0, 6));
            $pay_stmt = $conn->prepare("INSERT INTO payments (payments_booking_id, payments_amount, payments_method, payments_transaction_id, payments_status) VALUES (?, ?, ?, ?, 'successful')");
            $pay_stmt->bind_param("idss", $booking_id, $final_total, $payment_method, $txn_id);
            $pay_stmt->execute();
            $pay_stmt->close();

            if ($applied_voucher !== null) {
                $uv_id = intval($applied_voucher['uv_id']);
                $conn->query("UPDATE user_vouchers SET uv_status = 'used' WHERE uv_id = $uv_id");
            }

            $points_earned = intval(round($final_total * 10));
            if ($points_earned > 0) {
                $desc = "Ticket Purchase (#KTM-" . str_pad($booking_id, 5, '0', STR_PAD_LEFT) . ")";
                $rp_stmt = $conn->prepare("INSERT INTO railpoints (railpoints_user_id, railpoints_points, railpoints_type, railpoints_description) VALUES (?, ?, 'earned', ?)");
                $rp_stmt->bind_param("iis", $user_id, $points_earned, $desc);
                $rp_stmt->execute();
                $rp_stmt->close();
            }

            $conn->commit();

            $safe_ref   = "#KTM-" . str_pad($booking_id, 5, '0', STR_PAD_LEFT);
            $safe_route = $schedule['origin_code'] . " → " . $schedule['dest_code'];
            logActivity($conn, $user_id, $_SESSION['users_role'] ?? 'user', 'BOOKING', "Confirmed ticket booking {$safe_ref} ({$safe_route}, {$pax_count} seat(s)).");

            header("Location: eticket.php?booking_id=" . $booking_id . "&new=1");
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Passenger Details &amp; Checkout | KTM GO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        .step-bar { background: #ffffff; border-bottom: 1px solid #e2e8f0; padding: 16px 0; }
        .steps-list { display: flex; justify-content: center; gap: 24px; flex-wrap: wrap; font-size: 0.86rem; font-weight: 700; }
        .step-item { color: #94a3b8; display: flex; align-items: center; gap: 8px; text-decoration: none; }
        .step-item.done { color: #15803d; }
        .step-item.done:hover { text-decoration: underline; }
        .step-item.active { color: var(--primary); }
        .step-num { width: 24px; height: 24px; border-radius: 50%; background: #e2e8f0; color: #475569; display: inline-flex; align-items: center; justify-content: center; font-size: 0.78rem; }
        .step-item.done .step-num { background: #dcfce7; color: #15803d; }
        .step-item.active .step-num { background: var(--primary); color: #ffffff; }

        .checkout-section { padding: 30px 0 80px; }
        .top-nav-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px; }
        .btn-back-seat { display: inline-flex; align-items: center; gap: 8px; background: #ffffff; color: var(--primary); border: 1.5px solid #cbd5e1; padding: 9px 16px; border-radius: 9px; font-size: 0.88rem; font-weight: 700; text-decoration: none; transition: all 0.2s; }
        .btn-back-seat:hover { background: #eef2ff; border-color: var(--primary); }
        .link-change-seat { font-size: 0.78rem; font-weight: 700; color: var(--primary); text-decoration: underline; margin-left: 6px; }
        .checkout-grid { display: grid; grid-template-columns: 1.5fr 1fr; gap: 28px; align-items: start; }
        .checkout-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 28px; box-shadow: 0 8px 25px rgba(15, 23, 42, 0.04); margin-bottom: 24px; }
        .checkout-card h2 { font-size: 1.25rem; color: var(--primary); margin-bottom: 6px; }
        .pax-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px; margin-bottom: 16px; }
        .pax-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; font-weight: 700; color: var(--primary); }
        .seat-pill { background: var(--accent); color: #0f172a; padding: 4px 12px; border-radius: 50px; font-size: 0.82rem; font-weight: 800; }
        .pax-inputs { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .pax-inputs label { display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 5px; }
        .pax-inputs input { width: 100%; padding: 11px 12px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 0.92rem; }
        .payment-option { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border: 1.5px solid #e2e8f0; border-radius: 10px; margin-bottom: 12px; cursor: pointer; }
        .payment-option input[type="radio"] { accent-color: var(--primary); width: 18px; height: 18px; }
        .summary-row { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid #f1f5f9; font-size: 0.92rem; }
        .voucher-panel { background: #f8fafc; border: 1.5px dashed #cbd5e1; border-radius: 12px; padding: 14px; margin: 14px 0; }
        .voucher-panel label { display: block; font-size: 0.82rem; font-weight: 800; color: var(--primary); margin-bottom: 6px; }
        .voucher-panel select, .voucher-panel input { width: 100%; padding: 9px 11px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 0.88rem; background: #ffffff; }
        .voucher-input-row { display: flex; gap: 8px; margin-top: 8px; }
        .btn-apply-voucher { background: var(--primary); color: #ffffff; border: none; padding: 0 16px; border-radius: 8px; font-weight: 700; font-size: 0.85rem; cursor: pointer; white-space: nowrap; }
        .btn-apply-voucher:hover { opacity: 0.9; }
        .voucher-msg { font-size: 0.8rem; font-weight: 700; margin-top: 8px; display: none; }
        .voucher-msg.ok { color: #15803d; display: block; }
        .voucher-msg.err { color: #b91c1c; display: block; }
        .btn-pay { width: 100%; background: #16a34a; color: #ffffff; border: none; padding: 15px; border-radius: 10px; font-weight: 800; font-size: 1.02rem; cursor: pointer; margin-top: 16px; }
        .btn-pay:hover { background: #15803d; }
        .btn-secondary-back { display: block; width: 100%; text-align: center; background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; padding: 11px; border-radius: 10px; font-weight: 700; font-size: 0.9rem; text-decoration: none; margin-top: 10px; transition: all 0.2s; }
        .btn-secondary-back:hover { background: #e2e8f0; color: #0f172a; }
        @media (max-width: 900px) { .checkout-grid, .pax-inputs { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

    <?php include '../includes/navbar.php'; ?>

    <div class="step-bar">
        <div class="container">
            <div class="steps-list">
                <a href="booking.php" class="step-item done"><span class="step-num">✓</span> 1. Select Schedule</a>
                <a href="<?php echo htmlspecialchars($back_to_seats_url); ?>" class="step-item done"><span class="step-num">✓</span> 2. Select Seat</a>
                <div class="step-item active"><span class="step-num">3</span> 3. Passenger Details &amp; Payment</div>
                <div class="step-item"><span class="step-num">4</span> 4. E-Ticket</div>
            </div>
        </div>
    </div>

    <section class="checkout-section">
        <div class="container">
            <div class="top-nav-row">
                <a href="<?php echo htmlspecialchars($back_to_seats_url); ?>" class="btn-back-seat">
                    ← Back to Seat Selection
                </a>
                <span style="font-size:0.84rem; color:#64748b;">
                    Need to change coach, seat numbers, or passenger count? Click back anytime before paying.
                </span>
            </div>

            <?php if ($error): ?>
                <div style="background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; padding:14px 18px; border-radius:10px; margin-bottom:22px; font-weight:600;">
                    ⚠️ <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" class="checkout-grid">
                <input type="hidden" name="schedule_id" value="<?php echo $schedule_id; ?>">
                <input type="hidden" name="selected_seats" value="<?php echo htmlspecialchars(implode(',', $seats_array)); ?>">

                <div>
                    <div class="checkout-card">
                        <h2>Passenger Details</h2>
                        <p style="color:#64748b; font-size:0.9rem; margin-bottom:20px;">Enter the full name and MyKad / Passport number for each assigned seat.</p>

                        <?php for ($i = 0; $i < $pax_count; $i++): 
                            $default_name = ($i === 0 && !empty($user_profile['users_full_name'])) ? $user_profile['users_full_name'] : '';
                            $default_ic   = ($i === 0 && !empty($user_profile['users_ic_number'])) ? $user_profile['users_ic_number'] : '';
                        ?>
                            <div class="pax-box">
                                <div class="pax-header">
                                    <span>Passenger <?php echo ($i + 1); ?></span>
                                    <span class="seat-pill">Seat <?php echo htmlspecialchars($seats_array[$i]); ?></span>
                                </div>
                                <div class="pax-inputs">
                                    <div>
                                        <label>Full Name (as per IC / Passport)</label>
                                        <input type="text" name="pax_name[]" value="<?php echo htmlspecialchars($default_name); ?>" placeholder="e.g. Ahmad Bin Ali" required>
                                    </div>
                                    <div>
                                        <label>MyKad / Passport No.</label>
                                        <input type="text" name="pax_ic[]" value="<?php echo htmlspecialchars($default_ic); ?>" placeholder="e.g. 990101-14-5678" required>
                                    </div>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>

                    <div class="checkout-card">
                        <h2>Select Payment Method</h2>
                        <p style="color:#64748b; font-size:0.9rem; margin-bottom:18px;">Choose your preferred payment gateway.</p>

                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="FPX Online Banking" checked>
                            <div>
                                <strong>FPX Online Banking</strong>
                                <div style="font-size:0.8rem; color:#64748b;">Maybank2u, CIMB Clicks, Public Bank, RHB, Bank Islam</div>
                            </div>
                        </label>

                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="Credit / Debit Card">
                            <div>
                                <strong>Credit / Debit Card</strong>
                                <div style="font-size:0.8rem; color:#64748b;">Visa &amp; Mastercard accepted</div>
                            </div>
                        </label>

                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="Touch 'n Go eWallet">
                            <div>
                                <strong>Touch 'n Go eWallet / DuitNow QR</strong>
                                <div style="font-size:0.8rem; color:#64748b;">Instant mobile wallet payment</div>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="checkout-card" style="position:sticky; top:95px;">
                    <h2>Journey Summary</h2>

                    <div class="summary-row">
                        <span style="color:#64748b;">Train</span>
                        <strong><?php echo htmlspecialchars($schedule['trains_name']); ?></strong>
                    </div>
                    <div class="summary-row">
                        <span style="color:#64748b;">From</span>
                        <strong><?php echo htmlspecialchars($schedule['origin_name']); ?></strong>
                    </div>
                    <div class="summary-row">
                        <span style="color:#64748b;">To</span>
                        <strong><?php echo htmlspecialchars($schedule['dest_name']); ?></strong>
                    </div>
                    <div class="summary-row">
                        <span style="color:#64748b;">Date &amp; Time</span>
                        <strong><?php echo date('d M Y, h:i A', strtotime($schedule['schedules_departure_time'])); ?></strong>
                    </div>
                    <div class="summary-row">
                        <span style="color:#64748b;">Selected Seats</span>
                        <div>
                            <strong><?php echo htmlspecialchars(implode(', ', $seats_array)); ?></strong>
                            <a href="<?php echo htmlspecialchars($back_to_seats_url); ?>" class="link-change-seat">Change</a>
                        </div>
                    </div>
                    <div class="summary-row">
                        <span style="color:#64748b;">Subtotal</span>
                        <strong>RM <?php echo number_format($base_total, 2); ?></strong>
                    </div>

                    <div class="voucher-panel">
                        <label for="voucherSelect">🎟️ Apply RailPoints Reward Voucher</label>
                        <?php if (count($active_vouchers) > 0): ?>
                            <select id="voucherSelect" onchange="applySelectedVoucher(this)">
                                <option value="" data-disc="0">-- Do not apply voucher --</option>
                                <?php foreach ($active_vouchers as $av): ?>
                                    <option value="<?php echo htmlspecialchars($av['uv_code']); ?>" data-disc="<?php echo floatval($av['uv_discount_amount']); ?>">
                                        <?php echo htmlspecialchars($av['uv_title'] . ' (' . $av['uv_code'] . ') - RM ' . number_format($av['uv_discount_amount'], 2) . ' OFF'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="hidden" name="voucher_code" id="voucherCodeInput" value="">
                        <?php else: ?>
                            <div class="voucher-input-row">
                                <input type="text" name="voucher_code" id="voucherCodeInput" placeholder="Enter code (e.g. KTM-XXXX)">
                                <button type="button" class="btn-apply-voucher" onclick="checkManualVoucher()">Apply</button>
                            </div>
                            <div style="font-size:0.76rem; color:#64748b; margin-top:6px;">
                                Have RailPoints? <a href="rewards.php" target="_blank" style="color:var(--primary); font-weight:700;">Redeem a voucher here ↗</a>
                            </div>
                        <?php endif; ?>
                        <div id="voucherMsg" class="voucher-msg"></div>
                    </div>

                    <div class="summary-row" id="discountRow" style="display:none; color:#15803d;">
                        <span>Voucher Discount</span>
                        <strong id="discountAmtText">- RM 0.00</strong>
                    </div>

                    <div class="summary-row" style="border-bottom:none; padding-top:14px; font-size:1.15rem;">
                        <strong>Total Amount</strong>
                        <strong style="color:var(--primary); font-size:1.35rem;" id="finalTotalText">RM <?php echo number_format($base_total, 2); ?></strong>
                    </div>

                    <div style="background:#fef3c7; color:#92400e; padding:10px 14px; border-radius:8px; font-size:0.82rem; font-weight:700; margin-top:10px;" id="pointsEarnBanner">
                        ⭐ You will earn +<?php echo intval(round($base_total * 10)); ?> RailPoints upon payment!
                    </div>

                    <button type="submit" name="confirm_payment" class="btn-pay" id="paySubmitBtn">
                        🔒 Pay Now &amp; Issue E-Ticket
                    </button>

                    <a href="<?php echo htmlspecialchars($back_to_seats_url); ?>" class="btn-secondary-back">
                        ← Change Seats or Passengers
                    </a>
                </div>
            </form>
        </div>
    </section>

    <script>
        const baseTotal = <?php echo json_encode($base_total); ?>;

        function updateTotals(disc) {
            const safeDisc = Math.min(baseTotal, Math.max(0, parseFloat(disc) || 0));
            const finalAmt = Math.max(0, baseTotal - safeDisc);

            if (safeDisc > 0) {
                document.getElementById('discountRow').style.display = 'flex';
                document.getElementById('discountAmtText').textContent = '- RM ' + safeDisc.toFixed(2);
            } else {
                document.getElementById('discountRow').style.display = 'none';
            }

            document.getElementById('finalTotalText').textContent = 'RM ' + finalAmt.toFixed(2);
            document.getElementById('pointsEarnBanner').textContent = '⭐ You will earn +' + Math.round(finalAmt * 10) + ' RailPoints upon payment!';
        }

        function applySelectedVoucher(selectEl) {
            const opt  = selectEl.options[selectEl.selectedIndex];
            const code = opt.value;
            const disc = parseFloat(opt.getAttribute('data-disc')) || 0;
            const msgEl = document.getElementById('voucherMsg');

            document.getElementById('voucherCodeInput').value = code;
            updateTotals(disc);

            if (disc > 0) {
                msgEl.className = 'voucher-msg ok';
                msgEl.textContent = '✅ Voucher applied! Discount of RM ' + disc.toFixed(2);
            } else {
                msgEl.className = 'voucher-msg';
                msgEl.textContent = '';
            }
        }

        async function checkManualVoucher() {
            const input = document.getElementById('voucherCodeInput');
            const msgEl = document.getElementById('voucherMsg');
            const code  = input.value.trim().toUpperCase();

            const formData = new FormData();
            formData.append('ajax_check_voucher', '1');
            formData.append('voucher_code', code);

            try {
                const res = await fetch('checkout.php', { method: 'POST', body: formData });
                const data = await res.json();

                if (data.status === 'valid') {
                    msgEl.className = 'voucher-msg ok';
                    msgEl.textContent = '✅ ' + data.message;
                    updateTotals(data.discount);
                } else {
                    msgEl.className = 'voucher-msg err';
                    msgEl.textContent = '⚠️ ' + data.message;
                    updateTotals(0);
                }
            } catch (e) {
                msgEl.className = 'voucher-msg err';
                msgEl.textContent = '⚠️ Error checking voucher. Please try again.';
            }
        }
    </script>
    <script src="../assets/js/script.js"></script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>