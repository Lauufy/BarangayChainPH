@extends('layouts.citizen')

@section('title', 'My Documents')

@section('content')
    <div class="space-y-6">
        {{-- Header --}}
        <header class="border-(--gray-200) dark:border-(--gray-700) space-y-2 border-b pb-4">
            <h1 class="text-(--blue-900) dark:text-(--blue-300) text-2xl font-bold tracking-tight sm:text-3xl">My documents
            </h1>
            <p class="text-(--gray-600) dark:text-(--gray-300) mt-1 text-sm">View barangay documents issued to you and their
                verification details.</p>

        </header>

        <x-tables.card :searchable="false" :per-page-options="[]">
            <x-tables.table :heads="['Reference', 'Document', 'Approved', ['label' => 'Actions', 'align' => 'center']]" :empty="$documents->isEmpty()"
                message="No documents to show. Approved documents will appear here once your service request has been reviewed.">
                @foreach ($documents as $document)
                    <x-tables.row :reference="$document->reference_number" :person="$document->applicant_name" :note="$document->purpose">
                        <td data-reference class="whitespace-nowrap font-semibold text-slate-900 dark:text-slate-100">
                            {{ $document->reference_number }}
                        </td>
                        <td data-title class="text-slate-600 dark:text-slate-300">{{ $document->serviceTitle() }}</td>

                        <x-tables.detail data-date label="Approved"
                            class="whitespace-nowrap text-slate-600 dark:text-slate-300">
                            {{ $document->updated_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                        </x-tables.detail>

                        <x-tables.detail side="full" class="text-center">
                            <div class="flex flex-wrap items-center justify-center gap-2">
                                <x-tables.action label="View" icon="file-search" :href="route('citizen.applications.show', $document)" />

                                @if ($document->ticket)
                                    <x-tables.action label="Messages" icon="message" :href="route('citizen.tickets.show', $document)" />
                                @endif

                                @php($anchor = $document->issuedDocuments->whereNull('revoked_at')->sortByDesc('version')->first()?->blockchainRecord)
                                @if (!$anchor?->recorded_at || $anchor->revoked_at)
                                    <span class="text-sm">Awaiting document clearance</span>
                                @elseif ($document->canPrint())
                                    <x-tables.action :label="'Download PDF (' . $document->printsRemaining() . ' remaining)'" icon="download" :action="route('citizen.applications.print', $document)">Download
                                        PDF</x-tables.action>
                                @endif
                            </div>
                        </x-tables.detail>
                    </x-tables.row>
                @endforeach
            </x-tables.table>
        </x-tables.card>
    </div>

@endsection
