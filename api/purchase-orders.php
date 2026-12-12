<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/security_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// ADDED BACK: The missing PO Number formatter
function poNumber(int $id): string { 
    return 'PO-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT); 
}

if (empty($_SESSION['user_id'])) reply(401, ['success' => false, 'message' => 'Please log in.']);

$role    = strtolower((string)($_SESSION['role'] ?? ''));
$isAdmin = $role === 'shop admin';
$isTech  = $role === 'technician';

if (!$isAdmin && !$isTech) {
    log_unauthorized_access($link, 'Attempted to access Purchase Order API');
    reply(403, ['success' => false, 'message' => 'Access denied. Unauthorized attempt logged.']);
}

if (empty($_SESSION['purchasing_csrf'])) {
    $_SESSION['purchasing_csrf'] = bin2hex(random_bytes(32));
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id > 0) {
        $stmt = mysqli_prepare($link,
            'SELECT po.purchase_id AS id, po.supplier_id, po.purchase_status AS status,
                    po.order_date, po.expected_date, po.received_date,
                    po.purchase_remark AS remark, po.purchase_total_amount AS total,
                    s.supplier_name
             FROM purchase_orders po
             JOIN supplier s ON s.supplier_id = po.supplier_id
             WHERE po.purchase_id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $po = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$po) reply(404, ['success' => false, 'message' => 'Purchase order not found.']);
        
        $stmt = mysqli_prepare($link,
            'SELECT i.parts_id, i.quantity, p.parts_name, p.sku, p.parts_price
             FROM purchase_orders_items i
             JOIN parts p ON p.parts_id = i.parts_id
             WHERE i.purchase_id = ? ORDER BY i.purchase_items_id');
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $lines = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
        mysqli_stmt_close($stmt);

        $po['number'] = poNumber((int)$po['id']);
        $po['status'] = ucfirst(strtolower((string)$po['status']));
        $po['items']  = $lines;
        reply(200, ['success' => true, 'purchase' => $po]);
    }

    $res = mysqli_query($link,
        'SELECT po.purchase_id AS id, po.supplier_id, po.purchase_status AS status,
                po.order_date, po.expected_date, po.purchase_total_amount AS total,
                s.supplier_name,
                (SELECT COUNT(*) FROM purchase_orders_items i WHERE i.purchase_id = po.purchase_id) AS item_count
         FROM purchase_orders po
         JOIN supplier s ON s.supplier_id = po.supplier_id
         ORDER BY po.purchase_id DESC');
    $rows = mysqli_fetch_all($res, MYSQLI_ASSOC);
    foreach ($rows as &$r) {
        $r['number'] = poNumber((int)$r['id']);
        $r['status'] = ucfirst(strtolower((string)$r['status']));
    }
    reply(200, ['success' => true, 'csrf' => $_SESSION['purchasing_csrf'], 'purchases' => $rows]);
}

if ($method !== 'POST') reply(405, ['success' => false, 'message' => 'Method not allowed.']);
if (!hash_equals($_SESSION['purchasing_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    reply(403, ['success' => false, 'message' => 'Invalid security token. Refresh the page.']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) reply(400, ['success' => false, 'message' => 'Invalid request.']);
$action = $input['action'] ?? '';

function resolveItems(mysqli $link, array $raw, float &$total): array {
    $clean = [];
    foreach ($raw as $row) {
        if (!is_array($row)) {
            reply(422, ['success' => false, 'message' => 'Each order row must include a part and a valid quantity.']);
        }
        $pid = filter_var($row['parts_id'] ?? null, FILTER_VALIDATE_INT);
        $qty = filter_var($row['quantity'] ?? null, FILTER_VALIDATE_INT);
        if ($pid === false || $pid === null || $pid <= 0 || $qty === false || $qty === null || $qty <= 0) {
            reply(422, ['success' => false, 'message' => 'Each part quantity must be a whole number greater than zero.']);
        }
        $stmt = mysqli_prepare($link, 'SELECT parts_price FROM parts WHERE parts_id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'i', $pid);
        mysqli_stmt_execute($stmt);
        $p = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$p) continue;
        $price   = (float)$p['parts_price'];
        $clean[] = ['parts_id' => $pid, 'quantity' => $qty];
        $total  += $price * $qty;
    }
    return $clean;
}

if ($action === 'create') {
    if (!$isAdmin) reply(403, ['success' => false, 'message' => 'Only Shop Admin can create purchase orders.']);
    $supplierId = (int)($input['supplier_id'] ?? 0);
    $expected   = trim((string)($input['expected_date'] ?? ''));
    $remark     = trim((string)($input['purchase_remark'] ?? ''));
    $itemsRaw   = is_array($input['items'] ?? null) ? $input['items'] : [];
    if ($supplierId <= 0) reply(422, ['success' => false, 'message' => 'Choose a supplier.']);

    $stmt = mysqli_prepare($link, 'SELECT supplier_status FROM supplier WHERE supplier_id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $supplierId);
    mysqli_stmt_execute($stmt);
    $sup = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$sup) reply(422, ['success' => false, 'message' => 'Supplier not found.']);
    if (strtolower((string)$sup['supplier_status']) !== 'active') reply(422, ['success' => false, 'message' => 'Supplier is inactive.']);

    $total = 0.0;
    $clean = resolveItems($link, $itemsRaw, $total);
    if (!$clean) reply(422, ['success' => false, 'message' => 'Add at least one part with quantity > 0.']);
    $expectedForDb = $expected !== '' ? $expected : null;

    try {
        mysqli_begin_transaction($link);
        $stmt = mysqli_prepare($link,
            'INSERT INTO purchase_orders
                (supplier_id, purchase_status, order_date, expected_date, purchase_remark, purchase_total_amount)
             VALUES (?, "pending", CURDATE(), ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'issd', $supplierId, $expectedForDb, $remark, $total);
        mysqli_stmt_execute($stmt);
        $newId = (int)mysqli_insert_id($link);
        mysqli_stmt_close($stmt);

        $ins = mysqli_prepare($link,
            'INSERT INTO purchase_orders_items (purchase_id, parts_id, quantity) VALUES (?, ?, ?)');
        foreach ($clean as $it) {
            mysqli_stmt_bind_param($ins, 'iii', $newId, $it['parts_id'], $it['quantity']);
            mysqli_stmt_execute($ins);
        }
        mysqli_stmt_close($ins);
        mysqli_commit($link);
        reply(200, ['success' => true, 'message' => 'Purchase order created.', 'number' => poNumber($newId), 'id' => $newId]);
    } catch (Throwable $e) {
        try { mysqli_rollback($link); } catch (Throwable $ignored) {}
        reply(500, ['success' => false, 'message' => 'Unable to create purchase order.']);
    }
}

if ($action === 'update') {
    if (!$isAdmin) reply(403, ['success' => false, 'message' => 'Only Shop Admin can edit purchase orders.']);
    $id         = (int)($input['id'] ?? 0);
    $supplierId = (int)($input['supplier_id'] ?? 0);
    $expected   = trim((string)($input['expected_date'] ?? ''));
    $remark     = trim((string)($input['purchase_remark'] ?? ''));
    $itemsRaw   = is_array($input['items'] ?? null) ? $input['items'] : [];
    if ($id <= 0) reply(422, ['success' => false, 'message' => 'Purchase order ID is required.']);
    if ($supplierId <= 0) reply(422, ['success' => false, 'message' => 'Choose a supplier.']);

    $total = 0.0;
    $clean = resolveItems($link, $itemsRaw, $total);
    if (!$clean) reply(422, ['success' => false, 'message' => 'Add at least one part with quantity greater than zero.']);
    $expectedForDb = $expected !== '' ? $expected : null;

    try {
        mysqli_begin_transaction($link);

        $stmt = mysqli_prepare($link, 'SELECT purchase_status FROM purchase_orders WHERE purchase_id = ? FOR UPDATE');
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $order = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$order) {
            mysqli_rollback($link);
            reply(404, ['success' => false, 'message' => 'Purchase order not found.']);
        }
        if (strtolower((string)$order['purchase_status']) !== 'pending') {
            mysqli_rollback($link);
            reply(409, ['success' => false, 'message' => 'Only pending purchase orders can be edited.']);
        }

        $stmt = mysqli_prepare($link, 'SELECT supplier_status FROM supplier WHERE supplier_id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'i', $supplierId);
        mysqli_stmt_execute($stmt);
        $supplier = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$supplier) {
            mysqli_rollback($link);
            reply(422, ['success' => false, 'message' => 'Supplier not found.']);
        }
        if (strtolower((string)$supplier['supplier_status']) !== 'active') {
            mysqli_rollback($link);
            reply(422, ['success' => false, 'message' => 'Choose an active supplier.']);
        }

        $stmt = mysqli_prepare($link,
            'UPDATE purchase_orders
             SET supplier_id = ?, expected_date = ?, purchase_remark = ?, purchase_total_amount = ?
             WHERE purchase_id = ?');
        mysqli_stmt_bind_param($stmt, 'issdi', $supplierId, $expectedForDb, $remark, $total, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($link, 'DELETE FROM purchase_orders_items WHERE purchase_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($link,
            'INSERT INTO purchase_orders_items (purchase_id, parts_id, quantity) VALUES (?, ?, ?)');
        foreach ($clean as $item) {
            mysqli_stmt_bind_param($stmt, 'iii', $id, $item['parts_id'], $item['quantity']);
            mysqli_stmt_execute($stmt);
        }
        mysqli_stmt_close($stmt);

        mysqli_commit($link);
        reply(200, ['success' => true, 'message' => 'Purchase order updated.', 'id' => $id]);
    } catch (Throwable $error) {
        try { mysqli_rollback($link); } catch (Throwable $ignored) {}
        error_log('Purchase order update failed: ' . $error->getMessage());
        reply(500, ['success' => false, 'message' => 'Unable to update purchase order. No changes were saved.']);
    }
}

if ($action === 'receive') {
    if (!$isAdmin) reply(403, ['success' => false, 'message' => 'Only Shop Admin can receive purchase orders.']);
    $id = (int)($input['id'] ?? 0);
    try {
        mysqli_begin_transaction($link);
        $stmt = mysqli_prepare($link, 'SELECT purchase_status FROM purchase_orders WHERE purchase_id = ? FOR UPDATE');
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$row) { mysqli_rollback($link); reply(404, ['success' => false, 'message' => 'Purchase order not found.']); }
        if (strtolower((string)$row['purchase_status']) !== 'pending') {
            mysqli_rollback($link);
            reply(409, ['success' => false, 'message' => 'Only pending purchase orders can be received.']);
        }

        $stmt = mysqli_prepare($link, 'SELECT parts_id, quantity FROM purchase_orders_items WHERE purchase_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $list = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
        mysqli_stmt_close($stmt);

        $upd = mysqli_prepare($link, 'UPDATE parts SET quantity = quantity + ? WHERE parts_id = ?');
        foreach ($list as $it) {
            $qty = (int)$it['quantity'];
            $pid = (int)$it['parts_id'];
            mysqli_stmt_bind_param($upd, 'ii', $qty, $pid);
            mysqli_stmt_execute($upd);
        }
        mysqli_stmt_close($upd);

        $now  = date('Y-m-d');
        $stmt = mysqli_prepare($link, 'UPDATE purchase_orders SET purchase_status = "received", received_date = ? WHERE purchase_id = ?');
        mysqli_stmt_bind_param($stmt, 'si', $now, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        mysqli_commit($link);
        reply(200, ['success' => true, 'message' => 'Purchase order received. Stock updated.']);
    } catch (Throwable $e) {
        try { mysqli_rollback($link); } catch (Throwable $ignored) {}
        reply(500, ['success' => false, 'message' => 'Unable to receive purchase order.']);
    }
}

if ($action === 'cancel') {
    if (!$isAdmin) reply(403, ['success' => false, 'message' => 'Only Shop Admin can cancel purchase orders.']);
    $id = (int)($input['id'] ?? 0);
    $stmt = mysqli_prepare($link, 'SELECT purchase_status FROM purchase_orders WHERE purchase_id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$row) reply(404, ['success' => false, 'message' => 'Purchase order not found.']);
    if (strtolower((string)$row['purchase_status']) !== 'pending') {
        reply(409, ['success' => false, 'message' => 'Only pending purchase orders can be cancelled.']);
    }
    $stmt = mysqli_prepare($link, 'UPDATE purchase_orders SET purchase_status = "cancelled" WHERE purchase_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    reply(200, ['success' => true, 'message' => 'Purchase order cancelled.']);
}

reply(400, ['success' => false, 'message' => 'Unknown action.']);
