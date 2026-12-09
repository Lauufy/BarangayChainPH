@extends('layouts.admin')

@section('title', 'New Walk-in Application')

@section('content')
    <div class="admin-module space-y-5 p-4">
        <x-admin.page-header title="New Walk-in Application" text="Find a resident to begin an assisted service request.">
            @if (auth()->user()->hasPermission('residents.add'))
                <a href="{{ auth()->user()->hasPermission('users.view')
                    ? route('admin.users.index', ['create' => 'resident', 'walk_in' => 1])
                    : route('admin.residents.index', ['walk_in' => 1]) }}"
                    class="inline-flex h-10 items-center gap-2 whitespace-nowrap rounded-lg bg-(--blue-600) px-5 text-sm font-medium text-white shadow-sm transition hover:bg-(--blue-700) focus:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-500) focus-visible:ring-offset-1 dark:bg-(--blue-500) dark:hover:bg-(--blue-400)">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="M12 5v14"/></svg>
                    Register Resident
                </a>
            @endif
        </x-admin.page-header>

        @php($searchValue = old('search'))

        <x-tables.card id="walk-in-resident-results" data-live-query aria-busy="false" class="group/query"
            :paginator="$residents" :searchable="false" :per-page-options="[]">
            <x-tables.toolbar key="walk-in-residents" :total="$residents->total()"
                :total-label="$term === '' ? 'All Residents' : 'Matching Residents'"
                class="items-start! [&>div:last-child]:w-full sm:[&>div:last-child]:ml-auto sm:[&>div:last-child]:w-auto">
                <x-slot:searchActions>
                    <form method="GET" action="{{ route('admin.permits.walk-in') }}" role="search" data-live-query-form
                        class="relative w-full space-y-1 sm:w-auto">
                        <x-tables.search name="search" :value="is_string($searchValue) ? $searchValue : $term" :max-length="120"
                            label="Search by resident ID or name" placeholder="Search resident ID or name"
                            class="[&_input]:bg-slate-50 group-aria-busy/query:[&_span>svg]:invisible dark:[&_input]:bg-slate-900" />
                        <span role="status" class="pointer-events-none absolute top-0 left-3.5 hidden h-10 items-center text-slate-500 group-aria-busy/query:inline-flex dark:text-slate-400">
                            <x-loading-indicator />
                            <span class="sr-only">Searching residents...</span>
                        </span>
                        @error('search')
                            <p id="search-error" role="alert" class="text-sm text-rose-700 dark:text-rose-300">{{ $message }}</p>
                        @enderror
                        <p data-live-query-error hidden role="alert" class="text-sm text-rose-700 dark:text-rose-300">
                            Could not update results. Press Enter to search.
                        </p>
                    </form>
                    @if ($term !== '' || $errors->has('search'))
                        <a href="{{ route('admin.permits.walk-in') }}"
                            class="inline-flex h-10 items-center rounded-lg px-3 text-sm font-medium text-(--blue-700) underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-(--blue-500) dark:text-blue-300">Reset</a>
                    @endif
                </x-slot:searchActions>
            </x-tables.toolbar>

            <div class="account-directory">
                <x-tables.table :heads="['Resident', 'Account', 'Profile', ['label' => 'Actions', 'align' => 'center']]"
                    stacked :column-widths="[40, 21, 17, 22]" :empty="$residents->isEmpty()"
                    :message="$term === '' ? 'No residents found.' : 'No matching residents found.'"
                    :hint="$term === '' ? '' : 'Try a different resident name or ID.'">
                    @foreach ($residents as $resident)
                        @php($ready = $resident->hasCompleteDetails() && $resident->age())

                        <x-tables.row :details="false">
                            <td data-title class="max-sm:[&_p+p]:break-all">
                                <x-tables.user-cell :name="$resident->full_name ?: $resident->user?->name ?: 'Resident'"
                                    :record-id="$resident->resident_number" />
                            </td>
                            <td data-label="Account">{{ $resident->user ? 'Online account' : 'No online account' }}</td>
                            <td data-label="Profile">
                                <x-tables.badge status :variant="$ready ? 'success' : 'warning'">
                                    {{ $ready ? 'Ready' : 'Needs details' }}
                                </x-tables.badge>
                            </td>
                            <td data-side="full">
                                <div class="flex sm:justify-center max-sm:[&>.tbl-row-action]:w-full">
                                    <x-tables.action label="Select resident" icon="user-check"
                                        :href="route('admin.permits.walk-in.services', $resident)"
                                        class="text-sm font-semibold max-sm:w-full max-sm:[&+.tbl-tooltip]:hidden max-sm:[&_.tbl-action-label]:inline! max-sm:[&_svg]:hidden" />
                                </div>
                            </td>
                        </x-tables.row>
                    @endforeach
                </x-tables.table>
            </div>
        </x-tables.card>
    </div>
@endsection
