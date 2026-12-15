@push('page-scripts')
<script type="module">
(() => {
    const dialog = document.getElementById('walk-in-modal');
    const root = dialog ?? document.getElementById('walk-in-directory');
    const choice = root.querySelector('[data-choice]');
    const search = root.querySelector('[data-search]');
    const results = root.querySelector('[data-results]');
    const status = root.querySelector('[role="status"]');
    let pending;
    let timer;

    function cancelSearch() {
        clearTimeout(timer);
        pending?.abort();
        status.textContent = '';
    }

    document.getElementById('open-walk-in')?.addEventListener('click', event => {
        event.preventDefault();
        dialog.showModal();
    });

    if (dialog && window.location.hash === '#new-walk-in') {
        history.replaceState(history.state, '', location.pathname + location.search);
        dialog.showModal();
    }

    dialog?.addEventListener('close', () => {
        cancelSearch();
        choice.hidden = false;
        search.hidden = true;
        results.replaceChildren();
        status.textContent = '';
        dialog.setAttribute('aria-labelledby', 'walk-in-question');
    });

    async function loadDirectory(url, body) {
        cancelSearch();
        pending = new AbortController();
        const { signal } = pending;
        const accounts = results.querySelector('[data-accounts]');
        if (dialog) dialog.scrollTop = 0;
        if (accounts) accounts.inert = true;
        try {
            const response = await fetch(url, {
                signal, body, method: body ? 'POST' : 'GET',
                headers: { 'X-Walk-In': 'directory', Accept: 'application/json' },
                redirect: 'error',
            });
            if (response.status === 422) {
                status.textContent = 'Enter an applicant name of up to 255 characters.';
                results.querySelector('[name="full_name"]').focus();
                return;
            }
            if (!response.ok) throw new Error();
            const html = await response.text();
            if (signal.aborted) return;
            if (accounts) {
                // Keep the input and caret intact while the user continues typing.
                const template = document.createElement('template');
                template.innerHTML = html;
                accounts.replaceChildren(...template.content.querySelector('[data-accounts]').childNodes);
                accounts.inert = false;
            } else {
                results.innerHTML = html;
                choice.hidden = true;
                search.hidden = false;
                dialog.setAttribute('aria-labelledby', 'walk-in-search');
                results.querySelector('[name="full_name"]').focus();
            }
            status.textContent = '';
        } catch {
            if (!signal.aborted) status.textContent = 'Could not load citizen accounts. Please try again.';
        }
    }

    root.addEventListener('click', event => {
        const link = event.target.closest('a[data-directory], [data-pages] a');
        if (!link) return;
        event.preventDefault();
        loadDirectory(link.href);
    });

    results.addEventListener('submit', event => {
        event.preventDefault();
        const form = event.target;
        if (form.elements.full_name.value.trim()) {
            loadDirectory(form.action, new FormData(form));
        } else {
            loadDirectory(form.dataset.all);
        }
    });

    results.addEventListener('input', event => {
        const input = event.target;
        if (input.name !== 'full_name') return;
        cancelSearch();
        results.querySelector('[data-accounts]').inert = true;
        if (!event.isComposing) {
            timer = setTimeout(() => input.form.requestSubmit(), 300);
        }
    });
})();
</script>
@endpush
