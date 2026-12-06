<?php
session_start();
require_once __DIR__ . '/../../config.php'; // MySQLi connection: $link
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

const STATUS_LABEL = ['pending' => 'Pending', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'collected' => 'Collected'];

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// prepare + bind + execute in one call
function run(mysqli $link, string $sql, string $types = '', ...$params): mysqli_stmt {
    $stmt = $link->prepare($sql);
    if ($types) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt;
}

// flash message, then reload the page
function back(string $type, string $msg): void {
    $_SESSION['flash'] = [$type, $msg];
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

/* ---------- Access: salesperson only ---------- */
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'salesperson') {
    http_response_code(403);
    exit('Access denied. Please log in with a salesperson account.');
}
$userName = $_SESSION['name'] ?? '';

/* ---------- Actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // New job: user_id stays NULL (unassigned) until a technician accepts it
    if ($action === 'add') {
        $name  = trim($_POST['customer_name'] ?? '');
        $phone = trim($_POST['customer_phone'] ?? '');
        $model = trim($_POST['phone_model'] ?? '');
        $imei  = trim($_POST['imei'] ?? '');
        $comp  = trim($_POST['complaint'] ?? '');

        if ($name === '' || $phone === '' || $model === '' || $comp === '') {
            back('err', 'Please fill in customer name, phone number, phone model and complaint.');
        }
        run($link, "INSERT INTO repairs (user_id, customer_name, customer_phone, phone_model, imei, complaint)
                    VALUES (NULL, ?, ?, ?, ?, ?)",
            'sssss', $name, $phone, $model, $imei !== '' ? $imei : null, $comp);
        back('ok', 'Repair job RPR-' . $link->insert_id . ' added.');
    }

    // Customer collects the phone
    if ($action === 'collect') {
        $changed = run($link, "UPDATE repairs SET repair_status = 'collected'
                               WHERE repair_id = ? AND repair_status = 'completed'",
                       'i', (int)($_POST['repair_id'] ?? 0))->affected_rows;
        back($changed ? 'ok' : 'err', $changed ? 'Collection confirmed.' : 'Job is not ready for collection.');
    }
}

/* ---------- Data ---------- */
$q      = trim($_GET['q'] ?? '');
$tech   = $_GET['tech'] ?? '';
$status = $_GET['status'] ?? '';

$sql   = "SELECT r.*, u.name AS tech_name FROM repairs r LEFT JOIN Users u ON u.user_id = r.user_id WHERE 1 = 1";
$types = '';
$args  = [];

if ($q !== '') {
    $sql  .= " AND (CONCAT('RPR-', r.repair_id) LIKE ? OR r.customer_name LIKE ? OR r.phone_model LIKE ? OR r.imei LIKE ?)";
    $types .= 'ssss';
    array_push($args, ...array_fill(0, 4, "%$q%"));
}
if ($tech !== '') {
    $sql  .= " AND r.user_id = ?";
    $types .= 'i';
    $args[] = (int)$tech;
}
if (isset(STATUS_LABEL[$status])) {
    $sql  .= " AND r.repair_status = ?";
    $types .= 's';
    $args[] = $status;
}
$rows = run($link, $sql . " ORDER BY r.repair_id DESC", $types, ...$args)->get_result()->fetch_all(MYSQLI_ASSOC);

$technicians = run($link, "SELECT user_id, name FROM Users WHERE role = 'technician' ORDER BY name")
               ->get_result()->fetch_all(MYSQLI_ASSOC);

