<?php
session_start();
require_once '../config/databases.php';

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $full_name = trim($_POST['users_full_name']);
    $username  = trim($_POST['users_username']);
    $email     = trim($_POST['users_email']);
    $phone     = trim($_POST['users_phone_number']);
    $ic_number = trim($_POST['users_ic_number']);
    $password  = $_POST['users_password'];
    $confirm   = $_POST['confirm_password'];

    if ($password !== $confirm) {
        $error = "Passwords do not match. Please try again.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } else {
        // Check if username or email already exists
        $check_stmt = $conn->prepare("SELECT users_id FROM users WHERE users_username = ? OR users_email = ?");
        $check_stmt->bind_param("ss", $username, $email);
        $check_stmt->execute();
        $check_stmt->store_result();

        if ($check_stmt->num_rows > 0) {
            $error = "Username or email is already registered.";
        } else {
            // Hash password securely
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            $insert_stmt = $conn->prepare("INSERT INTO users (users_full_name, users_username, users_email, users_password, users_phone_number, users_ic_number) VALUES (?, ?, ?, ?, ?, ?)");
            $insert_stmt->bind_param("ssssss", $full_name, $username, $email, $hashed_password, $phone, $ic_number);

            if ($insert_stmt->execute()) {
                $success = "Registration successful! You can now log in to your account.";
            } else {
                $error = "Registration failed. Please try again later.";
            }
            $insert_stmt->close();
        }
        $check_stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Account | KTM GO</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        .auth-wrapper {
            min-height: calc(100vh - 75px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
        }
        .auth-card {
            background: #ffffff;
            width: 100%;
            max-width: 480px;
            padding: 36px;
            border-radius: 16px;
            box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.08);
            border: 1px solid #e2e8f0;
        }
        .auth-card h2 {
            color: #1e296b;
            margin-bottom: 6px;
            font-size: 1.6rem;
        }
        .auth-card p.subtitle {
            color: #64748b;
            font-size: 0.92rem;
            margin-bottom: 24px;
        }
        .auth-form .form-group {
            margin-bottom: 16px;
        }
        .auth-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }
        .btn-full {
            width: 100%;
            background: #1e296b;
            color: #ffffff;
            border: none;
            padding: 13px;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            margin-top: 8px;
            transition: background 0.2s;
        }
        .btn-full:hover {
            background: #2c3e99;
        }
        .alert-error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 0.9rem;
        }
        .alert-success {
            background: #f0fdf4;
            color: #15803d;
            border: 1px solid #bbf7d0;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 0.9rem;
        }
        .auth-footer {
            text-align: center;
            margin-top: 20px;
            font-size: 0.9rem;
            color: #64748b;
        }
        .auth-footer a {
            color: #1e296b;
            font-weight: 700;
            text-decoration: none;
        }
    </style>
</head>
<body>

    <header class="navbar">
        <div class="container nav-container">
            <a href="../index.php" class="logo">
                <span class="logo-icon">🚆</span>
                <span class="logo-text">KTM <strong>GO</strong></span>
            </a>
            <nav class="nav-links">
                <a href="../index.php">Home</a>
                <a href="booking.php">Book Ticket</a>
                <a href="rewards.php">Rewards</a>
            </nav>
            <div class="nav-auth">
                <a href="login.php" class="btn-outline">Login</a>
            </div>
        </div>
    </header>

    <div class="auth-wrapper">
        <div class="auth-card">
            <h2>Create an Account</h2>
            <p class="subtitle">Join KTM GO to book train tickets faster and earn RailPoints.</p>

            <?php if ($error): ?>
                <div class="alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert-success">
                    <?php echo htmlspecialchars($success); ?> 
                    <a href="login.php" style="font-weight:700; text-decoration:underline;">Login here</a>.
                </div>
            <?php endif; ?>

            <form method="POST" action="" class="auth-form">
                <div class="form-group">
                    <label for="users_full_name">Full Name (as per IC/Passport)</label>
                    <input type="text" id="users_full_name" name="users_full_name" placeholder="e.g. Ahmad Daniel Bin Razak" required>
                </div>

                <div class="auth-row">
                    <div class="form-group">
                        <label for="users_username">Username</label>
                        <input type="text" id="users_username" name="users_username" placeholder="e.g. daniel99" required>
                    </div>
                    <div class="form-group">
                        <label for="users_phone_number">Phone Number</label>
                        <input type="text" id="users_phone_number" name="users_phone_number" placeholder="e.g. 0123456789" required>
                    </div>
                </div>

                <div class="auth-row">
                    <div class="form-group">
                        <label for="users_email">Email Address</label>
                        <input type="email" id="users_email" name="users_email" placeholder="name@example.com" required>
                    </div>
                    <div class="form-group">
                        <label for="users_ic_number">IC / Passport Number</label>
                        <input type="text" id="users_ic_number" name="users_ic_number" placeholder="e.g. 010203101234" required>
                    </div>
                </div>

                <div class="auth-row">
                    <div class="form-group">
                        <label for="users_password">Password</label>
                        <input type="password" id="users_password" name="users_password" placeholder="Min. 6 characters" required>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter password" required>
                    </div>
                </div>

                <button type="submit" class="btn-full">Register Now</button>
            </form>

            <div class="auth-footer">
                Already have an account? <a href="login.php">Login here</a>
            </div>
        </div>
    </div>

</body>
<script src="../assets/js/script.js"></script>
</html>