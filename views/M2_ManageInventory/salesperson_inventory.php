<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config.php';

/* SALESPERSON inventory page (view-only). This file is fully standalone. */

function inv_h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function inv_flash(string $kind, string $message): void
{
    $_SESSION['inv_flash'] = [$kind, $message];
}
function inv_go(): void
{
    header('Location: ' . basename(__FILE__));
    exit;
}
function inv_stock_state(int $quantity, int $minimum): array
{
    if ($quantity <= 0) {
        return ['Out of stock', 'out'];
    }
    if ($quantity <= $minimum) {
        return ['Low stock', 'warn'];
    }
    return ['In stock', 'good'];
}

/* Logout */
$action = (string)($_POST['action'] ?? '');
if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    header('Location: ../../index.php');
    exit;
}

/* Authenticate against prism.users */
$user = $_SESSION['inventory_user'] ?? null;
if (!$user && !empty($_SESSION['user_id'])) {
    $statement = $link->prepare('SELECT user_id,name,username,role,user_status FROM users WHERE user_id=? LIMIT 1');
    $userId = (int)$_SESSION['user_id'];
    $statement->bind_param('i', $userId);
    $statement->execute();
    $account = $statement->get_result()->fetch_assoc();
    if ($account && strtolower(trim((string)$account['user_status'])) === 'active') {
        $user = ['id' => (int)$account['user_id'], 'name' => $account['name'], 'username' => $account['username'], 'role' => $account['role']];
    }
}
if (!$user) {
    header('Location: ../../index.php');
    exit;
}

/* Only salespeople may open this page; everyone else goes to their own page */
$rolePages = [
    'shop admin' => 'admin_inventory.php',
    'admin' => 'admin_inventory.php',
    'technician' => 'technician_inventory.php',
    'tech' => 'technician_inventory.php',
    'salesperson' => 'salesperson_inventory.php',
    'sales' => 'salesperson_inventory.php'
];
$accountPage = $rolePages[strtolower(trim((string)$user['role']))] ?? null;
if ($accountPage === null) {
    header('Location: ../../index.php');
    exit;
}
if ($accountPage !== basename(__FILE__)) {
    header('Location: ' . $accountPage);
    exit;
}

/* View-only */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    inv_flash('error', 'Inventory is view-only for this role.');
    inv_go();
}

/* Filters */
$search = trim((string)($_GET['q'] ?? ''));
$categoryFilter = trim((string)($_GET['category'] ?? ''));
$stockFilter = (string)($_GET['stock'] ?? '');
if (!in_array($stockFilter, ['in', 'low', 'out'], true)) {
    $stockFilter = '';
}
$categoryOptions = [];
$categoryResult = $link->query("SELECT DISTINCT parts_category FROM parts WHERE parts_category IS NOT NULL AND parts_category<>'' ORDER BY parts_category");
foreach ($categoryResult->fetch_all(MYSQLI_ASSOC) as $categoryRow) {
    $categoryOptions[] = (string)$categoryRow['parts_category'];
}

$sql = "
    SELECT
        parts_id, sku, parts_name, parts_brand, parts_category,
        parts_compatible_device, quantity, minimum_stock, parts_price, parts_status
    FROM parts
    ORDER BY parts_name
";
$parts = $link->query($sql);
$stats = $link->query('SELECT COUNT(*) total,COALESCE(SUM(quantity>0 AND quantity<=minimum_stock),0) low,COALESCE(SUM(quantity=0),0) out_count FROM parts')->fetch_assoc();

$flash = $_SESSION['inv_flash'] ?? null;
unset($_SESSION['inv_flash']);

/* Page shell */
$base = '/prism_prototype/PRISM_PROTOTYPE';
$name = (string)$user['name'];
$role = (string)$user['role'];

$initials = '';
foreach (array_slice(preg_split('/\s+/', trim($name)), 0, 2) as $namePart) {
    $initials .= strtoupper(substr($namePart, 0, 1));
}

// Sidebar links: [label, lucide icon, href]
$navItems = [
    ['Dashboard', 'layout-dashboard', $base . '/dashboard.php'],
    ['Inventory', 'package', $base . '/views/M2_ManageInventory/salesperson_inventory.php'],
    ['Repairs', 'wrench', $base . '/views/M4_ManageRepairJob/repairs_salesperson.php'],
];

