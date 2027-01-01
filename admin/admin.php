<?php
session_start();
require_once __DIR__ . '/../config/databases.php';
if (file_exists(__DIR__ . '/../includes/logger.php')) {
    require_once __DIR__ . '/../includes/logger.php';
}

// Security check: Only allow authenticated administrators
if (!isset($_SESSION['users_id']) || ($_SESSION['users_role'] ?? '') !== 'admin') {
    header("Location: ../pages/login.php");
    exit();
}

// Load backend handlers & data queries
require_once __DIR__ . '/admin_actions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Corporate Operations Portal | KTM GO Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/admin_assets.php'; ?>
</head>
<body>

    <!-- Corporate Sidebar -->
    <aside class="corp-sidebar">
        <div class="sb-brand">
            <img src="../assets/images/ktmb-logo.png" alt="KTMB" onerror="this.style.display='none'">
            <div>
                <strong>KTM GO</strong>
                <span>Corporate Admin</span>
            </div>
        </div>

        <nav class="sb-menu">
            <button type="button" class="sb-item <?php echo $active_tab === 'dashboard' ? 'active' : ''; ?>" data-tab="dashboard">
                <span>📊 Dashboard &amp; Reports</span>
            </button>
            <button type="button" class="sb-item <?php echo $active_tab === 'operations' ? 'active' : ''; ?>" data-tab="operations">
                <span>🚄 Operations</span>
            </button>
            <button type="button" class="sb-item <?php echo $active_tab === 'bookings' ? 'active' : ''; ?>" data-tab="bookings">
                <span>🎫 Bookings &amp; Seats</span>
                <?php if ($pending_refunds > 0): ?><span class="sb-badge"><?php echo $pending_refunds; ?></span><?php endif; ?>
            </button>
            <button type="button" class="sb-item <?php echo $active_tab === 'lostfound' ? 'active' : ''; ?>" data-tab="lostfound">
                <span>🧳 Lost &amp; Found</span>
                <?php if ($pending_claims > 0): ?><span class="sb-badge"><?php echo $pending_claims; ?></span><?php endif; ?>
            </button>
            <button type="button" class="sb-item <?php echo $active_tab === 'users' ? 'active' : ''; ?>" data-tab="users">
                <span>🛡️ Users &amp; Audit Logs</span>
            </button>
        </nav>

        <div class="sb-footer">
            <div style="color:#94a3b8;">Signed in as</div>
            <strong><?php echo htmlspecialchars($_SESSION['users_username'], ENT_QUOTES, 'UTF-8'); ?></strong><br>
            <a href="javascript:void(0);" onclick="openLogoutModal()">⏻ Sign Out</a>
        </div>
    </aside>

    <!-- Main Workspace -->
    <div class="corp-main">
        <header class="corp-topbar">
            <h1 id="topbarTitle">Dashboard &amp; Sales Reports</h1>
            <div class="corp-topbar-right">
                <a href="../index.php" target="_blank" class="btn-public">View Public Site ↗</a>
            </div>
        </header>

        <main class="corp-workspace">
            <?php if ($success): ?>
                <div style="background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0; padding:12px 16px; border-radius:10px; margin-bottom:20px; font-weight:600; font-size:0.86rem;">
                    ✅ <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div style="background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; padding:12px 16px; border-radius:10px; margin-bottom:20px; font-weight:600; font-size:0.86rem;">
                    ⚠️ <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <!-- 1. DASHBOARD & REPORTS -->
            <section id="pane-dashboard" class="pane <?php echo $active_tab === 'dashboard' ? 'active' : ''; ?>">
                <div class="kpi-grid">
                    <div class="kpi-card amber"><span>Total Revenue</span><strong>RM <?php echo number_format($total_revenue, 2); ?></strong></div>
                    <div class="kpi-card green"><span>Confirmed Bookings</span><strong><?php echo number_format($total_bookings); ?></strong></div>
                    <div class="kpi-card"><span>Active Schedules</span><strong><?php echo number_format($active_schedules); ?></strong></div>
                    <div class="kpi-card"><span>Registered Users</span><strong><?php echo number_format($total_users); ?></strong></div>
                </div>

                <div class="panel">
                    <div class="panel-head">
                        <div>
                            <h2>Sales &amp; Transaction Reports</h2>
                            <p>Filter booking records by date or status, then export to PDF, CSV, or Print.</p>
                        </div>
                        <div class="no-print" style="display:flex; gap:8px;">
                            <a href="admin.php?export_pdf=1&rep_from=<?php echo urlencode($rep_from); ?>&rep_to=<?php echo urlencode($rep_to); ?>&rep_status=<?php echo urlencode($rep_status); ?>" class="btn-sm danger">📄 PDF</a>
                            <a href="admin.php?export_csv=1&rep_from=<?php echo urlencode($rep_from); ?>&rep_to=<?php echo urlencode($rep_to); ?>&rep_status=<?php echo urlencode($rep_status); ?>" class="btn-sm success">📥 CSV</a>
                            <button type="button" onclick="window.print()" class="btn-sm">🖨️ Print</button>
                        </div>
                    </div>

                    <form method="GET" action="admin.php" class="filter-bar no-print">
                        <input type="hidden" name="tab" value="dashboard">
                        <div><label>From Date</label><input type="date" name="rep_from" value="<?php echo htmlspecialchars($rep_from, ENT_QUOTES, 'UTF-8'); ?>"></div>
                        <div><label>To Date</label><input type="date" name="rep_to" value="<?php echo htmlspecialchars($rep_to, ENT_QUOTES, 'UTF-8'); ?>"></div>
                        <div>
                            <label>Booking Status</label>
                            <select name="rep_status">
                                <option value="all" <?php echo $rep_status === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                                <option value="confirmed" <?php echo $rep_status === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                <option value="refund_requested" <?php echo $rep_status === 'refund_requested' ? 'selected' : ''; ?>>Refund Requested</option>
                                <option value="refunded" <?php echo $rep_status === 'refunded' ? 'selected' : ''; ?>>Refunded</option>
                                <option value="cancelled" <?php echo $rep_status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                        </div>
                        <div style="flex:0; display:flex; gap:6px;">
                            <button type="submit" class="btn-primary">Filter</button>
                            <a href="admin.php?tab=dashboard" class="btn-sm" style="padding:9px 12px;">Reset</a>
                        </div>
                    </form>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr><th>Ref ID</th><th>Date</th><th>Customer</th><th>Train &amp; Route</th><th>Pax</th><th>Amount</th><th>Status</th></tr>
                            </thead>
                            <tbody>
                                <?php if (count($report_rows) > 0): ?>
                                    <?php foreach (array_slice($report_rows, 0, 40) as $rr):
                                        $rs = strtolower($rr['bookings_status']);
                                        $rc = $rs === 'confirmed' ? 'b-green' : ($rs === 'refunded' ? 'b-blue' : ($rs === 'cancelled' ? 'b-red' : 'b-amber'));
                                    ?>
                                        <tr>
                                            <td><strong>#KTM-<?php echo str_pad($rr['bookings_id'], 5, '0', STR_PAD_LEFT); ?></strong></td>
                                            <td><?php echo !empty($rr['record_date']) ? date('d M Y, h:i A', strtotime($rr['record_date'])) : '-'; ?></td>
                                            <td><?php echo htmlspecialchars($rr['users_full_name'] ?? 'Passenger', ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars(($rr['trains_name'] ?? '-') . ' (' . ($rr['origin_code'] ?? '-') . ' ➔ ' . ($rr['dest_code'] ?? '-') . ')', ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo intval($rr['bookings_quantity']); ?></td>
                                            <td><strong>RM <?php echo number_format(floatval($rr['bookings_total_price']), 2); ?></strong></td>
                                            <td><span class="badge <?php echo $rc; ?>"><?php echo htmlspecialchars(str_replace('_', ' ', $rs), ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="7" style="text-align:center; color:#64748b; padding:24px;">No records match the current filter.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- 2. OPERATIONS -->
            <section id="pane-operations" class="pane <?php echo $active_tab === 'operations' ? 'active' : ''; ?>">
                <div class="subtab-bar">
                    <button type="button" class="subtab-btn <?php echo ($active_sub === '' || $active_sub === 'schedules') ? 'active' : ''; ?>" onclick="switchSubTab('ops', 'schedules', this)">Train Schedules</button>
                    <button type="button" class="subtab-btn <?php echo $active_sub === 'infrastructure' ? 'active' : ''; ?>" onclick="switchSubTab('ops', 'infrastructure', this)">Stations &amp; Fleet</button>
                </div>

                <div id="ops-schedules" class="subpane <?php echo ($active_sub === '' || $active_sub === 'schedules') ? 'active' : ''; ?>">
                    <div class="split-grid">
                        <div class="panel">
                            <div class="panel-head"><div><h2>Publish Schedule</h2></div></div>
                            <form method="POST" action="" id="publishScheduleForm">
                                <div class="form-group">
                                    <label>Train Unit</label>
                                    <select name="schedules_train_id" id="scTrainSelect" required>
                                        <option value="">Select active train...</option>
                                        <?php foreach ($all_trains_arr as $tr): if ($tr['trains_status'] === 'active'): ?>
                                            <option value="<?php echo $tr['trains_id']; ?>" data-class="<?php echo htmlspecialchars($tr['normalized_type'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($tr['trains_name'] . ' [' . $tr['normalized_type'] . ']', ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endif; endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Origin Station</label>
                                    <select name="schedules_departure_station" id="scOriginSelect" required>
                                        <option value="">Select departure...</option>
                                        <?php foreach ($stations_arr as $st): if ($st['stations_status'] === 'active'): ?>
                                            <option value="<?php echo $st['stations_id']; ?>" data-code="<?php echo htmlspecialchars(strtoupper($st['stations_code']), ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($st['stations_name'] . ' (' . $st['stations_code'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endif; endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Destination Station</label>
                                    <select name="schedules_arrival_station" id="scDestSelect" required>
                                        <option value="">Select arrival...</option>
                                        <?php foreach ($stations_arr as $st): if ($st['stations_status'] === 'active'): ?>
                                            <option value="<?php echo $st['stations_id']; ?>" data-code="<?php echo htmlspecialchars(strtoupper($st['stations_code']), ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($st['stations_name'] . ' (' . $st['stations_code'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endif; endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Departure Time</label>
                                    <input type="datetime-local" name="schedules_departure_time" id="scDepTime" required>
                                </div>
                                <div class="form-group">
                                    <label>Arrival Time <small style="color:#64748b; font-weight:500;">(Auto-calculated)</small></label>
                                    <input type="datetime-local" name="schedules_arrival_time" id="scArrTime" required>
                                </div>
                                <div class="form-group">
                                    <label>Fare (RM) <small style="color:#64748b; font-weight:500;">(Auto-suggested)</small></label>
                                    <input type="number" step="0.01" min="1" name="schedules_ticket_price" id="scFareInput" required>
                                </div>
                                <div id="scAutoHint" style="display:none; font-size:0.75rem; color:#15803d; background:#f0fdf4; border:1px solid #bbf7d0; padding:8px 10px; border-radius:7px; margin-bottom:12px;"></div>
                                <button type="submit" name="add_schedule" class="btn-primary" style="width:100%;">Publish Schedule</button>
                            </form>
                        </div>

                        <div class="panel">
                            <div class="panel-head">
                                <div><h2>Master Timetable</h2></div>
                                <select style="width:auto;" onchange="filterTableByTrain('schedulesTable', this.value)">
                                    <option value="ALL">All Train Classes</option>
                                    <option value="ETS Platinum">ETS Platinum</option>
                                    <option value="ETS Gold">ETS Gold</option>
                                    <option value="KTM Intercity">KTM Intercity</option>
                                    <option value="KTM Komuter">KTM Komuter</option>
                                </select>
                            </div>
                            <div class="table-wrap">
                                <table id="schedulesTable">
                                    <thead><tr><th>ID</th><th>Train</th><th>Route</th><th>Departure</th><th>Fare</th><th>Status</th><th>Action</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($schedules_arr as $sc): $av = $sc['schedules_status'] === 'available'; ?>
                                            <tr data-train-cat="<?php echo htmlspecialchars($sc['normalized_type'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <td>#<?php echo $sc['schedules_id']; ?></td>
                                                <td><strong><?php echo htmlspecialchars($sc['trains_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                                <td><?php echo htmlspecialchars($sc['origin_code'] . ' ➔ ' . $sc['dest_code'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><?php echo date('d M Y, h:i A', strtotime($sc['schedules_departure_time'])); ?></td>
                                                <td>RM <?php echo number_format($sc['schedules_ticket_price'], 2); ?></td>
                                                <td><span class="badge <?php echo $av ? 'b-green' : 'b-red'; ?>"><?php echo $sc['schedules_status']; ?></span></td>
                                                <td style="white-space:nowrap;">
                                                    <button type="button" class="btn-sm"
                                                        onclick="openEditScheduleModal(
                                                            <?php echo $sc['schedules_id']; ?>,
                                                            '<?php echo date('Y-m-d\TH:i', strtotime($sc['schedules_departure_time'])); ?>',
                                                            '<?php echo date('Y-m-d\TH:i', strtotime($sc['schedules_arrival_time'])); ?>',
                                                            '<?php echo number_format($sc['schedules_ticket_price'], 2, '.', ''); ?>',
                                                            '<?php echo htmlspecialchars(strtoupper($sc['origin_code']), ENT_QUOTES, 'UTF-8'); ?>',
                                                            '<?php echo htmlspecialchars(strtoupper($sc['dest_code']), ENT_QUOTES, 'UTF-8'); ?>',
                                                            '<?php echo htmlspecialchars($sc['normalized_type'], ENT_QUOTES, 'UTF-8'); ?>'
                                                        )">Edit</button>
                                                    <a href="admin.php?toggle_schedule=<?php echo $sc['schedules_id']; ?>" class="btn-sm warn"><?php echo $av ? 'Cancel' : 'Open'; ?></a>
                                                    <a href="admin.php?delete_schedule=<?php echo $sc['schedules_id']; ?>" class="btn-sm danger" onclick="return confirm('Delete schedule?');">Del</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="ops-infrastructure" class="subpane <?php echo $active_sub === 'infrastructure' ? 'active' : ''; ?>">
                    <div class="split-grid">
                        <div>
                            <div class="panel">
                                <div class="panel-head"><div><h2>Add Station</h2></div></div>
                                <form method="POST" action="">
                                    <div class="form-group"><label>Name</label><input type="text" name="stations_name" required></div>
                                    <div class="form-group"><label>Code</label><input type="text" name="stations_code" maxlength="5" required></div>
                                    <div class="form-group"><label>City</label><input type="text" name="stations_location"></div>
                                    <div class="form-group"><label>State</label><input type="text" name="stations_state"></div>
                                    <button type="submit" name="add_station" class="btn-primary" style="width:100%;">Add Station</button>
                                </form>
                            </div>
                            <div class="panel">
                                <div class="panel-head"><div><h2>Add Train Unit</h2></div></div>
                                <form method="POST" action="">
                                    <div class="form-group"><label>Designation</label><input type="text" name="trains_name" required></div>
                                    <div class="form-group">
                                        <label>Class</label>
                                        <select name="trains_type">
                                            <option value="ETS Platinum">ETS Platinum</option>
                                            <option value="ETS Gold">ETS Gold</option>
                                            <option value="KTM Intercity">KTM Intercity</option>
                                            <option value="KTM Komuter">KTM Komuter</option>
                                        </select>
                                    </div>
                                    <div class="form-group"><label>Capacity</label><input type="number" name="trains_capacity" value="96" required></div>
                                    <button type="submit" name="add_train" class="btn-primary" style="width:100%;">Add Train</button>
                                </form>
                            </div>
                        </div>

                        <div>
                            <div class="panel">
                                <div class="panel-head"><div><h2>Rolling Stock Fleet (<?php echo count($all_trains_arr); ?>)</h2></div></div>
                                <div class="table-wrap">
                                    <table>
                                        <thead><tr><th>Train</th><th>Class</th><th>Seats</th><th>Status</th><th>Action</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($all_trains_arr as $tr): $ta = $tr['trains_status'] === 'active'; ?>
                                                <tr>
                                                    <td><strong><?php echo htmlspecialchars($tr['trains_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                                    <td><?php echo htmlspecialchars($tr['normalized_type'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                    <td><?php echo intval($tr['trains_capacity']); ?></td>
                                                    <td><span class="badge <?php echo $ta ? 'b-green' : 'b-red'; ?>"><?php echo $tr['trains_status']; ?></span></td>
                                                    <td style="white-space:nowrap;">
                                                        <a href="admin.php?toggle_train=<?php echo $tr['trains_id']; ?>" class="btn-sm warn"><?php echo $ta ? 'Off' : 'On'; ?></a>
                                                        <a href="admin.php?delete_train=<?php echo $tr['trains_id']; ?>" class="btn-sm danger" onclick="return confirm('Delete train?');">Del</a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="panel">
                                <div class="panel-head"><div><h2>Stations Directory (<?php echo count($stations_arr); ?>)</h2></div></div>
                                <div class="table-wrap">
                                    <table>
                                        <thead><tr><th>Code</th><th>Name</th><th>State</th><th>Status</th><th>Action</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($stations_arr as $st): $sa = $st['stations_status'] === 'active'; ?>
                                                <tr>
                                                    <td><strong><?php echo htmlspecialchars($st['stations_code'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                                    <td><?php echo htmlspecialchars($st['stations_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                    <td><?php echo htmlspecialchars($st['stations_state'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                    <td><span class="badge <?php echo $sa ? 'b-green' : 'b-red'; ?>"><?php echo $st['stations_status']; ?></span></td>
                                                    <td style="white-space:nowrap;">
                                                        <a href="admin.php?toggle_station=<?php echo $st['stations_id']; ?>" class="btn-sm warn"><?php echo $sa ? 'Off' : 'On'; ?></a>
                                                        <a href="admin.php?delete_station=<?php echo $st['stations_id']; ?>" class="btn-sm danger" onclick="return confirm('Delete station?');">Del</a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 3. BOOKINGS & SEATS -->
            <section id="pane-bookings" class="pane <?php echo $active_tab === 'bookings' ? 'active' : ''; ?>">
                <div class="subtab-bar">
                    <button type="button" class="subtab-btn <?php echo ($active_sub === '' || $active_sub === 'manifest') ? 'active' : ''; ?>" onclick="switchSubTab('bk', 'manifest', this)">Passenger Bookings &amp; Refunds</button>
                    <button type="button" class="subtab-btn <?php echo $active_sub === 'seats' ? 'active' : ''; ?>" onclick="switchSubTab('bk', 'seats', this)">Seat Occupancy Map</button>
                </div>

                <div id="bk-manifest" class="subpane <?php echo ($active_sub === '' || $active_sub === 'manifest') ? 'active' : ''; ?>">
                    <div class="panel">
                        <div class="panel-head">
                            <div><h2>Passenger Bookings &amp; Refund Requests</h2></div>
                            <select style="width:auto;" onchange="filterTableByTrain('fullBookingsTable', this.value)">
                                <option value="ALL">All Train Classes</option>
                                <option value="ETS Platinum">ETS Platinum</option>
                                <option value="ETS Gold">ETS Gold</option>
                                <option value="KTM Intercity">KTM Intercity</option>
                                <option value="KTM Komuter">KTM Komuter</option>
                            </select>
                        </div>
                        <div class="table-wrap">
                            <table id="fullBookingsTable">
                                <thead><tr><th>Ref</th><th>Customer</th><th>Train</th><th>Route</th><th>Seats</th><th>Total</th><th>Status</th><th>Action</th></tr></thead>
                                <tbody>
                                    <?php foreach ($bookings_list as $bk):
                                        $bs = strtolower($bk['bookings_status']);
                                        $bc = $bs === 'confirmed' ? 'b-green' : ($bs === 'refunded' ? 'b-blue' : ($bs === 'cancelled' ? 'b-red' : 'b-amber'));
                                        $snames = array_column($bk['passengers'], 'bp_seat_number');
                                    ?>
                                        <tr data-train-cat="<?php echo htmlspecialchars($bk['normalized_type'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <td><strong>#KTM-<?php echo str_pad($bk['bookings_id'], 5, '0', STR_PAD_LEFT); ?></strong></td>
                                            <td><?php echo htmlspecialchars($bk['users_full_name'] ?? 'Passenger', ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars($bk['trains_name'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars(($bk['origin_code'] ?? '-') . ' ➔ ' . ($bk['dest_code'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo count($snames) ? htmlspecialchars(implode(', ', $snames), ENT_QUOTES, 'UTF-8') : intval($bk['bookings_quantity']) . ' pax'; ?></td>
                                            <td>RM <?php echo number_format(floatval($bk['bookings_total_price']), 2); ?></td>
                                            <td><span class="badge <?php echo $bc; ?>"><?php echo str_replace('_', ' ', $bs); ?></span></td>
                                            <td>
                                                <?php if ($bs === 'refund_requested'): ?>
                                                    <a href="admin.php?approve_refund=<?php echo $bk['bookings_id']; ?>" class="btn-sm success" onclick="return confirm('Approve refund?');">Approve Refund</a>
                                                <?php else: ?>
                                                    <span style="color:#94a3b8; font-size:0.75rem;">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div id="bk-seats" class="subpane <?php echo $active_sub === 'seats' ? 'active' : ''; ?>">
                    <div class="panel">
                        <div class="panel-head">
                            <div><h2>Live Seat Occupancy Map</h2></div>
                            <form method="GET" action="admin.php">
                                <input type="hidden" name="tab" value="bookings">
                                <input type="hidden" name="sub" value="seats">
                                <select name="seat_schedule_id" onchange="this.form.submit()" style="min-width:280px;">
                                    <?php foreach ($schedules_arr as $sc_opt): ?>
                                        <option value="<?php echo $sc_opt['schedules_id']; ?>" <?php echo $seat_map_schedule_id === intval($sc_opt['schedules_id']) ? 'selected' : ''; ?>>
                                            #<?php echo $sc_opt['schedules_id']; ?> — <?php echo htmlspecialchars($sc_opt['trains_name'] . ' (' . $sc_opt['origin_code'] . '➔' . $sc_opt['dest_code'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                        <div class="coaches-3col">
                            <?php foreach (['A', 'B', 'C'] as $coach): ?>
                                <div class="coach-box">
                                    <div style="text-align:center; font-weight:800; font-size:0.85rem; margin-bottom:10px;">COACH <?php echo $coach; ?></div>
                                    <?php for ($r = 1; $r <= 8; $r++): $rp = str_pad($r, 2, '0', STR_PAD_LEFT); ?>
                                        <div class="seat-row">
                                            <?php foreach (['A', 'B', 'C', 'D'] as $ci => $col): $scode = "$coach-$rp$col"; $occ = isset($seat_occupants[$scode]); ?>
                                                <?php if ($ci === 2): ?><div style="text-align:center; font-size:0.65rem; color:#94a3b8;"><?php echo $r; ?></div><?php endif; ?>
                                                <div class="seat-cell <?php echo $occ ? 'booked' : ''; ?>" title="<?php echo $occ ? htmlspecialchars($seat_occupants[$scode]['bp_passenger_name'], ENT_QUOTES, 'UTF-8') : 'Available'; ?>"><?php echo $rp . $col; ?></div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 4. LOST & FOUND -->
            <section id="pane-lostfound" class="pane <?php echo $active_tab === 'lostfound' ? 'active' : ''; ?>">
                <div class="split-grid">
                    <div class="panel">
                        <div class="panel-head"><div><h2>Log Recovered Item</h2></div></div>
                        <form method="POST" action="">
                            <div class="form-group"><label>Item Name *</label><input type="text" name="lf_item_name" required></div>
                            <div class="form-group">
                                <label>Category *</label>
                                <select name="lf_category">
                                    <option value="Electronics">Electronics</option>
                                    <option value="Bag / Luggage">Bag / Luggage</option>
                                    <option value="Wallet / ID / Documents">Wallet / ID / Documents</option>
                                    <option value="Clothing / Accessories">Clothing / Accessories</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                            <div class="form-group"><label>Train &amp; Route</label><input type="text" name="lf_train_info"></div>
                            <div class="form-group"><label>Coach / Seat</label><input type="text" name="lf_seat_coach"></div>
                            <div class="form-group"><label>Date Found</label><input type="date" name="lf_incident_date" value="<?php echo date('Y-m-d'); ?>"></div>
                            <div class="form-group"><label>Public Description *</label><textarea name="lf_description" rows="3" required></textarea></div>
                            <button type="submit" name="add_found_item" class="btn-primary" style="width:100%;">Publish Item</button>
                        </form>
                    </div>

                    <div class="panel">
                        <div class="panel-head"><div><h2>Verification Queue (<?php echo count($lf_all_items); ?>)</h2></div></div>
                        <div class="table-wrap">
                            <table>
                                <thead><tr><th>ID / Type</th><th>Item</th><th>Claim / Contact</th><th>Status</th><th>Action</th></tr></thead>
                                <tbody>
                                    <?php foreach ($lf_all_items as $lf): $st = $lf['lf_status']; $sc = $st === 'returned' ? 'b-green' : ($st === 'claim_pending' ? 'b-red' : 'b-amber'); ?>
                                        <tr>
                                            <td><strong>#LF-<?php echo str_pad($lf['lf_id'], 4, '0', STR_PAD_LEFT); ?></strong><br><small><?php echo strtoupper($lf['lf_type']); ?></small></td>
                                            <td><strong><?php echo htmlspecialchars($lf['lf_item_name'], ENT_QUOTES, 'UTF-8'); ?></strong><br><small><?php echo htmlspecialchars($lf['lf_train_info'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></small></td>
                                            <td><small><?php echo htmlspecialchars($lf['lf_claim_note'] ?: ($lf['users_full_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></small></td>
                                            <td><span class="badge <?php echo $sc; ?>"><?php echo str_replace('_', ' ', $st); ?></span></td>
                                            <td style="white-space:nowrap;">
                                                <?php if ($st === 'claim_pending'): ?>
                                                    <a href="admin.php?lf_action=approve_claim&lf_id=<?php echo $lf['lf_id']; ?>" class="btn-sm success">Approve</a>
                                                    <a href="admin.php?lf_action=reject_claim&lf_id=<?php echo $lf['lf_id']; ?>" class="btn-sm warn">Reject</a>
                                                <?php endif; ?>
                                                <a href="admin.php?lf_action=delete&lf_id=<?php echo $lf['lf_id']; ?>" class="btn-sm danger" onclick="return confirm('Delete record?');">Del</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 5. USERS & AUDIT LOGS -->
            <section id="pane-users" class="pane <?php echo $active_tab === 'users' ? 'active' : ''; ?>">
                <div class="subtab-bar">
                    <button type="button" class="subtab-btn <?php echo ($active_sub === '' || $active_sub === 'logs') ? 'active' : ''; ?>" onclick="switchSubTab('usr', 'logs', this)">🔒 Activity Logs (Audit Trail)</button>
                    <button type="button" class="subtab-btn <?php echo $active_sub === 'accounts' ? 'active' : ''; ?>" onclick="switchSubTab('usr', 'accounts', this)">Admin &amp; User Accounts</button>
                </div>

                <div id="usr-logs" class="subpane <?php echo ($active_sub === '' || $active_sub === 'logs') ? 'active' : ''; ?>">
                    <div class="panel">
                        <div class="panel-head">
                            <div>
                                <h2>System Activity &amp; Audit Logs (Read-Only)</h2>
                                <p>Customer privacy is strictly protected: IPs are masked and sensitive data (passwords/IC) is never logged.</p>
                            </div>
                        </div>

                        <form method="GET" action="admin.php" class="filter-bar">
                            <input type="hidden" name="tab" value="users">
                            <input type="hidden" name="sub" value="logs">
                            <div><label>Search</label><input type="text" name="log_search" value="<?php echo htmlspecialchars($log_search, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Username or description..."></div>
                            <div>
                                <label>User Role</label>
                                <select name="log_role">
                                    <option value="">All Roles</option>
                                    <option value="user" <?php echo $log_role === 'user' ? 'selected' : ''; ?>>Passenger (User)</option>
                                    <option value="admin" <?php echo $log_role === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                                    <option value="system" <?php echo $log_role === 'system' ? 'selected' : ''; ?>>System</option>
                                </select>
                            </div>
                            <div>
                                <label>Action Type</label>
                                <select name="log_action">
                                    <option value="">All Actions</option>
                                    <?php foreach ($allowed_log_actions as $act): ?>
                                        <option value="<?php echo $act; ?>" <?php echo $log_action === $act ? 'selected' : ''; ?>><?php echo $act; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div><label>From</label><input type="date" name="log_from" value="<?php echo htmlspecialchars($log_from, ENT_QUOTES, 'UTF-8'); ?>"></div>
                            <div><label>To</label><input type="date" name="log_to" value="<?php echo htmlspecialchars($log_to, ENT_QUOTES, 'UTF-8'); ?>"></div>
                            <div style="flex:0; display:flex; gap:6px;">
                                <button type="submit" class="btn-primary">Filter</button>
                                <a href="admin.php?tab=users&sub=logs" class="btn-sm" style="padding:9px 12px;">Reset</a>
                            </div>
                        </form>

                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr><th>Timestamp</th><th>User</th><th>Role</th><th>Action</th><th>Description</th><th>Masked IP</th></tr>
                                </thead>
                                <tbody>
                                    <?php if ($activity_logs_res && $activity_logs_res->num_rows > 0): ?>
                                        <?php while ($lg = $activity_logs_res->fetch_assoc()): ?>
                                            <tr>
                                                <td style="white-space:nowrap; font-size:0.8rem; color:#475569;"><?php echo date('d M Y, h:i A', strtotime($lg['created_at'])); ?></td>
                                                <td><strong><?php echo htmlspecialchars($lg['users_username'] ?? 'System', ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                                <td><span class="badge <?php echo $lg['user_role'] === 'admin' ? 'b-amber' : 'b-blue'; ?>"><?php echo htmlspecialchars($lg['user_role'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                                <td><span class="badge b-green"><?php echo htmlspecialchars($lg['action_type'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                                <td><?php echo htmlspecialchars($lg['description'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td style="font-family:monospace; color:#64748b;"><?php echo htmlspecialchars($lg['ip_address'] ?? 'masked', ENT_QUOTES, 'UTF-8'); ?></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr><td colspan="6" style="text-align:center; color:#64748b; padding:24px;">No activity logs match your filter.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div id="usr-accounts" class="subpane <?php echo $active_sub === 'accounts' ? 'active' : ''; ?>">
                    <div class="panel">
                        <div class="panel-head"><div><h2>System Administrators (<?php echo count($admin_accounts); ?>)</h2></div></div>
                        <div class="table-wrap">
                            <table>
                                <thead><tr><th>ID</th><th>Name</th><th>Username</th><th>Email</th><th>Control</th></tr></thead>
                                <tbody>
                                    <?php foreach ($admin_accounts as $adm): ?>
                                        <tr>
                                            <td>#<?php echo $adm['users_id']; ?></td>
                                            <td><strong><?php echo htmlspecialchars($adm['users_full_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                            <td><?php echo htmlspecialchars($adm['users_username'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars($adm['users_email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>
                                                <?php if (intval($adm['users_id']) !== intval($_SESSION['users_id'])): ?>
                                                    <a href="admin.php?toggle_role=<?php echo $adm['users_id']; ?>" class="btn-sm warn">Revoke Admin</a>
                                                <?php else: ?>
                                                    <span style="color:#15803d; font-size:0.78rem; font-weight:700;">● Active Session</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="panel">
                        <div class="panel-head"><div><h2>Registered Passengers (<?php echo count($passenger_accounts); ?>)</h2></div></div>
                        <div class="table-wrap">
                            <table>
                                <thead><tr><th>ID</th><th>Name</th><th>Username</th><th>Email</th><th>Control</th></tr></thead>
                                <tbody>
                                    <?php foreach ($passenger_accounts as $usr): ?>
                                        <tr>
                                            <td>#<?php echo $usr['users_id']; ?></td>
                                            <td><strong><?php echo htmlspecialchars($usr['users_full_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                            <td><?php echo htmlspecialchars($usr['users_username'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars($usr['users_email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><a href="admin.php?toggle_role=<?php echo $usr['users_id']; ?>" class="btn-sm">Promote to Admin</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <!-- Edit Schedule Modal -->
    <div id="editScheduleModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.6); z-index:999; align-items:center; justify-content:center;">
        <div style="background:#fff; width:100%; max-width:420px; border-radius:14px; padding:24px; box-shadow:0 20px 40px rgba(0,0,0,0.2);">
            <h3 style="margin-bottom:14px; font-size:1.05rem;">Edit Schedule <span id="editScLabel" style="color:#64748b;"></span></h3>
            <form method="POST" action="">
                <input type="hidden" name="edit_schedules_id" id="edit_schedules_id">
                <div class="form-group">
                    <label>Departure Time</label>
                    <input type="datetime-local" name="edit_departure_time" id="edit_departure_time" required>
                </div>
                <div class="form-group">
                    <label>Arrival Time <small style="color:#64748b; font-weight:500;">(Auto-calculated on change)</small></label>
                    <input type="datetime-local" name="edit_arrival_time" id="edit_arrival_time" required>
                </div>
                <div class="form-group">
                    <label>Fare (RM)</label>
                    <input type="number" step="0.01" min="1" name="edit_ticket_price" id="edit_ticket_price" required>
                </div>
                <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:16px;">
                    <button type="button" class="btn-sm" onclick="closeEditScheduleModal()">Cancel</button>
                    <button type="submit" name="update_schedule" class="btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Logout Confirmation Modal -->
    <div id="logoutModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.6); z-index:1000; align-items:center; justify-content:center;">
        <div style="background:#fff; width:100%; max-width:360px; border-radius:14px; padding:24px; box-shadow:0 20px 40px rgba(0,0,0,0.2); text-align:center;">
            <div style="font-size:2rem; margin-bottom:10px;">⏻</div>
            <h3 style="margin-bottom:6px; font-size:1.1rem; color:#0b132b;">Confirm Sign Out</h3>
            <p style="font-size:0.84rem; color:#64748b; margin-bottom:20px;">Are you sure you want to log out from the KTM GO Admin Portal?</p>
            <div style="display:flex; gap:10px; justify-content:center;">
                <button type="button" class="btn-sm" style="padding:9px 18px;" onclick="closeLogoutModal()">Cancel</button>
                <a href="../pages/logout.php" class="btn-primary" style="background:#dc2626; text-decoration:none; padding:9px 18px;">Yes, Sign Out</a>
            </div>
        </div>
    </div>

</body>
</html>
<?php if (isset($log_stmt)) $log_stmt->close(); ?>
