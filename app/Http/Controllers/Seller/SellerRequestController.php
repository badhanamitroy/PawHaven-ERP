<?php

namespace App\Http\Controllers\Seller;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use App\Models\User;
use App\Services\InAppNotificationService;
use App\Services\PaymentTransactionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SellerRequestController extends Controller
{
    /**
     * Display a listing of purchase and adoption requests assigned to the seller.
     */
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $statusFilter = $request->query('status', 'all');
        $paymentFilter = $request->query('payment');

        $query = Order::query()
            ->where('seller_id', $user->id)
            ->with(['items.product', 'petListing.images', 'user'])
            ->latest();

        if ($paymentFilter === 'pending') {
            $query->where('payment_status', PaymentStatus::Pending)
                ->where('status', '!=', OrderStatus::Cancelled);
        } elseif ($paymentFilter === 'paid') {
            $query->where('payment_status', PaymentStatus::Paid);
        }

        match ($statusFilter) {
            'pending' => $query->where('status', OrderStatus::Pending),
            'awaiting' => $query->whereIn('status', [OrderStatus::Pending, OrderStatus::Processing]),
            'processing' => $query->where('status', OrderStatus::Processing),
            'shipped' => $query->where('status', OrderStatus::Shipped),
            'delivered' => $query->where('status', OrderStatus::Delivered),
            'cancelled' => $query->where('status', OrderStatus::Cancelled),
            default => null,
        };

        $orders = $query->paginate(10)->withQueryString();

        $counts = [
            'all' => Order::where('seller_id', $user->id)->count(),
            'pending' => Order::where('seller_id', $user->id)->where('status', OrderStatus::Pending)->count(),
            'awaiting' => Order::where('seller_id', $user->id)->whereIn('status', [OrderStatus::Pending, OrderStatus::Processing])->count(),
            'processing' => Order::where('seller_id', $user->id)->where('status', OrderStatus::Processing)->count(),
            'shipped' => Order::where('seller_id', $user->id)->where('status', OrderStatus::Shipped)->count(),
            'delivered' => Order::where('seller_id', $user->id)->where('status', OrderStatus::Delivered)->count(),
            'cancelled' => Order::where('seller_id', $user->id)->where('status', OrderStatus::Cancelled)->count(),
            'pending_payment' => Order::where('seller_id', $user->id)->where('payment_status', PaymentStatus::Pending)->where('status', '!=', OrderStatus::Cancelled)->count(),
        ];

        return view('seller.requests.index', [
            'orders' => $orders,
            'currentFilter' => $statusFilter,
            'paymentFilter' => $paymentFilter,
            'counts' => $counts,
        ]);
    }

    /**
     * Display the specified purchase or adoption request.
     */
    public function show(Order $order): View
    {
        Gate::authorize('view', $order);

        $order->load(['items.product', 'petListing.images', 'user']);

        return view('seller.requests.show', [
            'order' => $order,
        ]);
    }

    /**
     * Progress or decline the request according to business rules.
     */
    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('update', $order);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:processing,shipped,delivered,cancelled'],
        ]);

        $nextStatus = OrderStatus::from($validated['status']);

        if (! $order->status->canTransitionTo($nextStatus)) {
            throw ValidationException::withMessages([
                'status' => "Cannot transition request from '{$order->status->label()}' to '{$nextStatus->label()}'.",
            ]);
        }

        $order->status = $nextStatus;

        $order->save();

        return back()->with('success', "Request #{$order->order_number} status updated to '{$nextStatus->label()}'.");
    }

    /**
     * Record a verified payment for the request.
     */
    public function verifyPayment(Request $request, Order $order, PaymentTransactionService $payments): RedirectResponse
    {
        Gate::authorize('update', $order);

        $validated = $request->validate([
            'payment_status' => ['required', 'string', 'in:paid'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
        ]);

        $payments->confirmMarketplaceSellerReceipt($order, $request->user(), $validated['payment_reference'] ?? null);

        return back()->with('success', "Payment receipt for request #{$order->order_number} was recorded.");
    }

    /**
     * Record a seller response message to the buyer for a marketplace order or adoption inquiry.
     */
    public function respond(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('update', $order);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $timestamp = now()->format('Y-m-d H:i');
        $user = $request->user();
        $sellerName = $user instanceof User ? $user->name : 'Seller';
        $entry = "[{$timestamp} - {$sellerName}]: ".trim($validated['message']);
        $order->notes = trim(($order->notes ? $order->notes."\n\n" : '').$entry);
        $order->save();

        if ($order->customer_email) {
            Mail::to($order->customer_email)->send(new OrderStatusUpdatedMail($order));
        }

        if ($order->user_id !== null) {
            app(InAppNotificationService::class)->send(
                recipient: (int) $order->user_id,
                category: 'marketplace',
                type: 'inquiry.seller_response',
                title: "Seller response on {$order->order_number}",
                body: "{$sellerName} replied to your request {$order->order_number}.",
                actionUrl: route('dashboard', [], false),
                severity: 'info',
                meta: ['order_id' => $order->id],
                dedupeKey: "inquiry:{$order->id}:response:".md5($entry),
            );
        }

        return back()->with('success', "Your response for request #{$order->order_number} has been sent to the buyer.");
    }
}
