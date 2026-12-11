<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function dashboardSummaryReply(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

if (empty($_SESSION['user_id'])) {
    dashboardSummaryReply(401, ['success' => false, 'message' => 'Please log in.']);
}

$role = strtolower(trim((string)($_SESSION['role'] ?? '')));
$userId = (int)$_SESSION['user_id'];

try {
    if ($role === 'technician') {
        $statement = $link->prepare("SELECT COUNT(*) FROM repairs WHERE user_id=? AND repair_status IN ('pending','in_progress')");
        $statement->bind_param('i', $userId);
        $statement->execute();
        $activeRepairs = (int)$statement->get_result()->fetch_row()[0];
    } else {
        $activeRepairs = (int)$link->query("SELECT COUNT(*) FROM repairs WHERE repair_status IN ('pending','in_progress')")->fetch_row()[0];
    }

    $stockAlerts = (int)$link->query('SELECT COUNT(*) FROM parts WHERE quantity <= minimum_stock')->fetch_row()[0];
    $pendingOrders = null;
    if (in_array($role, ['shop admin', 'technician'], true)) {
        $pendingOrders = (int)$link->query("SELECT COUNT(*) FROM purchase_orders WHERE LOWER(purchase_status)='pending'")->fetch_row()[0];
    }
    $stockMovements = (int)$link->query("SELECT COUNT(*) FROM activity_log WHERE action LIKE 'Sale recorded:%' OR action LIKE 'Used %'")->fetch_row()[0];

    dashboardSummaryReply(200, [
        'success' => true,
        'summary' => [
            'active_repairs' => $activeRepairs,
            'stock_alerts' => $stockAlerts,
            'pending_orders' => $pendingOrders,
            'stock_movements' => $stockMovements
        ]
    ]);
} catch (Throwable $error) {
    error_log('Dashboard summary: ' . $error->getMessage());
    dashboardSummaryReply(500, ['success' => false, 'message' => 'Unable to load dashboard summaries.']);
}
