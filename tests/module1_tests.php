<?php
/*
 * PRISM Module 1 (User and Role Management) - test runner.
 *
 * Usage (XAMPP):  C:\xampp\php\php.exe tests\module1_tests.php http://localhost/PRISM/PRISM
 *
 * It adds the test accounts below if they are missing, adds temporary perf accounts so the
 * users table holds 50 records for the performance tests, and removes the temporary
 * accounts again at the end. Results are written to tests/results/results.json.
 *
 *   admin@prism / Admin@1234 (Shop Admin)     tech@prism / Tech@1234 (Technician)
 *   sales@prism / Sales@1234 (Salesperson)    inactive@prism / Inactive@1234 (Technician, inactive)
 */

$base = rtrim($argv[1] ?? 'http://localhost/PRISM/PRISM', '/');
require __DIR__ . '/../config.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

const TARGET_USERS = 50;
$results = [];
$metrics = [];

final class Browser
{
    private string $jar;
    public string $csrf = '';

    public function __construct(private string $base)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'prism');
    }

    public function req(string $method, string $path, $body = null, bool $withToken = false): array
    {
        $ch = curl_init($this->base . $path);
        $headers = [];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        if ($withToken) {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $this->jar,
            CURLOPT_COOKIEFILE     => $this->jar,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 30,
        ]);
        $start = microtime(true);
        $text = (string) curl_exec($ch);
        $time = microtime(true) - $start;
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        return ['status' => $status, 'json' => json_decode(trim($text), true), 'text' => $text, 'time' => $time, 'location' => $location];
    }

    public function login(string $role, string $username, string $password): array
    {
        return $this->req('POST', '/api/login.php', ['role' => $role, 'username' => $username, 'password' => $password]);
    }

    public function loadToken(): void
    {
        $r = $this->req('GET', '/api/users.php');
        $this->csrf = (string) ($r['json']['csrf'] ?? '');
    }
}

function record(string $id, string $quality, string $title, string $expected, string $actual, bool $pass): void
{
    global $results;
    $results[] = compact('id', 'quality', 'title', 'expected', 'actual', 'pass');
    printf("%-6s %-4s %s\n       expected: %s\n       actual:   %s\n", $id, $pass ? 'PASS' : 'FAIL', $title, $expected, $actual);
}

function scalar(mysqli $link, string $sql)
{
    $row = mysqli_fetch_row(mysqli_query($link, $sql));
    return $row[0] ?? null;
}

