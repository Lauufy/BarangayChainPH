{{-- Read-only account/resident popup. Filled from the current directory page. --}}
<x-admin.modal id="viewUserModal" title="Record details" subtitle="Account and resident profile information."
    size="max-w-3xl">

    <div id="viewUserLayout">
    <div class="min-w-0">
    {{-- Identity --}}
    <div class="flex items-center gap-4 p-6">
        <div
            class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-full border border-(--celadon-600)/30 bg-(--celadon-500)/10 text-xl font-semibold text-(--blue-700) dark:border-(--celadon-500)/30 dark:text-(--celadon-500)">
            <img id="viewUserAvatar" class="hidden size-full object-cover" alt="">
            <span id="viewUserInitials"></span>
        </div>

        <div class="min-w-0">
            <h3 id="viewUserName" class="truncate text-lg font-semibold text-(--gray-900) dark:text-(--off-white)"></h3>
            <p id="viewUserEmail" class="truncate text-sm text-(--gray-500) dark:text-(--gray-300)"></p>

            <div class="mt-2 flex flex-wrap items-center gap-2">
                <x-tables.badge id="viewUserRole" variant="neutral"></x-tables.badge>

                {{-- One badge per status; JS shows the matching one. --}}
                @foreach ($statuses as $key => $label)
                    <span data-status-badge="{{ $key }}" class="hidden">
                        <x-tables.badge :variant="$statusVariants[$key]">{{ $label }}</x-tables.badge>
                    </span>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Show account fields for staff, citizens, or everyone according to their group. --}}
    <dl class="grid gap-x-6 gap-y-4 border-t border-(--gray-200) p-6 sm:grid-cols-2 dark:border-white/10">
        @foreach ($detailFields as $field => $info)
            <div>
                <dt class="text-(--blue-700) text-xs font-bold uppercase tracking-wide dark:text-(--celadon-500)">{{ $info[0] }}</dt>
                <dd class="mt-1 text-sm text-(--gray-900) dark:text-(--gray-200)" data-field="{{ $field }}"
                    data-group="{{ $info[1] }}"></dd>
            </div>
        @endforeach
    </dl>

    {{-- Permissions summary (staff only) --}}
    <div id="viewUserPermissions" class="hidden border-t border-(--gray-200) px-6 py-4 dark:border-white/10">
        <p class="text-(--blue-700) text-xs font-bold uppercase tracking-wide dark:text-(--celadon-500)">Permissions</p>
        <p class="mt-1 text-sm text-(--gray-700) dark:text-(--gray-200)"><span id="viewUserPermissionCount">0</span> permission(s) granted</p>
    </div>

    </div>
    @if (auth()->user()->hasPermission('permits.review'))
        <section id="userHistory" hidden class="min-w-0 border-(--gray-200) p-5 max-lg:border-t lg:border-l dark:border-white/10"
            data-url="{{ route('admin.users.history', 'RECORD') }}">
            @php
                $historyStatuses = collect(\App\Http\Controllers\Admin\UserController::HISTORY_STATUSES)
                    ->mapWithKeys(fn ($value) => [$value => ucfirst(str_replace('_', ' ', $value))]);
            @endphp
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h3 class="text-lg font-semibold">Request History</h3>
                <div class="ml-auto grid w-full min-w-0 grid-cols-[minmax(0,1fr)_auto_auto] items-center gap-1.5
                    sm:flex sm:w-auto sm:max-w-full sm:flex-wrap sm:justify-end sm:gap-2 [&_.table-control]:bg-none!
                    max-sm:[&_.table-control]:h-10! max-sm:[&_.table-control]:text-xs!
                    max-sm:[&_select.table-control]:pl-6! max-sm:[&_select.table-control]:pr-1.5!
                    max-sm:[&_summary.table-control]:gap-1 max-sm:[&_summary.table-control]:px-2!
                    max-sm:[&_svg.absolute]:left-1.5 max-sm:[&_svg.absolute]:size-3.5 max-sm:[&_summary_svg]:size-3.5">
                    <span class="relative inline-flex min-w-0">
                        <svg aria-hidden="true" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M3 5h18l-7 8v5l-4 2v-7L3 5Z" /></svg>
                        <x-tables.filter type="select" param="status" title="Request status"
                            :options="['' => 'Status'] + $historyStatuses->all()"
                            class="table-control w-full! pl-9! bg-none! text-ellipsis sm:w-40!" />
                    </span>
                    <x-tables.date-filter action="" :params="[]" from="history_from" to="history_to" align="right" />
                    <x-tables.sort action="" :params="[]" />
                </div>
            </div>
            <div data-loading hidden role="status"><x-loading-indicator /> Loading request history…</div>
            <div data-error hidden role="alert" class="text-sm text-red-600 dark:text-red-300">
                <span></span> <button type="button" class="underline">Retry</button>
            </div>
            <div data-results aria-live="polite"></div>
        </section>
    @endif
    </div>
    <x-slot:footer>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <button type="button" id="viewUserPermissionsBtn"
                class="hidden items-center justify-center gap-2 rounded-md border border-(--blue-700)/30 bg-(--white) px-4 py-3 text-sm font-semibold text-(--blue-700) transition hover:bg-(--blue-50) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-500) dark:border-(--celadon-500)/40 dark:bg-transparent dark:text-(--celadon-500) dark:hover:bg-(--celadon-500)/10 dark:focus-visible:ring-(--celadon-500)">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path
                        d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" />
                    <path d="m9 12 2 2 4-4" />
                </svg>
                Permissions
            </button>

            @if (auth()->user()->hasPermission('residents.issue-sign-in'))
                <button type="button" id="viewResidentIssueSignInBtn"
                    aria-haspopup="dialog" aria-controls="issueResidentSignInModal"
                    class="hidden items-center justify-center rounded-md border border-(--blue-700)/30 px-4 py-3 text-sm font-semibold text-(--blue-700) hover:bg-(--blue-50) focus-visible:outline-2 focus-visible:outline-offset-2 dark:border-(--celadon-500)/40 dark:text-(--celadon-500) dark:hover:bg-(--celadon-500)/10">
                    Issue Sign-In Details
                </button>
            @endif

            @if (auth()->user()->hasPermission('residents.verify-in-person'))
                <a id="viewResidentPhotoBtn" href="#"
                    class="hidden items-center justify-center rounded-md border border-(--blue-700)/30 px-4 py-3 text-sm font-semibold text-(--blue-700) hover:bg-(--blue-50) dark:border-(--celadon-500)/40 dark:text-(--celadon-500) dark:hover:bg-(--celadon-500)/10">
                    Take Resident Photo
                </a>
            @endif

            <div class="grid grid-cols-2 gap-3 sm:ml-auto sm:w-80">
                <button type="button" data-modal-close
                    class="w-full rounded-md border border-(--gray-300) bg-(--white) px-4 py-2.5 text-sm font-semibold text-(--gray-700) transition hover:bg-(--gray-100) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-500) dark:border-white/20 dark:bg-transparent dark:text-(--gray-200) dark:hover:bg-white/10 dark:focus-visible:ring-(--celadon-500)">
                    Cancel
                </button>
                <x-form.button type="button" id="viewUserEditBtn" color="#1F3F7A" hoverColor="#173266" class="w-full">
                    Edit
                </x-form.button>
            </div>
        </div>
    </x-slot:footer>
    </x-modal>

    @if (auth()->user()->hasPermission('residents.issue-sign-in'))
        @include('admin.residents.partials.issue-sign-in', ['resident' => null])
    @endif

    <script>
        (function() {
            let initialized;
            function initializeViewUser() {
                const modal = document.getElementById('viewUserModal');
                if (!modal || modal === initialized) return;
                initialized = modal;
                const $ = (id) => document.getElementById(id);
                let currentId = null;
                const panel = $('userHistory');
                const dates = panel?.querySelector('[data-table-date]');
                const dateForm = dates?.querySelector('form');
                const fields = {
                    status: panel?.querySelector('[name="status"]'),
                    sort: panel?.querySelector('[name="sort"]'),
                    from: dateForm?.querySelector('[data-date-from]'),
                    to: dateForm?.querySelector('[data-date-to]'),
                };
                let appliedDates = {};
                function applyDates() {
                    appliedDates = { from: fields.from.value, to: fields.to.value };
                    dates.querySelector('summary').toggleAttribute('data-active', !!(appliedDates.from || appliedDates.to));
                    dates.open = false;
                }
                function clearDates() {
                    fields.from.value = fields.to.value = '';
                    fields.to.min = fields.from.min;
                    applyDates();
                }
                const results = panel?.querySelector('[data-results]');
                const error = panel?.querySelector('[data-error]');
                const loading = panel?.querySelector('[data-loading]');
                let pending, record, page;

                async function loadHistory(next = 1) {
                    pending?.abort();
                    pending = new AbortController();
                    const { signal } = pending;
                    page = next;
                    results.replaceChildren();
                    error.hidden = true;
                    loading.hidden = false;
                    for (const field of Object.values(fields)) {
                        field.removeAttribute('aria-invalid');
                        field.classList.remove('ring-2', 'ring-red-500');
                    }
                    const url = new URL(panel.dataset.url.replace('RECORD', record));
                    url.search = new URLSearchParams({ ...appliedDates, status: fields.status.value, sort: fields.sort.value });
                    url.searchParams.set('page', page);
                    try {
                        const response = await fetch(url, { signal, headers: { Accept: 'application/json' } });
                        const data = await response.json();
                        if (signal.aborted) return;
                        if (response.status === 422 && data.errors) {
                            for (const name of Object.keys(data.errors)) {
                                const field = fields[name];
                                field?.setAttribute('aria-invalid', 'true');
                                field?.classList.add('ring-2', 'ring-red-500');
                            }
                            error.querySelector('span').textContent = Object.values(data.errors).flat().join(' ');
                            error.hidden = false;
                        } else if (response.ok && typeof data.html === 'string') {
                            results.innerHTML = data.html;
                        } else {
                            throw new Error();
                        }
                    } catch {
                        if (signal.aborted) return;
                        error.querySelector('span').textContent = 'Unable to load request history.';
                        error.hidden = false;
                    } finally {
                        if (!signal.aborted) loading.hidden = true;
                    }
                }
                fields.status?.addEventListener('change', () => loadHistory());
                panel?.addEventListener('submit', event => {
                    event.preventDefault();
                    event.stopPropagation();
                    if (event.target === dateForm) applyDates();
                    loadHistory();
                });
                dateForm?.querySelector('a').addEventListener('click', event => {
                    event.preventDefault();
                    event.stopPropagation();
                    clearDates();
                    loadHistory();
                });
                dates?.addEventListener('toggle', () => {
                    if (!dates.open) return;
                    fields.from.value = appliedDates.from || '';
                    fields.to.value = appliedDates.to || '';
                    fields.to.min = fields.from.value || fields.from.min;
                });
                error?.querySelector('button').addEventListener('click', () => loadHistory(page));
                results?.addEventListener('click', event => {
                    const button = event.target.closest('[data-history-page]');
                    if (button) loadHistory(Number(button.dataset.historyPage));
                });

                window.openDirectoryModal = function(key) {
                    const u = (window.directoryRecords || {})[key];
                    if (!u) return;
                    currentId = u.id;

                    // Photo, or initials when there is no photo
                    const img = $('viewUserAvatar');
                    if (u.avatar_url) img.src = u.avatar_url;
                    img.classList.toggle('hidden', !u.avatar_url);
                    $('viewUserInitials').classList.toggle('hidden', !!u.avatar_url);
                    $('viewUserInitials').textContent = window.userInitials(u.name);

                    $('viewUserName').textContent = u.name;
                    $('viewUserEmail').textContent = u.email || 'No email address';
                    $('viewUserRole').textContent = u.role_label || u.role;

                    // Show only the badge that matches this account's status
                    modal.querySelectorAll('[data-status-badge]').forEach((el) =>
                        el.classList.toggle('hidden', el.dataset.statusBadge !== u.status));

                    // Staff fields hide for citizens, citizen fields hide for staff / admin
                    const isCitizen = u.role === 'citizen' || u.role === 'resident';
                    modal.querySelectorAll('[data-field]').forEach((el) => {
                        const group = el.dataset.group;
                        el.textContent = u[el.dataset.field] || '—';
                        el.parentElement.classList.toggle('hidden',
                            (group === 'staff' && isCitizen) || (group === 'citizen' && !isCitizen));
                    });

                    $('viewUserPermissions').classList.toggle('hidden', !u.is_account || !u.is_staff);
                    $('viewUserPermissionCount').textContent = u.permission_count || 0;

                    // Permissions button: staff only, and nobody manages their own
                    const canEditAccount = u.is_account && @json(auth()->user()->hasPermission('users.update')) && !(u.role === 'admin' && !@json(auth()->user()->isAdmin()));
                    $('viewUserEditBtn').classList.toggle('hidden', !canEditAccount);
                    const showPerms = u.is_account && @json(auth()->user()->hasPermission('users.manage-permissions')) && u.is_staff && !u.is_self;
                    $('viewUserPermissionsBtn').classList.toggle('hidden', !showPerms);
                    $('viewUserPermissionsBtn').classList.toggle('inline-flex', showPerms);

                    const issueButton = $('viewResidentIssueSignInBtn');
                    if (issueButton) {
                        const canIssue = !!u.issue_sign_in_url;
                        issueButton.classList.toggle('hidden', !canIssue);
                        issueButton.classList.toggle('inline-flex', canIssue);

                        const form = $('issueResidentSignInForm');
                        form.action = u.issue_sign_in_url || '#';
                        form.elements.verification_version.value = u.issue_sign_in_version || '';
                        form.querySelector('[data-issue-resident-name]').textContent = u.name;
                    }
                    const photoLink = $('viewResidentPhotoBtn');
                    if (photoLink) {
                        photoLink.href = u.resident_photo_url || '#';
                        photoLink.classList.toggle('hidden', !u.resident_photo_url);
                        photoLink.classList.toggle('inline-flex', !!u.resident_photo_url);
                    }

                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    if (panel) {
                        pending?.abort();
                        record = key;
                        const dialog = modal.firstElementChild;
                        dialog.classList.toggle('max-w-3xl', !isCitizen);
                        dialog.classList.toggle('max-w-6xl', isCitizen);
                        const body = modal.querySelector('[data-modal-body]');
                        body.classList.toggle('lg:flex', isCitizen);
                        $('viewUserLayout').className = isCitizen
                            ? 'w-full lg:grid lg:grid-cols-[35%_65%] lg:grid-rows-[minmax(0,1fr)] lg:[&>*]:overflow-y-auto'
                            : '';
                        $('viewUserLayout').firstElementChild.scrollTop = panel.scrollTop = 0;
                        panel.hidden = !isCitizen;
                        results.replaceChildren();
                        fields.status.value = '';
                        fields.sort.value = 'newest';
                        clearDates();
                        body.scrollTop = 0;
                        if (isCitizen) loadHistory();
                    }
                };

                window.openViewUserModal = function(id) {
                    window.openDirectoryModal(`account-${id}`);
                };

                window.closeViewUserModal = function() {
                    pending?.abort();
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                };

                $('viewResidentIssueSignInBtn')?.addEventListener('click', () => {
                    if (!$('issueResidentSignInForm').elements.verification_version.value) return;
                    closeViewUserModal();
                    const confirmation = $('issueResidentSignInModal');
                    confirmation.classList.remove('hidden');
                    confirmation.classList.add('flex');
                });

                $('viewUserPermissionsBtn').addEventListener('click', function() {
                    closeViewUserModal();
                    openPermissionsModal(currentId);
                });

                $('viewUserEditBtn').addEventListener('click', function() {
                    closeViewUserModal();
                    openEditUserModal(currentId);
                });
            }
            initializeViewUser();
            document.addEventListener('admin:content-swapped', initializeViewUser);
        })();
    </script>
