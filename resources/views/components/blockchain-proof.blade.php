@use('Illuminate\Support\Str')

@props([
    'state',
    'beta' => false,
    'network' => null,
    'hash' => null,
    'url' => null,
    'title' => 'Blockchain proof',
    'titleId' => 'document-blockchain-proof-title',
    'headingLevel' => 4,
])

@php
    $isConfirmed = $state === 'confirmed';
    $heading = (int) $headingLevel === 3 ? 'h3' : 'h4';
    $networkLabel = match ($network) {
        'mainnet' => 'Ethereum Mainnet',
        'sepolia' => 'Sepolia Testnet',
        null, '' => null,
        default => Str::headline($network),
    };
    $shortHash = $hash && Str::length($hash) > 20
        ? Str::substr($hash, 0, 10).'…'.Str::substr($hash, -8)
        : $hash;
    $statusLabel = match ($state) {
        'confirmed' => 'Confirmed on blockchain',
        'failed', 'revoked' => 'Blockchain confirmation unavailable',
        'unavailable' => 'Record unavailable',
        default => 'Awaiting blockchain confirmation',
    };
    $explorerLabel = $network === 'sepolia' ? 'View on Sepolia Etherscan' : 'View transaction on explorer';
@endphp

<section aria-labelledby="{{ $titleId }}"
    {{ $attributes->class('@container space-y-3 rounded-md border border-slate-200 bg-white p-3 text-sm text-slate-600 sm:p-4 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300') }}>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <{{ $heading }} id="{{ $titleId }}" class="font-semibold text-(--blue-900) dark:text-(--off-white)">
            {{ $title }}
        </{{ $heading }}>
        <x-tables.badge status :variant="$isConfirmed ? 'success' : ($state === 'unavailable' ? 'neutral' : 'warning')" class="normal-case!">
            {{ $statusLabel }}
        </x-tables.badge>
    </div>

    @if ($networkLabel || $hash)
        <dl class="grid gap-2 text-xs @min-[320px]:grid-cols-2">
            @if ($networkLabel)
                <div class="min-w-0">
                    <dt class="font-medium text-slate-500 dark:text-slate-400">Network</dt>
                    <dd class="mt-0.5 text-slate-800 dark:text-slate-100">{{ $networkLabel }}</dd>
                </div>
            @endif
            @if ($hash)
                <div class="min-w-0">
                    <dt class="font-medium text-slate-500 dark:text-slate-400">Issuance transaction</dt>
                    <dd class="mt-0.5">
                        <code title="{{ $hash }}" class="block truncate font-mono text-slate-800 dark:text-slate-100">{{ $shortHash }}</code>
                    </dd>
                </div>
            @endif
        </dl>
    @endif

    @if ($url || $isConfirmed)
        <div class="flex flex-col gap-3 border-t border-slate-200 pt-3 @min-[360px]:flex-row @min-[360px]:items-center @min-[360px]:justify-between dark:border-slate-700">
            @if ($isConfirmed)
                <p class="text-xs">This transaction records issuance. Check the permit’s current status separately.</p>
            @endif
            @if ($url)
                <a href="{{ $url }}" target="_blank" rel="noopener noreferrer"
                    class="inline-flex min-h-11 w-full shrink-0 items-center justify-center rounded-lg bg-(--blue-850) px-4 text-center text-xs font-semibold text-(--celadon-500) transition hover:bg-(--blue-800) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--blue-500) @min-[360px]:ml-auto @min-[360px]:w-auto dark:bg-(--celadon-500) dark:text-(--blue-900) dark:hover:bg-(--celadon-600)">
                    {{ $explorerLabel }}
                    <span class="sr-only">(opens in a new tab)</span>
                </a>
            @else
                <p class="text-xs italic">Transaction link unavailable</p>
            @endif
        </div>
    @endif
    @if ($beta)
        <p class="mt-2 text-xs leading-5">Ethereum Sepolia is a test network. Verification compares a digital fingerprint of the original PDF to detect changes. The PDF and personal details stay off the blockchain. Confirmation does not make a beta document official.</p>
    @endif
</section>
