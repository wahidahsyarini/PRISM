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

/* ---------- Access: technician only ---------- */
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'technician') {
    http_response_code(403);
    exit('Access denied. Please log in with a technician account.');
}
$userId   = (int)$_SESSION['user_id'];
$userName = $_SESSION['name'] ?? '';

/* ---------- Actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['repair_id'] ?? 0);

    // Accept: only works while the job is unassigned, so the first technician wins
    if ($action === 'accept') {
        $changed = run($link, "UPDATE repairs SET user_id = ?
                               WHERE repair_id = ? AND user_id IS NULL AND repair_status = 'pending'",
                       'ii', $userId, $id)->affected_rows;
        back($changed ? 'ok' : 'err', $changed ? 'Job accepted. It is now in your list.'
                                               : 'Sorry, another technician already accepted this job.');
    }

    // Work order: save parts, deduct stock, status -> in_progress (all or nothing)
    if ($action === 'workorder') {
        $diag  = trim($_POST['diagnosis'] ?? '');
        $notes = trim($_POST['repair_notes'] ?? '');

        $need = []; // sku => qty
        foreach ($_POST['part'] ?? [] as $i => $sku) {
            $qty = (int)($_POST['qty'][$i] ?? 0);
            if ($sku !== '' && $qty > 0) $need[$sku] = ($need[$sku] ?? 0) + $qty;
        }

        try {
            if ($diag === '' || $notes === '') throw new RuntimeException('Diagnosis and repair notes are required.');

            $link->begin_transaction();

            $job = run($link, "SELECT repair_status FROM repairs WHERE repair_id = ? AND user_id = ? FOR UPDATE",
                       'ii', $id, $userId)->get_result()->fetch_assoc();
            if (!$job || $job['repair_status'] !== 'pending') throw new RuntimeException('This job cannot accept a work order.');

            foreach ($need as $sku => $qty) {
                $part = run($link, "SELECT parts_id, parts_name, quantity FROM parts
                                    WHERE sku = ? AND parts_status = 'active' FOR UPDATE",
                            's', $sku)->get_result()->fetch_assoc();
                if (!$part) throw new RuntimeException("Part not found: $sku");
                if ($part['quantity'] < $qty) {
                    throw new RuntimeException("Not enough stock for {$part['parts_name']} (available: {$part['quantity']}).");
                }
                run($link, "INSERT INTO repair_part (repair_id, parts_id, quantity_used) VALUES (?, ?, ?)",
                    'iii', $id, $part['parts_id'], $qty);
                run($link, "UPDATE parts SET quantity = quantity - ? WHERE parts_id = ?",
                    'ii', $qty, $part['parts_id']);
            }

            run($link, "UPDATE repairs SET repair_diagnosis = ?, repair_notes = ?, repair_status = 'in_progress'
                        WHERE repair_id = ?", 'ssi', $diag, $notes, $id);

            $link->commit();
            $result = ['ok', 'Work order submitted. Stock updated and job is now In Progress.'];
        } catch (Throwable $e) {
            $link->rollback();
            $result = ['err', $e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong. Nothing was saved.'];
        }
        back(...$result);
    }

    // Completed
    if ($action === 'complete') {
        $changed = run($link, "UPDATE repairs SET repair_status = 'completed'
                               WHERE repair_id = ? AND user_id = ? AND repair_status = 'in_progress'",
                       'ii', $id, $userId)->affected_rows;
        back($changed ? 'ok' : 'err', $changed ? 'Job marked as Completed.' : 'Job cannot be completed.');
    }
}

/* ---------- Data ---------- */
// Jobs nobody has accepted yet
$available = run($link, "SELECT * FROM repairs WHERE user_id IS NULL AND repair_status = 'pending' ORDER BY repair_id")
             ->get_result()->fetch_all(MYSQLI_ASSOC);

// My jobs (status filter only; the search box filters live in the browser)
$status = $_GET['status'] ?? '';

$sql   = "SELECT * FROM repairs WHERE user_id = ?";
$types = 'i';
$args  = [$userId];

if (isset(STATUS_LABEL[$status])) {
    $sql  .= " AND repair_status = ?";
    $types .= 's';
    $args[] = $status;
}
$rows = run($link, $sql . " ORDER BY repair_id DESC", $types, ...$args)->get_result()->fetch_all(MYSQLI_ASSOC);

