@extends('layouts.citizen')

@section('title', 'My Documents')

@section('content')

    <div class="space-y-6">

        {{-- Header --}}
        <header class="border-(--gray-200) dark:border-(--gray-700) space-y-1 border-b pb-2">
            <h1 class="text-(--blue-900) dark:text-(--celadon-500) text-2xl font-bold tracking-tight sm:text-3xl">My
                documents</h1>
            <p class="text-(--gray-600) dark:text-(--gray-300) text-xs sm:text-sm">View barangay documents issued to you and
                their verification details.</p>
        </header>

        @if ($fullPage)
            @include('citizen.documents.partials.table')
        @else
            <x-lazy :url="route('citizen.documents.sections.table', request()->query())" :fallback-url="route('citizen.documents', array_merge(request()->query(), ['full' => 1]))" trigger="visible" skeleton="table" :rows="10" :cols="4"
                scope="citizen-documents" />
        @endif
    </div>

    <x-partials.citizen-notice type="blue" title="No requests yet?" button-text="Request a Document" :url="route('citizen.services')">
        You have not requested any documents. Request a barangay document and the Barangay San Luis Office
        will process it. You can track its status and download it from this page once it's ready.
    </x-partials.citizen-notice>

@endsection
