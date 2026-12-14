@use('App\Models\ServiceRequest')

@php
    $statuses = [
        'pending' => 'warning',
        'resubmission_required' => 'warning',
        'processing' => 'info',
        'approved' => 'success',
        'rejected' => 'danger',
        'cancelled' => 'neutral',
    ];
@endphp

<x-tables.card :paginator="$applications" :searchable="false" :per-page-options="[]">
    <x-tables.table :heads="['Reference','Service','Date Submitted','Status',['label'=>'Actions','align'=>'center']]"
        :empty="$applications->isEmpty()" message="No applications yet. Submit a barangay service request to start tracking its progress here.">
        @foreach ($applications as $application)
            @php
                $directOwner = $application->user_id === auth()->id();
                $hasTicket = $directOwner && (bool) $application->ticket;
                $canPrint = $application->canPrint();
                $canCancel = $directOwner && $application->isCancellable();
            @endphp
            <x-tables.row :reference="$application->reference_number" :person="$application->applicant_name" :note="$application->purpose">
                <td data-reference class="whitespace-nowrap font-semibold text-slate-900 dark:text-slate-100">{{ $application->reference_number }}</td>
                <td data-title class="text-slate-600 dark:text-slate-300">
                    {{ $application->serviceTitle() }}
                    @if ($application->latestPayment)
                        <a class="block text-xs font-semibold text-blue-700 underline dark:text-blue-300"
                            href="{{ route('citizen.applications.show', $application) }}#payment">
                            Payment · {{ $application->latestPayment->status->name }}
                        </a>
                    @endif
                    @if ($application->isReissue())
                        <x-tables.badge variant="info">Reissue</x-tables.badge>
                    @endif
                </td>
                <x-tables.detail data-date label="Date submitted" class="whitespace-nowrap text-slate-600 dark:text-slate-300">
                    {{ $application->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                </x-tables.detail>
                <td data-side="right">
                    <x-tables.badge status :variant="$statuses[$application->status] ?? 'neutral'">
                        {{ str_replace('_', ' ', $application->status) }}
                    </x-tables.badge>
                </td>
                <x-tables.detail side="full" class="text-center">
                    <div class="flex flex-wrap items-start justify-center gap-2">
                        @if ($directOwner && $application->status === ServiceRequest::RESUBMISSION_REQUIRED)
                            <x-tables.action label="Resubmit" icon="pencil" :href="route('citizen.resubmissions.edit', $application)" />
                        @endif
                        <x-tables.action label="Review" icon="file-search" :href="route('citizen.applications.show', $application)" />
                        @if ($hasTicket)
                            <x-tables.action label="Messages" icon="message" :href="route('citizen.tickets.show', $application)" />
                        @endif
                        @if ($canPrint)
                            <x-tables.action :label="'Download PDF (' . $application->printsRemaining() . ' remaining)'" icon="download"
                                :data-beta-download="str_starts_with((string) $application->permit_number, \App\Models\IssuedDocument::BETA_PREFIX) ? 'true' : null"
                                :action="route('citizen.applications.print', $application)">Download PDF</x-tables.action>
                        @endif
                        @if ($canCancel)
                            <x-tables.action label="Cancel Application" icon="x" variant="danger"
                                data-cancel-open data-id="{{ $application->id }}" data-ref="{{ $application->reference_number }}"
                                data-action="{{ route('citizen.applications.cancel', $application) }}" />
                        @endif
                    </div>
                </x-tables.detail>
            </x-tables.row>
        @endforeach
    </x-tables.table>
</x-tables.card>
