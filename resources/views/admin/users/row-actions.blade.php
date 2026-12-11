{{-- Edit / Status buttons for one account row; the shared directory adds the View action. --}}
<div class="flex justify-center gap-1" @if ($account->isCitizen()) data-citizen-actions @endif>
    @if (auth()->user()->hasPermission('users.update') && (auth()->user()->isAdmin() || !$account->isAdmin()))
    <x-tables.action label="Edit" icon="pencil" onclick="openEditUserModal({{ $account->id }})" />

    @endif
    @if (auth()->user()->is($account))
        <span class="self-center pl-1 text-xs text-slate-400">You</span>
    @elseif (auth()->user()->hasPermission('users.change-status') && (auth()->user()->isAdmin() || (!$account->isAdmin() && !($account->isStaff() && $account->isSelfDeactivated()))))
        <x-tables.action label="Change Status" icon="sliders"
            onclick="openUserStatusModal({{ $account->id }})" />
    @endif
</div>
