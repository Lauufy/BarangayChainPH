@extends('layouts.admin')

@section('title', 'Resident Registry')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Resident Registry" text="Register and find residents, including people without online accounts." />

        @if (auth()->user()->hasPermission('residents.add'))
            <section class="rounded-xl border border-(--gray-200) bg-(--white) p-5 shadow-sm dark:border-white/10 dark:bg-(--blue-850)">
                <h2 class="mb-4 text-lg font-semibold text-(--gray-900) dark:text-white">Register Resident</h2>
                <form method="POST" action="{{ route('admin.residents.store') }}" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @csrf
                    <x-form.input light name="full_name" label="Full name" required autocomplete="name" />
                    <x-form.input light name="date_of_birth" label="Date of birth" type="date" required />
                    <x-form.input light name="barangay" label="Barangay" required value="San Luis" />
                    <x-form.input light name="contact_phone" label="Phone (optional)" type="tel" autocomplete="tel" />
                    <x-form.input light name="contact_email" label="Email (optional)" type="email" autocomplete="email" />
                    <div class="flex items-end">
                        <x-form.button color="#1F3F7A" hoverColor="#173266" type="submit" loading-text="Registering...">Register Resident</x-form.button>
                    </div>
                </form>
            </section>
        @endif

        <section class="overflow-hidden rounded-xl border border-(--gray-200) bg-(--white) shadow-sm dark:border-white/10 dark:bg-(--blue-850)">
            <form method="GET" action="{{ route('admin.residents.index') }}" class="flex flex-wrap items-end gap-3 border-b border-(--gray-200) p-4 dark:border-white/10">
                <label class="min-w-64 flex-1 text-sm font-medium text-(--gray-700) dark:text-(--gray-200)">
                    Search by resident ID or name
                    <input name="search" value="{{ $term }}" maxlength="120" class="mt-1 block h-10 w-full rounded-lg border border-(--gray-300) bg-(--white) px-3 text-sm text-(--gray-900) focus:border-(--blue-600) focus:outline-none focus:ring-2 focus:ring-(--blue-600)/20 dark:border-(--gray-600) dark:bg-(--blue-900) dark:text-white" />
                </label>
                <x-form.button color="#1F3F7A" hoverColor="#173266" type="submit" loading-text="Searching...">Search</x-form.button>
                @if ($term !== '')
                    <a href="{{ route('admin.residents.index') }}" class="inline-flex h-10 items-center rounded-lg px-3 text-sm font-medium text-(--blue-700) underline dark:text-blue-300">Reset</a>
                @endif
            </form>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600 dark:bg-slate-900/40 dark:text-slate-300">
                        <tr><th class="px-4 py-3">Resident</th><th class="px-4 py-3">Account</th><th class="px-4 py-3">Identity status</th><th class="px-4 py-3">Registered</th><th class="px-4 py-3 text-right">Action</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($residents as $resident)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3"><span class="block font-semibold text-slate-900 dark:text-white">{{ $resident->full_name ?: $resident->user?->name ?: 'Resident' }}</span><span class="text-xs text-slate-500">{{ $resident->resident_number }}</span></td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-300">{{ $resident->user ? 'Linked' : 'No online account' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 capitalize text-slate-600 dark:text-slate-300">{{ str_replace('_', ' ', $resident->identityStatus()) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-300">{{ $resident->created_at?->timezone('Asia/Manila')->format('M j, Y') ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right"><a class="font-semibold text-(--blue-700) underline dark:text-blue-300" href="{{ route('admin.residents.show', $resident) }}">View profile</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">No residents found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $residents->links() }}</div>
        </section>
    </div>
@endsection
