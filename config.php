<?php
declare(strict_types=1);

// Local XAMPP defaults. Set DB_HOST, DB_USER, DB_PASS, and DB_NAME in the
// environment when your MySQL installation uses different connection details.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$link = new mysqli(
    getenv('DB_HOST') ?: 'localhost',
    getenv('DB_USER') ?: 'root',
    getenv('DB_PASS') === false ? '' : getenv('DB_PASS'),
    getenv('DB_NAME') ?: 'prism'
);
$link->set_charset('utf8mb4');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Share the API login session with the existing role-based module pages.
if (isset($_SESSION['user_id']) && !isset($_SESSION['inventory_user'])) {
    $_SESSION['inventory_user'] = [
        'id' => (int)$_SESSION['user_id'],
        'name' => (string)($_SESSION['name'] ?? ''),
        'username' => (string)($_SESSION['username'] ?? ''),
        'role' => (string)($_SESSION['role'] ?? '')
    ];
}

date_default_timezone_set('Asia/Kuala_Lumpur');