function ensure_account(mysqli $link, string $name, string $username, string $password, string $role, string $status): void
{
    $stmt = mysqli_prepare($link, 'SELECT user_id FROM users WHERE username = ?');
    mysqli_stmt_bind_param($stmt, 's', $username);
    mysqli_stmt_execute($stmt);
    $exists = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if ($exists) {
        $stmt = mysqli_prepare($link, 'UPDATE users SET name = ?, password_hash = ?, role = ?, user_status = ? WHERE username = ?');
        mysqli_stmt_bind_param($stmt, 'sssss', $name, $hash, $role, $status, $username);
    } else {
        $email = str_replace('@prism', '@capitoltelco.test', $username);
        $stmt = mysqli_prepare($link, 'INSERT INTO users (name, username, email, password_hash, role, user_status) VALUES (?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'ssssss', $name, $username, $email, $hash, $role, $status);
    }
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function user_id(mysqli $link, string $username): int
{
    $stmt = mysqli_prepare($link, 'SELECT user_id FROM users WHERE username = ?');
    mysqli_stmt_bind_param($stmt, 's', $username);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return (int) ($row[0] ?? 0);
}

function cleanup(mysqli $link): void
{
    mysqli_query($link, "DELETE FROM users WHERE username LIKE 'perf%@prism' OR username IN ('hafiz@prism', 'nadia@prism')");
}

echo "PRISM Module 1 test runner   " . date('Y-m-d H:i:s') . "   PHP " . PHP_VERSION . "\nTarget: $base\n";

cleanup($link);
ensure_account($link, 'Balqis Shop Admin', 'admin@prism', 'Admin@1234', 'Shop Admin', 'active');
ensure_account($link, 'Danial Technician', 'tech@prism', 'Tech@1234', 'Technician', 'active');
ensure_account($link, 'Syafiqah Sales', 'sales@prism', 'Sales@1234', 'Salesperson', 'active');
ensure_account($link, 'Irfan Former Staff', 'inactive@prism', 'Inactive@1234', 'Technician', 'inactive');

/* ============================== SECURITY ============================== */
echo "\n--- Security ---\n";
$tech = new Browser($base);
$tech->login('Technician', 'tech@prism', 'Tech@1234');
$sales = new Browser($base);
$sales->login('Salesperson', 'sales@prism', 'Sales@1234');
$admin = new Browser($base);
$admin->login('Shop Admin', 'admin@prism', 'Admin@1234');
$admin->loadToken();
$visitor = new Browser($base);
$before = (int) scalar($link, 'SELECT COUNT(*) FROM users');

$r = $tech->req('GET', '/views/M1_UserRoleManagement/users.php');
record('TS01', 'Security', 'Technician types the Users page address into the browser', 'HTTP 403 Access denied', "HTTP {$r['status']}", $r['status'] === 403);
$r = $sales->req('GET', '/views/M1_UserRoleManagement/users.php');
record('TS02', 'Security', 'Salesperson types the Users page address into the browser', 'HTTP 403 Access denied', "HTTP {$r['status']}", $r['status'] === 403);
$r = $tech->req('GET', '/api/users.php');
record('TS03', 'Security', 'Technician requests the staff list directly from the server', 'HTTP 403 Access denied', "HTTP {$r['status']}", $r['status'] === 403);
$r = $sales->req('POST', '/api/users.php', ['action' => 'create', 'name' => 'Fake Admin', 'username' => 'fake@prism', 'email' => 'fake@capitoltelco.test', 'password' => 'Fake@1234', 'role' => 'Shop Admin', 'status' => 'Active']);
$after = (int) scalar($link, 'SELECT COUNT(*) FROM users');
record('TS04', 'Security', 'Salesperson sends a request to create a Shop Admin account', 'HTTP 403 and no account created', "HTTP {$r['status']}, accounts before $before after $after", $r['status'] === 403 && $before === $after);
$r = $visitor->req('GET', '/views/M1_UserRoleManagement/users.php');
record('TS05', 'Security', 'Visitor who is not logged in opens the Users page', 'Redirect to the login page', "HTTP {$r['status']} to " . ($r['location'] ?: '-'), $r['status'] === 302 && str_contains($r['location'], 'index.php'));
$r = $visitor->req('GET', '/api/users.php');
record('TS06', 'Security', 'Visitor who is not logged in requests the staff list', 'HTTP 401', "HTTP {$r['status']}", $r['status'] === 401);
$r = $admin->req('POST', '/api/users.php', ['action' => 'delete', 'id' => user_id($link, 'inactive@prism')]);
record('TS07', 'Security', 'Shop Admin request sent without the security token (forged request)', 'HTTP 403 and account not deleted', "HTTP {$r['status']}, account " . (user_id($link, 'inactive@prism') ? 'still exists' : 'deleted'), $r['status'] === 403 && user_id($link, 'inactive@prism') > 0);

$b = new Browser($base);
$r = $b->login('Salesperson', 'sales@prism', 'Wrong@9999');
$s = $b->req('GET', '/api/session.php');
record('TS08', 'Security', 'Login with an incorrect password', 'Login refused, no session', "HTTP {$r['status']} \"" . ($r['json']['message'] ?? '') . "\", session HTTP {$s['status']}", $r['status'] === 401 && $s['status'] === 401);
$b = new Browser($base);
$r = $b->login('Technician', 'inactive@prism', 'Inactive@1234');
$s = $b->req('GET', '/api/session.php');
record('TS09', 'Security', 'Former staff with an inactive account logs in with the correct password', 'Login refused, no session', "HTTP {$r['status']} \"" . ($r['json']['message'] ?? '') . "\", session HTTP {$s['status']}", $r['status'] === 401 && $s['status'] === 401);
$b = new Browser($base);
$r = $b->login('Shop Admin', 'tech@prism', 'Tech@1234');
$s = $b->req('GET', '/api/session.php');
record('TS10', 'Security', 'Technician enters the correct password but selects the Shop Admin role', 'Login refused, no session', "HTTP {$r['status']} \"" . ($r['json']['message'] ?? '') . "\", session HTTP {$s['status']}", $r['status'] === 401 && $s['status'] === 401);
$b = new Browser($base);
$r = $b->login('Technician', "' OR '1'='1", "' OR '1'='1");
$s = $b->req('GET', '/api/session.php');
record('TS11', 'Security', 'SQL injection text entered as the username and password', 'Login refused, no session', "HTTP {$r['status']}, session HTTP {$s['status']}", in_array($r['status'], [400, 401], true) && $s['status'] === 401);
$plain = (int) scalar($link, "SELECT COUNT(*) FROM users WHERE password_hash NOT LIKE '\$2y\$%' OR CHAR_LENGTH(password_hash) < 60");
record('TS12', 'Security', 'Passwords in the users table are inspected', 'Every password stored as a bcrypt hash, 0 in plain text', "$plain plain-text passwords", $plain === 0);
$b = new Browser($base);
$b->login('Technician', 'tech@prism', 'Tech@1234');
$b->req('POST', '/api/logout.php');
$s = $b->req('GET', '/api/session.php');
record('TS13', 'Security', 'The old session is used again after logging out', 'HTTP 401, session no longer valid', "session HTTP {$s['status']}", $s['status'] === 401);
$r = $admin->req('POST', '/api/users.php', ['action' => 'delete', 'id' => user_id($link, 'admin@prism')], true);
record('TS14', 'Security', 'Shop Admin tries to delete their own account', 'HTTP 403, account kept', "HTTP {$r['status']} \"" . ($r['json']['message'] ?? '') . '"', $r['status'] === 403 && user_id($link, 'admin@prism') > 0);

// Activity log: account changes are recorded with the administrator, the account, the action and the time
$target = user_id($link, 'sales@prism');
$logBefore = (int) scalar($link, 'SELECT COUNT(*) FROM activity_log');
$r = $admin->req('POST', '/api/users.php', ['action' => 'update', 'id' => $target, 'name' => 'Syafiqah Sales', 'username' => 'sales@prism', 'email' => 'sales@capitoltelco.test', 'password' => '', 'role' => 'Salesperson', 'status' => 'Inactive'], true);
$row = mysqli_fetch_assoc(mysqli_query($link, "SELECT user_name, action, reference, log_created_at FROM activity_log WHERE action = 'DEACTIVATE' AND reference LIKE 'sales@prism:%' ORDER BY log_id DESC LIMIT 1"));
record('TS15', 'Security', 'Shop Admin deactivates the account of a resigned Salesperson', 'Status changed and a DEACTIVATE record with the administrator, account and time is saved', "HTTP {$r['status']}, log: " . ($row ? "{$row['action']} by {$row['user_name']}, \"{$row['reference']}\", {$row['log_created_at']}" : 'none'), $r['status'] === 200 && $row && $row['user_name'] === 'Balqis Shop Admin');
$r = $admin->req('POST', '/api/users.php', ['action' => 'update', 'id' => $target, 'name' => 'Syafiqah Sales', 'username' => 'sales@prism', 'email' => 'sales@capitoltelco.test', 'password' => '', 'role' => 'Technician', 'status' => 'Active'], true);
$row = mysqli_fetch_assoc(mysqli_query($link, "SELECT user_name, action, reference FROM activity_log WHERE action = 'ROLE_CHANGE' AND reference LIKE 'sales@prism:%' ORDER BY log_id DESC LIMIT 1"));
record('TS16', 'Security', 'Shop Admin changes the role of an account from Salesperson to Technician', 'A ROLE_CHANGE record with the administrator and the old and new role is saved', "HTTP {$r['status']}, log: " . ($row ? "{$row['action']} by {$row['user_name']}, \"{$row['reference']}\"" : 'none'), $r['status'] === 200 && $row && str_contains($row['reference'], 'Salesperson -> Technician'));
$admin->req('POST', '/api/users.php', ['action' => 'update', 'id' => $target, 'name' => 'Syafiqah Sales', 'username' => 'sales@prism', 'email' => 'sales@capitoltelco.test', 'password' => '', 'role' => 'Salesperson', 'status' => 'Active'], true);
$r = $admin->req('POST', '/api/users.php', ['action' => 'activity', 'id' => $target], true);
$acts = array_map(fn($a) => $a['action'] . ' by ' . $a['actor'], $r['json']['activities'] ?? []);
record('TS17', 'Security', 'Shop Admin opens the activity log of the account', 'The deactivation and role change are listed with the administrator and time', "HTTP {$r['status']}, " . count($acts) . ' entries: ' . implode(', ', array_slice(array_unique($acts), 0, 5)), $r['status'] === 200 && in_array('DEACTIVATE by Balqis Shop Admin', $acts, true) && in_array('ROLE_CHANGE by Balqis Shop Admin', $acts, true));

// Transactional consistency: if the log cannot be written, the change is rolled back
mysqli_query($link, 'RENAME TABLE activity_log TO activity_log_off');
$r = $admin->req('POST', '/api/users.php', ['action' => 'update', 'id' => $target, 'name' => 'Syafiqah Sales', 'username' => 'sales@prism', 'email' => 'sales@capitoltelco.test', 'password' => '', 'role' => 'Salesperson', 'status' => 'Inactive'], true);
mysqli_query($link, 'RENAME TABLE activity_log_off TO activity_log');
$statusNow = ucfirst(strtolower((string) scalar($link, "SELECT user_status FROM users WHERE username = 'sales@prism'")));
record('TS18', 'Security', 'The activity log cannot be written while the Shop Admin deactivates an account', 'The change is refused and the account stays Active (rolled back)', "HTTP {$r['status']}, status $statusNow", $r['status'] >= 400 && $statusNow === 'Active');

$sec = array_filter($results, fn($x) => $x['quality'] === 'Security');
$metrics['security'] = ['passed' => count(array_filter($sec, fn($x) => $x['pass'])), 'total' => count($sec)];

/* ============================== USABILITY ============================== */
echo "\n--- Usability ---\n";
$valid = ['action' => 'create', 'name' => 'Hafiz Technician', 'username' => 'hafiz@prism', 'email' => 'hafiz@capitoltelco.test', 'password' => 'Hafiz@1234', 'role' => 'Technician', 'status' => 'Active'];
$r = $admin->req('POST', '/api/users.php', $valid, true);
record('TU02', 'Usability', 'Shop Admin adds a valid Technician account', 'HTTP 200 with a success message', "HTTP {$r['status']} \"" . ($r['json']['message'] ?? '') . '"', $r['status'] === 200 && ($r['json']['success'] ?? false));
$b = new Browser($base);
$r = $b->login('Technician', 'hafiz@prism', 'Hafiz@1234');
record('TU03', 'Usability', 'The new Technician logs in straight away', 'Login successful', "HTTP {$r['status']} \"" . ($r['json']['message'] ?? '') . '"', $r['status'] === 200);
$bad = function (array $change) use ($valid) { return array_merge($valid, ['username' => 'nadia@prism', 'email' => 'nadia@capitoltelco.test', 'name' => 'Nadia Sales'], $change); };
$r = $admin->req('POST', '/api/users.php', $bad(['name' => '', 'email' => '']), true);
record('TU04', 'Usability', 'The Name and Email fields are left empty and the form is saved', 'Account refused with a message, no account created', "HTTP {$r['status']} \"" . ($r['json']['message'] ?? '') . '"', $r['status'] >= 400 && !user_id($link, 'nadia@prism'));
$r = $admin->req('POST', '/api/users.php', $bad(['email' => 'nadia.capitoltelco']), true);
record('TU05', 'Usability', 'An email address without @ is entered', 'Account refused with a message', "HTTP {$r['status']} \"" . ($r['json']['message'] ?? '') . '"', $r['status'] >= 400 && !user_id($link, 'nadia@prism'));
$r = $admin->req('POST', '/api/users.php', $bad(['username' => 'nadia']), true);
record('TU06', 'Usability', 'A username that does not follow the name@prism format is entered', 'Account refused with a message that explains the format', "HTTP {$r['status']} \"" . ($r['json']['message'] ?? '') . '"', $r['status'] >= 400 && !user_id($link, 'nadia'));
$r = $admin->req('POST', '/api/users.php', $bad(['password' => 'abc12']), true);
record('TU07', 'Usability', 'A password shorter than eight characters is entered', 'Account refused with a message on the minimum length', "HTTP {$r['status']} \"" . ($r['json']['message'] ?? '') . '"', $r['status'] >= 400 && !user_id($link, 'nadia@prism'));
$r = $admin->req('POST', '/api/users.php', $bad(['username' => 'tech@prism']), true);
$count = (int) scalar($link, "SELECT COUNT(*) FROM users WHERE username = 'tech@prism'");
record('TU08', 'Usability', 'A username that is already used by another account is entered', 'Account refused with a message, no duplicate created', "HTTP {$r['status']} \"" . ($r['json']['message'] ?? '') . "\", accounts with that username: $count", $r['status'] >= 400 && $count === 1);
$hafiz = user_id($link, 'hafiz@prism');
$r = $admin->req('POST', '/api/users.php', array_merge($valid, ['action' => 'update', 'id' => $hafiz, 'password' => '', 'status' => 'Inactive']), true);
$b = new Browser($base);
$r2 = $b->login('Technician', 'hafiz@prism', 'Hafiz@1234');
record('TU10', 'Usability', 'Shop Admin confirms the change of status to Inactive', 'Status saved, the user can no longer log in', "update HTTP {$r['status']}, login HTTP {$r2['status']}", $r['status'] === 200 && $r2['status'] === 401);
$p = new Browser($base);
$p->login('Technician', 'tech@prism', 'Tech@1234');
$g = $p->req('GET', '/api/profile.php');
$p->csrf = (string) ($g['json']['csrf'] ?? '');
$r = $p->req('POST', '/api/profile.php', ['name' => 'Danial Tan', 'initials' => 'DT', 'new_password' => '', 'confirm_password' => '', 'current_password' => ''], true);
$s = $p->req('GET', '/api/session.php');
record('TU13', 'Usability', 'Technician changes the display name and avatar initials in the Profile window', 'Saved, the top bar shows Danial Tan and DT', "HTTP {$r['status']}, top bar " . ($s['json']['user']['name'] ?? '-') . ' / ' . ($s['json']['user']['initials'] ?? '-'), $r['status'] === 200 && ($s['json']['user']['name'] ?? '') === 'Danial Tan' && ($s['json']['user']['initials'] ?? '') === 'DT');
$p->req('POST', '/api/profile.php', ['name' => 'Danial Technician', 'initials' => '', 'new_password' => '', 'confirm_password' => '', 'current_password' => ''], true);

/* ============================ PERFORMANCE ============================ */
echo "\n--- Performance efficiency ---\n";
$current = (int) scalar($link, 'SELECT COUNT(*) FROM users');
$hash = password_hash('Perf@1234', PASSWORD_DEFAULT);
for ($i = 1; $current < TARGET_USERS; $i++, $current++) {
    $u = sprintf('perf%02d@prism', $i);
    $n = 'Performance User ' . chr(64 + (($i - 1) % 26) + 1);
    $e = sprintf('perf%02d@capitoltelco.test', $i);
    $role = ['Technician', 'Salesperson'][$i % 2];
    $st = $i % 10 === 0 ? 'inactive' : 'active';
    $stmt = mysqli_prepare($link, 'INSERT INTO users (name, username, email, password_hash, role, user_status) VALUES (?, ?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'ssssss', $n, $u, $e, $hash, $role, $st);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}
$total = (int) scalar($link, 'SELECT COUNT(*) FROM users');
echo "Users in database: $total\n";

function stats(array $t): array
{
    sort($t);
    $n = count($t);
    return ['n' => $n, 'avg' => array_sum($t) / $n, 'p95' => $t[(int) ceil(0.95 * $n) - 1], 'max' => max($t), 'min' => min($t), 'within3s' => count(array_filter($t, fn($x) => $x <= 3.0))];
}

$times = [];
$ok = 0;
for ($i = 0; $i < 100; $i++) {
    $b = new Browser($base);
    $r = $b->login('Technician', 'tech@prism', 'Tech@1234');
    $times[] = $r['time'];
    $ok += $r['status'] === 200 ? 1 : 0;
}
$L = stats($times) + ['success' => $ok];
$metrics['login'] = $L;
record('TP01', 'Performance', "100 logins one after another with $total user records", 'At least 95 percent within 3 seconds', sprintf('%d of 100 within 3 s (%.0f%%), %d succeeded, mean %.1f ms, 95th percentile %.1f ms, slowest %.1f ms', $L['within3s'], $L['within3s'], $ok, $L['avg'] * 1000, $L['p95'] * 1000, $L['max'] * 1000), $L['within3s'] >= 95 && $ok === 100);

$times = [];
$rows = 0;
for ($i = 0; $i < 100; $i++) {
    $r = $admin->req('GET', '/api/users.php');
    $times[] = $r['time'];
    $rows = count($r['json']['users'] ?? []);
    $listTotal = (int) ($r['json']['total'] ?? 0);
    $listPages = (int) ($r['json']['pages'] ?? 0);
}
$U = stats($times) + ['rows' => $rows, 'total' => $listTotal, 'pages' => $listPages];
$metrics['user_list'] = $U;
record('TP02', 'Performance', "Shop Admin opens the staff list 100 times with $total user records", 'At least 95 percent within 3 seconds, no more than 20 records per page', sprintf('%d of 100 within 3 s, %d records on page 1 of %d (%d users), mean %.1f ms, 95th percentile %.1f ms, slowest %.1f ms', $U['within3s'], $rows, $listPages, $listTotal, $U['avg'] * 1000, $U['p95'] * 1000, $U['max'] * 1000), $U['within3s'] >= 95 && $rows <= 20 && $rows > 0);

$mh = curl_multi_init();
$handles = [];
for ($i = 0; $i < 10; $i++) {
    $ch = curl_init($base . '/api/login.php');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['role' => 'Technician', 'username' => 'tech@prism', 'password' => 'Tech@1234']),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
    ]);
    curl_multi_add_handle($mh, $ch);
    $handles[] = $ch;
}
$wall = microtime(true);
do {
    curl_multi_exec($mh, $running);
    curl_multi_select($mh);
} while ($running > 0);
$wall = microtime(true) - $wall;
$ct = [];
$cok = 0;
$errors = 0;
foreach ($handles as $ch) {
    $ct[] = curl_getinfo($ch, CURLINFO_TOTAL_TIME);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $cok += $code === 200 ? 1 : 0;
    $errors += $code >= 500 ? 1 : 0;
    curl_multi_remove_handle($mh, $ch);
    curl_close($ch);
}
curl_multi_close($mh);
$C = stats($ct) + ['success' => $cok, 'server_errors' => $errors, 'wall' => $wall];
$metrics['concurrent'] = $C;
record('TP03', 'Performance', '10 staff log in at the same moment', 'All 10 succeed within 3 seconds, no server error', sprintf('%d of 10 succeeded, %d within 3 s, slowest %.1f ms, %d server errors', $cok, $C['within3s'], $C['max'] * 1000, $errors), $cok === 10 && $C['within3s'] === 10 && $errors === 0);

// Database query analysis (EXPLAIN): the login and the staff list use indexes
$e1 = mysqli_fetch_assoc(mysqli_query($link, "EXPLAIN SELECT user_id, name, username, email, password_hash, role, user_status FROM users WHERE username = 'tech@prism' LIMIT 1"));
$e2 = mysqli_fetch_assoc(mysqli_query($link, "EXPLAIN SELECT user_id FROM users WHERE role = 'Technician' AND user_status = 'Active' ORDER BY user_id DESC LIMIT 20 OFFSET 0"));
$metrics['explain'] = ['login' => $e1, 'list' => $e2];
record('TP04', 'Performance', 'The login query and the filtered staff list query are analysed with EXPLAIN', 'Login reads 1 row through the username index, the staff list uses the role and status index', sprintf('login: type %s, key %s, rows %s; staff list: type %s, key %s, rows %s', $e1['type'], $e1['key'], $e1['rows'], $e2['type'], $e2['key'] ?? 'none', $e2['rows']), $e1['key'] === 'username' && (int) $e1['rows'] === 1 && ($e2['key'] ?? '') === 'idx_users_role_status');

cleanup($link);

$dir = __DIR__ . '/results';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}
file_put_contents($dir . '/results.json', json_encode(['run' => date('Y-m-d H:i:s'), 'php' => PHP_VERSION, 'results' => $results, 'metrics' => $metrics], JSON_PRETTY_PRINT));

$passed = count(array_filter($results, fn($x) => $x['pass']));
printf("\nSecurity test pass rate: %d / %d = %.0f%%\n", $metrics['security']['passed'], $metrics['security']['total'], 100 * $metrics['security']['passed'] / $metrics['security']['total']);
printf("Logins within 3 seconds: %d / %d = %.0f%%\n", $L['within3s'], $L['n'], 100 * $L['within3s'] / $L['n']);
printf("OVERALL %d / %d passed\n", $passed, count($results));
