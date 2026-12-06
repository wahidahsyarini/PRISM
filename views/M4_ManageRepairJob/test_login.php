
<?php
session_start();
require_once __DIR__ . '/../../config.php';

/*
 * Temporary localhost interface testing only.
 * This does NOT authenticate passwords.
 */

$host = $_SERVER['HTTP_HOST'] ?? '';
$hostname = strtolower(explode(':', $host)[0]);

if (!in_array($hostname, ['localhost', '127.0.0.1', '[::1]'], true)) {
    http_response_code(403);
    exit('This test page is only available on localhost.');
}

$error = '';
$users = [];

try {
    $sql = "
        SELECT user_id, name, email, role
        FROM Users
        WHERE user_status = 'active'
        ORDER BY role, name
    ";

    $result = $link->query($sql);
    $users = $result->fetch_all(MYSQLI_ASSOC);
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    exit('Unable to load test users. Please check the database.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedId = filter_input(
        INPUT_POST,
        'user_id',
        FILTER_VALIDATE_INT
    );

    if ($selectedId) {
        $stmt = $link->prepare("
            SELECT user_id, name, email, role
            FROM Users
            WHERE user_id = ?
              AND user_status = 'active'
            LIMIT 1
        ");

        $stmt->bind_param('i', $selectedId);
        $stmt->execute();

        $selectedUser = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $allowedRoles = [
            'shop_admin' => 'repairs_admin.php',
            'salesperson' => 'repairs_salesperson.php',
            'technician' => 'repairs_technician.php'
        ];

        if (
            $selectedUser &&
            isset($allowedRoles[$selectedUser['role']])
        ) {
            session_regenerate_id(true);

            $_SESSION['user_id'] = (int)$selectedUser['user_id'];
            $_SESSION['name'] = $selectedUser['name'];
            $_SESSION['email'] = $selectedUser['email'];
            $_SESSION['role'] = $selectedUser['role'];

            header('Location: ' . $allowedRoles[$selectedUser['role']]);
            exit;
        }
    }

    $error = 'Please select a valid active user.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PRISM - Interface Testing</title>

    <link rel="stylesheet" href="../../css/style.css">

    <style>
        body {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
        }

        .test-box {
            width: 100%;
            max-width: 520px;
            padding: 30px;
            border-radius: 16px;
            background: white;
            box-shadow: 0 12px 40px rgba(0, 0, 0, .08);
        }

        .test-box h1 { margin-top: 20px; }

        .test-box label {
            display: block;
            margin: 18px 0 8px;
        }

        .test-box select { width: 100%; }
        .test-box button { width: 100%; margin-top: 20px; }

        .notice {
            font-size: 13px;
            color: #805b15;
            margin-top: 16px;
        }

        .error {
            color: #b42318;
            margin: 12px 0;
        }
    </style>
</head>
<body>
    <div class="test-box">
        <div class="brand">PRISM</div>

        <h1>Interface Testing</h1>
        <p>Select an existing user account to preview its repair interface.</p>

        <?php if ($error !== ''): ?>
            <p class="error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endif; ?>

        <?php if (!$users): ?>
            <p>No active users found. Add users to the Users table first.</p>
        <?php else: ?>
            <form method="post">
                <label for="user_id">Select User (Name / Email / Role)</label>

                <select class="input" id="user_id" name="user_id" required>
                    <option value="">Select a user</option>

                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int)$u['user_id'] ?>">
                            <?= htmlspecialchars(
                                $u['name'] . ' / ' .
                                $u['email'] . ' / ' .
                                ucwords(str_replace('_', ' ', $u['role'])),
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button class="btn" type="submit">Open Interface</button>
            </form>
        <?php endif; ?>

        <p class="notice">
            Temporary localhost testing only. This page does not verify
            passwords and must not be used as a production login system.
        </p>
    </div>
</body>
</html>
