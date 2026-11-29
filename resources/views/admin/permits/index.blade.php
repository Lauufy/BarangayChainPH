@extends('layouts.admin')

@section('title', 'Permit & Clearance Processing')

@section('content')
    <div class="admin-module space-y-5">
        {{-- Explain the permit queue and summarize request totals. --}}
        <x-admin.page-header title="Permit & Clearance Processing"
            text="Monitor applications and manage permit processing workflows." />

        <x-lazy :url="route('admin.permits.sections.stats')" trigger="load" skeleton="stat" scope="permits" />

        <x-lazy :url="route('admin.permits.sections.table', request()->query())" trigger="visible" skeleton="table" :rows="10" :cols="5" scope="permits" />
    </div>
@endsection
