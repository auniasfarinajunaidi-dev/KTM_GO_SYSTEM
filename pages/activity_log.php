<?php
session_start();
require_once __DIR__ . '/../config/databases.php';

// Security check: Only allow logged-in users
if (!isset($_SESSION['users_id'])) {
    header("Location: login.php");
    exit();
}

$user_id   = intval($_SESSION['users_id']);
$user_role = $_SESSION['users_role'] ?? 'user';

// Whitelist allowed actions (including LOGOUT)
$allowed_actions = ['LOGIN', 'LOGOUT', 'BOOKING', 'PROFILE_UPDATE', 'PASSWORD_CHANGE', 'REFUND_REQUEST', 'REWARD', 'LOST_FOUND'];

$filter_action = isset($_GET['action']) && in_array(strtoupper($_GET['action']), $allowed_actions, true) ? strtoupper($_GET['action']) : '';
$filter_from   = trim($_GET['from'] ?? '');
$filter_to     = trim($_GET['to'] ?? '');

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

$sql = "SELECT log_id, user_role, action_type, description, ip_address, created_at 
        FROM activity_logs 
        WHERE " . implode(" AND ", $where) . " 
        ORDER BY created_at DESC LIMIT 100";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$logs_res = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Activity Logs | KTM GO</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .page-wrap { max-width: 1050px; margin: 40px auto; padding: 0 20px; }
        .card {
            background: #ffffff;
            border-radius: 16px;
            padding: 28px;
            box-shadow: 0 10px 28px rgba(15, 31, 92, 0.08);
            border: 1px solid #e2e8f0;
        }
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 14px;
        }
        .card-header h1 { color: #0f1f5c; font-size: 1.45rem; font-weight: 800; }
        .privacy-note {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1e40af;
            padding: 10px 14px;
            border-radius: 10px;
            font-size: 0.84rem;
            margin-bottom: 18px;
        }
        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: end;
            background: #f8fafc;
            padding: 16px;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            margin-bottom: 20px;
        }
        .filter-bar .form-group { flex: 1; min-width: 150px; margin: 0; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.88rem; }
        th {
            background: #f8fafc;
            color: #475569;
            font-size: 0.75rem;
            text-transform: uppercase;
            padding: 12px;
            border-bottom: 2px solid #e2e8f0;
            text-align: left;
        }
        td { padding: 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        .badge {
            padding: 4px 10px;
            border-radius: 50px;
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            display: inline-block;
            background: #e0e7ff;
            color: #1e40af;
        }
        .badge-login { background: #dcfce7; color: #15803d; }
        .badge-logout { background: #f1f5f9; color: #475569; }
        .badge-booking { background: #fef3c7; color: #92400e; }
        .badge-refund { background: #fee2e2; color: #b91c1c; }
    </style>
</head>
<body>

    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <main class="page-wrap">
        <div class="card">
            <div class="card-header">
                <div>
                    <h1>My Activity Logs</h1>
                    <p style="color:#64748b; font-size:0.88rem;">Recent security and account actions recorded on your KTM GO profile.</p>
                </div>
                <a href="profile.php" class="btn-outline btn-sm">← Back to Profile</a>
            </div>

            <div class="privacy-note">
                🔒 <strong>Privacy Protected:</strong> Your IP address is automatically masked before storage, and sensitive information such as passwords or IC numbers is never logged.
            </div>

            <form method="GET" action="activity_log.php" class="filter-bar">
                <div class="form-group">
                    <label for="action">Action Type</label>
                    <select name="action" id="action">
                        <option value="">All Actions</option>
                        <?php foreach ($allowed_actions as $act): ?>
                            <option value="<?php echo $act; ?>" <?php echo ($filter_action === $act) ? 'selected' : ''; ?>>
                                <?php echo $act; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="from">From Date</label>
                    <input type="date" name="from" id="from" value="<?php echo htmlspecialchars($filter_from, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="form-group">
                    <label for="to">To Date</label>
                    <input type="date" name="to" id="to" value="<?php echo htmlspecialchars($filter_to, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div style="display:flex; gap:8px;">
                    <button type="submit" class="btn-primary btn-sm" style="height:44px; padding:0 18px;">Filter</button>
                    <a href="activity_log.php" class="btn-outline btn-sm" style="height:44px; line-height:28px;">Reset</a>
                </div>
            </form>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Date &amp; Time</th>
                            <th>Action</th>
                            <th>Description</th>
                            <th>Masked IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($logs_res && $logs_res->num_rows > 0): ?>
                            <?php while ($lg = $logs_res->fetch_assoc()): 
                                $act = strtoupper($lg['action_type']);
                                $bclass = 'badge';
                                if ($act === 'LOGIN') $bclass .= ' badge-login';
                                elseif ($act === 'LOGOUT') $bclass .= ' badge-logout';
                                elseif ($act === 'BOOKING') $bclass .= ' badge-booking';
                                elseif ($act === 'REFUND_REQUEST') $bclass .= ' badge-refund';
                            ?>
                                <tr>
                                    <td style="white-space:nowrap; color:#475569;">
                                        <?php echo date('d M Y, h:i A', strtotime($lg['created_at'])); ?>
                                    </td>
                                    <td><span class="<?php echo $bclass; ?>"><?php echo htmlspecialchars($act, ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    <td><?php echo htmlspecialchars($lg['description'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td style="font-family:monospace; color:#64748b;"><?php echo htmlspecialchars($lg['ip_address'] ?? 'masked', ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" style="text-align:center; color:#64748b; padding:28px;">No activity logs found for your account.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <script src="../assets/js/script.js"></script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
<?php
$stmt->close();
?>