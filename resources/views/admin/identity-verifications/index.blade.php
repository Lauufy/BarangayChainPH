@extends('layouts.admin')

@section('title', 'Digital Identity Verification')

@section('content')
    <div class="admin-module space-y-5">
        {{-- Explain the review queue and summarize current identity-verification activity. --}}
        <x-admin.page-header title="Digital Identity Verification"
            text="Review citizen identity information and verification submissions." />

        @if ($fullPage)
            @include('admin.identity-verifications.partials.stats', $statsData)
            @include('admin.identity-verifications.partials.table', $tableData)
        @else
            <x-lazy
                :url="route('admin.identity-verification.sections.stats')"
                :fallback-url="route('admin.identity-verification.index', array_merge(request()->query(), ['full' => 1]))"
                trigger="load"
                skeleton="stat"
                scope="identity-verifications"
            />
            <x-lazy
                :url="route('admin.identity-verification.sections.table', request()->query())"
                :fallback-url="route('admin.identity-verification.index', array_merge(request()->query(), ['full' => 1]))"
                trigger="visible"
                skeleton="table"
                :rows="10"
                :cols="4"
                scope="identity-verifications"
            />
        @endif
    </div>
@endsection