<?php
/**
 * includes/functions.php
 * Global helper functions used across the application
 */

/**
 * Sanitize user input
 */
function sanitize($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Redirect to a URL and stop execution
 */
function redirect($url) {
    header("Location: $url");
    exit();
}

/**
 * Set a flash message to display on the next page load
 * Types: success, error, warning, info
 */
function setFlash($type, $message) {
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message
    ];
}

/**
 * Retrieve and clear the flash message
 */
function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Check if a user is currently logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

/**
 * Check if the logged-in user is an admin
 */
function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

/**
 * Get the current logged-in user's ID
 */
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get the current logged-in user's full name
 */
function getCurrentUserName() {
    return $_SESSION['full_name'] ?? 'User';
}

/**
 * Format a number to a given decimal place
 */
function formatNumber($number, $decimals = 2) {
    return number_format((float)$number, $decimals);
}

/**
 * Format a date string into readable format
 */
function formatDate($date) {
    return date('d M, Y', strtotime($date));
}

/**
 * Format a datetime string into readable format
 */
function formatDateTime($datetime) {
    return date('d M, Y h:i A', strtotime($datetime));
}

/**
 * Generate a CSRF token and store in session
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify a submitted CSRF token
 */
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}