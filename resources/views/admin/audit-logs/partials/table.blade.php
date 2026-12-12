<x-tables.card live-query="audit-logs" :paginator="$logs" :searchable="false" item-label="audit records"
    :per-page-options="[10, 15, 20, 25, 50]">
    <x-tables.toolbar key="audit-logs" :search-url="route('admin.audit-logs.sections.table')" :total="$logs->total()" total-label="Matching Records" :search="true"
        search-placeholder="Search actor, action, or affected record" :date-action="route('admin.audit-logs.index')"
        :date-legacy="isset($filters['date']) ? ['from' => $filters['date'], 'to' => $filters['date']] : null"
        :date-legacy-keys="['date']" :date-clear-keys="['from_time', 'to_time']">
        <x-slot:searchActions>
            <details id="audit-filters" class="relative" @if ($errors->hasAny(['from_time', 'to_time'])) open @endif>
                <summary class="table-control">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M3 5h18l-7 8v5l-4 2v-7L3 5Z" /></svg>
                    Filters
                    @php($activeFilterCount = collect([$filters['user_id'] ?? null, $filters['user_role'] ?? null, $filters['action'] ?? null, $filters['outcome'] ?? null, $filters['from_time'] ?? null, $filters['to_time'] ?? null])->filter(fn ($value) => filled($value))->count())
                    @if ($activeFilterCount > 0)
                        <span class="grid size-5 place-items-center rounded-full bg-blue-600 text-[11px] font-semibold text-white">{{ $activeFilterCount }}</span>
                    @endif
                </summary>
                <form method="GET" action="{{ route('admin.audit-logs.index') }}"
                    class="absolute right-0 z-30 mt-2 grid w-[min(92vw,44rem)] gap-3 rounded-md border border-slate-200 bg-white p-4 text-left shadow-lg sm:grid-cols-2 dark:border-slate-700 dark:bg-slate-900"
                    data-audit-filter-form>
                    <x-tables.query-fields :params="request()->only(['category', 'full', 'per_page', 'from', 'to', 'date', 'sort', 'search'])" />

                    <div>
                        <label for="audit-user-filter" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Administrator or staff</label>
                        <select id="audit-user-filter" name="user_id" class="admin-field appearance-none" data-audit-filter>
                            <option value="">All staff</option>
                            @foreach ($staff as $person)
                                <option value="{{ $person->id }}" @selected((string) ($filters['user_id'] ?? '') === (string) $person->id)>{{ $person->name }} ({{ ucfirst($person->role) }})</option>
                            @endforeach
                        </select>
                        @error('user_id') <p role="alert" class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="audit-role" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Actor role</label>
                        <select id="audit-role" name="user_role" class="admin-field appearance-none" data-audit-filter>
                            <option value="">All roles</option>
                            @foreach (['admin' => 'Administrator', 'staff' => 'Staff', 'citizen' => 'Citizen'] as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['user_role'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="audit-action-filter" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Action</label>
                        <select id="audit-action-filter" name="action" class="admin-field appearance-none" data-audit-filter>
                            <option value="">All actions in this category</option>
                            @foreach ($actions as $action)
                                <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ \Illuminate\Support\Str::headline(str_replace('.', ' ', $action)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="audit-outcome-filter" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Outcome</label>
                        <select id="audit-outcome-filter" name="outcome" class="admin-field appearance-none" data-audit-filter>
                            <option value="">All outcomes</option>
                            <option value="success" @selected(($filters['outcome'] ?? '') === 'success')>Success</option>
                            <option value="failed" @selected(($filters['outcome'] ?? '') === 'failed')>Failed</option>
                            <option value="pending" @selected(($filters['outcome'] ?? '') === 'pending')>Pending or dispatched</option>
                            <option value="unknown" @selected(($filters['outcome'] ?? '') === 'unknown')>Unknown historical outcome</option>
                        </select>
                    </div>
                    <div>
                        <label for="audit-from-time" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Start time</label>
                        <input id="audit-from-time" name="from_time" type="time" @disabled(! isset($filters['from']) && ! isset($filters['date'])) value="{{ $filters['from_time'] ?? '' }}" class="admin-field" data-audit-filter>
                        @error('from_time') <p role="alert" class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="audit-to-time" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">End time</label>
                        <input id="audit-to-time" name="to_time" type="time" @disabled(! isset($filters['to']) && ! isset($filters['date'])) value="{{ $filters['to_time'] ?? '' }}" class="admin-field" data-audit-filter>
                        @error('to_time') <p role="alert" class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2">
                        <a href="{{ route('admin.audit-logs.index', request()->only(['category', 'full', 'per_page', 'from', 'to', 'date', 'sort', 'search'])) }}"
                            class="text-sm font-medium text-slate-600 underline underline-offset-2 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white">Reset filters</a>
                        <span data-audit-filter-loading hidden role="status" aria-live="polite" class="inline-flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                            <x-loading-indicator size="4" class="text-blue-600 dark:text-blue-400" /> Updating filters…
                        </span>
                        <noscript><button type="submit" class="text-sm underline">Apply filters</button></noscript>
                    </div>
                </form>
            </details>

            @php($downloadQuery = request()->except(['search', 'page', 'per_page', 'full']))
            <details class="relative" data-audit-download-menu>
                <summary class="inline-flex h-10 cursor-pointer list-none items-center gap-2 whitespace-nowrap rounded-lg bg-blue-900 px-4 text-sm font-semibold text-white shadow-sm transition marker:content-none hover:bg-blue-800 [&::-webkit-details-marker]:hidden">
                    Download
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
