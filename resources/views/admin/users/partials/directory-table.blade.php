<div @class(['account-directory' => $residentOnly])>
    <x-tables.table :heads="array_merge($residentOnly ? ['ID'] : [], [
        'Account / Name',
        'Role',
        ['label' => 'Contact', 'align' => $residentOnly ? 'left' : 'center'],
        'Account Status',
        $residentOnly ? 'Date Created / Registered' : 'Date Created',
        ['label' => 'Actions', 'align' => 'center'],
    ])" :empty="$paginator->isEmpty()" message="No users or residents found." :fixed="$residentOnly" :stacked="!$residentOnly"
        :column-widths="$residentOnly ? [12, 18, 10, 14, 18, 14, 14] : [24, 13, 24, 14, 11, 14]">
        @foreach ($rows as $row)
            <x-tables.row :details="$residentOnly" :data-table-search-value="mb_strtolower($row->id . ' ' . $row->name)">
                @if ($residentOnly)
                    <td data-title data-label="ID" class="font-mono text-xs text-slate-600 dark:text-slate-300">
                        <span class="break-all whitespace-normal">{{ $row->id }}</span>
                        @if ($row->secondary_id)
                            <span class="mt-1 block font-sans text-[11px] text-slate-400">{{ $row->secondary_id }}</span>
                        @endif
                    </td>
                @endif
                <td data-title data-label="Account / name">
                    <x-tables.user-cell :name="$row->name" :sub="$residentOnly ? ($row->email ?: 'No email address') : null"
                        :record-id="$residentOnly ? null : $row->id" :avatar="$row->avatar" />
                </td>
                <td data-label="Role">
                    <x-tables.badge variant="neutral" :class="$residentOnly ? '' : 'rounded-full!'">{{ $row->role }}</x-tables.badge>
                </td>
                <td data-label="Contact" @if (!$residentOnly) data-stacked-full @endif
                    @class(['text-slate-600 dark:text-slate-300', 'text-center' => !$residentOnly])>
                    @if ($residentOnly)
                        {{ $row->phone ?: 'No phone number' }}
                    @else
                        <div class="min-w-0 text-center">
                            <p>{{ $row->phone ?: 'No phone number' }}</p>
                            <p class="mx-auto mt-0.5 max-w-[36ch] overflow-x-auto text-xs text-slate-500 dark:text-slate-400">
                                <span class="mx-auto table whitespace-nowrap">{{ $row->email ?: 'No email address' }}</span>
                            </p>
                        </div>
                    @endif
                </td>
                <td data-label="Account status">
                    @if ($residentOnly)
                        <x-tables.badge status class="normal-case!" :variant="$statusVariants[$row->resident->user?->status] ?? 'neutral'">
                            {{ $statuses[$row->resident->user?->status] ?? ($row->identity_status === 'verified' ? 'Sign-in details not issued' : 'No online account') }}
                        </x-tables.badge>
                    @else
                        <x-tables.badge status :variant="$statusVariants[$row->account_status] ?? 'neutral'" class="normal-case!">
                            {{ $directoryRecords->get($row->view_key)['status_label'] }}
                        </x-tables.badge>
                    @endif
                </td>
                <td data-date data-label="{{ $residentOnly ? 'Date created / registered' : 'Date created' }}" @class(['sm:whitespace-nowrap' => !$residentOnly])>
                    {{ $row->created_at?->timezone('Asia/Manila')->format('M j, Y') ?? '—' }}
                </td>
                <td data-side="full" data-label="Actions">
                    @if (!$residentOnly)
                        <div class="flex items-center justify-center gap-1.5">
                            <x-tables.action label="View" icon="file-search" onclick="openDirectoryModal('{{ $row->view_key }}')" />
                            @if ($row->account)
                                @include('admin.users.row-actions', ['account' => $row->account])
                            @elseif ($row->resident && auth()->user()->hasPermission('residents.update'))
                                @include('admin.residents.partials.edit-action', ['resident' => $row->resident])
                            @endif
                        </div>
                    @elseif ($row->resident && auth()->user()->hasPermission('residents.view'))
                        <div class="flex justify-center gap-1.5">
                            <x-tables.action label="View" icon="file-search" :href="route('admin.residents.index', ['view_resident' => $row->resident->id])" />
                            @if (auth()->user()->hasPermission('residents.update'))
                                @include('admin.residents.partials.edit-action', ['resident' => $row->resident])
                            @endif
                        </div>
                    @else
                        <span class="text-slate-400">—</span>
                    @endif
                </td>
            </x-tables.row>
        @endforeach
    </x-tables.table>
</div>
