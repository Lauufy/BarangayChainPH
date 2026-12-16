<?php

namespace App\Http\Controllers\Citizen;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PaymentSetting;
use App\Models\ServiceRequest;
use App\Services\PaymentService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        return view('citizen.payments.index', [
            'payments' => $request->boolean('full') ? $this->history($request) : null,
        ]);
    }

    public function table(Request $request): View
    {
        return view('citizen.payments.partials.table', ['payments' => $this->history($request)]);
    }

    private function history(Request $request): LengthAwarePaginator
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:2147483647']]);

        return Payment::query()
            ->whereHas('application', fn ($query) => $query->visibleToCitizen($request->user()))
            ->with('application')
            ->latest()->orderByDesc('id')
            ->paginate(10)
            ->setPath(route('citizen.payments.index'))
            ->appends($request->boolean('full') ? ['full' => 1] : []);
    }

    public function panel(Request $request, ServiceRequest $serviceRequest)
    {
        abort_unless($serviceRequest->status === ServiceRequest::APPROVED && ServiceRequest::visibleToCitizen($request->user())->whereKey($serviceRequest->id)->exists(), 404);

        return response()->view('citizen.applications.partials.payment-panel', ['application' => $serviceRequest])
            ->header('Cache-Control', 'private, no-store');
    }

    public function qr(Request $request, ?PaymentSetting $option = null)
    {
        $option ??= PaymentSetting::findOrFail(1);
        abort_unless($option->active || $request->user()->isAdmin(), 404);
        abort_if($request->has('revision') && $request->integer('revision') !== $option->revision, 404);
        $path = $option->qr_path;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function store(Request $request, ServiceRequest $serviceRequest, PaymentService $payments)
    {
        abort_unless(ServiceRequest::visibleToCitizen($request->user())->whereKey($serviceRequest->id)->exists(), 404);
        $data = $request->validate([
            'option_id' => ['required', 'integer'],
            'revision' => ['required', 'integer'],
            'amount' => ['required', 'integer', 'min:1'],
            'reference' => ['required', 'string', 'max:100', 'regex:/^[a-zA-Z0-9]+(?:[ -][a-zA-Z0-9]+)*$/D'],
            'screenshot' => PaymentService::IMAGE,
        ]);
        $reference = strtoupper(str_replace([' ', '-'], '', $data['reference']));
        try {
            $payments->storeImage($data['screenshot'], function ($path) use ($serviceRequest, $data, $payments, $reference) {
                $locked = $payments->open($serviceRequest, (int) $data['amount']);
                $option = PaymentSetting::where('active', true)->where('revision', $data['revision'])->lockForUpdate()->find($data['option_id']);
                if (! $option) {
                    throw ValidationException::withMessages(['payment' => 'Payment details are unavailable. Contact the barangay office.']);
                }
                $payments->record($locked, $reference, $path, $option);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['reference' => 'This reference has already been submitted. Contact the office if you already paid.']);
        }

        if ($request->expectsJson()) {
            return response()->json(['submitted' => true]);
        }

        return back()->with('success', 'Payment submitted for verification.');
    }
}
