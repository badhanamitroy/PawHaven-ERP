@extends('layouts.admin')

@section('title', 'Refund Management')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#173F32]">Refund Management</h1>
            <p class="text-xs text-[#69736B] mt-1">
                Review refund requests, approve payouts, and record manual/offline refund completion evidence within your
                {{ $membership->role === \App\Services\BusinessAccessService::OWNER ? 'company' : 'assigned branch' }} scope.
            </p>
        </div>
        <a href="{{ route('admin.orders.index') }}" class="ph-btn ph-btn-secondary ph-btn-sm self-start sm:self-auto">
            View Customer Orders
        </a>
    </div>

    {{-- Status Filter Tabs --}}
    <div class="ph-tabs" role="tablist" aria-label="Refund status filters">
        @php
            $tabs = [
                'all' => 'All',
                \App\Enums\PaymentRefundStatus::Requested->value => 'Requested',
                \App\Enums\PaymentRefundStatus::Approved->value => 'Approved',
                \App\Enums\PaymentRefundStatus::Refunded->value => 'Refunded',
                \App\Enums\PaymentRefundStatus::Rejected->value => 'Rejected',
            ];
        @endphp
        @foreach($tabs as $tabKey => $tabLabel)
            <a
                href="{{ route('admin.refunds.index', array_filter(['status' => $tabKey === 'all' ? null : $tabKey, 'search' => request('search')])) }}"
                class="ph-tab"
                aria-selected="{{ $statusFilter === $tabKey ? 'true' : 'false' }}"
            >
                {{ $tabLabel }}
                <span>{{ $counts[$tabKey] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    {{-- Search Bar --}}
    <form method="GET" action="{{ route('admin.refunds.index') }}" class="flex flex-col sm:flex-row gap-2 sm:items-center">
        @if($statusFilter !== 'all')
            <input type="hidden" name="status" value="{{ $statusFilter }}">
        @endif
        <input
            type="search"
            name="search"
            value="{{ request('search') }}"
            placeholder="Search order #, customer name/email, refund #, or payout ref..."
            class="inp sm:max-w-md"
        >
        <div class="flex gap-2">
            <button type="submit" class="ph-btn ph-btn-primary ph-btn-sm">Filter</button>
            @if(request()->filled('search'))
                <a href="{{ route('admin.refunds.index', array_filter(['status' => $statusFilter === 'all' ? null : $statusFilter])) }}" class="ph-btn ph-btn-secondary ph-btn-sm">Reset</a>
            @endif
        </div>
    </form>

    {{-- Refund Queue List --}}
    @if($refunds->isEmpty())
        <div class="card ph-empty">
            <p class="text-sm font-semibold text-[#173F32]">No refund records match this filter.</p>
            <p class="text-xs text-[#69736B] mt-1">Refund requests appear here when a customer or Shop Owner submits one against a verified payment.</p>
        </div>
    @else
        <div class="space-y-4">
            @foreach($refunds as $refund)
                @php
                    $order = $refund->paymentTransaction?->order;
                    $isInitiator = (int) $refund->initiated_by_user_id === (int) auth()->id();
                    $badgeClass = match ($refund->status) {
                        \App\Enums\PaymentRefundStatus::Requested => 'ph-badge-warning',
                        \App\Enums\PaymentRefundStatus::Approved => 'ph-badge-info',
                        \App\Enums\PaymentRefundStatus::Refunded => 'ph-badge-success',
                        \App\Enums\PaymentRefundStatus::Rejected => 'ph-badge-danger',
                    };
                @endphp
                <div class="card p-4 sm:p-5 space-y-4">
                    <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-3 border-b border-gray-100 pb-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-bold text-[#101814]">Refund #{{ $refund->id }}</span>
                                <span class="ph-badge {{ $badgeClass }}">{{ $refund->status->label() }}</span>
                                <span class="text-sm font-bold text-[#173F32]">{{ $refund->currency }} {{ number_format($refund->amount_minor / 100, 2) }}</span>
                            </div>
                            <p class="text-xs text-[#5B6460]">
                                @if($order)
                                    Order <a href="{{ route('admin.orders.show', $order) }}" class="font-semibold text-[#17603F] hover:underline">{{ $order->order_number }}</a>
                                    &middot; {{ $order->customer_name }} ({{ $order->customer_email }})
                                    &middot; {{ $order->branch?->name ?? 'Online / Branchless' }}
                                @else
                                    Order unavailable
                                @endif
                            </p>
                            <p class="text-xs text-[#5B6460]">
                                Initiated by <strong class="text-[#101814]">{{ $refund->initiatedBy?->name ?? 'Unavailable' }}</strong>
                                on {{ $refund->created_at?->format('M j, Y g:i A') }}
                            </p>
                        </div>
                        @if($order)
                            <a href="{{ route('admin.orders.show', $order) }}" class="ph-btn ph-btn-secondary ph-btn-sm self-start">
                                Open Order Details
                            </a>
                        @endif
                    </div>

                    <div class="grid gap-3 md:grid-cols-2 text-xs">
                        <div class="rounded-lg bg-[#F8FAF9] p-3 space-y-1">
                            <p class="font-semibold text-[#3B4540]">Request Reason</p>
                            <p class="text-[#1B2420]">{{ $refund->reason }}</p>
                        </div>
                        <div class="rounded-lg bg-[#F8FAF9] p-3 space-y-1">
                            <p class="font-semibold text-[#3B4540]">Lifecycle Evidence</p>
                            @if($refund->approved_by_user_id)
                                <p class="text-[#1B2420]">
                                    Approved by <strong>{{ $refund->approvedBy?->name ?? 'Unavailable' }}</strong>
                                    ({{ $refund->approved_at?->format('M j, Y g:i A') }}): {{ $refund->approval_note }}
                                </p>
                            @endif
                            @if($refund->completed_by_user_id)
                                <p class="text-emerald-800">
                                    Payout completed by <strong>{{ $refund->completedBy?->name ?? 'Unavailable' }}</strong>
                                    ({{ $refund->refunded_at?->format('M j, Y g:i A') }}):
                                    {{ $payoutMethods[$refund->refund_method] ?? $refund->refund_method }}
                                    @if($refund->external_reference) &middot; Ref: <span class="ph-mono">{{ $refund->external_reference }}</span>@endif
                                    &mdash; {{ $refund->completion_note }}
                                </p>
                            @endif
                            @if($refund->rejected_by_user_id)
                                <p class="text-rose-800">
                                    Rejected by <strong>{{ $refund->rejectedBy?->name ?? 'Unavailable' }}</strong>
                                    ({{ $refund->rejected_at?->format('M j, Y g:i A') }}): {{ $refund->rejection_note }}
                                </p>
                            @endif
                            @if(!$refund->approved_by_user_id && !$refund->completed_by_user_id && !$refund->rejected_by_user_id)
                                <p class="text-[#69736B]">Awaiting initial authorization review.</p>
                            @endif
                        </div>
                    </div>

                    @if($refund->status === \App\Enums\PaymentRefundStatus::Requested)
                        @if($isInitiator)
                            <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                Maker-checker control: a different authorized reviewer must approve or reject this refund request.
                            </p>
                        @else
                            <div class="grid gap-3 md:grid-cols-2 border-t border-gray-100 pt-3">
                                <form method="POST" action="{{ route('admin.refunds.approve', $refund) }}" class="space-y-2">
                                    @csrf
                                    <input type="hidden" name="redirect_to" value="queue">
                                    <input type="hidden" name="queue_status" value="{{ $statusFilter }}">
                                    <label class="lbl">Approve for payout</label>
                                    <textarea name="approval_note" maxlength="1000" required placeholder="Approval reason / verification note" class="inp min-h-[68px] py-2"></textarea>
                                    <button type="submit" class="ph-btn ph-btn-primary ph-btn-sm w-full">Approve Refund</button>
                                </form>
                                <form method="POST" action="{{ route('admin.refunds.reject', $refund) }}" class="space-y-2">
                                    @csrf
                                    <input type="hidden" name="redirect_to" value="queue">
                                    <input type="hidden" name="queue_status" value="{{ $statusFilter }}">
                                    <label class="lbl">Reject request</label>
                                    <textarea name="rejection_note" maxlength="1000" required placeholder="Reason for rejecting this refund" class="inp min-h-[68px] py-2"></textarea>
                                    <button type="submit" class="ph-btn ph-btn-sm w-full bg-rose-700 text-white hover:bg-rose-800 border-0">Reject Refund</button>
                                </form>
                            </div>
                        @endif
                    @elseif($refund->status === \App\Enums\PaymentRefundStatus::Approved)
                        @if($isInitiator)
                            <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                Maker-checker control: a different authorized reviewer must record payout completion or cancel this refund.
                            </p>
                        @else
                            <div class="grid gap-3 md:grid-cols-2 border-t border-gray-100 pt-3">
                                <form method="POST" action="{{ route('admin.refunds.complete', $refund) }}" class="space-y-2">
                                    @csrf
                                    <input type="hidden" name="redirect_to" value="queue">
                                    <input type="hidden" name="queue_status" value="{{ $statusFilter }}">
                                    <label class="lbl">Record manual payout completion</label>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <select name="refund_method" required class="inp sel">
                                            @foreach($payoutMethods as $methodKey => $methodLabel)
                                                <option value="{{ $methodKey }}">{{ $methodLabel }}</option>
                                            @endforeach
                                        </select>
                                        <input type="text" name="external_reference" maxlength="120" placeholder="Transfer / receipt ref (req. non-cash)" class="inp">
                                    </div>
                                    <textarea name="completion_note" maxlength="1000" required placeholder="Confirm manual payout issued and record evidence" class="inp min-h-[68px] py-2"></textarea>
                                    <button type="submit" class="ph-btn ph-btn-primary ph-btn-sm w-full">Complete Payout</button>
                                </form>
                                <form method="POST" action="{{ route('admin.refunds.reject', $refund) }}" class="space-y-2">
                                    @csrf
                                    <input type="hidden" name="redirect_to" value="queue">
                                    <input type="hidden" name="queue_status" value="{{ $statusFilter }}">
                                    <label class="lbl">Cancel / reject before payout</label>
                                    <textarea name="rejection_note" maxlength="1000" required placeholder="Reason for cancelling approved refund" class="inp min-h-[68px] py-2"></textarea>
                                    <button type="submit" class="ph-btn ph-btn-sm w-full bg-rose-700 text-white hover:bg-rose-800 border-0">Cancel Approved Refund</button>
                                </form>
                            </div>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>

        <div class="pt-2">
            {{ $refunds->links() }}
        </div>
    @endif
</div>
@endsection
