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
    const pager = section.querySelector('[data-inventory-pager]');
    const pageSize = 20;
    let currentPage = 1;

    const normalize = value => String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLocaleLowerCase()
        .trim();

    const drawPager = total => {
        if (!pager) return;
        const pages = Math.max(1, Math.ceil(total / pageSize));
        currentPage = Math.min(currentPage, pages);
        const first = total ? (currentPage - 1) * pageSize + 1 : 0;
        const last = Math.min(currentPage * pageSize, total);
        pager.innerHTML = `
            <span class="pager-info">Showing ${first}–${last} of ${total} parts</span>
            <div class="pager-controls">
                <button class="btn secondary sm" type="button" data-page-prev ${currentPage <= 1 ? 'disabled' : ''}>Previous</button>
                <span class="pager-page">Page ${currentPage} of ${pages}</span>
                <button class="btn secondary sm" type="button" data-page-next ${currentPage >= pages ? 'disabled' : ''}>Next</button>
            </div>`;
        pager.querySelector('[data-page-prev]')?.addEventListener('click', () => { currentPage -= 1; filterRows(false); });
        pager.querySelector('[data-page-next]')?.addEventListener('click', () => { currentPage += 1; filterRows(false); });
    };

    const filterRows = (resetPage = true) => {
        if (resetPage) currentPage = 1;
        const terms = normalize(searchInput?.value).split(/\s+/).filter(Boolean);
        const category = normalize(categorySelect?.value);
        const stock = normalize(stockSelect?.value);
        const matches = rows.filter(row => {
            const haystack = normalize(row.dataset.search);
            const matchesSearch = terms.every(term => haystack.includes(term));
            const matchesCategory = !category || normalize(row.dataset.category) === category;
            const matchesStock = !stock || normalize(row.dataset.stock) === stock;
            return matchesSearch && matchesCategory && matchesStock;
        });
        const start = (currentPage - 1) * pageSize;
        const pageRows = new Set(matches.slice(start, start + pageSize));
        rows.forEach(row => { row.hidden = !pageRows.has(row); });

        if (emptyRow) {
            emptyRow.hidden = matches.length > 0;
            const message = emptyRow.querySelector('td');
            if (message) {
                message.textContent = rows.length === 0
                    ? 'No parts have been added yet.'
                    : 'No parts found. Try changing your search or filters.';
            }
        }
        drawPager(matches.length);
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
        currentPage = 1;
        filterRows();
        searchInput?.focus();
    });

    filterRows();
});
