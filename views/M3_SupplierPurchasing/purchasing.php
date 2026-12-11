<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config.php';

if (empty($_SESSION['user_id'])) { header('Location: /prism_prototype/PRISM_PROTOTYPE/index.php'); exit; }

$role    = strtolower((string)($_SESSION['role'] ?? ''));
$isAdmin = $role === 'shop admin';
$isTech  = $role === 'technician';

if (!$isAdmin && !$isTech) {
    http_response_code(403);
    exit('Access denied. Purchasing is only available to Shop Admin and Technician.');
}

$defaultTab = $isAdmin ? 'suppliers' : 'orders';
$tab = ($_GET['tab'] ?? $defaultTab) === 'orders' ? 'orders' : 'suppliers';
$displayName = $_SESSION['name'] ?? 'User';
$initials = '';
foreach (preg_split('/\s+/', trim($displayName)) as $p) {
    if ($p !== '') $initials .= strtoupper(substr($p, 0, 1));
}
$initials = substr($initials ?: 'U', 0, 3);

$cssVer = @filemtime(__DIR__ . '/../../css/style.css') ?: time();
$poVer  = @filemtime(__DIR__ . '/../../css/purchasing.css') ?: time();
$jsVer  = @filemtime(__DIR__ . '/../../js/purchasing.js') ?: time();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PRISM - Purchasing</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Mono:wght@700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com/3.4.17"></script>
    <link rel="stylesheet" href="/prism_prototype/PRISM_PROTOTYPE/css/style.css?v=<?= $cssVer ?>">
    <link rel="stylesheet" href="/prism_prototype/PRISM_PROTOTYPE/css/purchasing.css?v=<?= $poVer ?>">
    <link rel="stylesheet" href="/prism_prototype/PRISM_PROTOTYPE/css/navigation.css?v=<?= filemtime(__DIR__ . '/../../css/navigation.css') ?>">
    <link rel="stylesheet" href="/prism_prototype/PRISM_PROTOTYPE/css/workspace-polish.css?v=<?= filemtime(__DIR__ . '/../../css/workspace-polish.css') ?>">
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>
</head>
<body class="role-<?= $isAdmin ? 'admin' : 'technician' ?>">
<div class="shell">
    <aside class="side" aria-label="Primary navigation">
        <div class="brand text-lg mb-9"><img class="prism-logo" width="32" height="32" style="width:32px;height:32px;max-width:32px;max-height:32px;object-fit:contain;background:#fff;border-radius:8px;padding:2px;box-sizing:border-box;flex:none;" src="/prism_prototype/PRISM_PROTOTYPE/assets/prism-logo.png" alt=""><img class="prism-wordmark" width="136" height="42" style="width:136px;height:42px;max-width:136px;max-height:42px;object-fit:contain;display:block;flex:none;" src="/prism_prototype/PRISM_PROTOTYPE/assets/prism-wordmark-light.png" alt="PRISM Phone Repair Inventory Management"></div>
        <div class="session mb-5 px-2">
            <span class="text-[10px] font-bold tracking-widest text-slate-500">WORKSPACE</span>
            <div class="mt-1 text-sm text-white font-semibold"><?= htmlspecialchars($_SESSION['role'], ENT_QUOTES) ?></div>
        </div>
        <nav id="nav-list" class="flex-1 flex flex-col gap-1">
    <a class="nav" href="/prism_prototype/PRISM_PROTOTYPE/dashboard.php"><i data-lucide="layout-dashboard" width="18"></i><span class="txt">Dashboard</span></a>
    
    <?php if ($isAdmin): ?>
        <a class="nav" href="/prism_prototype/PRISM_PROTOTYPE/views/M1_UserRoleManagement/users.php"><i data-lucide="users" width="18"></i><span class="txt">Users</span></a>
    <?php endif; ?>

    <a class="nav" href="/prism_prototype/PRISM_PROTOTYPE/views/M2_ManageInventory/<?= $isAdmin ? 'admin_inventory.php' : 'technician_inventory.php' ?>"><i data-lucide="package" width="18"></i><span class="txt">Inventory</span></a>
    
    <a class="nav active" href="/prism_prototype/PRISM_PROTOTYPE/views/M3_SupplierPurchasing/purchasing.php?tab=<?= $tab ?>"><i data-lucide="truck" width="18"></i><span class="txt">Purchasing</span></a>
    
    <a class="nav" href="/prism_prototype/PRISM_PROTOTYPE/views/M4_ManageRepairJob/<?= $isAdmin ? 'repairs_admin.php' : 'repairs_technician.php' ?>"><i data-lucide="wrench" width="18"></i><span class="txt">Repairs</span></a>
