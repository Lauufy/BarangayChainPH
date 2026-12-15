@extends('layouts.admin')

@section('title', 'Find Citizen Account')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Find Existing Citizen Account"
            text="Confirm the applicant’s account before linking a walk-in application.">
            <a href="{{ route('admin.permits.index') }}#new-walk-in"
                class="inline-flex h-10 items-center rounded-lg border border-(--gray-300) px-4 text-sm font-semibold text-(--gray-700) hover:bg-(--gray-50) dark:border-white/15 dark:text-(--off-white) dark:hover:bg-white/5">
                Back
            </a>
        </x-admin.page-header>

        <section id="walk-in-directory" class="mx-auto max-w-3xl space-y-5 rounded-xl border border-(--blue-700)/15 bg-(--gray-50) p-5 sm:p-8 dark:border-white/10 dark:bg-white/5">
            <p role="status" class="my-3 text-center text-sm text-(--gray-700) empty:hidden dark:text-white"></p>
            <div data-results>
                @include('admin.permits.walk-in.directory')
            </div>
        </section>
    </div>
@endsection

@include('admin.permits.walk-in.live-search')
