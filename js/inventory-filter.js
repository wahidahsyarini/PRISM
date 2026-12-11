/* Instant client-side search and filters for the inventory list. */
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-inventory-filters]');
    const section = form?.closest('.users-panel');
    const tbody = section?.querySelector('.users-table tbody');
    if (!form || !tbody) return;

    const searchInput = form.querySelector('[name="q"]');
    const categorySelect = form.querySelector('[name="category"]');
    const stockSelect = form.querySelector('[name="stock"]');
    const rows = Array.from(tbody.querySelectorAll('[data-inventory-row]'));
    const emptyRow = tbody.querySelector('[data-inventory-empty]');

    const normalize = value => String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLocaleLowerCase()
        .trim();

    const filterRows = () => {
        const terms = normalize(searchInput?.value).split(/\s+/).filter(Boolean);
        const category = normalize(categorySelect?.value);
        const stock = normalize(stockSelect?.value);
        let visibleCount = 0;

        rows.forEach(row => {
            const haystack = normalize(row.dataset.search);
            const matchesSearch = terms.every(term => haystack.includes(term));
            const matchesCategory = !category || normalize(row.dataset.category) === category;
            const matchesStock = !stock || normalize(row.dataset.stock) === stock;
            const visible = matchesSearch && matchesCategory && matchesStock;
            row.hidden = !visible;
            if (visible) visibleCount += 1;
        });

        if (emptyRow) {
            emptyRow.hidden = visibleCount > 0;
            const message = emptyRow.querySelector('td');
            if (message) {
                message.textContent = rows.length === 0
                    ? 'No parts have been added yet.'
                    : 'No parts found. Try changing your search or filters.';
            }
        }
    };

    form.addEventListener('submit', event => {
        event.preventDefault();
        filterRows();
    });
    form.addEventListener('input', filterRows);
    form.addEventListener('change', filterRows);
    form.querySelector('[data-clear-inventory-filters]')?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (categorySelect) categorySelect.value = '';
        if (stockSelect) stockSelect.value = '';
        filterRows();
        searchInput?.focus();
    });

    filterRows();
});
