<?php
session_start();
require_once __DIR__ . '/../config/databases.php';
if (file_exists(__DIR__ . '/../includes/logger.php')) {
    require_once __DIR__ . '/../includes/logger.php';
}

// Redirect if already logged in
if (isset($_SESSION['users_id'])) {
    header("Location: ../index.php");
    exit();
}

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $full_name        = trim($_POST['full_name'] ?? '');
    $username         = trim($_POST['username'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $phone_number     = trim($_POST['phone_number'] ?? '');
    $ic_number        = trim($_POST['ic_number'] ?? '');
    $password         = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($full_name) || empty($username) || empty($email) || empty($password) || empty($confirm_password)) {
        $error = "Please fill in all required fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        // Check if username or email already exists
        $chk = $conn->prepare("SELECT users_id FROM users WHERE users_username = ? OR users_email = ? LIMIT 1");
        $chk->bind_param("ss", $username, $email);
        $chk->execute();
        $chk_res = $chk->get_result();

        if ($chk_res && $chk_res->num_rows > 0) {
            $error = "Username or email is already registered.";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (users_full_name, users_username, users_email, users_password, users_phone_number, users_ic_number, users_role, users_status) VALUES (?, ?, ?, ?, ?, ?, 'user', 'active')");
            $stmt->bind_param("ssssss", $full_name, $username, $email, $hashed_password, $phone_number, $ic_number);

            if ($stmt->execute()) {
                $new_uid = $stmt->insert_id;
                if (function_exists('logActivity')) {
                    logActivity($conn, $new_uid, 'user', 'LOGIN', 'Registered a new KTM GO account.');
                }
                $success = "Registration successful! You can now sign in to your account.";
                $_POST = [];
            } else {
                $error = "Registration failed. Please try again.";
            }
            $stmt->close();
        }
        $chk->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | KTM GO</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .auth-wrapper {
            min-height: calc(100vh - 78px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
        }
        .auth-card {
            background: #ffffff;
            width: 100%;
            max-width: 500px;
            padding: 36px 32px;
            border-radius: 18px;
            box-shadow: 0 18px 40px rgba(15, 31, 92, 0.1);
            border-top: 4px solid #f59e0b;
        }
        .auth-card h2 {
            color: #0f1f5c;
            font-size: 1.6rem;
            font-weight: 800;
            margin-bottom: 6px;
        }
        .auth-card p.subtitle {
            color: #64748b;
            font-size: 0.92rem;
            margin-bottom: 24px;
        }
        .alert-error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            padding: 12px 14px;
            border-radius: 10px;
            font-size: 0.88rem;
            font-weight: 600;
            margin-bottom: 18px;
        }
        .alert-success {
            background: #f0fdf4;
            color: #15803d;
            border: 1px solid #bbf7d0;
            padding: 12px 14px;
            border-radius: 10px;
            font-size: 0.88rem;
            font-weight: 600;
            margin-bottom: 18px;
        }
        .auth-card .form-group {
            margin-bottom: 15px;
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }
        .btn-submit {
            width: 100%;
            background: #0f1f5c;
            color: #ffffff;
            border: none;
            padding: 13px;
            border-radius: 10px;
            font-size: 0.96rem;
            font-weight: 700;
            cursor: pointer;
            margin-top: 6px;
            transition: background 0.2s;
        }
        .btn-submit:hover {
            background: #2b4cb8;
        }
        .auth-footer {
            text-align: center;
            margin-top: 20px;
            font-size: 0.88rem;
            color: #475569;
        }
        .auth-footer a {
            color: #0f1f5c;
            font-weight: 700;
            text-decoration: none;
        }
        .auth-footer a:hover {
            text-decoration: underline;
        }
        @media (max-width: 520px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <main class="auth-wrapper">
        <div class="auth-card">
            <h2>Create Account</h2>
            <p class="subtitle">Join KTM GO for seamless train booking and RailPoints rewards.</p>

            <?php if (!empty($error)): ?>
                <div class="alert-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert-success">
                    <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
                    <br><a href="login.php" style="color:#15803d; text-decoration:underline; font-weight:800;">Go to Login →</a>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="full_name">Full Name</label>
                    <input type="text" id="full_name" name="full_name" placeholder="As per MyKad / Passport" value="<?php echo htmlspecialchars($_POST['full_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" placeholder="Choose a username" value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="phone_number">Phone Number</label>
                        <input type="text" id="phone_number" name="phone_number" placeholder="e.g. 0123456789" value="<?php echo htmlspecialchars($_POST['phone_number'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" placeholder="you@example.com" value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                </div>

                <div class="form-group">
                    <label for="ic_number">IC / Passport Number</label>
                    <input type="text" id="ic_number" name="ic_number" placeholder="e.g. 010203101234" value="<?php echo htmlspecialchars($_POST['ic_number'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" placeholder="Min. 6 characters" required>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter password" required>
                    </div>
                </div>

                <button type="submit" class="btn-submit">Register Account</button>
            </form>

            <div class="auth-footer">
                Already have an account? <a href="login.php">Sign in here</a>
            </div>
        </div>
    </main>

    <script src="../assets/js/script.js"></script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>