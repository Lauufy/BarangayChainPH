@extends('layouts.admin')

@section('title', 'User & Role Management')

@section('content')
    @php
        $statCards = [
            [
                'key' => 'total',
                'label' => 'Total Accounts',
                'subtitle' => 'All registered system accounts',
                'empty' => 'No accounts yet',
                'icon' =>
                    '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8" />',
            ],
            [
                'key' => 'staff',
                'label' => 'Employee Accounts',
                'subtitle' => 'Barangay personnel and staff',
                'empty' => 'No employee accounts yet',
                'icon' =>
                    '<rect x="3" y="7" width="18" height="13" rx="2" /><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18" />',
            ],
        ];

        $tableHeads = [
            'Account',
            'Role / Type',
            'Contact & Location',
            'Status',
            'Date Created',
            ['label' => 'Actions', 'align' => 'center'],
        ];

        $directoryFilters = [
            [
                'name' => 'status',
                'title' => 'Account status',
                'allLabel' => 'All statuses',
                'options' => $statuses,
                'selected' => $status,
            ],
        ];
    @endphp

    <div class="admin-module space-y-5">
        <x-admin.page-header title="User & Role Management" text="Manage employee and citizen accounts." :export-url="route('admin.exports.show', [
            'module' => 'users',
            'format' => 'csv',
            'users_tab' => $view,
            'users_status' => $status,
        ])">
            @if (auth()->user()->hasPermission('users.add'))
                <button type="button" aria-haspopup="dialog" aria-controls="createUserModal" data-open-create-user
                    class="bg-(--blue-600) text-(--white) hover:bg-(--blue-700) focus-visible:outline-(--blue-500) inline-flex h-10 items-center gap-2 rounded-lg px-4 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        aria-hidden="true">
                        <path d="M12 5v14M5 12h14" />
                    </svg>
                    New User
                </button>
            @endif
        </x-admin.page-header>

        @if ($fullPage)
            @include('admin.users.partials.stats', $statsData)
            @include('admin.users.partials.table', $tableData)
        @else
            <x-lazy :url="route('admin.users.sections.stats')" :fallback-url="route('admin.users.index', array_merge(request()->query(), ['full' => 1]))" trigger="load" skeleton="stat" scope="users" />
            <x-lazy :url="route('admin.users.sections.table', request()->query())" :fallback-url="route('admin.users.index', array_merge(request()->query(), ['full' => 1]))" trigger="visible" skeleton="table" :rows="10"
                :cols="6" scope="users" />
        @endif

        @include('admin.users.view-user')
        @if (auth()->user()->hasPermission('users.update'))
            @include('admin.users.edit-user')
        @endif
        @if (auth()->user()->hasPermission('users.change-status'))
            @include('admin.users.status-user')
        @endif
        @if (auth()->user()->hasPermission('users.manage-permissions'))
            @include('admin.users.permissions-user')
        @endif
        @if (auth()->user()->hasPermission('users.add'))
            @include('admin.users.create-user')
        @endif
    </div>
@endsection
