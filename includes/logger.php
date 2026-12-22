<?php
// includes/logger.php
function logActivity($conn, $user_id, $role, $action_type, $description) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $stmt = $conn->prepare(
        "INSERT INTO activity_logs (user_id, user_role, action_type, description, ip_address) 
         VALUES (?, ?, ?, ?, ?)"
    );
    $stmt->bind_param("issss", $user_id, $role, $action_type, $description, $ip);
    $stmt->execute();
    $stmt->close();
}
?>