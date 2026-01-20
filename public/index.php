<?php
// public/index.php - Main entry point
define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', __DIR__);
define('APP_PATH', BASE_PATH . '/app');
define('UPLOAD_PATH', PUBLIC_PATH . '/uploads');

// Start session
session_start();

// Security headers
header("X-Frame-Options: DENY");
header("X-XSS-Protection: 1; mode=block");
header("X-Content-Type-Options: nosniff");

// Redirect to landing page
require_once '../index.php'; // Use the main index.php we created earlier
?>