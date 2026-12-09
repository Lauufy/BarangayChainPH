const API = 'https://psgc.gitlab.io/api';
const NCR = '130000000';
const independent = 'independent';
const requests = new Map();
const initializedGroups = new WeakSet();

function addressList(path) {
    if (!requests.has(path)) {
        requests.set(path, fetch(`${API}${path}`, { referrerPolicy: 'no-referrer' })
            .then(async (response) => {
                if (!response.ok) throw new Error(`PSGC request failed (${response.status})`);
                const items = await response.json();
                if (!Array.isArray(items)) throw new Error('Invalid PSGC address list');
                return items;
            })
            .catch((error) => {
                requests.delete(path);
                throw error;
            }));
    }

    return requests.get(path);
}

function comparableName(name) {
    const normalized = typeof name === 'string' ? name.trim().toLowerCase() : '';
    if (normalized === 'ncr' || normalized === 'metro manila') return 'national capital region';

    return normalized
        .replace(/^(city|municipality|province|barangay) of /, '')
        .replace(/^barangay /, '')
        .replace(/ city$/, '');
}

function renderOptions(select, items, saved, placeholder) {
    const ordered = [...items].sort((a, b) => a.name.localeCompare(b.name));
    const normalized = comparableName(saved);
    const match = ordered.find(({ name }) => name === saved) ||
        (normalized && ordered.find(({ name, oldName }) =>
            comparableName(name) === normalized || comparableName(oldName) === normalized));

    select.replaceChildren(new Option(placeholder, ''));
    for (const item of ordered) {
        const isSaved = item === match;
        const option = new Option(item.name, isSaved ? saved : item.name, isSaved, isSaved);
        option.dataset.code = item.code;
        select.add(option);
    }
    if (saved && !match) select.add(new Option(saved, saved, true, true));
    select.value = saved;
}

function initializeGroup(group) {
    if (initializedGroups.has(group)) return;
    const selects = ['province', 'city', 'barangay'].map((name) => group.querySelector(`select[data-address="${name}"]`));
    if (selects.some((select) => !select)) return;
    initializedGroups.add(group);

    const [province, city] = selects;
    const names = selects.map(({ name }) => name);
    const defaults = JSON.parse(group.dataset.addressDefaults || '{}');
    const withDefaults = (saved) => saved.some(Boolean) ? saved : names.map((name) => defaults[name] ?? '');
    const placeholders = selects.map((select) => select.options[0].text);
    const values = () => selects.map(({ value }) => value);
    const code = (select) => select.selectedOptions[0]?.dataset.code;
    const notify = () => group.dispatchEvent(new Event('address:updated', { bubbles: true }));
    const retries = new Map();
    let generation = 0;

    function listFor(level) {
        if (level === 0) {
            return addressList('/provinces/').then((items) => [
                ...items,
                { code: NCR, name: 'National Capital Region', oldName: 'Metro Manila' },
                { code: independent, name: 'Independent City (no province)', oldName: 'Independent City' },
            ]);
        }
        if (level === 1) {
            const parent = code(province);
            if (!parent) return;
            if (parent === independent) {
                return addressList('/cities/').then((items) =>
                    items.filter(({ provinceCode, regionCode }) => !provinceCode && regionCode !== NCR));
            }
            const collection = parent === NCR ? 'regions' : 'provinces';
            return addressList(`/${collection}/${parent}/cities-municipalities/`);
        }

        const parent = code(city);
        if (parent) return addressList(`/cities-municipalities/${parent}/barangays/`);
    }

    async function loadFrom(start, saved, clear = false) {
        const current = ++generation;
        for (let level = start; level < selects.length; level++) {
            const select = selects[level];
            retries.delete(select);
            select.removeAttribute('aria-busy');
            renderOptions(select, [], saved[level], placeholders[level]);
        }
        notify();
        if (clear) return;

        for (let level = start; level < selects.length; level++) {
            const request = listFor(level);
            if (!request) break;

            const select = selects[level];
            select.setAttribute('aria-busy', 'true');
            select.options[0].text = 'Loading options…';
            try {
                const items = await request;
                if (current !== generation) return;
                renderOptions(select, items, saved[level], placeholders[level]);
            } catch {
                if (current !== generation) return;
                select.options[0].text = placeholders[level];
                const retry = new Option('Retry loading options', '');
                retry.dataset.retry = 'true';
                select.add(retry);
                retries.set(select, () => loadFrom(level, saved));
                window.showToast?.('error', 'Unable to load addresses. Select Retry loading options to try again.');
                break;
            } finally {
                if (current === generation) {
                    select.removeAttribute('aria-busy');
                    notify();
                }
            }
        }
    }

    selects.forEach((select, level) => {
        select.addEventListener('change', () => {
            if (select.selectedOptions[0]?.dataset.retry) {
                retries.get(select)?.();
            } else if (level < selects.length - 1 && !select.hasAttribute('aria-busy')) {
                const saved = values().map((value, index) => index <= level ? value : '');
                loadFrom(level + 1, saved);
            }
        });
    });

    group.addEventListener('address:load', ({ detail }) => {
        const saved = names.map((name) => typeof detail?.[name] === 'string' ? detail[name] : '');
        loadFrom(0, detail === null ? saved : withDefaults(saved), detail === null);
    });

    const saved = values();
    if (group.dataset.addressGroup !== 'manual' || saved.some(Boolean)) {
        const preserveBlank = group.dataset.addressGroup === 'restore' || province.matches(':disabled');
        loadFrom(0, preserveBlank ? saved : withDefaults(saved));
    }
}

function initializeAddressGroups() {
    document.querySelectorAll('[data-address-group]').forEach(initializeGroup);
}

initializeAddressGroups();
document.addEventListener('admin:content-swapped', initializeAddressGroups);
