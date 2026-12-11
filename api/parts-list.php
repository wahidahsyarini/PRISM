<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Please log in.']);
    exit;
}

try {
    $res = mysqli_query($link,
        "SELECT parts_id, sku, parts_name, parts_brand, parts_price, quantity
         FROM parts
         WHERE parts_status = 'active'
         ORDER BY parts_name ASC");
    echo json_encode([
        'success' => true,
        'items'   => mysqli_fetch_all($res, MYSQLI_ASSOC),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to load parts.']);
}