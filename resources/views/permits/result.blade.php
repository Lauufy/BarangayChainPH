@extends('layouts.permit-verification')

@section('title', 'Verification result')
@section('desktop-width', 'lg:max-w-5xl xl:max-w-6xl')

@section('content')

    @php
        // One colour set per status, used across the whole card
        $beta = $document?->isBeta() ?? false;
        $betaMatch = $beta && $status === 'valid';
        $tone = match ($betaMatch ? 'beta' : $status) {
            'valid' => [
                'card' => 'bg-emerald-50 dark:bg-emerald-950/40',
                'line' => 'border-emerald-200 dark:border-emerald-900',
                'icon' => 'bg-emerald-600',
                'title' => 'text-emerald-900 dark:text-emerald-200',
                'badge' => 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-900 dark:text-emerald-200 dark:border-emerald-800',
            ],
            'beta', 'expired', 'unavailable' => [
                'card' => 'bg-amber-50 dark:bg-amber-950/40',
                'line' => 'border-amber-200 dark:border-amber-900',
                'icon' => 'bg-amber-500',
                'title' => 'text-amber-900 dark:text-amber-200',
                'badge' => 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-900 dark:text-amber-200 dark:border-amber-800',
            ],
            default => [
                'card' => 'bg-red-50 dark:bg-red-950/40',
                'line' => 'border-red-200 dark:border-red-900',
                'icon' => 'bg-red-600',
                'title' => 'text-red-900 dark:text-red-200',
                'badge' => 'bg-red-100 text-red-800 border-red-200 dark:bg-red-900 dark:text-red-200 dark:border-red-800',
            ],
        };

        $message = $tone['line'].' mt-2.5 rounded border bg-white/80 px-2.5 py-2 text-xs leading-relaxed text-slate-700 sm:mt-3 sm:px-4 sm:py-2.5 sm:text-sm dark:bg-slate-900/60 dark:text-slate-200';

        $btn = 'inline-flex min-h-11 w-full items-center justify-center gap-2 rounded border px-5 py-2.5 text-center text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700 sm:w-auto sm:text-sm';
        $primary = $btn.' border-[#0f1f3d] bg-[#0f1f3d] text-white hover:border-[#17325c] hover:bg-[#17325c] dark:border-blue-700 dark:bg-blue-700 dark:hover:border-blue-600 dark:hover:bg-blue-600';
        $hasDetails = $details !== [];
    @endphp

    @if (in_array($status, ['valid', 'revoked', 'invalid', 'expired', 'unavailable']))
        <section aria-labelledby="permit-status"
            class="{{ $tone['card'] }} {{ $tone['line'] }} mb-4 overflow-hidden rounded-md border shadow-sm sm:mb-5 sm:rounded-lg">

            {{-- Status banner --}}
            <div class="{{ $tone['line'] }} border-b p-3 sm:p-6">
                <div class="flex items-start gap-2.5 sm:gap-3">
                    <span class="{{ $tone['icon'] }} grid size-8 shrink-0 place-items-center rounded text-white sm:size-10"
                        aria-hidden="true">
                        <svg class="size-4 sm:size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            @if ($status === 'valid')
                                <path d="m5 12 4 4L19 6" />
                            @else
                                <path d="M12 6v7m0 4h.01" />
                            @endif
                        </svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                            <h2 id="permit-status" class="{{ $tone['title'] }} text-base font-bold sm:text-xl">
                                {{ match ($status) {
                                    'valid' => $beta ? ($qr ? 'Beta record found' : 'Verified beta document') : 'Valid document',
                                    'revoked' => 'Permit Revoked',
                                    'invalid' => $qr ? 'Not valid' : 'File could not be authenticated',
                                    'expired' => 'Expired',
                                    'unavailable' => 'Cannot verify right now',
                                } }}
                            </h2>
                            <span
                                class="{{ $tone['badge'] }} rounded border px-2 py-0.5 text-[10px] font-semibold tracking-wide sm:px-2.5 sm:text-[11px]">{{ $betaMatch ? 'BETA' : strtoupper($status) }}</span>
                        </div>
                        @if ($status === 'revoked' && isset($document->revoked_at))
                            <p class="mt-0.5 text-xs font-medium text-red-900 sm:text-sm dark:text-red-200">
                                {{ 'Revoked on '.$document->revoked_at->format('F j, Y').'.' }}
                            </p>
                        @endif
                    </div>
                </div>

                @if ($beta)
                    <p class="{{ $message }}"><strong>For beta testing only. Not valid for official transactions.</strong>
                        @if (!$qr && $betaMatch)
                            The original PDF matches the Ethereum Sepolia testnet record.
                        @endif
                    </p>
                @endif
                @if (!$betaMatch && ($reason || $status !== 'expired' || isset($document->expires_at)))
                    <p class="{{ $message }}">
                        {{ $reason ??
                            match ($status) {
                                'valid' => $qr
                                    ? 'This permit matches an approved record in the barangay system.'
                                    : 'This PDF matches the current permit in the barangay and blockchain records.',
                                'revoked'
                                    => 'Do not accept this document as valid proof. This clearance was cancelled by the issuing office and is no longer active.',
                                'invalid' => 'The file could not be verified.',
                                'unavailable' => 'Blockchain confirmation is temporarily unavailable. Try again later.',
                                default => 'Expired on ' . $document->expires_at->format('F j, Y') . '.',
                            } }}
                    </p>
                @endif

                @if ($status === 'revoked' && $document?->replacement)
                    <p class="{{ $message }}">
                        This clearance has been replaced by a new document with reference number
                        <a class="break-all font-semibold underline"
                            href="{{ route('permits.verify.form', ['ref' => $document->replacement->document_uuid]) }}">{{ $document->replacement->service_request_id === $document->service_request_id ? $document->replacement->document_uuid : $document->replacement->document_number }}</a>.
                    </p>
                @endif

                @if ($qr && $hasDetails)
                    <p class="mt-3 text-xs text-slate-700 sm:text-sm dark:text-slate-300">
                        The QR scan checks the barangay database. Upload the original PDF to verify the file against the blockchain.
                    </p>
                @endif
            </div>

            {{-- Fields that differ --}}
            @if (!empty($differences))
                <div class="{{ $tone['line'] }} border-b p-3 sm:p-6">
                    <h3 class="text-xs font-semibold text-slate-900 sm:text-sm dark:text-white">Fields that differ</h3>
                    <ul class="mt-2 list-disc space-y-1 ps-5 text-xs text-slate-700 sm:text-sm dark:text-slate-200">
                        @foreach ($differences as $field)
                            <li class="wrap-break-word">{{ $field }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div @class(['grid lg:grid-cols-2' => $hasDetails])>
                <div class="min-w-0">
                    @if ($hasDetails)
                        <section aria-labelledby="document-details" class="p-3 sm:p-6">
                            <h3 id="document-details" class="mb-3 text-sm font-semibold text-slate-900 dark:text-white">Document details</h3>
                            <div class="grid grid-cols-2 gap-2.5 sm:gap-3">
                                @foreach ($details as $label => $value)
                                    <div @class(['min-w-0', 'col-span-full' => in_array($label, ['Document type', 'Permit number', 'Holder'])])>
                                        <x-form.input :name="'detail_'.\Illuminate\Support\Str::slug($label, '_')"
                                            :label="$label" :value="$value" :use-old="false"
                                            :hint="$status === 'revoked' && $label === 'Expires' ? 'Voided upon revocation' : null"
                                            light raised readonly class="h-12 text-xs! sm:text-sm! read-only:cursor-text!" />
                                    </div>
                                @endforeach
                            </div>
                        </section>

                        <div class="px-3 pb-3 sm:px-6 sm:pb-6">
                            <x-blockchain-proof title="Blockchain Viewer" title-id="blockchain-viewer" :heading-level="3"
                                :state="$blockchain ? 'confirmed' : 'unavailable'" :network="$blockchain['network'] ?? null"
                                :hash="$blockchain['hash'] ?? null" :url="$blockchain['url'] ?? null" />
                        </div>
                    @endif

                    {{-- Lifecycle: pass $timeline from the controller, or it falls back to the document's dates --}}
                    @if (!empty($timeline) || !empty($document->issued_at) || !empty($document->revoked_at))
                        <div class="{{ $tone['line'] }} border-t p-3 sm:p-6">
                            <h3
                                class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 sm:text-[11px] dark:text-slate-400">
                                Status lifecycle</h3>
                            <ol class="mt-2.5 grid grid-cols-1 gap-2 min-[460px]:grid-cols-2 sm:mt-3 sm:gap-3">
                                @foreach (!empty($timeline) ? $timeline : array_filter([!empty($document->issued_at) ? ['label' => 'Issued', 'at' => $document->issued_at, 'tone' => 'neutral'] : null, !empty($document->revoked_at) ? ['label' => 'Revoked by Office', 'at' => $document->revoked_at, 'tone' => 'danger'] : null]) as $event)
                                    <li
                                        class="{{ $tone['line'] }} flex items-start gap-2.5 rounded border bg-white/80 px-2.5 py-2 sm:gap-3 sm:rounded-md sm:px-3 sm:py-2.5 dark:bg-slate-900/60">
                                        <span
                                            class="{{ match ($event['tone'] ?? 'neutral') {
                                                'danger' => 'bg-red-500',
                                                'success' => 'bg-emerald-500',
                                                default => 'bg-slate-400',
                                            } }} mt-1.5 size-2 shrink-0 rounded-full sm:size-2.5"
                                            aria-hidden="true"></span>
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold text-slate-900 sm:text-sm dark:text-white">
                                                {{ $event['label'] }}</p>
                                            @if (!empty($event['at']))
                                                <p
                                                    class="mt-0.5 font-mono text-[11px] text-slate-500 sm:text-xs dark:text-slate-400">
                                                    {{ $event['at'] instanceof \DateTimeInterface ? $event['at']->format('M j, Y • h:i A') : $event['at'] }}
                                                </p>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @endif
                </div>

                @if ($hasDetails)
                    <section aria-labelledby="document-preview"
                        class="{{ $tone['line'] }} min-w-0 border-t bg-white/60 p-3 sm:p-6 lg:border-t-0 lg:border-s dark:bg-slate-950/40">
                        <h3 id="document-preview" class="mb-3 text-sm font-semibold text-slate-900 dark:text-white">Document preview</h3>
                        @if ($qr)
                            @if ($redactedPreview !== null)
                                <figure class="relative mb-3 overflow-hidden rounded border border-slate-200 bg-white shadow-sm dark:border-slate-700">
                                    <img src="data:image/png;base64,{{ $redactedPreview }}" alt="Issued document with the personal details covered"
                                        decoding="async" class="block h-auto w-full">
                                    <figcaption class="absolute inset-x-3 top-1/2 -translate-y-1/2 text-center text-sm font-semibold text-slate-600">
                                        Personal details hidden
                                    </figcaption>
                                </figure>
                            @endif
                            <div class="{{ $tone['line'] }} space-y-3 rounded border bg-white/80 p-3 sm:p-4 dark:bg-slate-900/60">
                                @if ($redactedPreview === null)
                                    <p class="text-sm text-slate-700 dark:text-slate-200">A redacted preview is unavailable. Upload the original PDF to preview it after verification.</p>
                                @endif
                                <a href="{{ route('permits.verify.form', ['ref' => $reference, 'upload' => 1]) }}" class="{{ $primary }} print:hidden">
                                    Upload original PDF for blockchain check
                                </a>
                            </div>
                        @else
                            @forelse ($previewPages as $page)
                                <img src="data:image/png;base64,{{ $page }}" alt="Verified document, page {{ $loop->iteration }} of {{ $loop->count }}"
                                    @if (!$loop->first) loading="lazy" @endif decoding="async"
                                    class="mb-3 block h-auto w-full rounded border border-slate-200 bg-white shadow-sm last:mb-0 dark:border-slate-700">
                            @empty
                                <p class="{{ $message }}">The preview is temporarily unavailable. You can view the original PDF on your device.</p>
                            @endforelse
                        @endif
                    </section>
                @endif
            </div>
            @if ($hasDetails)
                <footer class="{{ $tone['line'] }} border-t px-3 py-3 text-center text-xs text-slate-600 sm:px-6 dark:text-slate-300">
                    Issued at <strong>BarangayChain PH</strong>{{ $beta ? ' for beta testing only.' : ', the official website of ' . $barangayName . '.' }}
                </footer>
            @endif
        </section>
    @endif

    @if (!$qr || !$hasDetails)
        <div class="flex justify-end print:hidden">
            <a href="{{ route('permits.verify.form') }}" class="{{ $primary }}">
                Verify another permit
            </a>
        </div>
    @endif
@endsection
