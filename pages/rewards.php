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
$spin_cost = 50; // Kos RailPoints untuk 1 pusingan roda

// Helper: Kira baki RailPoints terus dari jadual `railpoints`
function getUserRailPoints($conn, $user_id) {
    $stmt = $conn->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN railpoints_type = 'earned' THEN railpoints_points ELSE 0 END), 0) -
            COALESCE(SUM(CASE WHEN railpoints_type = 'redeemed' THEN railpoints_points ELSE 0 END), 0) AS balance
        FROM railpoints
        WHERE railpoints_user_id = ?
    ");
    $bal = 0;
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $row = $res->fetch_assoc()) {
            $bal = intval($row['balance']);
        }
        $stmt->close();
    }
    return max(0, $bal);
}

// Helper: Generate unique voucher code
function generateVoucherCode($prefix = 'KTM') {
    return strtoupper($prefix . '-' . substr(bin2hex(random_bytes(4)), 0, 8));
}

// Helper: Extract RM value from reward name
function extractDiscountAmount($reward_name) {
    if (preg_match('/RM\s*(\d+(?:\.\d{1,2})?)/i', $reward_name, $m)) {
        return floatval($m[1]);
    }
    return 0.00;
}

// Senarai hadiah pada roda (6 segmen)
$wheel_prizes = [
    ['label' => 'RM 5 Voucher',  'type' => 'voucher', 'value' => 5.00,  'color' => '#0f1f5c', 'weight' => 15],
    ['label' => '+20 Points',    'type' => 'points',  'value' => 20,    'color' => '#f59e0b', 'weight' => 25],
    ['label' => 'Cuba Lagi',     'type' => 'none',    'value' => 0,     'color' => '#475569', 'weight' => 25],
    ['label' => 'RM 10 Voucher', 'type' => 'voucher', 'value' => 10.00, 'color' => '#1e3a8a', 'weight' => 5],
    ['label' => '+50 Points',    'type' => 'points',  'value' => 50,    'color' => '#16a34a', 'weight' => 10],
    ['label' => 'RM 2 Voucher',  'type' => 'voucher', 'value' => 2.00,  'color' => '#2563eb', 'weight' => 20],
];

