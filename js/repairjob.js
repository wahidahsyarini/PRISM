/* PRISM - Repair module: helpers shared by the Technician, Salesperson and Shop Admin pages.
   Each page defines JOBS (job details) before loading this file. */

const $id  = id => document.getElementById(id);
const node = (tag, text = '', cls = '') => Object.assign(document.createElement(tag), { textContent: text, className: cls });

const ACTION_LABEL = {
    created:    'Job created',
    accepted:   'Job accepted',
    work_order: 'Work order submitted',
    completed:  'Repair completed',
    collected:  'Collected by customer'
};

/* ----- Search + filters: submit as you type (no Enter needed), results come from the database ----- */
(() => {
    const form = $id('filterForm'), search = $id('fSearch');
    if (!form) return;

    let timer;
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => form.submit(), 400); });
    form.querySelectorAll('select').forEach(s => s.addEventListener('change', () => form.submit()));

    if (search.value) {                         // keep typing after the page reloads
        search.focus();
        search.setSelectionRange(search.value.length, search.value.length);
    }
})();

/* ----- Details popup (same layout for every role) ----- */
function showJob(id) {
    const job = JOBS[id];
    if (!job) return;

    $id('dTitle').textContent = 'Work Order · ' + job.code;
    $id('dDiag').textContent  = job.diag  || '—';
    $id('dNotes').textContent = job.notes || '—';
    if ($id('dId')) $id('dId').value = id;

    const action = $id('dAction');              // Complete / Collect button: only for the matching status
    if (action) action.style.display = action.dataset.show === job.status ? '' : 'none';

    $id('dParts').replaceChildren(...(job.parts.length
        ? job.parts.map(p => {
            const qty = node('div', '', 'qty'), li = node('li');
            qty.append(node('small', 'Quantity'), node('b', p.qty));
            li.append(node('span', p.name), qty);
            return li;
        })
        : [node('li', 'No parts recorded', 'muted')]));

    const history = $id('dHistory');            // Shop Admin only: who did what, and when
    if (history) {
        history.replaceChildren(...(job.history.length
            ? job.history.map(e => {
                const li = node('li');
                li.append(node('b', ACTION_LABEL[e.action] || e.action), node('span', e.by + ' · ' + e.at));
                return li;
            })
            : [node('li', 'No activity recorded', 'muted')]));
    }

    $id('detail').showModal();
}

lucide.createIcons();