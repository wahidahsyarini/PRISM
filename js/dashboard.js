
/* PRISM Dashboard */

const $ = (selector) => document.querySelector(selector);

const escapeHtml = (value) =>
    String(value ?? '').replace(/[&<>"']/g, ch => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    }[ch]));

// Role-Based Access Control
const PERMISSIONS = {
    'Shop Admin': {
        users: true,
        inventory: 'manage',
        purchasing: 'manage',
        repairs: 'manage'
    },

    'Technician': {
        users: false,
        inventory: 'view',
        purchasing: 'view',
        repairs: 'tech'
    },

    'Salesperson': {
        users: false,
        inventory: 'view',
        purchasing: false,
        repairs: 'manage'
    }
};

let activeUser = null;

// Refresh Lucide icons
function iconRefresh() {
    if (window.lucide) {
        lucide.createIcons();
    }
}

// Modal
function modal(title, html) {
    $('#overlay-root').className = 'modal-bg';

    $('#overlay-root').innerHTML = `
        <section class="modal p-5"
                 role="dialog"
                 aria-modal="true">

            <div class="flex items-center justify-between mb-4">

                <h2 class="font-bold text-lg">
                    ${escapeHtml(title)}
                </h2>

                <button type="button"
                        id="close-modal"
                        class="quiet"
                        aria-label="Close">

                    <i data-lucide="x"></i>

                </button>

            </div>

            ${html}

        </section>
    `;

    $('#close-modal').addEventListener(
        'click',
        closeModal
    );

    iconRefresh();
}

function closeModal() {
    $('#overlay-root').className = 'hidden';
    $('#overlay-root').innerHTML = '';
}

// Sidebar Navigation

function makeNavigation(role, options = {}) {

    const activePage = options.activePage || 'Dashboard';
    const repairsDisabled = options.repairsDisabled === true;

    const perms = PERMISSIONS[role] || {};
    const inventoryPage = role === 'Technician'
        ? 'technician_inventory.php'
        : role === 'Salesperson'
            ? 'salesperson_inventory.php'
            : 'admin_inventory.php';

    const repairPage = role === 'Technician'
    ? 'repairs_technician.php'
    : role === 'Salesperson'
        ? 'repairs_salesperson.php'
        : 'repairs_admin.php';
        
    const items = [
        {
            name: 'Dashboard',
            href: '/prism_prototype/PRISM_PROTOTYPE/dashboard.php',
            icon: 'layout-dashboard',
            allowed: true
        },
        {
            name: 'Users',
            href: '/prism_prototype/PRISM_PROTOTYPE/views/M1_UserRoleManagement/users.php',
            icon: 'users',
            allowed: !!perms.users
        },
        {
            name: 'Inventory',
            href: `/prism_prototype/PRISM_PROTOTYPE/views/M2_ManageInventory/${inventoryPage}`,
            icon: 'package',
            allowed: !!perms.inventory
        },
        {
            name: 'Purchasing',
            href: '/prism_prototype/PRISM_PROTOTYPE/views/M3_SupplierPurchasing/purchasing.php',
            icon: 'truck',
            allowed: !!perms.purchasing
        },
        {
            name: 'Repairs',
            href: `/prism_prototype/PRISM_PROTOTYPE/views/M4_ManageRepairJob/${repairPage}`,
            icon: 'wrench',
            allowed: !!perms.repairs,
            disabled: repairsDisabled
        }
    ];

    $('#nav-list').innerHTML = items
        .filter(item => item.allowed)
        .map(item => `
            <a class="nav ${item.name === activePage ? 'active' : ''}"
               href="${item.href}"
               ${item.disabled ? 'aria-disabled="true" title="Repairs are not available in the inventory module" onclick="return false;"' : ''}>

                <i data-lucide="${item.icon}" width="18"></i>

                <span class="txt">${item.name}</span>

            </a>
        `)
        .join('');

    iconRefresh();
}

window.makeNavigation = makeNavigation;

function initializeDashboardHeader(name, initials) {
    const profileName = $('#profile-name');
    const avatar = $('#avatar');
    if (profileName) profileName.textContent = name || '';
    if (avatar) avatar.textContent = initials || '';

    iconRefresh();
}

window.initializeDashboardHeader = initializeDashboardHeader;
window.logout = logout;

// Dashboard Metric Cards
function metric(icon, title, value, description, valueId, descriptionId, href = '') {
    const tag = href ? 'a' : 'article';
    const linkAttrs = href ? `href="${href}" aria-label="View ${escapeHtml(title.toLowerCase())}"` : '';
    return `
        <${tag} class="card metric dashboard-metric${href ? ' is-link' : ''}" ${linkAttrs}>

            <p class="text-sm text-slate-500 font-semibold">
                ${escapeHtml(title)}
            </p>

            <p class="value" id="${valueId}">
                ${escapeHtml(value)}
            </p>

            <p class="text-xs text-slate-500 mt-2" id="${descriptionId}">
                ${escapeHtml(description)}
            </p>

            <span class="dashboard-metric-icon"><i data-lucide="${icon}" width="21" height="21"></i></span>

        </${tag}>
    `;
}

// Render Dashboard
function renderDashboard() {

    $('#page-content').innerHTML = `

        <section class="dashboard-metrics" aria-label="Workspace summary">

            ${metric(
                'wrench',
                'Active Repairs',
                '—',
                'Open and in-progress jobs',
                'dashboard-active-repairs',
                'dashboard-active-repairs-note',
                '/prism_prototype/PRISM_PROTOTYPE/views/M4_ManageRepairJob/' + repairPageForRole(activeUser?.role)
            )}

            ${metric(
                'package',
                'Stock Alerts',
                '—',
                'Parts at or below minimum stock',
                'dashboard-stock-alerts',
                'dashboard-stock-alerts-note',
                '/prism_prototype/PRISM_PROTOTYPE/views/M2_ManageInventory/' + inventoryPageForRole(activeUser?.role)
            )}

            ${metric(
                'truck',
                'Pending Purchase Orders',
                '—',
                'Orders waiting to be received',
                'dashboard-pending-orders',
                'dashboard-pending-orders-note',
                PERMISSIONS[activeUser?.role]?.purchasing ? '/prism_prototype/PRISM_PROTOTYPE/views/M3_SupplierPurchasing/purchasing.php?tab=orders' : ''
            )}

            ${metric(
                'bar-chart-3',
                'Stock activity',
                '—',
                'Sales and repair usage recorded',
                'dashboard-stock-movements',
                'dashboard-stock-movements-note',
                '/prism_prototype/PRISM_PROTOTYPE/views/M2_ManageInventory/' + inventoryPageForRole(activeUser?.role)
            )}

        </section>

        <section class="dashboard-insights-grid" aria-label="Operational insights">
            <article class="card dashboard-panel repair-queue-panel">
                <div class="dashboard-panel-head">
                    <div><p class="dashboard-kicker">REPAIR WORKFLOW</p><h2>Repair queue</h2><p class="dashboard-panel-subtitle" id="repair-queue-summary">Loading current workload…</p></div>
                    <a class="dashboard-text-link" href="/prism_prototype/PRISM_PROTOTYPE/views/M4_ManageRepairJob/${repairPageForRole(activeUser?.role)}">Open repairs <i data-lucide="arrow-up-right" width="15"></i></a>
                </div>
                <div class="dashboard-queue-stats" id="dashboard-repair-stats"></div>
                <div class="dashboard-filter-tabs" role="group" aria-label="Filter repair queue">
                    <button type="button" class="is-active" data-repair-filter="all">All active</button>
                    <button type="button" data-repair-filter="pending">Pending</button>
                    <button type="button" data-repair-filter="in_progress">In progress</button>
                </div>
                <div class="dashboard-list" id="dashboard-repair-list" aria-live="polite"><p class="dashboard-empty">Loading repair jobs…</p></div>
            </article>

            <article class="card dashboard-panel stock-watch-panel">
                <div class="dashboard-panel-head">
                    <div><p class="dashboard-kicker">INVENTORY HEALTH</p><h2>Stock to watch</h2><p class="dashboard-panel-subtitle" id="dashboard-stock-summary">Checking stock levels…</p></div>
                    <a class="dashboard-text-link" href="/prism_prototype/PRISM_PROTOTYPE/views/M2_ManageInventory/${inventoryPageForRole(activeUser?.role)}">Open inventory <i data-lucide="arrow-up-right" width="15"></i></a>
                </div>
                <div class="dashboard-stock-meter" id="dashboard-stock-meter"></div>
                <div class="dashboard-list" id="dashboard-stock-list" aria-live="polite"><p class="dashboard-empty">Loading stock alerts…</p></div>
                <div class="dashboard-insight-callout" id="dashboard-insight-callout"></div>
            </article>
        </section>
    `;

    document.querySelectorAll('[data-repair-filter]').forEach(button => {
        button.addEventListener('click', () => {
            document.querySelectorAll('[data-repair-filter]').forEach(item => item.classList.toggle('is-active', item === button));
            const filter = button.dataset.repairFilter;
            document.querySelectorAll('[data-repair-status]').forEach(row => {
                row.hidden = filter !== 'all' && row.dataset.repairStatus !== filter;
            });
            const visibleRows = [...document.querySelectorAll('[data-repair-status]')].filter(row => !row.hidden);
            const empty = document.querySelector('#dashboard-repair-list .dashboard-empty-filter');
            if (empty) empty.hidden = visibleRows.length > 0;
        });
    });

    iconRefresh();
}

function inventoryPageForRole(role) {
    return role === 'Technician' ? 'technician_inventory.php' : role === 'Salesperson' ? 'salesperson_inventory.php' : 'admin_inventory.php';
}

function repairPageForRole(role) {
    return role === 'Technician' ? 'repairs_technician.php' : role === 'Salesperson' ? 'repairs_salesperson.php' : 'repairs_admin.php';
}

async function loadDashboardSummary() {
    try {
        const response = await fetch('/prism_prototype/PRISM_PROTOTYPE/api/dashboard-summary.php', {
            credentials: 'same-origin',
            cache: 'no-store'
        });
        if (!response.ok) return;
        const result = await response.json();
        if (!result.success || !result.summary) return;

        const fields = [
            ['dashboard-active-repairs', result.summary.active_repairs],
            ['dashboard-stock-alerts', result.summary.stock_alerts],
            ['dashboard-pending-orders', result.summary.pending_orders],
            ['dashboard-stock-movements', result.summary.stock_movements]
        ];
        fields.forEach(([id, value]) => {
            const target = document.getElementById(id);
            if (target) target.textContent = value === null ? '—' : Number(value || 0).toLocaleString();
        });
        const statuses = result.summary.repair_statuses || { pending: 0, in_progress: 0 };
        const pending = Number(statuses.pending || 0);
        const inProgress = Number(statuses.in_progress || 0);
        const activeTotal = pending + inProgress;
        const queueSummary = document.getElementById('repair-queue-summary');
        if (queueSummary) queueSummary.textContent = activeTotal ? `${activeTotal} active ${activeTotal === 1 ? 'job' : 'jobs'} need attention` : 'No active repairs right now';
        const stats = document.getElementById('dashboard-repair-stats');
        if (stats) stats.innerHTML = `
            <div class="queue-stat"><span>Pending</span><strong>${pending.toLocaleString()}</strong></div>
            <div class="queue-stat"><span>In progress</span><strong>${inProgress.toLocaleString()}</strong></div>
            ${activeUser?.role === 'Technician' ? `<div class="queue-stat available"><span>Available to claim</span><strong>${Number(result.summary.available_repairs || 0).toLocaleString()}</strong></div>` : ''}
        `;
        const repairList = document.getElementById('dashboard-repair-list');
        if (repairList) {
            const jobs = result.summary.recent_repairs || [];
            repairList.innerHTML = jobs.length ? jobs.map(job => {
                const status = String(job.repair_status || 'pending').toLowerCase();
                const label = status === 'in_progress' ? 'In progress' : 'Pending';
                return `<a class="dashboard-list-row" data-repair-status="${escapeHtml(status)}" href="/prism_prototype/PRISM_PROTOTYPE/views/M4_ManageRepairJob/${repairPageForRole(activeUser?.role)}"><span class="dashboard-row-icon repair"><i data-lucide="wrench" width="16"></i></span><span class="dashboard-row-main"><strong>RPR-${escapeHtml(job.repair_id)}</strong><small>${escapeHtml(job.customer_name)} · ${escapeHtml(job.phone_model)}</small></span><span class="dashboard-status ${status}">${label}</span></a>`;
            }).join('') + '<p class="dashboard-empty-filter" hidden>No jobs in this status.</p>' : '<p class="dashboard-empty">The repair queue is clear. New active jobs will show here.</p>';
        }
        const totalParts = Number(result.summary.total_parts || 0);
        const outOfStock = Number(result.summary.out_of_stock || 0);
        const alertCount = Number(result.summary.stock_alerts || 0);
        const stockSummary = document.getElementById('dashboard-stock-summary');
        if (stockSummary) stockSummary.textContent = alertCount ? `${alertCount} ${alertCount === 1 ? 'part is' : 'parts are'} at or below minimum stock` : 'All tracked parts are above minimum stock';
        const meter = document.getElementById('dashboard-stock-meter');
        if (meter) {
            const healthy = Math.max(0, totalParts - alertCount);
            const healthyPercent = totalParts ? Math.round(healthy / totalParts * 100) : 100;
            const outPercent = totalParts ? outOfStock / totalParts * 100 : 0;
            const alertPercent = totalParts ? Math.max(0, alertCount - outOfStock) / totalParts * 100 : 0;
            meter.innerHTML = `<div class="stock-meter-track" role="img" aria-label="${healthy} healthy, ${alertCount - outOfStock} low, ${outOfStock} out of stock"><span class="healthy" style="width:${healthyPercent}%"></span><span class="low" style="width:${alertPercent}%"></span><span class="out" style="width:${outPercent}%"></span></div><div class="stock-meter-legend"><span><i class="healthy"></i>${healthy} healthy</span><span><i class="low"></i>${Math.max(0, alertCount - outOfStock)} low</span><span><i class="out"></i>${outOfStock} out</span></div>`;
        }
        const stockList = document.getElementById('dashboard-stock-list');
        if (stockList) {
            const parts = result.summary.low_stock_parts || [];
            stockList.innerHTML = parts.length ? parts.map(part => {
                const qty = Number(part.quantity || 0);
                const status = qty <= 0 ? 'Out of stock' : 'Low stock';
                return `<a class="dashboard-list-row stock-row" href="/prism_prototype/PRISM_PROTOTYPE/views/M2_ManageInventory/${inventoryPageForRole(activeUser?.role)}"><span class="dashboard-row-icon stock"><i data-lucide="package" width="16"></i></span><span class="dashboard-row-main"><strong>${escapeHtml(part.parts_name)}</strong><small>${escapeHtml(part.sku)} · minimum ${escapeHtml(part.minimum_stock)}</small></span><span class="dashboard-stock-quantity ${qty <= 0 ? 'out' : 'low'}">${qty} left</span></a>`;
            }).join('') : '<p class="dashboard-empty">Good news: every part is above its minimum stock level.</p>';
        }
        const insight = document.getElementById('dashboard-insight-callout');
        if (insight) {
            insight.classList.toggle('is-good', !alertCount);
            if (outOfStock) insight.innerHTML = `<i data-lucide="circle-alert" width="17"></i><span><strong>Restock priority:</strong> ${outOfStock} ${outOfStock === 1 ? 'part is' : 'parts are'} out of stock.</span>`;
            else if (alertCount) insight.innerHTML = `<i data-lucide="trending-down" width="17"></i><span><strong>Keep an eye on stock:</strong> ${alertCount} ${alertCount === 1 ? 'part is' : 'parts are'} at its minimum level.</span>`;
            else insight.innerHTML = `<i data-lucide="circle-check" width="17"></i><span><strong>Stock looks healthy.</strong> No restock action is needed right now.</span>`;
        }
        iconRefresh();
        if (result.summary.pending_orders === null) {
            const note = document.getElementById('dashboard-pending-orders-note');
            if (note) note.textContent = 'Not available for this role';
        }
    } catch (error) {
        console.error('Dashboard summary could not be loaded:', error);
    }
}

// Logout
async function logout() {

    try {

        await fetch('/prism_prototype/PRISM_PROTOTYPE/api/logout.php', {
            method: 'POST',
            credentials: 'same-origin'
        });

    } finally {

        window.location.replace('/prism_prototype/PRISM_PROTOTYPE/index.php');

    }
}

// Initialize Dashboard
async function bootDashboard() {

    try {

        const response = await fetch('api/session.php', {
            credentials: 'same-origin',
            cache: 'no-store'
        });

        if (response.status === 401) {

            window.location.replace('/prism_prototype/PRISM_PROTOTYPE/index.php');
            return;

        }

        if (!response.ok) {

            throw new Error(
                `Session request failed: ${response.status}`
            );

        }

        const result = await response.json();

        if (!result.success || !result.user) {

            window.location.replace('/prism_prototype/PRISM_PROTOTYPE/index.php');
            return;

        }

        if (!PERMISSIONS[result.user.role]) {

            throw new Error(
                `Unknown role: ${result.user.role}`
            );

        }

        activeUser = result.user;

        // Display current user
        $('#side-role').textContent = activeUser.role;

        $('#profile-name').textContent = activeUser.name;

        $('#avatar').textContent =
            activeUser.initials ||
            activeUser.name
                .trim()
                .split(/\s+/)
                .map(part => part[0])
                .slice(0, 2)
                .join('')
                .toUpperCase();

        // Render sidebar based on user role
        makeNavigation(activeUser.role);

        // Sign out
        $('#signout-side').addEventListener(
            'click',
            logout
        );

        // User profile: the popup is handled by js/profile.js

        // Close modal using Escape
        document.addEventListener('keydown', event => {

            if (event.key === 'Escape') {
                closeModal();
            }

        });

        renderDashboard();
        loadDashboardSummary();

    } catch (error) {

        console.error('PRISM Dashboard Error:', error);

        $('#page-content').textContent =
            'Unable to load dashboard. Please check the server.';

    }
}

bootDashboard();
