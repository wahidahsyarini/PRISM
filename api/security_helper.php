<?php
// api/security_helper.php
declare(strict_types=1);

function log_unauthorized_access(mysqli $link, string $action): void {
    $userId = $_SESSION['user_id'] ?? null;
    $username = $_SESSION['username'] ?? 'Guest';
    $role = $_SESSION['role'] ?? 'Guest';
    $url = $_SERVER['REQUEST_URI'] ?? 'Unknown';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    $stmt = $link->prepare("INSERT INTO audit_log (user_id, username, role, action, url, ip_address) VALUES (?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("isssss", $userId, $username, $role, $action, $url, $ip);
        $stmt->execute();
        $stmt->close();
    }
}

function require_admin(mysqli $link): void {
    $role = strtolower((string)($_SESSION['role'] ?? ''));
    $isAdmin = $role === 'shop admin';
    
    if (!$isAdmin) {
        log_unauthorized_access($link, 'Attempted to access Admin-only action');
        http_response_code(403);
        die("Access Denied: Unauthorized action. This attempt has been logged.");
    }
}

function require_technician_or_admin(mysqli $link): void {
    $role = strtolower((string)($_SESSION['role'] ?? ''));
    $isAdmin = $role === 'shop admin';
    $isTech = $role === 'technician';
    
    if (!$isAdmin && !$isTech) {
        log_unauthorized_access($link, 'Attempted to access Purchasing module');
        http_response_code(403);
        die("Access Denied: Unauthorized action. This attempt has been logged.");
    }
}
?>