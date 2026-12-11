<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

session_start();

function reply($status, $data) {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if (empty($_SESSION['user_id'])) {
    reply(401, [
        'success' => false,
        'message' => 'Please log in.'
    ]);
}

if (!in_array($_SESSION['role'] ?? '', ['Shop Admin'], true)) {
    reply(403, [
        'success' => false,
        'message' => 'Access denied.'
    ]);
}

require_once __DIR__ . '/../config.php';

if (empty($_SESSION['users_csrf'])) {
    $_SESSION['users_csrf'] = bin2hex(random_bytes(32));
}

// Record an account action in the activity log (who did it, to which account, what and when)
function logActivity($link, $action, $reference) {
    $stmt = mysqli_prepare(
        $link,
        "INSERT INTO activity_log (user_name, role, action, reference) VALUES (?, ?, ?, ?)"
    );
    $actor = $_SESSION['name'] ?? '';
    $actorRole = $_SESSION['role'] ?? '';
    mysqli_stmt_bind_param($stmt, 'ssss', $actor, $actorRole, $action, $reference);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Read users
if ($method === 'GET') {
    // Release the session lock so other requests of the same user are not blocked
    session_write_close();

    // Server-side pagination: at most 20 records per page, filters done in SQL
    $perPage = 20;
    $page = max(1, (int)($_GET['page'] ?? 1));
    $q = trim((string)($_GET['q'] ?? ''));
    $roleFilter = (string)($_GET['role'] ?? '');
    $statusFilter = (string)($_GET['status'] ?? '');

    $where = [];
    $types = '';
    $args = [];

    if ($q !== '') {
        $where[] = "(name LIKE ? OR username LIKE ? OR email LIKE ? OR CONCAT('USR-', LPAD(user_id, 4, '0')) LIKE ?)";
        $like = '%' . $q . '%';
        $types .= 'ssss';
        array_push($args, $like, $like, $like, $like);
    }
    if (in_array($roleFilter, ['Shop Admin', 'Technician', 'Salesperson'], true)) {
        $where[] = 'role = ?';
        $types .= 's';
        $args[] = $roleFilter;
    }
    if (in_array($statusFilter, ['Active', 'Inactive'], true)) {
        // The column uses a case-insensitive collation, so the index can be used directly
        $where[] = 'user_status = ?';
        $types .= 's';
        $args[] = $statusFilter;
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    try {
        $summaryResult = mysqli_query(
            $link,
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(LOWER(user_status) = 'active'), 0) AS active,
                    COALESCE(SUM(LOWER(user_status) = 'inactive'), 0) AS inactive
             FROM users"
        );
        $summary = mysqli_fetch_assoc($summaryResult) ?: ['total' => 0, 'active' => 0, 'inactive' => 0];

        $stmt = mysqli_prepare($link, "SELECT COUNT(*) AS total FROM users $whereSql");
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$args);
        }
        mysqli_stmt_execute($stmt);
        $total = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['total'];
        mysqli_stmt_close($stmt);

        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;

        $stmt = mysqli_prepare(
            $link,
            "SELECT user_id AS id, name, username, email,
                    role, user_status AS status
             FROM users
             $whereSql
             ORDER BY user_id DESC
             LIMIT ? OFFSET ?"
        );
        $pageTypes = $types . 'ii';
        $pageArgs = array_merge($args, [$perPage, $offset]);
        mysqli_stmt_bind_param($stmt, $pageTypes, ...$pageArgs);
        mysqli_stmt_execute($stmt);
        $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
        mysqli_stmt_close($stmt);

        reply(200, [
            'success' => true,
            'csrf' => $_SESSION['users_csrf'],
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'summary' => $summary,
            'per_page' => $perPage,
            'users' => array_map(function ($user) {
                $user['user_code'] = sprintf('USR-%04d', $user['id']);
                $user['status'] = ucfirst(strtolower($user['status']));
                return $user;
            }, $rows)
        ]);

    } catch (Throwable $e) {
        error_log($e->getMessage());
        reply(500, [
            'success' => false,
            'message' => 'Unable to load users.'
        ]);
    }
}

