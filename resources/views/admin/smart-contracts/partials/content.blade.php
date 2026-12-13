@php
        // ---- Styling ----
        $panel = 'rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900';
        $heading = 'text-base font-semibold text-slate-900 dark:text-slate-100';
        $subheading = 'mt-0.5 text-sm text-slate-500 dark:text-slate-400';
        $button =
            'inline-flex h-9 items-center justify-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--blue-500) disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800';
        $mono = 'font-mono text-xs text-[#17325c] hover:underline dark:text-slate-300';

        // ---- Explorer links ----
        $explorer = fn($net) => config('blockchain.networks.' . ($net === 'live' ? 'sepolia' : $net) . '.explorer_url');
        $link = fn($net, $kind, $value) => $explorer($net) &&
        preg_match($kind === 'tx' ? '/^0x[0-9a-f]{64}$/iD' : '/^0x[0-9a-f]{40}$/iD', $value ?? '')
            ? rtrim($explorer($net), '/') . '/' . $kind . '/' . $value
            : null;
        $short = fn($value) => substr($value, 0, 8) . '…' . substr($value, -6);

        // ---- Contract state ----
        $address = $info['contract'] ?? config('blockchain.contract');
        $address = preg_match('/^0x[0-9a-f]{40}$/iD', $address ?? '') ? $address : null;
        $paused = $info['paused'] ?? null;
        $pendingControl = $active?->pending_control['paused'] ?? null;
        $requestPause = $pendingControl ?? !$paused;
        $recordingState = is_bool($paused) && !$problem ? ($paused ? 'Paused' : 'Enabled') : null;

        // ---- Overview strip (one icon color; status shows in the value color) ----
        $overview = [
            [
                'label' => 'Network',
                'value' => ucfirst($network),
                'subtitle' => 'Active blockchain network',
                'valueClass' => '',
                'icon' =>
                    '<circle cx="12" cy="12" r="10" /><path d="M2 12h20" /><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z" />',
            ],
            [
                'label' => 'RPC Connection',
                'value' => $info ? 'Connected' : 'Unavailable',
                'subtitle' => 'Checked ' . ($info['checkedAt'] ?? 'never'),
                'valueClass' => $info ? '' : 'text-red-600 dark:text-red-400',
                'icon' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2" />',
            ],
            [
                'label' => 'Chain ID',
                'value' => $info['chainId'] ?? 'Unknown',
                'subtitle' => 'Reported by the RPC node',
                'valueClass' => '',
                'icon' =>
                    '<line x1="4" x2="20" y1="9" y2="9" /><line x1="4" x2="20" y1="15" y2="15" /><line x1="10" x2="8" y1="3" y2="21" /><line x1="16" x2="14" y1="3" y2="21" />',
            ],
            [
                'label' => 'Recording',
                'value' => $recordingState ?? 'Unknown',
                'subtitle' => $recordingState === 'Paused' ? 'New permits are on hold' : 'Permit issuance on-chain',
                'valueClass' => match ($recordingState) {
                    'Paused' => 'text-amber-600 dark:text-amber-400',
                    'Enabled' => '',
                    default => 'text-red-600 dark:text-red-400',
                },
                'icon' => '<path d="M12 2v10" /><path d="M18.4 6.6a9 9 0 1 1-12.77.04" />',
            ],
        ];

        // ---- Needs attention (counts link into the ledger) ----
        $attentionLabels = [
            'pending' => 'Pending',
            'submitted' => 'Submitted',
            'failed' => 'Failed',
            'paused' => 'Paused',
        ];
        $canViewLedger = auth()->user()->hasPermission('blockchain.view');

        // ---- Contract details ----
        $details = [
            [
                'name' => 'registry',
                'label' => 'Registry',
                'value' => $active ? 'PermitRegistry · ' . $active->version : 'Awaiting synchronization',
            ],
            [
                'name' => 'synced_at',
                'label' => 'Last deployment synchronization',
                'value' => $active?->synced_at ?? 'Unavailable',
            ],
            ['name' => 'contract', 'label' => 'Configured contract', 'value' => $address, 'type' => 'address'],
            ['name' => 'owner', 'label' => 'Contract owner', 'value' => $info['owner'] ?? null, 'type' => 'address'],
            [
                'name' => 'issuer',
                'label' => 'System issuer wallet',
                'value' => $info['issuer'] ?? null,
                'type' => 'address',
            ],
            [
                'name' => 'balance',
                'label' => 'Issuer balance',
                'value' => isset($info['balance']) ? $info['balance'] . ' ETH' : null,
            ],
            [
                'name' => 'authorization',
                'label' => 'Issuer authorization',
                'value' => isset($info['issuerAuthorized'])
                    ? ($info['issuerAuthorized']
                        ? 'Authorized'
                        : 'Unauthorized')
                    : null,
            ],
        ];

        // ---- Operational controls ----
        $canPause = !$problem && !empty($info['isOwner']);
        $canRecover = !$problem;
        $canRetry = $canRecover &&
            ($network !== 'mainnet' || config('blockchain.mainnet_writes_enabled')) &&
            (!empty($info['issuerAuthorized']) || !empty($info['isOwner']));

        $actions = [
            [
                'title' => $requestPause ? 'Pause recording' : 'Resume recording',
                'label' =>
                    $pendingControl !== null
                        ? 'Recover ' . ($requestPause ? 'pause' : 'resume') . ' confirmation'
                        : ($requestPause
                            ? 'Pause blockchain recording'
                            : 'Resume blockchain recording'),
                'description' => $requestPause
                    ? 'Stops new permits from being written. Existing permits can still be verified and revoked.'
                    : 'Resumes issuance and queues permits held during the pause.',
                'url' => route('admin.smart-contracts.pause'),
                'message' => $requestPause
                    ? 'Pause new issuance? Existing permits can still be verified and revoked.'
                    : 'Resume issuance and queue permits held during the pause?',
                'enabled' => $canPause,
                'busy' => 'Updating recording state…',
                'pause' => true,
            ],
            [
                'title' => 'Retry failed or stalled',
                'label' => 'Retry failed transactions',
                'description' => 'Checks earlier attempts and retries eligible unsent, failed, or stalled transactions.',
                'url' => route('admin.smart-contracts.recovery', 'retry'),
                'message' => 'Check earlier attempts and retry eligible unsent, failed, or stalled transactions?',
                'enabled' => $canRetry,
                'busy' => 'Requesting retry…',
            ],
            [
                'title' => 'Recover pending',
                'label' => 'Recover pending transactions',
                'description' => 'Looks up confirmations and missing transaction hashes.',
                'url' => route('admin.smart-contracts.recovery', 'recover'),
                'message' => 'Look up existing blockchain confirmations and update the ledger?',
                'enabled' => $canRecover,
                'busy' => 'Requesting confirmation checks…',
            ],
        ];

        // ---- Tables ----
        $deploymentHeads = ['Version', 'Network', 'Contract', 'Creation Transaction', 'Deployed'];
    @endphp

    <div class="admin-module space-y-4">
        @if ($problem)
            <p role="alert"
                class="rounded-lg border border-amber-400 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
                {{ $problem }}
            </p>
        @endif

        {{-- Blockchain overview --}}
        <div
            class="grid grid-cols-2 overflow-hidden rounded-xl border border-slate-200 bg-white lg:grid-cols-4 dark:border-slate-700 dark:bg-slate-900">
            @foreach ($overview as $item)
                <x-admin.stat-card :label="$item['label']" :value="$item['value']" :subtitle="$item['subtitle']" :value-class="$item['valueClass']">
                    <x-slot:icon>
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            {!! $item['icon'] !!}
                        </svg>
                    </x-slot:icon>
                </x-admin.stat-card>
            @endforeach
        </div>

        <section class="{{ $panel }}" aria-labelledby="processing-health">
            <h2 id="processing-health" class="{{ $heading }}">Processing health</h2>
            <p class="{{ $subheading }}">Manila time. Refresh status to check again. Heartbeats show process activity. Check the ledger for transaction results.</p>
            <dl class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($health['signals'] as $signal)
                    <div>
                        <dt class="{{ $subheading }}">{{ $signal['label'] }}</dt>
                        <dd class="mt-1">
                            <x-tables.badge :variant="match ($signal['status']) { 'Recent' => 'success', 'Overdue' => 'danger', default => 'neutral' }">{{ $signal['status'] }}</x-tables.badge>
                            <span class="mt-1 block text-xs">{{ $signal['last']?->format('M j, Y g:i A') ?? 'No heartbeat available' }}</span>
                        </dd>
                    </div>
                @endforeach
                <div>
                    <dt class="{{ $subheading }}">Overdue submissions</dt>
                    <dd class="mt-1 text-sm font-semibold">{{ number_format($health['stalled']) }}</dd>
                    <dd class="mt-1 text-xs">Over {{ config('blockchain.stalled_minutes') }} minutes with a known submission time</dd>
                </div>
                <div>
                    <dt class="{{ $subheading }}">Last confirmation</dt>
                    <dd class="mt-1 text-sm font-semibold">{{ $health['last']?->format('M j, Y g:i A') ?? 'None recorded' }}</dd>
                    <dd class="mt-1 text-xs">{{ $active ? 'Active registry' : 'All registries' }} · issuance or revocation</dd>
                </div>
            </dl>
            @if ($health['warnings'] || $health['stalled'])
                <ul role="status" class="mt-4 list-disc rounded-lg border border-amber-300 bg-amber-50 py-3 pe-4 ps-8 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
                    @foreach ($health['warnings'] as $warning)
                        <li>{{ $warning }}</li>
                    @endforeach
                    @if ($health['stalled'])
                        <li>Check the existing transaction receipts before requesting a retry.</li>
                    @endif
                </ul>
            @endif
        </section>

        {{-- Active contract + operational controls --}}
        <div class="grid gap-4 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">

            {{-- Left column: needs attention above the active contract --}}
            <div class="min-w-0 space-y-4">
                {{-- Needs attention: counts per actionable state, each opens the ledger filtered --}}
                <section class="{{ $panel }}">
                    <h2 class="{{ $heading }}">Needs Attention</h2>
                    <p class="{{ $subheading }}">
                        {{ $active ? 'Counts cover the active registry and unassigned records on its network.' : 'No active deployment. Counts cover all registries.' }}
                        @if ($canViewLedger)
                            Links show this status across all registries.
                        @endif
                    </p>

                    <div
                        class="mt-3 grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-slate-200 bg-slate-200 lg:grid-cols-4 dark:border-slate-700 dark:bg-slate-700">
                        @foreach ($attentionLabels as $state => $label)
                            @php $count = $attention[$state] ?? 0; @endphp

                            <{{ $canViewLedger ? 'a' : 'div' }}
                                @if ($canViewLedger) href="{{ route('admin.blockchain-ledger.index', ['status' => $state]) }}" @endif
                                class="flex items-center justify-between gap-2 bg-white px-4 py-3 text-sm hover:bg-slate-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-(--blue-500) dark:bg-slate-900 dark:hover:bg-slate-800">
                                <span class="text-slate-600 dark:text-slate-300">{{ $label }}</span>
                                <span
                                    class="text-base font-semibold {{ $count > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-slate-100' }}">{{ number_format($count) }}</span>
                            </{{ $canViewLedger ? 'a' : 'div' }}>
                        @endforeach
                    </div>
                </section>

                {{-- Active contract --}}
                <section class="{{ $panel }}">
                    <h2 class="{{ $heading }}">Active Smart Contract</h2>
                    <p class="{{ $subheading }}">Registry, wallets, and authorization for the contract in use.</p>

                    <div class="mt-3 grid gap-x-4 gap-y-3 md:grid-cols-2">
                        @foreach ($details as $item)
                            @php
                                $isAddress = ($item['type'] ?? null) === 'address';
                                $url = $isAddress ? $link($network, 'address', (string) $item['value']) : null;
                            @endphp

                            {{-- A lone last field spans the full row so no gap is left --}}
                            <div class="min-w-0 md:[&:last-child:nth-child(odd)]:col-span-2">
                                <x-form.input :name="'detail_' . $item['name']" :label="$item['label']" :value="$item['value'] ?? 'Unknown'" :use-old="false"
                                    :raised="true" :light="true" readonly
                                    class="h-12! {{ $isAddress ? 'font-mono sm:text-xs!' : '' }} read-only:cursor-default! read-only:opacity-100!">
                                    @if ($url)
                                        <a href="{{ $url }}" target="_blank" rel="noopener"
                                            class="mt-0.5 inline-block text-xs font-medium text-[#17325c] hover:underline dark:text-slate-300">
                                            View on explorer
                                        </a>
                                    @endif
                                </x-form.input>
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>

            {{-- Operational controls --}}
            <section class="{{ $panel }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="{{ $heading }}">Operational Controls</h2>
                        <p class="{{ $subheading }}">Pause recording and recover transactions that did not confirm.</p>
                    </div>

                    @if (auth()->user()->hasPermission('audit.view'))
                        <a class="text-sm font-medium text-[#17325c] hover:underline dark:text-slate-300"
                            href="{{ route('admin.audit-logs.index', ['action' => 'registry_operations']) }}">
                            View audit logs
                        </a>
                    @endif
                </div>


                @if ($isAdmin)
                    <div class="mt-3 grid gap-2.5 md:grid-cols-3 xl:grid-cols-1">
                        @foreach ($actions as $action)
                            <form method="POST" action="{{ $action['url'] }}" data-confirm-label="{{ $action['label'] }}"
                                data-confirm-title="{{ $action['label'] }}"
                                data-confirm-text="{{ $action['message'] }}"
                                data-busy="{{ $action['busy'] }}"
                                class="flex flex-col justify-between gap-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                                @csrf
                                @if ($action['pause'] ?? false)
                                    <input type="hidden" name="paused" value="{{ $requestPause ? 1 : 0 }}">
                                @endif

                                <div>
                                    <h3 class="text-sm font-semibold">{{ $action['title'] }}</h3>
                                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                        {{ $action['description'] }}</p>
                                </div>

                                <button class="{{ $button }} w-full"
                                    @disabled(!$action['enabled'])>
                                    <span data-action-label>{{ $action['label'] }}</span>
                                    <span class="ml-2" data-action-spinner hidden><x-loading-indicator /></span>
                                </button>
                            </form>
                        @endforeach
                    </div>

                    @if (!$problem && empty($info['isOwner']))
                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                            The contract owner controls pause and resume.
                        </p>
                    @endif
                @else
                    <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">Your role has monitoring access.</p>
                @endif
            </section>
        </div>

        {{-- Deployment history --}}
        <x-tables.card title="Contract Deployment History" description="Every version of the permit registry deployed."
            :paginator="$deployments" :searchable="false" item-label="deployments">
            <x-slot:toolbar>
                <div class="flex flex-wrap gap-2">
                    @php
                        $deploymentParams = request()->only(['from', 'to', 'sort', 'full']);
                    @endphp
                    <x-tables.date-filter :action="route('admin.smart-contracts.index')" :params="$deploymentParams" />
                    <x-tables.sort :action="route('admin.smart-contracts.index')" :params="$deploymentParams" />
                </div>
            </x-slot:toolbar>
            <x-tables.table :heads="$deploymentHeads" :empty="$deployments->isEmpty()" message="No deployments recorded."
                hint="Deployments appear here once the registry is deployed.">
                @foreach ($deployments as $row)
                    <x-tables.row>
                        <td data-title>{{ $row->version }}</td>
                        <td data-side="right">
                            <x-tables.badge variant="neutral">{{ ucfirst($row->network) }}</x-tables.badge>
                        </td>

                        @foreach (['address' => ['Contract', $row->contract_address], 'tx' => ['Creation transaction', $row->deploy_tx_hash]] as $kind => [$label, $value])
                            <td data-label="{{ $label }}">
                                @if ($url = $link($row->network, $kind, $value))
                                    <a class="{{ $mono }}" title="{{ $value }}" href="{{ $url }}"
                                        target="_blank" rel="noopener">{{ $short($value) }}</a>
                                @else
                                    <span class="text-slate-400">Unavailable</span>
                                @endif
                            </td>
                        @endforeach

                        <td data-date data-label="Deployed" class="sm:whitespace-nowrap">
                            {{ $row->deployed_at?->format('M j, Y') ?? 'Unknown' }}
                        </td>
                    </x-tables.row>
                @endforeach
            </x-tables.table>
        </x-tables.card>
    </div>
