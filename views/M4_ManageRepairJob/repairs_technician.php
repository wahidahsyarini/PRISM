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
    $order = "FIELD(r.repair_status, 'pending', 'in_progress', 'completed', 'collected'), r.repair_id DESC";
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

/* ---------- Page: Technician ---------- */
$me  = requireRole('Technician');
$uid = $me['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    $id     = (int)post('repair_id');

    // Accept: the job row is locked, so when two technicians click at once only the first one wins
    if ($action === 'accept') {
        transact($link, function () use ($link, $id, $uid) {
            $job = run($link, "SELECT user_id, repair_status FROM repairs WHERE repair_id = ? FOR UPDATE", 'i', $id)->get_result()->fetch_assoc();
            if (!$job || $job['user_id'] !== null || $job['repair_status'] !== 'pending') {
                throw new UserError('Sorry, another technician already accepted this job.');
            }
            run($link, "UPDATE repairs SET user_id = ? WHERE repair_id = ?", 'ii', $uid, $id);
            logAction($link, $id, $uid, 'accepted');
        }, 'Job accepted. It is now in your list.');
    }

    // Work order: save parts, deduct stock, status -> in_progress (all or nothing)
    if ($action === 'workorder') {
        transact($link, function () use ($link, $id, $uid) {
            $diag  = post('diagnosis');
            $notes = post('repair_notes');
            if ($diag === '' || $notes === '') throw new UserError('Diagnosis and repair notes are required.');

            $need = []; // sku => qty; a part may appear only once
            foreach ((array)($_POST['part'] ?? []) as $i => $sku) {
                $sku = is_string($sku) ? strtolower(trim($sku)) : '';
                if ($sku === '') continue;
                $qty = (int)(((array)($_POST['qty'] ?? []))[$i] ?? 0);
                if ($qty < 1)           throw new UserError('Enter a valid quantity for every part.');
                if (isset($need[$sku])) throw new UserError('A part can only be added once to a work order.');
                $need[$sku] = $qty;
            }

            // also blocks a work order that was already submitted
            $job = run($link, "SELECT repair_status FROM repairs WHERE repair_id = ? AND user_id = ? FOR UPDATE", 'ii', $id, $uid)->get_result()->fetch_assoc();
            if (!$job || $job['repair_status'] !== 'pending') throw new UserError('This job cannot accept a work order.');

            ksort($need); // lock parts in a fixed order so two work orders cannot deadlock
            foreach ($need as $sku => $qty) {
                $part = run($link, "SELECT parts_id, parts_name, quantity FROM parts WHERE sku = ? AND parts_status = 'active' FOR UPDATE", 's', $sku)
                        ->get_result()->fetch_assoc();
                if (!$part) throw new UserError("Part not found: $sku");
                if ($part['quantity'] < $qty) throw new UserError("Not enough stock for {$part['parts_name']} (available: {$part['quantity']}).");
                run($link, "INSERT INTO repair_part (repair_id, parts_id, quantity_used) VALUES (?, ?, ?)", 'iii', $id, $part['parts_id'], $qty);
                run($link, "UPDATE parts SET quantity = quantity - ? WHERE parts_id = ?", 'ii', $qty, $part['parts_id']);
            }

            run($link, "UPDATE repairs SET repair_diagnosis = ?, repair_notes = ?, repair_status = 'in_progress' WHERE repair_id = ?", 'ssi', $diag, $notes, $id);
            logAction($link, $id, $uid, 'work_order');
        }, 'Work order submitted. Stock updated and job is now In Progress.');
    }

    // Completed
    if ($action === 'complete') {
        transact($link, function () use ($link, $id, $uid) {
            $changed = run($link, "UPDATE repairs SET repair_status = 'completed' WHERE repair_id = ? AND user_id = ? AND repair_status = 'in_progress'",
                           'ii', $id, $uid)->affected_rows;
            if (!$changed) throw new UserError('Job cannot be completed.');
            logAction($link, $id, $uid, 'completed');
        }, 'Job marked as Completed.');
    }
}

