<x-tables.card :paginator="$requests" :total="$total" :searchable="false" item-label="requests" :per-page-options="[10, 15, 25, 50]">
    <x-tables.toolbar key="permits" total-label="All Requests" :total="number_format($total)" :search="true"
        search-placeholder="Search applicant, reference, permit number, type, or status" :filters="[
            [
                'name' => 'status',
                'title' => 'Request status',
                'allLabel' => 'All statuses',
                'options' => [
                    'pending' => 'Pending',
                    'processing' => 'Processing',
                    'resubmission_required' => 'Resubmission required',
                    'approved' => 'Approved',
                    'rejected' => 'Rejected',
                ],
            ],
        ]" />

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
                            <x-tables.user-cell :name="$request->applicant_name" :sub="$request->user?->email ?? 'Resident ID: '.($request->citizenProfile?->resident_number ?? 'Unavailable')" :avatar="$request->user?->avatar_url" />
                    </td>
                    <td data-title data-label="Document type">{{ $request->serviceTitle() }}</td>
                    <td data-side="right">
                        <x-tables.badge class="rounded-full! gap-1.5" :variant="match ($request->status) {
                            'pending', 'resubmission_required' => 'warning',
                            'processing' => 'info',
                            'approved' => 'success',
                            'rejected' => 'danger',
                            default => 'neutral',
                        }">
                            <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                            {{ ucfirst(str_replace('_', ' ', $request->status)) }}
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
