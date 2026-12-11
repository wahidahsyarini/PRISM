<?php
/*
 * Profile popup API (every role).
 * GET  api/profile.php  -> own profile (role, status, last active, permissions, initials)
 * POST api/profile.php  -> save display name, avatar initials and (optionally) a new password
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

session_start();

function reply($status, $data) {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if (empty($_SESSION['user_id'])) {
    reply(401, ['success' => false, 'message' => 'Please log in.']);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . '/../config.php';

$userId = (int) $_SESSION['user_id'];

if (empty($_SESSION['profile_csrf'])) {
    $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));
}

// Short description of what each role may do
const ROLE_PERMISSIONS = [
    'Shop Admin'  => 'Manage staff accounts, repairs, stock, suppliers and purchase orders',
    'Technician'  => 'View stock and purchase orders, update assigned repairs',
    'Salesperson' => 'View stock and manage customer repairs',
];

// Small table for the avatar initials and last active time (created once)
mysqli_query(
    $link,
    "CREATE TABLE IF NOT EXISTS user_profile (
        user_id INT PRIMARY KEY,
        avatar_initials VARCHAR(3) NULL,
        last_active TIMESTAMP NULL
    ) ENGINE=InnoDB"
);

function makeInitials($name) {
    $initials = '';
    foreach (array_slice(preg_split('/\s+/', trim($name)), 0, 2) as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
    }
    return $initials;
}

function loadProfile($link, $userId) {
    $stmt = mysqli_prepare(
        $link,
        "SELECT u.user_id, u.name, u.username, u.role, u.user_status,
                p.avatar_initials, p.last_active
         FROM users u
         LEFT JOIN user_profile p ON p.user_id = u.user_id
         WHERE u.user_id = ?
         LIMIT 1"
    );
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    return [
        'name'        => $row['name'],
        'username'    => $row['username'],
        'role'        => $row['role'],
        'status'      => ucfirst(strtolower($row['user_status'])),
        'initials'    => $row['avatar_initials'] ?: makeInitials($row['name']),
        'last_active' => $row['last_active'],
        'permissions' => ROLE_PERMISSIONS[$row['role']] ?? 'No permissions assigned',
    ];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    // Read own profile
    if ($method === 'GET') {
        $profile = loadProfile($link, $userId);
        if (!$profile) {
            reply(404, ['success' => false, 'message' => 'User not found.']);
        }
        reply(200, ['success' => true, 'csrf' => $_SESSION['profile_csrf'], 'profile' => $profile]);
    }

    if ($method !== 'POST') {
        reply(405, ['success' => false, 'message' => 'Method not allowed.']);
    }

    // Block forged requests from other websites
    if (!hash_equals($_SESSION['profile_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        reply(403, ['success' => false, 'message' => 'Security token expired. Please refresh the page.']);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        reply(400, ['success' => false, 'message' => 'Invalid request.']);
    }

    $name     = trim((string) ($input['name'] ?? ''));
    $initials = strtoupper(trim((string) ($input['initials'] ?? '')));
    $new      = (string) ($input['new_password'] ?? '');
    $confirm  = (string) ($input['confirm_password'] ?? '');
    $current  = (string) ($input['current_password'] ?? '');
    $errors   = [];

    if ($name === '') {
        $errors['name'] = 'Enter your display name.';
    } elseif (mb_strlen($name) > 100) {
        $errors['name'] = 'Display name must not exceed 100 characters.';
    } elseif (!preg_match("/^[\p{L} .'\-@\/]+$/u", $name)) {
        $errors['name'] = "Display name may contain letters, spaces and . ' - @ / only.";
    }

    if ($initials !== '' && !preg_match('/^[A-Z]{1,3}$/', $initials)) {
        $errors['initials'] = 'Avatar initials must be 1 to 3 letters.';
    }

    $changePassword = $new !== '';
    if ($changePassword) {
        if (strlen($new) < 8) {
            $errors['new_password'] = 'New password must contain at least 8 characters.';
        }
        if ($confirm !== $new) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }
        if ($current === '') {
            $errors['current_password'] = 'Enter your current password to change it.';
        }
    } elseif ($confirm !== '') {
        $errors['new_password'] = 'Enter the new password in Reset Password.';
    }

    if ($errors) {
        reply(422, ['success' => false, 'message' => 'Please correct the highlighted fields.', 'errors' => $errors]);
    }

    // The current password must be correct before a new one is saved
    if ($changePassword) {
        $stmt = mysqli_prepare($link, 'SELECT password_hash FROM users WHERE user_id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$row || !password_verify($current, $row['password_hash'])) {
            reply(422, [
                'success' => false,
                'message' => 'Please correct the highlighted fields.',
                'errors'  => ['current_password' => 'Current password is incorrect.'],
            ]);
        }
    }

    mysqli_begin_transaction($link);

    $stmt = mysqli_prepare($link, 'UPDATE users SET name = ? WHERE user_id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $name, $userId);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $storedInitials = $initials === '' ? null : $initials;
    $stmt = mysqli_prepare(
        $link,
        'INSERT INTO user_profile (user_id, avatar_initials) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE avatar_initials = VALUES(avatar_initials)'
    );
    mysqli_stmt_bind_param($stmt, 'is', $userId, $storedInitials);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if ($changePassword) {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($link, 'UPDATE users SET password_hash = ? WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'si', $hash, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    // Record the user's own changes in the activity log
    $logStmt = mysqli_prepare($link, 'INSERT INTO activity_log (user_name, role, action, reference) VALUES (?, ?, ?, ?)');
    $logAction = 'PROFILE_UPDATE';
    $logRef = $_SESSION['username'] . ': updated own profile (name ' . $name . ', initials ' . ($storedInitials ?? '-') . ')';
    mysqli_stmt_bind_param($logStmt, 'ssss', $name, $_SESSION['role'], $logAction, $logRef);
    mysqli_stmt_execute($logStmt);
    if ($changePassword) {
        $logAction = 'PASSWORD_CHANGE';
        $logRef = $_SESSION['username'] . ': changed own password';
        mysqli_stmt_execute($logStmt);
    }
    mysqli_stmt_close($logStmt);

    mysqli_commit($link);

    $_SESSION['name'] = $name;

    reply(200, [
        'success' => true,
        'message' => $changePassword ? 'Profile and password saved.' : 'Profile saved.',
        'profile' => loadProfile($link, $userId),
    ]);

} catch (Throwable $e) {
    try { mysqli_rollback($link); } catch (Throwable $ignored) {}
    error_log('PRISM Profile Error: ' . $e->getMessage());
    reply(500, ['success' => false, 'message' => 'Unable to save your profile. No changes were saved.']);
}
