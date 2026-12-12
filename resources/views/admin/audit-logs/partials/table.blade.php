<x-tables.card :paginator="$logs" :searchable="false" item-label="audit records"
    :per-page-options="[10, 15, 20, 25, 50]">
    <x-tables.toolbar key="audit-logs" :total="$logs->total()" total-label="Matching Records" :search="true"
        search-placeholder="Search rows on this page">
        <x-slot:searchActions>
            <details id="audit-filters" class="relative">
                <summary class="inline-flex h-10 cursor-pointer list-none items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 text-sm font-medium text-slate-800 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                    Filters
                    @php($activeFilterCount = collect([$filters['user_id'] ?? null, $filters['user_role'] ?? null, $filters['action'] ?? null, $filters['outcome'] ?? null, $filters['from'] ?? $filters['date'] ?? null, $filters['to'] ?? null, $filters['from_time'] ?? null, $filters['to_time'] ?? null])->filter(fn ($value) => filled($value))->count())
                    @if ($activeFilterCount > 0)
                        <span class="grid size-5 place-items-center rounded-full bg-blue-600 text-[11px] font-semibold text-white">{{ $activeFilterCount }}</span>
                    @endif
                </summary>
                <form method="GET" action="{{ route('admin.audit-logs.index') }}"
                    class="absolute right-0 z-30 mt-2 grid w-[min(92vw,44rem)] gap-3 rounded-md border border-slate-200 bg-white p-4 text-left shadow-lg sm:grid-cols-2 dark:border-slate-700 dark:bg-slate-900"
                    data-audit-filter-form>
                    <input type="hidden" name="category" value="{{ $filters['category'] }}">
                    @if (request()->boolean('full')) <input type="hidden" name="full" value="1"> @endif
                    @if (request()->filled('per_page')) <input type="hidden" name="per_page" value="{{ request('per_page') }}"> @endif

                    <div>
                        <label for="audit-user-filter" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Administrator or staff</label>
                        <select id="audit-user-filter" name="user_id" class="admin-field" data-audit-filter>
                            <option value="">All staff</option>
                            @foreach ($staff as $person)
                                <option value="{{ $person->id }}" @selected((string) ($filters['user_id'] ?? '') === (string) $person->id)>{{ $person->name }} ({{ ucfirst($person->role) }})</option>
                            @endforeach
                        </select>
                        @error('user_id') <p role="alert" class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="audit-role" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Actor role</label>
                        <select id="audit-role" name="user_role" class="admin-field" data-audit-filter>
                            <option value="">All roles</option>
                            @foreach (['admin' => 'Administrator', 'staff' => 'Staff', 'citizen' => 'Citizen'] as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['user_role'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="audit-action-filter" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Action</label>
                        <select id="audit-action-filter" name="action" class="admin-field" data-audit-filter>
                            <option value="">All actions in this category</option>
                            @foreach ($actions as $action)
                                <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ \Illuminate\Support\Str::headline(str_replace('.', ' ', $action)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="audit-outcome-filter" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Outcome</label>
                        <select id="audit-outcome-filter" name="outcome" class="admin-field" data-audit-filter>
                            <option value="">All outcomes</option>
                            <option value="success" @selected(($filters['outcome'] ?? '') === 'success')>Success</option>
                            <option value="failed" @selected(($filters['outcome'] ?? '') === 'failed')>Failed</option>
                            <option value="pending" @selected(($filters['outcome'] ?? '') === 'pending')>Pending or dispatched</option>
                            <option value="unknown" @selected(($filters['outcome'] ?? '') === 'unknown')>Unknown historical outcome</option>
                        </select>
                    </div>
                    <div>
                        <label for="audit-from" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">From (PHT)</label>
                        <input id="audit-from" name="from" type="date" value="{{ $filters['from'] ?? $filters['date'] ?? '' }}" class="admin-field" data-audit-filter>
                        @error('from') <p role="alert" class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="audit-to" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">To (PHT)</label>
                        <input id="audit-to" name="to" type="date" value="{{ $filters['to'] ?? $filters['date'] ?? '' }}" class="admin-field" data-audit-filter>
                        @error('to') <p role="alert" class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="audit-from-time" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Start time</label>
                        <input id="audit-from-time" name="from_time" type="time" value="{{ $filters['from_time'] ?? '' }}" class="admin-field" data-audit-filter>
                        @error('from_time') <p role="alert" class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="audit-to-time" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">End time</label>
                        <input id="audit-to-time" name="to_time" type="time" value="{{ $filters['to_time'] ?? '' }}" class="admin-field" data-audit-filter>
                        @error('to_time') <p role="alert" class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="audit-sort" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Sort</label>
                        <select id="audit-sort" name="sort" class="admin-field" data-audit-filter>
                            <option value="newest" @selected(($filters['sort'] ?? 'newest') === 'newest')>Newest first</option>
                            <option value="oldest" @selected(($filters['sort'] ?? '') === 'oldest')>Oldest first</option>
                        </select>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2">
                        <a href="{{ route('admin.audit-logs.index', ['category' => $filters['category'], 'full' => request()->boolean('full') ? 1 : null, 'per_page' => request('per_page')]) }}"
                            class="text-sm font-medium text-slate-600 underline underline-offset-2 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white">Reset filters</a>
                        <span data-audit-filter-loading hidden role="status" aria-live="polite" class="inline-flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                            <x-loading-indicator size="4" class="text-blue-600 dark:text-blue-400" /> Updating filters…
                        </span>
                    </div>
                </form>
            </details>

            @php($downloadQuery = request()->except(['search', 'page', 'per_page', 'full']))
            <details class="relative" data-audit-download-menu>
                <summary class="inline-flex h-10 cursor-pointer list-none items-center gap-2 whitespace-nowrap rounded-lg bg-blue-900 px-4 text-sm font-semibold text-white shadow-sm transition marker:content-none hover:bg-blue-800 [&::-webkit-details-marker]:hidden">
                    Download
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9" /></svg>
                </summary>
                <div class="absolute right-0 z-30 mt-2 w-48 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                    @foreach (['csv' => 'CSV', 'pdf' => 'PDF'] as $format => $formatLabel)
                        <a href="{{ route('admin.exports.show', ['module' => 'audit-logs', 'format' => $format] + $downloadQuery) }}"
                            class="block px-4 py-2.5 text-sm font-medium text-slate-800 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">{{ $formatLabel }}</a>
                    @endforeach
                </div>
            </details>
        </x-slot:searchActions>
    </x-tables.toolbar>

    <x-tables.table :heads="['Performed By', 'Action', 'Affected Record', 'Outcome', 'Date & Time', 'Details']"
        :empty="$isEmpty" message="No audit records match these filters." hint="Reset filters or choose a different category or date range.">
        @foreach ($logs as $log)
            <x-tables.row :details="false">
                <td data-title data-label="Performed by">
                    <p class="wrap-anywhere font-medium text-slate-900 dark:text-slate-100">{{ $log['user'] }}</p>
                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ ucfirst($log['role']) }}</p>
                    <span class="sr-only">Actor ID {{ $log['user_id'] }}. Audit ID {{ $log['id'] }}. Module {{ $log['module'] }}.</span>
                </td>
                <td data-label="Action">{{ $log['action'] }}</td>
                <td data-label="Affected record" class="wrap-anywhere">{{ $log['record'] }}</td>
                <td data-side="right">
                    <x-tables.badge status :variant="match ($log['outcome']) { 'success' => 'success', 'failed' => 'danger', 'pending' => 'warning', default => 'neutral' }">{{ ucfirst($log['outcome']) }}</x-tables.badge>
                </td>
                <td data-date data-label="Date & time" class="text-slate-500 dark:text-slate-400">{{ $log['date'] ?? 'Unknown timestamp' }}</td>
                <td data-card-footer>
                    <button type="button" data-audit-open data-card-action aria-haspopup="dialog"
                        data-id="{{ $log['id'] }}" data-user="{{ $log['user'] }}" data-user-id="{{ $log['user_id'] }}"
                        data-role="{{ $log['role'] }}" data-module="{{ $log['module'] }}" data-action="{{ $log['action'] }}"
                        data-record="{{ $log['record'] }}" data-outcome="{{ $log['outcome'] }}" data-date="{{ $log['date'] ?? 'Unknown timestamp' }}"
                        data-changes="{{ $log['changes'] }}"
                        class="inline-flex w-full cursor-pointer items-center justify-center text-sm font-medium text-blue-600 underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 sm:w-auto">View details</button>
                    <noscript><details><summary class="cursor-pointer text-sm font-medium text-blue-600 underline-offset-2 hover:underline">View details</summary><p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $log['changes'] }}</p></details></noscript>
                </td>
            </x-tables.row>
        @endforeach
    </x-tables.table>
</x-tables.card>

<script>
    (function () {
        if (window.__auditFilterBound) return;
        window.__auditFilterBound = true;
        document.addEventListener('change', function (event) {
            if (!event.target.matches('[data-audit-filter]')) return;
            var form = event.target.closest('[data-audit-filter-form]');
            if (!form) return;
            var loading = form.querySelector('[data-audit-filter-loading]');
            if (loading) loading.hidden = false;
            form.setAttribute('aria-busy', 'true');
            form.requestSubmit();
        });
        document.addEventListener('click', function (event) {
            var anchor = event.target.closest('[data-audit-download-menu] a');
            if (anchor) document.querySelectorAll('[data-audit-download-menu]').forEach(function (menu) { menu.open = false; });
            var filters = document.getElementById('audit-filters');
            if (filters && filters.open && !filters.contains(event.target)) filters.open = false;
            var download = document.querySelector('[data-audit-download-menu]');
            if (download && download.open && !download.contains(event.target)) download.open = false;
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                document.querySelectorAll('[data-audit-download-menu], #audit-filters').forEach(function (menu) { menu.open = false; });
            }
        });
    })();
</script>
