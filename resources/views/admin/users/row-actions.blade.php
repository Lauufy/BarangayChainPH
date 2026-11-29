{{-- View / Edit / Status buttons for one account row. Expects $account. --}}
<div class="flex justify-center gap-1">
    <x-tables.action label="View" icon="file-search" onclick="openViewUserModal({{ $account->id }})" />
    @if (auth()->user()->hasPermission('users.update') && (auth()->user()->isAdmin() || !$account->isAdmin()))
    <x-tables.action label="Edit" icon="pencil" onclick="openEditUserModal({{ $account->id }})" />

    @endif
    @if (auth()->user()->is($account))
        <span class="self-center pl-1 text-xs text-slate-400">You</span>
    @elseif (auth()->user()->hasPermission('users.change-status') && (auth()->user()->isAdmin() || !$account->isAdmin()))
        <x-tables.action label="Set status" icon="sliders"
            onclick="openUserStatusModal({{ $account->id }})" />
    @endif
</div>