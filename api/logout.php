<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
session_start();
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}
// Activity log: logout
if (!empty($_SESSION['user_id'])) {
    try {
        require_once __DIR__ . '/../config.php';
        $stmt = mysqli_prepare(
            $link,
            "INSERT INTO activity_log (user_name, role, action, reference) VALUES (?, ?, 'LOGOUT', ?)"
        );
        $actor = $_SESSION['name'] ?? '';
        $actorRole = $_SESSION['role'] ?? '';
        $reference = ($_SESSION['username'] ?? '') . ': signed out';
        mysqli_stmt_bind_param($stmt, 'sss', $actor, $actorRole, $reference);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    } catch (Throwable $e) {
        error_log($e->getMessage());
    }
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
echo json_encode(['success' => true]);
