@use('Illuminate\Support\Str')

@php
    $isConfirmed = $issuanceState === 'confirmed';

    $networkLabel = match ($issuanceNetwork) {
        'mainnet' => 'Ethereum Mainnet',
        'sepolia' => 'Sepolia Testnet',
        null, '' => null,
        default => Str::headline($issuanceNetwork),
    };

    $shortHash = $issuanceHash && Str::length($issuanceHash) > 20
        ? Str::substr($issuanceHash, 0, 10) . '…' . Str::substr($issuanceHash, -8)
        : $issuanceHash;

    $statusLabel = match ($issuanceState) {
        'confirmed' => 'Confirmed on blockchain',
        'failed', 'revoked' => 'Blockchain confirmation unavailable',
        default => 'Awaiting blockchain confirmation',
    };

    $explorerLabel = $issuanceNetwork === 'sepolia'
        ? 'View on Sepolia Etherscan'
        : 'View transaction on explorer';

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
                @if (! $permit)
                    Awaiting document clearance. The digital permit will appear here once it is confirmed.
                @elseif ($pdfReady)
                    The preview is unavailable. Use Download below if you have downloads remaining.
                @else
                    The PDF is unavailable. Please contact the barangay office for assistance.
                @endif
            </p>
        @endif

        {{-- Blockchain proof --}}
        <section aria-labelledby="document-blockchain-proof-title"
            class="{{ $panelClasses }} space-y-3 p-3 text-sm sm:p-4">

            <div class="flex flex-col items-start gap-2 sm:flex-row sm:items-center sm:justify-between">
                <h4 id="document-blockchain-proof-title" class="font-semibold text-(--blue-900) dark:text-(--off-white)">
                    Blockchain proof
                </h4>
                <x-tables.badge status :variant="$isConfirmed ? 'success' : 'warning'" class="normal-case!">
                    {{ $statusLabel }}
                </x-tables.badge>
            </div>

            @if ($networkLabel || $issuanceHash)
                <dl class="grid gap-2 text-xs sm:grid-cols-2">
                    @if ($networkLabel)
                        <div class="min-w-0">
                            <dt class="font-medium text-slate-500 dark:text-slate-400">Network</dt>
                            <dd class="mt-0.5 text-slate-800 dark:text-slate-100">{{ $networkLabel }}</dd>
                        </div>
                    @endif

                    @if ($issuanceHash)
                        <div class="min-w-0">
                            <dt class="font-medium text-slate-500 dark:text-slate-400">Issuance transaction</dt>
                            <dd class="mt-0.5">
                                <code title="{{ $issuanceHash }}"
                                    class="block truncate font-mono text-slate-800 dark:text-slate-100">{{ $shortHash }}</code>
                            </dd>
                        </div>
                    @endif
                </dl>
            @endif

            @if ($issuanceUrl || $isConfirmed)
                <div class="flex flex-col gap-2 border-t border-slate-200 pt-3 sm:flex-row sm:items-center sm:justify-between dark:border-slate-700">
                    @if ($isConfirmed)
                        <p class="text-xs">This transaction records issuance. Check the permit’s current status separately.</p>
                    @endif

                    @if ($issuanceUrl)
                        <a href="{{ $issuanceUrl }}" target="_blank" rel="noopener noreferrer"
                            class="{{ $buttonClasses }} w-full shrink-0 justify-center gap-2 px-4 text-xs transition sm:w-auto dark:bg-(--celadon-500) dark:text-(--blue-900) dark:hover:bg-(--celadon-600)">
                            {{ $explorerLabel }}
                            <span class="sr-only">(opens in a new tab)</span>
                        </a>
                    @else
                        <p class="text-xs italic">Transaction link unavailable</p>
                    @endif
                </div>
            @endif
        </section>
    </div>
</article>