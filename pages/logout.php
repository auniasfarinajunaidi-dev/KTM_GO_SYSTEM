<?php
session_start();
require_once '../config/databases.php';
if (file_exists('../includes/logger.php')) {
    require_once '../includes/logger.php';
}

// 1. Rekod aktiviti LOGOUT sebelum sesi dipadam (jika pengguna sedang log masuk)
if (isset($_SESSION['users_id']) && function_exists('logActivity')) {
    $uid  = intval($_SESSION['users_id']);
    $role = $_SESSION['users_role'] ?? 'user';
    logActivity($conn, $uid, $role, 'LOGOUT', 'Signed out of KTM GO account.');
}

// 2. Kosongkan semua pemboleh ubah sesi
$_SESSION = array();

// 3. Padam cookie sesi jika ada
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// 4. Musnahkan sesi & redirect ke homepage dengan penanda logged_out=1
session_destroy();
header("Location: ../index.php?logged_out=1");
exit();
?>