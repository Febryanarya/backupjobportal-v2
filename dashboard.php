<?php
// dashboard.php - Smart Redirector
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Redirect berdasarkan role
if ($_SESSION['role'] === 'admin') {
    header('Location: admin/dashboard.php');
} else {
    header('Location: user-dashboard.php');
}
exit();
?>