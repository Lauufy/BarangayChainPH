<x-tables.card :paginator="$paginator" :searchable="false" :per-page-options="[5, 10, 15, 25]" :query-params="$directoryParams">
    <x-tables.toolbar key="users" :total="$paginator->total()" total-label="All records"
        :tabs="$directoryTabs" :active="$activeTab" :search="true"
        search-placeholder="Search by name or ID" :query-action="route('admin.users.index')"
        :query-params="$directoryParams" :query-filters="[
            'users_status' => ['label' => 'Account status', 'options' => ['' => 'All statuses'] + $statuses],
            'users_date' => ['label' => 'Date created', 'type' => 'date'],
        ]" />

    @include('admin.users.partials.directory-table', ['residentOnly' => false])
</x-tables.card>

<script nonce="{{ app('csp-nonce') }}">
    window.userRecords = @json($userRecords);
    window.directoryRecords = @json($directoryRecords);
    window.userInitials = (name) => (name || '').trim().split(/\s+/).slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase()).join('');
</script>
