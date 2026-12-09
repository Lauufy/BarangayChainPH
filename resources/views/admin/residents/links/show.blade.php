@extends('layouts.admin')

@section('title', 'Review Resident Link Request')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Review Resident Link Request" :text="'Request #'.$link->id">
            <a href="{{ route('admin.residents.links.index') }}" class="text-sm font-semibold underline">All link requests</a>
        </x-admin.page-header>

        <div class="grid gap-4 md:grid-cols-2">
            <section class="space-y-2 rounded-xl border border-(--gray-200) bg-(--white) p-5 dark:border-white/10 dark:bg-(--blue-850)">
                <h2 class="font-semibold">Verified online identity</h2>
                @if ($comparison['identity'])
                    <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                        <dt>Name</dt><dd>{{ $comparison['identity']['name'] }}</dd>
                        <dt>Date of birth</dt><dd>{{ $comparison['identity']['date_of_birth'] ?? 'Unavailable' }}</dd>
                    </dl>
                @else
                    <p>Approved comparison details are unavailable.</p>
                @endif
                @if ($comparison['verification'] && $comparison['verification']->status !== 'draft')
                    <a class="text-sm underline" href="{{ route('admin.identity-verification.show', $comparison['verification']) }}">Open identity review</a>
                @endif
            </section>
            <section class="space-y-2 rounded-xl border border-(--gray-200) bg-(--white) p-5 dark:border-white/10 dark:bg-(--blue-850)">
                <h2 class="font-semibold">On-site resident record</h2>
                @if ($link->resident)
                    <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                        <dt>Resident ID</dt><dd>{{ $link->resident->resident_number }}</dd>
                        <dt>Name</dt><dd>{{ $link->resident->full_name }}</dd>
                        <dt>Date of birth</dt><dd>{{ $link->resident->date_of_birth?->toDateString() ?? 'Unavailable' }}</dd>
                    </dl>
                    @unless ($link->resident->superseded_by_profile_id)
                        <a class="text-sm underline" href="{{ route('admin.residents.show', $link->resident) }}">Open resident profile</a>
                    @endunless
                @else
                    <p>No resident record was found for this request.</p>
                @endif
            </section>
        </div>

        @if ($link->status === 'pending')
            @if ($comparison['issue'])
                <p class="rounded-lg border border-amber-300 p-4 text-sm" role="status">{{ $comparison['issue'] }}</p>
            @endif
            @if ($errors->any())
                <ul class="list-disc space-y-1 pl-6 text-sm text-red-700 dark:text-red-300" role="alert">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            <div class="flex flex-col gap-5 md:flex-row">
                @if (!$comparison['issue'] && auth()->user()->hasPermission('identity.approve'))
                    <form method="POST" action="{{ route('admin.residents.links.approve', $link) }}" class="space-y-3" data-resident-link-confirm="Approve this resident link?">
                        @csrf
                        <input type="hidden" name="comparison" value="{{ $comparison['token'] }}">
                        <label class="flex items-start gap-2 text-sm">
                            <input type="checkbox" name="confirmed_match" value="1" required>
                            I compared the verified name and birth date with the on-site resident record.
                        </label>
                        <x-form.button type="submit" color="blue" loading-text="Approving link...">Approve link</x-form.button>
                    </form>
                @endif
                @if (($comparison['verification']?->isVerified() || $link->user?->status !== 'active') && auth()->user()->hasPermission('identity.reject'))
                    <form method="POST" action="{{ route('admin.residents.links.reject', $link) }}" class="space-y-3" data-resident-link-confirm="Reject this resident link?">
                        @csrf
                        <x-form.input light name="reason" label="Reason shown to the citizen" type="select" placeholder="Choose a reason" :options="$reasons" required />
                        <x-form.button type="submit" variant="danger" loading-text="Rejecting link...">Reject link</x-form.button>
                    </form>
                @endif
            </div>
        @else
            <p>{{ ucfirst($link->status) }} on {{ $link->reviewed_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}.</p>
            @if ($link->rejection_reason)
                <p>{{ $reasons[$link->rejection_reason] }}</p>
            @endif
        @endif
    </div>

    <script nonce="{{ app('csp-nonce') }}">
        document.querySelectorAll('[data-resident-link-confirm]').forEach((form) => {
            form.addEventListener('submit', async (event) => {
                if (form.dataset.confirmed) return;
                event.preventDefault();
                if (form.dataset.confirming) return;

                form.dataset.confirming = '1';
                try {
                    const title = form.dataset.residentLinkConfirm;
                    const confirmed = typeof window.tConfirmation === 'function'
                        ? await window.tConfirmation({
                            title,
                            text: 'The citizen will see this decision in their account.',
                            confirmLabel: 'Confirm decision',
                        })
                        : window.confirm(title);
                    if (confirmed) {
                        form.dataset.confirmed = '1';
                        form.requestSubmit(event.submitter ?? undefined);
                    }
                } finally {
                    delete form.dataset.confirming;
                }
            });
        });
    </script>
@endsection

