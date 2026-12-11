<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config.php'; // MySQLi connection: $link
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

const STATUS_LABEL = ['pending' => 'Pending', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'collected' => 'Collected'];
const PILL         = ['pending' => 'warn', 'in_progress' => 'blue', 'completed' => 'ok', 'collected' => 'collected'];
const JSON_SAFE    = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

class UserError extends Exception {} // its message is safe to show the user (database errors are not)

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function post(string $k): string { return is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : ''; }

// prepare + bind + execute in one call
function run(mysqli $link, string $sql, string $types = '', ...$params): mysqli_stmt {
    $stmt = $link->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt;
}

// flash message, then reload the page (a refresh cannot resubmit the form)
function back(string $type, string $msg): void {
    $_SESSION['flash'] = [$type, $msg];
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Security 5.2.3: no login -> login page, stop. Security 5.2.1: wrong role -> access denied, stop.
function requireRole(string $role): array {
    if (empty($_SESSION['user_id'])) { header('Location: ../../index.php'); exit; }
    $norm = fn($s) => strtolower(str_replace(' ', '_', trim((string)$s)));
    if ($norm($_SESSION['role'] ?? '') !== $norm($role)) {
        http_response_code(403);
        exit('Access denied. This page is for ' . ucwords(str_replace('_', ' ', $norm($role))) . ' accounts only.');
    }
    return ['id' => (int)$_SESSION['user_id'], 'name' => $_SESSION['name'] ?? ''];
}

// Checkpoint/Rollback: everything in $fn is saved together or not at all. $fn may return a custom success message.
function transact(mysqli $link, callable $fn, string $ok = ''): void {
    try {
        $link->begin_transaction();
        $result = $fn();
        $link->commit();
        $res = ['ok', is_string($result) ? $result : $ok];
    } catch (Throwable $e) {
        $link->rollback();
        if (!$e instanceof UserError) error_log($e->getMessage());
        $res = ['err', $e instanceof UserError ? $e->getMessage() : 'Something went wrong. Nothing was saved.'];
    }
    back(...$res);
}

// Audit trail: user from the session, time from the server (never from the form)
function logAction(mysqli $link, int $repairId, int $userId, string $action): void {
    run($link, "INSERT INTO repair_log (repair_id, user_id, action) VALUES (?, ?, ?)", 'iis', $repairId, $userId, $action);
}

// Search (job ID, customer, phone, model, IMEI) + filters + paging. Returns [rows, page, pages, total, filters].
function searchRepairs(mysqli $link, ?int $onlyTech = null, int $perPage = 20): array {
    $get = fn($k) => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
    $f = [
        'q'      => $get('q'),
        'status' => isset(STATUS_LABEL[$get('status')]) ? $get('status') : '',
        'tech'   => (int)$get('tech') ?: '',
        'page'   => max(1, (int)$get('page')),
    ];
    $where = ' WHERE 1 = 1';
    $types = '';
    $args  = [];
    if ($tech = $onlyTech ?? $f['tech']) { $where .= ' AND r.user_id = ?';       $types .= 'i'; $args[] = (int)$tech; }
    if ($f['status'])                    { $where .= ' AND r.repair_status = ?'; $types .= 's'; $args[] = $f['status']; }
    if ($f['q'] !== '') {
        $where .= " AND (CONCAT('RPR-', r.repair_id) LIKE ? OR r.customer_name LIKE ? OR REPLACE(r.customer_phone,'-','') LIKE REPLACE(?,'-','') OR r.phone_model LIKE ? OR r.imei LIKE ?)";
        $types .= 'sssss';
        array_push($args, ...array_fill(0, 5, '%' . addcslashes($f['q'], '%_\\') . '%'));
    }
    $from  = ' FROM repairs r LEFT JOIN Users u ON u.user_id = r.user_id' . $where;
    $total = (int)run($link, 'SELECT COUNT(*)' . $from, $types, ...$args)->get_result()->fetch_row()[0];
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = min($f['page'], $pages);
    $order = $onlyTech !== null ? 'r.repair_id DESC'
           : "FIELD(r.repair_status, 'completed', 'pending', 'in_progress', 'collected'), r.repair_id DESC";
    array_push($args, $perPage, ($page - 1) * $perPage);
    $rows = run($link, 'SELECT r.*, u.name AS tech_name' . $from . " ORDER BY $order LIMIT ? OFFSET ?", $types . 'ii', ...$args)
            ->get_result()->fetch_all(MYSQLI_ASSOC);
    return [$rows, $page, $pages, $total, $f];
}

// Parts used per job: [repair_id => [[name, qty], ...]]
function partsMap(mysqli $link, array $rows): array {
    $map = [];
    if (!$rows) return $map;
    $ids = array_column($rows, 'repair_id');
    $res = run($link, "SELECT rp.repair_id, p.parts_name, rp.quantity_used FROM repair_part rp
                       JOIN parts p ON p.parts_id = rp.parts_id
                       WHERE rp.repair_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")",
               str_repeat('i', count($ids)), ...$ids)->get_result();
    foreach ($res as $r) $map[$r['repair_id']][] = ['name' => $r['parts_name'], 'qty' => (int)$r['quantity_used']];
    return $map;
}

// Data for the Details popup
function jobsJson(array $rows, array $parts, array $history = []): string {
    $jobs = [];
    foreach ($rows as $r) {
        $jobs[$r['repair_id']] = ['code' => 'RPR-' . $r['repair_id'], 'diag' => $r['repair_diagnosis'], 'notes' => $r['repair_notes'],
                                  'status' => $r['repair_status'], 'parts' => $parts[$r['repair_id']] ?? [], 'history' => $history[$r['repair_id']] ?? []];
    }
    return json_encode($jobs ?: new stdClass, JSON_SAFE) ?: '{}';
}

function pill(string $s): string { return '<span class="pill ' . h(PILL[$s] ?? '') . '">' . h(STATUS_LABEL[$s] ?? $s) . '</span>'; }

function pager(int $page, int $pages, int $total, int $perPage = 20): string {
    $first = $total ? (($page - 1) * $perPage + 1) : 0;
    $last = min($page * $perPage, $total);
    $prev = $page > 1 ? '<a class="btn secondary sm" href="?' . h(http_build_query(['page' => $page - 1] + $_GET)) . '">Previous</a>' : '<button class="btn secondary sm" type="button" disabled>Previous</button>';
    $next = $page < $pages ? '<a class="btn secondary sm" href="?' . h(http_build_query(['page' => $page + 1] + $_GET)) . '">Next</a>' : '<button class="btn secondary sm" type="button" disabled>Next</button>';
    return '<nav class="standard-pager" aria-label="Repair job pages"><span class="pager-info">Showing ' . $first . '–' . $last . ' of ' . $total . ' repair jobs</span><div class="pager-controls">' . $prev . '<span class="pager-page">Page ' . $page . ' of ' . $pages . '</span>' . $next . '</div></nav>';
}

/* ---------- Page: Salesperson ---------- */
$me = requireRole('Salesperson');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    // New job: validated again on the server, status is always "pending", user_id stays NULL until a technician accepts
    if ($action === 'add') {
        [$name, $phone, $model, $imei, $comp] = array_map('post', ['customer_name', 'customer_phone', 'phone_model', 'imei', 'complaint']);

        $errors = [];
        if (strlen($name) < 2)                                $errors[] = 'Enter the customer name.';
        if (!preg_match('/^01\d-?\d{7,8}$/', $phone))         $errors[] = 'Phone number must look like 012-3456789.';
        if ($model === '')                                    $errors[] = 'Enter the phone model.';
        if ($imei !== '' && !preg_match('/^\d{15}$/', $imei)) $errors[] = 'IMEI must be 15 digits.';
        if ($comp === '')                                     $errors[] = 'Describe the problem.';
        if ($errors) back('err', implode(' ', $errors));

        transact($link, function () use ($link, $me, $name, $phone, $model, $imei, $comp) {
            run($link, "INSERT INTO repairs (user_id, customer_name, customer_phone, phone_model, imei, complaint, repair_status)
                        VALUES (NULL, ?, ?, ?, ?, ?, 'pending')",
                'sssss', $name, $phone, $model, $imei !== '' ? $imei : null, $comp);
            $id = $link->insert_id; // read before the log insert changes it
            logAction($link, $id, $me['id'], 'created');
            return "Repair job RPR-$id added.";
        });
    }

    // Customer collects the phone
    if ($action === 'collect') {
        transact($link, function () use ($link, $me) {
            $id      = (int)post('repair_id');
            $changed = run($link, "UPDATE repairs SET repair_status = 'collected' WHERE repair_id = ? AND repair_status = 'completed'", 'i', $id)->affected_rows;
            if (!$changed) throw new UserError('Job is not ready for collection.');
            logAction($link, $id, $me['id'], 'collected');
        }, 'Collection confirmed.');
    }
}

