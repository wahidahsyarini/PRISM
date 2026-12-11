<?php
session_start();

// Check authentication
if (empty($_SESSION['user_id'])) {
    header('Location: /prism_prototype/PRISM_PROTOTYPE/index.php');
    exit;
}

// Role-based access control
if (!in_array($_SESSION['role'] ?? '', ['Shop Admin'], true)) {
    http_response_code(403);
    exit('Access denied.');
}

$name = $_SESSION['name'] ?? 'User';
$role = $_SESSION['role'] ?? '';
$initials = '';

// Generate user initials
foreach (array_slice(preg_split('/\s+/', trim($name)), 0, 2) as $part) {
    $initials .= strtoupper(substr($part, 0, 1));
}

// Prevent XSS
function safe($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>PRISM - Users</title>

    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Mono:wght@700&display=swap"
          rel="stylesheet">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com/3.4.17"></script>

    <!-- PRISM Stylesheets -->
    <link rel="stylesheet"
          href="/prism_prototype/PRISM_PROTOTYPE/css/style.css?v=<?= filemtime(__DIR__ . '/../../css/style.css') ?>">

    <link rel="stylesheet"
          href="/prism_prototype/PRISM_PROTOTYPE/css/users.css?v=<?= filemtime(__DIR__ . '/../../css/users.css') ?>">

    <link rel="stylesheet" href="/prism_prototype/PRISM_PROTOTYPE/css/navigation.css?v=<?= filemtime(__DIR__ . '/../../css/navigation.css') ?>">
    <link rel="stylesheet" href="/prism_prototype/PRISM_PROTOTYPE/css/workspace-polish.css?v=<?= filemtime(__DIR__ . '/../../css/workspace-polish.css') ?>">

    <!-- Lucide Icons -->
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>

</head>

<body>

<div class="shell">

    <!-- ================= SIDEBAR ================= -->

    <aside class="side">

        <!-- PRISM Logo -->
        <div class="brand text-lg mb-9">

            <img class="prism-logo" width="32" height="32" style="width:32px;height:32px;max-width:32px;max-height:32px;object-fit:contain;background:#fff;border-radius:8px;padding:2px;box-sizing:border-box;flex:none;" src="/prism_prototype/PRISM_PROTOTYPE/assets/prism-logo.png" alt="">

            <img class="prism-wordmark" width="136" height="42" style="width:136px;height:42px;max-width:136px;max-height:42px;object-fit:contain;display:block;flex:none;" src="/prism_prototype/PRISM_PROTOTYPE/assets/prism-wordmark-light.png" alt="PRISM Phone Repair Inventory Management">

        </div>

        <!-- Workspace -->
        <div class="session mb-5 px-2">

            <span class="text-[10px] font-bold tracking-widest text-slate-500">
                WORKSPACE
            </span>

            <div class="mt-1 text-sm text-white font-semibold">

                <?= safe($role) ?>

            </div>

        </div>

        <!-- Navigation -->
        <nav id="nav-list" class="flex-1">

            <!-- Dashboard -->
            <a class="nav"
               href="/prism_prototype/PRISM_PROTOTYPE/dashboard.php">

                <i data-lucide="layout-dashboard"
                   width="18"></i>

                <span class="txt">Dashboard</span>

            </a>

            <!-- Users -->
            <a class="nav active"
               href="/prism_prototype/PRISM_PROTOTYPE/views/M1_UserRoleManagement/users.php">

                <i data-lucide="users"
                   width="18"></i>

                <span class="txt">Users</span>

            </a>

            <!-- Inventory -->
            <a class="nav"
               href="/prism_prototype/PRISM_PROTOTYPE/views/M2_ManageInventory/admin_inventory.php">

                <i data-lucide="package"
                   width="18"></i>

                <span class="txt">Inventory</span>

            </a>

            <!-- Purchasing -->
            <a class="nav" href="/prism_prototype/PRISM_PROTOTYPE/views/M3_SupplierPurchasing/purchasing.php">
                <i data-lucide="truck" width="18"></i>
                <span class="txt">Purchasing</span>
            </a>
            <!-- Repairs -->
            <a class="nav"
                href="/prism_prototype/PRISM_PROTOTYPE/views/M4_ManageRepairJob/repairs_admin.php">
                <i data-lucide="wrench"
                   width="18"></i>

                <span class="txt">Repairs</span>

            </a>

        </nav>

        <!-- Sign Out -->
        <button id="signout-side"
                class="nav"
                type="button">

            <i data-lucide="log-out"
               width="18"></i>

            <span class="txt">Sign out</span>

        </button>

    </aside>

    <!-- ================= MAIN CONTENT ================= -->

    <main class="main">

        <!-- Header -->
        <header class="top">

            <div>

                <p class="eyebrow">

                    SHOP ADMIN ACCESS

                </p>

                <h1 class="text-3xl font-bold mt-1">

                    Users

                </h1>

            </div>

            <!-- Header Actions -->
            <div class="flex gap-2 items-center">

                <!-- User Profile -->
                <button id="profile-button"
                        class="btn secondary profile-chip"
                        type="button">

                    <span id="avatar" class="user-avatar">

                        <?= safe($initials) ?>

                    </span>

                    <span id="profile-name">

                        <?= safe($name) ?>

                    </span>

                    <i data-lucide="chevron-down"
                       width="15"></i>

                </button>

            </div>

        </header>

        <section class="summary-grid" aria-label="User account summary">
            <article class="summary-card violet">
                <span class="summary-icon"><i data-lucide="users" width="18"></i></span>
                <span class="summary-label">Total users</span>
                <strong id="users-summary-total">—</strong>
                <small>Accounts in PRISM</small>
            </article>
            <article class="summary-card teal">
                <span class="summary-icon"><i data-lucide="user-round-check" width="18"></i></span>
                <span class="summary-label">Active accounts</span>
                <strong id="users-summary-active">—</strong>
                <small>Ready to access the workspace</small>
            </article>
            <article class="summary-card amber">
                <span class="summary-icon"><i data-lucide="user-round-x" width="18"></i></span>
                <span class="summary-label">Inactive accounts</span>
                <strong id="users-summary-inactive">—</strong>
                <small>Accounts currently disabled</small>
            </article>
        </section>

        <!-- ================= USER MANAGEMENT ================= -->

        <section class="card users-panel">

            <!-- Toolbar -->
            <div class="users-toolbar">

                <!-- Search and Filters -->
                <div class="users-filters standard-filter-grid">

                    <!-- Search User -->
                    <label class="filter-control">Search
                    <span class="search-input-wrap">
                    <input
                        id="user-search"
                        class="field"
                        type="search"
                        placeholder="Search name, username or email"
                    >
                    <button id="user-search-button" class="search-icon-button" type="button" aria-label="Search users" title="Search"><i data-lucide="search" width="16"></i></button>
                    </span>
                    </label>

                    <!-- Role Filter -->
                    <label class="filter-control">Role
                    <select id="user-role"
                            class="field">

                        <option value="">
                            All roles
                        </option>

                        <option value="Shop Admin">
                            Shop Admin
                        </option>

                        <option value="Technician">
                            Technician
                        </option>

                        <option value="Salesperson">
                            Salesperson
                        </option>

                    </select>
                    </label>

                    <!-- Status Filter -->
                    <label class="filter-control">Status
                    <select id="user-status"
                            class="field">

                        <option value="">
                            All statuses
                        </option>

                        <option value="Active">
                            Active
                        </option>

                        <option value="Inactive">
                            Inactive
                        </option>

                    </select>
                    </label>

                    <button id="user-clear-filters" class="btn ghost filter-clear-button clear-filters-button" type="button">Clear</button>

                </div>

                <!-- Add User Button -->
                <button id="add-user"
                        class="btn primary"
                        type="button">

                    <i data-lucide="user-plus"
                       width="17"></i>

                    <span class="toolbar-action-label">Add User</span>

                </button>

            </div>

            <!-- Feedback Message -->
            <p id="users-feedback"
               role="status"
               aria-live="polite">
            </p>

            <!-- Users Table -->
            <div class="table-wrap">

                <table class="users-table">

                    <thead>

                        <tr>

                            <th>User ID</th>

                            <th>Name</th>

                            <th>Username</th>

                            <th>Email</th>

                            <th>Role</th>

                            <th>Account Status</th>

                            <th>Actions</th>

                        </tr>

                    </thead>

                    <tbody id="users-body">

                        <tr>

                            <td colspan="7"
                                class="text-center py-8">

                                Loading users...

                            </td>

                        </tr>

                    </tbody>

                </table>

            </div>

            <!-- Pagination (20 users per page) -->
            <nav id="users-pager"
                 class="flex items-center justify-between gap-3 mt-4 text-sm text-slate-500"
                 aria-label="User list pages"></nav>

        </section>

    </main>

</div>

<!-- Modal Container -->
<div id="overlay-root" class="hidden"></div>

<!-- Toast Container -->
<div id="toast-root" aria-live="polite"></div>

<!-- User Management JavaScript -->
<script src="/prism_prototype/PRISM_PROTOTYPE/js/users.js?v=<?= filemtime(__DIR__ . '/../../js/users.js') ?>"></script>

<!-- Profile popup -->
<script src="/prism_prototype/PRISM_PROTOTYPE/js/profile.js?v=<?= filemtime(__DIR__ . '/../../js/profile.js') ?>"></script>

<!-- Initialize Icons -->
<script>
    if (window.lucide) {
        lucide.createIcons();
    }
</script>

</body>

</html>
