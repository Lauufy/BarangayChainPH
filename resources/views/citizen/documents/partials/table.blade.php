@inject('eligibility', 'App\Services\ServiceRequestEligibility')
@php
    $citizen = auth()->user();
@endphp
<x-tables.card :paginator="$documents" :searchable="false" :per-page-options="[]">
    <x-tables.table :heads="['Reference','Document','Approved','Status',['label'=>'Actions','align'=>'center']]"
        :empty="$documents->isEmpty()" message="No documents to show. Approved documents will appear here once your service request has been reviewed.">
        @foreach ($documents as $document)
            <x-tables.row :reference="$document->reference_number" :person="$document->applicant_name" :note="$document->purpose">
                <td data-reference class="whitespace-nowrap font-semibold text-slate-900 dark:text-slate-100">{{ $document->reference_number }}</td>
                <td data-title class="text-slate-600 dark:text-slate-300">{{ $document->serviceTitle() }}</td>
                <x-tables.detail data-date label="Approved" class="whitespace-nowrap text-slate-600 dark:text-slate-300">
                    {{ $document->approved_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? '—' }}
                </x-tables.detail>
                @php
                    $latest = $document->issuedDocuments->sortByDesc('version');
                    $active = $latest->firstWhere('revoked_at', null);
                    $anchor = $active?->blockchainRecord;
                    $confirmed = $anchor?->recorded_at !== null && $anchor->revoked_at === null;
                    $replaced = $active === null && $latest->first()?->replaced_by !== null;
                @endphp
                <x-tables.detail label="Status" always>
                    <x-tables.badge status :variant="$replaced ? 'neutral' : ($confirmed ? 'success' : 'warning')" class="normal-case!">
                        {{ $replaced ? 'Replaced' : ($confirmed ? 'Blockchain confirmed' : 'Awaiting blockchain confirmation') }}
                    </x-tables.badge>
                </x-tables.detail>
                <x-tables.detail side="full" class="text-center">
                    <div class="flex flex-wrap items-center justify-center gap-2">
                        @if ($document->payment_status !== 'free')
                            <x-tables.action :label="$document->payment_status === 'paid' ? 'Payment receipt' : 'Payment · '.Str::headline($document->payment_status)"
                                icon="wallet" icon-only variant="download" data-modal-open="payment-dialog" aria-haspopup="dialog"
                                :data-payment-panel="route('citizen.payments.panel',$document)" />
                        @endif
                        @if ($document->paymentCleared())
                        <x-tables.action label="View Document" icon="file-search"
                            :href="route('citizen.applications.show', $document)" aria-haspopup="dialog"
                            :data-document-preview="route('citizen.documents.preview', $document)" />
                        @if ($confirmed && $document->user_id === $citizen->id && $eligibility->reissueStatus($citizen, $active) === null)
                            @php
                                $profile = $citizen->citizenProfile;
                            @endphp
                            <x-tables.action label="Request Reissue" icon="reissue" variant="success"
                                aria-haspopup="dialog" data-modal-open="citizen-document-reissue"
                                :data-reissue-url="route('citizen.documents.reissue', $active)"
                                :data-reissue-name="$document->serviceTitle()" :data-reissue-reference="$document->reference_number"
                                :data-reissue-number="$active->document_number"
                                :data-reissue-issued="$active->issued_at?->timezone('Asia/Manila')->format('F j, Y')"
                                :data-reissue-expiry="$active->expires_at?->timezone('Asia/Manila')->format('F j, Y')"
                                :data-reissue-contact="$citizen->phone ?: $document->contact_number"
                                :data-reissue-address="$profile?->address ?: ($profile?->full_address ?: $document->address)"
                                :data-reissue-purposes="json_encode($eligibility->reissuePurposes($document))" />
                        @endif
                        @endif
                        @if ($document->user_id === auth()->id() && $document->ticket)
                            <x-tables.action label="Messages" icon="message" :href="route('citizen.tickets.show', $document)" />
                        @endif
                    </div>
                </x-tables.detail>
            </x-tables.row>
        @endforeach
    </x-tables.table>
</x-tables.card>
