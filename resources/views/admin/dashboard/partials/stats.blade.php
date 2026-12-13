@if ($can('contracts.view') && !empty($stats['blockchain_warnings']))
    <section role="status" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
        <h2 class="font-semibold">Blockchain processing needs attention</h2>
        <ul class="my-2 list-disc ps-5">
            @foreach ($stats['blockchain_warnings'] as $warning)
                <li>{{ $warning }}</li>
            @endforeach
        </ul>
        <a href="{{ route('admin.smart-contracts.index') }}" class="font-semibold underline">Check Smart Contract Management</a>
    </section>
@endif
@if (($stats['unrecorded_permits'] ?? 0) > 0 && $can('permits.review'))
    <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
        {{ $stats['unrecorded_permits'] }} approved permit(s) not confirmed on the blockchain yet.
        Check the permit status before requesting another attempt.
        <a href="{{ route('admin.permits.index') }}" class="font-semibold underline">Go to Permit Management</a>
    </div>
@endif

<div class="grid grid-cols-1 min-[420px]:grid-cols-2 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900 lg:grid-cols-4">
    <x-admin.stat-card label="Total Citizens" subtitle="Registered accounts" :value="number_format($stats['citizens']['total'])"
        :trend="$stats['citizens']['trend']" :latest="$stats['citizens']['latest']" latest-label="Last registered"
        :href="$isAdmin ? route('admin.users.index') : null">
        <x-slot:icon>
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                <path d="M16 3.128a4 4 0 0 1 0 7.744" />
                <circle cx="9" cy="7" r="4" />
            </svg>
        </x-slot:icon>
    </x-admin.stat-card>

    <x-admin.stat-card label="Pending Permits" subtitle="Awaiting review or processing" :value="number_format($stats['permits']['total'])"
        :trend="$stats['permits']['trend']" :invert="true" :latest="$stats['permits']['latest']" latest-label="Last submitted"
        :href="$can('permits.review') ? route('admin.permits.index') : null">
        <x-slot:icon>
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="m9 14 2 2 4-4" />
            </svg>
        </x-slot:icon>
    </x-admin.stat-card>

    <x-admin.stat-card label="Pending Verifications" subtitle="Identity checks" :value="number_format($stats['verifications']['total'])"
        :trend="$stats['verifications']['trend']" :invert="true" :latest="$stats['verifications']['latest']" latest-label="Last submitted"
        :href="$can('identity.review') ? route('admin.identity-verification.index') : null">
        <x-slot:icon>
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M16 10h2M16 14h2M6.17 15a3 3 0 0 1 5.66 0" />
                <circle cx="9" cy="11" r="2" />
                <rect x="2" y="5" width="20" height="14" rx="2" />
            </svg>
        </x-slot:icon>
    </x-admin.stat-card>

    <x-admin.stat-card label="Verified identities" subtitle="Verified identity records" :value="number_format($stats['verified']['total'])"
        :trend="$stats['verified']['trend']" :latest="$stats['verified']['latest']" latest-label="Last verified"
        :href="$can('identity.review') ? route('admin.identity-verification.index') : null">
        <x-slot:icon>
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" />
                <path d="m9 12 2 2 4-4" />
            </svg>
        </x-slot:icon>
    </x-admin.stat-card>
</div>