if ($method !== 'POST') {
    reply(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

if (!hash_equals($_SESSION['users_csrf'], $token)) {
    reply(403, [
        'success' => false,
        'message' => 'Invalid security token. Refresh the page.'
    ]);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    reply(400, [
        'success' => false,
        'message' => 'Invalid request.'
    ]);
}

$action = $input['action'] ?? '';

$id = filter_var(
    $input['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

// Retrieve one user
function getUser($link, $id) {
    $stmt = mysqli_prepare(
        $link,
        "SELECT user_id AS id, name, username, role, user_status AS status
         FROM users
         WHERE user_id = ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);

    return $user ?: null;
}

// Activity Log
if ($action === 'activity') {

    if (!$id) {
        reply(400, [
            'success' => false,
            'message' => 'Invalid user ID.'
        ]);
    }

    $user = getUser($link, $id);

    if (!$user) {
        reply(404, [
            'success' => false,
            'message' => 'User not found.'
        ]);
    }

    try {
        $sql = "
            SELECT
                action,
                reference AS note,
                user_name AS actor,
                log_created_at AS created_at
            FROM activity_log
            WHERE user_name = ? OR reference LIKE CONCAT(?, ':%')
            ORDER BY log_created_at DESC, log_id DESC
            LIMIT 100
        ";

        $stmt = mysqli_prepare($link, $sql);

        mysqli_stmt_bind_param(
            $stmt,
            'ss',
            $user['name'],
            $user['username']
        );

        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);

        $activities = mysqli_fetch_all(
            $result,
            MYSQLI_ASSOC
        );

        mysqli_stmt_close($stmt);

        reply(200, [
            'success' => true,
            'activities' => $activities
        ]);

    } catch (Throwable $e) {

        error_log($e->getMessage());

        reply(500, [
            'success' => false,
            'message' => 'Unable to load Activity Log.'
        ]);
    }
}

// Delete inactive user only
if ($action === 'delete') {

    if (!$id) {
        reply(400, [
            'success' => false,
            'message' => 'Invalid user ID.'
        ]);
    }

    if ((int)$id === (int)$_SESSION['user_id']) {
        reply(403, [
            'success' => false,
            'message' => 'You cannot delete your own account.'
        ]);
    }

    try {
        $user = getUser($link, $id);

        if (!$user) {
            reply(404, [
                'success' => false,
                'message' => 'User not found.'
            ]);
        }

        if (strtolower($user['status']) !== 'inactive') {
            reply(403, [
                'success' => false,
                'message' => 'Only Inactive users can be deleted.'
            ]);
        }

        mysqli_begin_transaction($link);

        logActivity($link, 'DELETE', $user['username'] . ': inactive account deleted');

        $stmt = mysqli_prepare(
            $link,
            "DELETE FROM users
             WHERE user_id = ?
               AND LOWER(user_status) = 'inactive'"
        );

        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);

        $affected = mysqli_stmt_affected_rows($stmt);

        mysqli_stmt_close($stmt);

        if ($affected === 0) {
            mysqli_rollback($link);
            reply(409, [
                'success' => false,
                'message' => 'User could not be deleted.'
            ]);
        }

        mysqli_commit($link);

        reply(200, [
            'success' => true,
            'message' => 'Inactive user deleted successfully.'
        ]);

    } catch (Throwable $e) {

        try {
            mysqli_rollback($link);
        } catch (Throwable $ignored) {
        }

        error_log($e->getMessage());

        reply(409, [
            'success' => false,
            'message' => 'Cannot delete user because related records may exist. Keep the account Inactive instead.'
        ]);
    }
}

// Create / Update
if (!in_array($action, ['create', 'update'], true)) {
    reply(400, [
        'success' => false,
        'message' => 'Invalid action.'
    ]);
}

$name = trim((string)($input['name'] ?? ''));
$username = trim((string)($input['username'] ?? ''));
$email = trim((string)($input['email'] ?? ''));
$password = $input['password'] ?? '';
$role = (string)($input['role'] ?? '');
$status = (string)($input['status'] ?? '');

// Server-side validation with a clear message for the field that is wrong
$fieldError = null;

if (!is_string($password)) {
    $fieldError = ['password', 'Password is not valid.'];
} elseif ($name === '') {
    $fieldError = ['name', 'Name is required.'];
} elseif (strlen($name) > 100) {
    $fieldError = ['name', 'Name must not exceed 100 characters.'];
} elseif ($username === '') {
    $fieldError = ['username', 'Username is required.'];
} elseif (!preg_match('/^[^@\s]+@prism$/i', $username) || strlen($username) > 120) {
    $fieldError = ['username', 'Username must follow the format name@prism.'];
} elseif ($email === '') {
    $fieldError = ['email', 'Email is required.'];
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    $fieldError = ['email', 'Enter a valid email address, for example name@example.com.'];
} elseif (!in_array($role, ['Shop Admin', 'Technician', 'Salesperson'], true)) {
    $fieldError = ['role', 'Select a role: Shop Admin, Technician or Salesperson.'];
} elseif (!in_array($status, ['Active', 'Inactive'], true)) {
    $fieldError = ['status', 'Select an account status.'];
}

if ($fieldError) {
    reply(400, [
        'success' => false,
        'field' => $fieldError[0],
        'message' => $fieldError[1]
    ]);
}

if ($password !== '' && strlen($password) < 8) {
    reply(400, [
        'success' => false,
        'message' => 'Password must contain at least 8 characters.'
    ]);
}

if (strlen($password) > 4096) {
    reply(400, [
        'success' => false,
        'message' => 'Password is too long.'
    ]);
}

try {

    // Create user
    if ($action === 'create') {

        if ($password === '') {
            reply(400, [
                'success' => false,
                'message' => 'Password is required.'
            ]);
        }

        $hash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        mysqli_begin_transaction($link);

        $stmt = mysqli_prepare(
            $link,
            "INSERT INTO users (
                name,
                username,
                email,
                password_hash,
                role,
                user_status,
                user_created_at
            ) VALUES (?, ?, ?, ?, ?, ?, NOW())"
        );

        mysqli_stmt_bind_param(
            $stmt,
            'ssssss',
            $name,
            $username,
            $email,
            $hash,
            $role,
            $status
        );

        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        logActivity($link, 'CREATE', "$username: account created as $role ($status)");

        mysqli_commit($link);

        reply(200, [
            'success' => true,
            'message' => 'User added successfully.'
        ]);
    }

    // Update user
    if (!$id) {
        reply(400, [
            'success' => false,
            'message' => 'Invalid user ID.'
        ]);
    }

    $existing = getUser($link, $id);

    if (!$existing) {
        reply(404, [
            'success' => false,
            'message' => 'User not found.'
        ]);
    }

    if (
        (int)$id === (int)$_SESSION['user_id'] &&
        (
            $role !== $_SESSION['role'] ||
            $status !== 'Active'
        )
    ) {
        reply(403, [
            'success' => false,
            'message' => 'You cannot change your own role or deactivate your account.'
        ]);
    }

    mysqli_begin_transaction($link);

    // Update with new password
    if ($password !== '') {

        $hash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        $stmt = mysqli_prepare(
            $link,
            "UPDATE users
             SET name = ?,
                 username = ?,
                 email = ?,
                 password_hash = ?,
                 role = ?,
                 user_status = ?
             WHERE user_id = ?"
        );

        mysqli_stmt_bind_param(
            $stmt,
            'ssssssi',
            $name,
            $username,
            $email,
            $hash,
            $role,
            $status,
            $id
        );

    } else {

        // Update without changing password
        $stmt = mysqli_prepare(
            $link,
            "UPDATE users
             SET name = ?,
                 username = ?,
                 email = ?,
                 role = ?,
                 user_status = ?
             WHERE user_id = ?"
        );

        mysqli_stmt_bind_param(
            $stmt,
            'sssssi',
            $name,
            $username,
            $email,
            $role,
            $status,
            $id
        );
    }

    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    // Activity log: the change and the administrator who made it
    $oldStatus = ucfirst(strtolower($existing['status']));
    logActivity($link, 'UPDATE', "$username: account details updated");
    if ($role !== $existing['role']) {
        logActivity($link, 'ROLE_CHANGE', "$username: {$existing['role']} -> $role");
    }
    if ($status !== $oldStatus) {
        logActivity($link, $status === 'Inactive' ? 'DEACTIVATE' : 'ACTIVATE', "$username: $oldStatus -> $status");
    }
    if ($password !== '') {
        logActivity($link, 'PASSWORD_RESET', "$username: password reset by the Shop Admin");
    }

    mysqli_commit($link);

    // Keep current session information updated
    if ((int)$id === (int)$_SESSION['user_id']) {
        $_SESSION['name'] = $name;
        $_SESSION['username'] = $username;
    }

    reply(200, [
        'success' => true,
        'message' => 'User updated successfully.'
    ]);

} catch (Throwable $e) {

    try {
        mysqli_rollback($link);
    } catch (Throwable $ignored) {
    }

    error_log($e->getMessage());

    // Duplicate username or email
    if ($e instanceof mysqli_sql_exception && (int)$e->getCode() === 1062) {
        reply(409, [
            'success' => false,
            'message' => 'Unable to save user. Check for duplicate username or email.'
        ]);
    }

    reply(500, [
        'success' => false,
        'message' => 'The change was not saved because the activity log could not be recorded. Please try again.'
    ]);
}
