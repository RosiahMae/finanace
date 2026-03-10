<?php
// db.php - Financials Database Connection
$host = 'localhost';
$dbname = 'gweens_finance_db'; 
$username = 'root'; 
$password = ''; 

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
} catch(PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    die(json_encode([
        "status" => "error", 
        "message" => "Database connection failed."
    ]));
}
?>