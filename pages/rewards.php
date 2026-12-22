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

// Helper: Calculate current RailPoints balance
function getUserBalance($conn, $uid) {
    $stmt = $conn->prepare("SELECT 
        COALESCE(SUM(CASE WHEN railpoints_type = 'earned' THEN railpoints_points ELSE 0 END), 0) -
        COALESCE(SUM(CASE WHEN railpoints_type = 'redeemed' THEN railpoints_points ELSE 0 END), 0) AS bal
        FROM railpoints WHERE railpoints_user_id = ?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $res ? intval($res['bal']) : 0;
}

// Helper: Calculate lifetime earned RailPoints (for Tier & Badges)
function getLifetimeEarned($conn, $uid) {
    $stmt = $conn->prepare("SELECT COALESCE(SUM(railpoints_points), 0) AS total_earned
                            FROM railpoints WHERE railpoints_user_id = ? AND railpoints_type = 'earned'");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $res ? intval($res['total_earned']) : 0;
}

// Check if user already spun the wheel in the last 7 days (Weekly Limit)
function getLastSpinDate($conn, $uid) {
    $stmt = $conn->prepare("SELECT railpoints_created_at FROM railpoints 
                            WHERE railpoints_user_id = ? 
                              AND (railpoints_description LIKE 'Weekly Spin%' OR railpoints_description LIKE 'Daily Spin%')
                              AND railpoints_created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                            ORDER BY railpoints_created_at DESC LIMIT 1");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $res = $stmt->get_result();
    $date = ($res && $res->num_rows > 0) ? $res->fetch_assoc()['railpoints_created_at'] : null;
    $stmt->close();
    return $date;
}

// Check if user already redeemed a reward in the last 7 days (Weekly Limit)
function getLastRedeemDate($conn, $uid) {
    $stmt = $conn->prepare("SELECT railpoints_created_at FROM railpoints 
                            WHERE railpoints_user_id = ? 
                              AND railpoints_type = 'redeemed'
                              AND railpoints_created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                            ORDER BY railpoints_created_at DESC LIMIT 1");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $res = $stmt->get_result();
    $date = ($res && $res->num_rows > 0) ? $res->fetch_assoc()['railpoints_created_at'] : null;
    $stmt->close();
    return $date;
}

// =========================================================================
// 1. AJAX ENDPOINT: WEEKLY LUCKY SPIN WHEEL (1x / 7 DAYS)
// =========================================================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['ajax_spin_wheel'])) {
    header('Content-Type: application/json; charset=utf-8');

    $last_spin = getLastSpinDate($conn, $user_id);
    if ($last_spin !== null) {
        $next_spin = date('d M Y, h:i A', strtotime($last_spin . ' +7 days'));
        echo json_encode([
            'status'  => 'error',
            'message' => "Anda telah menggunakan putaran percuma minggu ini. Sila cuba lagi selepas {$next_spin}."
        ]);
        exit();
    }

    // 6 Wheel Slices (Index 0 to 5)
    $prizes = [
        ['label' => '+20 RailPoints',      'type' => 'points',  'value' => 20],
        ['label' => '+50 RailPoints',      'type' => 'points',  'value' => 50],
        ['label' => 'RM 3 Ride Voucher',   'type' => 'voucher', 'value' => 3.00],
        ['label' => '+100 RailPoints',     'type' => 'points',  'value' => 100],
        ['label' => '+10 RailPoints',      'type' => 'points',  'value' => 10],
        ['label' => '+200 JACKPOT Pts',    'type' => 'points',  'value' => 200],
    ];

    $win_idx = random_int(0, count($prizes) - 1);
    $prize   = $prizes[$win_idx];

    $conn->begin_transaction();
    try {
        if ($prize['type'] === 'points') {
            $pts  = intval($prize['value']);
            $desc = "Weekly Spin Bonus: " . $prize['label'];
            $ins  = $conn->prepare("INSERT INTO railpoints (railpoints_user_id, railpoints_points, railpoints_type, railpoints_description) VALUES (?, ?, 'earned', ?)");
            $ins->bind_param("iis", $user_id, $pts, $desc);
            $ins->execute();
            $ins->close();
            $win_msg = "Tahniah! Anda memenangi {$prize['label']}!";
        } else {
            // Log 0-point spin entry so weekly limit is tracked cleanly without extra DB tables
            $zero = 0;
            $desc = "Weekly Spin Prize: RM 3.00 Instant Ride Voucher";
            $ins  = $conn->prepare("INSERT INTO railpoints (railpoints_user_id, railpoints_points, railpoints_type, railpoints_description) VALUES (?, ?, 'earned', ?)");
            $ins->bind_param("iis", $user_id, $zero, $desc);
            $ins->execute();
            $ins->close();

            // Issue RM 3 Voucher into `user_vouchers`
            $v_code  = "SPIN-" . strtoupper(substr(md5(uniqid($user_id . '_spin', true)), 0, 7));
            $v_title = "Lucky Spin RM3 Ride Discount";
            $v_amt   = floatval($prize['value']);
            $rw_id   = 0;
            $first_rw = $conn->query("SELECT rewards_id FROM rewards LIMIT 1");
            if ($first_rw && $first_rw->num_rows > 0) {
                $rw_id = intval($first_rw->fetch_assoc()['rewards_id']);
            }
            $ins_v = $conn->prepare("INSERT INTO user_vouchers (uv_user_id, uv_reward_id, uv_title, uv_code, uv_discount_amount, uv_status) VALUES (?, ?, ?, ?, ?, 'active')");
            $ins_v->bind_param("iissd", $user_id, $rw_id, $v_title, $v_code, $v_amt);
            $ins_v->execute();
            $ins_v->close();

            $win_msg = "Jackpot! Anda memenangi baucar RM 3.00 ({$v_code}) — terus dimasukkan ke dompet baucar anda!";
        }

        $conn->commit();
        $new_bal = getUserBalance($conn, $user_id);

        echo json_encode([
            'status'      => 'success',
            'slice_index' => $win_idx,
            'prize_label' => $prize['label'],
            'message'     => $win_msg,
            'new_balance' => number_format($new_bal)
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Ralat memproses ganjaran putaran.']);
    }
    exit();
}

// =========================================================================
// 2. HANDLE REWARD REDEMPTION (1x / 7 DAYS) -> GENERATE DISCOUNT VOUCHER
// =========================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['redeem_reward_id'])) {
    $last_redeem = getLastRedeemDate($conn, $user_id);

    if ($last_redeem !== null) {
        $next_redeem = date('d M Y, h:i A', strtotime($last_redeem . ' +7 days'));
        $error = "Anda hanya boleh menebus baucar sekali seminggu. Sila cuba lagi selepas {$next_redeem}.";
    } else {
        $reward_id = intval($_POST['redeem_reward_id']);
        $bal = getUserBalance($conn, $user_id);

        $rq = $conn->prepare("SELECT * FROM rewards WHERE rewards_id = ? AND rewards_status = 'active'");
        $rq->bind_param("i", $reward_id);
        $rq->execute();
        $r_res = $rq->get_result();

        if ($r_res->num_rows === 1) {
            $rw = $r_res->fetch_assoc();
            $cost = intval($rw['rewards_points_required']);
            $qty  = intval($rw['rewards_quantity']);

            if ($qty <= 0) {
                $error = "Sorry, this reward is currently out of stock.";
            } elseif ($bal < $cost) {
                $error = "Insufficient RailPoints balance to redeem this reward.";
            } else {
                $discount_rm = 5.00;
                if (preg_match('/RM\s*(\d+(?:\.\d+)?)/i', $rw['rewards_title'], $matches)) {
                    $discount_rm = floatval($matches[1]);
                }

                $voucher_code = "KTM-" . strtoupper(substr(md5(uniqid($user_id . '_' . $reward_id, true)), 0, 8));

                $conn->begin_transaction();
                try {
                    $desc = "Redeemed: " . $rw['rewards_title'] . " (" . $voucher_code . ")";
                    $ins_rp = $conn->prepare("INSERT INTO railpoints (railpoints_user_id, railpoints_points, railpoints_type, railpoints_description) VALUES (?, ?, 'redeemed', ?)");
                    $ins_rp->bind_param("iis", $user_id, $cost, $desc);
                    $ins_rp->execute();
                    $ins_rp->close();

                    $conn->query("UPDATE rewards SET rewards_quantity = rewards_quantity - 1 WHERE rewards_id = $reward_id");

                    $ins_uv = $conn->prepare("INSERT INTO user_vouchers (uv_user_id, uv_reward_id, uv_title, uv_code, uv_discount_amount, uv_status) VALUES (?, ?, ?, ?, ?, 'active')");
                    $ins_uv->bind_param("iissd", $user_id, $reward_id, $rw['rewards_title'], $voucher_code, $discount_rm);
                    $ins_uv->execute();
                    $ins_uv->close();

                    $conn->commit();
                    $message = "Success! You redeemed '{$rw['rewards_title']}'. Your Voucher Code is {$voucher_code} (RM " . number_format($discount_rm, 2) . " OFF) — ready to use at Checkout!";
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = "Redemption failed: " . $e->getMessage();
                }
            }
        } else {
            $error = "Selected reward is unavailable.";
        }
        $rq->close();
    }
}

// =========================================================================
// 3. COMPUTE GAMIFICATION STATS (TIERS, PROGRESS & BADGES)
// =========================================================================
$current_points  = getUserBalance($conn, $user_id);
$lifetime_points = getLifetimeEarned($conn, $user_id);

$last_spin_date   = getLastSpinDate($conn, $user_id);
$spun_this_week   = ($last_spin_date !== null);
$next_spin_label  = $spun_this_week ? date('d M Y, h:i A', strtotime($last_spin_date . ' +7 days')) : '';

$last_redeem_date  = getLastRedeemDate($conn, $user_id);
$redeemed_this_week = ($last_redeem_date !== null);
$next_redeem_label  = $redeemed_this_week ? date('d M Y, h:i A', strtotime($last_redeem_date . ' +7 days')) : '';

// Membership Tier Logic
if ($lifetime_points >= 3000) {
    $tier_name  = "Platinum Commuter";
    $tier_icon  = "💎";
    $tier_color = "#38bdf8";
    $next_tier  = "Max Tier Reached";
    $next_goal  = 3000;
    $tier_pct   = 100;
} elseif ($lifetime_points >= 1500) {
    $tier_name  = "Gold Voyager";
    $tier_icon  = "🥇";
    $tier_color = "#facc15";
    $next_tier  = "Platinum Commuter (3,000 pts)";
    $next_goal  = 3000;
    $tier_pct   = min(100, round((($lifetime_points - 1500) / 1500) * 100));
} elseif ($lifetime_points >= 500) {
    $tier_name  = "Silver Traveller";
    $tier_icon  = "🥈";
    $tier_color = "#e2e8f0";
    $next_tier  = "Gold Voyager (1,500 pts)";
    $next_goal  = 1500;
    $tier_pct   = min(100, round((($lifetime_points - 500) / 1000) * 100));
} else {
    $tier_name  = "Bronze Explorer";
    $tier_icon  = "🥉";
    $tier_color = "#fdba74";
    $next_tier  = "Silver Traveller (500 pts)";
    $next_goal  = 500;
    $tier_pct   = min(100, round(($lifetime_points / 500) * 100));
}

// Dynamic Achievement Badges from User's Real Database Activity
$confirmed_trips = 0;
$ets_trips       = 0;
$bk_stat_q = $conn->query("SELECT COUNT(*) AS c,
                           SUM(CASE WHEN LOWER(t.trains_type) LIKE '%ets%' THEN 1 ELSE 0 END) AS ets_c
                           FROM bookings b
                           LEFT JOIN schedules s ON b.bookings_schedule_id = s.schedules_id
                           LEFT JOIN trains t ON s.schedules_train_id = t.trains_id
                           WHERE b.bookings_user_id = $user_id AND b.bookings_status = 'confirmed'");
if ($bk_stat_q && $b_row = $bk_stat_q->fetch_assoc()) {
    $confirmed_trips = intval($b_row['c']);
    $ets_trips       = intval($b_row['ets_c']);
}

$lf_count = 0;
$lf_chk = $conn->query("SHOW TABLES LIKE 'lost_found_items'");
if ($lf_chk && $lf_chk->num_rows > 0) {
    $lf_q = $conn->query("SELECT COUNT(*) AS c FROM lost_found_items WHERE lf_user_id = $user_id");
    if ($lf_q) $lf_count = intval($lf_q->fetch_assoc()['c']);
}

$badges = [
    [
        'icon'     => '🎫',
        'title'    => 'First Ride',
        'desc'     => 'Complete your first confirmed train ticket booking.',
        'unlocked' => ($confirmed_trips >= 1)
    ],
    [
        'icon'     => '🚄',
        'title'    => 'ETS Speedster',
        'desc'     => 'Travel aboard an ETS Platinum or ETS Gold train.',
        'unlocked' => ($ets_trips >= 1)
    ],
    [
        'icon'     => '🏆',
        'title'    => 'Frequent Commuter',
        'desc'     => 'Complete 5 or more confirmed railway journeys.',
        'unlocked' => ($confirmed_trips >= 5)
    ],
    [
        'icon'     => '🌟',
        'title'    => 'Point Collector',
        'desc'     => 'Accumulate 500+ lifetime RailPoints.',
        'unlocked' => ($lifetime_points >= 500)
    ],
    [
        'icon'     => '🤝',
        'title'    => 'Community Helper',
        'desc'     => 'Participate in the KTM GO Lost & Found network.',
        'unlocked' => ($lf_count >= 1)
    ]
];

$rewards_res  = $conn->query("SELECT * FROM rewards WHERE rewards_status = 'active' ORDER BY rewards_points_required ASC");
$vouchers_res = $conn->query("SELECT * FROM user_vouchers WHERE uv_user_id = $user_id ORDER BY uv_status ASC, uv_created_at DESC");
$history_res  = $conn->query("SELECT * FROM railpoints WHERE railpoints_user_id = $user_id ORDER BY railpoints_created_at DESC LIMIT 15");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RailPoints &amp; Gamified Rewards | KTM GO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        .rewards-hero {
            background: linear-gradient(135deg, #091133 0%, #1d3587 100%);
            color: #ffffff;
            padding: 44px 0;
            border-bottom: 4px solid var(--accent);
        }
        .points-banner {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 24px;
        }
        .tier-badge-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.25);
            padding: 6px 14px;
            border-radius: 50px;
            font-size: 0.85rem;
            font-weight: 800;
            margin-bottom: 12px;
        }
        .tier-progress-wrap {
            max-width: 440px;
            margin-top: 14px;
        }
        .tier-progress-bar {
            height: 10px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50px;
            overflow: hidden;
            margin-top: 6px;
        }
        .tier-progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #f59e0b, #fde047);
            border-radius: 50px;
            transition: width 0.6s ease;
        }
        .points-pill {
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.25);
            padding: 20px 30px;
            border-radius: 16px;
            text-align: right;
            min-width: 220px;
        }
        .points-pill span { font-size: 0.8rem; color: #fde68a; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
        .points-pill strong { display: block; font-size: 2.3rem; font-weight: 800; color: #ffffff; margin-top: 2px; }

        .rewards-workspace { padding: 40px 0 80px; }
        .section-heading { font-size: 1.28rem; font-weight: 800; color: var(--primary); margin-bottom: 16px; }

        /* GAMIFICATION TOP GRID: SPIN WHEEL + ACHIEVEMENT BADGES */
        .gami-top-grid {
            display: grid;
            grid-template-columns: 400px 1fr;
            gap: 24px;
            margin-bottom: 42px;
            align-items: stretch;
        }
        .wheel-card, .badges-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 26px;
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.04);
        }
        .wheel-stage {
            position: relative;
            width: 240px;
            height: 240px;
            margin: 18px auto;
        }
        .wheel-pointer {
            position: absolute;
            top: -12px;
            left: 50%;
            transform: translateX(-50%);
            width: 0; height: 0;
            border-left: 14px solid transparent;
            border-right: 14px solid transparent;
            border-top: 24px solid #dc2626;
            z-index: 10;
            filter: drop-shadow(0 3px 4px rgba(0,0,0,0.25));
        }
        .wheel-disc {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            border: 8px solid #1b2856;
            box-shadow: 0 10px 25px rgba(27, 40, 86, 0.22);
            background: conic-gradient(
                #1b2856 0deg 60deg,
                #f59e0b 60deg 120deg,
                #0f766e 120deg 180deg,
                #1d4ed8 180deg 240deg,
                #475569 240deg 300deg,
                #b91c1c 300deg 360deg
            );
            position: relative;
            transition: transform 4.2s cubic-bezier(0.15, 0.85, 0.25, 1);
        }
        .wheel-label {
            position: absolute;
            top: 50%;
            left: 50%;
            width: 105px;
            transform-origin: 0 0;
            color: #ffffff;
            font-size: 0.72rem;
            font-weight: 800;
            text-align: right;
            padding-right: 14px;
            text-shadow: 0 1px 3px rgba(0,0,0,0.45);
        }
        .wheel-center-cap {
            position: absolute;
            top: 50%; left: 50%;
            transform: translate(-50%, -50%);
            width: 48px; height: 48px;
            border-radius: 50%;
            background: #ffffff;
            border: 4px solid #f59e0b;
            display: flex; align-items: center; justify-content: center;
            font-weight: 900; font-size: 0.75rem; color: #1b2856;
            z-index: 5;
        }
        .btn-spin {
            width: 100%;
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: #0f172a;
            border: none;
            padding: 13px;
            border-radius: 10px;
            font-weight: 800;
            font-size: 0.95rem;
            cursor: pointer;
            box-shadow: 0 6px 16px rgba(245, 158, 11, 0.3);
        }
        .btn-spin:disabled {
            background: #e2e8f0;
            color: #64748b;
            box-shadow: none;
            cursor: not-allowed;
        }

        /* BADGES GRID */
        .badges-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
            gap: 14px;
            margin-top: 14px;
        }
        .badge-tile {
            border: 1.5px solid #e2e8f0;
            border-radius: 14px;
            padding: 16px;
            text-align: center;
            background: #f8fafc;
            transition: transform 0.2s;
        }
        .badge-tile.unlocked {
            background: #ffffff;
            border-color: #f59e0b;
            box-shadow: 0 4px 14px rgba(245, 158, 11, 0.12);
        }
        .badge-tile.locked {
            opacity: 0.55;
            filter: grayscale(85%);
        }
        .badge-tile-icon {
            font-size: 2rem;
            margin-bottom: 8px;
            display: block;
        }

        /* REWARDS & VOUCHERS */
        .rewards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }
        .reward-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 24px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        }
        .reward-cost {
            display: inline-block;
            background: #fef3c7;
            color: #92400e;
            font-weight: 800;
            font-size: 0.82rem;
            padding: 4px 12px;
            border-radius: 50px;
            margin-bottom: 12px;
        }
        .voucher-wallet {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 16px;
            margin-bottom: 40px;
        }
        .voucher-ticket {
            background: #ffffff;
            border: 2px dashed var(--accent);
            border-radius: 12px;
            padding: 18px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }
        .voucher-ticket.used {
            border-color: #cbd5e1;
            opacity: 0.65;
            background: #f8fafc;
        }
        .code-box {
            font-family: monospace;
            font-size: 0.95rem;
            font-weight: 800;
            background: #eef2ff;
            color: var(--primary);
            padding: 5px 10px;
            border-radius: 6px;
            display: inline-block;
            margin-top: 6px;
        }
        .btn-copy-code {
            background: var(--primary);
            color: #ffffff;
            border: none;
            padding: 5px 10px;
            border-radius: 6px;
            font-size: 0.74rem;
            font-weight: 700;
            cursor: pointer;
            margin-left: 6px;
        }
        .history-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 24px;
        }
        .hist-row {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.92rem;
        }
        .hist-row:last-child { border-bottom: none; }

        @media (max-width: 960px) {
            .gami-top-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <?php include '../includes/navbar.php'; ?>

    <div class="rewards-hero">
        <div class="container points-banner">
            <div>
                <div class="tier-badge-pill" style="color: <?php echo $tier_color; ?>;">
                    <span><?php echo $tier_icon; ?></span>
                    <span><?php echo htmlspecialchars($tier_name); ?></span>
                </div>
                <h1>KTM GO Rewards &amp; Loyalty Hub</h1>
                <p style="color:#cbd5e1; margin-top:6px;">Earn 10 RailPoints per RM 1 spent, spin weekly for bonus prizes, and redeem instant checkout discount vouchers (1x / week).</p>

                <div class="tier-progress-wrap">
                    <div style="display:flex; justify-content:space-between; font-size:0.78rem; color:#e2e8f0; font-weight:700;">
                        <span>Lifetime Earned: <?php echo number_format($lifetime_points); ?> pts</span>
                        <span>Next: <?php echo htmlspecialchars($next_tier); ?></span>
                    </div>
                    <div class="tier-progress-bar">
                        <div class="tier-progress-fill" style="width: <?php echo $tier_pct; ?>%;"></div>
                    </div>
                </div>
            </div>

            <div class="points-pill">
                <span>Redeemable Balance</span>
                <strong id="livePointsDisplay">⭐ <?php echo number_format($current_points); ?> pts</strong>
                <small style="color:#cbd5e1; font-size:0.76rem;"><?php echo $confirmed_trips; ?> Confirmed Trip(s)</small>
            </div>
        </div>
    </div>

    <section class="rewards-workspace">
        <div class="container">
            <?php if ($message): ?>
                <div style="background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0; padding:14px 18px; border-radius:10px; margin-bottom:24px; font-weight:700;">
                    🎉 <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div style="background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; padding:14px 18px; border-radius:10px; margin-bottom:24px; font-weight:700;">
                    ⚠️ <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <!-- ==========================================
                 GAMIFICATION ARENA: WEEKLY LUCKY SPIN + BADGES
                 ========================================== -->
            <div class="gami-top-grid">
                <!-- LEFT: WEEKLY LUCKY SPIN WHEEL -->
                <div class="wheel-card">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <h2 style="font-size:1.15rem; font-weight:800; color:var(--primary);">🎡 Weekly Lucky Spin</h2>
                        <span style="background:#fef3c7; color:#92400e; font-size:0.72rem; font-weight:800; padding:4px 10px; border-radius:50px;">1x FREE / WEEK</span>
                    </div>
                    <p style="font-size:0.83rem; color:#64748b; margin-top:4px;">Spin the wheel once a week to win bonus RailPoints or an instant RM 3 ticket voucher!</p>

                    <div class="wheel-stage">
                        <div class="wheel-pointer"></div>
                        <div class="wheel-disc" id="luckyWheelDisc">
                            <div class="wheel-label" style="transform: rotate(-60deg) translate(8px, -50%);">+20 pts</div>
                            <div class="wheel-label" style="transform: rotate(0deg) translate(8px, -50%);">+50 pts</div>
                            <div class="wheel-label" style="transform: rotate(60deg) translate(8px, -50%);">RM3 Off</div>
                            <div class="wheel-label" style="transform: rotate(120deg) translate(8px, -50%);">+100 pts</div>
                            <div class="wheel-label" style="transform: rotate(180deg) translate(8px, -50%);">+10 pts</div>
                            <div class="wheel-label" style="transform: rotate(240deg) translate(8px, -50%);">+200 pts</div>
                        </div>
                        <div class="wheel-center-cap">KTM</div>
                    </div>

                    <div id="spinResultBanner" style="display:none; background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0; padding:10px 12px; border-radius:8px; font-size:0.83rem; font-weight:700; margin-bottom:12px; text-align:center;"></div>

                    <button type="button" id="btnSpinWheel" class="btn-spin" <?php echo $spun_this_week ? 'disabled' : ''; ?> onclick="triggerWeeklySpin()">
                        <?php echo $spun_this_week ? '✓ Spun This Week' : '🎯 Spin Now for Free!'; ?>
                    </button>
                    <?php if ($spun_this_week): ?>
                        <p style="text-align:center; font-size:0.75rem; color:#64748b; margin-top:8px;">
                            Next spin available: <strong><?php echo htmlspecialchars($next_spin_label); ?></strong>
                        </p>
                    <?php endif; ?>
                </div>

                <!-- RIGHT: ACHIEVEMENT BADGES -->
                <div class="badges-card">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                        <div>
                            <h2 style="font-size:1.15rem; font-weight:800; color:var(--primary);">🏅 Commuter Achievement Badges</h2>
                            <p style="font-size:0.83rem; color:#64748b; margin-top:4px;">Unlock milestone badges automatically as you travel with KTM GO.</p>
                        </div>
                        <span style="background:#eef2ff; color:var(--primary); font-size:0.78rem; font-weight:800; padding:5px 12px; border-radius:50px;">
                            <?php echo count(array_filter($badges, fn($b) => $b['unlocked'])); ?> / <?php echo count($badges); ?> Unlocked
                        </span>
                    </div>

                    <div class="badges-grid">
                        <?php foreach ($badges as $bg): ?>
                            <div class="badge-tile <?php echo $bg['unlocked'] ? 'unlocked' : 'locked'; ?>">
                                <span class="badge-tile-icon"><?php echo $bg['icon']; ?></span>
                                <strong style="display:block; font-size:0.9rem; color:#0f172a; margin-bottom:4px;"><?php echo htmlspecialchars($bg['title']); ?></strong>
                                <p style="font-size:0.76rem; color:#64748b; line-height:1.4; margin-bottom:8px;"><?php echo htmlspecialchars($bg['desc']); ?></p>
                                <?php if ($bg['unlocked']): ?>
                                    <span style="background:#dcfce7; color:#15803d; font-size:0.68rem; font-weight:800; padding:3px 9px; border-radius:50px;">✓ UNLOCKED</span>
                                <?php else: ?>
                                    <span style="background:#e2e8f0; color:#475569; font-size:0.68rem; font-weight:800; padding:3px 9px; border-radius:50px;">🔒 LOCKED</span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- MY REDEEMED VOUCHER WALLET -->
            <h2 class="section-heading">🎟️ My Active Voucher Wallet (Use at Checkout)</h2>
            <div class="voucher-wallet">
                <?php if ($vouchers_res && $vouchers_res->num_rows > 0): ?>
                    <?php while ($v = $vouchers_res->fetch_assoc()): 
                        $is_active = ($v['uv_status'] === 'active');
                    ?>
                        <div class="voucher-ticket <?php echo !$is_active ? 'used' : ''; ?>">
                            <div>
                                <strong style="color:var(--primary); font-size:1rem;"><?php echo htmlspecialchars($v['uv_title']); ?></strong>
                                <div style="font-size:0.82rem; color:#64748b;">Discount: <strong>RM <?php echo number_format(floatval($v['uv_discount_amount']), 2); ?> OFF</strong></div>
                                <div>
                                    <span class="code-box"><?php echo htmlspecialchars($v['uv_code']); ?></span>
                                    <?php if ($is_active): ?>
                                        <button type="button" class="btn-copy-code" onclick="copyVoucherCode('<?php echo htmlspecialchars($v['uv_code']); ?>', this)">Copy</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div>
                                <?php if ($is_active): ?>
                                    <span style="background:#dcfce7; color:#15803d; font-size:0.75rem; font-weight:800; padding:4px 10px; border-radius:50px;">ACTIVE</span>
                                <?php else: ?>
                                    <span style="background:#e2e8f0; color:#475569; font-size:0.75rem; font-weight:800; padding:4px 10px; border-radius:50px;">USED</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div style="grid-column:1/-1; background:#ffffff; border:1px solid #e2e8f0; border-radius:12px; padding:20px; color:#64748b; font-size:0.9rem;">
                        You have no redeemed vouchers yet. Spin the wheel above or redeem a reward below to receive a discount code!
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWARD CATALOGUE -->
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
                <h2 class="section-heading" style="margin-bottom:0;">🎁 Redeem Ticket Discount Vouchers</h2>
                <span style="background:#eef2ff; color:var(--primary); font-size:0.75rem; font-weight:800; padding:5px 12px; border-radius:50px;">LIMIT: 1x REDEMPTION / WEEK</span>
            </div>

            <?php if ($redeemed_this_week): ?>
                <div style="background:#fef9c3; color:#854d0e; border:1px solid #fde047; padding:12px 16px; border-radius:10px; margin-bottom:20px; font-size:0.86rem; font-weight:700;">
                    ⏳ Anda telah menebus baucar minggu ini. Penebusan seterusnya dibuka pada: <strong><?php echo htmlspecialchars($next_redeem_label); ?></strong>
                </div>
            <?php endif; ?>

            <div class="rewards-grid">
                <?php if ($rewards_res && $rewards_res->num_rows > 0): ?>
                    <?php while ($rw = $rewards_res->fetch_assoc()): 
                        $has_stock  = (intval($rw['rewards_quantity']) > 0);
                        $has_points = ($current_points >= intval($rw['rewards_points_required']));
                        $can_redeem = (!$redeemed_this_week && $has_stock && $has_points);
                        if ($redeemed_this_week) {
                            $btn_text = 'Redeemed This Week';
                        } elseif (!$has_stock) {
                            $btn_text = 'Out of Stock';
                        } elseif (!$has_points) {
                            $btn_text = 'Insufficient Points';
                        } else {
                            $btn_text = 'Redeem Voucher Now';
                        }
                    ?>
                        <div class="reward-card">
                            <div>
                                <span class="reward-cost">⭐ <?php echo number_format(intval($rw['rewards_points_required'])); ?> pts</span>
                                <h3 style="color:#0f172a; font-size:1.12rem; margin-bottom:8px;"><?php echo htmlspecialchars($rw['rewards_title']); ?></h3>
                                <p style="color:#64748b; font-size:0.88rem; line-height:1.5; margin-bottom:16px;"><?php echo htmlspecialchars($rw['rewards_description']); ?></p>
                            </div>
                            <div>
                                <div style="font-size:0.78rem; color:#64748b; margin-bottom:10px;">Stock left: <strong><?php echo intval($rw['rewards_quantity']); ?></strong></div>
                                <form method="POST" action="">
                                    <input type="hidden" name="redeem_reward_id" value="<?php echo intval($rw['rewards_id']); ?>">
                                    <button type="submit" class="btn-primary" style="width:100%; border:none; padding:11px; border-radius:8px; font-weight:700; cursor:<?php echo $can_redeem ? 'pointer' : 'not-allowed'; ?>; opacity:<?php echo $can_redeem ? '1' : '0.5'; ?>;" <?php echo $can_redeem ? '' : 'disabled'; ?>>
                                        <?php echo $btn_text; ?>
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php endif; ?>
            </div>

            <!-- POINTS LEDGER -->
            <h2 class="section-heading">📜 Recent RailPoints Activity</h2>
            <div class="history-card">
                <?php if ($history_res && $history_res->num_rows > 0): ?>
                    <?php while ($h = $history_res->fetch_assoc()): ?>
                        <div class="hist-row">
                            <div>
                                <strong><?php echo htmlspecialchars($h['railpoints_description']); ?></strong>
                                <div style="font-size:0.78rem; color:#64748b;"><?php echo date('d M Y, h:i A', strtotime($h['railpoints_created_at'])); ?></div>
                            </div>
                            <div style="font-weight:800; color:<?php echo ($h['railpoints_type'] === 'earned') ? '#15803d' : '#dc2626'; ?>;">
                                <?php echo ($h['railpoints_type'] === 'earned') ? '+' : '-'; ?><?php echo number_format(intval($h['railpoints_points'])); ?> pts
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p style="color:#64748b;">No RailPoints transactions recorded yet.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <script src="../assets/js/script.js"></script>
    <script>
        let currentRotation = 0;

        async function triggerWeeklySpin() {
            const btn = document.getElementById('btnSpinWheel');
            const disc = document.getElementById('luckyWheelDisc');
            const banner = document.getElementById('spinResultBanner');
            if (!btn || btn.disabled) return;

            btn.disabled = true;
            btn.textContent = 'Spinning...';

            try {
                const formData = new FormData();
                formData.append('ajax_spin_wheel', '1');

                const res = await fetch('rewards.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();

                if (data.status === 'success') {
                    // Each slice is 60 deg; center of slice i is (i * 60 + 30) deg
                    const sliceCenter = (data.slice_index * 60) + 30;
                    const targetAngle = 360 - sliceCenter;
                    currentRotation += (360 * 5) + targetAngle;
                    disc.style.transform = `rotate(${currentRotation}deg)`;

                    setTimeout(() => {
                        banner.style.display = 'block';
                        banner.textContent = '🎉 ' + data.message;
                        btn.textContent = '✓ Spun This Week';
                        const ptsEl = document.getElementById('livePointsDisplay');
                        if (ptsEl && data.new_balance) {
                            ptsEl.textContent = '⭐ ' + data.new_balance + ' pts';
                        }
                        if (data.message.includes('SPIN-')) {
                            setTimeout(() => window.location.reload(), 1800);
                        }
                    }, 4300);
                } else {
                    banner.style.display = 'block';
                    banner.style.background = '#fef2f2';
                    banner.style.color = '#b91c1c';
                    banner.textContent = '⚠️ ' + data.message;
                    btn.textContent = 'Unavailable';
                }
            } catch (err) {
                btn.disabled = false;
                btn.textContent = '🎯 Spin Now for Free!';
            }
        }

        function copyVoucherCode(code, btnEl) {
            navigator.clipboard.writeText(code).then(() => {
                const orig = btnEl.textContent;
                btnEl.textContent = 'Copied!';
                btnEl.style.background = '#15803d';
                setTimeout(() => {
                    btnEl.textContent = orig;
                    btnEl.style.background = '';
                }, 1500);
            });
        }
    </script>
</body>
</html>