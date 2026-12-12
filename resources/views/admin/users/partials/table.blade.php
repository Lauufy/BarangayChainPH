<x-tables.card live-query="users" :paginator="$paginator" :searchable="false" :per-page-options="[5, 10, 15, 25]" :query-params="$directoryParams">
    <x-tables.toolbar key="users" :search-url="route('admin.users.sections.table')" :total="$paginator->total()" total-label="All records"
        :tabs="$directoryTabs" :active="$activeTab" :search="true"
        search-placeholder="Search by name or ID" :date-action="route('admin.users.index')" :date-params="$directoryParams"
        :date-legacy="isset($directoryParams['users_date']) ? ['from' => $directoryParams['users_date'], 'to' => $directoryParams['users_date']] : null"
        :date-legacy-keys="['users_date']"
        :filters="[['name' => 'status', 'title' => 'Account status', 'allLabel' => 'All statuses', 'options' => $statuses]]" />

    @include('admin.users.partials.directory-table', ['residentOnly' => false])
    <template data-user-directory>{{ json_encode(['users' => $userRecords, 'directory' => $directoryRecords], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) }}</template>
</x-tables.card>
