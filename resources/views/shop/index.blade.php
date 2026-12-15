<x-storefront-layout title="PawHaven Pet Shop" description="Browse official PawHaven pet food, treats, collars, and aquarium supplies with Cash on Delivery.">
    <section class="bg-gradient-to-br from-[#effaf2] via-white to-[#f6fbf8] border-b border-[#e2ece6] py-12 sm:py-14">
        <div class="mx-auto max-w-[1200px] px-4 sm:px-6">
            <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-6">
                <div>
                    <span class="inline-flex items-center gap-2 rounded-full bg-[#d8f3dc] px-3.5 py-1 text-xs font-semibold text-[#1b4332]">
                        PawHaven Official Store · Cash on Delivery
                    </span>
                    <h1 class="mt-3 text-3xl sm:text-4xl font-bold text-[#1b4332]">Pet Shop &amp; Essentials</h1>
                    <p class="mt-2 max-w-2xl text-sm sm:text-base text-[#587064]">
                        Centrally managed pet nutrition, accessories, and daily care essentials shipped directly by PawHaven.
                    </p>
                </div>

                <form method="GET" action="{{ route('shop.index') }}" class="flex flex-wrap items-center gap-2.5">
                    @if($activeCategoryId)
                        <input type="hidden" name="category" value="{{ $activeCategoryId }}">
                    @endif
                    <input
                        type="search"
                        name="q"
                        value="{{ $search }}"
                        placeholder="Search products or SKU..."
                        class="w-full sm:w-64 rounded-full border border-[#e2ece6] bg-white px-4 py-2.5 text-sm text-[#1b2a22] placeholder-[#587064]/70 focus:border-[#2d6a4f] focus:outline-none"
                    >
                    <select
                        name="sort"
                        aria-label="Sort products"
                        onchange="this.form.submit()"
                        class="rounded-full border border-[#e2ece6] bg-white px-4 py-2.5 text-sm text-[#1b2a22] focus:border-[#2d6a4f] focus:outline-none"
                    >
                        <option value="featured" @selected($sort === 'featured')>Featured</option>
                        <option value="newest" @selected($sort === 'newest')>Newest</option>
                        <option value="price_asc" @selected($sort === 'price_asc')>Price: Low to High</option>
                        <option value="price_desc" @selected($sort === 'price_desc')>Price: High to Low</option>
                    </select>
                    <button type="submit" class="rounded-full bg-[#2d6a4f] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#1b4332] transition-colors">
                        Filter
                    </button>
                </form>
            </div>

            {{-- Category Filter Chips --}}
            <div class="mt-6 flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('shop.index', array_filter(['q' => $search, 'sort' => $sort !== 'featured' ? $sort : null])) }}"
                    class="rounded-full px-4 py-2 text-xs font-semibold border transition-colors {{ $activeCategoryId === null ? 'bg-[#1b4332] text-white border-[#1b4332]' : 'bg-white text-[#1b2a22] border-[#e2ece6] hover:border-[#2d6a4f]' }}"
                >
                    All Supplies
                </a>
                @foreach($categories as $category)
                    <a
                        href="{{ route('shop.index', array_filter(['category' => $category->id, 'q' => $search, 'sort' => $sort !== 'featured' ? $sort : null])) }}"
                        class="rounded-full px-4 py-2 text-xs font-semibold border transition-colors {{ $activeCategoryId === $category->id ? 'bg-[#1b4332] text-white border-[#1b4332]' : 'bg-white text-[#1b2a22] border-[#e2ece6] hover:border-[#2d6a4f]' }}"
                    >
                        {{ $category->name }} ({{ $category->products_count }})
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-[1200px] px-4 sm:px-6 py-10">
        @if($products->isEmpty())
            <div class="rounded-2xl border border-dashed border-[#e2ece6] bg-[#effaf2]/50 p-12 text-center">
                <h2 class="text-xl font-bold text-[#1b4332]">No products matched your filter</h2>
                <p class="mt-2 text-sm text-[#587064]">Try clearing your search or viewing all PawHaven categories.</p>
                <a href="{{ route('shop.index') }}" class="mt-5 inline-flex items-center rounded-full bg-[#2d6a4f] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#1b4332]">
                    View All Products
                </a>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                @foreach($products as $product)
                    @php
                        $effectiveUnitMinor = (int) ($product->display_effective_unit_minor ?? $product->display_price_minor ?? ($product->sale_price_minor ?? $product->price_minor));
                        $baseUnitMinor = (int) ($product->display_base_unit_minor ?? $product->price_minor);
                        $isOnSale = (bool) ($product->display_is_on_sale ?? ($effectiveUnitMinor < $baseUnitMinor));
                    @endphp
                    <article class="group flex flex-col justify-between overflow-hidden rounded-2xl border border-[#e2ece6] bg-white shadow-xs hover:shadow-md transition-all">
                        <div>
                            <a href="{{ route('shop.show', $product->slug) }}" class="relative block aspect-[4/3] w-full overflow-hidden bg-[#f8fbf9] p-3">
                                @if($product->image_path)
                                    <img
                                        src="{{ $product->image_path }}"
                                        alt="{{ $product->name }}"
                                        class="h-full w-full object-contain transition-transform duration-300 group-hover:scale-[1.03]"
                                        loading="lazy"
                                    >
                                @else
                                    <div class="flex h-full w-full items-center justify-center text-xs text-[#587064]">No image</div>
                                @endif
                                <span class="absolute top-3 left-3 rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $product->stock_quantity > 0 ? 'bg-[#d8f3dc] text-[#1b4332]' : 'bg-rose-100 text-rose-800' }}">
                                    {{ $product->stock_quantity > 0 ? 'In Stock ('.$product->stock_quantity.')' : 'Out of Stock' }}
                                </span>
                            </a>
                            <div class="p-4 pb-2">
                                <span class="text-[11px] font-semibold uppercase tracking-wider text-[#245C45]">
                                    {{ $product->category->name ?? 'Supplies' }}
                                </span>
                                <h2 class="mt-1 text-base font-bold text-[#1b4332] leading-snug">
                                    <a href="{{ route('shop.show', $product->slug) }}" class="hover:text-[#2d6a4f]">{{ $product->name }}</a>
                                </h2>
                                <p class="mt-1.5 text-xs text-[#587064] line-clamp-2 leading-relaxed">
                                    {{ $product->short_description ?: $product->description }}
                                </p>
                            </div>
                        </div>

                        <div class="p-4 pt-2 space-y-3">
                            <div class="flex items-baseline gap-2">
                                <span class="text-lg font-bold text-[#1b4332]">{{ $product->currency }} {{ number_format($effectiveUnitMinor / 100, 2) }}</span>
                                @if($isOnSale)
                                    <span class="text-xs text-[#587064] line-through">{{ $product->currency }} {{ number_format($baseUnitMinor / 100, 2) }}</span>
                                @endif
                            </div>

                            <div class="flex items-center gap-2">
                                <a
                                    href="{{ route('shop.show', $product->slug) }}"
                                    class="flex-1 rounded-full border border-[#e2ece6] py-2 text-center text-xs font-semibold text-[#1b4332] hover:bg-[#effaf2] transition-colors"
                                >
                                    Details
                                </a>
                                @if(! (auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isStaff())))
                                    @if($product->stock_quantity > 0)
                                        <form method="POST" action="{{ route('shop.cart.add') }}" class="flex-1">
                                            @csrf
                                            <input type="hidden" name="product_id" value="{{ $product->id }}">
                                            <input type="hidden" name="quantity" value="1">
                                            <button type="submit" class="w-full rounded-full bg-[#2d6a4f] py-2 text-xs font-semibold text-white hover:bg-[#1b4332] transition-colors">
                                                Add to Cart
                                            </button>
                                        </form>
                                    @else
                                        <button type="button" disabled class="flex-1 rounded-full bg-zinc-100 py-2 text-xs font-semibold text-zinc-400 cursor-not-allowed">
                                            Sold Out
                                        </button>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="mt-10">
                {{ $products->links() }}
            </div>
        @endif
    </section>
</x-storefront-layout>
