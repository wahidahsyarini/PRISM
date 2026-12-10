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

<<<<<<< Updated upstream
$sql = "
    SELECT
        parts_id, sku, parts_name, parts_brand, parts_category,
        parts_compatible_device, quantity, minimum_stock, parts_price, parts_status
    FROM parts
    WHERE
        (? = '' OR (
            sku LIKE ?
            OR parts_name LIKE ?
            OR parts_brand LIKE ?
            OR parts_category LIKE ?
            OR parts_compatible_device LIKE ?
        ))
        AND (? = '' OR parts_category = ?)
        AND (
            ? = ''
            OR (? = 'in' AND quantity > minimum_stock)
            OR (? = 'low' AND quantity > 0 AND quantity <= minimum_stock)
            OR (? = 'out' AND quantity = 0)
        )
    ORDER BY parts_name
";
$like = '%' . $search . '%';
$statement = $link->prepare($sql);
$statement->bind_param('ssssssssssss', $search, $like, $like, $like, $like, $like, $categoryFilter, $categoryFilter, $stockFilter, $stockFilter, $stockFilter, $stockFilter);
$statement->execute();
$parts = $statement->get_result();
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
];
// TODO: add Sales link once the page path is confirmed, e.g.
// $navItems[] = ['Sales', 'shopping-cart', $base.'/views/.../sales_salesperson.php'];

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

    <link rel="stylesheet" href="<?= $base ?>/css/style.css">
    <link rel="stylesheet" href="<?= $base ?>/css/inventory.css?v=<?= filemtime(__DIR__ . '/../../css/inventory.css') ?>">
    <!-- Users stylesheet loads LAST so layout, fonts and table match the Users page -->
    <link rel="stylesheet" href="<?= $base ?>/css/users.css">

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

    <script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>
</head>

<body>

<div class="shell">

    <!-- SIDEBAR -->
    <aside class="side">

        <div class="brand text-lg mb-9">
            <span class="mark">P</span>
            <span>PRISM</span>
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
                <button class="btn secondary" type="button" aria-label="Notifications">
                    <i data-lucide="bell" width="18"></i>
                </button>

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
                <form class="users-filters" method="get">

                    <input name="q" class="field" type="search"
                           value="<?= inv_h($search) ?>"
                           placeholder="Search product, SKU, brand or device"
                           aria-label="Search inventory">

                    <select name="category" class="field" aria-label="Filter by category" onchange="this.form.submit()">
                        <option value="">All categories</option>
                        <?php foreach ($categoryOptions as $categoryOption): ?>
                        <option value="<?= inv_h($categoryOption) ?>" <?= $categoryFilter === $categoryOption ? 'selected' : '' ?>>
                            <?= inv_h($categoryOption) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>

                    <select name="stock" class="field" aria-label="Filter by stock status" onchange="this.form.submit()">
                        <option value="">All stock statuses</option>
                        <option value="in" <?= $stockFilter === 'in' ? 'selected' : '' ?>>In stock</option>
                        <option value="low" <?= $stockFilter === 'low' ? 'selected' : '' ?>>Low stock</option>
                        <option value="out" <?= $stockFilter === 'out' ? 'selected' : '' ?>>Out of stock</option>
                    </select>

                    <?php if ($search !== '' || $categoryFilter !== '' || $stockFilter !== ''): ?>
                    <a class="btn secondary" href="<?= inv_h(basename(__FILE__)) ?>">Clear</a>
                    <?php endif; ?>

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
                    <?php if (!$parts->num_rows): ?>

                        <tr>
                            <td colspan="<?= $columnCount ?>" class="text-center py-8">No matching parts found.</td>
                        </tr>

                    <?php else: while ($part = $parts->fetch_assoc()):
                        [$stockLabel, $stockClass] = inv_stock_state((int)$part['quantity'], (int)$part['minimum_stock']); ?>

                        <tr>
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

                    <?php endwhile; endif; ?>
                    </tbody>

                </table>
            </div>

        </section>

    </main>

</div>

<div id="overlay-root" class="hidden"></div>
<div id="toast-root" aria-live="polite"></div>

<script src="<?= $base ?>/js/profile.js?v=<?= filemtime(__DIR__ . '/../../js/profile.js') ?>"></script>

