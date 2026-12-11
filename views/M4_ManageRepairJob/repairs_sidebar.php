<?php

$sbRole  = ucwords(strtolower(str_replace('_', ' ', trim($_SESSION['role'] ?? ''))));
$sbAdmin = $sbRole === 'Shop Admin';
$sbCanPurchase = $sbAdmin || $sbRole === 'Technician';

if ($sbRole === 'Technician') {
    $sbInventory = 'technician_inventory.php';
    $sbRepairs   = 'repairs_technician.php';
} elseif ($sbRole === 'Salesperson') {
    $sbInventory = 'salesperson_inventory.php';
    $sbRepairs   = 'repairs_salesperson.php';
} else {
    $sbInventory = 'admin_inventory.php';
    $sbRepairs   = 'repairs_admin.php';
}
?>
<aside class="side" aria-label="Primary navigation">
    <div class="brand" style="font-size:18px;margin-bottom:36px">
        <img class="prism-logo" width="32" height="32" style="width:32px;height:32px;max-width:32px;max-height:32px;object-fit:contain;background:#fff;border-radius:8px;padding:2px;box-sizing:border-box;flex:none;" src="/prism_prototype/PRISM_PROTOTYPE/assets/prism-logo.png" alt=""><img class="prism-wordmark" width="136" height="42" style="width:136px;height:42px;max-width:136px;max-height:42px;object-fit:contain;display:block;flex:none;" src="/prism_prototype/PRISM_PROTOTYPE/assets/prism-wordmark-light.png" alt="PRISM Phone Repair Inventory Management">
    </div>

    <div class="session" style="margin-bottom:20px;padding:0 8px">
        <span style="font-size:10px;font-weight:700;letter-spacing:.1em;color:#64748b">WORKSPACE</span>
        <div style="margin-top:4px;font-size:14px;color:#fff;font-weight:600"><?= htmlspecialchars($sbRole) ?></div>
    </div>

    <nav id="nav-list" style="flex:1">
        <a class="nav" href="../../dashboard.php">
            <i data-lucide="layout-dashboard" width="18"></i><span class="txt">Dashboard</span>
        </a>
        <?php if ($sbAdmin): ?>
            <a class="nav" href="../M1_UserRoleManagement/users.php">
                <i data-lucide="users" width="18"></i><span class="txt">Users</span>
            </a>
        <?php endif; ?>
        <a class="nav" href="../M2_ManageInventory/<?= $sbInventory ?>">
            <i data-lucide="package" width="18"></i><span class="txt">Inventory</span>
        </a>
        <?php if ($sbCanPurchase): ?>
            <a class="nav" href="../M3_SupplierPurchasing/purchasing.php">
                <i data-lucide="truck" width="18"></i><span class="txt">Purchasing</span>
            </a>
        <?php endif; ?>        <a class="nav active" href="<?= $sbRepairs ?>">
            <i data-lucide="wrench" width="18"></i><span class="txt">Repairs</span>
        </a>
    </nav>

    <button id="signout-side" class="nav" type="button">
        <i data-lucide="log-out" width="18"></i><span class="txt">Sign out</span>
    </button>
</aside>

<script>
document.getElementById('signout-side').addEventListener('click', () => {
    fetch('../../api/logout.php', { method: 'POST', credentials: 'same-origin' })
        .finally(() => location.replace('../../index.php'));
});
</script>

<!-- Header: same as the dashboard (notification + profile) -->
<template id="headerTpl">
    <div style="display:flex;gap:8px;align-items:center">
        <button id="notification-button" class="btn secondary" type="button" aria-label="Notifications">
            <i data-lucide="bell" width="17"></i>
        </button>
        <button id="profile-button" class="btn secondary" type="button" style="display:inline-flex;align-items:center;gap:8px">
            <span id="avatar" style="width:24px;height:24px;border-radius:50%;background:#1e293b;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:12px"></span>
            <span id="profile-name" class="mobile-hide"><?= htmlspecialchars($_SESSION['name'] ?? '') ?></span>
            <i data-lucide="chevron-down" width="15"></i>
        </button>
    </div>
</template>

<dialog id="notifications" class="modal">
    <div class="modal-head">
        <h3>Notifications</h3>
        <button type="button" class="x" onclick="this.closest('dialog').close()">&times;</button>
    </div>
    <div class="modal-body">
        <p class="muted">Notifications will be connected after the relevant modules are integrated.</p>
    </div>
</dialog>
<div id="toast-root" aria-live="polite"></div>

<script src="../../js/profile.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const oldName = document.querySelector('.top > .muted');
    if (!oldName) return;
    oldName.replaceWith(document.getElementById('headerTpl').content.cloneNode(true));

    const el = id => document.getElementById(id);
    el('avatar').textContent = el('profile-name').textContent.trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase();
    el('profile-button').addEventListener('click', window.PRISMProfile.open);
    el('notification-button').addEventListener('click', () => el('notifications').showModal());
    lucide.createIcons();

    // saved avatar initials, like the dashboard
    fetch('../../api/session.php', { credentials: 'same-origin', cache: 'no-store' })
        .then(r => r.json())
        .then(r => { if (r.user?.initials) el('avatar').textContent = r.user.initials; })
        .catch(() => {});
});
</script>


<style>
    #filterForm input.input, #filterForm select.input { font-size: 13px !important; font-weight: 400 !important; color: #64748b !important; }
    #filterForm input.input::placeholder              { font-size: 13px !important; font-weight: 400 !important; color: #a8b4c4 !important; }
</style>