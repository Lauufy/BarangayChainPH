@extends(($assisted ?? false) ? 'layouts.admin' : 'layouts.citizen')

@section('title', 'Resubmit application')
@section('back_url', ($assisted ?? false) ? route('admin.permits.show', $application) : route('citizen.applications'))
@section('back_title', ($assisted ?? false) ? 'Permit Review' : 'My Applications')

@section('content')
@php
    $count = count($revision->items);
    $hasNotes = collect($revision->items)->contains(fn ($item) => filled($item['note'] ?? null));
    $allFiles = collect($revision->items)->keys()->every(fn ($k) => ($fields[$k]['type'] ?? null) === 'file');
    $others = array_diff_key($fields, $revision->items);

    $generalErrors = collect($errors->getMessages())
        ->reject(fn ($messages, $field) => str_starts_with($field, 'corrections.'))
        ->flatten();

    $hintInitial = $allFiles
        ? ($count === 1 ? 'Upload the required document to enable submission.' : 'Upload all required documents to enable submission.')
        : 'Complete all required items to enable submission.';

    $control = 'block w-full rounded-md border border-(--gray-300) bg-(--white) px-2.5 py-2 text-sm text-(--gray-900) outline-none '
        . 'placeholder:text-(--gray-400) focus:border-(--blue-700) focus:ring-2 focus:ring-(--blue-300)/40 '
        . 'dark:border-(--gray-600) dark:bg-(--gray-900) dark:text-(--gray-50) sm:px-3 '
        . 'data-[state=invalid]:border-red-600 data-[state=invalid]:ring-2 data-[state=invalid]:ring-red-500/30 focus:data-[state=invalid]:border-red-600 focus:data-[state=invalid]:ring-red-500/30 '
        . 'data-[state=valid]:border-green-500 dark:data-[state=valid]:border-green-500';
@endphp

