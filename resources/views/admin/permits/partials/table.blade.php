<x-tables.card :paginator="$requests" :total="$requests->total()" :searchable="false" item-label="requests"
    :per-page-options="[10, 15, 25, 50]" :query-params="$queryParams">
    <x-tables.toolbar key="permits" :tabs="$tabs" :active="$tab"
        :query-action="route('admin.permits.index')" :query-params="$queryParams">
        <x-slot:searchActions>
            <form method="GET" action="{{ route('admin.permits.index') }}" aria-label="Search and filter permits"
                data-table-query class="flex flex-wrap items-center gap-2">
                @foreach (\Illuminate\Support\Arr::only($queryParams, ['permits_tab', 'permits_status', 'per_page', 'full']) as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <x-tables.search name="search" :value="$search" label="Search permits" :max-length="100"
                    placeholder="Search applicant, reference, permit number, type, or status" />
                <button type="submit" class="h-10 rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700">Search</button>
                <x-tables.filter param="permits_status" title="Request status" all-label="All statuses"
                    :options="$statuses" :selected="$status" :query-action="route('admin.permits.index')" :query-params="$queryParams" />
                <x-tables.filter type="select" param="sort" title="Sort by date"
                    :options="['desc' => 'Descending', 'asc' => 'Ascending']" :selected="$sort" />
            </form>
        </x-slot:searchActions>
    </x-tables.toolbar>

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
