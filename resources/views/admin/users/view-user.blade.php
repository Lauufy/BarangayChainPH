{{-- Read-only account/resident popup. Filled from the current directory page. --}}
<x-admin.modal id="viewUserModal" title="Record details" subtitle="Account and resident profile information."
    size="max-w-3xl">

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
                };

                window.openViewUserModal = function(id) {
                    window.openDirectoryModal(`account-${id}`);
                };

                window.closeViewUserModal = function() {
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
