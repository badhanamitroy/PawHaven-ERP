<x-storefront-layout :title="$product->name" :description="$product->short_description ?: $product->description">
    @php
        $effectiveUnitMinor = (int) ($product->display_effective_unit_minor ?? $product->display_price_minor ?? ($product->sale_price_minor ?? $product->price_minor));
        $baseUnitMinor = (int) ($product->display_base_unit_minor ?? $product->price_minor);
        $isOnSale = (bool) ($product->display_is_on_sale ?? ($effectiveUnitMinor < $baseUnitMinor));
        $maxQty = min(10, max(1, (int) $product->stock_quantity));
    @endphp

    <section class="mx-auto max-w-[1200px] px-4 sm:px-6 py-8 sm:py-12">
        <nav class="mb-6 text-xs text-[#587064]" aria-label="Breadcrumb">
            <a href="{{ route('public.home') }}" class="hover:text-[#1b4332]">Home</a>
            <span class="mx-1.5">/</span>
            <a href="{{ route('shop.index') }}" class="hover:text-[#1b4332]">Pet Shop</a>
            @if($product->category)
                <span class="mx-1.5">/</span>
                <a href="{{ route('shop.index', ['category' => $product->category->id]) }}" class="hover:text-[#1b4332]">{{ $product->category->name }}</a>
            @endif
            <span class="mx-1.5">/</span>
            <span class="font-semibold text-[#1b4332]">{{ $product->name }}</span>
        </nav>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-start">
            <div class="lg:col-span-6 rounded-2xl border border-[#e2ece6] bg-[#f8fbf9] p-6 flex items-center justify-center aspect-[4/3]">
                @if($product->image_path)
                    <img
                        src="{{ $product->image_path }}"
                        alt="{{ $product->name }}"
                        class="max-h-[420px] w-full object-contain"
                    >
                @else
                    <span class="text-sm text-[#587064]">No product image available</span>
                @endif
            </div>

            <div class="lg:col-span-6 space-y-5">
                <div class="flex flex-wrap items-center gap-2">
                    @if($product->category)
                        <span class="rounded-full bg-[#effaf2] border border-[#d8f3dc] px-3 py-1 text-xs font-semibold text-[#1b4332]">
                            {{ $product->category->name }}
                        </span>
                    @endif
                    <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $product->stock_quantity > 0 ? 'bg-[#d8f3dc] text-[#1b4332]' : 'bg-rose-100 text-rose-800' }}">
                        {{ $product->stock_quantity > 0 ? $product->stock_quantity.' in stock' : 'Out of stock' }}
                    </span>
                    <span class="text-xs text-[#587064]">SKU: <strong class="text-[#1b2a22]">{{ $product->sku }}</strong></span>
                </div>

                <h1 class="text-3xl sm:text-4xl font-bold text-[#1b4332]">{{ $product->name }}</h1>

                <div class="flex items-baseline gap-3">
                    <span class="text-3xl font-bold text-[#1b4332]">{{ $product->currency }} {{ number_format($effectiveUnitMinor / 100, 2) }}</span>
                    @if($isOnSale)
                        <span class="text-base text-[#587064] line-through">{{ $product->currency }} {{ number_format($baseUnitMinor / 100, 2) }}</span>
                    @endif
                </div>

                @if($product->short_description)
                    <p class="text-base font-medium text-[#1b2a22]">{{ $product->short_description }}</p>
                @endif

                @if($product->description)
                    <div class="rounded-2xl border border-[#e2ece6] bg-[#fafdfb] p-4 text-sm text-[#587064] leading-relaxed whitespace-pre-line">{{ trim($product->description) }}</div>
                @endif

                @if($product->ingredients || $product->storage_instructions)
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                        @if($product->ingredients)
                            <div class="rounded-xl border border-[#e2ece6] p-3.5">
                                <h2 class="font-bold uppercase tracking-wider text-[#1b4332] mb-1">Ingredients / Materials</h2>
                                <p class="text-[#587064] leading-relaxed">{{ $product->ingredients }}</p>
                            </div>
                        @endif
                        @if($product->storage_instructions)
                            <div class="rounded-xl border border-[#e2ece6] p-3.5">
                                <h2 class="font-bold uppercase tracking-wider text-[#1b4332] mb-1">Storage &amp; Care</h2>
                                <p class="text-[#587064] leading-relaxed">{{ $product->storage_instructions }}</p>
                            </div>
                        @endif
                    </div>
                @endif

                @if(auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isStaff()))
                    <div class="rounded-xl border border-[#d8f3dc] bg-[#effaf2] px-4 py-3 text-xs font-medium text-[#1b4332]">
                        Admin Storefront View — Customer purchasing and checkout controls are hidden for Admin accounts.
                    </div>
                @elseif($product->stock_quantity > 0)
                    <form method="POST" action="{{ route('shop.cart.add') }}" class="flex flex-wrap items-center gap-3 pt-2">
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                        <label for="detail-qty" class="text-xs font-semibold uppercase tracking-wider text-[#587064]">Qty</label>
                        <input
                            id="detail-qty"
                            type="number"
                            name="quantity"
                            min="1"
                            max="{{ $maxQty }}"
                            value="1"
                            class="w-20 rounded-full border border-[#e2ece6] bg-white px-4 py-2.5 text-center text-sm font-semibold text-[#1b2a22] focus:border-[#2d6a4f] focus:outline-none"
                        >
                        <button type="submit" class="rounded-full bg-[#2d6a4f] px-7 py-3 text-sm font-semibold text-white hover:bg-[#1b4332] transition-colors">
                            Add to Cart
                        </button>
                        <a href="{{ route('shop.cart') }}" class="rounded-full border border-[#e2ece6] px-5 py-3 text-sm font-semibold text-[#1b4332] hover:bg-[#effaf2] transition-colors">
                            View Cart
                        </a>
                    </form>
                @else
                    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">
                        This item is currently out of stock.
                    </div>
                @endif

                <div class="rounded-xl bg-[#effaf2] border border-[#d8f3dc] p-4 text-xs text-[#1b4332]">
                    <strong>Direct PawHaven Fulfillment:</strong> Sold directly by PawHaven with Cash on Delivery (COD) and transparent inventory tracking.
                </div>
            </div>
        </div>

        @if($relatedProducts->isNotEmpty())
            <div class="mt-16 pt-10 border-t border-[#e2ece6]">
                <h2 class="text-2xl font-bold text-[#1b4332] mb-6">More PawHaven Supplies</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    @foreach($relatedProducts as $related)
                        @php
                            $relPrice = (int) ($related->display_effective_unit_minor ?? $related->sale_price_minor ?? $related->price_minor);
                        @endphp
                        <a href="{{ route('shop.show', $related->slug) }}" class="rounded-2xl border border-[#e2ece6] bg-white p-4 hover:shadow-md transition-all flex flex-col justify-between">
                            <div class="aspect-[4/3] bg-[#f8fbf9] rounded-xl p-2 mb-3 flex items-center justify-center">
                                @if($related->image_path)
                                    <img src="{{ $related->image_path }}" alt="{{ $related->name }}" class="h-full w-full object-contain">
                                @endif
                            </div>
                            <div>
                                <div class="text-xs font-semibold text-[#245C45]">{{ $related->category->name ?? 'Supplies' }}</div>
                                <div class="font-bold text-sm text-[#1b4332] mt-0.5">{{ $related->name }}</div>
                                <div class="text-sm font-bold text-[#1b4332] mt-2">{{ $related->currency }} {{ number_format($relPrice / 100, 2) }}</div>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </section>
</x-storefront-layout>
