@extends('layouts.admin')

@section('title', 'New Walk-in Application')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="New Walk-in Application" text="Find a resident to begin an assisted service request." />
        <section class="overflow-hidden rounded-xl border border-(--gray-200) bg-(--white) shadow-sm dark:border-white/10 dark:bg-(--blue-850)">
            <form method="GET" action="{{ route('admin.permits.walk-in') }}" class="flex flex-wrap items-end gap-3 border-b border-(--gray-200) p-4 dark:border-white/10">
                <label class="min-w-64 flex-1 text-sm font-medium text-(--gray-700) dark:text-(--gray-200)">
                    Search resident ID or name
                    <input name="search" value="{{ $term }}" maxlength="120" class="mt-1 block h-10 w-full rounded-lg border border-(--gray-300) bg-(--white) px-3 text-sm text-(--gray-900) focus:border-(--blue-600) focus:outline-none focus:ring-2 focus:ring-(--blue-600)/20 dark:border-(--gray-600) dark:bg-(--blue-900) dark:text-white" />
                </label>
                <x-form.button color="#1F3F7A" hoverColor="#173266" type="submit" loading-text="Searching...">Search</x-form.button>
                @if ($term !== '')<a href="{{ route('admin.permits.walk-in') }}" class="inline-flex h-10 items-center px-3 text-sm font-medium text-(--blue-700) underline dark:text-blue-300">Reset</a>@endif
                @if (auth()->user()->hasPermission('residents.add'))
                    <a href="{{ route('admin.residents.index', ['walk_in' => 1]) }}" class="inline-flex h-10 items-center rounded-lg bg-(--blue-600) px-4 text-sm font-semibold text-white hover:bg-(--blue-700)">Register Resident</a>
                @endif
            </form>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[680px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600 dark:bg-slate-900/40 dark:text-slate-300"><tr><th class="px-4 py-3">Resident</th><th class="px-4 py-3">Account</th><th class="px-4 py-3">Profile</th><th class="px-4 py-3 text-right">Action</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($residents as $resident)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3"><span class="block font-semibold text-slate-900 dark:text-white">{{ $resident->full_name ?: $resident->user?->name ?: 'Resident' }}</span><span class="text-xs text-slate-500">{{ $resident->resident_number }}</span></td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-300">{{ $resident->user ? 'Online account' : 'No online account' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-300">{{ $resident->hasCompleteDetails() && $resident->age() ? 'Ready' : 'Needs details' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right"><a class="font-semibold text-(--blue-700) underline dark:text-blue-300" href="{{ route('admin.permits.walk-in.services', $resident) }}">Select resident</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-10 text-center text-slate-500">{{ $term === '' ? 'Search by resident name or resident ID to continue.' : 'No matching residents found.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $residents->links() }}</div>
        </section>
    </div>
@endsection
