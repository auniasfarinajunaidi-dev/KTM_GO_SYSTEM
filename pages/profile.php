<?php
session_start();
require_once '../config/databases.php';
require_once '../includes/logger.php';

if (!isset($_SESSION['users_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = intval($_SESSION['users_id']);
$success = "";
$error   = "";

// 1. UPDATE PROFILE DETAILS
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) {
    $full_name     = trim($_POST['users_full_name']);
    $phone_number  = trim($_POST['users_phone_number']);
    $ic_number     = trim($_POST['users_ic_number']);
    $gender        = trim($_POST['users_gender']);
    $date_of_birth = !empty($_POST['users_date_of_birth']) ? $_POST['users_date_of_birth'] : null;
    $address       = trim($_POST['users_address']);

    if (empty($full_name)) {
        $error = "Full name cannot be empty.";
    } else {
        $stmt = $conn->prepare("UPDATE users SET 
                                    users_full_name = ?, 
                                    users_phone_number = ?, 
                                    users_ic_number = ?, 
                                    users_gender = ?, 
                                    users_date_of_birth = ?, 
                                    users_address = ? 
                                WHERE users_id = ?");
        $stmt->bind_param("ssssssi", $full_name, $phone_number, $ic_number, $gender, $date_of_birth, $address, $user_id);
        if ($stmt->execute()) {
            $_SESSION['users_full_name'] = $full_name;
            logActivity($conn, $user_id, $_SESSION['users_role'] ?? 'user', 'PROFILE_UPDATE', 'Updated personal profile details.');
            $success = "Profile details updated successfully.";
        } else {
            $error = "Failed to update profile.";
        }
        $stmt->close();
    }
}

// 2. CHANGE PASSWORD
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['change_password'])) {
    $current_pw = $_POST['current_password'];
    $new_pw     = $_POST['new_password'];
    $confirm_pw = $_POST['confirm_password'];

    $stmt_pw = $conn->prepare("SELECT users_password FROM users WHERE users_id = ?");
    $stmt_pw->bind_param("i", $user_id);
    $stmt_pw->execute();
    $hash = $stmt_pw->get_result()->fetch_assoc()['users_password'];
    $stmt_pw->close();

    if (!password_verify($current_pw, $hash)) {
        $error = "Current password is incorrect.";
    } elseif (strlen($new_pw) < 6) {
        $error = "New password must be at least 6 characters long.";
    } elseif ($new_pw !== $confirm_pw) {
        $error = "New password and confirmation do not match.";
    } else {
        $new_hash = password_hash($new_pw, PASSWORD_DEFAULT);
        $upd_pw = $conn->prepare("UPDATE users SET users_password = ? WHERE users_id = ?");
        $upd_pw->bind_param("si", $new_hash, $user_id);
        if ($upd_pw->execute()) {
            logActivity($conn, $user_id, $_SESSION['users_role'] ?? 'user', 'PASSWORD_CHANGE', 'Changed account password.');
            $success = "Password changed successfully.";
        } else {
            $error = "Failed to update password.";
        }
        $upd_pw->close();
    }
}

// Fetch latest user record matching exact database columns
$stmt_u = $conn->prepare("SELECT 
                            users_full_name, 
                            users_username, 
                            users_email, 
                            users_phone_number, 
                            users_ic_number, 
                            users_gender, 
                            users_date_of_birth, 
                            users_address, 
                            users_role, 
                            users_created_at 
                          FROM users WHERE users_id = ?");
$stmt_u->bind_param("i", $user_id);
$stmt_u->execute();
$user = $stmt_u->get_result()->fetch_assoc();
$stmt_u->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | KTM GO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        .page-banner {
            background: linear-gradient(135deg, #131b4d 0%, #25368a 100%);
            color: #ffffff;
            padding: 45px 0;
        }
        .profile-section {
            padding: 40px 0 80px;
        }
        .profile-grid {
            display: grid;
            grid-template-columns: 1.35fr 1fr;
            gap: 28px;
            align-items: start;
        }
        .panel {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 28px;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.04);
            margin-bottom: 24px;
        }
        .panel h3 {
            color: #1e296b;
            margin-bottom: 18px;
        }
        .form-row-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }
        .panel .form-group {
            margin-bottom: 16px;
        }
        .panel label {
            display: block;
            font-size: 0.85rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 6px;
        }
        .panel input, .panel select, .panel textarea {
            width: 100%;
            padding: 11px 13px;
            border: 1.5px solid #cbd5e1;
            border-radius: 8px;
            font-size: 0.95rem;
            font-family: inherit;
        }
        .panel input[readonly] {
            background: #f8fafc;
            color: #64748b;
        }
        .btn-save {
            background: #1e296b;
            color: #ffffff;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            font-weight: 700;
            cursor: pointer;
            width: 100%;
            font-size: 0.95rem;
            transition: background 0.2s;
        }
        .btn-save:hover {
            background: #2c3e99;
        }
        .btn-activity-link {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            background: #f8fafc;
            color: #1e296b;
            border: 1.5px solid #cbd5e1;
            padding: 12px 18px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.92rem;
            text-decoration: none;
            transition: all 0.2s;
        }
        .btn-activity-link:hover {
            background: #eef2ff;
            border-color: #1e296b;
        }
        @media (max-width: 850px) {
            .profile-grid, .form-row-2 {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

    <?php include '../includes/navbar.php'; ?>

    <div class="page-banner">
        <div class="container">
            <h1>Account Profile</h1>
            <p style="color:#cbd5e1;">Manage your passenger information and security settings.</p>
        </div>
    </div>

    <section class="profile-section">
        <div class="container">
            <?php if ($success): ?>
                <div style="background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0; padding:14px 18px; border-radius:10px; margin-bottom:24px; font-weight:600;">
                    ✅ <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div style="background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; padding:14px 18px; border-radius:10px; margin-bottom:24px; font-weight:600;">
                    ⚠️ <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <div class="profile-grid">
                <!-- PERSONAL INFO -->
                <div class="panel">
                    <h3>Personal Details</h3>
                    <form method="POST" action="">
                        <div class="form-row-2">
                            <div class="form-group">
                                <label>Username (Cannot be changed)</label>
                                <input type="text" value="<?php echo htmlspecialchars($user['users_username']); ?>" readonly>
                            </div>
                            <div class="form-group">
                                <label>Email Address (Cannot be changed)</label>
                                <input type="email" value="<?php echo htmlspecialchars($user['users_email']); ?>" readonly>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Full Name (As per IC / Passport)</label>
                            <input type="text" name="users_full_name" value="<?php echo htmlspecialchars($user['users_full_name']); ?>" required>
                        </div>

                        <div class="form-row-2">
                            <div class="form-group">
                                <label>IC / Passport Number</label>
                                <input type="text" name="users_ic_number" value="<?php echo htmlspecialchars($user['users_ic_number'] ?? ''); ?>" placeholder="e.g. 010203-10-1234">
                            </div>
                            <div class="form-group">
                                <label>Phone Number</label>
                                <input type="text" name="users_phone_number" value="<?php echo htmlspecialchars($user['users_phone_number'] ?? ''); ?>" placeholder="e.g. 012-3456789">
                            </div>
                        </div>

                        <div class="form-row-2">
                            <div class="form-group">
                                <label>Gender</label>
                                <select name="users_gender">
                                    <option value="">Select gender...</option>
                                    <option value="Male" <?php echo (($user['users_gender'] ?? '') === 'Male') ? 'selected' : ''; ?>>Male</option>
                                    <option value="Female" <?php echo (($user['users_gender'] ?? '') === 'Female') ? 'selected' : ''; ?>>Female</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Date of Birth</label>
                                <input type="date" name="users_date_of_birth" value="<?php echo htmlspecialchars($user['users_date_of_birth'] ?? ''); ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Residential Address</label>
                            <textarea name="users_address" rows="3" placeholder="Enter your full mailing address..."><?php echo htmlspecialchars($user['users_address'] ?? ''); ?></textarea>
                        </div>

                        <button type="submit" name="update_profile" class="btn-save">Save Profile Changes</button>
                    </form>
                </div>

                <!-- RIGHT COLUMN: PASSWORD + ACTIVITY HISTORY -->
                <div>
                    <div class="panel">
                        <h3>Change Password</h3>
                        <form method="POST" action="">
                            <div class="form-group">
                                <label>Current Password</label>
                                <input type="password" name="current_password" required>
                            </div>
                            <div class="form-group">
                                <label>New Password (Min. 6 characters)</label>
                                <input type="password" name="new_password" required>
                            </div>
                            <div class="form-group">
                                <label>Confirm New Password</label>
                                <input type="password" name="confirm_password" required>
                            </div>
                            <button type="submit" name="change_password" class="btn-save">Update Password</button>
                        </form>

                        <div style="margin-top:20px; padding-top:16px; border-top:1px solid #f1f5f9; font-size:0.85rem; color:#64748b;">
                            Member since: <strong><?php echo date('d M Y', strtotime($user['users_created_at'])); ?></strong>
                        </div>
                    </div>

                    <div class="panel">
                        <h3 style="margin-bottom:8px;">Activity History</h3>
                        <p style="font-size:0.88rem; color:#64748b; margin-bottom:16px; line-height:1.5;">
                            Review your past logins, ticket bookings, and security changes. Filtered by date and activity type with masked IP protection.
                        </p>
                        <a href="activity_log.php" class="btn-activity-link">
                            <span>🕒</span> View My Activity History →
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <script src="../assets/js/script.js"></script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>