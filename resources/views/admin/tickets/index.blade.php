@extends('layouts.admin')

@section('title', 'Communications Management')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Communications Management"
            text="Manage citizen ticket messages and public website inquiries." />

        @if ($fullTable ?? false)
            @include('admin.tickets.partials.table')
        @else
            <x-lazy
                :url="route('admin.contact-messages.sections.table', request()->query())"
                :fallback-url="route('admin.contact-messages.sections.table', array_merge(request()->query(), ['full' => 1]))"
                trigger="visible"
                skeleton="table"
                :rows="15"
                :cols="6"
                scope="communications"
            />
        @endif
    </div>
@endsection
