@extends('layouts.admin')

@section('title', 'Find Citizen Account')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Find Existing Citizen Account"
            text="Confirm the applicant’s account before linking a walk-in application.">
            <a href="{{ route('admin.permits.walk-in') }}"
                class="inline-flex h-10 items-center rounded-lg border border-(--gray-300) px-4 text-sm font-semibold text-(--gray-700) hover:bg-(--gray-50) dark:border-white/15 dark:text-(--off-white) dark:hover:bg-white/5">
                Back
            </a>
        </x-admin.page-header>

        <section class="mx-auto max-w-3xl space-y-5 rounded-xl border border-(--blue-700)/15 bg-(--gray-50) p-5 sm:p-8 dark:border-white/10 dark:bg-white/5">
            <p class="text-sm leading-6 text-(--gray-600) dark:text-(--off-white)/75">
                Search by name to find the applicant’s account.
            </p>

            <form method="POST" action="{{ route('admin.permits.walk-in.registered.search') }}" class="space-y-5">
                @csrf
                <div class="flex flex-wrap items-end gap-3">
                    <div class="min-w-60 flex-1">
                        <x-form.input name="full_name" label="Applicant name" :value="old('full_name', $searchData['full_name'] ?? null)" required light autocomplete="off" />
                    </div>
                    <x-form.button type="submit">Search by name</x-form.button>
                    @if ($searched)
                        <a href="{{ route('admin.permits.walk-in.registered') }}"
                            class="inline-flex h-11 items-center rounded-lg border border-(--gray-300) px-4 text-sm font-semibold text-(--gray-700) hover:bg-(--gray-100) dark:border-white/15 dark:text-(--off-white) dark:hover:bg-white/10">
                            Show all
                        </a>
                    @endif
                    <a href="{{ route('admin.permits.walk-in.manual') }}"
                        class="inline-flex h-11 items-center rounded-lg border border-(--gray-300) px-4 text-sm font-semibold text-(--gray-700) hover:bg-(--gray-100) dark:border-white/15 dark:text-(--off-white) dark:hover:bg-white/10">
                        Applicant has no account
                    </a>
                </div>
            </form>

            <div class="border-t border-(--blue-700)/10 pt-5 dark:border-white/10">
                <h2 class="text-lg font-semibold text-(--blue-900) dark:text-(--off-white)">
                    {{ $searched ? 'Matching citizen accounts' : 'Current citizen accounts' }}
                </h2>
                @if ($matches->isNotEmpty())
                    <ul class="mt-3 space-y-2">
                        @foreach ($matches as $resident)
                            <li>
                                <a href="{{ route('admin.permits.walk-in.registered.services', $resident) }}"
                                    class="flex items-center justify-between gap-3 rounded-lg border border-(--gray-200) bg-white px-4 py-3 transition hover:border-(--blue-600) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--blue-600) dark:border-white/10 dark:bg-white/5">
                                    <span class="font-semibold text-(--blue-900) dark:text-(--off-white)">{{ $resident->full_name ?: $resident->user->name }}</span>
                                    <span class="shrink-0 text-sm font-semibold text-(--blue-700) dark:text-(--celadon-500)">Select account →</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($searched && $hasMoreMatches)
                        <p class="mt-3 text-xs text-(--gray-500) dark:text-(--gray-400)">Showing the first 50 matches. Enter more of the name to narrow the list.</p>
                    @elseif (! $searched)
                        <div class="mt-4">{{ $matches->links() }}</div>
                    @endif
                @elseif ($searched)
                    <p class="mt-3 text-sm text-(--gray-600) dark:text-(--off-white)/70">No active citizen account matched that name. You can continue without an account; no profile will be created.</p>
                @else
                    <p class="mt-3 text-sm text-(--gray-600) dark:text-(--off-white)/70">No active citizen accounts are currently available.</p>
                @endif
            </div>
        </section>
    </div>
@endsection
