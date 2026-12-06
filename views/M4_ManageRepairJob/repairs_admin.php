<?php
session_start();

require_once __DIR__ . '/../../config.php';

const CSS_HREF = '../../css/style.css';

const STATUS_LABEL = [
    'pending'     => 'Pending',
    'in_progress' => 'In Progress',
    'completed'   => 'Completed',
    'collected'   => 'Collected'
];

const BODY_CLASS = [
    'shop_admin'  => 'role-admin',
    'salesperson' => 'role-sales',
    'technician'  => 'role-technician'
];

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function requireRole(string $role): array
{
    if (
        empty($_SESSION['user_id']) ||
        ($_SESSION['role'] ?? '') !== $role
    ) {
        http_response_code(403);
        exit('Access denied. Please log in as Shop Admin.');
    }

    return [
        'id'   => (int)$_SESSION['user_id'],
        'name' => $_SESSION['name'] ?? '',
        'role' => $role
    ];
}

function runQuery(
    mysqli $link,
    string $sql,
    string $types = '',
    array $params = []
): mysqli_stmt {
    $stmt = $link->prepare($sql);

    if (!$stmt) {
        throw new RuntimeException('Unable to prepare database query.');
    }

    if ($types !== '') {
        $bind = [$types];

        foreach ($params as $key => &$value) {
            $bind[] = &$value;
        }

        if (!call_user_func_array([$stmt, 'bind_param'], $bind)) {
            throw new RuntimeException('Unable to bind query parameters.');
        }
    }

    if (!$stmt->execute()) {
        throw new RuntimeException('Unable to execute database query.');
    }

    return $stmt;
}

