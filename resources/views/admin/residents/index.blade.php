@extends('layouts.admin')

@section('title', 'Citizen & Roles')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Citizen & Roles" text="Register and find residents, including people without online accounts." />

        @if (auth()->user()->hasPermission('residents.add') && ($walkIn || !auth()->user()->hasPermission('users.view')))
            <section class="rounded-xl border border-(--gray-200) bg-(--white) p-5 shadow-sm dark:border-white/10 dark:bg-(--blue-850)">
                <h2 class="mb-4 text-lg font-semibold text-(--gray-900) dark:text-white">Register Resident</h2>
                <form method="POST" action="{{ route('admin.residents.store') }}" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-address-group>
                    @csrf
                    @if ($walkIn)
                        <input type="hidden" name="walk_in_return" value="1">
                    @endif
                    <x-form.input light name="full_name" label="Full name" required autocomplete="name" />
                    <x-form.input light name="date_of_birth" label="Date of birth" type="date" required max="2010-12-31" />
                    <x-form.input light name="province" label="Province" required type="select" data-address="province"
                        :value="config('app.resident_address_defaults.province')" />
                    <x-form.input light name="city_municipality" label="City / Municipality" required type="select" data-address="city"
                        :value="config('app.resident_address_defaults.city_municipality')" />
                    <x-form.input light name="barangay" label="Barangay" required type="select" data-address="barangay"
                        :value="config('app.resident_address_defaults.barangay')" />
                    <x-form.input light name="contact_phone" label="Mobile number (optional)" type="tel" prefix="+63" />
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

            @include('admin.users.partials.directory-table', ['residentOnly' => true])
            <div class="p-4">{{ $residents->links() }}</div>
        </section>
        @if (isset($temporaryPassword))
            @include('admin.users.partials.sign-in-receipt')
        @elseif (!$editResident && $photoResident?->canVerifyInPerson())
            @include('admin.residents.partials.take-photo', ['resident' => $photoResident, 'open' => true, 'returnPage' => 'registry', 'photoTitle' => $photoResident->identityStatus() === 'verified' ? 'Retake Resident Photo' : 'Take Resident Photo'])
        @elseif (!$editResident && $viewResident)
            @include('admin.residents.partials.directory-details', ['resident' => $viewResident])
        @endif
        @if (auth()->user()->hasPermission('residents.update'))
            @include('admin.residents.partials.edit-details', ['resident' => $editResident])
        @endif
    </div>
@endsection
