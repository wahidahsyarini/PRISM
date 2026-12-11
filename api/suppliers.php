<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/security_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// FIX: Write out the actual code, not { ... }
function reply(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if (empty($_SESSION['user_id'])) {
    reply(401, ['success' => false, 'message' => 'Please log in.']);
}

$role = strtolower((string)($_SESSION['role'] ?? ''));
$isAdmin = $role === 'shop admin';

// Suppliers are only for Admins. Technicians get blocked and logged.
if (!$isAdmin) {
    log_unauthorized_access($link, 'Attempted to access Supplier API');
    reply(403, ['success' => false, 'message' => 'Access denied. Unauthorized attempt logged.']);
}

if (empty($_SESSION['purchasing_csrf'])) {
    $_SESSION['purchasing_csrf'] = bin2hex(random_bytes(32));
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// GET: list
if ($method === 'GET') {
    try {
        $res = mysqli_query($link,
            'SELECT supplier_id AS id, supplier_name AS name, contact_person,
                    supplier_email AS email, supplier_address AS address,
                    supplier_status AS status
             FROM supplier
             ORDER BY supplier_id DESC'
        );
        $rows = mysqli_fetch_all($res, MYSQLI_ASSOC);
        foreach ($rows as &$r) {
            $r['code']   = sprintf('SUP-%03d', (int)$r['id']);
            $r['status'] = ucfirst(strtolower((string)$r['status']));
        }
        reply(200, [
            'success'   => true,
            'csrf'      => $_SESSION['purchasing_csrf'],
            'suppliers' => $rows,
        ]);
    } catch (Throwable $e) {
        error_log('suppliers GET: ' . $e->getMessage());
        reply(500, ['success' => false, 'message' => 'Unable to load suppliers.']);
    }
}

if ($method !== 'POST') {
    reply(405, ['success' => false, 'message' => 'Method not allowed.']);
}

if (!hash_equals($_SESSION['purchasing_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    reply(403, ['success' => false, 'message' => 'Invalid security token. Refresh the page.']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    reply(400, ['success' => false, 'message' => 'Invalid request.']);
}

$action = $input['action'] ?? '';
$id     = (int)($input['id'] ?? 0);

function validateSupplier(array $in): array {
    $errors  = [];
    $name    = trim((string)($in['name'] ?? ''));
    $contact = trim((string)($in['contact'] ?? ''));
    $email   = trim((string)($in['email'] ?? ''));
    $address = trim((string)($in['address'] ?? ''));
    $status  = ucfirst(strtolower(trim((string)($in['status'] ?? 'Active'))));

    if ($name === '')                          $errors['name'] = 'Company name is required.';
    elseif (mb_strlen($name) > 100)            $errors['name'] = 'Max 100 characters.';
    if ($contact === '')                       $errors['contact'] = 'Contact person is required.';
    elseif (mb_strlen($contact) > 100)         $errors['contact'] = 'Max 100 characters.';
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL))
                                               $errors['email'] = 'Enter a valid email.';
    elseif (mb_strlen($email) > 100)           $errors['email'] = 'Max 100 characters.';
    if ($address === '')                       $errors['address'] = 'Address is required.';
    elseif (mb_strlen($address) > 255)         $errors['address'] = 'Max 255 characters.';
    if (!in_array($status, ['Active', 'Inactive'], true))
                                               $errors['status'] = 'Invalid status.';
    return [$errors, compact('name', 'contact', 'email', 'address', 'status')];
}

if ($action === 'create') {
    [$err, $d] = validateSupplier($input);
    if ($err) reply(422, ['success' => false, 'message' => 'Please check the highlighted fields.', 'errors' => $err]);
    try {
        $stmt = mysqli_prepare($link,
            'INSERT INTO supplier (supplier_name, contact_person, supplier_email, supplier_address, supplier_status)
             VALUES (?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'sssss', $d['name'], $d['contact'], $d['email'], $d['address'], $d['status']);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        reply(200, ['success' => true, 'message' => 'Supplier created.']);
    } catch (Throwable $e) {
        error_log('suppliers create: ' . $e->getMessage());
        reply(409, ['success' => false, 'message' => 'Unable to create supplier.']);
    }
}

if ($action === 'update') {
    if ($id <= 0) reply(400, ['success' => false, 'message' => 'Invalid supplier ID.']);
    [$err, $d] = validateSupplier($input);
    if ($err) reply(422, ['success' => false, 'message' => 'Please check the highlighted fields.', 'errors' => $err]);
    try {
        $stmt = mysqli_prepare($link,
            'UPDATE supplier
             SET supplier_name = ?, contact_person = ?, supplier_email = ?,
                 supplier_address = ?, supplier_status = ?
             WHERE supplier_id = ?');
        mysqli_stmt_bind_param($stmt, 'sssssi',
            $d['name'], $d['contact'], $d['email'], $d['address'], $d['status'], $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        reply(200, ['success' => true, 'message' => 'Supplier updated.']);
    } catch (Throwable $e) {
        error_log('suppliers update: ' . $e->getMessage());
        reply(409, ['success' => false, 'message' => 'Unable to update supplier.']);
    }
}

if ($action === 'delete') {
    if ($id <= 0) reply(400, ['success' => false, 'message' => 'Invalid supplier ID.']);

    $stmt = mysqli_prepare($link, 'SELECT supplier_status FROM supplier WHERE supplier_id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$row) reply(404, ['success' => false, 'message' => 'Supplier not found.']);
    if (strtolower((string)$row['supplier_status']) !== 'inactive') {
        reply(403, ['success' => false, 'message' => 'Only inactive suppliers can be deleted.']);
    }

    $stmt = mysqli_prepare($link, 'SELECT COUNT(*) AS c FROM purchase_orders WHERE supplier_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $count = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'];
    mysqli_stmt_close($stmt);
    if ($count > 0) {
        reply(409, ['success' => false, 'message' => 'Supplier has purchase orders and cannot be deleted. Mark inactive instead.']);
    }

    try {
        $stmt = mysqli_prepare($link, 'DELETE FROM supplier WHERE supplier_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        reply(200, ['success' => true, 'message' => 'Supplier deleted.']);
    } catch (Throwable $e) {
        error_log('suppliers delete: ' . $e->getMessage());
        reply(409, ['success' => false, 'message' => 'Unable to delete supplier.']);
    }
}

reply(400, ['success' => false, 'message' => 'Unknown action.']);