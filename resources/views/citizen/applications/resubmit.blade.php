@extends('layouts.citizen')
@section('title', 'Resubmit application')
@section('back_url', route('citizen.applications'))
@section('back_title', 'My Applications')
@section('content')
    @php
        $count = count($revision->items);

        // Shared look (same tokens as the review page)
        $card = 'rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--gray-800)';
        $title = 'text-(--gray-900) dark:text-(--gray-50)';
        $muted = 'text-(--gray-500) dark:text-(--gray-400)';
        $label = 'block text-[11px] font-semibold uppercase tracking-wider ' . $muted;
        $divider = 'border-(--gray-100) dark:border-(--gray-700)';
        $control = 'block w-full rounded-md border border-(--gray-300) bg-(--white) px-2.5 py-2 text-sm text-(--gray-900) outline-none '
            . 'placeholder:text-(--gray-400) focus:border-(--blue-700) focus:ring-2 focus:ring-(--blue-300)/40 '
            . 'dark:border-(--gray-600) dark:bg-(--gray-900) dark:text-(--gray-50) sm:px-3 '
            . 'data-[state=invalid]:border-red-600 data-[state=invalid]:ring-2 data-[state=invalid]:ring-red-500/30 focus:data-[state=invalid]:border-red-600 focus:data-[state=invalid]:ring-red-500/30 '
            . 'data-[state=valid]:border-green-500 dark:data-[state=valid]:border-green-500';
        $fileControl = $control . ' file:mr-3 file:rounded file:border-0 file:bg-(--gray-100) file:px-3 file:py-1 file:text-xs '
            . 'file:font-semibold file:text-(--gray-700) dark:file:bg-(--gray-700) dark:file:text-(--gray-100)';
        $btn = 'inline-flex items-center justify-center gap-2 rounded-md px-4 py-2 text-xs font-semibold sm:px-5 sm:py-2.5 sm:text-sm';
    @endphp

    <div class="mx-auto max-w-3xl space-y-3 sm:space-y-5">
        {{-- Header --}}
        <header class="space-y-1 sm:space-y-2">
            <nav class="flex flex-wrap items-center gap-1.5 text-[11px] sm:gap-2 sm:text-xs {{ $muted }}" aria-label="Breadcrumb">
                <a href="{{ route('citizen.applications.show', $application) }}"
                    class="hover:text-(--blue-700) dark:hover:text-(--blue-300)">
                    {{ $application->serviceTitle() }} · {{ $application->reference_number }}
                </a>
            </nav>

            <h1 class="text-lg font-bold tracking-tight text-(--blue-900) sm:text-2xl md:text-3xl dark:text-(--blue-300)">
                Resubmit application
            </h1>
            <p class="text-xs text-(--gray-600) sm:text-sm dark:text-(--gray-300)">
                Update the {{ $count === 1 ? 'item' : 'items' }} below and send your application back for review.
            </p>
        </header>

        <x-feedbacks.form-errors />

        {{-- Reviewer message: the general message and every field note, in one place --}}
        @php
            $hasNotes = collect($revision->items)->contains(fn ($item) => filled($item['note'] ?? null));
        @endphp
        @if ($revision->message || $hasNotes)
            <section class="flex gap-2.5 rounded-lg bg-amber-50 p-3 text-amber-950 sm:gap-3 sm:p-4 dark:bg-amber-950/40 dark:text-amber-100"
                aria-labelledby="reviewer-message">
                <x-lucide-message-square-warning class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <div class="min-w-0 flex-1">
                    <h2 id="reviewer-message" class="text-xs font-semibold sm:text-sm">Message from the reviewer</h2>

                    @if ($revision->message)
                        <p class="mt-1 whitespace-pre-line text-xs leading-5 sm:text-sm sm:leading-6">{{ $revision->message }}</p>
                    @endif

                    @if ($hasNotes)
                        <ul class="mt-2 space-y-2 border-t border-amber-200 pt-2 dark:border-amber-800">
                            @foreach ($revision->items as $key => $item)
                                @if (filled($item['note'] ?? null))
                                    <li id="note-{{ $key }}" class="text-xs leading-5 sm:text-sm sm:leading-6">
                                        <a href="#field-{{ $key }}" class="font-semibold underline-offset-2 hover:underline">{{ $item['label'] }}</a>
                                        <span class="block whitespace-pre-line opacity-90">{{ $item['note'] }}</span>
                                    </li>
                                @endif
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        @endif

        {{-- Form card (the script below must stay right after this form) --}}
        <form method="POST" enctype="multipart/form-data"
            action="{{ route('citizen.resubmissions.submit', $application) }}"
            class="{{ $card }} overflow-hidden" novalidate>
            @csrf
            <input type="hidden" name="revision" value="{{ $revision->id }}">

            <div class="flex items-center justify-between gap-3 border-b px-3 py-2.5 sm:px-6 sm:py-4 {{ $divider }}">
                <h2 class="{{ $title }} text-sm font-semibold">Corrections needed</h2>
                <span class="{{ $label }}">{{ $count }} {{ Str::plural('item', $count) }}</span>
            </div>

            <div class="divide-y divide-(--gray-100) dark:divide-(--gray-700)">
                @foreach ($revision->items as $key => $item)
                    @php
                        $field = $fields[$key];
                        $value = old("corrections.$key", $field['value']);
                    @endphp

                    <div class="space-y-1.5 px-3 py-3 sm:px-6 sm:py-4" data-original="{{ $field['value'] }}">
                        @if ($field['type'] !== 'tel')
                            <label for="field-{{ $key }}" class="{{ $label }}">{{ $item['label'] }}</label>
                        @endif

                        @if ($field['type'] === 'tel')
                            <x-form.input light raised type="tel" prefix="+63" :label="$item['label']"
                                :id="'field-'.$key" :name="'corrections['.$key.']'" :value="$value" :use-old="false"
                                placeholder="9171234567" :required="$field['required'] ?? true"
                                aria-describedby="note-{{ $key }}" />
                        @elseif ($field['type'] === 'file')
                            <p class="text-xs {{ $muted }}">Previous upload · <span class="{{ $title }} font-medium">{{ $item['old'] ?? 'None' }}</span></p>
                            <input class="{{ $fileControl }}" id="field-{{ $key }}" name="corrections[{{ $key }}]"
                                type="file" accept=".pdf,.jpg,.jpeg,.png" required aria-describedby="note-{{ $key }}">
                            <small class="block text-[11px] {{ $muted }}">JPG, PNG or PDF · Up to 10 MB</small>
                        @elseif ($field['type'] === 'select' && empty($field['other']))
                            <select class="{{ $control }}" id="field-{{ $key }}" name="corrections[{{ $key }}]"
                                @required($field['required'] ?? true) aria-describedby="note-{{ $key }}">
                                @if (! in_array($value, $field['options'], true))
                                    <option value="" selected>Select {{ strtolower($field['label']) }}</option>
                                @endif
                                @foreach ($field['options'] as $option)
                                    <option @selected($option === $value)>{{ $option }}</option>
                                @endforeach
                            </select>
                        @elseif ($field['type'] === 'textarea')
                            <textarea class="{{ $control }}" rows="3" id="field-{{ $key }}" name="corrections[{{ $key }}]"
                                @required($field['required'] ?? true) aria-describedby="note-{{ $key }}">{{ $value }}</textarea>
                        @else
                            <input class="{{ $control }}" id="field-{{ $key }}" name="corrections[{{ $key }}]"
                                value="{{ $value }}" type="{{ $field['type'] === 'select' ? 'text' : $field['type'] }}"
                                step="{{ $field['step'] ?? '1' }}" @required($field['required'] ?? true)
                                aria-describedby="note-{{ $key }}">
                        @endif

                        <p id="error-{{ $key }}" data-error role="alert" hidden
                            class="text-xs font-semibold text-red-700 dark:text-red-300"></p>
                        @error("corrections.$key")
                            <p data-server-error class="text-xs font-semibold text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
            </div>

            {{-- Other submitted details --}}
            <details class="group border-t {{ $divider }}">
                <summary class="flex cursor-pointer list-none items-center justify-between px-3 py-3 text-xs font-semibold sm:px-6 sm:py-4 sm:text-sm {{ $title }}">
                    View other submitted details
                    <svg class="h-4 w-4 transition group-open:rotate-180" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                        aria-hidden="true">
                        <path d="M6 9l6 6 6-6" />
                    </svg>
                </summary>
                <dl class="grid gap-x-6 gap-y-3 border-t px-3 py-3 sm:grid-cols-2 sm:px-6 sm:py-4 {{ $divider }}">
                    @foreach (array_diff_key($fields, $revision->items) as $field)
                        <div>
                            <dt class="{{ $label }}">{{ $field['label'] }}</dt>
                            <dd class="{{ $title }} mt-0.5 text-xs font-semibold sm:text-sm">{{ $field['value'] ?? 'Not provided' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </details>

            {{-- Actions --}}
            <div class="flex flex-col-reverse gap-2 border-t bg-(--gray-50) px-3 py-3 sm:flex-row sm:justify-end sm:px-6 sm:py-4 dark:bg-(--gray-900)/40 {{ $divider }}">
                <a href="{{ route('citizen.applications.show', $application) }}"
                    class="{{ $btn }} border border-(--gray-300) bg-(--white) text-(--gray-700) hover:bg-(--gray-50) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">
                    Cancel
                </a>
                <button data-submit class="{{ $btn }} bg-blue-800 text-white hover:bg-blue-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-800 disabled:cursor-not-allowed disabled:opacity-60">
                    Submit corrections
                </button>
            </div>
        </form>

        <script @if (app()->bound('csp-nonce')) nonce="{{ app('csp-nonce') }}" @endif>
            (() => {
                const form = document.currentScript.previousElementSibling;
                const submit = form.querySelector('[data-submit]');
                const submitText = submit.textContent.trim();
                const MAX_BYTES = 10 * 1024 * 1024;
                const ALLOWED = ['pdf', 'jpg', 'jpeg', 'png'];
                const normalizePhone = v => v.replace(/[\s-]/g, '').replace(/^(?:\+?63|0)/, '');

                // Returns an error message, or '' when the value is fine.
                const check = (input, group) => {
                    if (input.type === 'file') {
                        const file = input.files[0];
                        if (!file) return 'Please choose a file to upload.';
                        if (!ALLOWED.includes(file.name.split('.').pop().toLowerCase())) return 'Only JPG, PNG or PDF files are allowed.';
                        if (file.size > MAX_BYTES) return 'File is too large. The maximum size is 10 MB.';
                        return '';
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
                    const original = group.dataset.original.trim();
                    const unchanged = input.type === 'tel'
                        ? normalizePhone(value) === normalizePhone(original)
                        : value === original || (input.type === 'number' && original !== '' && Number(value) === Number(original));
                    return unchanged ? 'Enter a value different from the previous answer.' : '';
                };

                const fields = [...form.querySelectorAll('[data-original]')].map(group => {
                    const input = group.querySelector('input, select, textarea');
                    const error = group.querySelector('[data-error]');
                    // Let screen readers announce the inline error with the reviewer note
                    input.setAttribute('aria-describedby', `${input.getAttribute('aria-describedby') ?? ''} ${error.id}`.trim());
                    return { group, input, error, touched: false };
                });

                const show = field => {
                    const message = check(field.input, field.group);
                    field.input.dataset.state = message ? 'invalid' : 'valid';
                    field.input.setAttribute('aria-invalid', message ? 'true' : 'false');
                    field.error.textContent = message;
                    field.error.hidden = !message;
                    field.group.querySelector('[data-server-error]')?.remove();
                    return message;
                };

                fields.forEach(field => {
                    const { input } = field;
                    // Validate live once the person has touched the field or it already shows an error
                    input.addEventListener('input', () => { if (field.touched || input.dataset.state === 'invalid') show(field); });
                    input.addEventListener('change', () => { field.touched = true; show(field); });
                    input.addEventListener('blur', () => { field.touched = true; show(field); });
                });

                form.addEventListener('submit', event => {
                    let firstInvalid = null;
                    fields.forEach(field => {
                        field.touched = true;
                        if (show(field) && !firstInvalid) firstInvalid = field;
                    });
                    if (firstInvalid) {
                        event.preventDefault();
                        firstInvalid.input.focus({ preventScroll: true });
                        firstInvalid.group.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return;
                    }
                    // Prevent double submits
                    submit.disabled = true;
                    submit.textContent = 'Submitting…';
                });

                // Back/forward cache: re-enable the button
                window.addEventListener('pageshow', () => { submit.disabled = false; submit.textContent = submitText; });
            })();
        </script>
    </div>
@endsection
@section('hide_footer', true)