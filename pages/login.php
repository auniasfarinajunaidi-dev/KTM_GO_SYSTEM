<?php
session_start();
require_once '../config/databases.php';
require_once '../includes/logger.php';

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $login_id = trim($_POST['login_id']); // Can be username or email
    $password =$_POST['users_password'];

    $stmt =$conn->prepare("SELECT users_id, users_full_name, users_username, users_password, users_role, users_status FROM users WHERE users_username = ? OR users_email = ?");
    $stmt->bind_param("ss", $login_id, $login_id);$stmt->execute();
    $result =$stmt->get_result();

    if ($result->num_rows === 1) {
        $user =$result->fetch_assoc();

        if ($user['users_status'] !== 'active') {$error = "Your account is currently inactive. Please contact support.";
        } elseif (password_verify($password,$user['users_password'])) {
            // Store user session data
            $_SESSION['users_id']        =$user['users_id'];
            $_SESSION['users_full_name'] =$user['users_full_name'];
            $_SESSION['users_username']  =$user['users_username'];
            $_SESSION['users_role']      =$user['users_role'];

            logActivity($conn, $user['users_id'],$user['users_role'], 'LOGIN', 'Signed into KTM GO account.');

            // Redirect based on user role
            if ($user['users_role'] === 'admin') {
                header("Location: admin.php");
            } else {
                header("Location: ../index.php");
            }
            exit();
        } else {
            $error = "Invalid password. Please try again.";
        }
    } else {
        $error = "No account found with that username or email.";
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | KTM GO</title>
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
            max-width: 420px;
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
            margin-bottom: 18px;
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
            margin-top: 6px;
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
                <a href="register.php" class="btn-primary">Register</a>
            </div>
        </div>
    </header>

    <div class="auth-wrapper">
        <div class="auth-card">
            <h2>Welcome Back</h2>
            <p class="subtitle">Sign in to manage your bookings and RailPoints.</p>

            <?php if ($error): ?>
                <div class="alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form method="POST" action="" class="auth-form">
                <div class="form-group">
                    <label for="login_id">Username or Email</label>
                    <input type="text" id="login_id" name="login_id" placeholder="Enter your username or email" required>
                </div>

                <div class="form-group">
                    <label for="users_password">Password</label>
                    <input type="password" id="users_password" name="users_password" placeholder="Enter your password" required>
                </div>

                <button type="submit" class="btn-full">Login</button>
            </form>

            <div class="auth-footer">
                Don't have an account? <a href="register.php">Register here</a>
            </div>
        </div>
    </div>

    <script src="../assets/js/script.js"></script>
</body>
</html>