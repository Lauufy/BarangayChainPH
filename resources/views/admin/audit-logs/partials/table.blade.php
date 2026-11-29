@php use Illuminate\Support\Str; @endphp

<x-tables.card :paginator="$logs" :searchable="false" item-label="audit records"
    :per-page-options="[10, 15, 20, 25, 50]">
    <x-tables.toolbar key="audit-logs" :total="$logs->total()" total-label="All Records" :search="true"
        search-placeholder="Search user, action, or record">
        <x-slot:searchActions>
            <details id="audit-filters" class="relative">
                <summary class="inline-flex h-10 cursor-pointer list-none items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 text-sm font-medium text-slate-800 transition marker:content-none hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden">
                    Filters
                    @if (collect([$userFilter, $actionFilter, $dateFilter])->filter(fn ($v) => filled($v))->count())
                        <span class="grid size-5 place-items-center rounded-full bg-blue-600 text-[11px] font-semibold text-white">
                            {{ collect([$userFilter, $actionFilter, $dateFilter])->filter(fn ($v) => filled($v))->count() }}
                        </span>
                    @endif
                </summary>
                <form method="GET" action="{{ route('admin.audit-logs.index') }}"
                    class="absolute right-0 z-30 mt-2 w-72 space-y-3 rounded-md border border-slate-200 bg-white p-4 text-left shadow-lg dark:border-slate-700 dark:bg-slate-900">
                    <input type="hidden" name="per_page" value="{{ request('per_page') }}">
                    @if (request()->boolean('full'))
                        <input type="hidden" name="full" value="1">
                    @endif
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300" for="f-user">User ID</label>
                        <input id="f-user" name="user_id" type="number" min="1" value="{{ $userFilter }}" class="block h-9 w-full rounded-sm border border-slate-300 bg-white px-2.5 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300" for="f-action">Action key</label>
                        <input id="f-action" name="action" type="text" value="{{ $actionFilter }}" class="block h-9 w-full rounded-sm border border-slate-300 bg-white px-2.5 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300" for="f-date">Date</label>
                        <input id="f-date" name="date" type="date" value="{{ $dateFilter }}" class="block h-9 w-full rounded-sm border border-slate-300 bg-white px-2.5 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button type="submit" class="inline-flex h-9 items-center rounded-sm bg-blue-600 px-4 text-sm font-semibold text-white">Apply</button>
                    </div>
                </form>
            </details>
        </x-slot:searchActions>
    </x-tables.toolbar>

    <x-tables.table :heads="['User', 'Action', 'Record', 'Changes', 'Date & Time']"
        :empty="$isEmpty" message="No audit records match these filters." hint="Try removing a filter or changing the date.">
        @foreach ($logs as $log)
            <x-tables.row>
                <td data-title><x-tables.user-cell :name="$log['user']" /></td>
                <td data-side="right">
                    <x-tables.badge class="gap-1.5 rounded-full!" :variant="match (true) {
                        Str::contains(Str::lower(Str::afterLast($log['action'], '.')), ['create', 'issue', 'approve', 'verif', 'add']) => 'success',
                        Str::contains(Str::lower(Str::afterLast($log['action'], '.')), ['delete', 'reject', 'revoke', 'fail', 'remove']) => 'danger',
                        Str::contains(Str::lower(Str::afterLast($log['action'], '.')), ['update', 'edit', 'change']) => 'info',
                        default => 'neutral',
                    }">
                        {{ Str::headline(Str::afterLast($log['action'], '.') ?: $log['action']) }}
                    </x-tables.badge>
                </td>
                <td data-label="Record" class="font-medium text-slate-900 dark:text-slate-100">{{ $log['record'] }}</td>
                <td data-label="Changes">
                    @if (trim((string) $log['changes']) === '')
                        <span class="text-slate-400">—</span>
                    @else
                        <button type="button" data-audit-open
                            data-user="{{ $log['user'] }}" data-action="{{ $log['action'] }}"
                            data-record="{{ $log['record'] }}" data-date="{{ $log['date'] }}"
                            data-changes="{{ trim((string) $log['changes']) }}"
                            class="cursor-pointer text-sm font-medium text-blue-600 underline-offset-2 hover:underline">
                            View changes
                        </button>
                        <noscript>
                            <details>
                                <summary class="cursor-pointer text-sm font-medium text-blue-600 underline-offset-2 hover:underline">View changes</summary>
                                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $log['changes'] }}</p>
                            </details>
                        </noscript>
                    @endif
                </td>
                <td data-date data-label="Date & time" class="whitespace-nowrap text-slate-500 dark:text-slate-400">{{ $log['date'] }}</td>
            </x-tables.row>
        @endforeach
    </x-tables.table>
</x-tables.card>
