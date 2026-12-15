<x-layouts::app :title="__('My Dashboard')">
    {{-- Flash Messages --}}
    @if (session('success'))
        <div role="status" class="cp-card" style="padding:14px 18px;border-color:#B4DFCA;background:#E3F3E9;color:#14573A;font-size:14px;font-weight:600">
            {{ session('success') }}
        </div>
    @endif
    @if (session('error'))
        <div role="alert" class="cp-card" style="padding:14px 18px;border-color:#F7C7C3;background:#FDECEA;color:#9B1C12;font-size:14px;font-weight:600">
            {{ session('error') }}
        </div>
    @endif

    {{-- Welcome Header Card --}}
    <header id="overview" class="cp-card" style="padding:24px 28px;display:flex;align-items:center;gap:16px;flex-wrap:wrap">
        <div style="flex:1;min-width:260px">
            <span class="cp-pill"><i></i>PawHaven Customer</span>
            <h1 style="margin:10px 0 2px;font-size:28px;font-weight:700;letter-spacing:-.02em;color:#101814">
                Hello, {{ auth()->user()->name }}!
            </h1>
            <div style="font-size:14px;color:#5B6460">
                Welcome to PawHaven. Let's find your next best friend.
            </div>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="cp-btn cp-btn-primary" href="{{ route('dashboard') }}#marketplace">Explore pet marketplace &rarr;</a>
            <a class="cp-btn" href="{{ route('dashboard') }}#account-settings">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="8" r="4"/>
                    <path d="M4 21a8 8 0 0 1 16 0"/>
                </svg>
                <span>Profile</span>
            </a>
            <a class="cp-btn" href="{{ route('dashboard') }}#devices">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="5" y="11" width="14" height="9" rx="2"/>
                    <path d="M8 11V8a4 4 0 0 1 8 0v3"/>
                </svg>
                <span>Security</span>
            </a>
        </div>
    </header>

    {{-- 3-Column Metrics Overview --}}
    <section class="cp-stats" aria-label="Summary">
        <div class="cp-card cp-stat">
            <div class="k">Shop Orders</div>
            <div class="v">{{ $orders->total() }}</div>
            <div class="d">Active applications &amp; purchases</div>
        </div>
        <div class="cp-card cp-stat">
            <div class="k">Saved Pets</div>
            <div class="v">{{ $savedPets->count() }}</div>
            <div class="d">Bookmarked companions</div>
        </div>
        <div class="cp-card cp-stat">
            <div class="k">My Pet Listings</div>
            <div class="v">{{ $myListingCount }}</div>
            <div class="d">Adoption &amp; rehoming submissions</div>
        </div>
    </section>

    {{-- Section 1: My Purchase Requests & Orders --}}
    <section id="orders" class="cp-card cp-sec">
        <div class="cp-sh">
            <div style="flex:1;min-width:220px">
                <h2>My Purchase Requests &amp; Orders</h2>
                <p>Track request progress, timeline and in-person payment settlement.</p>
            </div>
            <a href="{{ route('dashboard') }}#marketplace" style="font-size:13px;font-weight:600;color:#17603F;white-space:nowrap">Browse more pets &rarr;</a>
        </div>

        <div class="cp-note" style="margin-bottom:16px">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex:none;margin-top:1px">
                <circle cx="12" cy="12" r="9"/>
                <path d="M12 11v5M12 8h.01"/>
            </svg>
            <div>
                <b>Safe Payment Instructions (Cash on Handover / COD)</b><br>
                To protect animal welfare and prevent fraud, commercial pet settlements happen <b>strictly in person upon safe handover and physical health inspection</b>. Never transfer advance funds online. For shelter adoptions, zero fees apply.
            </div>
        </div>

        @if($orders->isEmpty())
            <div class="cp-empty">
                <b>You haven't submitted any pet purchase or adoption requests yet.</b>
                <span>Requests you submit will be tracked here.</span><br>
                <a class="cp-btn cp-btn-primary" href="{{ route('dashboard') }}#marketplace">Explore available pets</a>
            </div>
        @else
            <div style="display:flex;flex-direction:column;gap:14px">
                @foreach($orders as $order)
                    @php
                        $orderBadge = match($order->status) {
                            \App\Enums\OrderStatus::Pending => 'cp-badge-pending',
                            \App\Enums\OrderStatus::Processing => 'cp-badge-review',
                            \App\Enums\OrderStatus::Shipped => 'cp-badge-approved',
                            \App\Enums\OrderStatus::Delivered => 'cp-badge-done',
                            \App\Enums\OrderStatus::Cancelled => 'cp-badge-danger',
                        };
                    @endphp
                    <article style="border:1px solid #E3E7E4;border-radius:10px;padding:18px 20px;background:#fff">
                        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding-bottom:14px;border-bottom:1px solid #EEF1EF">
                            <div>
                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                                    <span style="font-family:ui-monospace,Menlo,monospace;font-size:13.5px;font-weight:700;color:#101814">#{{ $order->order_number }}</span>
                                    <span class="cp-badge {{ $orderBadge }}">{{ $order->status->label() }}</span>
                                    <span style="font-size:12.5px;color:#5B6460">{{ $order->created_at->format('d M Y') }}</span>
                                </div>
                                <div style="font-weight:600;font-size:15px;color:#101814;margin-top:4px">
                                    {{ $order->items->first()?->product_name ?? ($order->petListing?->title ?? 'Pet Request') }}
                                </div>
                                @if($order->seller)
                                    <div style="font-size:12.5px;color:#5B6460">Seller: {{ $order->seller->name }}</div>
                                @endif
                            </div>

                            <div style="display:flex;align-items:center;gap:12px">
                                <div style="text-align:right">
                                    <div style="font-weight:700;font-size:14.5px;color:#101814">
                                        @if($order->total_minor > 0)
                                            {{ $order->currency }} {{ number_format($order->total_minor / 100, 2) }}
                                        @else
                                            <span style="color:#14573A">Free Adoption</span>
                                        @endif
                                    </div>
                                    <div style="font-size:12px;color:#5B6460">
                                        {{ $order->payment_method === 'cod' ? 'Cash on Handover' : ucfirst($order->payment_method) }}
                                    </div>
                                </div>

                                @if($order->status === \App\Enums\OrderStatus::Pending)
                                    <form method="POST" action="{{ route('orders.cancel', $order) }}" onsubmit="return confirm('Are you sure you want to cancel this request?');" style="margin:0">
                                        @csrf
                                        <button type="submit" class="cp-rm" style="border:1px solid #F7C7C3;background:#FDECEA;padding:0 12px;min-height:38px">
                                            Cancel Request
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>

                        @if($order->items->isNotEmpty())
                            <div style="display:flex;flex-wrap:wrap;gap:16px;font-size:12.5px;color:#5B6460;padding:10px 0;border-bottom:1px solid #EEF1EF">
                                <span>Subtotal: <strong style="color:#101814">{{ $order->currency }} {{ number_format($order->subtotal_minor / 100, 2) }}</strong></span>
                                @if(($order->promotion_discount_minor ?? 0) > 0)<span>Promotion: <strong style="color:#14573A">−{{ $order->currency }} {{ number_format($order->promotion_discount_minor / 100, 2) }}</strong></span>@endif
                                @if(($order->coupon_discount_minor ?? 0) > 0)<span>Coupon: <strong style="color:#14573A">−{{ $order->currency }} {{ number_format($order->coupon_discount_minor / 100, 2) }}</strong></span>@endif
                                <span>Delivery: <strong style="color:#101814">{{ $order->delivery_fee_minor === 0 ? 'Free' : $order->currency.' '.number_format($order->delivery_fee_minor / 100, 2) }}</strong></span>
                            </div>
                        @endif

                        {{-- Verified Payment Refunds --}}
                        @if($order->seller_id === null && $order->pet_listing_id === null)
                            @foreach($order->paymentTransactions as $payment)
                                @if($payment->status === \App\Enums\PaymentTransactionStatus::Verified)
                                    @php
                                        $refundReserved = $payment->refunds
                                            ->whereIn('status', [
                                                \App\Enums\PaymentRefundStatus::Requested,
                                                \App\Enums\PaymentRefundStatus::Approved,
                                                \App\Enums\PaymentRefundStatus::Refunded,
                                            ])
                                            ->sum('amount_minor');
                                    @endphp
                                    <div style="margin-top:12px;padding:12px 14px;border-radius:8px;border:1px solid #E2D9F3;background:#F8F5FD;font-size:12.5px">
                                        <p style="margin:0;font-weight:600;color:#4C1D95">Payment {{ $payment->currency }} {{ number_format($payment->amount_minor / 100, 2) }} &middot; {{ $payment->status->label() }}</p>
                                        @foreach($payment->refunds as $refund)
                                            <p style="margin:4px 0 0;color:#5B6460">
                                                {{ $refund->status->label() }} &middot; {{ $refund->currency }} {{ number_format($refund->amount_minor / 100, 2) }}
                                                @if($refund->refunded_at)
                                                    &mdash; completed {{ $refund->refunded_at->format('M d, Y') }}
                                                @elseif($refund->rejected_at)
                                                    &mdash; rejected {{ $refund->rejected_at->format('M d, Y') }}
                                                @elseif($refund->approved_at)
                                                    &mdash; approved {{ $refund->approved_at->format('M d, Y') }}
                                                @endif
                                            </p>
                                        @endforeach
                                        @if($payment->amount_minor > $refundReserved)
                                            <form method="POST" action="{{ route('orders.refunds.store', $order) }}" class="mt-3 grid gap-2 sm:grid-cols-[1fr_2fr_auto]">
                                                @csrf
                                                <input type="hidden" name="payment_transaction_id" value="{{ $payment->id }}">
                                                <input type="hidden" name="refund_submission_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                                <input name="refund_amount" required inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" placeholder="Amount, max {{ $payment->currency }} {{ number_format(($payment->amount_minor - $refundReserved) / 100, 2) }}" class="min-h-[40px] rounded-lg border border-violet-200 bg-white px-3 py-2 text-[#101814]">
                                                <input name="reason" maxlength="1000" required placeholder="Refund reason" class="min-h-[40px] rounded-lg border border-violet-200 bg-white px-3 py-2 text-[#101814]">
                                                <button class="min-h-[40px] rounded-lg bg-violet-800 px-3 py-2 font-semibold text-white">Request refund</button>
                                            </form>
                                        @endif
                                    </div>
                                @endif
                            @endforeach

                            {{-- Physical Return Requests --}}
                            @foreach($order->items as $orderItem)
                                @if($orderItem->product_id !== null)
                                    @php
                                        $returnUsedQuantity = $orderItem->productReturns->sum(fn ($return) => $return->status === \App\Enums\ProductReturnStatus::Received
                                            ? (int) $return->received_quantity
                                            : ($return->status === \App\Enums\ProductReturnStatus::Rejected ? 0 : (int) $return->requested_quantity));
                                        $returnRemainingQuantity = max(0, (int) $orderItem->quantity - $returnUsedQuantity);
                                    @endphp
                                    <div style="margin-top:12px;padding:12px 14px;border-radius:8px;border:1px solid #F3D9A8;background:#FFF8EC;font-size:12.5px">
                                        <div style="font-weight:600;color:#6B3D05">{{ $orderItem->product_name }} &middot; {{ $returnUsedQuantity }}/{{ $orderItem->quantity }} units requested, approved, or received</div>
                                        @foreach($orderItem->productReturns as $productReturn)
                                            <p style="margin:4px 0 0;color:#5B6460">{{ $productReturn->status->label() }} &middot; {{ $productReturn->requested_quantity }} requested@if($productReturn->received_at) &middot; {{ $productReturn->resellable_quantity }} resellable, {{ $productReturn->damaged_quantity }} damaged/non-resellable received@endif</p>
                                        @endforeach
                                        @if($order->status === \App\Enums\OrderStatus::Delivered && $returnRemainingQuantity > 0)
                                            <form method="POST" action="{{ route('orders.items.returns.store', [$order, $orderItem]) }}" class="mt-2 grid gap-2 sm:grid-cols-[auto_1fr_auto]">
                                                @csrf
                                                <input type="hidden" name="return_submission_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                                <label class="sr-only" for="return-quantity-{{ $orderItem->id }}">Return quantity</label>
                                                <input id="return-quantity-{{ $orderItem->id }}" type="number" name="return_quantity" min="1" max="{{ $returnRemainingQuantity }}" required placeholder="Qty (max {{ $returnRemainingQuantity }})" class="min-h-[40px] rounded-lg border border-amber-200 bg-white px-3 py-2 text-[#101814]">
                                                <input name="reason" maxlength="1000" required placeholder="Why do you want to return this item?" class="min-h-[40px] rounded-lg border border-amber-200 bg-white px-3 py-2 text-[#101814]">
                                                <button class="min-h-[40px] rounded-lg bg-amber-700 px-3 py-2 font-semibold text-white">Request return</button>
                                            </form>
                                            <p style="margin:6px 0 0;font-size:11.5px;color:#5B6460">This request is optional and does not request a refund or change inventory.</p>
                                        @endif
                                    </div>
                                @endif
                            @endforeach
                        @endif

                        {{-- Timeline Steps --}}
                        <div style="padding-top:14px">
                            @php
                                $steps = [
                                    \App\Enums\OrderStatus::Pending->value => 'Pending Review',
                                    \App\Enums\OrderStatus::Processing->value => 'Accepted & Processing',
                                    \App\Enums\OrderStatus::Shipped->value => 'Out for Handover',
                                    \App\Enums\OrderStatus::Delivered->value => 'Completed',
                                ];
                                $stepOrder = ['pending', 'processing', 'shipped', 'delivered'];
                                $currentIndex = array_search($order->status->value, $stepOrder, true);
                                $isCancelled = $order->status === \App\Enums\OrderStatus::Cancelled;
                            @endphp

                            @if($isCancelled)
                                <span class="cp-badge cp-badge-danger">Request Cancelled</span>
                            @else
                                <div class="grid grid-cols-2 gap-2 text-center text-xs sm:grid-cols-4">
                                    @foreach($stepOrder as $idx => $stepKey)
                                        @php
                                            $isPassed = $currentIndex !== false && $idx <= $currentIndex;
                                            $isCurrent = $currentIndex !== false && $idx === $currentIndex;
                                        @endphp
                                        <div style="border-radius:8px;padding:10px;border:1px solid {{ $isCurrent ? '#17603F' : ($isPassed ? '#9BCFB0' : '#E3E7E4') }};background:{{ $isCurrent ? '#17603F' : ($isPassed ? '#E3F3E9' : '#F4F6F5') }};color:{{ $isCurrent ? '#fff' : ($isPassed ? '#14573A' : '#5B6460') }};font-weight:{{ $isCurrent || $isPassed ? '600' : '500' }}">
                                            <div style="font-size:10.5px;text-transform:uppercase;letter-spacing:.06em;opacity:.85">Step {{ $idx + 1 }}</div>
                                            <div style="margin-top:2px">{{ $steps[$stepKey] }}</div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        @if($order->company_id !== null && $order->seller_id === null && $order->pet_listing_id === null)
                            <div style="margin-top:12px;border-radius:8px;border:1px solid #E3E7E4;background:#F4F6F5;padding:14px">
                                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px">
                                    <h3 style="margin:0;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#101814">Fulfilment tracking</h3>
                                    @if($order->fulfilment_status)
                                        <span class="cp-badge cp-badge-approved">{{ $order->fulfilment_status->label() }}</span>
                                    @endif
                                </div>
                                <div style="margin-top:8px;font-size:12.5px;color:#5B6460;display:flex;flex-direction:column;gap:2px">
                                    @if($order->delivery_method)<div>Method: {{ $order->delivery_method->label() }}</div>@endif
                                    @if($order->delivery_provider)<div>Delivery provider: {{ $order->delivery_provider }}</div>@endif
                                    @if($order->tracking_reference)<div>Tracking reference: <span style="font-family:ui-monospace,Menlo,monospace;color:#101814">{{ $order->tracking_reference }}</span></div>@endif
                                    @if($order->dispatched_at)<div>Dispatched: {{ $order->dispatched_at->format('M d, Y g:i A') }}</div>@endif
                                    @if($order->out_for_delivery_at)<div>Out for delivery: {{ $order->out_for_delivery_at->format('M d, Y g:i A') }}</div>@endif
                                    @if($order->delivered_at)<div>Delivered: {{ $order->delivered_at->format('M d, Y g:i A') }}</div>@endif
                                </div>
                                @if($order->fulfilmentEvents->isNotEmpty())
                                    <ol style="margin:10px 0 0;padding-left:14px;border-left:2px solid #9BCFB0;list-style:none;display:flex;flex-direction:column;gap:6px">
                                        @foreach($order->fulfilmentEvents as $event)
                                            <li style="font-size:12.5px;color:#5B6460">
                                                <strong style="color:#101814">{{ $event->created_at?->format('M d, Y g:i A') }}</strong>
                                                <div>{{ $event->buyer_message }}</div>
                                            </li>
                                        @endforeach
                                    </ol>
                                @endif
                                @if($order->fulfilment_status === \App\Enums\FulfilmentStatus::DeliveryFailed && $order->delivery_failed_at)
                                    <p style="margin:8px 0 0;font-size:12.5px;color:#8A4B06">A delivery attempt was unsuccessful. The shop will review the next step.</p>
                                @endif
                            </div>
                        @endif
                    </article>
                @endforeach

                @if($orders->hasPages())
                    <div style="padding-top:8px">
                        {{ $orders->links() }}
                    </div>
                @endif
            </div>
        @endif
    </section>

    {{-- Section 2: Saved Pets (Favorites) --}}
    <section id="saved-pets" class="cp-card cp-sec">
        <div class="cp-sh">
            <div style="flex:1;min-width:220px">
                <h2>Saved Pets (Favorites)</h2>
                <p>Your bookmarked companions for quick access.</p>
            </div>
            <a href="{{ route('dashboard') }}#marketplace" style="font-size:13px;font-weight:600;color:#17603F;white-space:nowrap">Browse more pets &rarr;</a>
        </div>

        @if($savedPets->isEmpty())
            <div class="cp-empty">
                <b>You haven't saved any pets to your favorites yet.</b>
                <span>Tap the heart on any pet to save it here.</span><br>
                <a class="cp-btn cp-btn-primary" href="{{ route('dashboard') }}#marketplace">Explore pets &amp; save favorites</a>
            </div>
        @else
            <div class="cp-grid">
                @foreach($savedPets as $pet)
                    <article class="cp-card cp-pc">
                        <div class="im">
                            @if($pet->images->isNotEmpty())
                                <img src="{{ $pet->images->first()->url() }}" alt="{{ $pet->title }}" style="width:100%;height:100%;object-fit:cover">
                            @else
                                {{ strtoupper(substr($pet->title, 0, 1)) }}
                            @endif
                        </div>
                        <a href="{{ route('listings.show', $pet) }}" target="_blank" rel="noopener" style="font-weight:600;font-size:14.5px;color:#101814;margin-top:4px;text-decoration:none">
                            {{ $pet->title }}
                        </a>
                        <div style="font-size:12.5px;color:#5B6460">
                            {{ $pet->petCategory?->name ?? 'Pet' }}
                            &middot;
                            @if($pet->listing_type === \App\Enums\PetListingType::Sale && $pet->price_minor)
                                {{ $pet->currency }} {{ number_format($pet->price_minor / 100, 2) }}
                            @else
                                Free Adoption
                            @endif
                        </div>
                        <form method="POST" action="{{ route('listings.favorite', $pet) }}" style="margin:4px 0 0">
                            @csrf
                            <button type="submit" class="cp-rm" aria-label="Remove {{ $pet->title }} from favorites">Remove</button>
                        </form>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    {{-- Section 3: My Rehoming & Adoption Posts & Inquiries --}}
    <section id="inquiries" class="cp-card cp-sec">
        <div class="cp-sh" style="margin-bottom:14px">
            <div style="flex:1;min-width:220px">
                <h2>Adoption Inquiries</h2>
                <p>Private conversations for inquiries you received ({{ $receivedAdoptionInquiriesCount ?? 0 }}) and applications you submitted ({{ $submittedAdoptionInquiriesCount ?? 0 }}).</p>
            </div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <a class="cp-btn" href="{{ route('dashboard') }}#inquiries-received">
                    Received ({{ $receivedAdoptionInquiriesCount ?? 0 }})
                </a>
                <a class="cp-btn" href="{{ route('dashboard') }}#inquiries-sent">
                    Sent ({{ $submittedAdoptionInquiriesCount ?? 0 }})
                </a>
            </div>
        </div>
        <div class="cp-inquiries-grid">
            <div id="inquiries-received">
                <h3>Received on your posts</h3>
                @forelse($receivedInquiries as $inquiry)
                    <a class="cp-inquiry-row" href="{{ route('customer.adoption-inquiries.show', $inquiry) }}" target="_blank" rel="noopener">
                        <span><strong>{{ $inquiry->petListing?->title ?? 'Adoption post' }}</strong><small>{{ $inquiry->inquiry_number }} &middot; {{ $inquiry->assignedCoordinator?->name ?? 'Coordinator pending' }}</small></span>
                        <span class="cp-badge cp-badge-review">{{ ucfirst($inquiry->status->value) }}</span>
                    </a>
                @empty
                    <p class="cp-hint">No applications received yet.</p>
                @endforelse
                @if($receivedInquiries instanceof \Illuminate\Contracts\Pagination\Paginator || $receivedInquiries instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                    {{ $receivedInquiries->fragment('inquiries-received')->links() }}
                @endif
            </div>
            <div id="inquiries-sent">
                <h3>Your applications</h3>
                @forelse($submittedInquiries as $inquiry)
                    <a class="cp-inquiry-row" href="{{ route('customer.adoption-inquiries.show', $inquiry) }}" target="_blank" rel="noopener">
                        <span><strong>{{ $inquiry->petListing?->title ?? 'Adoption post' }}</strong><small>{{ $inquiry->inquiry_number }} &middot; {{ $inquiry->assignedCoordinator?->name ?? 'Coordinator pending' }}</small></span>
                        <span class="cp-badge cp-badge-review">{{ ucfirst($inquiry->status->value) }}</span>
                    </a>
                @empty
                    <p class="cp-hint">You haven't applied to any adoption posts yet.</p>
                @endforelse
                @if($submittedInquiries instanceof \Illuminate\Contracts\Pagination\Paginator || $submittedInquiries instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                    {{ $submittedInquiries->fragment('inquiries-sent')->links() }}
                @endif
            </div>
        </div>
    </section>

    {{-- Section 4: My Rehoming & Adoption Posts --}}
    <section id="adoption-posts" class="cp-card cp-sec">
        <div class="cp-sh">
            <div style="flex:1;min-width:220px">
                <h2>My Rehoming &amp; Adoption Posts ({{ $myListings->total() }})</h2>
                <p>Community adoption, rescue, and rehoming posts submitted under your account.</p>
            </div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <a href="{{ route('dashboard') }}#adoption-posts" style="font-size:13px;font-weight:600;color:#17603F;white-space:nowrap">Manage all posts &rarr;</a>
                <a class="cp-btn cp-btn-primary" href="{{ route('customer.adoptions.create') }}" target="_blank" rel="noopener">+ Submit Adoption / Rehoming Post</a>
            </div>
        </div>

        <form method="GET" action="{{ route('dashboard') }}#adoption-posts" class="cp-dashboard-search">
            <select class="cp-inp" name="post_status" aria-label="Filter my adoption posts">
                @foreach(['all' => 'All statuses', 'published' => 'Published', 'pending_review' => 'Pending review', 'draft' => 'Draft', 'rejected' => 'Rejected', 'paused' => 'Paused', 'completed' => 'Completed'] as $statusValue => $statusLabel)
                    <option value="{{ $statusValue }}" @selected($postStatusFilter === $statusValue)>{{ $statusLabel }}</option>
                @endforeach
            </select>
            <button class="cp-btn" type="submit">Filter posts</button>
        </form>

        @if($myListings->isEmpty())
            <div class="cp-empty">
                <b>{{ $postStatusFilter === 'all' ? 'You have not submitted any pet adoption or rehoming posts.' : 'No adoption posts match this status.' }}</b>
                <span>{{ $postStatusFilter === 'all' ? 'Need to rehome a pet? Submit a post and our team will review it.' : 'Choose another status to see your other posts.' }}</span><br>
                <a class="cp-btn cp-btn-primary" href="{{ route('customer.adoptions.create') }}" target="_blank" rel="noopener">+ Submit Adoption / Rehoming Post</a>
            </div>
        @else
            <div style="overflow-x:auto">
                <table class="cp-table">
                    <thead>
                        <tr>
                            <th>Post</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Submitted</th>
                            <th style="text-align:right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($myListings as $listing)
                            @php
                                $postBadge = match($listing->status) {
                                    \App\Enums\PetListingStatus::Published => 'cp-badge-approved',
                                    \App\Enums\PetListingStatus::PendingReview => 'cp-badge-review',
                                    \App\Enums\PetListingStatus::Rejected, \App\Enums\PetListingStatus::Removed => 'cp-badge-danger',
                                    default => 'cp-badge-pending',
                                };
                                $latestFeedback = $listing->moderationActions->first()?->note;
                            @endphp
                            <tr>
                                <td style="font-weight:600;color:#101814">
                                    {{ $listing->title }}
                                    @if($listing->status === \App\Enums\PetListingStatus::Rejected && $latestFeedback)
                                        <div style="font-size:12px;font-weight:500;color:#9B1C12;margin-top:4px">
                                            Moderation note: {{ $latestFeedback }}
                                        </div>
                                    @endif
                                </td>
                                <td>{{ ucfirst($listing->listing_type?->value ?? 'Rehoming') }}</td>
                                <td>
                                    <span class="cp-badge {{ $postBadge }}">
                                        {{ ucfirst(str_replace('_', ' ', $listing->status->value)) }}
                                    </span>
                                </td>
                                <td style="color:#5B6460">{{ $listing->created_at->format('d M Y') }}</td>
                                <td style="text-align:right;white-space:nowrap">
                                    @if($listing->status !== \App\Enums\PetListingStatus::Removed)
                                        <a href="{{ route('customer.adoptions.edit', $listing) }}" target="_blank" rel="noopener" style="font-size:13px;font-weight:600;color:#17603F;margin-right:10px">Edit / Manage</a>
                                    @endif
                                    @if($listing->status === \App\Enums\PetListingStatus::Published)
                                        <a href="{{ route('listings.show', $listing) }}" target="_blank" rel="noopener" style="font-size:13px;font-weight:600;color:#5B6460">View &rarr;</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $myListings->fragment('adoption-posts')->links() }}
        @endif
    </section>

    <section id="marketplace" class="cp-card cp-sec">
        <div class="cp-sh">
            <div>
                <h2>Find a Pet</h2>
                <p>Browse verified pets for sale from your customer dashboard.</p>
            </div>
            <span class="cp-pill"><i></i>{{ $marketplaceListings->total() }} results</span>
        </div>

        <form method="GET" action="{{ route('dashboard') }}#marketplace" class="cp-dashboard-search">
            <input class="cp-inp" type="search" name="pet_q" value="{{ $listingSearch }}" placeholder="Search pets by name, breed, or location">
            <select class="cp-inp" name="category" aria-label="Pet category"><option value="">All categories</option>@foreach($browseCategories as $category)<option value="{{ $category->id }}" @selected($browseCategoryId === (int) $category->id)>{{ $category->name }}</option>@endforeach</select>
            <select class="cp-inp" name="breed" aria-label="Breed"><option value="">All breeds</option>@foreach($browseBreeds as $breed)<option value="{{ $breed->id }}" @selected($browseBreedId === (int) $breed->id)>{{ $breed->name }}</option>@endforeach</select>
            <select class="cp-inp" name="sort" aria-label="Sort listings"><option value="latest" @selected($browseSort === 'latest')>Newest</option><option value="price_asc" @selected($browseSort === 'price_asc')>Price: low to high</option><option value="price_desc" @selected($browseSort === 'price_desc')>Price: high to low</option></select>
            <button class="cp-btn cp-btn-primary" type="submit">Search pets</button>
        </form>

        @if($marketplaceListings->isEmpty())
            <div class="cp-empty">
                <b>No pets match this search right now.</b>
                <span>Clear the search or check again later.</span>
            </div>
        @else
            <div class="cp-grid">
                @foreach($marketplaceListings as $pet)
                    <article class="cp-card cp-pc">
                        <div class="im">
                            @if($pet->images->isNotEmpty())
                                <img src="{{ $pet->images->first()->url() }}" alt="{{ $pet->title }}" loading="lazy">
                            @else
                                {{ strtoupper(substr($pet->title, 0, 1)) }}
                            @endif
                        </div>
                        <a href="{{ route('listings.show', $pet) }}" target="_blank" rel="noopener" class="cp-pet-title">{{ $pet->title }}</a>
                        <div class="cp-pet-meta">{{ $pet->breed?->name ?? $pet->petCategory?->name ?? 'Pet' }} &middot; {{ $pet->location ?: 'Location not listed' }}</div>
                        <div class="cp-pet-price">{{ $pet->currency }} {{ number_format(($pet->price_minor ?? 0) / 100, 2) }}</div>
                        <div class="cp-pet-actions">
                            <form method="POST" action="{{ route('listings.favorite', $pet) }}">
                                @csrf
                                <button type="submit" class="cp-btn">{{ in_array((int) $pet->id, $savedPetIds, true) ? 'Remove saved' : 'Save pet' }}</button>
                            </form>
                            <a class="cp-btn cp-btn-primary" href="{{ route('listings.show', $pet) }}" target="_blank" rel="noopener">View pet</a>
                        </div>
                    </article>
                @endforeach
            </div>
            {{ $marketplaceListings->fragment('marketplace')->links() }}
            <p class="cp-hint">Pet details and purchase requests open in a new tab, so this dashboard stays in place.</p>
        @endif
    </section>

    <section id="adoption" class="cp-card cp-sec">
        <div class="cp-sh">
            <div>
                <h2>Adoption &amp; Rescue</h2>
                <p>Browse community adoption, rescue, and rehoming posts here.</p>
            </div>
        </div>
        <form method="GET" action="{{ route('dashboard') }}#adoption" class="cp-dashboard-search">
            <input class="cp-inp" type="search" name="adoption_q" value="{{ $adoptionSearch }}" placeholder="Search by pet, breed, or location">
            <select class="cp-inp" name="category" aria-label="Pet category"><option value="">All categories</option>@foreach($browseCategories as $category)<option value="{{ $category->id }}" @selected($browseCategoryId === (int) $category->id)>{{ $category->name }}</option>@endforeach</select>
            <select class="cp-inp" name="breed" aria-label="Breed"><option value="">All breeds</option>@foreach($browseBreeds as $breed)<option value="{{ $breed->id }}" @selected($browseBreedId === (int) $breed->id)>{{ $breed->name }}</option>@endforeach</select>
            <select class="cp-inp" name="sort" aria-label="Sort listings"><option value="latest" @selected($browseSort === 'latest')>Newest</option><option value="price_asc" @selected($browseSort === 'price_asc')>Price: low to high</option><option value="price_desc" @selected($browseSort === 'price_desc')>Price: high to low</option></select>
            <button class="cp-btn cp-btn-primary" type="submit">Search adoption posts</button>
        </form>
        @if($adoptionBrowseListings->isEmpty())
            <div class="cp-empty"><b>No adoption posts match this search.</b><span>Try another search or check back soon.</span></div>
        @else
            <div class="cp-grid">
                @foreach($adoptionBrowseListings as $pet)
                    <article class="cp-card cp-pc">
                        <div class="im">
                            @if($pet->images->isNotEmpty())
                                <img src="{{ $pet->images->first()->url() }}" alt="{{ $pet->title }}" loading="lazy">
                            @else
                                {{ strtoupper(substr($pet->title, 0, 1)) }}
                            @endif
                        </div>
                        <a href="{{ route('listings.show', $pet) }}" target="_blank" rel="noopener" class="cp-pet-title">{{ $pet->title }}</a>
                        <div class="cp-pet-meta">{{ ucfirst(str_replace('_', ' ', $pet->listing_type->value)) }} &middot; {{ $pet->location ?: 'Location not listed' }}</div>
                        <div class="cp-pet-actions">
                            <form method="POST" action="{{ route('listings.favorite', $pet) }}">
                                @csrf
                                <button type="submit" class="cp-btn">Save pet</button>
                            </form>
                            <a class="cp-btn cp-btn-primary" href="{{ route('listings.show', $pet) }}" target="_blank" rel="noopener">View post</a>
                        </div>
                    </article>
                @endforeach
            </div>
            {{ $adoptionBrowseListings->fragment('adoption')->links() }}
        @endif
    </section>

    <section id="shop" class="cp-card cp-sec">
        <div class="cp-sh">
            <div>
                <h2>Pet Shop</h2>
                <p>Browse {{ $shopProducts->total() }} official PawHaven products from your dashboard.</p>
            </div>
            <a class="cp-btn" href="{{ route('dashboard') }}#cart">Cart ({{ $cartCount }})</a>
        </div>
        <form method="GET" action="{{ route('dashboard') }}#shop" class="cp-dashboard-search">
            <input class="cp-inp" type="search" name="shop_q" value="{{ $shopSearch }}" placeholder="Search products, description, or SKU">
            <select class="cp-inp" name="shop_category" aria-label="Shop category"><option value="">All shop categories</option>@foreach($shopCategories as $category)<option value="{{ $category->id }}" @selected($shopCategoryId === (int) $category->id)>{{ $category->name }}</option>@endforeach</select>
            <select class="cp-inp" name="shop_sort" aria-label="Sort products"><option value="featured" @selected($shopSort === 'featured')>Featured</option><option value="newest" @selected($shopSort === 'newest')>Newest</option><option value="price_asc" @selected($shopSort === 'price_asc')>Price: low to high</option><option value="price_desc" @selected($shopSort === 'price_desc')>Price: high to low</option></select>
            <button class="cp-btn cp-btn-primary" type="submit">Search shop</button>
        </form>
        @if($shopProducts->isEmpty())
            <div class="cp-empty"><b>The shop is being restocked.</b><span>Please check back soon.</span></div>
        @else
            <div class="cp-grid">
                @foreach($shopProducts as $product)
                    @php
                        $effectiveUnitMinor = (int) ($product->display_effective_unit_minor ?? $product->display_price_minor ?? ($product->sale_price_minor ?? $product->price_minor));
                        $baseUnitMinor = (int) ($product->display_base_unit_minor ?? $product->price_minor);
                    @endphp
                    <article class="cp-card cp-pc">
                        <div class="im">
                            @if($product->image_path)
                                <img src="{{ $product->image_path }}" alt="{{ $product->name }}" loading="lazy">
                            @else
                                {{ strtoupper(substr($product->name, 0, 1)) }}
                            @endif
                        </div>
                        <a href="{{ route('shop.show', $product->slug) }}" target="_blank" rel="noopener" class="cp-pet-title">{{ $product->name }}</a>
                        <div class="cp-pet-meta">{{ $product->category->name ?? 'Pet supplies' }} &middot; {{ $product->stock_quantity > 0 ? 'In stock' : 'Out of stock' }}</div>
                        <div class="cp-pet-price">{{ $product->currency }} {{ number_format($effectiveUnitMinor / 100, 2) }} @if($effectiveUnitMinor < $baseUnitMinor)<small class="cp-price-old">{{ $product->currency }} {{ number_format($baseUnitMinor / 100, 2) }}</small>@endif</div>
                        <form method="POST" action="{{ route('shop.cart.add') }}" class="cp-pet-actions">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $product->id }}">
                            <input type="number" name="quantity" value="1" min="1" max="10" aria-label="Quantity for {{ $product->name }}" class="cp-qty">
                            <button type="submit" class="cp-btn cp-btn-primary" @disabled($product->stock_quantity < 1)>Add to cart</button>
                        </form>
                    </article>
                @endforeach
            </div>
            {{ $shopProducts->fragment('shop')->links() }}
        @endif
    </section>

    <section id="cart" class="cp-card cp-sec">
        @php($cartSubtotalMinor = 0)
        <div class="cp-sh">
            <div><h2>Your Cart</h2><p>{{ $cartCount }} item(s) ready for checkout.</p></div>
            <a class="cp-btn cp-btn-primary" href="{{ route('shop.cart') }}" target="_blank" rel="noopener">Continue to checkout</a>
        </div>
        @forelse($dashboardCartItems as $cartItem)
            @php($cartSubtotalMinor += (int) (($cartItem['product']->display_effective_unit_minor ?? $cartItem['product']->sale_price_minor ?? $cartItem['product']->price_minor) * $cartItem['quantity']))
            <article class="cp-dv cp-cart-row">
                <div class="min-w-0 flex-1"><strong>{{ $cartItem['product']->name }}</strong><div class="cp-hint">{{ $cartItem['product']->currency }} {{ number_format(($cartItem['product']->display_effective_unit_minor ?? $cartItem['product']->sale_price_minor ?? $cartItem['product']->price_minor) / 100, 2) }} each</div></div>
                <form method="POST" action="{{ route('shop.cart.update', $cartItem['product']) }}" class="cp-cart-update">@csrf @method('PATCH')<input type="hidden" name="dashboard_cart" value="1"><label class="sr-only" for="cart-qty-{{ $cartItem['product']->id }}">Quantity for {{ $cartItem['product']->name }}</label><input id="cart-qty-{{ $cartItem['product']->id }}" class="cp-qty" type="number" name="quantity" min="1" max="{{ min(10, (int) $cartItem['product']->stock_quantity) }}" value="{{ $cartItem['quantity'] }}"><button class="cp-btn" type="submit">Update</button></form>
                <form method="POST" action="{{ route('shop.cart.remove', $cartItem['product']) }}">@csrf @method('DELETE')<input type="hidden" name="dashboard_cart" value="1"><button class="cp-tx" type="submit">Remove</button></form>
            </article>
        @empty
            <div class="cp-empty"><b>Your cart is empty.</b><span>Add a product from the shop above to see it here.</span></div>
        @endforelse
        @if($dashboardCartItems->isNotEmpty())
            <div class="cp-cart-total"><strong>Subtotal</strong><strong>{{ $dashboardCartItems->first()['product']->currency }} {{ number_format($cartSubtotalMinor / 100, 2) }}</strong></div>
            <p class="cp-hint">Delivery and any final discounts are confirmed during checkout.</p>
        @endif
    </section>

    <section id="notifications" class="cp-card cp-sec">
        <div class="cp-sh">
            <div><h2>Notifications</h2><p>Recent updates for your orders, saved pets, and adoption inquiries.</p></div>
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button class="cp-btn" type="submit">Mark all read</button>
            </form>
        </div>
        @if($inAppNotifications->isEmpty())
            <div class="cp-empty"><b>You're all caught up.</b><span>New account updates will appear here.</span></div>
        @else
            <div class="cp-notifications-list">
                @foreach($inAppNotifications as $notification)
                    <article class="cp-notification-row {{ $notification->read_at ? '' : 'unread' }}">
                        <div class="cp-notification-copy">
                            <strong>{{ $notification->title }}</strong>
                            <span>{{ $notification->body }}</span>
                            <small>{{ $notification->created_at?->diffForHumans() }}</small>
                        </div>
                        <div class="cp-notification-actions">
                            @if(! $notification->read_at)
                                <form method="POST" action="{{ route('notifications.read', $notification) }}">@csrf<button class="cp-tx" type="submit">Mark read</button></form>
                            @endif
                            @if($notification->action_url)
                                <a class="cp-tx" href="{{ route('notifications.open', $notification) }}" target="_blank" rel="noopener">Open</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            {{ $inAppNotifications->fragment('notifications')->links() }}
        @endif
    </section>

    <section id="devices" class="cp-card cp-sec">
        <div class="cp-sh">
            <div><h2>Devices &amp; Security</h2><p>Review signed-in devices and update your account security.</p></div>
            <form method="POST" action="{{ route('devices.revoke-others') }}">
                @csrf @method('DELETE')
                <button class="cp-btn" type="submit">Sign out other devices</button>
            </form>
        </div>
        @forelse($deviceSessions as $device)
            @php($deviceIsActive = $device->revoked_at === null && ! $device->expires_at->isPast())
            <article class="cp-dv flex-wrap sm:flex-nowrap">
                <div class="cp-av" style="width:40px;height:40px">⌘</div>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2 font-semibold text-[var(--cp-ink)]">
                        {{ $device->device_name ?: 'Unknown device' }}
                        @if($device->id === $currentDeviceId)<span class="cp-cur">This device</span>@endif
                        <span class="cp-badge {{ $deviceIsActive ? 'cp-badge-approved' : 'cp-badge-done' }}">{{ $deviceIsActive ? 'Active' : 'Signed out or expired' }}</span>
                    </div>
                    <div class="mt-1 text-xs text-[var(--cp-muted)]">{{ $device->platform ?: 'Unknown platform' }} &middot; Last active {{ $device->last_activity_at?->diffForHumans() }}</div>
                </div>
                @if($deviceIsActive && $device->id !== $currentDeviceId)
                    <form method="POST" action="{{ route('devices.revoke', $device->id) }}">@csrf @method('DELETE')<button class="cp-tx" type="submit">Sign out</button></form>
                @endif
            </article>
        @empty
            <div class="cp-empty"><b>No device sessions recorded.</b></div>
        @endforelse
        {{ $deviceSessions->fragment('devices')->links() }}
        <div class="cp-settings-security-link">
            <p>Change password, set up two-factor authentication, or manage passkeys.</p>
            <a href="{{ route('security.edit') }}" target="_blank" rel="noopener" class="cp-btn">Open advanced security in a new tab</a>
        </div>
    </section>

    <section id="account-settings" class="cp-card cp-sec">
        <div class="cp-sh"><div><h2>Account Settings</h2><p>Update your profile and choose how PawHaven looks and notifies you.</p></div></div>

        <div class="cp-settings-grid">
            <section class="cp-card cp-blk">
                <h2>Profile</h2>
                <p class="cp-sub">Your details are used for order and adoption updates.</p>
                <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="cp-settings-form">
                    @csrf
                    <label><span class="cp-lbl">Name</span><input class="cp-inp" name="name" value="{{ old('name', auth()->user()->name) }}" required></label>
                    <label><span class="cp-lbl">Email</span><input class="cp-inp" type="email" name="email" value="{{ old('email', auth()->user()->email) }}" required></label>
                    <label><span class="cp-lbl">Phone</span><input class="cp-inp" name="phone" value="{{ old('phone', auth()->user()->phone) }}"></label>
                    <label><span class="cp-lbl">City</span><input class="cp-inp" name="city" value="{{ old('city', auth()->user()->city) }}"></label>
                    <label class="cp-settings-wide"><span class="cp-lbl">About you</span><textarea class="cp-inp" name="bio" rows="3">{{ old('bio', auth()->user()->bio) }}</textarea></label>
                    <label class="cp-settings-wide"><span class="cp-lbl">Profile photo</span><input class="cp-inp" type="file" name="photo" accept="image/png,image/jpeg,image/webp"></label>
                    <button class="cp-btn cp-btn-primary" type="submit">Save profile</button>
                </form>
            </section>

            <section id="appearance" class="cp-card cp-blk">
                <h2>Appearance</h2>
                <p class="cp-sub">The selected theme applies to the dashboard and customer browsing pages.</p>
                <div class="cp-appearance-options">
                    @foreach(['light' => 'Light', 'dark' => 'Dark', 'system' => 'System'] as $mode => $label)
                        <form method="POST" action="{{ route('appearance.update') }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="appearance" value="{{ $mode }}">
                            <button class="cp-appearance-option {{ $appearancePreference === $mode ? 'on' : '' }}" type="submit" aria-pressed="{{ $appearancePreference === $mode ? 'true' : 'false' }}">
                                <strong>{{ $label }}</strong>
                                <span>{{ $mode === 'system' ? 'Follow your device' : ($mode === 'dark' ? 'Low-glare surfaces' : 'Light surfaces') }}</span>
                            </button>
                        </form>
                    @endforeach
                </div>
            </section>

            <section class="cp-card cp-blk cp-settings-wide">
                <h2>Notification preferences</h2>
                <p class="cp-sub">Choose which account updates to receive.</p>
                <form method="POST" action="{{ route('notifications.update') }}" class="cp-settings-notifications">
                    @csrf @method('PATCH')
                    @foreach([
                        'order_updates' => 'Order and request updates',
                        'adoption_alerts' => 'Adoption alerts',
                        'saved_pet_updates' => 'Saved pet updates',
                        'tips_and_offers' => 'Tips and offers',
                    ] as $key => $label)
                        <label class="cp-row"><span>{{ $label }}</span><span class="cp-switch-wrap"><input type="hidden" name="{{ $key }}" value="0"><input type="checkbox" name="{{ $key }}" value="1" @checked($notificationPreferences[$key])></span></label>
                    @endforeach
                    <button class="cp-btn cp-btn-primary" type="submit">Save notification preferences</button>
                </form>
            </section>
        </div>
    </section>
</x-layouts::app>
