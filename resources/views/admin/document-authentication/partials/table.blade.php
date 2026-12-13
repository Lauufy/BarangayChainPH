<x-tables.card live-query="document-authentication" :paginator="$documents" :searchable="false" item-label="documents">
    <x-tables.toolbar key="document-authentication" :search-url="route('admin.document-authentication.sections.table')" total-label="All Documents" :total="number_format($totalDocuments)" :search="true"
        search-placeholder="Search by permit number or name" :date-action="route('admin.document-authentication.index')"
        :date-params="request()->except(['document', 'page'])" :date-legacy="$legacyDate ? ['from' => $legacyDate] : null"
        :date-legacy-keys="['document-authentication_date']" :filters="[
            ['name' => 'status', 'label' => 'Status', 'title' => 'Authentication status', 'allLabel' => 'All statuses', 'options' => ['active' => 'Active', 'replaced' => 'Replaced']],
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
                        @if ($document->isBeta())
                            <x-tables.badge variant="warning">Beta document</x-tables.badge>
                        @endif
                        <x-tables.badge status :variant="$document->revoked_at ? 'neutral' : 'success'">
                            {{ $document->revoked_at ? 'Replaced' : 'Active' }}
                        </x-tables.badge>
                    </td>
                    <td data-date data-label="Date issued">{{ $document->issued_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') ?? 'N/A' }}</td>
                    <td data-side="full">
                        <div class="flex justify-center">
                            <x-tables.action label="View document" icon="file-search"
                                :href="route('admin.document-authentication.index', array_merge(request()->except('document'), ['document' => $document->id]))" />
                            @if ($canViewDocumentPdf)
                                <noscript>
                                    <a href="{{ route('admin.document-authentication.show', $document) }}" target="_blank" rel="noopener"
                                        class="rounded-lg px-2 py-1 text-xs font-semibold text-slate-700 underline dark:text-slate-200">
                                        Open PDF
                                    </a>
                                </noscript>
                            @endif
                        </div>
                    </td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
    </div>
</x-tables.card>
