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

        <section id="resident-registry-results" data-live-query aria-busy="false"
            class="group/query rounded-xl border border-(--gray-200) bg-(--white) shadow-sm dark:border-white/10 dark:bg-(--blue-850)">
            @php
                $residentParams = ['registry' => 1] + request()->only(['search', 'walk_in', 'from', 'to', 'sort']);
            @endphp
            <div class="flex flex-wrap items-end gap-3 border-b border-(--gray-200) p-4 dark:border-white/10">
                <x-tables.live-search :action="route('admin.residents.index')" :params="$residentParams" :value="$term"
                    placeholder="Search by resident ID or name" />
                <x-tables.date-filter :action="route('admin.residents.index')" :params="$residentParams" />
                <x-tables.sort :action="route('admin.residents.index')" :params="$residentParams" />
            </div>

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