</nav>
        <button id="signout-side" class="nav" type="button"><i data-lucide="log-out" width="18"></i><span class="txt">Sign out</span></button>
    </aside>

    <main class="main">
        <header class="top">
            <div>
                <p class="eyebrow"><?= htmlspecialchars(strtoupper((string)$_SESSION['role']), ENT_QUOTES) ?> ACCESS</p>
                <h1 class="text-3xl font-bold mt-1">Purchasing</h1>
            </div>
            <button id="profile-button" class="btn secondary profile-chip purchasing-profile" type="button" aria-label="Open profile menu">
                <span id="avatar" class="purchasing-avatar"><?= htmlspecialchars($initials, ENT_QUOTES) ?></span>
                <span id="profile-name"><?= htmlspecialchars($displayName, ENT_QUOTES) ?></span>
                <i data-lucide="chevron-down" width="15"></i>
            </button>
        </header>

        <div id="page-flash"></div>

                <div class="tabs">
            <?php if ($isAdmin): ?>
                <a class="tab <?= $tab === 'suppliers' ? 'active' : '' ?>" href="?tab=suppliers">Suppliers</a>
            <?php endif; ?>
            <a class="tab <?= $tab === 'orders'    ? 'active' : '' ?>" href="?tab=orders">Purchase Orders</a>
        </div>

        <?php if ($tab === 'suppliers'): ?>
        <section class="summary-grid" aria-label="Supplier summary">
            <article class="summary-card violet"><span class="summary-icon"><i data-lucide="building-2" width="18"></i></span><span class="summary-label">Total suppliers</span><strong id="purchasing-summary-total">—</strong><small>Suppliers in the directory</small></article>
            <article class="summary-card teal"><span class="summary-icon"><i data-lucide="badge-check" width="18"></i></span><span class="summary-label">Active suppliers</span><strong id="purchasing-summary-primary">—</strong><small>Approved for purchasing</small></article>
            <article class="summary-card amber"><span class="summary-icon"><i data-lucide="pause-circle" width="18"></i></span><span class="summary-label">Inactive suppliers</span><strong id="purchasing-summary-secondary">—</strong><small>Currently not available</small></article>
        </section>
        <?php else: ?>
        <section class="summary-grid" aria-label="Purchase order summary">
            <article class="summary-card violet"><span class="summary-icon"><i data-lucide="clipboard-list" width="18"></i></span><span class="summary-label">Total purchase orders</span><strong id="purchasing-summary-total">—</strong><small>Orders in the system</small></article>
            <article class="summary-card amber"><span class="summary-icon"><i data-lucide="clock-3" width="18"></i></span><span class="summary-label">Pending orders</span><strong id="purchasing-summary-primary">—</strong><small>Waiting to be received</small></article>
            <article class="summary-card teal"><span class="summary-icon"><i data-lucide="package-check" width="18"></i></span><span class="summary-label">Received orders</span><strong id="purchasing-summary-secondary">—</strong><small>Stock received</small></article>
        </section>
        <?php endif; ?>

        <?php if ($tab === 'suppliers'): ?>
            <?php include __DIR__ . '/partials/suppliers-tab.php'; ?>
        <?php else: ?>
            <?php include __DIR__ . '/partials/orders-tab.php'; ?>
        <?php endif; ?>
    </main>
</div>

<div id="toast-root" aria-live="polite"></div>
<script>window.PRISM_ROLE = <?= json_encode($isAdmin ? 'admin' : 'technician') ?>;</script>
<script src="/prism_prototype/PRISM_PROTOTYPE/js/purchasing.js?v=<?= $jsVer ?>"></script>
<script src="/prism_prototype/PRISM_PROTOTYPE/js/profile.js?v=<?= filemtime(__DIR__ . '/../../js/profile.js') ?>"></script>
<script>if (window.lucide) lucide.createIcons();</script>
</body>
</html>
