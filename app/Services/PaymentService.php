<?php

namespace App\Services;

use App\Models\Discount;
use App\Models\Payment;
use App\Models\PaymentSetting;
use App\Models\ServiceRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public const IMAGE = ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

    public function __construct(private AuditLogger $audit) {}

    public static function units(string $value): int
    {
        [$whole,$fraction] = array_pad(explode('.', $value), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public function storeImage(UploadedFile $image, callable $save): void
    {
        $path = $image->store('payments', 'local');
        if (! $path) {
            throw ValidationException::withMessages(['payment' => 'The image could not be saved. Please retry.']);
        }
        try {
            DB::transaction(fn () => $save($path));
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    public function open(ServiceRequest $request, int $amount): ServiceRequest
    {
        $locked = ServiceRequest::lockForUpdate()->findOrFail($request->id);
        if ($locked->status !== ServiceRequest::APPROVED || ! in_array($locked->payment_status, ['unpaid', 'rejected'], true)
            || $locked->total_due !== $amount || $amount <= 0) {
            throw ValidationException::withMessages(['payment' => 'The amount or status changed. Refresh and check the request before continuing.']);
        }

        return $locked;
    }

    public function discount(ServiceRequest $request, int $amount, Discount $discount): void
    {
        DB::transaction(function () use ($request, $amount, $discount) {
            $locked = $this->open($request, $amount);
            if ($locked->discount_id || $locked->payments()->exists()) {
                throw ValidationException::withMessages(['discount_id' => 'Apply one discount before the first payment submission.']);
            }
            $this->applyToLockedRequest($locked, $discount->id);
            $locked->save();
        });
    }

    public function applySeniorCedula(ServiceRequest $locked): void
    {
        $discount = Discount::where('name', Discount::SENIOR_CEDULA)->lockForUpdate()->first();
        if (! $discount || ! $discount->final_price || $discount->value !== Discount::SENIOR_PRICE
            || $discount->service_type !== ServiceRequest::COMMUNITY_TAX_CERTIFICATE) {
            throw ValidationException::withMessages(['discount_id' => 'The senior Cedula rate needs administrator review. Approval was paused.']);
        }

        if (! $locked->qualifiesForSeniorCedula()) {
            throw ValidationException::withMessages(['discount_id' => 'The applicant does not qualify for the senior Cedula rate.']);
        }
        $this->recordDiscount($locked, $discount);
    }

    /** Both approval and pre-payment edits hold the request row lock. */
    public function applyToLockedRequest(ServiceRequest $locked, int $discountId): void
    {
        $discount = Discount::lockForUpdate()->findOrFail($discountId);
        if ($discount->automatic()) {
            throw ValidationException::withMessages(['discount_id' => 'The senior Cedula rate is applied automatically at approval.']);
        }
        $this->recordDiscount($locked, $discount);
    }

    private function recordDiscount(ServiceRequest $locked, Discount $discount): void
    {
        $locked->total_due = $discount->total($locked->service_type, $locked->original_fee);
        $locked->discount_id = $discount->id;
        $locked->discount_name = $discount->name;
        $locked->discount_amount = $locked->original_fee - $locked->total_due;
        $locked->payment_status = $locked->total_due ? 'unpaid' : 'free';
        $this->audit->log('discount_applied', $locked, [], $locked->only('discount_id', 'discount_name', 'discount_amount', 'total_due') + ['automatic' => $discount->automatic()]);
    }

    // Called inside the upload or cash transaction with the request row locked.
    public function record(ServiceRequest $locked, ?string $reference = null, ?string $path = null, ?PaymentSetting $option = null): void
    {
        $cash = $reference === null;
        abort_if($cash && $locked->submission_channel !== 'walk_in', 403);
        $locked->payment_status = $cash ? 'paid' : 'for_verification';
        $payment = $locked->payments()->create([
            'method' => $cash ? 'cash' : 'qr', 'status' => $locked->payment_status, 'amount' => $locked->total_due,
            'payment_setting_id' => $option?->id, 'method_name' => $option?->name,
            'reference' => $reference, 'proof_path' => $path, 'submitted_by' => auth()->id(),
            'reviewed_by' => $cash ? auth()->id() : null, 'reviewed_at' => $cash ? now('UTC') : null,
        ]);
        $payment->issueReceipt();
        $locked->save();
        $this->audit->log($cash ? 'cash_received' : 'payment_submitted', $payment, [], $payment->only('service_request_id', 'amount', 'status'));
    }

    public function review(Payment $payment, ?string $reason): void
    {
        DB::transaction(function () use ($payment, $reason) {
            $locked = ServiceRequest::lockForUpdate()->findOrFail($payment->service_request_id);
            $attempt = Payment::lockForUpdate()->findOrFail($payment->id);
            if ($locked->status !== ServiceRequest::APPROVED || $locked->payment_status !== 'for_verification'
                || $attempt->status !== 'for_verification' || $attempt->amount !== $locked->total_due) {
                throw ValidationException::withMessages(['payment' => 'This submission is no longer awaiting review.']);
            }
            if ($reason === null && ! Storage::disk('local')->exists($attempt->proof_path)) {
                throw ValidationException::withMessages(['payment' => 'The screenshot is unavailable. Approval stopped.']);
            }
            $locked->payment_status = $reason === null ? 'paid' : 'rejected';
            $attempt->update(['reviewed_by' => auth()->id(), 'reviewed_at' => now('UTC'), 'reason' => $reason, 'status' => $locked->payment_status]);
            $locked->save();
            $attempt->issueReceipt();
            $this->audit->log($reason === null ? 'payment_approved' : 'payment_rejected', $attempt, [], $attempt->only('service_request_id', 'amount', 'status'));
        });
    }
}