[$rows, $page, $pages, $total, $f] = searchRepairs($link, $uid); // my jobs only
$parts = partsMap($link, $rows);
$available = run($link, "SELECT * FROM repairs WHERE user_id IS NULL AND repair_status = 'pending' ORDER BY repair_id")->get_result()->fetch_all(MYSQLI_ASSOC);
$repairSummary = run($link, "SELECT COUNT(*) AS active, COALESCE(SUM(repair_status='in_progress'),0) AS in_progress FROM repairs WHERE user_id=? AND repair_status IN ('pending','in_progress')", 'i', $uid)->get_result()->fetch_assoc();
$stock = run($link, "SELECT sku, parts_name, quantity FROM parts WHERE parts_status = 'active' AND quantity > 0 ORDER BY parts_name")->get_result()->fetch_all(MYSQLI_ASSOC);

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
<body class="role-technician">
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
            <article class="summary-card violet"><span class="summary-icon"><i data-lucide="clipboard-list" width="18"></i></span><span class="summary-label">My active jobs</span><strong><?= number_format((int)$repairSummary['active']) ?></strong><small>Assigned and not yet closed</small></article>
            <article class="summary-card teal"><span class="summary-icon"><i data-lucide="loader-circle" width="18"></i></span><span class="summary-label">In progress</span><strong><?= number_format((int)$repairSummary['in_progress']) ?></strong><small>Currently being repaired</small></article>
            <article class="summary-card amber"><span class="summary-icon"><i data-lucide="inbox" width="18"></i></span><span class="summary-label">Available jobs</span><strong><?= number_format(count($available)) ?></strong><small>Waiting to be accepted</small></article>
        </section>

        <?php if ($flash): ?>
            <div class="flash <?= $flash[0] === 'ok' ? '' : 'bad' ?>"><?= h($flash[1]) ?></div>
        <?php endif; ?>

        <!-- Available jobs -->
        <div class="card">
            <h2 class="h2">Available Repair Jobs</h2>
            <div class="table-wrap">
                <table class="avail-table">
                    <tr><th>Job ID</th><th>Customer</th><th>Phone Model</th><th>Complaint</th><th class="r">Action</th></tr>
                    <?php foreach ($available as $a): ?>
                        <tr>
                            <td><b class="mono">RPR-<?= (int)$a['repair_id'] ?></b></td>
                            <td><?= h($a['customer_name']) ?></td>
                            <td><?= h($a['phone_model']) ?></td>
                            <td><?= h($a['complaint']) ?></td>
                            <td class="r">
                                <form method="post" class="row-actions">
                                    <input type="hidden" name="action" value="accept">
                                    <input type="hidden" name="repair_id" value="<?= (int)$a['repair_id'] ?>">
                                    <button class="btn sm">Accept Job</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$available): ?>
                        <tr><td colspan="5" class="muted center">No available jobs.</td></tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>

        <!-- My jobs -->
        <div class="card">
            <form method="get" id="filterForm" class="grid-form standard-filter-grid" style="margin-bottom:14px">
                <label>Search
                    <span class="search-input-wrap"><input class="input" id="fSearch" name="q" value="<?= h($f['q']) ?>" autocomplete="off" placeholder="Job ID, customer, phone number, model or IMEI"><button class="search-icon-button" type="submit" aria-label="Search repair jobs" title="Search"><i data-lucide="search" width="16"></i></button></span>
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
                <table class="fixed-table">
                    <thead>
                    <tr>
                        <th>Job ID</th><th>Customer Name</th><th>Phone Number</th><th>Phone Model</th><th>IMEI</th>
                        <th>Complaint</th><th>Status</th><th class="r">Actions</th>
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
                            <td><?= pill($r['repair_status']) ?></td>
                            <td class="r"><button type="button" class="btn secondary sm" onclick="openJob(<?= (int)$r['repair_id'] ?>)">Details</button></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?>
                        <tr><td colspan="8" class="muted center">No repair job found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?= pager($page, $pages, $total) ?>
        </div>
    </main>
