<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

session_start();

// Check user authentication
if (empty($_SESSION['user_id'])) {
    http_response_code(401);

    echo json_encode([
        'success' => false,
        'message' => 'Not authenticated'
    ]);

    exit;
}

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    require_once __DIR__ . '/../config.php';

    // Updated query based on the new database structure
    $sql = "SELECT user_id, name, username, role, user_status
            FROM users
            WHERE user_id = ?
            LIMIT 1";

    $stmt = mysqli_prepare($link, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        'i',
        $_SESSION['user_id']
    );

    mysqli_stmt_execute($stmt);

    $user = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );

    mysqli_stmt_close($stmt);

    // Validate user account status
    if (
        !$user ||
        strtolower(trim($user['user_status'])) !== 'active'
    ) {
        $_SESSION = [];
        session_destroy();

        http_response_code(401);

        echo json_encode([
            'success' => false,
            'message' => 'Session expired'
        ]);

        exit;
    }

    // Generate initials automatically
    $initials = '';
    $nameParts = preg_split('/\s+/', trim($user['name']));

    foreach ($nameParts as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
    }

    // Profile popup: remember when the user was last active and
    // use the avatar initials the user chose (if any)
    mysqli_query(
        $link,
        "CREATE TABLE IF NOT EXISTS user_profile (
            user_id INT PRIMARY KEY,
            avatar_initials VARCHAR(3) NULL,
            last_active TIMESTAMP NULL
        ) ENGINE=InnoDB"
    );

    $stmt = mysqli_prepare(
        $link,
        "INSERT INTO user_profile (user_id, last_active) VALUES (?, NOW())
         ON DUPLICATE KEY UPDATE last_active = NOW()"
    );
    mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare(
        $link,
        "SELECT avatar_initials FROM user_profile WHERE user_id = ? LIMIT 1"
    );
    mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
    mysqli_stmt_execute($stmt);
    $profile = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!empty($profile['avatar_initials'])) {
        $initials = $profile['avatar_initials'];
    }

    // Update session information
    $_SESSION['role'] = $user['role'];
    $_SESSION['name'] = $user['name'];
    $_SESSION['username'] = $user['username'];

    // Return user session data
    echo json_encode([
        'success' => true,
        'user' => [
            'id' => (int)$user['user_id'],
            'name' => $user['name'],
            'username' => $user['username'],
            'role' => $user['role'],
            'initials' => $initials
        ]
    ]);

} catch (Throwable $e) {
    error_log('PRISM Session Error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Server error. Please try again.'
    ]);
}
