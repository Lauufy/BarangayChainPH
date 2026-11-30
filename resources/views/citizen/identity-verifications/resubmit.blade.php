@extends('layouts.citizen')

@section('title', 'Identity resubmission required')
@section('back_url', route('citizen.dashboard'))
@section('back_title', 'Resubmit documents')

@section('content')
@php
    $revision = collect($verification->revision_history)->last() ?? [];
    $items = $revision['items'] ?? [];
    $reason = $revision['reason'] ?? null;

    $generalErrors = collect($errors->getMessages())
        ->reject(fn($messages, $field) => str_starts_with($field, 'files.'))
        ->flatten();

    $hintInitial = count($items) === 1
        ? 'Upload the required document to enable submission.'
        : 'Upload all required documents to enable submission.';
@endphp

<div class="min-w-0 space-y-3 pb-32 sm:space-y-6 sm:pb-0">

    {{-- Header --}}
   <header class="hidden items-start justify-between gap-2 border-b border-(--gray-200) pb-3 sm:flex sm:items-center sm:gap-3 sm:pb-4 dark:border-(--gray-700)">
        <div class="min-w-0 flex-1 space-y-0.5 sm:space-y-1">
            <h1 class="text-xl font-bold leading-tight tracking-tight text-(--blue-900) sm:text-3xl dark:text-(--celadon-500)">
                Resubmit your documents
            </h1>
            <p class="text-[11px] leading-4 text-(--gray-600) sm:text-sm sm:leading-nor                upload clearer copies of the items below so we can verify your identity.
            </p>
        </div>

        <span
            class="inline-flex shrink-0 items-center gap-1.5 rounded border border-transparent bg-amber-50 px-2 py-1 text-[11px] font-semibold text-amber-800 ring-1 ring-amber-200 sm:gap-2 sm:px-4 sm:py-2 sm:text-sm dark:bg-amber-900/30 dark:text-amber-300 dark:ring-amber-800">
            <span class="h-1.5 w-1.5 rounded-full bg-amber-500 sm:h-2 sm:w-2" aria-hidden="true"></span>
            <span class="sm:hidden">Pending</span>
            <span class="hidden sm:inline">Resubmission required</span>
        </span>
    </header>

    <form id="resubmit-form" method="POST" enctype="multipart/form-data"
        action="{{ route('citizen.identity-verification.resubmit', $verification) }}" novalidate>
        @csrf

        <div class="overflow-hidden rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--blue-870)">

            {{-- Status stepper --}}
            <nav aria-label="Verification progress" class="border-b border-(--gray-100) px-1 py-3 sm:px-8 sm:py-6 dark:border-(--gray-700)">
                <ol class="flex items-start">

                    {{-- Step 1: Submitted --}}
                    <li class="relative flex min-w-0 flex-1 flex-col items-center text-center text-(--gray-900) dark:text-(--gray-50)">
                        <span class="absolute left-1/2 top-2.5 z-0 h-0.5 w-full bg-(--gray-200) sm:top-4 dark:bg-(--gray-700)" aria-hidden="true"></span>
                        <span class="absolute left-1/2 top-2.5 z-0 h-0.5 w-full bg-green-500 sm:top-4" aria-hidden="true"></span>

                        <span class="relative z-10 flex h-5 w-5 items-center justify-center rounded-full bg-green-500 text-white sm:h-8 sm:w-8">
                            <svg class="h-2.5 w-2.5 sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                        </span>
                        <p class="mt-1.5 px-0.5 text-[10px] font-semibold leading-tight sm:mt-2 sm:text-xs md:text-sm">Submitted</p>
                        <p class="hidden text-[10px] text-(--gray-500) sm:block md:text-xs dark:text-(--gray-400)">ID received</p>
                    </li>

                    {{-- Step 2: Resubmit needed --}}
                    <li aria-current="step" class="relative flex min-w-0 flex-1 flex-col items-center text-center text-amber-700 dark:text-amber-400">
                        <span class="absolute left-1/2 top-2.5 z-0 h-0.5 w-full bg-(--gray-200) sm:top-4 dark:bg-(--gray-700)" aria-hidden="true"></span>

                        <span class="relative z-10 flex h-5 w-5 items-center justify-center rounded-full border-2 border-amber-500 bg-amber-500 text-white ring-2 ring-amber-200 sm:h-8 sm:w-8 sm:ring-4 dark:ring-amber-900">
                            <svg class="h-2.5 w-2.5 sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 6v8M12 18h.01" /></svg>
                        </span>
                        <p class="mt-1.5 px-0.5 text-[10px] font-semibold leading-tight sm:mt-2 sm:text-xs md:text-sm">Resubmit</p>
                        <p class="hidden text-[10px] text-(--gray-500) sm:block md:text-xs dark:text-(--gray-400)">Replace items below</p>
                    </li>

                    {{-- Step 3: Decision --}}
                    <li class="relative flex min-w-0 flex-1 flex-col items-center text-center text-(--gray-500) dark:text-(--gray-400)">
                        <span class="relative z-10 flex h-5 w-5 items-center justify-center rounded-full border-2 border-(--gray-300) bg-(--white) text-[10px] font-bold text-(--gray-400) sm:h-8 sm:w-8 sm:text-sm dark:border-(--gray-600) dark:bg-(--gray-800)">3</span>
                        <p class="mt-1.5 px-0.5 text-[10px] font-semibold leading-tight sm:mt-2 sm:text-xs md:text-sm">Decision</p>
                        <p class="hidden text-[10px] sm:block md:text-xs">Verified or rejected</p>
                    </li>
                </ol>
            </nav>

            <div class="space-y-3 p-2.5 sm:space-y-5 sm:p-5">

                {{-- Reviewer's note --}}
                @if (filled($reason))
                    <div class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-2.5 text-amber-950 sm:gap-3 sm:p-4 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-amber-100 text-amber-700 sm:h-8 sm:w-8 dark:bg-amber-900/50 dark:text-amber-300">
                            <svg class="h-3.5 w-3.5 sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M21 15a2 2 0 0 1-2 2H8l-5 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" /><path d="M12 7v4M12 14h.01" />
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-[10px] font-bold uppercase tracking-wider text-amber-800 sm:text-[11px] dark:text-amber-300">Reviewer's note</p>
                                <span class="shrink-0 rounded border border-amber-300 bg-amber-100 px-1.5 py-0.5 text-[9px] font-semibold text-amber-800 sm:text-[10px] dark:border-amber-700 dark:bg-amber-900/40 dark:text-amber-300">Action required</span>
                            </div>
                            <p class="mt-1 whitespace-pre-line wrap-break-word text-xs leading-4.5 sm:text-sm sm:leading-6">{{ $reason }}</p>
                        </div>
                    </div>
                @endif

                {{-- Errors not tied to a single file --}}
                @if ($generalErrors->isNotEmpty())
                    <div role="alert" class="rounded-md border-l-4 border-red-500 bg-red-50 p-2.5 sm:p-4 dark:bg-red-950/40">
                        <p class="text-xs font-semibold text-red-900 sm:text-sm dark:text-red-200">Your replacements could not be submitted</p>
                        <ul class="mt-1 list-disc space-y-0.5 wrap-break-word pl-4 text-xs leading-5 text-red-800 sm:pl-5 sm:text-sm sm:leading-6 dark:text-red-300">
                            @foreach ($generalErrors as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Progress --}}
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[10px] font-semibold uppercase tracking-wider text-(--gray-500) sm:text-[11px] dark:text-(--gray-400)">Items to replace</p>
                        <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-(--gray-100) px-2 py-0.5 sm:px-2.5 sm:py-1 dark:bg-(--gray-700)">
                            <span id="progress-dot" class="h-1.5 w-1.5 rounded-full bg-amber-500" aria-hidden="true"></span>
                            <span id="progress-label" class="font-mono text-[10px] font-semibold text-(--gray-700) sm:text-xs dark:text-(--gray-100)">0 of {{ count($items) }} ready</span>
                        </span>
                    </div>
                    <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-(--gray-200) sm:mt-2 sm:h-1.5 dark:bg-(--gray-700)"
                        role="progressbar" aria-valuemin="0" aria-valuemax="{{ count($items) }}" aria-valuenow="0" id="progress-track">
                        <div id="progress-bar" class="h-full w-0 rounded-full bg-green-500 transition-all duration-300"></div>
                    </div>
                </div>

                {{-- Upload cards: stacked on phones, side by side on sm+ --}}
                <div class="grid gap-2.5 sm:grid-cols-2 sm:gap-4">
                    @foreach ($items as $key)
                        @php
                            $label = \App\Models\IdentityVerification::EVIDENCE[$key] ?? $key;
                            $fieldError = $errors->first("files.$key");
                            $imageOnly = str_contains($key, 'selfie');
                        @endphp

                        <section data-item class="min-w-0 rounded-lg border border-(--gray-200) bg-(--white) p-2.5 sm:p-4 dark:border-(--gray-700) dark:bg-(--gray-800)">
                            <div class="flex items-start gap-2 sm:gap-3">
                                <span data-badge
                                    class="flex size-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-[11px] font-bold text-blue-700 transition sm:size-7 sm:text-xs dark:bg-blue-900/40 dark:text-blue-300">
                                    <span data-badge-number>{{ $loop->iteration }}</span>
                                    <svg data-badge-check class="hidden h-3 w-3 sm:h-3.5 sm:w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <h2 class="wrap-break-word text-[13px] font-bold leading-tight text-(--gray-900) sm:text-base dark:text-(--gray-50)">{{ $label }}</h2>
                                    <p class="mt-0.5 text-[11px] leading-4 text-(--gray-500) sm:text-xs dark:text-(--gray-400)">
                                        {{ $imageOnly ? 'Photo only (JPG or PNG).' : 'Photo or PDF.' }}
                                        <span class="hidden sm:inline">Well lit, every detail readable.</span>
                                    </p>
                                </div>
                                <span data-required-tag class="shrink-0 rounded border border-amber-300 bg-amber-50 px-1.5 py-0.5 text-[9px] font-semibold text-amber-800 sm:text-[10px] dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-300">Required</span>
                            </div>

                            {{-- Dropzone sizing is tuned from here so the component stays untouched --}}
                            <div class="mt-2 sm:mt-3
                                [&_[data-dropzone]:not([data-pdf-preview=true])]:h-24 sm:[&_[data-dropzone]:not([data-pdf-preview=true])]:h-40
                                [&_[data-dropzone][data-pdf-preview=true]]:h-64 sm:[&_[data-dropzone][data-pdf-preview=true]]:h-96
                                [&_[data-dropzone]_label]:gap-1 [&_[data-dropzone]_label]:p-2 sm:[&_[data-dropzone]_label]:gap-2 sm:[&_[data-dropzone]_label]:p-4
                                **:data-placeholder:gap-1 sm:**:data-placeholder:gap-2
                                [&_[data-placeholder]_svg]:h-4 [&_[data-placeholder]_svg]:w-4 sm:[&_[data-placeholder]_svg]:h-5 sm:[&_[data-placeholder]_svg]:w-5
                                [&_[data-placeholder]>span:first-of-type]:text-xs sm:[&_[data-placeholder]>span:first-of-type]:text-sm
                                [&_[data-placeholder]>span:last-of-type]:text-[10px] sm:[&_[data-placeholder]>span:last-of-type]:text-xs
                                **:data-file:gap-2 **:data-file:p-2 sm:**:data-file:gap-3 sm:**:data-file:p-3
                                [&_[data-file]_button]:size-8 sm:[&_[data-file]_button]:size-9
                                [&_[data-file]_svg]:h-4 [&_[data-file]_svg]:w-4 sm:[&_[data-file]_svg]:h-5 sm:[&_[data-file]_svg]:w-5
                                **:data-name:text-xs sm:**:data-name:text-sm">
                                <x-form.upload-docu
                                    :name="'files['.$key.']'"
                                    :id="'file-'.$key"
                                    :accept="$imageOnly ? '.jpg,.jpeg,.png' : '.jpg,.jpeg,.png,.pdf'"
                                    :max-mb="5"
                                    :compact="true"
                                    :preview-pdf="! $imageOnly"
                                    text="Click to upload or drag & drop"
                                    required
                                    :aria-label="$label"
                                    :data-error-message="'Please choose a file for '.$label.'.'" />

                                {{-- Server-side validation error (the component's own error line is for client checks) --}}
                                @if (filled($fieldError))
                                    <p role="alert" data-server-error class="mt-1.5 wrap-break-word text-xs font-medium text-red-700 sm:mt-2 sm:text-sm dark:text-red-400">{{ $fieldError }}</p>
                                @endif
                            </div>
                        </section>
                    @endforeach
                </div>
            </div>

            {{-- Action bar (mobile: fixed bottom, hint above the buttons) --}}
            <div
                class="fixed inset-x-0 bottom-0 z-30 flex flex-col gap-2 border-t border-(--gray-200) bg-(--white) px-3 pt-2 pb-[max(0.625rem,env(safe-area-inset-bottom))] shadow-[0_-2px_8px_rgba(0,0,0,0.06)] sm:static sm:z-auto sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:border-(--gray-100) sm:bg-(--gray-50) sm:px-5 sm:py-3.5 sm:shadow-none dark:border-(--gray-700) dark:bg-(--gray-900) dark:sm:bg-(--gray-900)/40">
                <p class="flex min-w-0 items-center gap-1.5 text-[11px] leading-4 text-(--gray-500) sm:gap-2 sm:text-xs dark:text-(--gray-400)">
                    <svg class="h-3.5 w-3.5 shrink-0 sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z" /><path d="M9 12l2 2 4-4" /></svg>
                    <span id="submit-hint" class="min-w-0 sm:truncate">{{ $hintInitial }}</span>
                </p>

                <div class="flex items-center gap-2 sm:gap-3">
                    <a href="{{ route('citizen.dashboard') }}"
                        class="inline-flex flex-1 items-center justify-center rounded border border-(--gray-300) bg-(--white) px-3 py-2 text-xs font-semibold text-(--gray-700) transition hover:bg-(--gray-50) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-300) sm:flex-none sm:px-5 sm:text-sm dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">Cancel</a>
                    <button type="submit" id="submit-button" disabled
                        class="inline-flex flex-2 items-center justify-center gap-1.5 whitespace-nowrap rounded bg-blue-800 px-3 py-2 text-xs font-bold text-white transition hover:bg-blue-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-300 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-blue-800 sm:min-w-44 sm:flex-none sm:gap-2 sm:px-4 sm:text-sm">
                        Submit</span>
                    </button>
                </div>
            </div>
        </div>{{-- /single card --}}
    </form>
</div>

<script @if (app()->bound('csp-nonce')) nonce="{{ app('csp-nonce') }}" @endif>
    (() => {
        const form = document.getElementById('resubmit-form');
        const progress = document.getElementById('progress-label');
        const dot = document.getElementById('progress-dot');
        const bar = document.getElementById('progress-bar');
        const track = document.getElementById('progress-track');
        const hint = document.getElementById('submit-hint');
        const submit = document.getElementById('submit-button');
        const submitLabel = submit.innerHTML;
        const hintDefault = hint.textContent;
        const items = Array.from(form.querySelectorAll('[data-item]'));
        let submitting = false;

        const hasFile = (item) => item.querySelector('input[type=file]').files.length > 0;

        // Progress, badges, hint and the submit button, all driven by the file inputs
        function sync() {
            let ready = 0;
            items.forEach((item) => {
                const done = hasFile(item);
                if (done) ready++;
                const badge = item.querySelector('[data-badge]');
                badge.classList.toggle('bg-green-500', done);
                badge.classList.toggle('text-white', done);
                badge.classList.toggle('bg-blue-100', !done);
                badge.classList.toggle('text-blue-700', !done);
                item.querySelector('[data-badge-number]').classList.toggle('hidden', done);
                item.querySelector('[data-badge-check]').classList.toggle('hidden', !done);
                item.querySelector('[data-required-tag]').classList.toggle('invisible', done);
                if (done) item.querySelector('[data-server-error]')?.remove();
            });

            const all = items.length > 0 && ready === items.length;
            progress.textContent = `${ready} of ${items.length} ready`;
            dot.classList.toggle('bg-green-500', all);
            dot.classList.toggle('bg-amber-500', !all);
            bar.style.width = items.length ? `${(ready / items.length) * 100}%` : '0%';
            track.setAttribute('aria-valuenow', ready);
            hint.textContent = all ? 'All set. You can submit now.' : hintDefault;
          hint.textContent = all ? 'All set. You can submit now.' : hintDefault;

            // Step 2 turns green once every replacement is ready
            window.Stepper?.state('resubmit-stepper', 2, all ? 'done' : 'warning');

            if (!submitting) submit.disabled = !all;
        }

        // The component handles change, drop and remove; wait a tick so it finishes first.
        ['change', 'drop', 'click'].forEach((type) =>
            form.addEventListener(type, () => setTimeout(sync, 0)));

        // Fallback validation in case the form is submitted another way (e.g. Enter key)
        form.addEventListener('submit', (event) => {
            const missing = items.filter((item) => !hasFile(item));

            if (missing.length) {
                event.preventDefault();
                missing.forEach((item) => {
                    const input = item.querySelector('input[type=file]');
                    item.querySelector('[data-error]').textContent = input.dataset.errorMessage;
                    input.setAttribute('aria-invalid', 'true');
                });
                missing[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
                return;
            }

            submitting = true;
            submit.disabled = true;
            submit.textContent = 'Submitting...';
        });

        // Restore the button if the user comes back with the browser's back button
        window.addEventListener('pageshow', () => {
            submitting = false;
            submit.innerHTML = submitLabel;
            sync();
        });

        sync();
    })();
</script>
@endsection
@section('hide_footer', true)