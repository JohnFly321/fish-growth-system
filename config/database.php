<?php
/**
 * config/database.php
 * Database connection and session bootstrap
 * Fish Growth Optimization and Feed Ration Calculation System
 */

// Start session if not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Base URL for the application
define('BASE_URL', '/fish-growth-system');

// Database credentials
define('DB_HOST', 'localhost');
define('DB_NAME', 'fish_feed_system');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Build DSN string
$dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;

// PDO options for security and performance
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

// Establish connection
try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    die("Database connection failed. Please check your settings. Error: " . $e->getMessage());
}

// Include helper functions
require_once __DIR__ . '/../includes/functions.php';