[$rows, $page, $pages, $total, $f] = searchRepairs($link);
$parts       = partsMap($link, $rows);
$technicians = run($link, "SELECT user_id, name FROM Users WHERE role = 'technician' ORDER BY name")->get_result()->fetch_all(MYSQLI_ASSOC);
$repairSummary = run($link, "SELECT COUNT(*) AS total, COALESCE(SUM(repair_status='pending'),0) AS pending, COALESCE(SUM(repair_status='in_progress'),0) AS in_progress FROM repairs")->get_result()->fetch_assoc();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Repairs - PRISM</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../../css/style.css?v=<?= filemtime(__DIR__ . '/../../css/style.css') ?>">
    <link rel="stylesheet" href="../../css/repair-job.css?v=<?= filemtime(__DIR__ . '/../../css/repair-job.css') ?>">
    <link rel="stylesheet" href="../../css/navigation.css?v=<?= filemtime(__DIR__ . '/../../css/navigation.css') ?>">
    <link rel="stylesheet" href="../../css/workspace-polish.css?v=<?= filemtime(__DIR__ . '/../../css/workspace-polish.css') ?>">
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>
</head>
<body class="role-sales">
<div class="shell">
    <?php include __DIR__ . '/repairs_sidebar.php'; ?>

    <main class="main">
        <div class="top">
            <div>
                <p class="eyebrow">Repair Operations</p>
                <h1 style="margin:2px 0 0">Repairs</h1>
            </div>
            <div class="muted"><?= h($me['name']) ?></div>
        </div>

        <section class="summary-grid" aria-label="Repair summary">
            <article class="summary-card violet"><span class="summary-icon"><i data-lucide="wrench" width="18"></i></span><span class="summary-label">Total repair jobs</span><strong><?= number_format((int)$repairSummary['total']) ?></strong><small>All jobs in the system</small></article>
            <article class="summary-card amber"><span class="summary-icon"><i data-lucide="clock-3" width="18"></i></span><span class="summary-label">Pending jobs</span><strong><?= number_format((int)$repairSummary['pending']) ?></strong><small>Awaiting technician work</small></article>
            <article class="summary-card teal"><span class="summary-icon"><i data-lucide="loader-circle" width="18"></i></span><span class="summary-label">In progress</span><strong><?= number_format((int)$repairSummary['in_progress']) ?></strong><small>Currently being repaired</small></article>
        </section>

        <?php if ($flash): ?>
            <div class="flash <?= $flash[0] === 'ok' ? '' : 'bad' ?>"><?= h($flash[1]) ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="repair-filter-toolbar">
            <form method="get" id="filterForm" class="grid-form standard-filter-grid" style="margin-bottom:14px">
                <label>Search
                    <span class="search-input-wrap"><input class="input" id="fSearch" name="q" value="<?= h($f['q']) ?>" autocomplete="off" placeholder="Job ID, customer, phone number, model or IMEI"><button class="search-icon-button" type="submit" aria-label="Search repair jobs" title="Search"><i data-lucide="search" width="16"></i></button></span>
                </label>
                <label>Technician
                    <select class="input" name="tech">
                        <option value="">All technicians</option>
                        <?php foreach ($technicians as $t): ?>
                            <option value="<?= (int)$t['user_id'] ?>" <?= $f['tech'] == $t['user_id'] ? 'selected' : '' ?>><?= h($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Status
                    <select class="input" name="status">
                        <option value="">All statuses</option>
                        <?php foreach (STATUS_LABEL as $key => $label): ?>
                            <option value="<?= $key ?>" <?= $f['status'] === $key ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button class="btn ghost filter-clear-button clear-filters-button" type="button" data-clear-repair-filters>Clear</button>
            </form>
                <button type="button" class="btn primary repair-add-action" onclick="openAdd()"><i data-lucide="plus" width="16"></i> Add Repair Job</button>
            </div>

            <div class="table-wrap">
                <table class="repair-jobs-table">
                    <thead>
                    <tr>
                        <th>Job ID</th><th>Customer Name</th><th>Phone Number</th><th>Phone Model</th><th>IMEI</th>
                        <th>Complaint</th><th>Assigned Technician</th><th>Status</th><th class="r">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><b class="mono">RPR-<?= (int)$r['repair_id'] ?></b></td>
                            <td><?= h($r['customer_name']) ?></td>
                            <td><?= h($r['customer_phone']) ?></td>
                            <td><?= h($r['phone_model']) ?></td>
                            <td class="mono"><?= h($r['imei']) ?></td>
                            <td><?= h($r['complaint']) ?></td>
                            <td><?= $r['tech_name'] ? h($r['tech_name']) : '<span class="muted">Unassigned</span>' ?></td>
                            <td><?= pill($r['repair_status']) ?></td>
                            <td class="r"><button type="button" class="btn secondary sm" onclick="showJob(<?= (int)$r['repair_id'] ?>)">Details</button></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?>
                        <tr><td colspan="9" class="muted center">No repair job found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?= pager($page, $pages, $total) ?>
        </div>
    </main>
</div>

<!-- Add repair job -->
<dialog id="addJob" class="modal add-modal">
    <form method="post" id="addForm" novalidate>
        <input type="hidden" name="action" value="add">

        <div class="modal-head">
            <div>
                <h3>New repair job</h3>
                <p class="sub">Fields marked <span class="req">*</span> are required.</p>
            </div>
            <button type="button" class="x" onclick="$id('addJob').close()" aria-label="Close">&times;</button>
        </div>

        <div class="modal-body">
            <div class="f">
                <label for="aName">Customer name <span class="req">*</span></label>
                <input class="input" id="aName" name="customer_name" maxlength="100" placeholder="e.g. Nurul Aina" autocomplete="off">
                <small class="err"></small>
            </div>

            <div class="f2">
                <div class="f">
                    <label for="aPhone">Phone number <span class="req">*</span></label>
                    <input class="input" id="aPhone" name="customer_phone" maxlength="20" inputmode="tel" placeholder="012-3456789" autocomplete="off">
                    <small class="err"></small>
                </div>
                <div class="f">
                    <label for="aModel">Phone model <span class="req">*</span></label>
                    <input class="input" id="aModel" name="phone_model" maxlength="100" placeholder="e.g. iPhone 11" autocomplete="off">
                    <small class="err"></small>
                </div>
            </div>

            <div class="f">
                <label for="aImei">IMEI (optional)</label>
                <input class="input" id="aImei" name="imei" maxlength="15" inputmode="numeric" placeholder="15 digits" autocomplete="off">
                <small class="hint">Dial *#06# on the phone to see it.</small>
                <small class="err"></small>
            </div>

            <div class="f">
                <label for="aComplaint">Problem <span class="req">*</span></label>
                <textarea class="input" id="aComplaint" name="complaint" rows="3" placeholder="e.g. Battery drains very fast"></textarea>
                <small class="err"></small>
            </div>

            <p class="status-note">
                <span class="tag">Pending</span>
                The repair job is currently awaiting technician acceptance.
            </p>
        </div>

        <div class="modal-foot">
            <button type="button" class="btn secondary" onclick="$id('addJob').close()">Cancel</button>
            <button class="btn" id="addSave">Save job</button>
        </div>
    </form>
</dialog>

<!-- Read-only details (Confirm collection button only once Completed) -->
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
const node = (tag, text = '', cls = '') => Object.assign(document.createElement(tag), { textContent: text, className: cls });
const JOBS = <?= jobsJson($rows, $parts) ?>;

/* ----- Search and filters: submit as you type, no Enter needed ----- */
const filterForm = $id('filterForm'), fSearch = $id('fSearch');
let searchTimer;
fSearch.addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => filterForm.submit(), 400); });
filterForm.querySelectorAll('select').forEach(s => s.addEventListener('change', () => filterForm.submit()));
filterForm.querySelector('[data-clear-repair-filters]').addEventListener('click', () => { clearTimeout(searchTimer); fSearch.value = ''; filterForm.querySelectorAll('select').forEach(s => s.value = ''); filterForm.requestSubmit(); });
if (fSearch.value) { fSearch.focus(); fSearch.setSelectionRange(fSearch.value.length, fSearch.value.length); }

