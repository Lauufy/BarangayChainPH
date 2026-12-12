<x-tables.card live-query="communications" :paginator="$showingTickets ? $tickets : $contactMessages" :searchable="false"
    :item-label="$showingTickets ? 'tickets' : 'inquiries'" :per-page-options="[10, 15, 25, 50]">
    @php
        $tabs = [
            'tickets' => ['label' => 'Ticket Messages', 'icon' => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z'],
            'inquiries' => ['label' => 'Website Inquiries', 'icon' => 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z M22 7l-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7'],
        ];
    @endphp
    <x-tables.toolbar key="communications" :search-url="route('admin.contact-messages.sections.table')"
        :date-action="route(request()->boolean('full') ? 'admin.contact-messages.sections.table' : 'admin.contact-messages.index')"
        :tabs="$tabs" :active="$activeCommunication" :search="true"
        :search-placeholder="$showingTickets ? 'Search citizen or reference' : 'Search name, email, subject, or message'" />

    @if ($showingTickets)
        <x-tables.table :heads="['Citizen', 'Reference', 'Last activity', 'Status', ['label' => 'Action', 'align' => 'center']]"
            :empty="$tickets->isEmpty()" message="No tickets yet.">
            @foreach ($tickets as $ticket)
                <x-tables.row :reference="$ticket->reference()">
                    <td data-title><x-tables.user-cell :name="$ticket->citizenName()" :sub="$ticket->user?->email" /></td>
                    <td data-reference class="text-slate-600">{{ $ticket->reference() }}</td>
                    <td data-date class="text-slate-600">{{ $ticket->updated_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</td>
                    <td data-side="right"><x-tables.badge status :variant="$ticket->status === 'open' ? 'warning' : 'neutral'">{{ $ticket->status }}</x-tables.badge></td>
                    <td data-side="full" class="text-center"><div class="flex justify-center"><x-tables.action label="Open" icon="file-search" :href="route('admin.tickets.show', $ticket)" /></div></td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
    @else
        <x-tables.table :heads="['Sender','Inquiry', 'Service', 'Last activity', 'Status', ['label' => 'Action', 'align' => 'center']]"
            :empty="$contactMessages->isEmpty()" message="No website inquiries yet.">
            @foreach ($contactMessages as $contactMessage)
                @php($awaitingReply = $contactMessage->status === \App\Models\ContactMessage::NEW)
                <x-tables.row>
                    <td data-person><x-tables.user-cell :name="trim($contactMessage->first_name.' '.$contactMessage->last_name)" :sub="$contactMessage->email" /></td>
                    <td data-title class="max-w-xs"><p class="truncate">{{ $contactMessage->subject }}</p><p class="mt-1 truncate text-xs text-slate-500">{{ $contactMessage->body }}</p></td>
                    <td class="text-slate-600">{{ $contactMessage->service }}</td>
                    <td data-date class="text-slate-600 sm:whitespace-nowrap">{{ $contactMessage->updated_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</td>
                    <td data-side="right"><x-tables.badge status :variant="$awaitingReply ? 'warning' : 'success'">{{ $awaitingReply ? 'Awaiting reply' : 'Replied' }}</x-tables.badge></td>
                    <td data-side="full" class="text-center"><div class="flex justify-center"><x-tables.action label="Open" icon="file-search" :href="route('admin.contact-messages.show', $contactMessage)" /></div></td>
                </x-tables.row>
            @endforeach
        </x-tables.table>
    @endif
</x-tables.card>
