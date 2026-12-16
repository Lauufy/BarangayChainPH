<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Services\PaymentService;
use App\Support\AdminTableQuery;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->query('tab') === 'receipts' ? 'receipts' : 'verification';
        $receipts = $tab === 'receipts';
        $choices = $receipts ? ['cash' => 'Cash', 'qr' => 'QR payment'] : ['small' => 'Below ₱100', 'large' => '₱100 or more'];
        $filters = $request->validate(AdminTableQuery::rules($request->query()) + [
            'filter' => ['nullable', 'string', Rule::in(array_keys($choices))],
            'search' => ['nullable', 'string', 'max:120'],
        ]);
        $query = Payment::with('application.discount')->where('status', $receipts ? 'paid' : 'for_verification');
        $date = $receipts ? 'reviewed_at' : 'created_at';
        AdminTableQuery::dates($query, $filters, $date);
        if ($filter = $filters['filter'] ?? null) {
            if ($receipts) {
                $query->where('method', $filter);
            } else {
                $query->where('amount', $filter === 'small' ? '<' : '>=', 10000);
            }
        }
        $search = AdminTableQuery::search($request);
        if ($search !== '') {
            $query->where(function ($matches) use ($search) {
                AdminTableQuery::matches($matches, $search, ['reference', 'receipt_number', 'method_name', 'method']);
                $matches->orWhereHas('application', fn ($application) => AdminTableQuery::matches(
                    $application, $search, ['reference_number', 'applicant_name']
                ));
            });
        }
        $payments = AdminTableQuery::order($query, $filters, $date)->paginate(10)->withQueryString();

        $stats = Payment::managementStats();

        return view('admin.payments.index', compact('payments', 'tab', 'choices', 'filters', 'stats'));
    }

    public function proof(Payment $payment)
    {
        abort_unless($payment->proof_path && Storage::disk('local')->exists($payment->proof_path), 404);

        return Storage::disk('local')->response($payment->proof_path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function review(Request $request, Payment $payment, PaymentService $payments)
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'exclude_unless:decision,reject|required|string|max:500']);
        $payments->review($payment, $data['reason'] ?? null);

        return back()->with('success', $data['decision'] === 'approve' ? 'Payment approved.' : 'Payment rejected.');
    }

    public function cash(Request $request, ServiceRequest $serviceRequest, PaymentService $payments)
    {
        $data = $request->validate(['amount' => 'required|integer|min:1']);
        DB::transaction(fn () => $payments->record($payments->open($serviceRequest, (int) $data['amount'])));

        return back()->with('success', 'Cash payment recorded.');
    }

    public function discount(Request $request, ServiceRequest $serviceRequest, PaymentService $payments)
    {
        $data = $request->validate(['amount' => 'required|integer|min:1', 'discount_id' => 'required|integer|exists:discounts,id']);
        $payments->discount($serviceRequest, (int) $data['amount'], Discount::findOrFail($data['discount_id']));

        return back()->with('success', 'Discount applied.');
    }
}
