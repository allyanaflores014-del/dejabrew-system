
<?php
// db.php
// One shared PDO database connection. Use: $pdo
// This is loaded by functions.php and other pages that need database access.

// Import: loads the database settings and starts the session.
require_once __DIR__ . '/config.php';

// Create the database connection using the settings from config.php.
try {

    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    // Keep the technical error in the PHP error log instead of showing it to visitors.
    error_log($e->getMessage());
    http_response_code(500);
    die("Database connection failed. Please check that MySQL is running and the dejabrew database is available.");
}
