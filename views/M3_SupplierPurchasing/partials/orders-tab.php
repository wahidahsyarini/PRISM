<?php /** @var bool $isAdmin */ ?>
<div class="card">
    <div class="section-head">
        <div>
            <h2>Purchase orders</h2>
            <p class="muted" style="font-size:12px;margin:4px 0 0;">Pending orders can be edited or cancelled. Only Shop Admin can receive them.</p>
        </div>
        <?php if ($isAdmin): ?>
            <button class="btn primary" type="button" id="add-po-btn">
                <i data-lucide="plus" width="15"></i> Create PO
            </button>
        <?php endif; ?>
    </div>

    <!-- FIXED FILTER BAR LAYOUT -->
    <div class="filters" style="display:flex; flex-wrap:wrap; gap:10px; align-items:center; padding: 15px 20px; border-bottom: 1px solid #e2e8f0;">
        <input type="text" class="input" id="po-search" placeholder="Search PO number or supplier" style="flex:1; min-width:200px; margin:0;">
        
        <select class="input" id="po-status-filter" style="width:160px; margin:0;">
            <option value="">All statuses</option>
            <option value="Pending">Pending</option>
            <option value="Received">Received</option>
            <option value="Cancelled">Cancelled</option>
        </select>
        
        <button class="btn ghost" type="button" id="po-clear" style="margin:0;">Clear</button>
    </div>

    <div class="table-wrap">
        <table class="inventory-table" id="po-table">
            <thead>
                <tr>
                    <th>PO NUMBER</th>
                    <th>SUPPLIER</th>
                    <th>ORDER DATE</th>
                    <th>EXPECTED DELIVERY</th>
                    <th>TOTAL PRICE</th>
                    <th>STATUS</th>
                    <?php if ($isAdmin): ?><th>ACTIONS</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <tr><td class="empty-row" colspan="<?= $isAdmin ? 7 : 6 ?>">Loading purchase orders…</td></tr>
            </tbody>
        </table>
    </div>
</div>

<?php if ($isAdmin): ?>
<div class="inv-modal-backdrop" id="po-modal" hidden>
    <div class="inv-modal" role="dialog" aria-modal="true" aria-labelledby="po-modal-title">
        <div class="section-head">
            <div>
                <h2 id="po-modal-title">Create Purchase Order</h2>
                <p class="muted" style="font-size:12px;margin:4px 0 0;">Only pending orders can be edited or cancelled.</p>
            </div>
            <button type="button" class="close-link js-close-po" aria-label="Close">&times;</button>
        </div>
        <form class="grid-form" id="po-form" novalidate>
            <input type="hidden" name="id" id="po-id">
            <label>Supplier
                <select class="input" name="supplier_id" id="po-supplier" required>
                    <option value="">— Choose supplier —</option>
                </select>
            </label>
            <label>Order Date
                <input class="input" type="date" id="po-order-date" disabled>
                <span class="field-hint">Set automatically to today.</span>
            </label>
            <label>Expected Delivery
                <input class="input" type="date" name="expected_date" id="po-expected">
            </label>
            <label style="grid-column:1/-1;">Remark
                <textarea class="input" name="purchase_remark" id="po-remark" rows="2" maxlength="500"></textarea>
            </label>
            <div class="po-items" style="grid-column:1/-1;">
                <div class="po-items-head">
                    <h4>Required Parts</h4>
                    <button type="button" class="btn sm secondary" id="add-po-item">+ Add part</button>
                </div>
                <div id="po-items-list"></div>
                <p class="po-total">Total: <b id="po-total">RM 0.00</b></p>
            </div>
            <div class="form-actions">
                <button type="button" class="btn secondary js-close-po">Cancel</button>
                <button type="submit" class="btn primary">Save Purchase Order</button>
            </div>
            <p class="field-error" id="po-form-error" style="grid-column:1/-1;color:#af3030;font-size:12px;margin:0;"></p>
        </form>
    </div>
</div>

<template id="po-item-template">
    <div class="po-item-row">
        <select class="input po-item-part" name="part_id[]" required></select>
        <input class="input po-item-qty" type="number" name="quantity[]" min="1" value="1" required>
        <button type="button" class="icon-btn delete js-remove-po-item" title="Remove"><i data-lucide="trash-2" width="15"></i></button>
    </div>
</template>

<!-- View PO Details Modal -->
<div class="inv-modal-backdrop" id="view-po-modal" hidden>
    <div class="inv-modal" style="width: min(600px, 100%);">
        <div class="section-head">
            <h2>Purchase Order Details</h2>
            <button type="button" class="close-link js-close-view-po">&times;</button>
        </div>
        <div class="modal-body" id="view-po-content" style="padding: 20px;">
            <!-- Content injected by JS -->
        </div>
    </div>
</div>

<?php endif; ?>