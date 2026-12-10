<article aria-labelledby="document-request-title" class="m-2 rounded-lg bg-slate-50 sm:m-4 sm:mx-5 dark:bg-slate-900"
    @if ($pdfReady) data-download-url="{{ route('citizen.applications.print', $application) }}"
        data-document-uuid="{{ $permit->document_uuid }}"
        data-downloads-remaining="{{ $application->printsRemaining() }}" @endif>
    <header
        class="sticky top-0 z-10 flex items-center justify-between gap-2 rounded-t-lg bg-slate-50 px-3 py-2 sm:gap-4 sm:px-4 dark:bg-slate-900">
        <div class="wrap-anywhere min-w-0">
            <p class="text-[10px] text-slate-600 sm:text-xs dark:text-slate-300">Request ID &middot;
                {{ $application->reference_number }}</p>
            <h3 id="document-request-title"
                class="text-(--blue-900) dark:text-(--off-white) text-xs font-bold uppercase leading-tight sm:text-base">
                {{ $application->serviceTitle() }}
            </h3>
            @if ($permit)
                <p class="text-[10px] text-slate-600 sm:text-xs dark:text-slate-300">{{ $permit->document_number }}</p>
            @endif
        </div>
        <a href="{{ route('citizen.applications.show', $application) }}"
            class="bg-(--blue-850) text-(--celadon-500) hover:bg-(--blue-800) focus-visible:outline-(--blue-500) dark:bg-(--blue-800) dark:hover:bg-(--blue-700) inline-flex min-h-11 shrink-0 items-center rounded-lg px-3 text-[10px] font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 sm:px-5 sm:text-xs">
            View Request
        </a>
    </header>

    <div class="px-2 pb-2 sm:px-3 sm:pb-3">
        @if ($pages !== [])
            <div aria-label="Digital permit preview" role="group" class="space-y-2">
                @foreach ($pages as $page)
                    <img src="data:image/png;base64,{{ $page }}"
                        alt="{{ $application->serviceTitle() }}, {{ $permit->document_number }}, page {{ $loop->iteration }} of {{ $loop->count }}"
                        class="block h-auto w-full bg-white">
                @endforeach
            </div>
        @elseif ($permit)
            <p class="px-1 py-4 text-sm text-slate-600 dark:text-slate-300">
                @if ($pdfReady)
                    The preview is unavailable. Use Download below if you have downloads remaining.
                @else
                    The PDF is unavailable. Please contact the barangay office for assistance.
                @endif
            </p>
        @else
            <p class="px-1 py-4 text-sm text-slate-600 dark:text-slate-300">
                Awaiting document clearance. The digital permit will appear here once it is confirmed.
            </p>
        @endif
    </div>
</article>