{{-- No max-width: the page fills whatever the layout gives it --}}
<div class="w-full min-w-0 space-y-3 pb-32 sm:space-y-6 sm:pb-0">

    {{-- Header --}}
    <header class="hidden items-start justify-between gap-2 border-b border-(--gray-200) pb-3 sm:flex sm:items-center sm:gap-3 sm:pb-4 dark:border-(--gray-700)">
        <div class="min-w-0 flex-1 space-y-0.5 sm:space-y-1">
            <a href="{{ ($assisted ?? false) ? route('admin.permits.show', $application) : route('citizen.applications.show', $application) }}"
                class="text-xs text-(--gray-500) hover:text-(--blue-700) dark:text-(--gray-400) dark:hover:text-(--blue-300)">
                {{ $application->serviceTitle() }} · {{ $application->reference_number }}
            </a>
            <h1 class="text-xl font-bold leading-tight tracking-tight text-(--blue-900) sm:text-3xl dark:text-(--celadon-500)">
                Resubmit application
            </h1>
            <p class="text-[11px] leading-4 text-(--gray-600) sm:text-sm sm:leading-normal dark:text-(--gray-300)">
                {{ ($assisted ?? false) ? 'Work with the resident to update the flagged ' : 'Update the ' }}{{ $count === 1 ? 'item' : 'items' }} below and send your application back for review.
            </p>
        </div>

        <span class="inline-flex shrink-0 items-center gap-2 rounded border border-transparent bg-amber-50 px-4 py-2 text-sm font-semibold text-amber-800 ring-1 ring-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:ring-amber-800">
            <span class="h-2 w-2 rounded-full bg-amber-500" aria-hidden="true"></span>
            Resubmission required
        </span>
    </header>

    <form id="resubmit-form" method="POST" enctype="multipart/form-data"
        action="{{ ($assisted ?? false) ? route('admin.permits.assisted-resubmission.submit', $application) : route('citizen.resubmissions.submit', $application) }}" novalidate>
        @csrf
        <input type="hidden" name="revision" value="{{ $revision->id }}">

        <div class="overflow-hidden rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--blue-870)">

            {{-- Status stepper --}}
            <div class="border-b border-(--gray-100) px-3 py-3 sm:px-8 sm:py-6 dark:border-(--gray-700)">
                <x-form.stepper
                    id="resubmit-stepper"
                    title="Application"
                    :current="2"
                    :states="[2 => 'warning']"
                    :steps="[
                        ['label' => 'Submitted', 'hint' => 'Application received'],
                        ['label' => 'Resubmit',  'hint' => 'Fix the items below'],
                        ['label' => 'Decision',  'hint' => 'Approved or rejected'],
                    ]" />
            </div>

            <div class="space-y-3 p-2.5 sm:space-y-5 sm:p-5">

                {{-- Reviewer's note: general message plus every field note --}}
                @if ($revision->message || $hasNotes)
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

                            @if ($revision->message)
                                <p class="mt-1 whitespace-pre-line wrap-break-word text-xs leading-4.5 sm:text-sm sm:leading-6">{{ $revision->message }}</p>
                            @endif

                            @if ($hasNotes)
                                <ul class="mt-2 space-y-2 border-t border-amber-200 pt-2 dark:border-amber-800">
                                    @foreach ($revision->items as $key => $item)
                                        @if (filled($item['note'] ?? null))
                                            <li id="note-{{ $key }}" class="text-xs leading-4.5 sm:text-sm sm:leading-6">
                                                <a href="#field-{{ $key }}" class="font-semibold underline-offset-2 hover:underline">{{ $item['label'] }}</a>
                                                <span class="block whitespace-pre-line wrap-break-word opacity-90">{{ $item['note'] }}</span>
                                            </li>
                                        @endif
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- Errors not tied to a single item --}}
                @if ($generalErrors->isNotEmpty())
                    <div role="alert" class="rounded-md border-l-4 border-red-500 bg-red-50 p-2.5 sm:p-4 dark:bg-red-950/40">
                        <p class="text-xs font-semibold text-red-900 sm:text-sm dark:text-red-200">Your corrections could not be submitted</p>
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
                            <span id="progress-label" class="font-mono text-[10px] font-semibold text-(--gray-700) sm:text-xs dark:text-(--gray-100)">0 of {{ $count }} ready</span>
                        </span>
                    </div>
                    <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-(--gray-200) sm:mt-2 sm:h-1.5 dark:bg-(--gray-700)"
                        role="progressbar" aria-valuemin="0" aria-valuemax="{{ $count }}" aria-valuenow="0" id="progress-track">
                        <div id="progress-bar" class="h-full w-0 rounded-full bg-green-500 transition-all duration-300 motion-reduce:transition-none"></div>
                    </div>
                </div>

                {{-- Item cards: fluid grid that uses the full width --}}
                <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,20rem),1fr))] gap-2.5 sm:gap-4">
                    @foreach ($revision->items as $key => $item)
                        @php
                            $field = $fields[$key];
                            $type = $field['type'];
                            $isFile = $type === 'file';
                            $required = $isFile ? true : ($field['required'] ?? true);
                            $value = old("corrections.$key", $field['value']);
                            $fieldError = $errors->first("corrections.$key");
                            $label = $item['label'];
                        @endphp

                        <section data-item data-kind="{{ $isFile ? 'file' : 'value' }}" data-original="{{ $field['value'] }}" id="field-{{ $key }}"
                            class="min-w-0 scroll-mt-24 rounded-lg border border-(--gray-200) bg-(--white) p-2.5 sm:p-4 dark:border-(--gray-700) dark:bg-(--gray-800)">
                            <div class="flex items-start gap-2 sm:gap-3">
                                <span data-badge
                                    class="flex size-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-[11px] font-bold text-blue-700 transition sm:size-7 sm:text-xs dark:bg-blue-900/40 dark:text-blue-300">
                                    <span data-badge-number>{{ $loop->iteration }}</span>
                                    <svg data-badge-check class="hidden h-3 w-3 sm:h-3.5 sm:w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <h2 class="wrap-break-word text-[13px] font-bold leading-tight text-(--gray-900) sm:text-base dark:text-(--gray-50)">
                                        @if ($isFile)
                                            {{ $label }}
                                        @else
                                            <label for="input-{{ $key }}">{{ $label }}</label>
                                        @endif
                                    </h2>
                                    <p class="mt-0.5 text-[11px] leading-4 text-(--gray-500) sm:text-xs dark:text-(--gray-400)">
                                        @if ($isFile)
                                            Photo or PDF. <span class="hidden sm:inline">Previous upload: {{ $item['old'] ?? 'None' }}</span>
                                        @else
                                            Previously: {{ filled($field['value']) ? $field['value'] : 'Not provided' }}
                                        @endif
                                    </p>
                                </div>
                                <span data-required-tag class="shrink-0 rounded border px-1.5 py-0.5 text-[9px] font-semibold sm:text-[10px] {{ $required ? 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : 'border-(--gray-200) text-(--gray-500) dark:border-(--gray-600) dark:text-(--gray-400)' }}">{{ $required ? 'Required' : 'Optional' }}</span>
                            </div>

                            @if ($isFile)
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
                                        :name="'corrections['.$key.']'"
                                        :id="'file-'.$key"
                                        accept=".jpg,.jpeg,.png,.pdf"
                                        :max-mb="10"
                                        :compact="true"
                                        :preview-pdf="true"
                                        text="Click to upload or drag & drop"
                                        required
                                        :aria-label="$label"
                                        :data-error-message="'Please choose a file for '.$label.'.'" />
                                </div>
                            @else
                                <div class="mt-2 sm:mt-3">
                                    @if ($type === 'tel')
                                        <div class="flex">
                                            <span class="inline-flex items-center rounded-l-md border border-r-0 border-(--gray-300) bg-(--gray-50) px-3 text-sm text-(--gray-500) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-400)">+63</span>
                                            <input id="input-{{ $key }}" name="corrections[{{ $key }}]" type="tel" inputmode="tel"
                                                value="{{ $value }}" placeholder="9171234567" @required($required)
                                                aria-describedby="note-{{ $key }}"
                                                class="{{ $control }} rounded-l-none">
                                        </div>
                                    @elseif ($type === 'select' && empty($field['other']))
                                        <select id="input-{{ $key }}" name="corrections[{{ $key }}]" class="{{ $control }}"
                                            @required($required) aria-describedby="note-{{ $key }}">
                                            @if (! in_array($value, $field['options'], true))
                                                <option value="" selected>Select {{ strtolower($field['label']) }}</option>
                                            @endif
                                            @foreach ($field['options'] as $option)
                                                <option @selected($option === $value)>{{ $option }}</option>
                                            @endforeach
                                        </select>
                                    @elseif ($type === 'textarea')
                                        <textarea id="input-{{ $key }}" name="corrections[{{ $key }}]" rows="4" class="{{ $control }}"
                                            @required($required) aria-describedby="note-{{ $key }}">{{ $value }}</textarea>
                                    @else
                                        <input id="input-{{ $key }}" name="corrections[{{ $key }}]" class="{{ $control }}"
                                            type="{{ $type === 'select' ? 'text' : $type }}" value="{{ $value }}"
                                            @if ($key === 'birthdate') max="2010-12-31" @endif
                                            step="{{ $field['step'] ?? '1' }}" @required($required)
                                            aria-describedby="note-{{ $key }}">
                                    @endif

                                    <p id="error-{{ $key }}" data-error role="alert" hidden
                                        class="mt-1.5 wrap-break-word text-xs font-medium text-red-700 sm:mt-2 sm:text-sm dark:text-red-400"></p>
                                </div>
                            @endif

                            {{-- Server-side validation error --}}
                            @if (filled($fieldError))
                                <p role="alert" data-server-error class="mt-1.5 wrap-break-word text-xs font-medium text-red-700 sm:mt-2 sm:text-sm dark:text-red-400">{{ $fieldError }}</p>
                            @endif
                        </section>
                    @endforeach
                </div>

                {{-- Everything else that was submitted, read-only --}}
                @if (count($others))
                    <details class="group rounded-lg border border-(--gray-200) dark:border-(--gray-700)">
                        <summary class="flex cursor-pointer list-none items-center justify-between px-3 py-3 text-xs font-semibold text-(--gray-900) sm:px-4 sm:text-sm dark:text-(--gray-50)">
                            View other submitted details
                            <svg class="h-4 w-4 transition group-open:rotate-180" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
                        </summary>
                        <dl class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,16rem),1fr))] gap-x-6 gap-y-3 border-t border-(--gray-100) px-3 py-3 sm:px-4 dark:border-(--gray-700)">
                            @foreach ($others as $field)
                                <div class="min-w-0">
                                    <dt class="text-[10px] font-semibold uppercase tracking-wider text-(--gray-500) sm:text-[11px] dark:text-(--gray-400)">{{ $field['label'] }}</dt>
                                    <dd class="mt-0.5 wrap-break-word text-xs font-semibold text-(--gray-900) sm:text-sm dark:text-(--gray-50)">{{ $field['value'] ?? 'Not provided' }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </details>
                @endif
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
                    <a href="{{ route('citizen.applications.show', $application) }}"
                        class="inline-flex flex-1 items-center justify-center rounded border border-(--gray-300) bg-(--white) px-3 py-2 text-xs font-semibold text-(--gray-700) transition hover:bg-(--gray-50) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-300) sm:flex-none sm:px-5 sm:text-sm dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">Cancel</a>
                    <button type="submit" id="submit-button" disabled
                        class="inline-flex flex-2 items-center justify-center gap-1.5 whitespace-nowrap rounded bg-blue-800 px-3 py-2 text-xs font-bold text-white transition hover:bg-blue-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-300 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-blue-800 sm:min-w-44 sm:flex-none sm:gap-2 sm:px-4 sm:text-sm">
                        {{ $allFiles ? 'Submit replacements' : 'Submit corrections' }}
                    </button>
                </div>
            </div>
        </div>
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
        const submitLabel = submit.textContent.trim();
        const hintDefault = hint.textContent;
        const items = Array.from(form.querySelectorAll('[data-item]'));
        const normalizePhone = (v) => v.replace(/[\s-]/g, '').replace(/^(?:\+?63|0)/, '');
        let submitting = false;

        const inputOf = (item) => item.querySelector('input, select, textarea');

        // Returns an error message, or '' when the item is fine.
        // File items are checked by the upload component; here we only need to know one is chosen.
        function check(item) {
            const input = inputOf(item);

            if (item.dataset.kind === 'file') {
                return input.files.length ? '' : (input.dataset.errorMessage || 'Please choose a file.');
            }

            const value = input.value.trim();
            if (!value) return input.required ? 'This field is required.' : '';

            if (input.type === 'tel' && !/^9\d{9}$/.test(normalizePhone(value))) {
                return 'Enter a valid mobile number, e.g. 9171234567.';
            }
            if ((input.type === 'email' || input.type === 'date') && !input.validity.valid) {
                return input.type === 'email' ? 'Enter a valid email address.' : 'Enter a valid date.';
            }
            if (input.type === 'number') {
                const n = Number(value);
                if (Number.isNaN(n)) return 'Enter a valid number.';
                if (input.min !== '' && n < Number(input.min)) return `Must be at least ${input.min}.`;
                if (input.max !== '' && n > Number(input.max)) return `Must be at most ${input.max}.`;
            }

            // Must differ from the previous answer
            const original = item.dataset.original.trim();
            const unchanged = input.type === 'tel'
                ? normalizePhone(value) === normalizePhone(original)
                : value === original || (input.type === 'number' && original !== '' && Number(value) === Number(original));
            return unchanged ? 'Enter a value different from the previous answer.' : '';
        }

        // Inline error for value fields (file errors are shown by the upload component)
        function show(item) {
            const message = check(item);
            if (item.dataset.kind !== 'file') {
                const input = inputOf(item);
                const error = item.querySelector('[data-error]');
                input.dataset.state = message ? 'invalid' : 'valid';
                input.setAttribute('aria-invalid', message ? 'true' : 'false');
                error.textContent = message;
                error.hidden = !message;
            }
            item.querySelector('[data-server-error]')?.remove();
            return message;
        }

        // Progress, badges, hint, stepper and the submit button
        function sync() {
            let ready = 0;
            items.forEach((item) => {
                const done = check(item) === '';
                if (done) ready++;
                const badge = item.querySelector('[data-badge]');
                badge.classList.toggle('bg-green-500', done);
                badge.classList.toggle('text-white', done);
                badge.classList.toggle('bg-blue-100', !done);
                badge.classList.toggle('text-blue-700', !done);
                item.querySelector('[data-badge-number]').classList.toggle('hidden', done);
                item.querySelector('[data-badge-check]').classList.toggle('hidden', !done);
                item.querySelector('[data-required-tag]').classList.toggle('invisible', done);
                if (done && item.dataset.kind === 'file') item.querySelector('[data-server-error]')?.remove();
            });

            const all = items.length > 0 && ready === items.length;
            progress.textContent = `${ready} of ${items.length} ready`;
            dot.classList.toggle('bg-green-500', all);
            dot.classList.toggle('bg-amber-500', !all);
            bar.style.width = items.length ? `${(ready / items.length) * 100}%` : '0%';
            track.setAttribute('aria-valuenow', ready);
            hint.textContent = all ? 'All set. You can submit now.' : hintDefault;

            // Step 2 turns green once every item is ready
            window.Stepper?.state('resubmit-stepper', 2, all ? 'done' : 'warning');

            if (!submitting) submit.disabled = !all;
        }

        // Value fields: validate live once touched or already showing an error
        items.filter((item) => item.dataset.kind !== 'file').forEach((item) => {
            const input = inputOf(item);
            let touched = false;
            input.addEventListener('input', () => { if (touched || input.dataset.state === 'invalid') show(item); });
            ['change', 'blur'].forEach((type) => input.addEventListener(type, () => { touched = true; show(item); }));
        });

        // The upload component handles change, drop and remove; wait a tick so it finishes first.
        ['input', 'change', 'drop', 'click', 'blur'].forEach((type) =>
            form.addEventListener(type, () => setTimeout(sync, 0), true));

        // Fallback validation in case the form is submitted another way (e.g. Enter key)
        form.addEventListener('submit', (event) => {
            const missing = items.filter((item) => check(item) !== '');

            if (missing.length) {
                event.preventDefault();
                missing.forEach((item) => {
                    if (item.dataset.kind === 'file') {
                        const input = inputOf(item);
                        const error = item.querySelector('[data-error]');
                        if (error) error.textContent = input.dataset.errorMessage;
                        input.setAttribute('aria-invalid', 'true');
                    } else {
                        show(item);
                    }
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
            submit.textContent = submitLabel;
            sync();
        });

        sync();
    })();
</script>
@endsection
@section('hide_footer', true)
