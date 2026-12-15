<x-storefront-layout title="Shopping Cart & Checkout" description="Review your PawHaven cart items and complete Cash on Delivery checkout.">
    <section
        class="mx-auto max-w-[1200px] px-4 sm:px-6 py-10"
        x-data="{
            submissionKey: crypto.randomUUID(),
            quoteLoading: false,
            quoteMessage: '',
            totalFormatted: '{{ $currency }} {{ number_format($subtotalMinor / 100, 2) }}',
            breakdown: '',
            signature: '',
            issuedAt: '',
            priceChangeNeedsAcceptance: false,
            priceChangeAccepted: false,
            async refreshQuote() {
                const form = document.getElementById('cart-checkout-form');
                if (!form) return;
                const previousSignature = this.signature;
                this.quoteLoading = true;
                this.quoteMessage = '';
                const data = new FormData(form);
                try {
                    const response = await fetch('{{ route('shop.cart.quote') }}', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': data.get('_token')
                        },
                        body: data
                    });
                    const quote = await response.json();
                    if (!response.ok) throw new Error(quote.message || 'Unable to confirm current cart total.');
                    if (previousSignature && previousSignature !== quote.signature) {
                        this.priceChangeNeedsAcceptance = true;
                        this.priceChangeAccepted = false;
                    }
                    this.totalFormatted = quote.currency + ' ' + (quote.total_minor / 100).toFixed(2);
                    this.issuedAt = quote.issued_at;
                    this.signature = quote.signature;
                    const parts = ['Subtotal: ' + quote.currency + ' ' + (quote.subtotal_minor / 100).toFixed(2)];
                    if (quote.promotion_discount_minor > 0) parts.push('Promotion: -' + quote.currency + ' ' + (quote.promotion_discount_minor / 100).toFixed(2));
                    if (quote.coupon_discount_minor > 0) parts.push('Coupon: -' + quote.currency + ' ' + (quote.coupon_discount_minor / 100).toFixed(2));
                    parts.push('Delivery: ' + quote.currency + ' ' + (quote.delivery_fee_minor / 100).toFixed(2));
                    this.breakdown = parts.join(' · ');
                } catch (error) {
                    this.signature = '';
                    this.issuedAt = '';
                    this.quoteMessage = error.message;
                } finally {
                    this.quoteLoading = false;
                }
            }
        }"
        x-init="@if($items !== [] && auth()->check() && auth()->user()->isCustomer()) refreshQuote() @endif"
    >
        <div class="flex flex-wrap items-center justify-between gap-4 mb-8">
            <div>
                <h1 class="text-3xl font-bold text-[#1b4332]">Shopping Cart</h1>
                <p class="mt-1 text-sm text-[#587064]">Review quantities, remove items, and place a Cash on Delivery order.</p>
            </div>
            <a href="{{ route('shop.index') }}" class="rounded-full border border-[#e2ece6] px-5 py-2.5 text-xs font-semibold text-[#1b4332] hover:bg-[#effaf2] transition-colors">
                &larr; Continue Shopping
            </a>
        </div>

        @if($errors->any())
            <div role="alert" class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($items === [])
            <div class="rounded-2xl border border-dashed border-[#e2ece6] bg-[#effaf2]/50 p-12 text-center">
                <h2 class="text-xl font-bold text-[#1b4332]">Your cart is empty</h2>
                <p class="mt-2 text-sm text-[#587064]">Explore official PawHaven supplies to add items to your cart.</p>
                <a href="{{ route('shop.index') }}" class="mt-5 inline-flex items-center rounded-full bg-[#2d6a4f] px-6 py-3 text-sm font-semibold text-white hover:bg-[#1b4332]">
                    Browse Pet Shop
                </a>
            </div>
        @else
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                <div class="lg:col-span-7 space-y-4">
                    @foreach($items as $line)
                        @php
                            $product = $line['product'];
                            $maxQty = min(10, (int) $product->stock_quantity);
                        @endphp
                        <div class="rounded-2xl border border-[#e2ece6] bg-white p-4 sm:p-5 flex flex-col sm:flex-row items-start sm:items-center gap-4">
                            <a href="{{ route('shop.show', $product->slug) }}" class="h-24 w-24 shrink-0 rounded-xl bg-[#f8fbf9] border border-[#e2ece6] p-2 flex items-center justify-center">
                                @if($product->image_path)
                                    <img src="{{ $product->image_path }}" alt="{{ $product->name }}" class="h-full w-full object-contain">
                                @endif
                            </a>
                            <div class="flex-1 min-w-0">
                                <div class="text-[11px] font-semibold uppercase tracking-wider text-[#40916c]">{{ $product->category->name ?? 'Supplies' }}</div>
                                <a href="{{ route('shop.show', $product->slug) }}" class="font-bold text-base text-[#1b4332] hover:underline block">{{ $product->name }}</a>
                                <div class="text-xs text-[#587064] mt-0.5">
                                    Unit price: {{ $product->currency }} {{ number_format($line['unit_minor'] / 100, 2) }} · Available: {{ $product->stock_quantity }}
                                </div>
                            </div>
                            <div class="flex items-center gap-2.5 w-full sm:w-auto justify-between sm:justify-end">
                                <form method="POST" action="{{ route('shop.cart.update', $product) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    @method('PATCH')
                                    <input
                                        type="number"
                                        name="quantity"
                                        min="1"
                                        max="{{ $maxQty }}"
                                        value="{{ $line['quantity'] }}"
                                        aria-label="Quantity for {{ $product->name }}"
                                        class="w-16 rounded-xl border border-[#e2ece6] px-2.5 py-1.5 text-center text-sm font-semibold"
                                    >
                                    <button type="submit" class="rounded-xl border border-[#e2ece6] px-3 py-1.5 text-xs font-semibold text-[#1b4332] hover:bg-[#effaf2]">
                                        Update
                                    </button>
                                </form>

                                <form method="POST" action="{{ route('shop.cart.remove', $product) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-xl border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">
                                        Remove
                                    </button>
                                </form>
                            </div>
                            <div class="text-right font-bold text-base text-[#1b4332] sm:min-w-[96px]">
                                {{ $product->currency }} {{ number_format($line['line_total_minor'] / 100, 2) }}
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="lg:col-span-5 rounded-2xl border border-[#e2ece6] bg-[#fafdfb] p-6 space-y-5">
                    <h2 class="text-xl font-bold text-[#1b4332]">Cash on Delivery Checkout</h2>

                    <div class="rounded-xl bg-white border border-[#e2ece6] p-4 space-y-1.5">
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-[#587064]">Cart Subtotal ({{ $cartCount }} item{{ $cartCount === 1 ? '' : 's' }})</span>
                            <span class="font-bold text-[#1b4332]">{{ $currency }} {{ number_format($subtotalMinor / 100, 2) }}</span>
                        </div>
                        @auth
                            @if(auth()->user()->isCustomer())
                                <div class="flex items-center justify-between text-base pt-2 border-t border-[#e2ece6]">
                                    <span class="font-bold text-[#1b4332]">Estimated Total</span>
                                    <span class="font-bold text-[#2d6a4f]" x-text="quoteLoading ? 'Calculating...' : totalFormatted"></span>
                                </div>
                                <p class="text-[11px] text-[#587064]" x-text="quoteLoading ? 'Confirming live pricing and delivery...' : breakdown"></p>
                            @endif
                        @endauth
                    </div>

                    @guest
                        <div class="rounded-xl border border-[#d8f3dc] bg-[#effaf2] p-4 text-sm text-[#1b4332] space-y-3">
                            <p class="font-semibold">Log in or create a Customer account to place your Cash on Delivery order.</p>
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('login') }}" class="rounded-full bg-[#2d6a4f] px-5 py-2.5 text-xs font-semibold text-white hover:bg-[#1b4332]">Log In</a>
                                <a href="{{ route('register') }}" class="rounded-full border border-[#2d6a4f] px-5 py-2.5 text-xs font-semibold text-[#1b4332] hover:bg-white">Create Account</a>
                            </div>
                        </div>
                    @else
                        @if(! auth()->user()->isCustomer())
                            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs font-medium text-amber-900">
                                Please sign in with a Customer account to complete storefront checkout.
                            </div>
                        @else
                            <form id="cart-checkout-form" method="POST" action="{{ route('shop.cart.checkout') }}" class="space-y-4">
                                @csrf
                                <input type="hidden" name="submission_key" :value="submissionKey">
                                <input type="hidden" name="pricing_signature" :value="signature">
                                <input type="hidden" name="pricing_issued_at" :value="issuedAt">
                                <input type="hidden" name="accepted_pricing_signature" :value="!priceChangeNeedsAcceptance || priceChangeAccepted ? signature : ''">

                                <div>
                                    <label for="checkout-coupon" class="block text-xs font-semibold uppercase tracking-wider text-[#587064] mb-1">Coupon Code (Optional)</label>
                                    <input
                                        id="checkout-coupon"
                                        type="text"
                                        name="coupon_code"
                                        value="{{ old('coupon_code') }}"
                                        @change="refreshQuote()"
                                        class="w-full rounded-xl border border-[#e2ece6] bg-white px-3.5 py-2.5 text-sm uppercase"
                                        autocomplete="off"
                                    >
                                    <p class="mt-1 text-xs text-rose-700" x-show="quoteMessage" x-text="quoteMessage"></p>
                                </div>

                                <label x-show="priceChangeNeedsAcceptance" x-cloak class="flex items-start gap-2 rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                                    <input type="checkbox" class="mt-0.5 rounded border-amber-500" x-model="priceChangeAccepted">
                                    <span>The price changed. I reviewed and accept the updated total shown above.</span>
                                </label>

                                <div>
                                    <label for="checkout-phone" class="block text-xs font-semibold uppercase tracking-wider text-[#587064] mb-1">Contact Phone</label>
                                    <input
                                        id="checkout-phone"
                                        type="tel"
                                        name="customer_phone"
                                        value="{{ old('customer_phone') }}"
                                        placeholder="Include country calling code"
                                        class="w-full rounded-xl border border-[#e2ece6] bg-white px-3.5 py-2.5 text-sm"
                                        required
                                    >
                                </div>

                                <div>
                                    <label for="checkout-address" class="block text-xs font-semibold uppercase tracking-wider text-[#587064] mb-1">Shipping Address</label>
                                    <input
                                        id="checkout-address"
                                        type="text"
                                        name="shipping_address"
                                        value="{{ old('shipping_address') }}"
                                        placeholder="Street address & Apt"
                                        class="w-full rounded-xl border border-[#e2ece6] bg-white px-3.5 py-2.5 text-sm"
                                        required
                                    >
                                </div>

                                <div>
                                    <label for="checkout-city" class="block text-xs font-semibold uppercase tracking-wider text-[#587064] mb-1">City</label>
                                    <input
                                        id="checkout-city"
                                        type="text"
                                        name="shipping_city"
                                        value="{{ old('shipping_city') }}"
                                        placeholder="City / Region"
                                        class="w-full rounded-xl border border-[#e2ece6] bg-white px-3.5 py-2.5 text-sm"
                                        required
                                    >
                                </div>

                                <div>
                                    <label for="checkout-notes" class="block text-xs font-semibold uppercase tracking-wider text-[#587064] mb-1">Delivery Notes (Optional)</label>
                                    <textarea
                                        id="checkout-notes"
                                        name="notes"
                                        rows="2"
                                        placeholder="Special delivery instructions..."
                                        class="w-full rounded-xl border border-[#e2ece6] bg-white px-3.5 py-2 text-sm"
                                    >{{ old('notes') }}</textarea>
                                </div>

                                <button
                                    type="submit"
                                    :disabled="quoteLoading || !signature || (priceChangeNeedsAcceptance && !priceChangeAccepted)"
                                    class="w-full rounded-full bg-[#2d6a4f] py-3.5 text-sm font-semibold text-white hover:bg-[#1b4332] transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    Place COD Order &rarr;
                                </button>
                            </form>
                        @endif
                    @endguest
                </div>
            </div>
        @endif
    </section>
</x-storefront-layout>
