<?php

namespace App\Http\Controllers\Citizen;

use App\Http\Controllers\Controller;
use App\Models\ServiceRequest;
use App\Models\Ticket;
use App\Services\PostTicketMessage;
use App\Support\ConversationPaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function __construct(private PostTicketMessage $postMessage) {}

    public function tickets(Request $request): View
    {
        $tickets = Ticket::where('user_id', $request->user()->id)
            ->whereNull('service_request_id')->with('latestMessage')->latest('updated_at')->paginate(15);

        return view('citizen.tickets.index', compact('tickets'));
    }

    private function helpReasons(): array
    {
        return [
            'Status or delay',
            'Requirements or fees',
            'Submit or upload',
            'Fix my details',
            'Download or print',
            'Verify a document',
            'Sign-in or ID check',
            'Other',
        ];
    }

    public function create(Request $request): View
    {
        $application = $this->helpApplication($request);
        $submissionToken = $request->old('submission_token');

        return view('citizen.tickets.create', [
            'reasons' => $this->helpReasons(),
            'application' => $application,
            'submissionToken' => Str::isUuid($submissionToken) ? $submissionToken : (string) Str::uuid(),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $application = $this->helpApplication($request);
        $ticket = new Ticket(['user_id' => $request->user()->id, 'status' => Ticket::OPEN]);
        $summary = '';
        if ($application || $request->hasAny(['first_name', 'last_name', 'email', 'service', 'subject'])) {
            $details = $request->validate([
                'service' => ['required', 'string', Rule::in($this->helpReasons())],
                'body' => ['required', 'string', 'max:1000'],
            ], [
                'service.required' => 'Select a reason.',
                'service.in' => 'Select a reason from the list.',
            ]);
            $summary = 'Reason: '.$details['service']."\n\nPurpose: ";
        }

        if ($application) {
            $summary = 'Request ID: '.$application->reference_number."\n\n".$summary;
            $url = $this->postApplicationHelp($request, $ticket, $application, $summary);
        } else {
            $this->postMessage->handle($request, $ticket, $summary);
            $url = $ticket->citizenUrl();
        }

        return $request->expectsJson()
            ? response()->json(['url' => $url])
            : redirect()->to($url);
    }

    private function helpApplication(Request $request): ?ServiceRequest
    {
        $context = $request->validate(['application' => ['sometimes', 'required', 'string', 'max:255']]);

        if (! isset($context['application'])) {
            return null;
        }

        return ServiceRequest::query()->visibleToCitizen($request->user())
            ->where('reference_number', $context['application'])
            ->whereHas('ticket', fn ($ticket) => $ticket->whereBelongsTo($request->user())->where('status', Ticket::CLOSED))
            ->firstOrFail();
    }

    private function postApplicationHelp(Request $request, Ticket $ticket, ServiceRequest $application, string $summary): string
    {
        $data = $request->validate(
            ['submission_token' => ['required', 'uuid']],
            ['submission_token.*' => 'Reopen the help request form and try sending your message again.'],
        );
        $key = 'application-help:'.$ticket->user_id.':'.$application->id.':'.$data['submission_token'];

        $url = Cache::lock($key.':lock', 60)->get(function () use ($key, $request, $ticket, $summary): string {
            return Cache::remember($key, now()->addHour(), function () use ($request, $ticket, $summary): string {
                $this->postMessage->handle($request, $ticket, $summary);

                return $ticket->citizenUrl();
            });
        });

        if ($url === false) {
            throw ValidationException::withMessages(['submission_token' => 'Your help request is still sending. Please wait a moment and try again.']);
        }

        return $url;
    }

    public function showHelp(Request $request, Ticket $ticket): View
    {
        $this->authorizeHelpTicket($request, $ticket);

        return $this->conversation($ticket);
    }

    public function replyHelp(Request $request, Ticket $ticket): RedirectResponse|JsonResponse
    {
        $this->authorizeHelpTicket($request, $ticket);

        return $this->sendReply($request, $ticket);
    }

    private function authorizeHelpTicket(Request $request, Ticket $ticket): void
    {
        abort_unless($ticket->user_id === $request->user()->id && $ticket->service_request_id === null, 404);
    }

    public function show(Request $request, ServiceRequest $serviceRequest): View
    {
        $ticket = $this->ownedTicket($request, $serviceRequest);

        return $this->conversation($ticket);
    }

    private function conversation(Ticket $ticket): View
    {
        return view('citizen.tickets.show', [
            'application' => $ticket->serviceRequest,
            'ticket' => $ticket,
            'messages' => ConversationPaginator::paginate($ticket->messages(), [
                'user.citizenProfile',
                'user.employeeProfile',
            ]),
        ]);
    }

    public function reply(Request $request, ServiceRequest $serviceRequest): RedirectResponse|JsonResponse
    {
        $ticket = $this->ownedTicket($request, $serviceRequest);

        return $this->sendReply($request, $ticket);
    }

    private function sendReply(Request $request, Ticket $ticket): RedirectResponse|JsonResponse
    {
        abort_unless($ticket->status === Ticket::OPEN, 403, 'This ticket is closed.');

        $this->postMessage->handle($request, $ticket);

        return $request->expectsJson()
            ? response()->json(['url' => $ticket->citizenUrl()])
            : redirect()->to($ticket->citizenUrl());
    }

    // Only the owner can open the ticket (same idea as authorizeOwner)
    private function ownedTicket(Request $request, ServiceRequest $serviceRequest): Ticket
    {
        $ticket = $serviceRequest->ticket()->firstOrFail();

        abort_unless($ticket->user_id === $request->user()->id, 404);

        return $ticket;
    }
}