$columnCount = 6;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PRISM - Inventory</title>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Mono:wght@700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com/3.4.17"></script>

    <link rel="stylesheet" href="<?= $base ?>/css/style.css?v=<?= filemtime(__DIR__ . '/../../css/style.css') ?>">
    <link rel="stylesheet" href="<?= $base ?>/css/inventory.css?v=<?= filemtime(__DIR__ . '/../../css/inventory.css') ?>">
    <!-- Users stylesheet loads LAST so layout, fonts and table match the Users page -->
    <link rel="stylesheet" href="<?= $base ?>/css/users.css">

    <link rel="stylesheet" href="<?= $base ?>/css/navigation.css?v=<?= filemtime(__DIR__ . '/../../css/navigation.css') ?>">

    <style>
        .shell > .main {
            margin-left: 0;
            margin-right: 0;
            max-width: none;
            font-family: 'DM Sans', sans-serif;
        }
        .users-table td,
        .users-table td b,
        .users-table td small {
            font-family: 'DM Sans', sans-serif;
        }
    </style>

    <link rel="stylesheet" href="<?= $base ?>/css/workspace-polish.css?v=<?= filemtime(__DIR__ . '/../../css/workspace-polish.css') ?>">
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>
</head>

<body>

<div class="shell">

    <!-- SIDEBAR -->
    <aside class="side">

        <div class="brand text-lg mb-9">
            <img class="prism-logo" width="32" height="32" style="width:32px;height:32px;max-width:32px;max-height:32px;object-fit:contain;background:#fff;border-radius:8px;padding:2px;box-sizing:border-box;flex:none;" src="/prism_prototype/PRISM_PROTOTYPE/assets/prism-logo.png" alt="">
            <img class="prism-wordmark" width="136" height="42" style="width:136px;height:42px;max-width:136px;max-height:42px;object-fit:contain;display:block;flex:none;" src="/prism_prototype/PRISM_PROTOTYPE/assets/prism-wordmark-light.png" alt="PRISM Phone Repair Inventory Management">
        </div>

        <div class="session mb-5 px-2">
            <span class="text-[10px] font-bold tracking-widest text-slate-500">WORKSPACE</span>
            <div class="mt-1 text-sm text-white font-semibold"><?= inv_h($role) ?></div>
        </div>

        <nav id="nav-list" class="flex-1">
            <?php foreach ($navItems as [$navLabel, $navIcon, $navHref]): ?>
            <a class="nav<?= $navLabel === 'Inventory' ? ' active' : '' ?>" href="<?= inv_h($navHref) ?>">
                <i data-lucide="<?= inv_h($navIcon) ?>" width="18"></i>
                <span class="txt"><?= inv_h($navLabel) ?></span>
            </a>
            <?php endforeach; ?>
        </nav>

        <form method="post">
            <input type="hidden" name="action" value="logout">
            <button id="signout-side" class="nav w-full" type="submit">
                <i data-lucide="log-out" width="18"></i>
                <span class="txt">Sign out</span>
            </button>
        </form>

    </aside>

    <!-- MAIN -->
    <main class="main">

        <header class="top">
            <div>
                <p class="eyebrow"><?= inv_h(strtoupper($role)) ?> ACCESS</p>
                <h1 class="text-3xl font-bold mt-1">Inventory</h1>
            </div>

            <div class="flex gap-2 items-center">
                <button id="profile-button" class="btn secondary profile-chip" type="button">
                    <span id="avatar" class="user-avatar"><?= inv_h($initials) ?></span>
                    <span id="profile-name"><?= inv_h($name) ?></span>
                    <i data-lucide="chevron-down" width="15"></i>
                </button>
            </div>
        </header>

        <!-- STOCK SUMMARY -->
        <section class="stats">
            <article class="stat-card violet">
                <span class="stat-icon"><i data-lucide="boxes" width="18"></i></span>
                <span>Parts tracked</span>
                <strong><?= number_format((int)$stats['total']) ?></strong>
                <small>Items in catalogue</small>
            </article>

            <article class="stat-card amber">
                <span class="stat-icon"><i data-lucide="triangle-alert" width="18"></i></span>
                <span>Low stock</span>
                <strong><?= number_format((int)$stats['low']) ?></strong>
                <small>At or below minimum</small>
            </article>

            <article class="stat-card teal">
                <span class="stat-icon"><i data-lucide="package-x" width="18"></i></span>
                <span>Out of stock</span>
                <strong><?= number_format((int)$stats['out_count']) ?></strong>
                <small>Need restocking</small>
            </article>
        </section>

        <!-- INVENTORY LIST -->
        <section class="card users-panel">

            <div class="users-toolbar">
                <form class="users-filters standard-filter-grid" data-inventory-filters>

                    <label class="filter-control">Search
                    <span class="search-input-wrap">
                    <input name="q" class="field" type="search"
                           value="<?= inv_h($search) ?>"
                           placeholder="Search product, SKU, brand or device"
                           aria-label="Search inventory">
                    <button class="search-icon-button" type="submit" aria-label="Search inventory" title="Search"><i data-lucide="search" width="16"></i></button>
                    </span>
                    </label>

                    <label class="filter-control">Category
                    <select name="category" class="field" aria-label="Filter by category">
                        <option value="">All categories</option>
                        <?php foreach ($categoryOptions as $categoryOption): ?>
                        <option value="<?= inv_h($categoryOption) ?>" <?= $categoryFilter === $categoryOption ? 'selected' : '' ?>>
                            <?= inv_h($categoryOption) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    </label>

                    <label class="filter-control">Stock status
                    <select name="stock" class="field" aria-label="Filter by stock status">
                        <option value="">All stock statuses</option>
                        <option value="in" <?= $stockFilter === 'in' ? 'selected' : '' ?>>In stock</option>
                        <option value="low" <?= $stockFilter === 'low' ? 'selected' : '' ?>>Low stock</option>
                        <option value="out" <?= $stockFilter === 'out' ? 'selected' : '' ?>>Out of stock</option>
                    </select>
                    </label>

                    <button class="btn ghost filter-clear-button" type="button" data-clear-inventory-filters>Clear</button>

                </form>
            </div>

            <p id="inventory-feedback"
               class="<?= $flash ? 'flash ' . inv_h($flash[0]) : '' ?>"
               role="status"
               aria-live="polite"><?= $flash ? inv_h($flash[1]) : '' ?></p>

            <div class="table-wrap">
                <table class="users-table">

                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Product</th>
                            <th>Category</th>
                            <th>Brand</th>
                            <th>Availability</th>
                            <th>Price</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php while ($part = $parts->fetch_assoc()):
                        [$stockLabel, $stockClass] = inv_stock_state((int)$part['quantity'], (int)$part['minimum_stock']);
                        $searchIndex = implode(' ', [$part['sku'], $part['parts_name'], $part['parts_brand'], $part['parts_category'], $part['parts_compatible_device']]);
                        $stockIndex = (int)$part['quantity'] === 0 ? 'out' : ((int)$part['quantity'] <= (int)$part['minimum_stock'] ? 'low' : 'in'); ?>

                        <tr data-inventory-row data-search="<?= inv_h($searchIndex) ?>" data-category="<?= inv_h($part['parts_category']) ?>" data-stock="<?= $stockIndex ?>">
                            <td><?= inv_h($part['sku']) ?></td>
                            <td>
                                <b><?= inv_h($part['parts_name']) ?></b>
                                <small class="mini-label"><?= inv_h($part['parts_compatible_device']) ?></small>
                            </td>
                            <td><?= inv_h($part['parts_category']) ?></td>
                            <td><?= inv_h($part['parts_brand']) ?></td>
                            <td>
                                <span class="pill <?= inv_h($stockClass) ?>"><?= inv_h($stockLabel) ?></span>
                                <small class="mini-label">Available: <?= inv_h($part['quantity']) ?></small>
                            </td>
                            <td>RM <?= number_format((float)$part['parts_price'], 2) ?></td>
                        </tr>

                    <?php endwhile; ?>
                        <tr data-inventory-empty <?= $parts->num_rows ? 'hidden' : '' ?>>
                            <td colspan="<?= $columnCount ?>" class="text-center py-8">No matching parts found.</td>
                        </tr>
                    </tbody>

                </table>
            </div>

            <nav class="standard-pager" data-inventory-pager aria-label="Inventory pages"></nav>

        </section>

    </main>

</div>

<div id="overlay-root" class="hidden"></div>
<div id="toast-root" aria-live="polite"></div>

<script src="<?= $base ?>/js/profile.js?v=<?= filemtime(__DIR__ . '/../../js/profile.js') ?>"></script>
<script src="<?= $base ?>/js/inventory-filter.js?v=<?= filemtime(__DIR__ . '/../../js/inventory-filter.js') ?>" defer></script>

<script>
    if (window.lucide) {
        lucide.createIcons();
    }
</script>

</body>

</html>
