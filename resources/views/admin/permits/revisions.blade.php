@if ($application->revisions->isNotEmpty())
    <section class="{{ $cardClass }} space-y-5">
        <div class="flex items-center justify-between gap-3">
            <h2 class="{{ $titleClass }}">Resubmission history</h2>
            <span class="rounded-md border border-slate-200 px-2 py-0.5 text-xs font-medium tabular-nums text-slate-500 dark:border-slate-700 dark:text-slate-400">
                {{ $application->revisions->count() }}
            </span>
        </div>

        @foreach ($application->revisions as $revision)
            <article class="overflow-hidden rounded-md border border-slate-200 dark:border-slate-700">

                {{-- Revision header --}}
                <header class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 border-b border-slate-200 bg-slate-50 px-4 py-3 dark:border-slate-700 dark:bg-slate-800/40">
                    <div class="min-w-0">
                        <h3 class="font-semibold text-slate-900 dark:text-slate-100">
                            {{ $revision->submitted_at ? 'Corrections submitted' : 'Awaiting corrections' }}
                        </h3>
                        <dl class="mt-1 space-y-0.5 {{ $hintClass }}">
                            <div class="flex gap-1.5">
                                <dt class="shrink-0">Requested by</dt>
                                <dd class="font-medium text-slate-700 dark:text-slate-300">{{ $revision->reviewer_name }}</dd>
                                <dd>· {{ $revision->created_at->format('M j, Y g:i A') }}</dd>
                            </div>
                            @if ($revision->submitted_at)
                                <div class="flex gap-1.5">
                                    <dt class="shrink-0">Submitted by</dt>
                                    <dd class="font-medium text-slate-700 dark:text-slate-300">{{ $application->user?->name ?? $application->submitter?->name ?? 'Assisted by staff' }}</dd>
                                    <dd>· {{ $revision->submitted_at->format('M j, Y g:i A') }}</dd>
                                </div>
                            @endif
                        </dl>
                    </div>

                    <span @class([
                        'inline-flex shrink-0 items-center gap-1.5 rounded-md px-2 py-1 text-xs font-semibold',
                        'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' => $revision->submitted_at,
                        'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300' => !$revision->submitted_at,
                    ])>
                        <span @class([
                            'size-1.5 rounded-full',
                            'bg-emerald-500' => $revision->submitted_at,
                            'bg-amber-500' => !$revision->submitted_at,
                        ])></span>
                        {{ $revision->submitted_at ? 'Submitted' : 'Pending' }}
                    </span>
                </header>

                <div class="space-y-4 p-4">
                    {{-- Message from the reviewer --}}
                    @if ($revision->message)
                        <p class="whitespace-pre-line border-l-2 border-slate-300 pl-3 text-sm text-slate-700 dark:border-slate-600 dark:text-slate-300">{{ $revision->message }}</p>
                    @endif

                    {{-- Corrected fields --}}
                    <div class="space-y-3">
                        @foreach ($revision->items as $item)
                            @php $changed = $revision->submitted_at && ($item['new'] ?? null) !== ($item['old'] ?? null); @endphp

                            <div class="rounded-md border border-slate-200 p-3 text-sm dark:border-slate-700">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $item['label'] }}</p>
                                        <p class="mt-0.5 whitespace-pre-line text-slate-500 dark:text-slate-400">{{ $item['note'] }}</p>
                                    </div>
                                    @if ($changed)
                                        <span class="shrink-0 rounded-sm bg-blue-50 px-1.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-blue-700 dark:bg-blue-500/10 dark:text-blue-300">Changed</span>
                                    @endif
                                </div>

                                <div class="mt-3 grid items-stretch gap-2 sm:grid-cols-[1fr_auto_1fr]">
                                    {{-- Previous --}}
                                    <div class="wrap-break-word rounded-md bg-slate-100 px-3 py-2 dark:bg-slate-800">
                                        <span class="block text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Previous</span>
                                        <span class="mt-0.5 block text-slate-800 dark:text-slate-100">{{ $item['old'] ?? 'Not provided' }}</span>
                                        @isset($item['old_hash'])
                                            <small class="mt-1 block font-mono text-[11px] text-slate-500 dark:text-slate-400">Fingerprint {{ substr($item['old_hash'], 0, 12) }}</small>
                                        @endisset
                                    </div>

                                    <span class="hidden place-items-center text-slate-400 sm:grid" aria-hidden="true">
                                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14m-6-6 6 6-6 6" /></svg>
                                    </span>

                                    {{-- Resubmitted --}}
                                    @if ($revision->submitted_at)
                                        <div class="wrap-break-word rounded-md bg-emerald-50 px-3 py-2 dark:bg-emerald-500/10">
                                            <span class="block text-[11px] font-semibold uppercase tracking-wide text-emerald-700 dark:text-emerald-300">Resubmitted</span>
                                            <span class="mt-0.5 block text-emerald-950 dark:text-emerald-100">{{ $item['new'] ?? 'Not provided' }}</span>
                                            @isset($item['new_hash'])
                                                <small class="mt-1 block font-mono text-[11px] text-emerald-700 dark:text-emerald-300">Fingerprint {{ substr($item['new_hash'], 0, 12) }}</small>
                                            @endisset
                                        </div>
                                    @else
                                        <div class="grid place-items-center rounded-md border border-dashed border-slate-300 px-3 py-2 text-xs text-slate-400 dark:border-slate-700 dark:text-slate-500">
                                            Waiting for the citizen
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </article>
        @endforeach
    </section>
@endif
