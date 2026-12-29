<?php
/**
 * PocketSplit - Database Configuration
 * MySQL (mysqli) setup compatible with XAMPP / WAMP / LAMP.
 */

define('APP_NAME', 'PocketSplit');
define('APP_TAGLINE', 'Smart Envelope & Paycheck Allocator');

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'budgetTracker_db');

// Disable exception-heavy crash dumps for end users while keeping clean error handling
mysqli_report(MYSQLI_REPORT_OFF);

$conn = @mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if (!$conn) {
    $err = htmlspecialchars(mysqli_connect_error() ?: 'Unknown database error', ENT_QUOTES, 'UTF-8');
    http_response_code(500);
    die(
        '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">' .
        '<meta name="viewport" content="width=device-width,initial-scale=1">' .
        '<title>Database Connection Error - ' . APP_NAME . '</title>' .
        '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#f4f7f6;color:#14231e;display:grid;place-items:center;min-height:100vh;margin:0;padding:24px;}' .
        '.box{max-width:520px;background:#fff;border:1px solid #d7e2dd;border-radius:16px;padding:32px;box-shadow:0 12px 30px rgba(20,35,30,.08);}' .
        'h1{margin:0 0 10px;font-size:20px;color:#b42318;}code{background:#eef3f1;padding:2px 6px;border-radius:6px;font-size:13px;}' .
        'p{line-height:1.6;font-size:14px;color:#475953;}</style></head><body>' .
        '<div class="box"><h1>Unable to connect to MySQL</h1>' .
        '<p><strong>Details:</strong> ' . $err . '</p>' .
        '<p>Make sure MySQL is running in XAMPP/WAMP and that you have imported <code>budgetTracker_db.sql</code> into phpMyAdmin or MySQL.</p>' .
        '<p>Connection settings can be adjusted in <code>config.php</code>.</p></div></body></html>'
    );
}

mysqli_set_charset($conn, 'utf8mb4');
