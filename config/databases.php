<?php
// Database configuration for KTM GO System
$host     = "localhost";
$username = "root";
$password = ""; // Default XAMPP MySQL password is empty
$dbname   = "ktm_go_db";

// Create connection
$conn = new mysqli($host, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Set character encoding to utf8mb4 (matches phpMyAdmin collation)
$conn->set_charset("utf8mb4");
?>