<script>
    if (window.lucide) {
        lucide.createIcons();
    }
</script>

</body>

</html>
=======
$deviceOptions=[];$deviceQuery=$link->query("SELECT DISTINCT parts_compatible_device FROM parts WHERE parts_compatible_device IS NOT NULL AND parts_compatible_device<>'' ORDER BY parts_compatible_device");foreach($deviceQuery->fetch_all(MYSQLI_ASSOC) as $deviceRow){foreach(explode(',',(string)$deviceRow['parts_compatible_device']) as $deviceName){$deviceName=trim($deviceName);if($deviceName!=='')$deviceOptions[$deviceName]=$deviceName;}}$deviceOptions=array_values($deviceOptions);sort($deviceOptions,SORT_NATURAL|SORT_FLAG_CASE);$deviceValues=$edit?array_values(array_filter(array_map('trim',explode(',',(string)$edit['parts_compatible_device'])))):[''];if(!$deviceValues)$deviceValues=[''];$flash=$_SESSION['inv_flash']??null;unset($_SESSION['inv_flash']);$label=$pageRole==='admin'?'Inventory control':($pageRole==='technician'?'Parts for repairs':'Product availability');$initials=strtoupper(substr((string)$user['name'],0,1));
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=inv_h($label)?> · PRISM</title><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Mono:wght@700&display=swap" rel="stylesheet"><script src="https://cdn.tailwindcss.com/3.4.17"></script><script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script><link rel="stylesheet" href="/prism_prototype/PRISM_PROTOTYPE/css/style.css"><link rel="stylesheet" href="../../css/inventory-page.css?v=9"><link rel="stylesheet" href="../../css/inventory.css?v=<?=filemtime(__DIR__.'/../../css/inventory.css')?>"><script src="../../js/inventory.js?v=<?=filemtime(__DIR__.'/../../js/inventory.js')?>" defer></script><script src="../../js/inventory-validation.js?v=2" defer></script></head><body><div class="shell"><?php $activePage = 'Inventory'; include __DIR__ . '/../../navigation.php'; ?><main class="main"><header class="top">
    <div>
        <p class="eyebrow">PRISM OPERATIONS</p>
        <h1 id="page-title" class="text-3xl font-bold mt-1"><?=inv_h($label)?></h1>
    </div>
    <div class="flex gap-2 items-center flex-wrap">
        <button id="notification-button" class="btn secondary" type="button" aria-label="Notifications"><i data-lucide="bell" width="17"></i></button>
        <button id="profile-button" class="btn secondary" type="button">
            <span id="avatar" class="rounded-full bg-slate-800 text-white w-6 h-6 inline-flex items-center justify-center text-xs"><?=inv_h($initials)?></span>
            <span id="profile-name" class="mobile-hide"><?=inv_h($user['name'])?></span>
            <i data-lucide="chevron-down" width="15"></i>
        </button>
    </div>
