{{-- Staff permissions popup. Filled by JS from window.userRecords (set in index.blade.php). --}}
<form id="permissionsForm" action="#" method="POST" class="contents">
    @csrf
    @method('PUT')

    <x-admin.modal id="permissionsModal" title="Staff permissions"
        subtitle="Choose which modules this staff member can use." size="max-w-2xl" :close-on-backdrop="false">

        <input type="hidden" name="permissions_user_id" id="permissionsUserId" value="{{ $permissionsUserId }}">

        {{-- Staff member --}}
        <div class="flex items-center gap-3 border-b border-(--gray-200) bg-(--gray-50) px-6 py-4 dark:border-white/10 dark:bg-white/5">
            <div
                class="grid size-10 shrink-0 place-items-center overflow-hidden rounded-full border border-(--celadon-600)/30 bg-(--celadon-500)/10 text-sm font-semibold text-(--blue-700) dark:border-(--celadon-500)/30 dark:text-(--celadon-500)">
                <img id="permissionsAvatar" class="hidden size-full object-cover" alt="">
                <span id="permissionsInitials"></span>
            </div>
            <div class="min-w-0">
                <p id="permissionsName" class="truncate text-sm font-semibold text-(--gray-900) dark:text-(--off-white)"></p>
                <p id="permissionsEmail" class="truncate text-xs text-(--gray-500) dark:text-(--gray-300)"></p>
            </div>
        </div>

        <div class="space-y-5 p-6">
            <x-feedbacks.form-errors id="permissionsErrors" bag="updatePermissions" />

            {{-- Always-available note --}}
            <div class="flex gap-3 border-l-4 border-(--celadon-600) bg-(--celadon-500)/10 px-4 py-3 dark:border-(--celadon-500)">
                <svg class="mt-0.5 h-4 w-4 shrink-0 text-(--celadon-600) dark:text-(--celadon-500)" viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                    aria-hidden="true">
                    <circle cx="12" cy="12" r="9" />
                    <path d="M12 11v5M12 8h.01" />
                </svg>
                <p class="text-sm leading-relaxed text-(--gray-700) dark:text-(--gray-200)">
                    Dashboard, My Profile and Notifications are always available. Enable View to select actions in a module.
                </p>
            </div>

            {{-- Module list --}}
            <div class="flex items-center justify-between gap-3">
                <p class="text-sm font-semibold text-(--gray-900) dark:text-(--off-white)">Modules</p>

                <div class="flex items-center gap-3 text-xs">
                    <span id="permissionsCount" class="text-(--gray-500) dark:text-(--gray-300)"></span>
                    <span class="h-3 border-l border-(--gray-200) dark:border-white/15" aria-hidden="true"></span>
                    <button type="button" id="permissionsAll"
                        class="font-semibold text-(--blue-700) hover:underline dark:text-(--celadon-500)">Select all</button>
                    <button type="button" id="permissionsNone"
                        class="font-semibold text-(--gray-500) hover:text-(--gray-800) hover:underline dark:text-(--gray-300) dark:hover:text-(--off-white)">Clear</button>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($permissionList as $key => $label)
                    <fieldset class="rounded-md border p-3 space-y-2">
                        <legend class="px-1 font-semibold">{{ $label }}</legend>
                        <label class="block">
                            <input type="checkbox" name="permissions[]" value="{{ $key }}" data-pm-box
                                @disabled(!auth()->user()->hasPermission($key)) @checked(in_array($key, $oldPermissions, true))>
                            View
                        </label>
                        @foreach (config('permissions.actions')[$key] ?? [] as $action => $name)
                            <label class="block pl-5">
                                <input type="checkbox" name="permissions[]" value="{{ $action }}" data-pm-box
                                    data-parent="{{ $key }}" data-assignable="{{ (int) auth()->user()->hasPermission($action) }}"
                                    @checked(in_array($action, $oldPermissions, true))>
                                {{ $name }}
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
        </div>

        <x-slot:footer>
            <div class="grid grid-cols-2 gap-3 sm:ml-auto sm:w-96">
                <button type="button" data-modal-close
                    class="w-full rounded-md border border-(--gray-300) bg-(--white) px-4 py-2.5 text-sm font-semibold text-(--gray-700) transition hover:bg-(--gray-100) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-500) dark:border-white/20 dark:bg-transparent dark:text-(--gray-200) dark:hover:bg-white/10 dark:focus-visible:ring-(--celadon-500)">
                    Cancel
                </button>

                <x-form.button color="#1F3F7A" hoverColor="#173266" type="submit" loading-text="Saving..."
                    class="w-full">
                    Save Permissions
                </x-form.button>
            </div>
        </x-slot:footer>
        </x-modal>
</form>

<script>
    (function() {
        const modal = document.getElementById('permissionsModal');
        const form = document.getElementById('permissionsForm');
        const $ = (id) => document.getElementById(id);
        const boxes = () => [...form.querySelectorAll('[data-pm-box]')];

        function updateCount() {
            const all = boxes();
            for (const box of all.filter(b => b.dataset.parent)) {
                const parent = all.find(b => b.value === box.dataset.parent);
                box.disabled = !parent.checked || box.dataset.assignable !== '1';
                if (!parent.checked) box.checked = false;
            }
            $('permissionsCount').textContent = `${all.filter((b) => b.checked).length} of ${all.length} selected`;
        }

        // keepOld = true when reopening after a failed save: keep the boxes the user ticked.
        window.openPermissionsModal = function(id, keepOld = false) {
            const u = window.userRecords[id];
            if (!u) return;

            if (typeof closeViewUserModal === 'function') closeViewUserModal();

            form.action = u.permissions_url;
            $('permissionsUserId').value = id;

            const img = $('permissionsAvatar');
            const initials = $('permissionsInitials');
            if (u.avatar_url) {
                img.src = u.avatar_url;
                img.alt = u.name;
                img.classList.remove('hidden');
                initials.classList.add('hidden');
            } else {
                img.classList.add('hidden');
                initials.classList.remove('hidden');
                initials.textContent = window.userInitials(u.name);
            }
            $('permissionsName').textContent = u.name;
            $('permissionsEmail').textContent = u.email;

            if (!keepOld) {
                $('permissionsErrors')?.remove();
                const granted = u.permissions || [];
                boxes().forEach((b) => b.checked = granted.includes(b.value));
            }

            updateCount();
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        };

        window.closePermissionsModal = function() {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        };

        form.addEventListener('change', (e) => {
            if (e.target.matches('[data-pm-box]')) updateCount();
        });
        $('permissionsAll').addEventListener('click', () => {
            boxes().filter(b => !b.disabled || b.dataset.assignable === "1").forEach(b => b.checked = true);
            updateCount();
        });
        $('permissionsNone').addEventListener('click', () => {
            boxes().filter(b => !b.disabled).forEach(b => b.checked = false);
            updateCount();
        });

        @if ($permissionsReopenId)
            openPermissionsModal({{ $permissionsReopenId }}, true);
        @endif
    })();
</script>
