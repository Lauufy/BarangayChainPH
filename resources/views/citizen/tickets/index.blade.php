@extends('layouts.help')
@section('title', 'My support tickets')

@section('help-intro')
    <div class="flex flex-wrap items-center justify-between gap-(--gap) text-left">
        <div class="min-w-[min(100%,18rem)] flex-1">
            <h1 class="text-balance text-(length:--fs-display) leading-tight font-bold tracking-tight">My Support Tickets</h1>
            <p class="mt-2 max-w-md text-(length:--fs-base) text-slate-300">
                View your submitted inquiries, track resolution progress, and reply directly to Barangay Help Desk officers.
            </p>
        </div>
        <a href="{{ route('citizen.help.create') }}"
           class="flex h-(--btn) w-full items-center justify-center gap-[0.5em] rounded-lg bg-(--celadon-500) px-[1.4em] text-(length:--fs-sm) font-semibold text-slate-900 hover:bg-(--celadon-500)/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--celadon-500) sm:w-auto sm:shrink-0">
            <span aria-hidden="true" class="text-lg leading-none">+</span>
            New Support Ticket
        </a>
    </div>
@endsection

@section('help-content')
    @php
        $norm = fn ($s) => str_replace([' ', '-'], '_', strtolower((string) $s));
        $statusVariants = ['open' => 'warning', 'in_review' => 'info', 'resolved' => 'success'];
    @endphp

    <div class="mx-auto max-w-3xl space-y-(--gap)">
        <div>
            <h2 class="text-(length:--fs-lg) font-semibold">Your help tickets</h2>
            <p class="mt-0.5 text-(length:--fs-sm) text-slate-600 dark:text-slate-400">
                Select any ticket below to view the full conversation thread or post a reply.
            </p>
        </div>

        <x-tables.card :searchable="false" :per-page-options="[]">
            <x-tables.table :heads="['Reference', 'Ticket', 'Status', 'Updated', ['label' => 'Actions', 'align' => 'center']]" :empty="$tickets->isEmpty()"
                message="You have no help tickets yet. Open a new support ticket and the Help Desk will reply here.">
                @foreach ($tickets as $ticket)
                    @php
                        $status = $norm($ticket->status);
                        $ref = '#TKT-' . str_pad($ticket->id, 3, '0', STR_PAD_LEFT);
                        $subject = $ticket->subject ?? 'Help ticket #' . $ticket->id;
                        $preview = $ticket->latestMessage?->body
                            ?: ($ticket->latestMessage?->imageContentType() ? 'Photo' : $ticket->latestMessage?->attachment_name);
                    @endphp
                    <x-tables.row :reference="$ref" :person="$subject" :note="$preview">
                        <td data-reference class="whitespace-nowrap font-semibold text-slate-900 dark:text-slate-100">
                            {{ $ref }}
                        </td>
                        <td data-title class="text-slate-600 dark:text-slate-300">
                            <span class="block text-(length:--fs-base) font-semibold text-slate-900 dark:text-slate-100">{{ $subject }}</span>
                            <span class="mt-0.5 line-clamp-2 text-(length:--fs-sm)">{{ $preview }}</span>
                        </td>

                        <x-tables.detail label="Status">
                            <x-tables.badge status :variant="$statusVariants[$status] ?? 'neutral'">
                                {{ ucwords(str_replace('_', ' ', $status)) }}
                            </x-tables.badge>
                        </x-tables.detail>

                        <x-tables.detail data-date label="Updated"
                            class="whitespace-nowrap text-slate-600 dark:text-slate-300">
                            {{ $ticket->updated_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                        </x-tables.detail>

                        <x-tables.detail side="full" class="text-center">
                            <div class="flex flex-wrap items-center justify-center gap-2">
                                <x-tables.action label="Open" icon="message" :href="route('citizen.help.show', $ticket)" />
                            </div>
                        </x-tables.detail>
                    </x-tables.row>
                @endforeach
            </x-tables.table>
        </x-tables.card>

        @if ($tickets->hasPages())
            <div>{{ $tickets->links() }}</div>
        @endif

    </div>
@endsection
