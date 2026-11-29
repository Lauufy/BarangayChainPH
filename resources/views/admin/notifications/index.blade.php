{{-- resources/views/admin/notifications/index.blade.php --}}
@extends('layouts.admin')

@section('title', 'Notifications')

@section('content')
    @php
        // Icon look per status (light + dark)
        $styles = [
            'verified' => [
                'color' => 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400',
                'icon' => 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
            ],
            'welcome' => [
                'color' => 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400',
                'icon' => 'M15.362 5.214A8.252 8.252 0 0 1 12 21 8.25 8.25 0 0 1 6.038 7.047 8.287 8.287 0 0 0 9 9.601a8.983 8.983 0 0 1 3.361-6.867 8.21 8.21 0 0 0 3 2.48Z',
            ],
            'rejected' => [
                'color' => 'bg-red-100 text-red-600 dark:bg-red-500/15 dark:text-red-400',
                'icon' => 'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z',
            ],
            'info' => [
                'color' => 'bg-blue-100 text-blue-600 dark:bg-blue-500/15 dark:text-blue-400',
                'icon' => 'M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0',
            ],
        ];

        $tab = 'rounded-lg px-4 py-1.5 text-sm font-semibold transition';
        $tabActive = 'bg-(--blue-50) text-(--blue-700) dark:bg-(--blue-700) dark:text-(--white)';
        $tabIdle = 'text-slate-700 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800';
        $pageBtn = 'rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium dark:border-slate-700';
        $pageLink = 'bg-white text-slate-700 transition hover:bg-slate-50 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800';
        $pageOff = 'text-slate-400 dark:text-slate-600';
    @endphp

    <div class="admin-module space-y-5">
        <x-admin.page-header title="Notifications"
            text="Reviews, approvals, credit warnings and announcements. Older than 12 months are removed automatically." />

        @if ($fullPage)
            @include('admin.notifications.partials.list', $listData)
        @else
            <x-lazy
                :url="route('admin.notifications.sections.list', request()->query())"
                :fallback-url="route('admin.notifications.index', array_merge(request()->query(), ['full' => 1]))"
                trigger="visible"
                skeleton="text"
                :rows="8"
                scope="notifications"
            />
        @endif
    </div>
@endsection