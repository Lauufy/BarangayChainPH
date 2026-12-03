@php
    $directoryHeads = [
        'ID',
        'Account / Name',
        'Role',
        'Contact',
        'Account Status / Identity Status',
        'Date Created / Registered',
        ['label' => 'Actions', 'align' => 'center'],
    ];
@endphp

<div class="account-directory">
    <x-tables.table :heads="$directoryHeads" :empty="$paginator->isEmpty()" message="No users or residents found." fixed
        :column-widths="[12, 18, 10, 14, 18, 14, 14]">
        @foreach ($rows as $row)
            <x-tables.row data-table-search-value="{{ mb_strtolower($row->id . ' ' . $row->name) }}">
                <td data-title data-label="ID" class="font-mono text-xs text-slate-600 dark:text-slate-300">
                    <span class="break-all whitespace-normal">{{ $row->id }}</span>
                    @if ($row->secondary_id)
                        <span class="mt-1 block font-sans text-[11px] text-slate-400">{{ $row->secondary_id }}</span>
                    @endif
                </td>
                <td data-title data-label="Account / name">
                    <x-tables.user-cell :name="$row->name" :sub="$row->email ?: 'No email address'" :avatar="$row->avatar" />
                </td>
                <td data-label="Role">
                    <x-tables.badge variant="neutral">{{ $row->role }}</x-tables.badge>
                </td>
                <td data-label="Contact" class="text-slate-600 dark:text-slate-300">
                    {{ $row->phone ?: 'No phone number' }}
                </td>
                <td data-label="Account status / identity status">
                    @if ($row->account_status)
                        <x-tables.badge :variant="$statusVariants[$row->account_status] ?? 'neutral'">
                            {{ $statuses[$row->account_status] ?? ucfirst($row->account_status) }}
                        </x-tables.badge>
                    @endif
                    <span class="{{ $row->account_status ? 'mt-1 block' : '' }} text-xs text-slate-500 dark:text-slate-400">
                        Identity: {{ ucfirst(str_replace('_', ' ', $row->identity_status)) }}
                    </span>
                </td>
                <td data-date data-label="Date created / registered">
                    {{ $row->created_at?->timezone('Asia/Manila')->format('M j, Y') ?? '—' }}
                </td>
                <td data-side="full" data-label="Actions">
                    @if (!$residentOnly)
                        <div class="flex items-center justify-center gap-1">
                            <x-tables.action label="View" icon="file-search" onclick="openDirectoryModal('{{ $row->view_key }}')" />
                            @if ($row->account)
                                @include('admin.users.row-actions', ['account' => $row->account])
                            @endif
                        </div>
                    @elseif ($row->resident && auth()->user()->hasPermission('residents.view'))
                        <div class="flex justify-center">
                            <x-tables.action label="View profile" icon="file-search" :href="route('admin.residents.show', $row->resident)" />
                        </div>
                    @else
                        <span class="text-slate-400">—</span>
                    @endif
                </td>
            </x-tables.row>
        @endforeach
    </x-tables.table>
</div>
