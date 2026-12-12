<x-tables.card live-query="identity-verifications" :paginator="$verifications" :searchable="false" item-label="requests" :per-page-options="[10, 15, 25, 50]">
    <x-tables.toolbar key="identity-verifications" :search-url="route('admin.identity-verification.sections.table')" total-label="All Requests" :total="$verifications->total()"
        :date-action="route('admin.identity-verification.index')" :search="true" search-placeholder="Search citizen, email, or status" :filters="[[
            'name' => 'status',
            'title' => 'Verification status',
            'allLabel' => 'All statuses',
            'options' => ['pending' => 'Pending', 'resubmission_required' => 'Resubmission required', 'verified' => 'Verified', 'rejected' => 'Rejected'],
        ]]" />
    <div class="account-directory">
        <x-tables.table :heads="['Citizen', 'Submitted', 'Status', ['label' => 'Actions', 'align' => 'center']]"
            :empty="$verifications->isEmpty()" message="No identity verification requests found.">
            @foreach ($verifications as $verification)
                <x-tables.row>
                    <td data-title>
                        <x-tables.user-cell :name="$verification->user?->name ?? $verification->citizenProfile?->full_name ?? 'Resident'"
                            :sub="$verification->isInPerson() ? $verification->citizenProfile?->resident_number : $verification->user?->email"
                            :avatar="$verification->user?->avatar_url" />
                    </td>
                    <td data-date data-label="Submitted">{{ $verification->submitted_at?->format('M j, Y g:i A') ?? 'N/A' }}</td>
                    <td data-side="right">
                        <x-tables.badge status :variant="$verification->isVerified() ? 'success' : ($verification->isRejected() ? 'danger' : 'warning')">
                            {{ $verification->status === \App\Models\IdentityVerification::RESUBMISSION_REQUIRED ? 'Resubmission required' : ucfirst($verification->status) }}
                        </x-tables.badge>
                    </td>
                    <td data-side="full">
                        <div class="flex justify-center">
                            <x-tables.action :label="$verification->isInPerson() ? 'View' : 'Review'" icon="file-search" :href="route('admin.identity-verification.show', $verification)" />
                        </div>
                    </td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
    </div>
</x-tables.card>
