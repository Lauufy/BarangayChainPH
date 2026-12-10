@php
    $applicationBadge = fn(string $status) => match ($status) {
        'approved' => ['success', 'Approved'],
        'rejected' => ['danger', 'Rejected'],
        'resubmission_required' => ['warning', 'Corrections required'],
        'processing' => ['info', 'Processing'],
        'cancelled' => ['neutral', 'Cancelled'],
        default => ['warning', 'Pending'],
    };
@endphp

<div class="flex flex-wrap items-center justify-between gap-3 p-3">
    <div class="ml-2">
        <h2 class="flex items-center gap-2 text-lg font-bold">
            Recent Applications
            <span class="bg-(--blue-700)/10 rounded-full px-2 py-0.5 text-xs font-semibold dark:bg-white/10">{{ $recentRequests->count() }}</span>
        </h2>
        <p class="text-current/70 mt-1 text-xs">Open an application to see its status and details.</p>
    </div>
    @if ($recentRequests->isNotEmpty())
        <div class="border-(--blue-700)/25 inline-flex overflow-hidden rounded-lg border text-sm font-semibold dark:border-white/20 m-3 p-1 gap-1" role="group" aria-label="Filter applications">
            <button type="button" data-app-tab="all" aria-pressed="true" class="bg-(--blue-700) text-(--off-white) dark:bg-(--celadon-500) dark:text-(--blue-850) px-4 py-1 rounded-lg">All</button>
            <button type="button" data-app-tab="approved" aria-pressed="false" class="hover:bg-(--blue-700)/10 px-4 py-1 dark:hover:bg-white/10 rounded-lg">Approved</button>
        </div>
    @endif
</div>

@if ($recentRequests->isNotEmpty())
    <label for="app-search" class="sr-only">Search applications</label>
    <input id="app-search" type="search" autocomplete="off" placeholder="Filter by document name or reference number..."
        class="border-(--blue-700)/10 w-full border-y bg-transparent px-5 py-3 text-sm dark:border-white/10">
@endif

<div id="app-table" class="mt-2 h-0 min-h-80 flex-1 overflow-y-auto overscroll-contain px-3 pb-3">
    <x-tables.table :heads="['Reference','Document','Status','Submitted',['label'=>'Actions','align'=>'center']]"
        :empty="$recentRequests->isEmpty()"
        :message="$recentRequests->isEmpty() ? 'No applications yet. Request a document to get started.' : 'No matching applications.'"
        :hint="$recentRequests->isEmpty() ? '' : 'Try changing your search or filters.'">
        @foreach ($recentRequests as $application)
            @php [$variant, $label] = $applicationBadge($application->status); @endphp
            <x-tables.row :reference="$application->reference_number" :person="$application->applicant_name" :note="$application->purpose">
                <td data-reference class="whitespace-nowrap font-semibold text-slate-900 dark:text-slate-100">{{ $application->reference_number }}</td>
                <td data-title class="text-slate-600 dark:text-slate-300">{{ $application->serviceTitle() }}</td>
                <td data-status="{{ $application->status }}"><x-tables.badge status :variant="$variant">{{ $label }}</x-tables.badge></td>
                <td data-date class="whitespace-nowrap text-slate-600 dark:text-slate-300">{{ $application->created_at->format('M j, Y') }}</td>
                <td data-side="full" class="text-center"><x-tables.action label="View" icon="file-search" :href="route('citizen.applications.show', $application)" /></td>
            </x-tables.row>
        @endforeach
    </x-tables.table>
</div>