// AJAX Handler: Spin the Wheel
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'spin_wheel') {
    header('Content-Type: application/json');

    $conn->begin_transaction();
    try {
        $curr_pts = getUserRailPoints($conn, $user_id);

        if ($curr_pts < $spin_cost) {
            $conn->rollback();
            echo json_encode(['ok' => false, 'message' => "Mata RailPoints tidak mencukupi. Perlukan {$spin_cost} pts."]);
            exit();
        }

        // Rekod tolak mata dalam jadual `railpoints`
        $desc_deduct = "Spin the Wheel Entry ({$spin_cost} pts)";
        $d_stmt = $conn->prepare("INSERT INTO railpoints (railpoints_user_id, railpoints_points, railpoints_type, railpoints_description) VALUES (?, ?, 'redeemed', ?)");
        $d_stmt->bind_param("iis", $user_id, $spin_cost, $desc_deduct);
        $d_stmt->execute();
        $d_stmt->close();
        $new_pts = $curr_pts - $spin_cost;

        // Weighted random selection
        $total_w = array_sum(array_column($wheel_prizes, 'weight'));
        $rand = random_int(1, $total_w);
        $chosen_index = 0;
        $acc = 0;
        foreach ($wheel_prizes as $idx => $pz) {
            $acc += $pz['weight'];
            if ($rand <= $acc) {
                $chosen_index = $idx;
                break;
            }
        }
        $prize = $wheel_prizes[$chosen_index];
        $detail_msg = "Maaf, tiada hadiah kali ini. Cuba lagi!";
        $voucher_code = null;

        if ($prize['type'] === 'points') {
            $add = intval($prize['value']);
            $desc_win = "Spin Bonus: +{$add} RailPoints";
            $p_stmt = $conn->prepare("INSERT INTO railpoints (railpoints_user_id, railpoints_points, railpoints_type, railpoints_description) VALUES (?, ?, 'earned', ?)");
            $p_stmt->bind_param("iis", $user_id, $add, $desc_win);
            $p_stmt->execute();
            $p_stmt->close();
            $new_pts += $add;
            $detail_msg = "Tahniah! Anda menang +{$add} RailPoints!";
        } elseif ($prize['type'] === 'voucher') {
            $val = floatval($prize['value']);
            $voucher_code = generateVoucherCode('SPN');
            $uv_title = "Spin the Wheel: " . $prize['label'];

            // Guna rewards_id yang sah (FK constraint pada user_vouchers.uv_reward_id)
            $fk_res = $conn->query("SELECT rewards_id FROM rewards ORDER BY rewards_id ASC LIMIT 1");
            $fk_reward_id = ($fk_res && $fk_row = $fk_res->fetch_assoc()) ? intval($fk_row['rewards_id']) : 1;

            $v_stmt = $conn->prepare("INSERT INTO user_vouchers (uv_user_id, uv_reward_id, uv_title, uv_code, uv_discount_amount, uv_status) VALUES (?, ?, ?, ?, ?, 'active')");
            $v_stmt->bind_param("iissd", $user_id, $fk_reward_id, $uv_title, $voucher_code, $val);
            $v_stmt->execute();
            $v_stmt->close();
            $detail_msg = "Tahniah! Anda menang Baucar RM " . number_format($val, 2) . " (Kod: {$voucher_code})!";
        }

        $conn->commit();

        if (function_exists('logActivity')) {
            logActivity($conn, $user_id, $user_role, 'REWARD', "Spin the Wheel ({$spin_cost} pts) -> Won: {$prize['label']}");
        }

        echo json_encode([
            'ok'           => true,
            'index'        => $chosen_index,
            'label'        => $prize['label'],
            'message'      => $detail_msg,
            'new_points'   => $new_pts,
            'voucher_code' => $voucher_code
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['ok' => false, 'message' => 'Ralat berlaku semasa memusing roda. Sila cuba lagi.']);
    }
    exit();
}

// Fetch user's current RailPoints balance from `railpoints` table
$user_points = getUserRailPoints($conn, $user_id);

// Handle Reward Redemption
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['redeem_reward'])) {
    $reward_id = intval($_POST['reward_id'] ?? 0);

    $r_stmt = $conn->prepare("SELECT rewards_id, rewards_name, rewards_points_required, rewards_quantity FROM rewards WHERE rewards_id = ? AND rewards_status = 'available' LIMIT 1");
    $r_stmt->bind_param("i", $reward_id);
    $r_stmt->execute();
    $r_res = $r_stmt->get_result();

    if ($r_res && $r_res->num_rows === 1) {
        $rw = $r_res->fetch_assoc();
        $cost = intval($rw['rewards_points_required']);
        $qty = intval($rw['rewards_quantity']);
        $discount = extractDiscountAmount($rw['rewards_name']);
        $valid_reward_id = intval($rw['rewards_id']);
        $uv_title = $rw['rewards_name'];

        if ($user_points < $cost) {
            $error = "Insufficient RailPoints. You need {$cost} points to redeem '{$rw['rewards_name']}'.";
        } elseif ($qty <= 0) {
            $error = "Sorry, '{$rw['rewards_name']}' is out of stock.";
        } else {
            $conn->begin_transaction();
            try {
                // Rekod tolak mata dalam jadual `railpoints`
                $desc_redeem = "Redeemed: " . $rw['rewards_name'];
                $d_stmt = $conn->prepare("INSERT INTO railpoints (railpoints_user_id, railpoints_points, railpoints_type, railpoints_description) VALUES (?, ?, 'redeemed', ?)");
                $d_stmt->bind_param("iis", $user_id, $cost, $desc_redeem);
                $d_stmt->execute();
                $d_stmt->close();

                // Kurangkan stok baucar
                $q_stmt = $conn->prepare("UPDATE rewards SET rewards_quantity = rewards_quantity - 1 WHERE rewards_id = ? AND rewards_quantity > 0");
                $q_stmt->bind_param("i", $valid_reward_id);
                $q_stmt->execute();
                $q_stmt->close();

                // Simpan baucar dalam `user_vouchers`
                $code = generateVoucherCode('RW');
                $v_stmt = $conn->prepare("INSERT INTO user_vouchers (uv_user_id, uv_reward_id, uv_title, uv_code, uv_discount_amount, uv_status) VALUES (?, ?, ?, ?, ?, 'active')");
                $v_stmt->bind_param("iissd", $user_id, $valid_reward_id, $uv_title, $code, $discount);
                $v_stmt->execute();
                $v_stmt->close();

                $conn->commit();
                $user_points -= $cost;

                if (function_exists('logActivity')) {
                    logActivity($conn, $user_id, $user_role, 'REWARD', "Redeemed reward '{$rw['rewards_name']}' for {$cost} RailPoints (Code: {$code}).");
                }
                $success = "Success! You redeemed '{$rw['rewards_name']}'. Your voucher code is: {$code}";
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Redemption failed. Please try again.";
            }
        }
    } else {
        $error = "Selected reward is not available.";
    }
    $r_stmt->close();
}

