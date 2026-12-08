/* PRISM inventory page: validation messages, form helpers and save/edit/restock/delete confirmations. */

/* ---------- Required-field messages (formerly inventory-validation.js) ---------- */
(() => {
    const requiredMessage = 'This field is required';

    const setRequiredMessage = (field) => {
        if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement)) return;
        if (!field.required) return;
        field.setCustomValidity(field.validity.valueMissing ? requiredMessage : '');
    };

    document.addEventListener('invalid', (event) => setRequiredMessage(event.target), true);
    document.addEventListener('input', (event) => setRequiredMessage(event.target));
    document.addEventListener('change', (event) => setRequiredMessage(event.target));
})();

/* ---------- Confirmation dialog (formerly inline script in the PHP page) ---------- */
let pendingInventoryForm = null;
let pendingInventoryAction = 'save';
const INV_SKIP_PREFIX = 'prism_inventory_skip_v7_'; // v7 resets any old "do not show anymore" choices

const INV_PROMPTS = {
    delete:  ['Delete part', 'Are you sure you want to delete this part? This action cannot be undone.'],
    edit:    ['Save part',   'Are you sure you want to save this edited part?'],
    save:    ['Save part',   'Are you sure you want to save this new part?'],
    restock: ['Add stock',   'Are you sure you want to add stock to this part?']
};

const inventoryDialog = () => document.getElementById('inventoryConfirmDialog');
const inventoryDialogOpen = () => {
    const dialog = inventoryDialog();
    return Boolean(dialog && !dialog.hidden);
};

/* Native submit: ignores submit listeners and is not shadowed by inputs named "action", "name" or "id". */
function submitInventoryForm(form) {
    HTMLFormElement.prototype.submit.call(form);
}

function displayInventoryConfirmation(form, action) {
    const dialog = inventoryDialog();
    if (!dialog) { submitInventoryForm(form); return; }
    const prompt = INV_PROMPTS[action] || INV_PROMPTS.save;
    pendingInventoryForm = form;
    pendingInventoryAction = action;
    document.getElementById('inventoryConfirmTitle').textContent = prompt[0];
    document.getElementById('inventoryConfirmText').textContent = prompt[1];
    document.getElementById('inventoryConfirmSkip').checked = false;
    /* Move to <body> and force top layer so no parent stacking context or other CSS can hide it behind the form modal. */
    if (dialog.parentElement !== document.body) document.body.appendChild(dialog);
    dialog.style.setProperty('z-index', '2147483000', 'important');
    dialog.style.setProperty('position', 'fixed', 'important');
    dialog.hidden = false;
    dialog.querySelector('[data-confirm-action]')?.focus();
}

/* Save / Edit / Add stock buttons */
function requestInventoryConfirmation(form, action) {
    if (!form.reportValidity()) return;
    if (localStorage.getItem(INV_SKIP_PREFIX + action) === 'true') {
        submitInventoryForm(form);
        return;
    }
    displayInventoryConfirmation(form, action);
}

/* Delete form: onsubmit="return showInventoryConfirmation(event, 'delete')" */
function showInventoryConfirmation(event, action) {
    const form = event.currentTarget;
    if (form.dataset.inventoryConfirmed === 'true') {
        delete form.dataset.inventoryConfirmed;
        return true;
    }
    if (localStorage.getItem(INV_SKIP_PREFIX + action) === 'true') return true;
    event.preventDefault();
    displayInventoryConfirmation(form, action);
    return false;
}

function cancelInventoryConfirmation() {
    const dialog = inventoryDialog();
    if (dialog) dialog.hidden = true;
    pendingInventoryForm = null;
}

function approveInventoryConfirmation() {
    if (!pendingInventoryForm) return;
    const form = pendingInventoryForm;
    const action = pendingInventoryAction;
    if (document.getElementById('inventoryConfirmSkip').checked) {
        localStorage.setItem(INV_SKIP_PREFIX + action, 'true');
    }
    pendingInventoryForm = null;
    inventoryDialog().hidden = true;

    if (action === 'delete') {
        form.dataset.inventoryConfirmed = 'true';
        form.requestSubmit();
    } else {
        submitInventoryForm(form);
    }
}

/* ---------- Page behaviour ---------- */
document.addEventListener('DOMContentLoaded', () => {
    const inventoryModal = document.getElementById('inventoryModal');
    const restockModal = document.getElementById('restockModal');
    const modalIsOpen = Boolean(inventoryModal || restockModal);

    if (modalIsOpen) {
        document.body.classList.add('modal-open');
    }

    const categorySelect = document.getElementById('categorySelect');
    const otherCategoryWrap = document.getElementById('otherCategoryWrap');
    const otherCategoryInput = document.getElementById('otherCategoryInput');
    const deviceFields = document.getElementById('deviceFields');

    const syncCategory = () => {
        if (!categorySelect || !otherCategoryWrap || !otherCategoryInput) return;
        const isOther = categorySelect.value === 'Other';
        otherCategoryWrap.style.display = isOther ? '' : 'none';
        otherCategoryInput.required = isOther;
    };

    categorySelect?.addEventListener('change', syncCategory);
    syncCategory();

    document.getElementById('addDeviceButton')?.addEventListener('click', () => {
        if (!deviceFields) return;

        const row = document.createElement('div');
        row.className = 'device-row';
        row.innerHTML = '<input class="input" name="devices[]" required list="compatibleDeviceOptions" placeholder="Choose or enter a device"><button class="device-remove" type="button" aria-label="Remove device field">−</button>';
        deviceFields.appendChild(row);
        row.querySelector('input')?.focus();
    });

    deviceFields?.addEventListener('click', (event) => {
        const button = event.target.closest('.device-remove');
        if (!button) return;

        const row = button.closest('.device-row');
        if (deviceFields.children.length > 1) {
            row.remove();
        } else {
            row.querySelector('input').value = '';
        }
    });

    const closeModal = () => {
        window.location.href = window.location.pathname;
    };

    for (const modal of [inventoryModal, restockModal]) {
        modal?.addEventListener('click', (event) => {
            if (event.target === modal) closeModal();
        });
    }

    /* Escape closes the confirm dialog first, and only then the form modal. */
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        if (inventoryDialogOpen()) {
            cancelInventoryConfirmation();
            return;
        }
        if (modalIsOpen) closeModal();
    });
});