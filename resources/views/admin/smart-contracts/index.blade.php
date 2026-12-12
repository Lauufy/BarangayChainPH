@extends('layouts.admin')

@section('title', 'Smart Contract Management')

@section('content')
    <div class="admin-module space-y-4">
        <x-admin.page-header title="Smart Contract Management" text="Manage permit recording and inspect deployment history.">
            <form method="GET" action="{{ route('admin.smart-contracts.index') }}" data-busy="Refreshing…">
                <input type="hidden" name="refresh" value="1">
                <x-tables.query-fields :params="request()->only(['from', 'to', 'sort', 'full', 'deployments'])" />
                <button class="inline-flex h-9 items-center justify-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--blue-500) disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">
                    <svg class="mr-2 size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8" />
                        <path d="M21 3v5h-5" />
                        <path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16" />
                        <path d="M8 16H3v5" />
                    </svg>
                    Refresh status
                </button>
            </form>
        </x-admin.page-header>

        @if (session('registry_notice'))
            <p role="status"
                class="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-100">
                {{ session('registry_notice') }}
            </p>
        @endif

        @if ($fullPage)
            @include('admin.smart-contracts.partials.content')
        @else
            <x-lazy
                :url="route('admin.smart-contracts.sections.content', request()->query())"
                :fallback-url="route('admin.smart-contracts.index', ['full' => 1] + request()->query())"
                trigger="load"
                skeleton="block"
                height="min-h-[1700px] lg:min-h-[1200px]"
                scope="smart-contracts"
            />
        @endif
    </div>

    <script>
        document.addEventListener('submit', (event) => {
            const form = event.target.closest('form[data-confirm-text], form[data-busy]');
            if (!form) return;

            const button = form.querySelector('button');
            const busy = () => {
                button.disabled = true;
                const spinner = button.querySelector('[data-action-spinner]');
                const label = button.querySelector('[data-action-label]') || button;
                if (spinner) spinner.hidden = false;
                label.textContent = form.dataset.busy || 'Processing…';
            };

            if (!form.dataset.confirmText) return busy();

            event.preventDefault();
            if (button.disabled) return;
            tConfirmation({
                title: form.dataset.confirmTitle,
                text: form.dataset.confirmText,
                confirmLabel: 'Confirm',
            }).then((ok) => {
                if (!ok || button.disabled) return;
                busy();
                form.submit();
            });
        });
    </script>
@endsection
