<script>
    function startLiveSync({ url, version, contentId, contentSwappedEvent, menuIds, updateBadge, interval = 5000 }) {
        const content = document.getElementById(contentId);
        if (!content) return;

        // Compare with the last server markup so browser-side changes don't trigger a swap.
        const sections = [content, ...menuIds.map((id) => document.getElementById(id)).filter(Boolean)]
            .map((element) => ({ element, markup: element.innerHTML }));
        const editable = 'input:not([type="hidden"]), textarea, select, [contenteditable="true"]';
        const requestOptions = { cache: 'no-store', credentials: 'same-origin' };
        let lastVersion = version;
        let running = false;

        function hasUnsavedInput() {
            return [...content.querySelectorAll('input:not([type="hidden"]), textarea, select')].some((field) => {
                if (field.closest('[data-table-date]:not([open])')) return false;
                if (field.type === 'checkbox' || field.type === 'radio') {
                    return field.checked !== field.defaultChecked;
                }
                if (field.type === 'file') return field.files.length > 0;
                if (!field.matches('select')) return field.value !== field.defaultValue;

                const options = [...field.options];
                const isAddress = field.matches('[data-address]');
                if (isAddress && !field.getClientRects().length) return false;
                if (field.multiple) return options.some((option) => option.selected !== option.defaultSelected);

                const initial = options.findLast((option) => option.defaultSelected) ??
                    (isAddress || field.size > 1 ? null : options.find((option) => !option.matches(':disabled')));
                return field.value !== (initial?.value ?? '');
            });
        }

        function canRefresh() {
            return !document.hidden && !document.activeElement?.matches(editable) &&
                !sections.some(({ element }) => element.open) &&
                !content.querySelector('dialog[open], [data-table-date][open], [role="dialog"]:not(.hidden), [data-modal]:not(.hidden)') &&
                !hasUnsavedInput();
        }

        async function refresh() {
            const response = await fetch(location.href, {
                ...requestOptions,
                headers: { Accept: 'text/html' },
            });
            if (!response.ok || response.redirected || !canRefresh()) return false;

            const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
            // The user may have started editing while the response body was loading.
            if (!fresh.getElementById(contentId) || !canRefresh()) return false;

            for (const section of sections) {
                const next = fresh.getElementById(section.element.id);
                if (!next || next.innerHTML === section.markup) continue;

                section.markup = next.innerHTML;
                section.element.innerHTML = section.markup;
                if (section.element === content) {
                    document.dispatchEvent(new CustomEvent(contentSwappedEvent));
                }
            }
            updateBadge?.(fresh);
            return true;
        }

        async function check() {
            if (document.hidden || running) return;
            running = true;

            try {
                const response = await fetch(url, {
                    ...requestOptions,
                    headers: { Accept: 'application/json' },
                });
                if (response.status === 401) {
                    location.assign(@js(route('login')));
                    return;
                }
                if (!response.ok || response.redirected) return;

                const { version: currentVersion } = await response.json();
                if (typeof currentVersion !== 'string' || currentVersion === lastVersion || !canRefresh()) return;

                if (await refresh()) lastVersion = currentVersion;
            } catch (error) {
                console.error(error);
            } finally {
                running = false;
            }
        }

        setInterval(check, interval);
        window.addEventListener('pageshow', (event) => {
            if (event.persisted) check();
        });
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) check();
        });
    }
</script>
