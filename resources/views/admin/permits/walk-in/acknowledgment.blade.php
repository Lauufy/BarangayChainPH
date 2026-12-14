@extends('layouts.admin')

@section('title', 'Walk-in Application Acknowledgment')

@section('content')
    <div class="admin-module mx-auto max-w-3xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
            @if (auth()->user()->hasPermission('payments.view'))
                <a class="font-semibold underline" href="{{ route('admin.payments.counter', ['reference' => $serviceRequest->reference_number]) }}">Payment counter</a>
            @endif
            <a href="{{ route('admin.permits.show', $serviceRequest) }}" class="font-semibold text-(--blue-700) underline dark:text-blue-300">Open application</a>
            <button type="button" onclick="window.print()" class="inline-flex h-10 items-center rounded-lg bg-(--blue-600) px-4 text-sm font-semibold text-white hover:bg-(--blue-700)">Print acknowledgment</button>
        </div>
        <article class="rounded-xl border border-slate-300 bg-white p-8 text-slate-900 shadow-sm print:rounded-none print:border-0 print:shadow-none">
            <header class="border-b border-slate-300 pb-5 text-center">
                <p class="text-xs font-semibold uppercase tracking-widest text-slate-500">Barangay San Luis · Antipolo City</p>
                <h1 class="mt-2 text-2xl font-bold">Application Acknowledgment</h1>
                <p class="mt-1 text-sm text-slate-600">This confirms receipt of a walk-in application. It is not proof of approval or permit release.</p>
            </header>
            <dl class="mt-6 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                <div><dt class="text-xs font-semibold uppercase text-slate-500">Application ID</dt><dd class="mt-1 font-semibold">{{ $serviceRequest->id }}</dd></div>
                <div><dt class="text-xs font-semibold uppercase text-slate-500">Application reference</dt><dd class="mt-1 font-semibold">{{ $serviceRequest->reference_number }}</dd></div>
                <div><dt class="text-xs font-semibold uppercase text-slate-500">Resident ID</dt><dd class="mt-1 font-semibold">{{ $serviceRequest->citizenProfile?->resident_number ?? 'Unavailable' }}</dd></div>
                <div><dt class="text-xs font-semibold uppercase text-slate-500">Service</dt><dd class="mt-1">{{ $serviceRequest->serviceTitle() }}</dd></div>
                <div><dt class="text-xs font-semibold uppercase text-slate-500">Status</dt><dd class="mt-1 capitalize">{{ str_replace('_', ' ', $serviceRequest->status) }}</dd></div>
                <div><dt class="text-xs font-semibold uppercase text-slate-500">Submitted</dt><dd class="mt-1">{{ $serviceRequest->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? '—' }} PHT</dd></div>
                <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase text-slate-500">Assisted by</dt><dd class="mt-1">{{ $serviceRequest->submitter?->name ?? 'Staff record unavailable' }}</dd></div>
            </dl>
            <footer class="mt-10 border-t border-slate-300 pt-4 text-xs text-slate-500">Please keep this slip and present it when asking about the application.</footer>
        </article>
    </div>
@endsection
