@extends('layouts.admin')

@section('title', 'Dashboard')

@push('page-scripts')
    @vite('resources/js/reports.js')
@endpush

@section('content')
    <div class="admin-module space-y-5" data-reports-page>
        <x-admin.page-header :title="$greeting . ', ' . $firstName . '.'" text="Monitor citizen services and barangay transactions." />

        <x-lazy
            :url="route('admin.dashboard.sections.stats')"
            trigger="load"
            skeleton="stat"
            scope="dashboard"
        />

        <x-lazy
            :url="route('admin.dashboard.sections.workload')"
            trigger="visible"
            skeleton="text"
            :rows="4"
            scope="dashboard"
        />

        <x-lazy
            :url="route('admin.dashboard.sections.charts')"
            trigger="visible"
            skeleton="chart"
            height="h-72"
            scope="dashboard"
        />

        <div class="grid grid-cols-1 gap-4 sm:gap-6 xl:grid-cols-3">
            <section class="{{ $panel }} self-start">
                <div class="{{ $panelHead }}">
                    <h2 class="{{ $panelTitle }}">Shortcuts</h2>
                    <p class="{{ $muted }} mt-0.5 text-xs">Jump to a module</p>
                </div>

                <div class="space-y-2 p-5">
                    @forelse ($shortcuts as [$routeName, $label])
                        <a href="{{ route($routeName) }}"
                            class="border-(--gray-200) text-(--gray-700) hover:border-(--green-300) hover:bg-(--green-50) dark:text-(--gray-200) dark:hover:border-(--green-500) dark:hover:bg-(--green-500)/10 group flex items-center justify-between rounded-xl border border-dashed px-3 py-3 text-sm font-medium transition-all duration-200 hover:-translate-y-0.5 hover:shadow-sm dark:border-white/10">
                            <span>{{ $label }}</span>
                            <span class="text-(--blue-700) group-hover:text-(--green-700) dark:text-(--blue-300) dark:group-hover:text-(--green-400) transition-transform duration-200 group-hover:translate-x-1">&rarr;</span>
                        </a>
                    @empty
                        <p class="{{ $muted }} py-4 text-center text-sm">No shortcuts available.</p>
                    @endforelse
                </div>
            </section>

            <div class="min-w-0 xl:col-span-2">
                <x-lazy
                    :url="route('admin.dashboard.sections.recent')"
                    trigger="visible"
                    skeleton="table"
                    :rows="5"
                    :cols="5"
                    scope="dashboard"
                />
            </div>
        </div>
    </div>
@endsection
