<?php
session_start();
require_once '../config/databases.php';

if (!isset($_SESSION['users_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = intval($_SESSION['users_id']);

// Whitelist action types for safe filtering
$allowed_actions = [
    'LOGIN'           => 'Login',
    'BOOKING'         => 'Ticket Booking',
    'PROFILE_UPDATE'  => 'Profile Update',
    'PASSWORD_CHANGE' => 'Password Change',
    'REFUND_REQUEST'  => 'Refund Request',
    'REWARD'          => 'Rewards & Spin',
    'LOST_FOUND'      => 'Lost & Found'
];

$filter_action = strtoupper(trim($_GET['action'] ?? ''));
if (!array_key_exists($filter_action, $allowed_actions)) {
    $filter_action = '';
}

$filter_from = trim($_GET['from_date'] ?? '');
$filter_to   = trim($_GET['to_date'] ?? '');
$search      = trim($_GET['search'] ?? '');

// Strict isolation: ALWAYS lock query to the logged-in user_id
$where  = ["user_id = ?"];
$params = [$user_id];
$types  = "i";

if ($filter_action !== '') {
    $where[]  = "action_type = ?";
    $params[] = $filter_action;
    $types   .= "s";
}
if ($filter_from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter_from)) {
    $where[]  = "DATE(created_at) >= ?";
    $params[] = $filter_from;
    $types   .= "s";
}
if ($filter_to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter_to)) {
    $where[]  = "DATE(created_at) <= ?";
    $params[] = $filter_to;
    $types   .= "s";
}
if ($search !== '') {
    $where[]  = "description LIKE ?";
    $params[] = "%" . $search . "%";
    $types   .= "s";
}

$sql = "SELECT log_id, action_type, description, ip_address, created_at
        FROM activity_logs
        WHERE " . implode(" AND ", $where) . "
        ORDER BY created_at DESC
        LIMIT 100";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$logs_res = $stmt->get_result();

function getActionBadgeStyle($action) {
    switch ($action) {
        case 'LOGIN':           return ['bg' => '#e0f2fe', 'color' => '#0369a1', 'label' => 'LOGIN'];
        case 'BOOKING':         return ['bg' => '#dcfce7', 'color' => '#15803d', 'label' => 'BOOKING'];
        case 'PROFILE_UPDATE':  return ['bg' => '#ede9fe', 'color' => '#6d28d9', 'label' => 'PROFILE'];
        case 'PASSWORD_CHANGE': return ['bg' => '#fef3c7', 'color' => '#b45309', 'label' => 'SECURITY'];
        case 'REFUND_REQUEST':  return ['bg' => '#fee2e2', 'color' => '#b91c1c', 'label' => 'REFUND'];
        case 'REWARD':          return ['bg' => '#fef9c3', 'color' => '#854d0e', 'label' => 'REWARD'];
        case 'LOST_FOUND':      return ['bg' => '#f1f5f9', 'color' => '#334155', 'label' => 'LOST & FOUND'];
        default:                return ['bg' => '#f1f5f9', 'color' => '#475569', 'label' => $action];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Activity History | KTM GO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        .page-banner {
            background: linear-gradient(135deg, #131b4d 0%, #25368a 100%);
            color: #ffffff;
            padding: 40px 0;
            border-bottom: 4px solid var(--accent);
        }
        .log-workspace { padding: 36px 0 80px; }
        .filter-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.04);
        }
        .filter-grid {
            display: grid;
            grid-template-columns: 1.3fr 1fr 1fr 1.2fr auto;
            gap: 12px;
            align-items: end;
        }
        .filter-group label {
            display: block;
            font-size: 0.78rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 5px;
        }
        .filter-group input, .filter-group select {
            width: 100%;
            padding: 9px 11px;
            border: 1.5px solid #cbd5e1;
            border-radius: 8px;
            font-size: 0.88rem;
            font-family: inherit;
        }
        .btn-filter {
            background: #1e296b;
            color: #ffffff;
            border: none;
            padding: 10px 18px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.88rem;
            cursor: pointer;
        }
        .btn-reset {
            display: inline-block;
            background: #f1f5f9;
            color: #334155;
            text-decoration: none;
            padding: 10px 14px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.88rem;
            margin-left: 6px;
        }
        .privacy-note {
            background: #f0fdf4;
            color: #166534;
            border: 1px solid #bbf7d0;
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 0.84rem;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .table-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            overflow-x: auto;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.04);
        }
        .log-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
        }
        .log-table th {
            background: #f8fafc;
            color: #334155;
            text-align: left;
            padding: 13px 16px;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            border-bottom: 1.5px solid #e2e8f0;
        }
        .log-table td {
            padding: 14px 16px;
            border-bottom: 1px solid #f1f5f9;
            color: #0f172a;
        }
        .log-table tr:last-child td { border-bottom: none; }
        .badge-act {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 50px;
            font-size: 0.72rem;
            font-weight: 800;
        }
        @media (max-width: 900px) {
            .filter-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <?php include '../includes/navbar.php'; ?>

    <div class="page-banner">
        <div class="container">
            <h1>My Activity History</h1>
            <p style="color:#cbd5e1; margin-top:4px;">Monitor your recent account logins, ticket bookings, and security updates.</p>
        </div>
    </div>

    <section class="log-workspace">
        <div class="container">

            <div class="privacy-note">
                <span>🔒</span>
                <span><strong>Privacy Protected:</strong> This history is strictly private to your account, read-only for security, and your IP address is automatically masked.</span>
            </div>

            <form method="GET" action="" class="filter-card">
                <div class="filter-grid">
                    <div class="filter-group">
                        <label for="search">Search Details</label>
                        <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. KTM-00012 or password">
                    </div>
                    <div class="filter-group">
                        <label for="action">Activity Type</label>
                        <select id="action" name="action">
                            <option value="">All Activities</option>
                            <?php foreach ($allowed_actions as $key => $label): ?>
                                <option value="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($filter_action === $key) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="from_date">From Date</label>
                        <input type="date" id="from_date" name="from_date" value="<?php echo htmlspecialchars($filter_from, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="filter-group">
                        <label for="to_date">To Date</label>
                        <input type="date" id="to_date" name="to_date" value="<?php echo htmlspecialchars($filter_to, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div style="display:flex; align-items:center;">
                        <button type="submit" class="btn-filter">Filter</button>
                        <a href="activity_log.php" class="btn-reset">Reset</a>
                    </div>
                </div>
            </form>

            <div class="table-card">
                <table class="log-table">
                    <thead>
                        <tr>
                            <th>Date &amp; Time</th>
                            <th>Activity Type</th>
                            <th>Description</th>
                            <th>IP Address (Masked)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($logs_res && $logs_res->num_rows > 0): ?>
                            <?php while ($row = $logs_res->fetch_assoc()):
                                $badge = getActionBadgeStyle($row['action_type']);
                            ?>
                                <tr>
                                    <td style="white-space:nowrap; color:#475569; font-size:0.84rem;">
                                        <?php echo date('d M Y, h:i A', strtotime($row['created_at'])); ?>
                                    </td>
                                    <td>
                                        <span class="badge-act" style="background:<?php echo $badge['bg']; ?>; color:<?php echo $badge['color']; ?>;">
                                            <?php echo htmlspecialchars($badge['label'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['description'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td style="font-family:monospace; color:#64748b; font-size:0.84rem;">
                                        <?php echo htmlspecialchars($row['ip_address'] ?? 'masked', ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" style="text-align:center; padding:32px; color:#64748b;">
                                    No activity records match your current filter.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </section>

    <script src="../assets/js/script.js"></script>
</body>
</html>
<?php $stmt->close(); ?>