document.addEventListener('change', event => {
    const control = event.target.closest('[data-table-query-select], [data-table-query-date]');
    if (control?.form?.matches('[data-table-query]')) {
        control.form.requestSubmit();
    }
});

function filterTableRows(input) {
    const term = input.value.trim().toLowerCase();
    const section = input.closest('section') || document;
    const clear = input.parentElement.querySelector('[data-table-search-clear]');
    if (clear) clear.style.display = term ? '' : 'none';

    const rows = section.querySelectorAll('.tbl tbody > tr:not([data-search-empty])');
    let hasMatch = false;
    for (const row of rows) {
        const text = row.dataset.tableSearchValue || row.textContent;
        const matches = text.toLowerCase().includes(term);
        row.style.display = matches ? '' : 'none';
        hasMatch ||= matches;
    }

    const empty = section.querySelector('.tbl tbody > tr[data-search-empty]');
    if (!empty) return;

    const noMatches = rows.length > 0 && !hasMatch;
    const message = empty.querySelector('[data-empty-message]');
    const hint = empty.querySelector('[data-empty-hint]');
    if (message) message.textContent = noMatches ? 'No records found.' : message.dataset.defaultMessage;
    if (hint) hint.textContent = noMatches ? 'Try changing your search or filters.' : hint.dataset.defaultHint;
    empty.style.display = hasMatch ? 'none' : '';
}

const liveQueries = new WeakMap();

async function refreshTableQuery(region, input, signal) {
    const errorMessage = region.querySelector('[data-live-query-error]');
    const url = new URL(input.form.action);
    const term = input.value.trim();
    if (term) url.searchParams.set(input.name, term);

    region.setAttribute('aria-busy', 'true');
    errorMessage.hidden = true;

    try {
        const response = await fetch(url, { headers: { Accept: 'text/html' }, signal });
        if (!response.ok || response.redirected) throw new Error('Table query failed.');

        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        if (signal.aborted || !region.isConnected) return;

        const results = page.getElementById(region.id);
        const nextInput = results?.querySelector('[data-live-query-form] input[type="search"]');
        if (!nextInput) throw new Error('Table results are missing.');

        const focused = document.activeElement === input;
        const { value, selectionStart, selectionEnd } = input;
        region.replaceChildren(...results.childNodes);
        if (focused) {
            nextInput.value = value;
            nextInput.focus({ preventScroll: true });
            nextInput.setSelectionRange(selectionStart, selectionEnd);
        }
        window.history.replaceState(window.history.state, '', url);
    } catch {
        if (!signal.aborted) errorMessage.hidden = false;
    } finally {
        if (!signal.aborted) region.setAttribute('aria-busy', 'false');
    }
}

function scheduleTableQuery(input, isComposing) {
    const region = input.form.closest('[data-live-query]');
    liveQueries.get(region)?.abort();
    if (isComposing) {
        region.setAttribute('aria-busy', 'false');
        return;
    }

    const controller = new AbortController();
    liveQueries.set(region, controller);
    const timer = window.setTimeout(() => refreshTableQuery(region, input, controller.signal), 300);
    controller.signal.addEventListener('abort', () => window.clearTimeout(timer), { once: true });
}

document.addEventListener('input', event => {
    const input = event.target;
    if (input.matches('[data-table-search]') && !input.closest('[data-report-staff-panel]')) {
        filterTableRows(input);
    } else if (input.matches('[data-live-query-form] input[type="search"]')) {
        scheduleTableQuery(input, event.isComposing);
    }
});

const fieldText = cell => {
    const user = cell.querySelector('[data-user-cell]');
    if (user) return [...user.querySelectorAll('p')].map(p => p.textContent.trim()).join('\n');
    return cell.textContent.trim().replace(/\s+/g, ' ');
};

document.addEventListener('click', event => {
    const clear = event.target.closest('[data-table-search-clear]');
    if (clear && !clear.closest('[data-report-staff-panel]')) {
        const input = clear.parentElement.querySelector('[data-table-search]');
        input.value = '';
        filterTableRows(input);
        input.focus();
        return;
    }

    const opener = event.target.closest('[data-record-open]');
    if (!opener) return;

    const row = opener.closest('tr');
    const sheet = row.closest('.tbl-container').querySelector('[data-record-dialog]');
    const title = row.querySelector('[data-title]') || row.cells[0];
    const reference = row.querySelector('[data-card-reference]')?.textContent.trim() || '';
    const name = title.querySelector('[data-user-cell] p')?.textContent.trim() || fieldText(title);
    sheet.querySelector('[data-sheet-reference]').textContent = reference;
    sheet.querySelector('[data-sheet-title]').textContent = name;
    sheet.setAttribute('aria-label', name + ' details');
    const note = sheet.querySelector('[data-sheet-note]');
    note.textContent = row.dataset.recordNote || '';
    note.hidden = !note.textContent;

    const list = sheet.querySelector('dl');
    list.replaceChildren();
    const headers = row.closest('table').tHead.rows[0].cells;
    for (const cell of row.cells) {
        if (cell.matches('[data-card-footer], [data-side="full"], [data-reference]')) continue;
        if (cell === title && !title.querySelector('[data-user-cell] p + p')) continue;
        const label = cell.dataset.label || headers[cell.cellIndex]?.textContent.trim();
        if (!label) continue;
        const field = document.createElement('div');
        const term = document.createElement('dt');
        const value = document.createElement('dd');
        term.textContent = label;
        const link = cell.querySelector('a[href]');
        if (link) {
            value.append(link.cloneNode(true));
        } else {
            value.textContent = cell.querySelector('[data-changes]')?.dataset.changes || fieldText(cell);
        }
        field.append(term, value);
        list.append(field);
    }
    const actions = sheet.querySelector('[data-sheet-actions]');
    const groups = [...row.querySelectorAll('td[data-side="full"], td[data-sheet-action-cell]')];
    // Move the original controls together with their forms and registered listeners.
    const contents = groups.map(cell => ({ cell, nodes: [...cell.childNodes] }));
    for (const { nodes } of contents) actions.append(...nodes);
    sheet.addEventListener('close', () => {
        for (const { cell, nodes } of contents) cell.append(...nodes);
    }, { once: true });
    sheet.showModal();
});

document.addEventListener('click', event => {
    const sheet = event.target.closest('[data-record-dialog]');
    if (sheet && (event.target === sheet || event.target.closest('[data-sheet-close], [data-sheet-actions] :is(button, a)'))) {
        sheet.close();
    }
}, true);

window.matchMedia('(min-width: 40rem)').addEventListener('change', event => {
    if (event.matches) document.querySelectorAll('[data-record-dialog][open]').forEach(sheet => sheet.close());
});
