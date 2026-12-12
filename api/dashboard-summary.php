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
    $isTechnician = $role === 'technician';
    if ($isTechnician) {
        $statement = $link->prepare("SELECT COUNT(*) FROM repairs WHERE user_id=? AND repair_status IN ('pending','in_progress')");
        $statement->bind_param('i', $userId);
        $statement->execute();
        $activeRepairs = (int)$statement->get_result()->fetch_row()[0];
        $statement = $link->prepare("SELECT repair_id, customer_name, phone_model, repair_status FROM repairs WHERE user_id=? AND repair_status IN ('pending','in_progress') ORDER BY repair_id DESC LIMIT 6");
        $statement->bind_param('i', $userId);
        $statement->execute();
        $recentRepairs = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        $statement = $link->prepare("SELECT COUNT(*) FROM repairs WHERE user_id IS NULL AND repair_status='pending'");
        $statement->execute();
        $availableRepairs = (int)$statement->get_result()->fetch_row()[0];
    } else {
        $activeRepairs = (int)$link->query("SELECT COUNT(*) FROM repairs WHERE repair_status IN ('pending','in_progress')")->fetch_row()[0];
        $recentRepairs = $link->query("SELECT repair_id, customer_name, phone_model, repair_status FROM repairs WHERE repair_status IN ('pending','in_progress') ORDER BY repair_id DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);
        $availableRepairs = 0;
    }

    $stockAlerts = (int)$link->query('SELECT COUNT(*) FROM parts WHERE quantity <= minimum_stock')->fetch_row()[0];
    $outOfStock = (int)$link->query('SELECT COUNT(*) FROM parts WHERE quantity <= 0')->fetch_row()[0];
    $totalParts = (int)$link->query('SELECT COUNT(*) FROM parts')->fetch_row()[0];
    $lowStockParts = $link->query('SELECT sku, parts_name, quantity, minimum_stock FROM parts WHERE quantity <= minimum_stock ORDER BY quantity ASC, parts_name ASC LIMIT 5')->fetch_all(MYSQLI_ASSOC);
    $repairStatuses = ['pending' => 0, 'in_progress' => 0];
    if ($isTechnician) {
        $statement = $link->prepare("SELECT repair_status, COUNT(*) AS total FROM repairs WHERE user_id=? AND repair_status IN ('pending','in_progress') GROUP BY repair_status");
        $statement->bind_param('i', $userId);
        $statement->execute();
        $statusRows = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        $statusRows = $link->query("SELECT repair_status, COUNT(*) AS total FROM repairs WHERE repair_status IN ('pending','in_progress') GROUP BY repair_status")->fetch_all(MYSQLI_ASSOC);
    }
    foreach ($statusRows as $row) {
        $repairStatuses[(string)$row['repair_status']] = (int)$row['total'];
    }
    $pendingOrders = null;
    if (in_array($role, ['shop admin', 'technician'], true)) {
        $pendingOrders = (int)$link->query("SELECT COUNT(*) FROM purchase_orders WHERE LOWER(purchase_status)='pending'")->fetch_row()[0];
    }
    $stockMovements = (int)$link->query("SELECT COUNT(*) FROM activity_log WHERE action LIKE 'Sale recorded:%' OR action LIKE 'Used %'")->fetch_row()[0];

    dashboardSummaryReply(200, [
        'success' => true,
        'summary' => [
            'active_repairs' => $activeRepairs,
            'repair_statuses' => $repairStatuses,
            'recent_repairs' => $recentRepairs,
            'available_repairs' => $availableRepairs,
            'stock_alerts' => $stockAlerts,
            'out_of_stock' => $outOfStock,
            'total_parts' => $totalParts,
            'low_stock_parts' => $lowStockParts,
            'pending_orders' => $pendingOrders,
            'stock_movements' => $stockMovements
        ]
    ]);
} catch (Throwable $error) {
    error_log('Dashboard summary: ' . $error->getMessage());
    dashboardSummaryReply(500, ['success' => false, 'message' => 'Unable to load dashboard summaries.']);
}
