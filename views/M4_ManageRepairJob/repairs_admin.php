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
        $jobs[$r['repair_id']] = ['code' => 'RPR-' . $r['repair_id'], 'tech' => $r['tech_name'] ?? null, 'diag' => $r['repair_diagnosis'], 'notes' => $r['repair_notes'],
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

/* ---------- Page: Shop Admin (view only) ---------- */
$me = requireRole('Shop Admin');

[$rows, $page, $pages, $total, $f] = searchRepairs($link);
$parts       = partsMap($link, $rows);
$technicians = run($link, "SELECT user_id, name FROM Users WHERE role = 'technician' ORDER BY name")->get_result()->fetch_all(MYSQLI_ASSOC);
$repairSummary = run($link, "SELECT COUNT(*) AS total, COALESCE(SUM(repair_status='pending'),0) AS pending, COALESCE(SUM(repair_status='in_progress'),0) AS in_progress FROM repairs")->get_result()->fetch_assoc();

// Activity history per job. This page only reads it: there is no way to edit or delete a log entry.
$history = [];
if ($rows) {
    $ids = array_column($rows, 'repair_id');
    $res = run($link, "SELECT l.repair_id, l.action, l.created_at, u.name
                       FROM repair_log l LEFT JOIN Users u ON u.user_id = l.user_id
                       WHERE l.repair_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
                       ORDER BY l.created_at, l.log_id", str_repeat('i', count($ids)), ...$ids)->get_result();
    foreach ($res as $r) {
        $history[$r['repair_id']][] = ['action' => $r['action'], 'by' => $r['name'] ?: 'Unknown user',
                                       'at' => date('d M Y, h:i A', strtotime($r['created_at']))];
    }
}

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
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>
    <style>
        /* ----- Activity History timeline ----- */
        #detail .history-title { margin-top: 28px; padding-top: 20px; border-top: 1px solid #e5e9f0; }
        #dHistory { list-style: none; margin: 12px 0 0; padding: 0 !important; border: 0 !important; background: none !important; box-shadow: none !important; }
        #dHistory li { position: relative; display: block; margin: 0; padding: 2px 0 22px 40px; border: 0; }
        #dHistory li::before {                      /* dot */
            content: '\2713'; position: absolute; left: 0; top: 0; z-index: 1; box-sizing: border-box;
            width: 24px; height: 24px; border-radius: 50%; border: 2px solid #16a34a; background: #16a34a;
            color: #fff; font-size: 13px; font-weight: 700; line-height: 20px; text-align: center;
        }
        #dHistory li::after {                       /* connecting line */
            content: ''; position: absolute; left: 11px; top: 26px; bottom: 2px; width: 2px; height: auto;
            border: 0; border-radius: 2px; background: #86efac;
        }
        #dHistory li:last-child::after { display: none; }
        #dHistory li b    { display: block; font-size: 15px; line-height: 20px; color: #1e293b; }
        #dHistory li span { display: block; margin-top: 3px; font-size: 13px; color: #64748b; }
        #dHistory li.current::before  { box-shadow: 0 0 0 5px #dcfce7; }
        #dHistory li.upcoming::before { content: ''; background: #fff; border-color: #cbd5e1; }
        #dHistory li.upcoming b, #dHistory li.upcoming span { color: #94a3b8; }
        #dHistory li.current::after, #dHistory li.upcoming::after { background: #e2e8f0; }
    </style>
    <link rel="stylesheet" href="../../css/workspace-polish.css?v=<?= filemtime(__DIR__ . '/../../css/workspace-polish.css') ?>">
</head>
<body class="role-admin">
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

<!-- Read-only details + activity history -->
<dialog id="detail" class="modal">
    <div class="modal-head">
        <h3 id="dTitle"></h3>
        <button type="button" class="x" onclick="$id('detail').close()">&times;</button>
    </div>
    <div class="modal-body">
        <h4>Diagnosis</h4><p id="dDiag"></p>
        <h4>Repair Notes</h4><p id="dNotes"></p>
        <h4>Required Parts</h4><ul class="parts" id="dParts"></ul>
        <h4 class="history-title">Activity History</h4><ol class="history" id="dHistory"></ol>
    </div>
    <div class="modal-foot">
        <button type="button" class="btn secondary" onclick="$id('detail').close()">Close</button>
    </div>
</dialog>

<script>
const $id  = x => document.getElementById(x);
const node = (tag, text = '', cls = '') => Object.assign(document.createElement(tag), { textContent: text, className: cls });
const JOBS = <?= jobsJson($rows, $parts, $history) ?>;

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

    $id('dParts').replaceChildren(...(job.parts.length
        ? job.parts.map(p => {
            const qty = node('div', '', 'qty'), li = node('li');
            qty.append(node('small', 'Quantity'), node('b', p.qty));
            li.append(node('span', p.name), qty);
            return li;
        })
        : [node('li', 'No parts recorded', 'muted')]));

        /* ----- Activity history timeline (view only) ----- */
    const reached = { pending: job.tech ? 1 : 0, in_progress: 2, completed: 3, collected: 4 }[job.status] ?? 0;

    // one step per action: [title, action, sentence start, text if not reached yet]
    const steps = [
        ['Job created',           'created',    'This job was created',         ''],
        ['Job accepted',          'accepted',   'The job was accepted',         'Waiting for a technician to accept'],
        ['Work order submitted',  'work_order', 'The work order was submitted', 'Waiting for the work order'],
        ['Repair completed',      'completed',  'The repair was completed',     'Repair is not completed yet'],
        ['Collected by customer', 'collected',  'The collection was verified',  'Waiting for the customer to collect']
    ];

    $id('dHistory').replaceChildren(...steps.map(([title, action, sentence, waiting], i) => {
        const state = i < reached ? 'done' : i === reached ? 'current' : 'upcoming';
        const log   = job.history.filter(e => e.action === action).pop();
        let meta;

        if (state === 'upcoming') {
            meta = waiting;
        } else if (log) {
            const who = action === 'collected' ? `salesperson ${log.by}` : log.by;
            meta = `${sentence} by ${who} on ${log.at}.`;
        } else if (i >= 1 && i <= 3 && job.tech) {
            meta = `Assigned technician: ${job.tech}. Date and time were not recorded.`;
        } else {
            meta = `${sentence}, but the date and time were not recorded.`;
        }

        const li = node('li', '', state);
        li.append(node('b', title), node('span', meta));
        return li;
    }));

    $id('detail').showModal();
}

lucide.createIcons();
</script>
</body>
</html>
