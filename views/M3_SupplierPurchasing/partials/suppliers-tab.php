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

    <!-- FIXED FILTER BAR LAYOUT -->
    <div class="filters" style="display:flex; flex-wrap:wrap; gap:10px; align-items:center; padding: 15px 20px; border-bottom: 1px solid #e2e8f0;">
        <input type="text" class="input" id="supplier-search" placeholder="Search supplier name or ID" style="flex:1; min-width:200px; margin:0;">
        
        <select class="input" id="supplier-status-filter" style="width:160px; margin:0;">
            <option value="">All statuses</option>
            <option value="Active">Active</option>
            <option value="Inactive">Inactive</option>
        </select>
        
        <button class="btn ghost" type="button" id="supplier-clear" style="margin:0;">Clear</button>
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
                    <?php if ($isAdmin): ?><th>ACTIONS</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <tr><td class="empty-row" colspan="<?= $isAdmin ? 7 : 6 ?>">Loading suppliers…</td></tr>
            </tbody>
        </table>
    </div>
</div>

<?php if ($isAdmin): ?>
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
            <label>Company Name<input class="input" name="name" id="supplier-name" required maxlength="100"></label>
            <label>Contact Person<input class="input" name="contact" id="supplier-contact" required maxlength="100"></label>
            <label>Email<input class="input" type="email" name="email" id="supplier-email" required maxlength="100"></label>
            <label>Address<input class="input" name="address" id="supplier-address" required maxlength="255"></label>
            <label>Status
                <select class="input" name="status" id="supplier-status">
                    <option value="Active">Active</option>
                    <option value="Inactive">Inactive</option>
                </select>
            </label>
            <div class="form-actions">
                <button type="button" class="btn secondary js-close-supplier">Cancel</button>
                <button type="submit" class="btn primary">Save Supplier</button>
            </div>
            <p class="field-error" id="supplier-form-error" style="grid-column:1/-1;color:#af3030;font-size:12px;margin:0;"></p>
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
<?php endif; ?>