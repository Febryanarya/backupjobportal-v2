<?php
// config/database.php - UNTUK DATABASE jobportal-v2
$host = 'localhost';
$dbname = 'jobportal-v2';  // NAMA DATABASE DENGAN TANDA MINUS
$username = 'root';
$password = '';  // Laragon: kosong

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Database error: " . $e->getMessage());
}

function query($sql, $params = []) {
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}
?>