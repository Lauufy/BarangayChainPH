@php
    $directoryFilters = [
        ['name' => 'status', 'title' => 'Account status', 'allLabel' => 'All statuses', 'options' => $statuses, 'selected' => $status],
    ];
@endphp

<x-tables.card :paginator="$paginator" :searchable="false" :per-page-options="[5, 10, 15, 25]">
    <x-tables.toolbar key="users" :total="$paginator->total()" total-label="All records"
        :tabs="$directoryTabs" :active="$activeTab" tab-route="admin.users.index"
        :tab-reset="['all_page', 'staff_page', 'citizen_page', 'admin_page']" :search="true"
        search-placeholder="Search by resident ID or name" :filters="$directoryFilters" />

    @include('admin.users.partials.directory-table', ['residentOnly' => false])
</x-tables.card>

<script nonce="{{ app('csp-nonce') }}">
    window.userRecords = @json($userRecords);
    window.directoryRecords = @json($directoryRecords);
    window.userInitials = (name) => (name || '').trim().split(/\s+/).slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase()).join('');
</script>
