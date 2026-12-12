@php
    $previewAlt = collect([$application->serviceTitle(), $permit?->document_number])
        ->filter()
        ->implode(', ');

    $buttonClasses = 'inline-flex min-h-11 items-center rounded-lg bg-(--blue-850) font-semibold text-(--celadon-500) hover:bg-(--blue-800) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--blue-500)';
    $panelClasses = 'rounded-sm border border-slate-200 bg-white text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300';
@endphp

<article aria-labelledby="document-request-title" class="m-2 rounded-lg sm:m-4"
    @if ($pdfReady)
        data-download-url="{{ route('citizen.applications.print', $application) }}"
        data-document-uuid="{{ $permit?->document_uuid }}"
        data-downloads-remaining="{{ $application->printsRemaining() }}"
    @endif>

    {{-- Header --}}
    <header class="{{ $panelClasses }} mx-0 mb-2 flex items-center justify-between p-2 sm:mx-2.5 sm:p-4">
        <div class="min-w-0 wrap-anywhere">
            <p class="text-[10px] sm:text-xs">
                Request ID &middot; {{ $application->reference_number }}
            </p>
            <h3 id="document-request-title"
                class="text-xs leading-tight font-bold uppercase text-(--blue-900) sm:text-base dark:text-(--off-white)">
                {{ $application->serviceTitle() }}
            </h3>
            @if ($permit)
                <p class="text-[10px] sm:text-xs">{{ $permit->document_number }}</p>
            @endif
        </div>

        <a href="{{ route('citizen.applications.show', $application) }}"
            class="{{ $buttonClasses }} shrink-0 px-3 text-[10px] sm:px-5 sm:text-xs dark:bg-(--blue-800) dark:hover:bg-(--blue-700)">
            View Request
        </a>
    </header>

    <div class="space-y-3 px-0 pb-3 sm:px-3">
        @if ($showReissue)
            <div class="flex flex-wrap items-center gap-3">
                <x-form.button color="blue" aria-haspopup="dialog"
                    :disabled="$reissueStatus !== null" :aria-describedby="$reissueStatus ? 'document-reissue-status' : null"
                    :data-modal-open="$reissueStatus === null ? 'citizen-document-reissue' : null"
                    :data-reissue-url="$reissueStatus === null ? route('citizen.documents.reissue', $permit) : null"
                    :data-reissue-name="$application->serviceTitle()" :data-reissue-reference="$application->reference_number"
                    :data-reissue-number="$permit->document_number"
                    :data-reissue-issued="$permit->issued_at?->timezone('Asia/Manila')->format('F j, Y')"
                    :data-reissue-expiry="$permit->expires_at?->timezone('Asia/Manila')->format('F j, Y')"
                    :data-reissue-contact="$reissueContact" :data-reissue-address="$reissueAddress"
                    :data-reissue-purposes="json_encode($reissuePurposes)">
                    Request Reissue
                </x-form.button>
                @if ($reissueStatus)
                    <p id="document-reissue-status" class="text-sm">{{ $reissueStatus }}</p>
                @endif
            </div>
        @endif

        {{-- Preview --}}
        @if ($pages !== [])
            <div role="group" aria-label="Digital permit preview" class="space-y-2 rounded-sm border border-slate-200">
                @foreach ($pages as $page)
                    <img src="data:image/png;base64,{{ $page }}"
                        alt="{{ $previewAlt }}, page {{ $loop->iteration }} of {{ $loop->count }}"
                        class="block h-auto w-full bg-white">
                @endforeach
            </div>
        @else
            <p class="px-1 py-4 text-sm text-slate-600 dark:text-slate-300">
                @if ($replacement)
                    Replaced by document {{ $replacement->document_number }}.
                @elseif (! $permit)
                    Awaiting document clearance. The digital permit will appear here once it is confirmed.
                @elseif ($pdfReady)
                    The preview is unavailable. Use Download below if you have downloads remaining.
                @else
                    The PDF is unavailable. Please contact the barangay office for assistance.
                @endif
            </p>
        @endif

        @unless ($replacement)
            <x-blockchain-proof :state="$issuanceState" :network="$issuanceNetwork" :hash="$issuanceHash" :url="$issuanceUrl" />
        @endunless
    </div>
</article>