// Parts used on my jobs
$used = [];
$res = run($link, "SELECT rp.repair_id, p.parts_name AS name, rp.quantity_used AS qty
                   FROM repair_part rp JOIN parts p ON p.parts_id = rp.parts_id
                   WHERE rp.repair_id IN (SELECT repair_id FROM repairs WHERE user_id = ?)", 'i', $userId)->get_result();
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

// In-stock parts for the Work Order search
$stock = run($link, "SELECT sku, parts_name, quantity FROM parts
                     WHERE parts_status = 'active' AND quantity > 0 ORDER BY parts_name")
         ->get_result()->fetch_all(MYSQLI_ASSOC);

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
<body class="role-technician">
<div class="shell">
    <aside class="side">
        <div class="brand"><span class="mark">P</span>PRISM</div>
        <div class="session" style="margin:22px 0 14px">
            <p class="eyebrow">Workspace</p>
            <b style="color:#fff">Technician</b>
        </div>
        <nav id="nav-list">
            <a class="nav" href="dashboard.php">Dashboard</a>
            <a class="nav" href="inventory.php">Inventory</a>
            <a class="nav" href="purchasing.php">Purchasing</a>
            <a class="nav active" href="repairs_technician.php">Repairs</a>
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

        <!-- Available jobs -->
        <div class="card">
            <h2 class="h2">Available Repair Jobs</h2>
            <p class="muted">The first technician to accept a job becomes its assigned technician.</p>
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
            <form method="get" class="grid-form" style="margin-bottom:14px">
                <label>Search
                    <input class="input" id="fSearch" autocomplete="off" placeholder="Job ID, customer, phone model or IMEI">
                </label>
                <label>Status
                    <select class="input" name="status">
                        <option value="">All statuses</option>
                        <?php foreach (STATUS_LABEL as $key => $label): ?>
                            <option value="<?= $key ?>" <?= $status === $key ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="form-end row-actions"><button class="btn secondary">Filter</button></div>
            </form>

            <div class="table-wrap">
                <table id="repairTable" class="fixed-table">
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
                            <td><?= h($userName) ?></td>
                            <td><span class="pill <?= $pill[$r['repair_status']] ?? '' ?>"><?= h(STATUS_LABEL[$r['repair_status']] ?? $r['repair_status']) ?></span></td>
                            <td class="r"><button type="button" class="btn secondary sm" onclick="openJob(<?= (int)$r['repair_id'] ?>)">Details</button></td>
                        </tr>
                    <?php endforeach; ?>

                    <tr id="noMatch" <?= $rows ? 'hidden' : '' ?>>
                        <td colspan="9" class="muted" style="text-align:center">No repair jobs found.</td>
                    </tr>
                    </tbody>
                </table>
            </div>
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
                <label>Diagnosis<textarea class="input" name="diagnosis" rows="3" required></textarea></label>
                <label>Repair Notes<textarea class="input" name="repair_notes" rows="3" required></textarea></label>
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
        <input type="hidden" name="action" value="complete">
        <input type="hidden" name="repair_id" id="dId">
        <button type="button" class="btn secondary" onclick="$id('detail').close()">Close</button>
        <button class="btn" id="dComplete">Completed</button>
    </form>
</dialog>

<script>
const $id   = x => document.getElementById(x);
const JOBS  = <?= json_encode($jobs ?: new stdClass, $flags) ?>;
const STOCK = <?= json_encode($stock, $flags) ?>;

/* ----- Live search: no Enter needed, ignores upper/lower case ----- */
const fSearch = $id('fSearch');

function liveSearch() {
    const q = fSearch.value.trim().toLowerCase();
    let shown = 0;

    document.querySelectorAll('#repairTable tbody tr:not(#noMatch)').forEach(tr => {
        // search in Job ID, Customer, Phone No, Model, IMEI
        const text = [...tr.cells].slice(0, 5).map(td => td.textContent).join(' ').toLowerCase();
        const ok = text.includes(q);
        tr.hidden = !ok;
        if (ok) shown++;
    });

    $id('noMatch').hidden = shown > 0;
}

fSearch.addEventListener('input', liveSearch);
fSearch.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
liveSearch();

/* ----- open a job: pending = work order form, otherwise read-only details ----- */
function openJob(id) {
    const j = JOBS[id];
    if (j.status === 'pending') {
        $id('woId').value = id;
        $id('woTitle').textContent = 'Work Order · ' + j.code;
        $id('woRows').innerHTML = '';
        woAddRow();
        $id('workOrder').showModal();
        return;
    }
    $id('dTitle').textContent = 'Work Order · ' + j.code;
    $id('dDiag').textContent  = j.diag  || '—';
    $id('dNotes').textContent = j.notes || '—';
    $id('dId').value = id;
    $id('dComplete').style.display = j.status === 'in_progress' ? '' : 'none'; // only while In Progress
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

/* ----- Work order parts: one row = search box + qty + Remove ----- */
const woRows = () => [...$id('woRows').children];
const rowSku = r => r.querySelector('[name="part[]"]').value;
const woNote = t => { $id('woNote').textContent = t; };
const rowQty = r => parseInt(r.querySelector('[name="qty[]"]').value, 10);

function woAddRow() {
    const errs = woValid();
    if (!errs.length && woRows().some(r => !rowSku(r))) errs.push('Select a part in the current row first.');
    if (errs.length) { woNote('Cannot add another part yet: ' + errs[0]); return; }

    const row = document.createElement('div');
    row.className = 'wo-row';
    row.innerHTML = '<div class="wo-search"><input class="input" placeholder="Search inventory parts" autocomplete="off">' +
                    '<ul class="wo-suggest" hidden></ul><input type="hidden" name="part[]"></div>' +
                    '<input class="input" name="qty[]" type="number" min="1" value="1">' +
                    '<button type="button" class="btn secondary">Remove</button><small class="wo-rowerr"></small>';
    const [box, qty, remove] = row.children, [txt, list, sku] = box.children;

    txt.oninput   = () => { sku.value = ''; woSuggest(txt, list, sku); woCheck(); };
    txt.onfocus   = () => woSuggest(txt, list, sku);
    txt.onblur    = () => { list.hidden = true; };
    qty.oninput   = woCheck;
    remove.onclick = () => { row.remove(); if (!woRows().length) woAddRow(); woCheck(); };
    [txt, qty].forEach(i => i.onkeydown = e => { if (e.key === 'Enter') e.preventDefault(); });

    $id('woRows').append(row);
}

/* dropdown of in-stock parts */
function woSuggest(txt, list, sku) {
    const q = txt.value.trim().toLowerCase();
    list.innerHTML = '';
    STOCK.filter(p => (p.parts_name + ' ' + p.sku).toLowerCase().includes(q)).slice(0, 8).forEach(p => {
        const li = document.createElement('li');
        li.innerHTML = '<span></span><small></small>';
        li.firstChild.textContent = p.parts_name + ' (' + p.sku + ')';
        li.lastChild.textContent  = 'Stock: ' + p.quantity;
        li.onmousedown = e => {
            e.preventDefault();
            txt.value = li.firstChild.textContent;
            sku.value = p.sku;
            list.hidden = true;
            woCheck();
        };
        list.append(li);
    });
    list.hidden = !list.children.length;
}

/* stock check: total qty of the same part across all rows must not exceed stock. Returns the list of problems */
function woCheck() {
    const total = {}, errors = [];
    woRows().forEach(r => { if (rowSku(r)) total[rowSku(r)] = (total[rowSku(r)] || 0) + (rowQty(r) || 0); });

    woRows().forEach(r => {
        const p = STOCK.find(x => x.sku === rowSku(r));
        let msg = '';
        if (p && !(rowQty(r) >= 1)) msg = 'Enter a valid quantity.';
        else if (p && total[p.sku] > p.quantity) msg = 'Not enough stock for ' + p.parts_name + ' (available: ' + p.quantity + ').';
        r.querySelector('.wo-rowerr').textContent = msg;
        if (msg) errors.push(msg);
    });
    if (!errors.length) woNote('');
    return errors;
}

/* also reject rows where text was typed but no part was picked from the list */
function woValid() {
    const errors = woCheck();
    woRows().forEach(r => {
        if (!rowSku(r) && r.querySelector('input').value.trim() !== '') {
            r.querySelector('.wo-rowerr').textContent = 'Select a part from the list.';
            errors.push('Select a part from the list.');
        }
    });
    return errors;
}

/* blocked submit: tell the technician why */
$id('woForm').addEventListener('submit', e => {
    const errs = woValid();
    if (errs.length) {
        e.preventDefault();
        woNote('Cannot submit: ' + [...new Set(errs)].join(' '));
    }
});
</script>
</body>
</html>