/* ----- Details popup ----- */
function showJob(id) {
    const job = JOBS[id];
    $id('dTitle').textContent = 'Work Order · ' + job.code;
    $id('dDiag').textContent  = job.diag  || '—';
    $id('dNotes').textContent = job.notes || '—';
    $id('dId').value = id;
    $id('dCollect').style.display = job.status === 'completed' ? '' : 'none';
    $id('dParts').replaceChildren(...(job.parts.length
        ? job.parts.map(p => {
            const qty = node('div', '', 'qty'), li = node('li');
            qty.append(node('small', 'Quantity'), node('b', p.qty));
            li.append(node('span', p.name), qty);
            return li;
        })
        : [node('li', 'No parts recorded', 'muted')]));
    $id('detail').showModal();
}

/* ----- Add repair job: check every field with a clear message (same rules as the server) ----- */
const RULES = {
    customer_name:  v => v.trim().length >= 2 ? '' : 'Enter the customer name.',
    customer_phone: v => /^01\d-?\d{7,8}$/.test(v.trim()) ? '' : 'Enter a valid phone number, e.g. 012-3456789.',
    phone_model:    v => v.trim() ? '' : 'Enter the phone model.',
    imei:           v => (!v.trim() || /^\d{15}$/.test(v.trim())) ? '' : 'IMEI must be exactly 15 digits.',
    complaint:      v => v.trim() ? '' : 'Describe the problem.'
};
const addForm = $id('addForm');
const fields  = [...addForm.querySelectorAll('[name]')].filter(el => RULES[el.name]);

