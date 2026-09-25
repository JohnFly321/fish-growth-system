<?php
require_once __DIR__ . '/config/database.php';

if (isLoggedIn()) {
    redirect(BASE_URL . '/pages/dashboard.php');
}

redirect(BASE_URL . '/auth/login.php');