// Fetch active rewards catalog
$rewards_list = [];
$rw_res = $conn->query("SELECT rewards_id, rewards_name, rewards_description, rewards_points_required, rewards_quantity FROM rewards WHERE rewards_status = 'available' ORDER BY rewards_points_required ASC");
if ($rw_res) {
    while ($row = $rw_res->fetch_assoc()) {
        $rewards_list[] = $row;
    }
}

// Fetch user's vouchers
$my_vouchers = [];
$uv_stmt = $conn->prepare("
    SELECT uv.uv_code, uv.uv_title, uv.uv_discount_amount, uv.uv_status, uv.uv_created_at, r.rewards_name
    FROM user_vouchers uv
    LEFT JOIN rewards r ON uv.uv_reward_id = r.rewards_id
    WHERE uv.uv_user_id = ?
    ORDER BY uv.uv_id DESC
");
if ($uv_stmt) {
    $uv_stmt->bind_param("i", $user_id);
    $uv_stmt->execute();
    $uv_res = $uv_stmt->get_result();
    if ($uv_res) {
        while ($v = $uv_res->fetch_assoc()) {
            $my_vouchers[] = $v;
        }
    }
    $uv_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rewards &amp; RailPoints | KTM GO</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .page-wrap { max-width: 1120px; margin: 40px auto; padding: 0 20px 60px; }
        .points-banner {
            background: linear-gradient(135deg, #0f1f5c, #1e3a8a);
            color: #ffffff;
            border-radius: 18px;
            padding: 28px 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            border-bottom: 4px solid #f59e0b;
            margin-bottom: 26px;
        }
        .points-banner h1 { font-size: 1.6rem; font-weight: 800; margin: 0 0 4px; }
        .points-banner p { color: #cbd5e1; margin: 0; font-size: 0.92rem; }
        .pts-pill {
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.25);
            padding: 14px 24px;
            border-radius: 14px;
            text-align: right;
        }
        .pts-pill span { display: block; font-size: 0.76rem; text-transform: uppercase; color: #fde68a; font-weight: 700; }
        .pts-pill strong { font-size: 1.85rem; font-weight: 800; color: #ffffff; }
        .alert-success { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; padding: 12px 16px; border-radius: 10px; margin-bottom: 18px; font-weight: 600; font-size: 0.9rem; }
        .alert-error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 12px 16px; border-radius: 10px; margin-bottom: 18px; font-weight: 600; font-size: 0.9rem; }
        .section-title { color: #0f1f5c; font-size: 1.25rem; font-weight: 800; margin: 28px 0 14px; }

        /* Spin the Wheel Section */
        .wheel-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 28px;
            display: grid;
            grid-template-columns: 320px 1fr;
            gap: 32px;
            align-items: center;
            box-shadow: 0 6px 20px rgba(15, 31, 92, 0.06);
            margin-bottom: 30px;
        }
        .wheel-container {
            position: relative;
            width: 300px;
            height: 300px;
            margin: 0 auto;
        }
        .wheel-pointer {
            position: absolute;
            top: -12px;
            left: 50%;
            transform: translateX(-50%);
            width: 0;
            height: 0;
            border-left: 14px solid transparent;
            border-right: 14px solid transparent;
            border-top: 24px solid #dc2626;
            z-index: 10;
            filter: drop-shadow(0 2px 4px rgba(0,0,0,0.3));
        }
        #wheelCanvas {
            width: 300px;
            height: 300px;
            border-radius: 50%;
            border: 6px solid #0f1f5c;
            box-shadow: 0 8px 24px rgba(15, 31, 92, 0.2);
            transition: transform 4.5s cubic-bezier(0.17, 0.67, 0.12, 0.99);
        }
        .wheel-info h2 { color: #0f1f5c; font-size: 1.4rem; font-weight: 800; margin: 0 0 8px; }
        .wheel-info p { color: #64748b; font-size: 0.92rem; line-height: 1.5; margin: 0 0 18px; }
        .btn-spin {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: #ffffff;
            border: none;
            padding: 13px 28px;
            border-radius: 12px;
            font-weight: 800;
            font-size: 1rem;
            cursor: pointer;
            box-shadow: 0 4px 14px rgba(245, 158, 11, 0.35);
            transition: transform 0.15s;
        }
        .btn-spin:hover:not(:disabled) { transform: translateY(-2px); }
        .btn-spin:disabled { background: #cbd5e1; box-shadow: none; cursor: not-allowed; }
        #spinResultBox {
            margin-top: 16px;
            padding: 12px 16px;
            border-radius: 10px;
            font-weight: 700;
            font-size: 0.9rem;
            display: none;
        }
        @media (max-width: 768px) {
            .wheel-card { grid-template-columns: 1fr; text-align: center; }
        }

        .rewards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 18px;
        }
        .reward-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 22px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            box-shadow: 0 6px 18px rgba(15, 31, 92, 0.05);
        }
        .reward-card h3 { color: #0f1f5c; font-size: 1.1rem; font-weight: 800; margin: 0 0 6px; }
        .reward-card p { color: #64748b; font-size: 0.86rem; margin: 0 0 16px; line-height: 1.45; }
        .reward-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
            font-size: 0.86rem;
        }
        .cost-badge { background: #fef3c7; color: #92400e; font-weight: 800; padding: 4px 10px; border-radius: 50px; }
        .val-badge { background: #dcfce7; color: #15803d; font-weight: 800; padding: 4px 10px; border-radius: 50px; }
        .btn-redeem {
            width: 100%;
            background: #0f1f5c;
            color: #ffffff;
            border: none;
            padding: 11px;
            border-radius: 10px;
            font-weight: 700;
            cursor: pointer;
            font-size: 0.9rem;
        }
        .btn-redeem:hover { background: #2b4cb8; }
        .btn-redeem:disabled { background: #cbd5e1; color: #64748b; cursor: not-allowed; }
        .card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 22px; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.88rem; }
        th { background: #f8fafc; color: #475569; font-size: 0.74rem; text-transform: uppercase; padding: 12px; border-bottom: 2px solid #e2e8f0; text-align: left; }
        td { padding: 12px; border-bottom: 1px solid #f1f5f9; }
        .v-badge { padding: 4px 10px; border-radius: 50px; font-size: 0.72rem; font-weight: 800; text-transform: uppercase; }
        .v-active { background: #dcfce7; color: #15803d; }
        .v-used { background: #e2e8f0; color: #475569; }
    </style>
</head>
<body>

    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <main class="page-wrap">
        <div class="points-banner">
            <div>
                <h1>RailPoints Rewards</h1>
                <p>Earn points on every booking, spin the lucky wheel, and redeem discount vouchers for your next KTM GO journey.</p>
            </div>
            <div class="pts-pill">
                <span>Available Balance</span>
                <strong id="userPointsDisplay"><?php echo number_format($user_points); ?> pts</strong>
            </div>
        </div>

        <?php if (!empty($success)): ?>
            <div class="alert-success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if (!empty($error)): ?>
            <div class="alert-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <!-- SPIN THE WHEEL -->
        <h2 class="section-title">🎡 Spin the Wheel</h2>
        <div class="wheel-card">
            <div class="wheel-container">
                <div class="wheel-pointer"></div>
                <canvas id="wheelCanvas" width="300" height="300"></canvas>
            </div>
            <div class="wheel-info">
                <h2>Lucky RailPoints Spin</h2>
                <p>Gunakan <strong><?php echo $spin_cost; ?> RailPoints</strong> untuk 1 pusingan. Berpeluang memenangi baucar diskaun sehingga <strong>RM 10.00</strong> atau mata bonus percuma! Baucar yang dimenangi akan terus masuk ke senarai <em>My Vouchers</em> di bawah.</p>
                <button type="button" id="spinBtn" class="btn-spin" <?php echo ($user_points < $spin_cost) ? 'disabled' : ''; ?>>
                    🎯 Pusing Sekarang (<?php echo $spin_cost; ?> pts)
                </button>
                <div id="spinResultBox"></div>
            </div>
        </div>

        <!-- REDEEMABLE VOUCHERS -->
        <h2 class="section-title">Redeemable Vouchers</h2>
        <?php if (count($rewards_list) > 0): ?>
            <div class="rewards-grid">
                <?php foreach ($rewards_list as $rw):
                    $can_afford = ($user_points >= intval($rw['rewards_points_required']) && intval($rw['rewards_quantity']) > 0);
                    $disc_val   = extractDiscountAmount($rw['rewards_name']);
                ?>
                    <div class="reward-card">
                        <div>
                            <h3><?php echo htmlspecialchars($rw['rewards_name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                            <p><?php echo htmlspecialchars($rw['rewards_description'] ?? 'Applicable during ticket checkout.', ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>
                        <div>
                            <div class="reward-meta">
                                <span class="val-badge"><?php echo $disc_val > 0 ? 'RM ' . number_format($disc_val, 2) . ' OFF' : intval($rw['rewards_quantity']) . ' left'; ?></span>
                                <span class="cost-badge"><?php echo intval($rw['rewards_points_required']); ?> pts</span>
                            </div>
                            <form method="POST" action="">
                                <input type="hidden" name="reward_id" value="<?php echo intval($rw['rewards_id']); ?>">
                                <button type="submit" name="redeem_reward" class="btn-redeem" <?php echo $can_afford ? '' : 'disabled'; ?>>
                                    <?php
                                    if (intval($rw['rewards_quantity']) <= 0) {
                                        echo 'Out of Stock';
                                    } elseif ($user_points < intval($rw['rewards_points_required'])) {
                                        echo 'Not Enough Points';
                                    } else {
                                        echo 'Redeem Now';
                                    }
                                    ?>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="card" style="text-align:center; color:#64748b;">
                No rewards are currently available. Check back soon!
            </div>
        <?php endif; ?>

        <!-- MY VOUCHERS -->
        <h2 class="section-title">My Vouchers</h2>
        <div class="card">
            <table>
                <thead>
                    <tr>
                        <th>Voucher Code</th>
                        <th>Reward</th>
                        <th>Discount Value</th>
                        <th>Status</th>
                        <th>Issued Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($my_vouchers) > 0): ?>
                        <?php foreach ($my_vouchers as $v):
                            $st = $v['uv_status'];
                            $vc = ($st === 'active') ? 'v-active' : 'v-used';
                            $title = !empty($v['uv_title']) ? $v['uv_title'] : ($v['rewards_name'] ?? 'Promo Voucher');
                        ?>
                            <tr>
                                <td><strong style="font-family:monospace; color:#0f1f5c;"><?php echo htmlspecialchars($v['uv_code'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                <td><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td>RM <?php echo number_format(floatval($v['uv_discount_amount']), 2); ?></td>
                                <td><span class="v-badge <?php echo $vc; ?>"><?php echo strtoupper($st); ?></span></td>
                                <td><?php echo date('d M Y, h:i A', strtotime($v['uv_created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" style="text-align:center; color:#64748b; padding:24px;">You don't have any vouchers yet. Redeem one above or spin the wheel!</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>

    <script>
        const prizes = <?php echo json_encode($wheel_prizes); ?>;
        const spinCost = <?php echo intval($spin_cost); ?>;
        const canvas = document.getElementById('wheelCanvas');
        const ctx = canvas.getContext('2d');
        const numSegments = prizes.length;
        const arc = (2 * Math.PI) / numSegments;
        let currentRotation = 0;
        let isSpinning = false;

        function drawWheel() {
            const cx = canvas.width / 2;
            const cy = canvas.height / 2;
            const radius = cx - 4;

            for (let i = 0; i < numSegments; i++) {
                const startAngle = i * arc - Math.PI / 2;
                const endAngle = startAngle + arc;

                ctx.beginPath();
                ctx.fillStyle = prizes[i].color;
                ctx.moveTo(cx, cy);
                ctx.arc(cx, cy, radius, startAngle, endAngle);
                ctx.lineTo(cx, cy);
                ctx.fill();

                ctx.save();
                ctx.translate(cx, cy);
                ctx.rotate(startAngle + arc / 2);
                ctx.textAlign = 'right';
                ctx.fillStyle = '#ffffff';
                ctx.font = 'bold 13px Plus Jakarta Sans, sans-serif';
                ctx.fillText(prizes[i].label, radius - 16, 5);
                ctx.restore();
            }

            ctx.beginPath();
            ctx.fillStyle = '#ffffff';
            ctx.arc(cx, cy, 18, 0, 2 * Math.PI);
            ctx.fill();
            ctx.strokeStyle = '#0f1f5c';
            ctx.lineWidth = 4;
            ctx.stroke();
        }
        drawWheel();

        document.getElementById('spinBtn').addEventListener('click', function () {
            if (isSpinning) return;
            isSpinning = true;
            const btn = this;
            const resBox = document.getElementById('spinResultBox');
            btn.disabled = true;
            resBox.style.display = 'none';

            fetch('', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=spin_wheel'
            })
            .then(r => r.json())
            .then(data => {
                if (!data.ok) {
                    resBox.style.display = 'block';
                    resBox.style.background = '#fef2f2';
                    resBox.style.color = '#b91c1c';
                    resBox.textContent = data.message;
                    isSpinning = false;
                    return;
                }

                const segDeg = 360 / numSegments;
                const targetAngle = 360 - (data.index * segDeg + segDeg / 2);
                const extraSpins = 5 * 360;
                currentRotation += extraSpins + ((targetAngle - (currentRotation % 360) + 360) % 360);
                canvas.style.transform = `rotate(${currentRotation}deg)`;

                setTimeout(() => {
                    document.getElementById('userPointsDisplay').textContent = data.new_points.toLocaleString() + ' pts';
                    resBox.style.display = 'block';
                    resBox.style.background = '#f0fdf4';
                    resBox.style.color = '#15803d';
                    resBox.style.border = '1px solid #bbf7d0';
                    resBox.textContent = data.message;

                    isSpinning = false;
                    if (data.new_points >= spinCost) {
                        btn.disabled = false;
                    }
                    if (data.voucher_code) {
                        setTimeout(() => location.reload(), 2000);
                    }
                }, 4600);
            })
            .catch(() => {
                resBox.style.display = 'block';
                resBox.style.background = '#fef2f2';
                resBox.style.color = '#b91c1c';
                resBox.textContent = 'Gagal berhubung dengan pelayan.';
                isSpinning = false;
                btn.disabled = false;
            });
        });
    </script>
    <script src="../assets/js/script.js"></script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>