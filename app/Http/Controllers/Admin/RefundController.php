<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentRefundStatus;
use App\Http\Controllers\Controller;
use App\Models\PaymentRefundTransaction;
use App\Services\BusinessAccessService;
use App\Services\PaymentRefundService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RefundController extends Controller
{
    public function index(Request $request, BusinessAccessService $businessAccess): View
    {
        $user = $request->user();
        $membership = $user ? $businessAccess->activeMemberships($user)->first() : null;

        if (! $membership || ! in_array($membership->role, [BusinessAccessService::OWNER, BusinessAccessService::MANAGER], true)) {
            throw new AuthorizationException('Only an active Shop Owner or Branch Manager can access the refund queue.');
        }

        $scopedBase = PaymentRefundTransaction::query()
            ->whereHas('paymentTransaction.order', function (Builder $orderQuery) use ($membership): void {
                $orderQuery->withoutGlobalScopes()
                    ->where('company_id', (int) $membership->company_id)
                    ->whereNull('seller_id')
                    ->whereNull('pet_listing_id');

                if ($membership->role === BusinessAccessService::MANAGER) {
                    $orderQuery->where('branch_id', (int) $membership->branch_id);
                }
            });

        $statusFilter = (string) $request->query('status', 'all');
        $validStatuses = array_map(fn (PaymentRefundStatus $status): string => $status->value, PaymentRefundStatus::cases());
        if ($statusFilter !== 'all' && ! in_array($statusFilter, $validStatuses, true)) {
            $statusFilter = 'all';
        }

        $counts = [
            'all' => (clone $scopedBase)->count(),
            PaymentRefundStatus::Requested->value => (clone $scopedBase)->where('status', PaymentRefundStatus::Requested->value)->count(),
            PaymentRefundStatus::Approved->value => (clone $scopedBase)->where('status', PaymentRefundStatus::Approved->value)->count(),
            PaymentRefundStatus::Refunded->value => (clone $scopedBase)->where('status', PaymentRefundStatus::Refunded->value)->count(),
            PaymentRefundStatus::Rejected->value => (clone $scopedBase)->where('status', PaymentRefundStatus::Rejected->value)->count(),
        ];

        $query = (clone $scopedBase)->with([
            'paymentTransaction.order' => fn ($q) => $q->withoutGlobalScopes()->with('branch'),
            'initiatedBy',
            'approvedBy',
            'completedBy',
            'rejectedBy',
        ]);

        if ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function (Builder $q) use ($search): void {
                if (ctype_digit($search)) {
                    $q->orWhere('id', (int) $search);
                }
                $q->orWhere('external_reference', 'like', "%{$search}%")
                    ->orWhereHas('paymentTransaction.order', function (Builder $oq) use ($search): void {
                        $oq->withoutGlobalScopes()
                            ->where('order_number', 'like', "%{$search}%")
                            ->orWhere('customer_name', 'like', "%{$search}%")
                            ->orWhere('customer_email', 'like', "%{$search}%");
                    });
            });
        }

        $refunds = $query->latest('id')->paginate(15)->withQueryString();
        $payoutMethods = PaymentRefundService::PAYOUT_METHODS;

        return view('admin.refunds.index', compact(
            'refunds',
            'statusFilter',
            'counts',
            'membership',
            'payoutMethods'
        ));
    }
}