// Parts used per job
$used = [];
$res = run($link, "SELECT rp.repair_id, p.parts_name AS name, rp.quantity_used AS qty
                   FROM repair_part rp JOIN parts p ON p.parts_id = rp.parts_id")->get_result();
foreach ($res as $r) $used[$r['repair_id']][] = ['name' => $r['name'], 'qty' => $r['qty']];

// Data for the Details popup
$jobs = [];
foreach ($rows as $r) {
    $jobs[$r['repair_id']] = [
        'code'   => 'RPR-' . $r['repair_id'],
        'diag'   => $r['repair_diagnosis'],
        'notes'  => $r['repair_notes'],
        'status' => $r['repair_status'],
        'parts'  => $used[$r['repair_id']] ?? [],
    ];
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$pill  = ['pending' => 'warn', 'in_progress' => 'blue', 'completed' => 'ok'];
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Repairs - PRISM</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../../css/style.css">
    <link rel="stylesheet" href="../../css/repair-job.css">
</head>
<body class="role-sales">
<div class="shell">
    <aside class="side">
        <div class="brand"><span class="mark">P</span>PRISM</div>
        <div class="session" style="margin:22px 0 14px">
            <p class="eyebrow">Workspace</p>
            <b style="color:#fff">Salesperson</b>
        </div>
        <nav id="nav-list">
            <a class="nav" href="dashboard.php">Dashboard</a>
            <a class="nav" href="inventory.php">Inventory</a>
            <a class="nav active" href="repairs_salesperson.php">Repairs</a>
        </nav>
    </aside>

    <main class="main">
        <div class="top">
            <div>
                <p class="eyebrow">Repair Operations</p>
                <h1 style="margin:2px 0 0">Repairs</h1>
            </div>
            <div class="muted"><?= h($userName) ?> &middot; <a href="logout.php">Logout</a></div>
        </div>

        <?php if ($flash): ?>
            <div class="flash <?= $flash[0] === 'ok' ? '' : 'bad' ?>"><?= h($flash[1]) ?></div>
        <?php endif; ?>

        <div class="card">
            <form method="get" class="grid-form" style="margin-bottom:14px">
                <label>Search
                    <input class="input" name="q" placeholder="Job ID, customer, phone model or IMEI" value="<?= h($q) ?>">
                </label>
                <label>Technician
                    <select class="input" name="tech">
                        <option value="">All technicians</option>
                        <?php foreach ($technicians as $t): ?>
                            <option value="<?= (int)$t['user_id'] ?>" <?= $tech == $t['user_id'] ? 'selected' : '' ?>><?= h($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Status
                    <select class="input" name="status">
                        <option value="">All statuses</option>
                        <?php foreach (STATUS_LABEL as $key => $label): ?>
                            <option value="<?= $key ?>" <?= $status === $key ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="form-end row-actions">
                    <button class="btn secondary">Filter</button>
                    <button type="button" class="btn" onclick="$id('addJob').showModal()">+ Add Repair Job</button>
                </div>
            </form>

            <div class="table-wrap">
                <table>
                    <tr>
                        <th>Job ID</th><th>Customer Name</th><th>Phone Number</th><th>Phone Model</th><th>IMEI</th>
                        <th>Complaint</th><th>Assigned Technician</th><th>Status</th><th class="r">Actions</th>
                    </tr>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><b class="mono">RPR-<?= (int)$r['repair_id'] ?></b></td>
                            <td><?= h($r['customer_name']) ?></td>
                            <td><?= h($r['customer_phone']) ?></td>
                            <td><?= h($r['phone_model']) ?></td>
                            <td class="mono"><?= h($r['imei']) ?></td>
                            <td><?= h($r['complaint']) ?></td>
                            <td><?= $r['tech_name'] ? h($r['tech_name']) : '<span class="muted">Unassigned</span>' ?></td>
                            <td><span class="pill <?= $pill[$r['repair_status']] ?? '' ?>"><?= h(STATUS_LABEL[$r['repair_status']] ?? $r['repair_status']) ?></span></td>
                            <td class="r"><button type="button" class="btn secondary sm" onclick="showJob(<?= (int)$r['repair_id'] ?>)">Details</button></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?>
                        <tr><td colspan="9" class="muted center">No repair jobs found.</td></tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </main>
</div>

<!-- Add repair job -->
<dialog id="addJob" class="modal">
    <form method="post">
        <input type="hidden" name="action" value="add">

        <div class="modal-head">
            <h3>Add Repair Job</h3>
            <button type="button" class="x" onclick="$id('addJob').close()">&times;</button>
        </div>

        <div class="modal-body">
            <div class="grid-form" style="grid-template-columns:1fr">
                <label>Customer Name<input class="input" name="customer_name" maxlength="100" required></label>
                <label>Phone Number<input class="input" name="customer_phone" maxlength="20" required></label>
                <label>Phone Model<input class="input" name="phone_model" maxlength="100" required></label>
                <label>IMEI<input class="input" name="imei" maxlength="20"></label>
                <label>Complaint<textarea class="input" name="complaint" rows="3" required></textarea></label>
                <div class="flash" style="margin:0">New jobs are added to the shared Available Repair Jobs list for technicians.</div>
                <label>Status<input class="input" value="Pending" disabled></label>
            </div>
        </div>

        <div class="modal-foot">
            <button type="button" class="btn secondary" onclick="$id('addJob').close()">Cancel</button>
            <button class="btn">Save Job</button>
        </div>
    </form>
</dialog>

<!-- Read-only details -->
<dialog id="detail" class="modal">
    <div class="modal-head">
        <h3 id="dTitle"></h3>
        <button type="button" class="x" onclick="$id('detail').close()">&times;</button>
    </div>
    <div class="modal-body">
        <h4>Diagnosis</h4><p id="dDiag"></p>
        <h4>Repair Notes</h4><p id="dNotes"></p>
        <h4>Required Parts</h4><ul class="parts" id="dParts"></ul>
    </div>
    <form method="post" class="modal-foot">
        <input type="hidden" name="action" value="collect">
        <input type="hidden" name="repair_id" id="dId">
        <button type="button" class="btn secondary" onclick="$id('detail').close()">Close</button>
        <button class="btn" id="dCollect">Confirm collection</button>
    </form>
</dialog>

<script>
const $id  = x => document.getElementById(x);
const JOBS = <?= json_encode($jobs ?: new stdClass, $flags) ?>;

function showJob(id) {
    const j = JOBS[id];
    $id('dTitle').textContent = 'Work Order · ' + j.code;
    $id('dDiag').textContent  = j.diag  || '—';
    $id('dNotes').textContent = j.notes || '—';
    $id('dId').value = id;
    $id('dCollect').style.display = j.status === 'completed' ? '' : 'none'; // only once the repair is Completed
    $id('dParts').innerHTML = j.parts.length ? '' : '<li class="muted">No parts recorded</li>';
    j.parts.forEach(p => {
        const li = document.createElement('li');
        li.innerHTML = '<span></span><b></b>';
        li.firstChild.textContent = p.name;
        li.lastChild.textContent  = 'Qty ' + p.qty;
        $id('dParts').append(li);
    });
    $id('detail').showModal();
}
</script>
</body>
</html>