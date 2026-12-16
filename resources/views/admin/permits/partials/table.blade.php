<x-tables.card live-query="permits" :paginator="$requests" :total="$requests->total()" :searchable="false" item-label="requests"
    :per-page-options="[10, 15, 25, 50]" :query-params="$queryParams">
    <x-tables.toolbar key="permits" :search-url="route('admin.permits.sections.table')" :tabs="$tabs" :active="$tab"
        :date-action="route('admin.permits.index')" :date-params="$queryParams" :search="true"
        search-placeholder="Search applicant, reference, permit number, type, or status"
        :filters="[['name' => 'status', 'title' => 'Request status', 'allLabel' => 'All statuses', 'options' => $statuses, 'selected' => $status]]" />

    <div class="account-directory">
        <x-tables.table :heads="[
            'Applicant',
            'Document Type',
            'Status',
            'Date Submitted',
            ['label' => 'Actions', 'align' => 'center'],
        ]" :empty="$requests->isEmpty()" message="No permit applications found.">
            @foreach ($requests as $request)
                <x-tables.row :reference="$request->reference_number" :note="$request->purpose">
                    <td data-person>
                        <span class="sr-only">{{ $request->reference_number }} {{ $request->permit_number }}</span>
                            <x-tables.user-cell :name="$request->applicant_name" :sub="$request->user?->email ?? ($request->citizenProfile?->resident_number ? 'Resident ID: '.$request->citizenProfile->resident_number : ($request->submission_channel === 'walk_in' ? 'Walk-in · no registry profile' : 'Resident record unavailable'))" :avatar="$request->user?->avatar_url" />
                    </td>
                    <td data-title data-label="Document type">
                        {{ $request->serviceTitle() }}
                        @if ($request->isReissue())
                            <x-tables.badge variant="info">Reissue</x-tables.badge>
                        @endif
                    </td>
                    <td data-side="right">
                        <x-tables.badge status :variant="match ($request->status) {
                            'pending', 'resubmission_required' => 'warning',
                            'processing' => 'info',
                            'approved' => 'success',
                            'rejected' => 'danger',
                            default => 'neutral',
                        }">
                            {{ ucfirst(str_replace('_', ' ', $request->status)) }} @if ($request->status === 'approved') · {{ Str::headline($request->payment_status) }} @endif
                        </x-tables.badge>
                    </td>
                    <td data-date data-label="Date submitted" class="whitespace-nowrap">
                        {{ $request->created_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') ?? 'N/A' }}
                    </td>
                    <td data-side="full">
                        <div class="flex justify-center">
                            <x-tables.action label="Review" icon="file-search" :href="route('admin.permits.show', $request)" />
                        </div>
                    </td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
    </div>
</x-tables.card>
