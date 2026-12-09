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
                    <a class="mt-3 inline-flex font-semibold underline" href="{{ $resident->directoryUrl(auth()->user(), ['edit_resident' => $resident->id, 'return_to_walk_in' => 1]) }}">Complete resident profile</a>
                @endif
            </section>
        @else
            <div class="@container">
                <div class="grid gap-6 @xl:grid-cols-2 @4xl:grid-cols-3">
                    @foreach ($services as $slug => $service)
                        <a href="{{ route('admin.permits.walk-in.create', [$resident, $slug]) }}"
                            aria-labelledby="walk-in-action-{{ $slug }} walk-in-service-{{ $slug }}"
                            class="group flex min-h-56 flex-col rounded-sm border border-(--blue-700)/15 bg-(--gray-50) p-5 transition-colors hover:border-(--blue-700)/50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--blue-700) sm:p-7 dark:border-white/15 dark:bg-white/7 dark:hover:border-(--celadon-500)/60 dark:focus-visible:outline-(--celadon-500)">
                            <div class="flex items-center justify-between gap-2 text-xs font-bold text-(--blue-700) dark:text-(--celadon-500)">
                                <span aria-hidden="true" class="tracking-wider tabular-nums">{{ sprintf('%02d', $loop->iteration) }}</span>
                                <span class="rounded-full bg-(--blue-100) px-2.5 py-0.5 text-center font-semibold dark:bg-white/10">
                                    {{ $slug === 'certificate-of-indigency' ? 'Free of charge' : 'QR-verifiable' }}
                                </span>
                            </div>

                            <h2 id="walk-in-service-{{ $slug }}" class="mt-4 text-2xl leading-tight font-semibold text-(--blue-900) dark:text-(--off-white)">
                                {{ $service['title'] }}
                            </h2>
                            <p class="mt-3 flex-1 text-sm leading-6 text-(--gray-600) dark:text-(--off-white)/75">{{ $service['description'] }}</p>

                            <div class="mt-6 border-t border-(--blue-700)/10 pt-4 dark:border-white/10">
                                <span id="walk-in-action-{{ $slug }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-(--blue-700) underline-offset-4 group-hover:underline group-focus-visible:underline dark:text-(--celadon-500)">
                                    Start application
                                    <svg aria-hidden="true" class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M5 12h14m-6-6 6 6-6 6" />
                                    </svg>
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endsection
