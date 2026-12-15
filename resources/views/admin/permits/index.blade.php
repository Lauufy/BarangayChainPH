@extends('layouts.admin')

@section('title', 'Permit & Clearance Processing')

@section('content')
    <div class="admin-module space-y-5">
        {{-- Explain the permit queue and summarize request totals. --}}
        <x-admin.page-header title="Permit & Clearance Processing"
            text="Monitor applications and manage permit processing workflows.">
            @if (auth()->user()->hasPermission('permits.walk-in'))
                <a id="open-walk-in" aria-haspopup="dialog" href="{{ route('admin.permits.index') }}#new-walk-in"
                    class="inline-flex h-10 items-center whitespace-nowrap rounded-lg bg-(--blue-600) px-4 text-sm font-semibold text-white hover:bg-(--blue-700)">
                    New Walk-in Application
                </a>
            @endif
        </x-admin.page-header>

        @if (auth()->user()->hasPermission('permits.walk-in'))
            @include('admin.permits.walk-in.modal', ['canSearchAccounts' => auth()->user()->hasPermission('users.view')])
        @endif

        @if ($fullPage)
            @include('admin.permits.partials.stats', $statsData)
            @include('admin.permits.partials.table', $tableData)
        @else
            <x-lazy
                :url="route('admin.permits.sections.stats')"
                :fallback-url="route('admin.permits.index', array_merge(request()->query(), ['full' => 1]))"
                trigger="load"
                skeleton="stat"
                scope="permits"
            />
            <x-lazy
                :url="route('admin.permits.sections.table', request()->query())"
                :fallback-url="route('admin.permits.index', array_merge(request()->query(), ['full' => 1]))"
                trigger="visible"
                skeleton="table"
                :rows="10"
                :cols="5"
                scope="permits"
            />
        @endif
    </div>
@endsection
