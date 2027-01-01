<?php
// includes/logger.php

/**
 * Masks the client IP address for privacy before storing it in the database.
 */
function maskIpAddress($ip) {
    if ($ip === '::1' || $ip === '127.0.0.1') {
        return 'local-masked';
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $parts = explode('.', $ip);
        return $parts[0] . '.' . $parts[1] . '.xxx.xxx';
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $parts = explode(':', $ip);
        return implode(':', array_slice($parts, 0, 3)) . ':xxxx:xxxx';
    }
    return 'masked';
}

/**
 * Logs a user or admin action into the activity_logs table.
 */
function logActivity($conn, $user_id, $role, $action_type, $description) {
    $raw_ip    = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $masked_ip = maskIpAddress($raw_ip);

    $stmt = $conn->prepare(
        "INSERT INTO activity_logs (user_id, user_role, action_type, description, ip_address) 
         VALUES (?, ?, ?, ?, ?)"
    );
    if ($stmt) {
        $stmt->bind_param("issss", $user_id, $role, $action_type, $description, $masked_ip);
        $stmt->execute();
        $stmt->close();
    }
}
?>