</header>
<?php if($flash):?><div class="flash <?=inv_h($flash[0])?>"><?=inv_h($flash[1])?></div><?php endif?><div class="welcome"><div><span class="promo-tag"><?=strtoupper(inv_h($pageRole))?> WORKSPACE</span><h2><?=$pageRole==='admin'?'Know what is on every shelf.':($pageRole==='technician'?'Find the right part for the repair.':'Check availability before promising it.')?></h2><p class="role-note"><?=$pageRole==='admin'?'Manage the catalogue, prices, and stock levels.':($pageRole==='technician'?'Look up active parts and record usage for your open repair jobs.':'Check active products and record customer sales.')?></p></div><?php if($pageRole==='admin'):?><a class="btn primary" href="?action=new">＋ Add inventory part</a><?php endif?></div><section class="stats"><article class="stat-card violet"><span class="stat-icon">▦</span><span>Parts tracked</span><strong><?=number_format((int)$stats['total'])?></strong><small>Items in catalogue</small></article><article class="stat-card amber"><span class="stat-icon">!</span><span>Low stock</span><strong><?=number_format((int)$stats['low'])?></strong><small>At or below minimum</small></article><article class="stat-card teal"><span class="stat-icon">○</span><span>Out of stock</span><strong><?=number_format((int)$stats['out_count'])?></strong><small>Need restocking</small></article><?php if($pageRole==='admin'):?><article class="stat-card blue"><span class="stat-icon">RM</span><span>Stock value</span><strong>RM <?=number_format((float)$stats['value'],2)?></strong><small>Current sell price value</small></article><?php endif?></section>
<?php if($pageRole==='admin'&&(isset($_GET['action'])||$edit)):?><div class="inv-modal-backdrop" id="inventoryModal" role="dialog" aria-modal="true" aria-labelledby="inventoryModalTitle"><section class="card form-card inv-modal"><div class="section-head"><div><span class="eyebrow"><?=$edit?'EDIT PART':'NEW PART'?></span><h2 id="inventoryModalTitle"><?=$edit?'Update inventory details':'Add a part to inventory'?></h2></div><a class="close-link" href="<?=inv_h(basename(__FILE__))?>" aria-label="Close">×</a></div><form class="grid-form" method="post"><input type="hidden" name="csrf" value="<?=inv_h(inv_csrf())?>"><input type="hidden" name="action" value="<?=$edit?'update':'create'?>"><input type="hidden" name="id" value="<?=inv_h($edit['parts_id']??'')?>"><label>SKU<input class="input" name="sku" value="<?=inv_h($edit['sku']??'')?>" required></label><label>Part name<input class="input" name="name" value="<?=inv_h($edit['parts_name']??'')?>" required></label><?php $categoryOptions=['Parts','Screen','Battery','Charging','Camera','Speaker','Accessory','Consumables','Tools'];$savedCategory=(string)($edit['parts_category']??'Parts');$knownCategory=in_array($savedCategory,$categoryOptions,true); ?><label>Category<select class="input" name="category" id="categorySelect" required><option value="">Select category</option><?php foreach($categoryOptions as $option):?><option value="<?=inv_h($option)?>" <?=$knownCategory&&$savedCategory===$option?'selected':''?>><?=inv_h($option)?></option><?php endforeach?><option value="Other" <?=!$knownCategory?'selected':''?>>Other</option></select></label><label id="otherCategoryWrap" style="<?=$knownCategory?'display:none':''?>">Other category<input class="input" id="otherCategoryInput" name="category_other" value="<?=!$knownCategory?inv_h($savedCategory):''?>" <?=!$knownCategory?'required':''?> placeholder="Enter category"></label><label>Brand<input class="input" name="brand" value="<?=inv_h($edit['parts_brand']??'')?>"></label><div class="device-field"><span class="field-label">Compatible devices</span><div id="deviceFields"><?php foreach($deviceValues as $deviceValue):?><div class="device-row"><input class="input" name="devices[]" list="compatibleDeviceOptions" value="<?=inv_h($deviceValue)?>" placeholder="Choose or enter a device"><button class="device-remove" type="button" aria-label="Remove device field">−</button></div><?php endforeach?></div><button class="btn ghost sm" type="button" id="addDeviceButton">＋ Add device</button><small class="field-hint">Choose a suggestion or type a compatible device model.</small><datalist id="compatibleDeviceOptions"><?php foreach($deviceOptions as $deviceOption):?><option value="<?=inv_h($deviceOption)?>"><?php endforeach?></datalist></div><label>Price (RM)<input class="input" type="number" step=".01" min="0" name="price" value="<?=inv_h($edit['parts_price']??'0.00')?>"></label><label>Quantity<input class="input" type="number" min="0" name="quantity" value="<?=inv_h($edit['quantity']??0)?>"></label><label>Minimum stock<input class="input" type="number" min="0" name="minimum_stock" value="<?=inv_h($edit['minimum_stock']??5)?>"></label><div class="form-actions"><a class="btn ghost" href="<?=inv_h(basename(__FILE__))?>">Cancel</a><button class="btn primary">Save part →</button></div></form></section></div><?php endif?><section class="card table-card"><form class="search inventory-filters" method="get">
    <span aria-hidden="true">⌕</span>
    <input name="q" value="<?=inv_h($search)?>" placeholder="Search part, SKU, brand, device, or category" aria-label="Search inventory">
    <select name="category" aria-label="Filter by category">
        <option value="">All categories</option>
        <?php foreach($categoryOptions as $categoryOption):?><option value="<?=inv_h($categoryOption)?>" <?=$categoryFilter===$categoryOption?'selected':''?>><?=inv_h($categoryOption)?></option><?php endforeach?>
    </select>
    <select name="stock" aria-label="Filter by stock status">
        <option value="">Any stock status</option>
        <option value="in" <?=$stockFilter==='in'?'selected':''?>>In stock</option>
        <option value="low" <?=$stockFilter==='low'?'selected':''?>>Low stock</option>
        <option value="out" <?=$stockFilter==='out'?'selected':''?>>Out of stock</option>
    </select>
    <button class="btn ghost sm" type="submit">Filter</button>
    <?php if($search!==''||$categoryFilter!==''||$stockFilter!==''):?><a class="text-link" href="<?=inv_h(basename(__FILE__))?>">Clear</a><?php endif?>
