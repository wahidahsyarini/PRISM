<?php /** @var bool $isAdmin */ ?>
<div class="card">
    <div class="section-head">
        <div>
            <h2>Supplier directory</h2>
            <p class="muted" style="font-size:12px;margin:4px 0 0;">Manage approved repair-part suppliers.</p>
        </div>
        <?php if ($isAdmin): ?>
            <button class="btn primary" type="button" id="add-supplier-btn">
                <i data-lucide="plus" width="15"></i> Add Supplier
            </button>
        <?php endif; ?>
    </div>

    <div class="filters standard-filter-grid">
        <label class="filter-control">Search
            <span class="search-input-wrap">
            <input type="text" class="input" id="supplier-search" placeholder="Search supplier name or ID">
            <button class="search-icon-button" type="button" id="supplier-search-button" aria-label="Search suppliers" title="Search"><i data-lucide="search" width="16"></i></button>
            </span>
        </label>
        <label class="filter-control">Status
        <select class="input" id="supplier-status-filter">
            <option value="">All statuses</option>
            <option value="Active">Active</option>
            <option value="Inactive">Inactive</option>
        </select>
        </label>
        <button class="btn ghost filter-clear-button" type="button" id="supplier-clear">Clear</button>
    </div>

    <div class="table-wrap">
        <table class="inventory-table" id="supplier-table">
            <thead>
                <tr>
                    <th>SUPPLIER ID</th>
                    <th>COMPANY NAME</th>
                    <th>CONTACT PERSON</th>
                    <th>EMAIL</th>
                    <th>ADDRESS</th>
                    <th>STATUS</th>
                    <?php if ($isAdmin): ?><th class="purchasing-actions-heading">ACTIONS</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <tr><td class="empty-row" colspan="<?= $isAdmin ? 7 : 6 ?>">Loading suppliers…</td></tr>
            </tbody>
        </table>
    </div>
    <nav class="standard-pager" id="supplier-pager" aria-label="Supplier pages"></nav>
</div>

<?php if ($isAdmin): ?>
<!-- The hidden attribute keeps it hidden until JS opens it -->
<div class="inv-modal-backdrop" id="supplier-modal" hidden>
    <div class="inv-modal" role="dialog" aria-modal="true" aria-labelledby="supplier-modal-title">
        <div class="section-head">
            <div>
                <h2 id="supplier-modal-title">Add Supplier</h2>
                <p class="muted" style="font-size:12px;margin:4px 0 0;">Register a new spare-part supplier.</p>
            </div>
            <button type="button" class="close-link js-close-supplier" aria-label="Close">&times;</button>
        </div>
        <form class="grid-form" id="supplier-form" novalidate>
            <input type="hidden" name="id" id="supplier-id">
            <label><span class="required-label">Company Name <span class="required-mark" aria-hidden="true">*</span></span><input class="input" name="name" id="supplier-name" required maxlength="100" placeholder="e.g. Capitol Telco Supplies"></label>
            <label><span class="required-label">Contact Person <span class="required-mark" aria-hidden="true">*</span></span><input class="input" name="contact" id="supplier-contact" required maxlength="100" placeholder="Name of your supplier contact"></label>
            <label><span class="required-label">Email <span class="required-mark" aria-hidden="true">*</span></span><input class="input" type="email" name="email" id="supplier-email" required maxlength="100" placeholder="e.g. sales@example.com"></label>
            <label><span class="required-label">Address <span class="required-mark" aria-hidden="true">*</span></span><input class="input" name="address" id="supplier-address" required maxlength="255" placeholder="Street, city and postcode"></label>
            
            <!-- Status dropdown -->
            <label>Status
                <select class="input" name="status" id="supplier-status" title="Inactive suppliers cannot be selected for new purchase orders">
                    <option value="Active">Active</option>
                    <option value="Inactive">Inactive</option>
                </select>
            </label>
            
            <div class="form-actions">
                <button type="button" class="btn secondary js-close-supplier">Cancel</button>
                <button type="submit" class="btn primary">Save Supplier</button>
            </div>
            <p class="field-error" id="supplier-form-error" style="color:#af3030;font-size:12px;margin:0;"></p>
        </form>
    </div>
</div>

<div class="inv-confirm-backdrop" id="confirm-delete-supplier" hidden>
    <div class="inv-confirm-dialog">
        <h2>Delete supplier?</h2>
        <p id="confirm-supplier-text">This action cannot be undone.</p>
        <div class="inv-confirm-actions">
            <button class="btn secondary" type="button" data-cancel>Cancel</button>
            <button class="btn danger" type="button" data-confirm>Delete</button>
        </div>
    </div>
</div>

<!-- VIEW SUPPLIER DETAILS MODAL -->
<div class="inv-modal-backdrop" id="view-supplier-modal" hidden>
    <div class="inv-modal" style="width: min(500px, 100%);">
        <div class="section-head">
            <h2>Supplier Details</h2>
            <button type="button" class="close-link js-close-view-supplier">&times;</button>
        </div>
        <div class="modal-body" id="view-supplier-content" style="padding: 20px;">
            <!-- Content injected by JS -->
        </div>
    </div>
</div>

<?php endif; ?>
