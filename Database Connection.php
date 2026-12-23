<?php
// Database configuration
$host     = 'localhost';
$db_name  = 'pc_builder';
$username = 'root';        // Change if your database username is different
$password = '';            // Change if your database has a password
$charset  = 'utf8mb4';

// Data Source Name (DSN)
$dsn = "mysql:host={$host};dbname={$db_name};charset={$charset}";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Throw exceptions on errors
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Fetch associative arrays
    PDO::ATTR_EMULATE_PREPARES   => false,                  // Use native prepared statements
];

try {
    // Create the PDO connection instance
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    // Return a generic error message or JSON response
    die("Database connection failed: " . $e->getMessage());
}
?>