</form><div class="table-wrap"><table class="inventory-table"><thead><tr><?php if($pageRole==='admin'):?><th>SKU</th><th>Part</th><th>Category</th><th>Brand</th><th>Compatible device</th><th>Qty</th><th>Minimum</th><th>Price</th><th>Status</th><th>Actions</th><?php elseif($pageRole==='technician'):?><th>SKU</th><th>Part</th><th>Device compatibility</th><th>Category</th><th>Available</th><?php else:?><th>SKU</th><th>Product</th><th>Category</th><th>Brand</th><th>Availability</th><th>Price</th><?php endif?></tr></thead><tbody><?php if(!$parts->num_rows):?><tr><td colspan="10" class="empty-row">No matching parts found.</td></tr><?php else:while($part=$parts->fetch_assoc()):$low=(int)$part['quantity']<=(int)$part['minimum_stock'];[$stockLabel,$stockClass]=inv_stock_state((int)$part['quantity'],(int)$part['minimum_stock']);?><tr><td><span class="mono"><?=inv_h($part['sku'])?></span></td><td><b><?=inv_h($part['parts_name'])?></b><?php if($pageRole==='salesperson'):?><small class="mini-label"><?=inv_h($part['parts_compatible_device'])?></small><?php endif?></td><?php if($pageRole==='admin'):?><td><?=inv_h($part['parts_category'])?></td><td><?=inv_h($part['parts_brand'])?></td><td><?=inv_h($part['parts_compatible_device'])?></td><td><span class="stock <?=$low?'low':''?>"><?=inv_h($part['quantity'])?></span></td><td><?=inv_h($part['minimum_stock'])?></td><td>RM <?=number_format((float)$part['parts_price'],2)?></td><td><span class="pill <?=inv_h($stockClass)?>"><?=inv_h($stockLabel)?></span></td><td><div class="row-actions"><a class="icon-btn" title="Edit" href="?edit=<?=$part['parts_id']?>">✎</a><form method="post" onsubmit="return confirm('Delete this part?')"><input type="hidden" name="csrf" value="<?=inv_h(inv_csrf())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$part['parts_id']?>"><button class="icon-btn delete" title="Delete">⌫</button></form></div></td><?php elseif($pageRole==='technician'):?><td><?=inv_h($part['parts_compatible_device'])?></td><td><?=inv_h($part['parts_category'])?></td><td><span class="pill <?=inv_h($stockClass)?>"><?=inv_h($stockLabel)?></span><small class="mini-label">Qty: <?=inv_h($part['quantity'])?></small></td><?php else:?><td><?=inv_h($part['parts_category'])?></td><td><?=inv_h($part['parts_brand'])?></td><td><span class="pill <?=inv_h($stockClass)?>"><?=inv_h($stockLabel)?></span><small class="mini-label">Available: <?=inv_h($part['quantity'])?></small></td><td><b>RM <?=number_format((float)$part['parts_price'],2)?></b></td><?php endif?></tr><?php endwhile;endif?></tbody></table></div></section></main></div><div id="overlay-root" class="hidden"></div><div id="toast-root" aria-live="polite"></div><script src="../../js/dashboard.js?v=<?=filemtime(__DIR__.'/../../js/dashboard.js')?>"></script><script src="../../js/profile.js?v=<?=filemtime(__DIR__.'/../../js/profile.js')?>"></script><script>initializeDashboardHeader(<?=json_encode((string)$user['name'])?>, <?=json_encode($initials)?>);</script></body></html>
>>>>>>> Stashed changes
