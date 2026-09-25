<?php
/**
 * includes/auth.php
 * Session guard — include this at the top of every protected page
 * It redirects unauthenticated users to the login page
 */

// Ensure config is loaded
if (!isset($pdo)) {
    require_once __DIR__ . '/../config/database.php';
}

// If user is not logged in, redirect to login
if (!isLoggedIn()) {
    setFlash('warning', 'Please log in to access this page.');
    redirect(BASE_URL . '/auth/login.php');
}