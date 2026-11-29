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
                class="grid size-11 shrink-0 place-items-center overflow-hidden rounded-full border border-(--celadon-600)/30 bg-(--celadon-500)/10 text-sm font-semibold text-(--blue-700) dark:border-(--celadon-500)/30 dark:text-(--celadon-500)">
                <img id="permissionsAvatar" class="hidden size-full object-cover" alt="">
                <span id="permissionsInitials"></span>
            </div>
            <div class="min-w-0">
                <p id="permissionsName" class="truncate text-sm font-semibold text-(--gray-900) dark:text-(--off-white)"></p>
                <p id="permissionsEmail" class="truncate text-xs text-(--gray-500) dark:text-(--gray-300)"></p>
            </div>
        </div>

        <div class="space-y-4 p-6">
            <x-feedbacks.form-errors id="permissionsErrors" bag="updatePermissions" />

            {{-- Always-available note --}}
            <p class="flex items-start gap-2 text-xs leading-relaxed text-(--gray-500) dark:text-(--gray-300)">
                <svg class="mt-0.5 size-4 shrink-0 text-(--celadon-600) dark:text-(--celadon-500)" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                    aria-hidden="true">
                    <circle cx="12" cy="12" r="9" />
                    <path d="M12 11v5M12 8h.01" />
                </svg>
                <span>Dashboard, My Profile and Notifications are always available. Turn on a module to choose its actions.</span>
            </p>

            {{-- Toolbar --}}
            <div class="flex items-center justify-between gap-3">
                <p class="text-sm font-semibold text-(--gray-900) dark:text-(--off-white)">Modules</p>

                <div class="flex items-center gap-3 text-xs">
                    <span id="permissionsCount"
                        class="rounded-full bg-(--gray-100) px-2.5 py-1 font-medium text-(--gray-600) dark:bg-white/10 dark:text-(--gray-200)"></span>
                    <button type="button" id="permissionsAll"
                        class="font-semibold text-(--blue-700) hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-500) dark:text-(--celadon-500)">Select all</button>
                    <button type="button" id="permissionsNone"
                        class="font-semibold text-(--gray-500) hover:text-(--gray-800) hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-500) dark:text-(--gray-300) dark:hover:text-(--off-white)">Clear</button>
                </div>
            </div>

            {{-- Module list --}}
            <div class="max-h-[46vh] space-y-2.5 overflow-y-auto pr-1">
                @foreach ($permissionList as $key => $label)
                    @php($actions = config('permissions.actions')[$key] ?? [])
                    @php($canGrantView = auth()->user()->hasPermission($key))

                    <fieldset data-pm-module data-on="false"
                        class="group rounded-lg border border-(--gray-200) bg-(--white) transition-colors data-[on=true]:border-(--celadon-600)/50 dark:border-white/10 dark:bg-transparent dark:data-[on=true]:border-(--celadon-500)/40">
                        <legend class="sr-only">{{ $label }}</legend>

                        {{-- Module header: View switch --}}
                        <label
                            class="flex cursor-pointer items-center justify-between gap-3 px-4 py-3 has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60"
                            @unless ($canGrantView) title="You don't have this permission" @endunless>
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-semibold text-(--gray-900) dark:text-(--off-white)">{{ $label }}</span>
                                <span data-pm-module-count class="block text-xs text-(--gray-500) dark:text-(--gray-300)">Off</span>
                            </span>

                            <span class="relative inline-flex h-5 w-9 shrink-0">
                                <input type="checkbox" name="permissions[]" value="{{ $key }}" data-pm-box
                                    class="peer sr-only" aria-label="Allow {{ $label }}"
                                    @disabled(!$canGrantView) @checked(in_array($key, $oldPermissions, true))>
                                <span
                                    class="absolute inset-0 rounded-full bg-(--gray-300) transition-colors peer-checked:bg-(--blue-700) peer-focus-visible:ring-2 peer-focus-visible:ring-(--blue-500) peer-focus-visible:ring-offset-2 dark:bg-white/20 dark:peer-checked:bg-(--celadon-600) dark:peer-focus-visible:ring-(--celadon-500) dark:peer-focus-visible:ring-offset-transparent"></span>
                                <span
                                    class="absolute left-0.5 top-0.5 size-4 rounded-full bg-white shadow-sm transition-transform peer-checked:translate-x-4"></span>
                            </span>
                        </label>

                        {{-- Actions --}}
                        @if (count($actions))
                            <div class="flex flex-wrap gap-2 border-t border-(--gray-200) px-4 py-3 dark:border-white/10">
                                @foreach ($actions as $action => $name)
                                    <label
                                        class="inline-flex cursor-pointer select-none items-center gap-2 rounded-md border border-(--gray-200) px-2.5 py-1.5 text-xs font-medium text-(--gray-700) transition-colors hover:bg-(--gray-50) has-[:checked]:border-(--celadon-600)/60 has-[:checked]:bg-(--celadon-500)/10 has-[:checked]:text-(--blue-700) has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-50 has-[:disabled]:hover:bg-transparent has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-(--blue-500) dark:border-white/15 dark:text-(--gray-200) dark:hover:bg-white/5 dark:has-[:checked]:border-(--celadon-500)/50 dark:has-[:checked]:text-(--celadon-500)"
                                        @unless (auth()->user()->hasPermission($action)) title="You don't have this permission" @endunless>
                                        <input type="checkbox" name="permissions[]" value="{{ $action }}" data-pm-box
                                            data-parent="{{ $key }}"
                                            data-assignable="{{ (int) auth()->user()->hasPermission($action) }}"
                                            class="size-3.5 rounded-sm accent-(--blue-700) focus:outline-none dark:accent-(--celadon-500)"
                                            @checked(in_array($action, $oldPermissions, true))>
                                        {{ $name }}
                                    </label>
                                @endforeach
                            </div>
                        @endif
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
                    Save permissions
                </x-form.button>
            </div>
        </x-slot:footer>
    </x-admin.modal>
</form>

<script>
    (function() {
        const modal = document.getElementById('permissionsModal');
        const form = document.getElementById('permissionsForm');
        const $ = (id) => document.getElementById(id);
        const boxes = () => [...form.querySelectorAll('[data-pm-box]')];

        function updateCount() {
            const all = boxes();

            // Actions depend on their module's View switch.
            for (const box of all.filter((b) => b.dataset.parent)) {
                const parent = all.find((b) => b.value === box.dataset.parent);
                box.disabled = !parent.checked || box.dataset.assignable !== '1';
                if (!parent.checked) box.checked = false;
            }

            // Per-module state + summary.
            form.querySelectorAll('[data-pm-module]').forEach((module) => {
                const view = module.querySelector('input:not([data-parent])');
                const actions = [...module.querySelectorAll('input[data-parent]')];
                const picked = actions.filter((a) => a.checked).length;

                module.dataset.on = view.checked;
                module.querySelector('[data-pm-module-count]').textContent = !view.checked ?
                    'Off' :
                    actions.length ? `On · ${picked} of ${actions.length} actions` : 'On';
            });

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
            boxes().filter((b) => !b.disabled || b.dataset.assignable === '1').forEach((b) => b.checked = true);
            updateCount();
        });
        $('permissionsNone').addEventListener('click', () => {
            boxes().filter((b) => !b.disabled).forEach((b) => b.checked = false);
            updateCount();
        });

        @if ($permissionsReopenId)
            openPermissionsModal({{ $permissionsReopenId }}, true);
        @endif
    })();
</script>