function technicianList(mysqli $link): array
{
    $stmt = runQuery(
        $link,
        "SELECT user_id, name
         FROM Users
         WHERE role = 'technician'
         ORDER BY name"
    );

    $result = $stmt->get_result();
    $rows = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

function fetchRepairs(mysqli $link, array $filters = []): array
{
    $sql = "SELECT
                r.*,
                t.name AS tech_name
            FROM repairs r
            LEFT JOIN Users t
                ON t.user_id = r.user_id
                AND t.role = 'technician'
            WHERE 1 = 1";

    $types = '';
    $params = [];

    if (($filters['tech'] ?? '') !== '') {
        $sql .= " AND r.user_id = ?";
        $types .= 'i';
        $params[] = (int)$filters['tech'];
    }

    if (
        ($filters['status'] ?? '') !== '' &&
        isset(STATUS_LABEL[$filters['status']])
    ) {
        $sql .= " AND r.repair_status = ?";
        $types .= 's';
        $params[] = $filters['status'];
    }

    $sql .= " ORDER BY r.repair_id DESC";

    $stmt = runQuery($link, $sql, $types, $params);

    $result = $stmt->get_result();
    $rows = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

function partsMap(mysqli $link, array $rows): array
{
    if (!$rows) {
        return [];
    }

    $ids = array_column($rows, 'repair_id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $sql = "SELECT
                rp.repair_id,
                p.parts_name,
                rp.quantity_used
            FROM repair_part rp
            JOIN parts p ON p.parts_id = rp.parts_id
            WHERE rp.repair_id IN ($placeholders)";

    $types = str_repeat('i', count($ids));

    $stmt = runQuery($link, $sql, $types, $ids);

    $result = $stmt->get_result();
    $map = [];

    while ($row = $result->fetch_assoc()) {
        $map[$row['repair_id']][] = [
            'name' => $row['parts_name'],
            'qty'  => (int)$row['quantity_used']
        ];
    }

    $stmt->close();

    return $map;
}

function pill(string $status): string
{
    $classes = [
        'pending'     => 'warn',
        'in_progress' => 'blue',
        'completed'   => 'ok',
        'collected'   => 'ok'
    ];

    $class = $classes[$status] ?? '';
    $style = $class === ''
        ? ' style="background:var(--line);color:var(--muted)"'
        : '';

    $label = STATUS_LABEL[$status] ?? $status;

    return '<span class="pill ' . h($class) . '"' .
        $style . '>' . h($label) . '</span>';
}

function pageStart(
    array $user,
    string $workspace,
    array $nav
): void {
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Repairs - PRISM</title>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Mono:wght@400;700&display=swap"
          rel="stylesheet">

    <link rel="stylesheet" href="<?= h(CSS_HREF) ?>">
    <link rel="stylesheet" href="../../css/repair-job.css">
</head>
<body class="<?= h(BODY_CLASS[$user['role']] ?? '') ?>">

<div class="shell">
    <aside class="side">
        <div class="brand">
            <span class="mark">P</span>PRISM
        </div>

        <div class="session" style="margin:22px 0 14px">
            <p class="eyebrow">Workspace</p>
            <b style="color:#fff"><?= h($workspace) ?></b>
        </div>

        <nav id="nav-list">
            <?php foreach ($nav as [$label, $href, $active]): ?>
                <a class="nav <?= $active ? 'active' : '' ?>"
                   href="<?= h($href) ?>">
                    <?= h($label) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <main class="main">
        <div class="top">
            <div>
                <p class="eyebrow">Repair Operations</p>
                <h1 style="margin:2px 0 0">Repairs</h1>
            </div>

            <div class="muted">
                <?= h($user['name']) ?>
                &middot;
                <a href="logout.php">Logout</a>
            </div>
        </div>

        <?php if ($flash): ?>
            <div class="flash <?= ($flash[0] ?? '') === 'ok' ? '' : 'bad' ?>">
                <?= h($flash[1] ?? '') ?>
            </div>
        <?php endif; ?>
<?php
}

function pageEnd(): void
{
    echo '</main></div></body></html>';
}

function filterBar(
    mysqli $link,
    array $filters,
    bool $showTech = true
): void {
    ?>
<form method="get" class="grid-form" style="margin-bottom:14px">
    <label>
        Search
        <input
            class="input"
            id="fSearch"
            autocomplete="off"
            placeholder="Job ID, customer, phone model or IMEI"
        >
    </label>

    <?php if ($showTech): ?>
        <label>
            Technician
            <select class="input" name="tech">
                <option value="">All technicians</option>

                <?php foreach (technicianList($link) as $tech): ?>
                    <option
                        value="<?= (int)$tech['user_id'] ?>"
                        <?= ($filters['tech'] ?? '') == $tech['user_id']
                            ? 'selected'
                            : '' ?>
                    >
                        <?= h($tech['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    <?php endif; ?>

    <label>
        Status
        <select class="input" name="status">
            <option value="">All statuses</option>

            <?php foreach (STATUS_LABEL as $key => $label): ?>
                <option
                    value="<?= h($key) ?>"
                    <?= ($filters['status'] ?? '') === $key
                        ? 'selected'
                        : '' ?>
                >
                    <?= h($label) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>

    <div class="form-end row-actions">
        <button type="submit" class="btn secondary">Filter</button>
    </div>
</form>
<?php
}

function repairTable(array $rows): void
{
    ?>
<div class="table-wrap">
    <table id="repairTable" class="fixed-table">
        <thead>
        <tr>
            <th>Job ID</th>
            <th>Customer Name</th>
            <th>Phone Number</th>
            <th>Phone Model</th>
            <th>IMEI</th>
            <th>Complaint</th>
            <th>Assigned Technician</th>
            <th>Status</th>
            <th class="r">Actions</th>
        </tr>
        </thead>

        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td>
                    <b class="mono">
                        RPR-<?= (int)$row['repair_id'] ?>
                    </b>
                </td>

                <td><?= h($row['customer_name']) ?></td>
                <td><?= h($row['customer_phone']) ?></td>
                <td><?= h($row['phone_model']) ?></td>
                <td class="mono"><?= h($row['imei']) ?></td>
                <td><?= h($row['complaint']) ?></td>

                <td>
                    <?php if (!empty($row['tech_name'])): ?>
                        <?= h($row['tech_name']) ?>
                    <?php else: ?>
                        <span class="muted">Unassigned</span>
                    <?php endif; ?>
                </td>

                <td><?= pill($row['repair_status']) ?></td>

                <td class="r">
                    <button
                        type="button"
                        class="btn secondary sm"
                        onclick="showJob(<?= (int)$row['repair_id'] ?>)"
                    >
                        Details
                    </button>
                </td>
            </tr>
        <?php endforeach; ?>

        <tr id="noMatch" <?= $rows ? 'hidden' : '' ?>>
    <td colspan="9" class="muted" style="text-align:center">No repair jobs found.</td>
        </tr>
        </tbody>
    </table>
</div>
<?php
}

function detailModal(array $rows, array $parts): void
{
    $jobs = [];

    foreach ($rows as $row) {
        $jobs[$row['repair_id']] = [
            'code'   => 'RPR-' . $row['repair_id'],
            'diag'   => $row['repair_diagnosis'],
            'notes'  => $row['repair_notes'],
            'status' => $row['repair_status'],
            'parts'  => $parts[$row['repair_id']] ?? []
        ];
    }

    $json = json_encode(
        $jobs ?: new stdClass,
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT
    );

    if ($json === false) {
        $json = '{}';
    }
    ?>
<dialog id="detail" class="modal">
    <div class="modal-head">
        <h3 id="dTitle"></h3>
        <button
            type="button"
            class="x"
            onclick="document.getElementById('detail').close()"
        >&times;</button>
    </div>

    <div class="modal-body">
        <h4>Diagnosis</h4>
        <p id="dDiag"></p>

        <h4>Repair Notes</h4>
        <p id="dNotes"></p>

        <h4>Required Parts</h4>
        <ul class="parts" id="dParts"></ul>
    </div>

    <div class="modal-foot">
        <button
            type="button"
            class="btn secondary"
            onclick="document.getElementById('detail').close()"
        >
            Close
        </button>
    </div>
</dialog>

<script>
const JOBS = <?= $json ?>;
const get  = id => document.getElementById(id);

/* ----- Details popup ----- */
function showJob(id) {
    const job = JOBS[id];
    if (!job) return;

    get('dTitle').textContent = 'Work Order · ' + job.code;
    get('dDiag').textContent  = job.diag  || '—';
    get('dNotes').textContent = job.notes || '—';

    const list = get('dParts');
    list.replaceChildren();

    if (!job.parts.length) {
        const li = document.createElement('li');
        li.className = 'muted';
        li.textContent = 'No parts recorded';
        list.appendChild(li);
    } else {
        job.parts.forEach(part => {
            const li   = document.createElement('li');
            const name = document.createElement('span');
            const qty  = document.createElement('b');

            name.textContent = part.name;
            qty.textContent  = 'Qty ' + part.qty;

            li.append(name, qty);
            list.appendChild(li);
        });
    }

    get('detail').showModal();
}

/* ----- Live search: no Enter needed, ignores upper/lower case ----- */
const fSearch = get('fSearch');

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

    get('noMatch').hidden = shown > 0;
}

fSearch.addEventListener('input', liveSearch);
fSearch.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
liveSearch();
</script>
<?php
}

try {
    $user = requireRole('shop_admin');

    $filters = [
        'tech'   => $_GET['tech'] ?? '',
        'status' => $_GET['status'] ?? ''
    ];

    $rows  = fetchRepairs($link, $filters);
    $parts = partsMap($link, $rows);

    pageStart($user, 'Shop Admin', [
        ['Dashboard', 'dashboard.php', false],
        ['Users', 'users.php', false],
        ['Inventory', 'inventory.php', false],
        ['Purchasing', 'purchasing.php', false],
        ['Repairs', 'repairs_admin.php', true]
    ]);

    ?>
    <div class="card">
        <?php filterBar($link, $filters); ?>
        <?php repairTable($rows); ?>
    </div>
    <?php

    detailModal($rows, $parts);
    pageEnd();

} catch (Throwable $e) {
    error_log($e->getMessage());

    http_response_code(500);
    exit('Unable to load repairs. Check the PHP error log.');
}