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

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && modalIsOpen) closeModal();
    });
});