</div>

<!-- Work order form (job accepted, still pending) -->
<dialog id="workOrder" class="modal">
    <form method="post" id="woForm">
        <input type="hidden" name="action" value="workorder">
        <input type="hidden" name="repair_id" id="woId">

        <div class="modal-head">
            <h3 id="woTitle"></h3>
            <button type="button" class="x" onclick="$id('workOrder').close()">&times;</button>
        </div>

        <div class="modal-body">
            <div class="grid-form" style="grid-template-columns:1fr">
                <label><span>Diagnosis <span class="req">*</span></span><textarea class="input" name="diagnosis" rows="3" placeholder="Describe the fault you found" required></textarea></label>
                <label><span>Repair Notes <span class="req">*</span></span><textarea class="input" name="repair_notes" rows="3" placeholder="Describe the repair work completed" required></textarea></label>
            </div>

            <div class="row-actions" style="justify-content:space-between;margin:18px 0 10px">
                <h4>Required Parts</h4>
                <button type="button" class="btn secondary" onclick="woAddRow()">Add part</button>
            </div>
            <div id="woRows"></div>
            <p class="wo-note" id="woNote"></p>
            <p class="muted" style="margin:10px 0 0;font-size:13px">Parts are optional. Stock is deducted only when you submit.</p>
        </div>

        <div class="modal-foot">
            <button type="button" class="btn secondary" onclick="$id('workOrder').close()">Cancel</button>
            <button class="btn">Submit</button>
        </div>
    </form>
</dialog>

<!-- Read-only details (Completed button only while In Progress) -->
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
        <input type="hidden" name="action" value="complete">
        <input type="hidden" name="repair_id" id="dId">
        <button type="button" class="btn secondary" onclick="$id('detail').close()">Close</button>
        <button class="btn" id="dComplete">Completed</button>
    </form>
</dialog>

<script>
const $id   = x => document.getElementById(x);
const node  = (tag, text = '', cls = '') => Object.assign(document.createElement(tag), { textContent: text, className: cls });
const JOBS  = <?= jobsJson($rows, $parts) ?>;
const STOCK = <?= json_encode($stock, JSON_SAFE) ?>;

/* ----- Search and filter: submit as you type, no Enter needed ----- */
const filterForm = $id('filterForm'), fSearch = $id('fSearch');
let searchTimer;
fSearch.addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => filterForm.submit(), 400); });
filterForm.querySelector('select').addEventListener('change', () => filterForm.submit());
filterForm.querySelector('[data-clear-repair-filters]').addEventListener('click', () => { clearTimeout(searchTimer); fSearch.value = ''; filterForm.querySelectorAll('select').forEach(s => s.value = ''); filterForm.requestSubmit(); });
if (fSearch.value) { fSearch.focus(); fSearch.setSelectionRange(fSearch.value.length, fSearch.value.length); }

/* ----- Open a job: pending = work order form, otherwise read-only details ----- */
function openJob(id) {
    const job = JOBS[id];
    if (job.status !== 'pending') return showJob(id);

    $id('woForm').reset();
    $id('woId').value = id;
    $id('woTitle').textContent = 'Work Order · ' + job.code;
    $id('woRows').innerHTML = '';
    woNote('');
    woAddRow();
    $id('workOrder').showModal();
}

