<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Lease;
use App\Models\RentPayment;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Razorpay\Api\Api as RazorpayApi;
use Razorpay\Api\Errors\SignatureVerificationError;

class RentPaymentController extends Controller
{
    /**
     * The legacy app had one `last_payment_status` field, so it could never
     * show real history. Here it's a real ledger, keyed off the lease
     * (not the tenant profile directly) so sequential leases each get
     * their own history — this lets the listing owner (or staff) mark a
     * month paid, or add a new one.
     */
    public function index(Request $request, Lease $lease)
    {
        $this->authorize('manage', $lease);

        return ApiResponse::ok($lease->rentPayments()->orderByDesc('period_month')->get()->map($this->present(...)));
    }

    public function markPaid(Request $request, RentPayment $rentPayment)
    {
        $this->authorize('manage', $rentPayment->lease);

        $rentPayment->update(['status' => 'paid', 'paid_at' => now()]);

        return ApiResponse::ok($this->present($rentPayment));
    }

    public function store(Request $request, Lease $lease)
    {
        $this->authorize('manage', $lease);

        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'period_month' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'status' => ['nullable', 'in:due,paid,overdue'],
        ]);

        // Not updateOrCreate(): its search predicate is a plain date string,
        // but the `date`-cast column stores a full datetime string, so the
        // equality check never matches an existing row and every repeat
        // write for the same period throws a unique-constraint violation
        // instead of updating it. whereDate() compares correctly either way.
        $periodMonth = date('Y-m-01', strtotime($data['period_month']));
        // Defaults to the 5th of the rent month when the PM doesn't set one explicitly.
        $dueDate = $data['due_date'] ?? date('Y-m-05', strtotime($periodMonth));
        $attrs = [
            'amount' => $data['amount'],
            'status' => $data['status'] ?? 'due',
            'paid_at' => ($data['status'] ?? 'due') === 'paid' ? now() : null,
        ];

        $payment = $lease->rentPayments()->whereDate('period_month', $periodMonth)->first();
        if ($payment) {
            $payment->update($attrs + (isset($data['due_date']) ? ['due_date' => $dueDate] : []));
        } else {
            $payment = $lease->rentPayments()->create(['period_month' => $periodMonth, 'due_date' => $dueDate] + $attrs);
        }

        return ApiResponse::ok($this->present($payment), status: 201);
    }

    /**
     * Tenant-initiated online payment, alongside the PM's manual "Mark paid" above —
     * this doesn't replace it (cash/offline collection stays supported). Creates a
     * Razorpay order for one due/overdue payment; the frontend opens Razorpay's
     * Checkout against it, and the webhook below is what actually marks it paid
     * (never trust the client-side "success" callback alone for that).
     */
    public function createOrder(Request $request, RentPayment $rentPayment)
    {
        $this->authorize('view', $rentPayment->lease);

        if ($rentPayment->status === 'paid') {
            return ApiResponse::error('already_paid', 'This payment has already been made.', 422);
        }

        if (! config('services.razorpay.key_id')) {
            return ApiResponse::error('razorpay_not_configured', 'Online rent payment is not set up yet.', 503);
        }

        $api = new RazorpayApi(config('services.razorpay.key_id'), config('services.razorpay.key_secret'));

        $order = $api->order->create([
            'amount' => $rentPayment->amount * 100, // Razorpay works in paise, not rupees.
            'currency' => 'INR',
            'receipt' => "rent-payment-{$rentPayment->id}",
            'notes' => ['rent_payment_id' => $rentPayment->id],
        ]);

        $rentPayment->update(['razorpay_order_id' => $order->id]);

        return ApiResponse::ok([
            'order_id' => $order->id,
            'amount' => $rentPayment->amount * 100,
            'currency' => 'INR',
            'key_id' => config('services.razorpay.key_id'),
        ]);
    }

    /**
     * Razorpay calls this directly — no user session, so signature verification
     * (not auth middleware) is what proves the request is genuinely from Razorpay.
     * Route is registered outside auth:sanctum for exactly this reason.
     */
    public function handleWebhook(Request $request, NotificationDispatcher $notifications)
    {
        $signature = $request->header('X-Razorpay-Signature');
        $webhookSecret = config('services.razorpay.webhook_secret');

        if (! $signature || ! $webhookSecret) {
            return ApiResponse::error('invalid_signature', 'Missing signature.', 400);
        }

        try {
            (new RazorpayApi(config('services.razorpay.key_id'), config('services.razorpay.key_secret')))
                ->utility->verifyWebhookSignature($request->getContent(), $signature, $webhookSecret);
        } catch (SignatureVerificationError $e) {
            return ApiResponse::error('invalid_signature', 'Signature verification failed.', 400);
        }

        $payload = $request->input('payload.payment.entity', []);
        if (($request->input('event') !== 'payment.captured') || empty($payload['order_id'])) {
            return ApiResponse::ok(['handled' => false]);
        }

        $rentPayment = RentPayment::where('razorpay_order_id', $payload['order_id'])->first();
        if (! $rentPayment || $rentPayment->status === 'paid') {
            return ApiResponse::ok(['handled' => false]);
        }

        $rentPayment->update([
            'status' => 'paid',
            'paid_at' => now(),
            'razorpay_payment_id' => $payload['id'] ?? null,
        ]);

        if ($tenantUser = $rentPayment->lease?->tenantProfile?->user) {
            $notifications->notify($tenantUser, 'lease', 'Rent payment received', "Your rent payment of ₹{$rentPayment->amount} has been received.");
        }

        return ApiResponse::ok(['handled' => true]);
    }

    private function present(RentPayment $p): array
    {
        return [
            'id' => $p->id,
            'lease_id' => $p->lease_id,
            'period_month' => $p->period_month->toDateString(),
            'due_date' => $p->due_date?->toDateString(),
            'amount' => $p->amount,
            'status' => $p->status,
            'paid_at' => $p->paid_at?->toIso8601String(),
        ];
    }
}
