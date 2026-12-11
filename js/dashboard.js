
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
function metric(icon, title, value, description, valueId, descriptionId) {

    return `
        <article class="card metric">

            <p class="text-sm text-slate-500 font-semibold">
                ${escapeHtml(title)}
            </p>

            <p class="value" id="${valueId}">
                ${escapeHtml(value)}
            </p>

            <p class="text-xs text-slate-500 mt-2" id="${descriptionId}">
                ${escapeHtml(description)}
            </p>

            <i data-lucide="${icon}" width="40"></i>

        </article>
    `;
}

// Render Dashboard
function renderDashboard() {

    $('#page-content').innerHTML = `

        <section class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">

            ${metric(
                'wrench',
                'Active Repairs',
                '—',
                'Open and in-progress jobs',
                'dashboard-active-repairs',
                'dashboard-active-repairs-note'
            )}

            ${metric(
                'package',
                'Stock Alerts',
                '—',
                'Parts at or below minimum stock',
                'dashboard-stock-alerts',
                'dashboard-stock-alerts-note'
            )}

            ${metric(
                'truck',
                'Pending Purchase Orders',
                '—',
                'Orders waiting to be received',
                'dashboard-pending-orders',
                'dashboard-pending-orders-note'
            )}

            ${metric(
                'bar-chart-3',
                'Sales & Usage',
                '—',
                'Recorded sales and repair usage',
                'dashboard-stock-movements',
                'dashboard-stock-movements-note'
            )}

        </section>

        <section class="grid xl:grid-cols-5 gap-5 mt-5">

            <div class="card xl:col-span-3 p-5">

                <h2 class="font-bold">
                    Repair queue
                </h2>

                <p class="text-sm text-slate-500 mt-3">
                    Repair records will appear here
                    after database integration.
                </p>

            </div>

            <div class="card xl:col-span-2 p-5">

                <h2 class="font-bold">
                    Low stock watch
                </h2>

                <p class="text-sm text-slate-500 mt-3">
                    Inventory alerts will appear here
                    after database integration.
                </p>

            </div>

        </section>
    `;

    iconRefresh();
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
