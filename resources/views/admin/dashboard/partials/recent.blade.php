@if ($recentPermits !== null)
    <section class="{{ $panel }} min-w-0">
        <div class="{{ $panelHead }} flex flex-wrap items-center justify-between gap-3">
            <h2 class="{{ $panelTitle }}">Recent Permit Requests</h2>
            <a href="{{ route('admin.permits.index') }}"
                class="bg-(--gray-100) text-(--gray-700) hover:bg-(--gray-200) dark:text-(--gray-200) shrink-0 rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors dark:bg-white/10 dark:hover:bg-white/20">View all</a>
        </div>
        <div class="flex flex-wrap gap-2 px-5 py-3">
            @php
                $recentParams = request()->only(['from', 'to', 'sort', 'full']);
            @endphp
            <x-tables.date-filter :action="route('admin.dashboard')" :params="$recentParams" />
            <x-tables.sort :action="route('admin.dashboard')" :params="$recentParams" />
        </div>
        <x-tables.table :heads="['Reference', 'Permit Type', 'Date', 'Status', ['label' => 'Action', 'align' => 'right']]"
            :empty="$recentPermits->isEmpty()" message="No recent permit requests to display." hint="">
            @foreach ($recentPermits as $permit)
                @php
                    $reference = $permit->reference_number ?? 'REQ-' . $permit->id;
                    $submittedAt = $permit->created_at?->timezone('Asia/Manila');
                @endphp
                <x-tables.row :details="false" data-permit-request-row
                    class="cursor-pointer hover:bg-slate-50 focus-within:bg-slate-50 dark:hover:bg-slate-700/40 dark:focus-within:bg-slate-700/40">
                    <td id="permit-reference-{{ $permit->id }}" data-reference class="wrap-anywhere text-xs font-medium">
                        {{ $reference }}
                    </td>
                    <td data-title>{{ $permit->serviceTitle() }}</td>
                    <td data-date class="sm:whitespace-nowrap">
                        <span class="sm:hidden">{{ $submittedAt?->format('M j, Y g:i A') }}</span>
                        <span class="hidden sm:inline">{{ $submittedAt?->format('j M Y') }}</span>
                    </td>
                    <td data-side="right">
                        <x-tables.badge status :variant="match (strtolower($permit->status ?? 'pending')) {
                            'approved', 'completed', 'authenticated' => 'success',
                            'rejected', 'denied' => 'danger',
                            'pending', 'resubmission_required' => 'warning',
                            'processing', 'under_review' => 'info',
                            default => 'neutral',
                        }">
                            {{ str_replace('_', ' ', strtolower($permit->status ?? 'pending')) }}
                        </x-tables.badge>
                    </td>
                    <td data-card-footer class="sm:text-right">
                        <span data-card-reference aria-hidden="true" class="min-w-0 wrap-anywhere sm:hidden">{{ $reference }}</span>
                        <x-tables.action label="View Request" icon="file-search" :href="route('admin.permits.show', $permit)"
                            :text-only="true" data-card-action data-permit-request-link aria-describedby="permit-reference-{{ $permit->id }}" />
                    </td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
    </section>
@endif