function checkField(el) {
    const msg = RULES[el.name](el.value);
    el.closest('.f').querySelector('.err').textContent = msg;
    el.classList.toggle('invalid', !!msg);
    return !msg;
}

fields.forEach(el => {
    el.addEventListener('blur', () => checkField(el));
    el.addEventListener('input', () => el.classList.contains('invalid') && checkField(el));
});
/* ----- Phone number: add "-" automatically ----- */
$id('aPhone').addEventListener('input', e => {
    const d = e.target.value.replace(/\D/g, '').slice(0, 11);   // digits only, max 11
    e.target.value = d.length > 3 ? d.slice(0, 3) + '-' + d.slice(3) : d;
});

addForm.addEventListener('submit', e => {
    const bad = fields.filter(el => !checkField(el));
    if (bad.length) { e.preventDefault(); bad[0].focus(); return; }
    $id('addSave').disabled = true;               // a double click cannot create two jobs
    $id('addSave').textContent = 'Saving…';
});

function openAdd() {
    addForm.reset();
    fields.forEach(el => { el.classList.remove('invalid'); el.closest('.f').querySelector('.err').textContent = ''; });
    $id('addSave').disabled = false;
    $id('addSave').textContent = 'Save job';
    $id('addJob').showModal();
    $id('aName').focus();
}

lucide.createIcons();
</script>
</body>
</html>
