@extends('layouts.admin')

@section('title', 'Dashboard')

@push('page-scripts')
    @vite('resources/js/reports.js')
@endpush

@section('content')
    <div class="admin-module @container space-y-4" data-admin-dashboard data-reports-page>
        <x-admin.page-header :title="$greeting . ', ' . $firstName . '.'" text="Monitor citizen services and barangay transactions." />

        @if ($fullPage)
            @include('admin.dashboard.partials.stats')
            @include('admin.dashboard.partials.workload')
            @include('admin.dashboard.partials.charts')
        @else
            <x-lazy
                :url="route('admin.dashboard.sections.stats')"
                :fallback-url="route('admin.dashboard', array_merge(request()->query(), ['full' => 1]))"
                trigger="load"
                skeleton="stat"
                scope="dashboard"
            />

            <x-lazy
                :url="route('admin.dashboard.sections.workload')"
                :fallback-url="route('admin.dashboard', array_merge(request()->query(), ['full' => 1]))"
                trigger="visible"
                skeleton="text"
                :rows="4"
                scope="dashboard"
            />

            <x-lazy
                :url="route('admin.dashboard.sections.charts')"
                :fallback-url="route('admin.dashboard', array_merge(request()->query(), ['full' => 1]))"
                trigger="visible"
                skeleton="chart"
                height="h-72"
                scope="dashboard"
            />
        @endif

        @if ($fullPage)
            @include('admin.dashboard.partials.permit-overview')
        @elseif ($can('permits.review'))
            <x-lazy
                :url="route('admin.dashboard.sections.recent', request()->only(['from', 'to', 'sort']))"
                :fallback-url="route('admin.dashboard', array_merge(request()->query(), ['full' => 1]))"
                trigger="visible"
                skeleton="table"
                :rows="5"
                :cols="5"
                scope="dashboard"
            />
        @endif
    </div>
@endsection
