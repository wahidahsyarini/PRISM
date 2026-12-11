
<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

session_start();

function respond(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    respond(415, [
        'success' => false,
        'message' => 'JSON required.'
    ]);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    respond(400, [
        'success' => false,
        'message' => 'Invalid request.'
    ]);
}

$role = trim((string)($input['role'] ?? ''));
$username = trim((string)($input['username'] ?? ''));
$password = $input['password'] ?? '';

if (
    $role === '' ||
    $username === '' ||
    !is_string($password) ||
    $password === ''
) {
    respond(400, [
        'success' => false,
        'message' => 'Role, username and password are required.'
    ]);
}

if (strlen($username) > 120 || strlen($password) > 4096) {
    respond(400, [
        'success' => false,
        'message' => 'Invalid credentials.'
    ]);
}

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    require_once __DIR__ . '/../config.php';

    // Updated query based on the new database
    $sql = "SELECT user_id, name, username, email,
                   password_hash, role, user_status
            FROM users
            WHERE username = ?
            LIMIT 1";

    $stmt = mysqli_prepare($link, $sql);

    mysqli_stmt_bind_param($stmt, 's', $username);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);

    // Validate username, password and account status
    if (
        !$user ||
        !password_verify($password, $user['password_hash']) ||
        strtolower(trim($user['user_status'])) !== 'active'
    ) {
        respond(401, [
            'success' => false,
            'message' => 'Invalid username or password.'
        ]);
    }

    // Validate selected role
    if ($user['role'] !== $role) {
        respond(401, [
            'success' => false,
            'message' => 'Invalid login credentials.'
        ]);
    }

    // Generate initials from user's name
    $initials = '';
    $nameParts = preg_split('/\s+/', trim($user['name']));

    foreach ($nameParts as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
    }

    // Create user session
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int)$user['user_id'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['name'] = $user['name'];
    $_SESSION['username'] = $user['username'];
    // Keep the same signed-in user available to the inventory and module pages.
    $_SESSION['inventory_user'] = [
        'id' => (int)$user['user_id'],
        'name' => $user['name'],
        'username' => $user['username'],
        'role' => $user['role']
    ];

    // Activity log: successful login
    $stmt = mysqli_prepare(
        $link,
        "INSERT INTO activity_log (user_name, role, action, reference) VALUES (?, ?, 'LOGIN', ?)"
    );
    $reference = $user['username'] . ': logged in as ' . $user['role'];
    mysqli_stmt_bind_param($stmt, 'sss', $user['name'], $user['role'], $reference);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    respond(200, [
        'success' => true,
        'message' => 'Login successful.',
        'user' => [
            'id' => (int)$user['user_id'],
            'name' => $user['name'],
            'username' => $user['username'],
            'role' => $user['role'],
            'initials' => $initials
        ]
    ]);

} catch (Throwable $e) {
    error_log('PRISM Login Error: ' . $e->getMessage());

    respond(500, [
        'success' => false,
        'message' => 'Server error. Please try again.'
    ]);
}
