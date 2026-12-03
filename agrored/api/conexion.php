<?php
header('Content-Type: application/json; charset=utf-8');
session_start();

$host = 'localhost';
$db   = 'agrored_db';
$user = 'root';
$pass = ''; // Por defecto en XAMPP viene vacío

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error de conexión a MySQL: ' . $e->getMessage()]);
    exit;
}
?>