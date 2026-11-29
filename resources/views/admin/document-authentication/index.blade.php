@extends('layouts.admin')

@section('title', 'Document Records')

@section('content')
    <div class="admin-module space-y-5">
        {{-- Explain the review queue and summarize the number of authentication records. --}}
        <x-admin.page-header title="Document Records"
            text="Review document verification records and authentication results." />

        @if ($fullPage)
            @include('admin.document-authentication.partials.stats', $statsData)
            @include('admin.document-authentication.partials.table', $tableData)
        @else
            <x-lazy
                :url="route('admin.document-authentication.sections.stats')"
                :fallback-url="route('admin.document-authentication.index', array_merge(request()->query(), ['full' => 1]))"
                trigger="load"
                skeleton="stat"
                scope="document-authentication"
            />
            <x-lazy
                :url="route('admin.document-authentication.sections.table', request()->query())"
                :fallback-url="route('admin.document-authentication.index', array_merge(request()->query(), ['full' => 1]))"
                trigger="visible"
                skeleton="table"
                :rows="10"
                :cols="5"
                scope="document-authentication"
            />
        @endif

        <dialog id="document-preview" aria-labelledby="preview-title"
            class="m-auto w-[95vw] max-w-5xl overflow-hidden rounded-xl bg-white text-slate-900 shadow-xl backdrop:bg-slate-950/60 dark:bg-slate-900 dark:text-white">
            <header class="flex items-center justify-between gap-4 border-b border-slate-200 px-5 py-3 dark:border-slate-700">
                <h2 id="preview-title" class="font-semibold"></h2>
                <form method="dialog"><button autofocus class="rounded-md px-3 py-2 hover:bg-slate-100 dark:hover:bg-slate-800">Close</button></form>
            </header>
            <p id="preview-status" role="status" class="p-5"></p>
            <iframe hidden title="Issued document PDF" class="h-[72dvh] w-full border-0"></iframe>
        </dialog>
    </div>

    <script nonce="{{ app('csp-nonce') }}">
        (() => {
            const dialog = document.getElementById('document-preview');
            const frame = dialog.querySelector('iframe');
            const status = document.getElementById('preview-status');
            let request;
            let previewUrl;

            document.addEventListener('click', async event => {
                const button = event.target.closest('[data-preview-url]');
                if (!button) return;

                const controller = new AbortController();
                request = controller;
                document.getElementById('preview-title').textContent = button.dataset.documentTitle;
                status.textContent = 'Loading document…';
                status.hidden = false;
                dialog.showModal();

                try {
                    const response = await fetch(button.dataset.previewUrl, { signal: controller.signal });
                    if (!response.ok || response.headers.get('Content-Type') !== 'application/pdf') {
                        throw new Error('Preview unavailable');
                    }
                    const pdf = await response.blob();
                    if (controller.signal.aborted || !dialog.open) return;
                    previewUrl = URL.createObjectURL(pdf);
                    frame.src = previewUrl;
                    frame.hidden = false;
                    status.hidden = true;
                } catch {
                    if (!controller.signal.aborted) status.textContent = 'This document could not be opened.';
                }
            });

            dialog.addEventListener('close', () => {
                request?.abort();
                frame.hidden = true;
                frame.removeAttribute('src');
                if (previewUrl) URL.revokeObjectURL(previewUrl);
                previewUrl = null;
            });
        })();
    </script>
@endsection
