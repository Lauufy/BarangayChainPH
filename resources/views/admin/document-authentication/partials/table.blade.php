<x-tables.card :paginator="$documents" :searchable="false" item-label="documents">
    <x-tables.toolbar key="document-authentication" total-label="All Documents" :total="number_format($totalDocuments)" :search="true"
        search-placeholder="Search by permit number or name" :filters="[
            ['name' => 'status', 'label' => 'Status', 'title' => 'Authentication status', 'allLabel' => 'All statuses', 'options' => ['active' => 'Active', 'replaced' => 'Replaced']],
            ['name' => 'date', 'label' => 'Date', 'title' => 'Date issued', 'allLabel' => 'All dates', 'options' => ['today' => 'Today', '7days' => 'Last 7 days', '30days' => 'Last 30 days', 'year' => 'This year']],
        ]" />
    <div class="document-directory">
        <x-tables.table :heads="['Submitted By', 'Document Type', 'Authentication Status', 'Date Issued', 'Actions']" :empty="$documents->isEmpty()" message="No documents found.">
            @foreach ($documents as $document)
                <x-tables.row :reference="$document->document_number">
                    <td data-person>
                        <x-tables.user-cell :name="$document->serviceRequest->applicant_name" :sub="$document->document_number . ' · v' . $document->version" />
                    </td>
                    <td data-title data-label="Document type">{{ $document->serviceRequest->serviceTitle() }}</td>
                    <td data-side="right">
                        <x-tables.badge :variant="$document->revoked_at ? 'neutral' : 'success'" class="rounded-full! gap-1.5">
                            <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                            {{ $document->revoked_at ? 'Replaced' : 'Active' }}
                        </x-tables.badge>
                    </td>
                    <td data-date data-label="Date issued">{{ $document->issued_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') ?? 'N/A' }}</td>
                    <td data-side="full">
                        <div class="flex justify-center">
                            <x-tables.action label="View document" icon="file-search" aria-haspopup="dialog"
                                aria-controls="document-preview" :data-preview-url="route('admin.document-authentication.show', $document)"
                                data-document-title="{{ $document->document_number }} · v{{ $document->version }}" />
                            <noscript>
                                <a href="{{ route('admin.document-authentication.show', $document) }}" target="_blank" rel="noopener"
                                    class="rounded-lg px-2 py-1 text-xs font-semibold text-slate-700 underline dark:text-slate-200">
                                    Open PDF
                                </a>
                            </noscript>
                        </div>
                    </td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
    </div>
</x-tables.card>
