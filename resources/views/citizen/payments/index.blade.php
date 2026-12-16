@extends('layouts.citizen')

@section('title', 'Transaction History')

@section('content')
    @include('components.admin.modal-script')
    <div class="space-y-6">
        <header class="space-y-1 border-b border-(--gray-200) pb-2 dark:border-(--gray-700)">
            <h1 class="text-2xl font-bold tracking-tight text-(--blue-900) sm:text-3xl dark:text-(--celadon-500)">
                Transaction History
            </h1>
            <p class="text-xs text-(--gray-600) sm:text-sm dark:text-(--gray-300)">
                Review your payments and download receipts for confirmed transactions. Dates are shown in Manila time.
            </p>
        </header>
        @if ($payments)
            @include('citizen.payments.partials.table')
        @else
            <x-lazy :url="route('citizen.payments.sections.table', request()->only('page'))"
                :fallback-url="route('citizen.payments.index', [...request()->only('page'), 'full' => 1])"
                trigger="visible" skeleton="table" :rows="10" :cols="7" scope="citizen-payments" />
        @endif
    </div>
@endsection