function showJob(id) {
    const job = JOBS[id];
    $id('dTitle').textContent = 'Work Order · ' + job.code;
    $id('dDiag').textContent  = job.diag  || '—';
    $id('dNotes').textContent = job.notes || '—';
    $id('dId').value = id;
    $id('dComplete').style.display = job.status === 'in_progress' ? '' : 'none';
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

/* ----- Work order parts: one row = search box + quantity + Remove ----- */
const woRows = () => [...$id('woRows').children];
const rowSku = r => r.querySelector('[name="part[]"]').value;
const rowQty = r => parseInt(r.querySelector('[name="qty[]"]').value, 10);
const woNote = t => { $id('woNote').textContent = t; };

function woAddRow() {
    const errs = woCheck(true);
    if (!errs.length && woRows().some(r => !rowSku(r))) errs.push('Select a part in the current row first.');
    if (errs.length) return woNote('Cannot add another part yet: ' + errs[0]);

    const row = document.createElement('div');
    row.className = 'wo-row';
    row.innerHTML = '<div class="wo-search"><input class="input" placeholder="Search inventory parts" autocomplete="off">' +
                    '<ul class="wo-suggest" hidden></ul><input type="hidden" name="part[]"></div>' +
                    '<input class="input" name="qty[]" type="number" min="1" value="1" placeholder="Qty" title="Enter how many units of this part were used">' +
                    '<button type="button" class="btn secondary">Remove</button><small class="wo-rowerr"></small>';
    const [box, qty, remove] = row.children, [txt, list, sku] = box.children;

    txt.oninput    = () => { sku.value = ''; qty.removeAttribute('max'); woCheck(); woSuggest(txt, list, sku, qty); };
    txt.onfocus    = () => woSuggest(txt, list, sku, qty);
    txt.onblur     = () => { list.hidden = true; };
    qty.oninput    = () => woCheck();
    remove.onclick = () => { row.remove(); if (!woRows().length) woAddRow(); woCheck(); };
    [txt, qty].forEach(i => i.onkeydown = e => { if (e.key === 'Enter') e.preventDefault(); });

    $id('woRows').append(row);
}

/* Dropdown of in-stock parts. A part already in the work order is not offered again. */
function woSuggest(txt, list, sku, qty) {
    const q     = txt.value.trim().toLowerCase();
    const taken = woRows().map(rowSku).filter(s => s && s !== sku.value);
    const match = STOCK.filter(p => (p.parts_name + ' ' + p.sku).toLowerCase().includes(q));
    const free  = match.filter(p => !taken.includes(p.sku)).slice(0, 8);

    list.innerHTML = '';
    free.forEach(p => {
        const li = document.createElement('li');
        li.innerHTML = '<span></span><small></small>';
        li.firstChild.textContent = p.parts_name + ' (' + p.sku + ')';
        li.lastChild.textContent  = 'Stock: ' + p.quantity;
        li.onmousedown = e => {
            e.preventDefault();
            txt.value = li.firstChild.textContent;
            sku.value = p.sku;
            qty.max   = p.quantity;               // quantity cannot go above the available stock
            list.hidden = true;
            woCheck();
        };
        list.append(li);
    });
    if (match.length && !free.length) list.innerHTML = '<li class="muted">Already in this work order</li>';
    list.hidden = !list.children.length;
}

/* Checks every row and shows the problem next to it. strict = also reject text typed without picking a part. */
function woCheck(strict = false) {
    const errs = [];
    woRows().forEach(r => {
        const p = STOCK.find(x => x.sku === rowSku(r)), q = rowQty(r);
        let msg = '';
        if (strict && !rowSku(r) && r.querySelector('input').value.trim()) msg = 'Select a part from the list.';
        else if (p && !(q >= 1))      msg = 'Enter a valid quantity.';
        else if (p && q > p.quantity) msg = 'Not enough stock for ' + p.parts_name + ' (available: ' + p.quantity + ').';
        r.querySelector('.wo-rowerr').textContent = msg;
        if (msg) errs.push(msg);
    });
    if (!errs.length) woNote('');
    return errs;
}

/* Blocked submit: tell the technician why (the server checks everything again) */
$id('woForm').addEventListener('submit', e => {
    const errs = woCheck(true);
    if (errs.length) { e.preventDefault(); woNote('Cannot submit: ' + [...new Set(errs)].join(' ')); }
});

lucide.createIcons();
</script>
</body>
</html>
