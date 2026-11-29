@extends('layouts.admin')

@section('title', 'Digital Identity Verification')

@section('content')
    <div class="admin-module space-y-5">
        {{-- Explain the review queue and summarize current identity-verification activity. --}}
        <x-admin.page-header title="Digital Identity Verification"
            text="Review citizen identity information and verification submissions." />

        <x-lazy :url="route('admin.identity-verification.sections.stats')" trigger="load" skeleton="stat" scope="identity-verifications" />
        <x-lazy :url="route('admin.identity-verification.sections.table', request()->query())" trigger="visible" skeleton="table" :rows="10" :cols="4" scope="identity-verifications" />
    </div>
@endsection