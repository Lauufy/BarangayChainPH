@extends('layouts.admin')

@section('title', 'Document Records')

@section('content')
    <div class="admin-module space-y-5">
        {{-- Explain the review queue and summarize the number of authentication records. --}}
        <x-admin.page-header title="Document Records"
            text="Review document verification records and authentication results." />

        @if ($fullPage)
            @isset($statsData)
                @include('admin.document-authentication.partials.stats', $statsData)
            @endisset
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
                :url="route('admin.document-authentication.sections.table', request()->except('document'))"
                :fallback-url="route('admin.document-authentication.index', array_merge(request()->query(), ['full' => 1]))"
                trigger="load"
                skeleton="table"
                :rows="10"
                :cols="5"
                scope="document-authentication"
            />
        @endif

        @isset($selectedDocument)
            @php
                $permit = $selectedDocument->serviceRequest;
                $previewUrl = $canViewDocuments ? route('admin.document-authentication.show', $selectedDocument) : null;
                $releaseMethods = \App\Models\IssuedDocument::RELEASE_METHODS;
            @endphp
            <x-admin.modal id="document-preview" title="View Document" size="max-w-2xl" open trap-focus
                :close-on-backdrop="false">
                <article tabindex="-1" data-modal-autofocus class="space-y-3 p-3 focus:outline-none sm:p-5">
                    <x-partials.beta-notice :document="$selectedDocument" class="rounded-md" />
                    <header class="flex items-center justify-between gap-3 rounded-sm border border-slate-200 bg-white p-3 text-xs text-slate-600 sm:p-4 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300">
                        <div class="min-w-0 wrap-anywhere">
                            <p>Request ID &middot; {{ $permit->reference_number }}</p>
                            <h3 class="text-sm leading-tight font-bold uppercase text-(--blue-900) sm:text-base dark:text-(--off-white)">{{ $permit->serviceTitle() }}</h3>
                            <p>{{ $selectedDocument->document_number }} &middot; Version {{ $selectedDocument->version }}</p>
                            <p>{{ $permit->applicant_name }}</p>
                        </div>
                        @if ($canViewPermit)
                            <a href="{{ route('admin.permits.show', $permit) }}"
                                class="inline-flex min-h-11 shrink-0 items-center rounded-lg bg-(--blue-850) px-3 text-xs font-semibold text-(--celadon-500) hover:bg-(--blue-800) sm:px-5 dark:bg-(--blue-800) dark:hover:bg-(--blue-700)">View Request</a>
                        @endif
                    </header>

                    @if (! $permit->paymentCleared())
                        <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Payment required before preview, printing or release. Current status — {{ Str::headline($permit->payment_status) }}.</p>
                    @elseif ($pages !== [])
                        <div role="group" aria-label="Issued document preview" class="space-y-2 overflow-hidden rounded-sm border border-slate-200">
                            @foreach ($pages as $page)
                                <img src="data:image/png;base64,{{ $page }}" data-print-page
                                    alt="{{ $selectedDocument->document_number }}, page {{ $loop->iteration }} of {{ $loop->count }}"
                                    class="block h-auto w-full bg-white">
                            @endforeach
                        </div>
                    @elseif ($canPreview)
                        <p class="rounded-sm border border-slate-200 p-3 text-sm dark:border-slate-700">
                            The inline preview is unavailable.
                            @if ($previewUrl)
                                <a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="font-semibold underline underline-offset-2">Open PDF</a>
                            @endif
                        </p>
                    @endif

                    <section class="space-y-3 rounded-lg border border-slate-200 p-3 sm:p-4 dark:border-slate-700" aria-labelledby="physical-release-title">
                        <h3 id="physical-release-title" class="text-sm font-semibold">{{ $selectedDocument->isBeta() ? 'Simulated release' : 'Physical document release' }}</h3>
                        @if ($canRecordRelease)
                            <form method="POST" action="{{ route('admin.permits.release', $permit) }}" data-record-release
                                class="flex flex-wrap items-start gap-2">
                                @csrf
                                <input type="hidden" name="document_id" value="{{ $selectedDocument->id }}">
                                @if ($selectedDocument->isBeta())
                                    <input type="hidden" name="beta_acknowledged" value="">
                                    @error('beta_acknowledged')
                                        <p role="alert" class="w-full text-sm text-rose-700 dark:text-rose-300">{{ $message }}</p>
                                    @enderror
                                @endif
                                <div class="w-full sm:max-w-xs">
                                    <x-form.input name="release_method" label="Released to" type="select"
                                        :value="old('release_method', 'resident_pickup')" :options="$releaseMethods" required light />
                                </div>
                                <x-form.button type="submit" loadingText="Recording release..." color="blue" class="w-full sm:w-auto">
                                    {{ $selectedDocument->isBeta() ? 'Simulate release' : 'Record release' }}
                                </x-form.button>
                            </form>
                        @endif

                        <div class="border-t border-slate-200 pt-3 dark:border-slate-700">
                            <h4 class="text-sm font-semibold">{{ $selectedDocument->isBeta() ? 'Simulation record' : 'Release record' }}</h4>
                            @if ($selectedDocument->released_at)
                                <dl class="mt-2 grid gap-2 text-sm sm:grid-cols-3">
                                    <div>
                                        <dt class="text-slate-600 dark:text-slate-300">Released to</dt>
                                        <dd>{{ $releaseMethods[$selectedDocument->release_method] ?? 'Method unavailable' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-600 dark:text-slate-300">Recorded by</dt>
                                        <dd>{{ $selectedDocument->releaser?->name ?? 'Staff account unavailable' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-600 dark:text-slate-300">Released at (Manila time)</dt>
                                        <dd>{{ $selectedDocument->released_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</dd>
                                    </div>
                                </dl>
                            @elseif ($selectedDocument->revoked_at)
                                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">No release was recorded for this replaced version.</p>
                            @else
                                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">No release has been recorded for this version.</p>
                            @endif
                        </div>
                    </section>
                </article>

                <x-slot:footer>
                    <p id="document-print-error" role="alert" class="mb-2 text-sm text-rose-700 dark:text-rose-300" hidden></p>
                    <div class="flex items-center justify-end gap-2 sm:gap-3">
                        <x-form.button color="red" data-modal-close
                            class="min-h-11 min-w-18 shrink-0 border border-rose-500 bg-transparent! px-3! py-2! text-xs! text-rose-700! hover:bg-rose-50! sm:min-w-24 dark:text-rose-300! dark:hover:bg-rose-950!">Cancel</x-form.button>
                        @if ($canPrintSelected)
                            <form action="{{ route('admin.permits.print', $permit) }}" method="POST" data-record-print>
                                @if ($selectedDocument->isBeta()) <input type="hidden" name="beta_acknowledged" value=""> @endif
                                @csrf
                                <input type="hidden" name="document_uuid" value="{{ $selectedDocument->document_uuid }}">
                                <x-form.button type="submit" loading-text="Preparing print…" color="blue"
                                    class="min-h-11 min-w-18 px-3! py-2! text-xs! sm:min-w-24">
                                    <span data-print-label>Print</span>
                                    <span data-print-progress class="inline-flex items-center gap-2" hidden><x-loading-indicator /> Preparing print…</span>
                                </x-form.button>
                            </form>
                        @endif
                    </div>
                </x-slot:footer>
            </x-admin.modal>
        @endisset
    </div>

    @isset($selectedDocument)
        <script nonce="{{ app('csp-nonce') }}">
            (() => {
                const confirmedForms = new WeakSet();
                const confirmingForms = new WeakSet();
                const modal = document.getElementById('document-preview');
                const scriptNonce = document.currentScript.nonce;

                @if ($canViewDocuments)
                    const closeObserver = new MutationObserver(() => {
                        if (!modal.classList.contains('hidden')) return;
                        const url = new URL(window.location.href);
                        url.searchParams.delete('document');
                        history.replaceState(history.state, '', url);
                        closeObserver.disconnect();
                    });
                    closeObserver.observe(modal, { attributes: true, attributeFilter: ['class'] });
                @endif

                async function printDocument(form) {
                    const button = form.querySelector('button[type="submit"]');
                    const error = document.getElementById('document-print-error');
                    const label = button.querySelector('[data-print-label]');
                    const progress = button.querySelector('[data-print-progress]');
                    if (button.disabled) return;

                    button.disabled = true;
                    error.hidden = true;
                    let popup;
                    let failure = 'The permit could not be prepared for printing. Check its status and try again.';
                    try {
                        const beta = form.elements.namedItem('beta_acknowledged');
                        if (!await tConfirmation({
                            title: beta ? 'Print this test record?' : 'Print this permit?',
                            text: 'Review the permit and choose your printer in the print dialog.',
                            confirmLabel: 'Print',
                        })) return;

                        popup = window.open('', '_blank');
                        if (!popup) {
                            error.textContent = 'Allow popups for this site, then try printing again.';
                            error.hidden = false;
                            return;
                        }
                        popup.opener = null;
                        popup.document.title = 'Print permit';
                        popup.document.body.textContent = 'Preparing permit…';
                        label.hidden = true;
                        progress.hidden = false;
                        button.setAttribute('aria-busy', 'true');

                        const data = new FormData(form);
                        if (beta) data.set('beta_acknowledged', '1');
                        const response = await fetch(form.action, {
                            method: 'POST',
                            body: data,
                            headers: { Accept: 'application/json' },
                        });
                        if (response.status === 412) {
                            failure = 'This permit version changed. Open the current document record to print it.';
                        } else if (response.status === 422) {
                            failure = 'Reopen this record and confirm the printing notice.';
                        }
                        if (!response.ok || response.headers.get('Content-Type') !== 'application/pdf') {
                            throw new Error('The permit could not be prepared for printing. Check its status and try again.');
                        }
                        if (popup.closed) return;

                        const pages = [...modal.querySelectorAll('[data-print-page]')];
                        if (pages.length === 0) {
                            const url = URL.createObjectURL(await response.blob());
                            popup.location.replace(url);
                            return;
                        }

                        const style = popup.document.createElement('style');
                        style.nonce = scriptNonce;
                        style.textContent = '@page { margin: 0; } body { margin: 0; } img { display: block; width: 100%; max-height: 100vh; object-fit: contain; break-inside: avoid; } img + img { break-before: page; }';
                        popup.document.head.append(style);
                        const printablePages = pages.map(page => {
                            const image = popup.document.createElement('img');
                            image.src = page.src;
                            image.alt = page.alt;
                            return image;
                        });
                        popup.document.body.replaceChildren(...printablePages);
                        await Promise.all(printablePages.map(image => image.decode()));
                        if (!popup.closed) {
                            popup.focus();
                            popup.setTimeout(() => popup.print(), 0);
                        }
                    } catch {
                        if (popup && !popup.closed) popup.close();
                        error.textContent = failure;
                        error.hidden = false;
                    } finally {
                        label.hidden = false;
                        progress.hidden = true;
                        button.disabled = false;
                        button.removeAttribute('aria-busy');
                        if (!modal.classList.contains('hidden') && (!popup || popup.closed)) button.focus();
                    }
                }

                document.addEventListener('submit', async event => {
                    const form = event.target;
                    if (form.matches('[data-record-print]')) {
                        event.preventDefault();
                        await printDocument(form);
                        return;
                    }
                    if (!form.matches('[data-record-release]') || confirmedForms.has(form)) return;
                    event.preventDefault();
                    if (confirmingForms.has(form)) return;

                    const button = form.querySelector('button[type="submit"]');
                    confirmingForms.add(form);
                    const beta = form.elements.namedItem('beta_acknowledged');
                    const confirmed = await tConfirmation({
                        title: beta ? 'Record simulated release?' : 'Record physical release?',
                        text: beta ? 'Confirm the simulated handover for this test record.' : 'Confirm that the printed permit is being handed to the resident or authorized representative.',
                        confirmLabel: beta ? 'Simulate release' : 'Record release',
                    });
                    confirmingForms.delete(form);
                    if (!confirmed) {
                        button.focus();
                        return;
                    }

                    confirmedForms.add(form);
                    if (beta) beta.value = '1';
                    form.requestSubmit(button);
                    if (beta) beta.value = '';
                    confirmedForms.delete(form);
                }, true);

            })();
        </script>
    @endisset
@endsection
