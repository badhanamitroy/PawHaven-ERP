<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PaymentRefundTransaction;
use App\Services\PaymentRefundService;
use App\Services\PaymentTransactionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentRefundController extends Controller
{
    public function request(Request $request, Order $order, PaymentRefundService $refunds, PaymentTransactionService $payments): RedirectResponse
    {
        Gate::authorize('view', $order);
        $validated = $request->validate([
            'payment_transaction_id' => ['required', 'integer'],
            'refund_submission_key' => ['required', 'uuid'],
            'refund_amount' => ['required', 'string', 'regex:/^(0|[1-9][0-9]*)(\.[0-9]{1,2})?$/'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $payment = $order->paymentTransactions()->findOrFail((int) $validated['payment_transaction_id']);

        $refunds->request(
            $payment,
            $request->user(),
            $payments->amountToMinor($validated['refund_amount']),
            $validated['reason'],
            $validated['refund_submission_key'],
        );

        return back()->with('success', 'Refund request recorded for independent review. It is not counted as refunded yet.');
    }

    public function approve(Request $request, PaymentRefundTransaction $refund, PaymentRefundService $refunds): RedirectResponse
    {
        $validated = $request->validate([
            'approval_note' => ['required', 'string', 'max:1000'],
            'redirect_to' => ['nullable', 'string', 'in:order,queue'],
        ]);
        $approved = $refunds->approve($refund, $request->user(), $validated['approval_note']);

        return $this->redirectAfterAction($request, (int) $approved->paymentTransaction->order_id, $validated['redirect_to'] ?? null)
            ->with('success', 'Refund request approved for payout.');
    }

    public function complete(Request $request, PaymentRefundTransaction $refund, PaymentRefundService $refunds): RedirectResponse
    {
        $validated = $request->validate([
            'refund_method' => ['required', 'string', Rule::in(array_keys(PaymentRefundService::PAYOUT_METHODS))],
            'external_reference' => ['nullable', 'string', 'max:120'],
            'completion_note' => ['required', 'string', 'max:1000'],
            'redirect_to' => ['nullable', 'string', 'in:order,queue'],
        ]);
        $completed = $refunds->complete(
            $refund,
            $request->user(),
            $validated['refund_method'],
            $validated['external_reference'] ?? null,
            $validated['completion_note'],
        );

        return $this->redirectAfterAction($request, (int) $completed->paymentTransaction->order_id, $validated['redirect_to'] ?? null)
            ->with('success', 'Refund payout completion recorded.');
    }

    public function reject(Request $request, PaymentRefundTransaction $refund, PaymentRefundService $refunds): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_note' => ['required_without:approval_note', 'nullable', 'string', 'max:1000'],
            'approval_note' => ['nullable', 'string', 'max:1000'],
            'redirect_to' => ['nullable', 'string', 'in:order,queue'],
        ]);
        $note = (string) ($validated['rejection_note'] ?? $validated['approval_note'] ?? '');
        $rejected = $refunds->reject($refund, $request->user(), $note);

        return $this->redirectAfterAction($request, (int) $rejected->paymentTransaction->order_id, $validated['redirect_to'] ?? null)
            ->with('success', 'Refund request rejected and recorded.');
    }

    private function redirectAfterAction(Request $request, int $orderId, ?string $redirectTo): RedirectResponse
    {
        if ($redirectTo === 'queue') {
            return redirect()->route('admin.refunds.index', array_filter([
                'status' => $request->input('queue_status'),
            ]));
        }

        return redirect()->route('admin.orders.show', $orderId);
    }
}
