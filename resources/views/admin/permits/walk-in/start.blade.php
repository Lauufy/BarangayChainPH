@extends('layouts.admin')

@section('title', 'New Walk-in Application')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="New Walk-in Application"
            text="Choose the right intake path before selecting a barangay service.">
            <a href="{{ route('admin.permits.index') }}"
                class="inline-flex h-10 items-center rounded-lg border border-(--gray-300) px-4 text-sm font-semibold text-(--gray-700) hover:bg-(--gray-50) dark:border-white/15 dark:text-(--off-white) dark:hover:bg-white/5">
                Back to Permit Management
            </a>
        </x-admin.page-header>

        <section class="mx-auto max-w-3xl rounded-xl border border-(--blue-700)/15 bg-(--gray-50) p-5 sm:p-8 dark:border-white/10 dark:bg-white/5">
            <h2 class="text-xl font-semibold text-(--blue-900) dark:text-(--off-white)">Does the applicant have an existing account?</h2>
            <p class="mt-2 text-sm leading-6 text-(--gray-600) dark:text-(--off-white)/75">
                Use the verified account search to link the application, or continue without an account. The no-account path does not create a resident profile.
            </p>

            <div class="mt-6 grid gap-4 sm:grid-cols-2">
                @if ($canSearchAccounts)
                    <a href="{{ route('admin.permits.walk-in.registered') }}"
                        class="flex min-h-40 flex-col rounded-lg border border-(--blue-700)/20 bg-white p-5 transition hover:border-(--blue-700)/60 hover:shadow-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--blue-700) dark:border-white/15 dark:bg-white/5 dark:hover:border-(--celadon-500)/60">
                        <span class="text-lg font-semibold text-(--blue-900) dark:text-(--off-white)">Yes, find the account</span>
                        <span class="mt-2 flex-1 text-sm leading-6 text-(--gray-600) dark:text-(--off-white)/70">Search with the applicant’s name, date of birth, and verified account contact.</span>
                        <span class="mt-4 text-sm font-semibold text-(--blue-700) dark:text-(--celadon-500)">Search account →</span>
                    </a>
                @else
                    <div class="flex min-h-40 flex-col rounded-lg border border-(--gray-300) bg-white p-5 dark:border-white/10 dark:bg-white/5">
                        <span class="text-lg font-semibold text-(--blue-900) dark:text-(--off-white)">Yes, find the account</span>
                        <span class="mt-2 flex-1 text-sm leading-6 text-(--gray-600) dark:text-(--off-white)/70">You need the user-directory permission to search citizen accounts. Ask a supervisor for access.</span>
                    </div>
                @endif

                <a href="{{ route('admin.permits.walk-in.manual') }}"
                    class="flex min-h-40 flex-col rounded-lg border border-(--blue-700)/20 bg-white p-5 transition hover:border-(--blue-700)/60 hover:shadow-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--blue-700) dark:border-white/15 dark:bg-white/5 dark:hover:border-(--celadon-500)/60">
                    <span class="text-lg font-semibold text-(--blue-900) dark:text-(--off-white)">No, continue without an account</span>
                    <span class="mt-2 flex-1 text-sm leading-6 text-(--gray-600) dark:text-(--off-white)/70">Choose a service and enter the applicant’s details. No account or resident profile will be created.</span>
                    <span class="mt-4 text-sm font-semibold text-(--blue-700) dark:text-(--celadon-500)">Choose a service →</span>
                </a>
            </div>
        </section>
    </div>
@endsection
