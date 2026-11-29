@php
    $tableHeads = [
        'Account',
        'Role / Type',
        'Contact & Location',
        'Status',
        'Date Created',
        ['label' => 'Actions', 'align' => 'center'],
    ];
    $directoryFilters = [
        ['name' => 'status', 'title' => 'Account status', 'allLabel' => 'All statuses', 'options' => $statuses, 'selected' => $status],
    ];
@endphp

<x-tables.card :paginator="$paginator" :searchable="false" :per-page-options="[5, 10, 15, 25]">
    <x-tables.toolbar key="users" class="max-sm:hidden" :total="$paginator->total()" total-label="All Accounts" :search="true"
        search-placeholder="Search by name, email, or phone" :filters="$directoryFilters" />
    <div class="account-directory">
        <x-tables.table :heads="$tableHeads" :empty="$paginator->isEmpty()" message="No accounts found.">
            @foreach ($paginator as $account)
                <x-tables.row>
                    <td data-title>
                        <x-tables.user-cell :name="$account->name" :sub="$account->email" :avatar="$account->avatar_url" />
                    </td>
                    <td data-label="Role">
                        <x-tables.badge variant="neutral">{{ $account->role === 'staff' ? 'Employee' : 'Citizen' }}</x-tables.badge>
                    </td>
                    <td data-label="Contact & location"><p>{{ $account->phone ?: 'N/A' }}</p></td>
                    <td data-side="right">
                        <x-tables.badge :variant="$statusVariants[$account->status] ?? 'neutral'" class="gap-1.5 rounded-full!">
                            {{ $statuses[$account->status] ?? ucfirst($account->status) }}
                        </x-tables.badge>
                    </td>
                    <td data-date data-label="Date created">{{ $account->created_at?->format('M j, Y') ?? 'N/A' }}</td>
                    <td data-side="full">@include('admin.users.row-actions', ['account' => $account])</td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
    </div>
</x-tables.card>

<script nonce="{{ app('csp-nonce') }}">
    window.userRecords = @json($userRecords);
    window.userInitials = (name) => (name || '').trim().split(/\s+/).slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase()).join('');
</script>
