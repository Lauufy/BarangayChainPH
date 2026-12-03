@extends('layouts.admin')

@section('title', 'Choose Barangay Service')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Choose Barangay Service" text="{{ $resident->full_name ?: $resident->user?->name }} · {{ $resident->resident_number }}" />
        @if (!$profileComplete)
            <section role="status" class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100">
                <p class="font-semibold">Complete the resident profile before starting an application.</p>
                <p class="mt-1">The existing application rules require date of birth, gender, civil status, nationality, birthplace, and address details.</p>
                @if (auth()->user()->hasPermission('residents.update'))
                    <a class="mt-3 inline-flex font-semibold underline" href="{{ route('admin.residents.show', $resident) }}">Complete resident profile</a>
                @endif
            </section>
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($services as $slug => $service)
                    <article class="rounded-xl border border-(--gray-200) bg-(--white) p-5 shadow-sm dark:border-white/10 dark:bg-(--blue-850)">
                        <h2 class="text-lg font-semibold text-(--gray-900) dark:text-white">{{ $service['title'] }}</h2>
                        <p class="mt-2 min-h-12 text-sm text-(--gray-600) dark:text-(--gray-300)">{{ $service['description'] }}</p>
                        <a href="{{ route('admin.permits.walk-in.create', [$resident, $slug]) }}" class="mt-4 inline-flex h-10 items-center rounded-lg bg-(--blue-600) px-4 text-sm font-semibold text-white hover:bg-(--blue-700)">Start application</a>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
@endsection
