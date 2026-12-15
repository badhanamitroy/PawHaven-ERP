@php
    use App\Facades\Settings;
    use App\Http\Controllers\ShopCartController;

    $p = $previewSettings ?? [];
    $brandName = $p['brand.name'] ?? Settings::get('brand.name', 'PawHaven');
    $brandTagline = $p['brand.tagline'] ?? Settings::get('brand.tagline', 'Find Pets. Give Hope. Shop with Love.');
    $announcementEnabled = isset($p['homepage.announcement_enabled']) ? (bool)$p['homepage.announcement_enabled'] : filter_var(Settings::get('homepage.announcement_enabled', true), FILTER_VALIDATE_BOOLEAN);
    $announcementText = $p['homepage.announcement_text'] ?? Settings::get('homepage.announcement_text', 'Connecting ethical breeders, local shelters, and loving families across the community.');
    $heroHeadline = $p['homepage.hero_headline'] ?? Settings::get('homepage.hero_headline', 'Your next best friend is waiting.');
    $heroSupporting = $p['homepage.hero_supporting'] ?? Settings::get('homepage.hero_supporting', Settings::get('homepage.hero_supporting_text', 'Discover pets, shop food and accessories, and help animals find loving homes—all in one place.'));
    $ctaPrimary = $p['homepage.cta_primary_label'] ?? Settings::get('homepage.cta_primary_label', 'Explore Pets');
    $ctaPrimaryUrl = $p['homepage.cta_primary_url'] ?? Settings::get('homepage.cta_primary_url', '#find-pets');
    $ctaSecondary = $p['homepage.cta_secondary_label'] ?? Settings::get('homepage.cta_secondary_label', 'Shop Pet Supplies');
    $ctaSecondaryUrl = $p['homepage.cta_secondary_url'] ?? Settings::get('homepage.cta_secondary_url', '#pet-shop');
    $ctaAdoption = $p['homepage.cta_adoption_label'] ?? Settings::get('homepage.cta_adoption_label', 'Explore Adoption');
    $ctaAdoptionUrl = $p['homepage.cta_adoption_url'] ?? Settings::get('homepage.cta_adoption_url', '#adoption-rescue');

    $sectionMarketplace = isset($p['homepage.section_marketplace_visible']) ? (bool)$p['homepage.section_marketplace_visible'] : filter_var(Settings::get('homepage.section_marketplace_visible', true), FILTER_VALIDATE_BOOLEAN);
    $sectionShop = isset($p['homepage.section_shop_visible']) ? (bool)$p['homepage.section_shop_visible'] : filter_var(Settings::get('homepage.section_shop_visible', true), FILTER_VALIDATE_BOOLEAN);
    $sectionAdoption = isset($p['homepage.section_adoption_visible']) ? (bool)$p['homepage.section_adoption_visible'] : filter_var(Settings::get('homepage.section_adoption_visible', true), FILTER_VALIDATE_BOOLEAN);
    $sectionBreeds = isset($p['homepage.section_breeds_visible']) ? (bool)$p['homepage.section_breeds_visible'] : filter_var(Settings::get('homepage.section_breeds_visible', true), FILTER_VALIDATE_BOOLEAN);
    $sectionCommunity = isset($p['homepage.section_community_visible']) ? (bool)$p['homepage.section_community_visible'] : filter_var(Settings::get('homepage.section_community_visible', true), FILTER_VALIDATE_BOOLEAN);

    $isStorefrontAdmin = auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isStaff());
    $cartCount = $isStorefrontAdmin ? 0 : array_sum(array_map('intval', (array) session(ShopCartController::SESSION_KEY, [])));
    $shopCategoriesList = $shopCategories ?? collect();
    $activePromotionsList = $activePromotions ?? collect();
    $promoSliderEnabled = isset($p['homepage.promo_slider_enabled'])
        ? (bool) $p['homepage.promo_slider_enabled']
        : filter_var(Settings::get('homepage.promo_slider_enabled', true), FILTER_VALIDATE_BOOLEAN);
    $promoSliderSlides = \App\Services\HomepageCatalogService::resolvePromoSliderSlides(
        $p['homepage.promo_slider_slides'] ?? Settings::get('homepage.promo_slider_slides')
    );
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $brandName }} — {{ $brandTagline }}</title>
    <meta name="description" content="{{ Settings::get('brand.meta_description', 'PawHaven is a premium pet marketplace, adoption and rescue community, breed encyclopedia, and pet supplies shop.') }}">

    @include('partials.favicon')
    @include('partials.custom-cursor-head')

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fluxAppearance
    @include('partials.appearance-script')
</head>
    <body class="public-customer bg-[#FAF8F2] text-[#202820] font-sans antialiased selection:bg-[#245C45] selection:text-white" x-data="{ mobileOpen: false, activeShopCategory: 'all', buyModalOpen: false, buySubmissionKey: '', buyQuoteMessage: '', buyQuoteLoading: false, priceChangeNeedsAcceptance: false, priceChangeAccepted: false, buyProduct: { id: '', name: '', price: '', signature: '', issuedAt: '', breakdown: '' }, async refreshBuyQuote(form) { if (!form) return; const previousSignature = this.buyProduct.signature; this.buyQuoteLoading = true; this.buyProduct.signature = ''; this.buyQuoteMessage = ''; const data = new FormData(form); try { const response = await fetch('{{ route('orders.quote') }}', { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': data.get('_token') }, body: data }); const quote = await response.json(); if (!response.ok) throw new Error(quote.message || 'Price could not be confirmed.'); if (previousSignature && previousSignature !== quote.signature) { this.priceChangeNeedsAcceptance = true; this.priceChangeAccepted = false; } this.buyProduct.price = quote.currency + ' ' + (quote.total_minor / 100).toFixed(2); this.buyProduct.issuedAt = quote.issued_at; const details = []; if (quote.promotion_discount_minor > 0) details.push('Promotion: −' + quote.currency + ' ' + (quote.promotion_discount_minor / 100).toFixed(2)); if (quote.coupon_discount_minor > 0) details.push('Coupon: −' + quote.currency + ' ' + (quote.coupon_discount_minor / 100).toFixed(2)); details.push('Delivery: ' + quote.currency + ' ' + (quote.delivery_fee_minor / 100).toFixed(2)); this.buyProduct.breakdown = details.join(' · '); this.buyProduct.signature = quote.signature; this.buyQuoteMessage = ''; } catch (error) { this.buyProduct.signature = ''; this.buyProduct.issuedAt = ''; this.buyProduct.price = ''; this.buyProduct.breakdown = ''; this.buyQuoteMessage = error.message; } finally { this.buyQuoteLoading = false; } } }">
    @if($errors->has('pricing_signature'))
        <div role="alert" class="border-b border-amber-300 bg-amber-50 px-4 py-3 text-center text-sm font-medium text-amber-900">The price changed before checkout. Reopen the purchase form and review the current total before confirming.</div>
    @endif

    @if(!empty($isDraftPreview))
    {{-- Administrator Draft Preview Banner --}}
    <div class="bg-amber-500 text-black py-2.5 px-4 text-xs font-bold sticky top-0 z-[60] shadow-md border-b border-amber-600 flex items-center justify-between">
        <div class="flex items-center gap-2">
            <svg class="w-4 h-4 text-black shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
            </svg>
            <span>DRAFT PREVIEW MODE — Changes rendered below are not yet published to public visitors.</span>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.homepage.index') }}" class="underline hover:text-white">Back to Customizer</a>
            <form method="POST" action="{{ route('admin.homepage.publish') }}" class="inline">
                @csrf
                <button type="submit" class="px-3 py-1 rounded bg-black text-white hover:bg-neutral-800 text-[11px] font-semibold">Publish Live</button>
            </form>
        </div>
    </div>
    @endif

    @if($announcementEnabled)
    {{-- Top Announcement Bar --}}
    <div class="bg-[#173F32] text-[#FAF8F2] text-xs sm:text-sm py-2 px-4 text-center font-medium">
        <div class="max-w-7xl mx-auto flex items-center justify-center gap-2">
            <span class="inline-flex items-center justify-center w-2 h-2 rounded-full bg-[#F28C75] animate-pulse"></span>
            <span>{{ $announcementText }}</span>
        </div>
    </div>
    @endif

    {{-- ORIGINAL NAVIGATION BAR (PRESERVED) --}}
    <header class="sticky top-0 z-50 bg-[#FAF8F2]/95 backdrop-blur-md border-b border-[#202820]/10 transition-colors">
        <div class="w-full px-4 sm:px-6 lg:px-[5vw]">
            <div class="flex items-center justify-between h-20">
                {{-- Brand Logo --}}
                <a href="{{ route('public.home') }}" class="flex items-center gap-3 group focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45] rounded-lg">
                    <img
                        src="{{ \App\Services\MediaManager::logoUrl('green') }}"
                        alt="{{ $brandName }} Logo"
                        height="48"
                        class="h-12 w-auto max-h-12 max-w-[200px] shrink-0 object-contain transition-transform group-hover:scale-105"
                        style="height: 48px; max-height: 48px; width: auto; max-width: 200px; object-fit: contain;"
                    >
                    <div>
                        <span class="text-2xl font-bold tracking-tight text-[#173F32] block leading-none">{{ $brandName }}</span>
                        <span class="text-[11px] tracking-wider uppercase font-semibold text-[#69736B] block mt-1">Pet Marketplace &amp; Adoption</span>
                    </div>
                </a>

                {{-- Desktop Navigation Links --}}
                <nav class="hidden lg:flex items-center gap-7 text-sm font-medium text-[#202820]" aria-label="Main navigation">
                    <a href="{{ route('public.home') }}" class="text-[#245C45] font-semibold transition-colors hover:text-[#173F32] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45] rounded">Home</a>
                    <a href="#find-pets" class="text-[#69736B] hover:text-[#245C45] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45] rounded">Find Pets</a>
                    <a href="#pet-shop" class="text-[#69736B] hover:text-[#245C45] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45] rounded">Pet Shop</a>
                    <a href="#adoption-rescue" class="text-[#69736B] hover:text-[#245C45] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45] rounded">Adoption &amp; Rescue</a>
                    <a href="#breeds" class="text-[#69736B] hover:text-[#245C45] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45] rounded">Breeds</a>
                    <a href="#community" class="text-[#69736B] hover:text-[#245C45] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45] rounded">Community</a>
                    <a href="{{ route('careers.index') }}" class="text-[#69736B] hover:text-[#245C45] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45] rounded">Careers</a>
                </nav>

                {{-- Desktop Right Actions (Role-Aware Cart + Auth) --}}
                <div class="hidden lg:flex items-center gap-4">
                    @if(! $isStorefrontAdmin)
                        <a
                            href="{{ route('shop.cart') }}"
                            class="relative p-2.5 text-[#202820] hover:text-[#245C45] hover:bg-[#202820]/5 rounded-xl transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45]"
                            title="Shopping Cart (PawHaven Store)"
                        >
                            <span class="sr-only">Shopping Cart: </span>
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                            </svg>
                            <span class="absolute top-1.5 right-1.5 inline-flex items-center justify-center min-w-[16px] h-4 px-1 text-[10px] font-bold text-white bg-[#245C45] rounded-full">
                                {{ $cartCount }}
                            </span>
                        </a>
                    @endif

                    @auth
                        <x-notification-bell variant="light" align="right" />
                        @if(auth()->user()->isSeller())
                            <a href="{{ route('seller.dashboard') }}" class="text-sm font-semibold text-[#245C45] hover:text-[#173F32] px-4 py-2 rounded-lg border border-[#245C45]/20 hover:border-[#245C45] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45]">
                                Seller Dashboard
                            </a>
                        @elseif(! $isStorefrontAdmin)
                            <a href="{{ route('dashboard') }}" class="text-sm font-semibold text-[#245C45] hover:text-[#173F32] px-4 py-2 rounded-lg border border-[#245C45]/20 hover:border-[#245C45] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45]">
                                Customer Dashboard
                            </a>
                        @else
                            <a href="{{ route('admin.dashboard') }}" class="text-xs font-semibold text-[#173F32] px-3 py-1.5 rounded-full bg-[#245C45]/10 hover:bg-[#245C45]/20 transition-colors" title="Admin Dashboard">
                                {{ auth()->user()->name }} (Admin View)
                            </a>
                        @endif
                        <form method="POST" action="{{ route('logout') }}" class="inline">
                            @csrf
                            <button type="submit" class="text-sm font-medium text-[#69736B] hover:text-[#202820] px-3 py-2 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45] rounded">
                                Log Out
                            </button>
                        </form>
                    @else
                        @if (Route::has('login'))
                            <a href="{{ route('login') }}" class="text-sm font-semibold text-[#202820] hover:text-[#245C45] px-4 py-2 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45] rounded">
                                Log In
                            </a>
                        @endif

                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="inline-flex items-center justify-center px-5 py-2.5 rounded-full text-sm font-semibold text-white bg-[#245C45] hover:bg-[#173F32] shadow-sm hover:shadow transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-[#245C45]">
                                Sign Up
                            </a>
                        @endif
                    @endauth
                </div>

                {{-- Mobile Header Right Controls --}}
                <div class="flex lg:hidden items-center gap-1.5">
                    @if(! $isStorefrontAdmin)
                        <a
                            href="{{ route('shop.cart') }}"
                            class="relative p-2 text-[#202820] hover:text-[#245C45] rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45]"
                            title="Shopping Cart (PawHaven Store)"
                        >
                            <span class="sr-only">Shopping Cart: </span>
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                            </svg>
                            <span class="absolute top-1 right-1 inline-flex items-center justify-center min-w-[15px] h-[15px] px-1 text-[9px] font-bold text-white bg-[#245C45] rounded-full">
                                {{ $cartCount }}
                            </span>
                        </a>
                    @endif

                    <button
                        type="button"
                        @click="mobileOpen = !mobileOpen"
                        :aria-expanded="mobileOpen.toString()"
                        aria-label="Toggle navigation menu"
                        class="p-2 rounded-lg text-[#202820] hover:text-[#245C45] hover:bg-[#202820]/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45]"
                    >
                        <svg x-show="!mobileOpen" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                        <svg x-show="mobileOpen" x-cloak class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        {{-- Mobile Drawer Menu --}}
        <div
            x-show="mobileOpen"
            x-cloak
            @click.away="mobileOpen = false"
            class="lg:hidden border-b border-[#202820]/10 bg-[#FAF8F2] px-4 pt-2 pb-6 space-y-3"
        >
            <nav class="flex flex-col space-y-2 text-base font-medium">
                <a @click="mobileOpen = false" href="{{ route('public.home') }}" class="px-3 py-2 rounded-lg text-[#245C45] font-semibold bg-[#245C45]/10">Home</a>
                <a @click="mobileOpen = false" href="#find-pets" class="px-3 py-2 rounded-lg text-[#202820] hover:bg-[#202820]/5">Find Pets</a>
                <a @click="mobileOpen = false" href="#pet-shop" class="px-3 py-2 rounded-lg text-[#202820] hover:bg-[#202820]/5 flex items-center justify-between">
                    <span>Pet Shop</span>
                    <span class="text-xs bg-[#245C45]/10 text-[#245C45] font-semibold px-2 py-0.5 rounded-full">Store</span>
                </a>
                <a @click="mobileOpen = false" href="#adoption-rescue" class="px-3 py-2 rounded-lg text-[#202820] hover:bg-[#202820]/5">Adoption &amp; Rescue</a>
                <a @click="mobileOpen = false" href="#breeds" class="px-3 py-2 rounded-lg text-[#202820] hover:bg-[#202820]/5">Breeds</a>
                <a @click="mobileOpen = false" href="#community" class="px-3 py-2 rounded-lg text-[#202820] hover:bg-[#202820]/5">Community</a>
                <a @click="mobileOpen = false" href="{{ route('careers.index') }}" class="px-3 py-2 rounded-lg text-[#202820] hover:bg-[#202820]/5">Careers</a>
            </nav>

            <div class="pt-4 border-t border-[#202820]/10 flex flex-col gap-2">
                @auth
                    @if(auth()->user()->isSeller())
                        <a href="{{ route('seller.dashboard') }}" class="w-full text-center py-2.5 px-4 rounded-xl font-semibold text-white bg-[#245C45]">Seller Dashboard</a>
                    @elseif(! $isStorefrontAdmin)
                        <a href="{{ route('dashboard') }}" class="w-full text-center py-2.5 px-4 rounded-xl font-semibold text-white bg-[#245C45]">Customer Dashboard</a>
                    @else
                        <a href="{{ route('admin.dashboard') }}" class="w-full text-center py-2 px-4 rounded-xl text-xs font-semibold text-[#173F32] bg-[#245C45]/10">
                            {{ auth()->user()->name }} (Admin Dashboard)
                        </a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <button type="submit" class="w-full text-center py-2.5 px-4 rounded-xl font-medium text-[#69736B] hover:text-[#202820] border border-[#202820]/10">Log Out</button>
                    </form>
                @else
                    @if (Route::has('login'))
                        <a href="{{ route('login') }}" class="w-full text-center py-2.5 px-4 rounded-xl font-semibold text-[#202820] border border-[#202820]/15 hover:bg-[#202820]/5">Log In</a>
                    @endif
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="w-full text-center py-2.5 px-4 rounded-xl font-semibold text-white bg-[#245C45] hover:bg-[#173F32]">Sign Up</a>
                    @endif
                @endauth
            </div>
        </div>
    </header>

    <main id="main-content">
        {{-- ORIGINAL HERO SECTION (PRESERVED) --}}
        <section class="relative isolate flex min-h-[520px] items-center overflow-hidden py-10 lg:min-h-[clamp(520px,35vw,700px)] lg:py-14">
            <img
                src="{{ \App\Services\MediaManager::heroBannerUrl() }}"
                alt="PawHaven Community Banner"
                class="absolute inset-0 h-full w-full object-cover object-[72%_center] lg:object-center"
                fetchpriority="high"
            >
            <div class="relative z-10 mx-auto w-full px-4 sm:px-6 lg:px-[5vw]">
                {{-- Hero Content --}}
                <div class="mx-auto max-w-[900px] space-y-6 rounded-[2rem] bg-[#FAF8F2] p-5 text-center shadow-sm sm:p-8 lg:mx-0 lg:w-[54%] lg:rounded-none lg:bg-transparent lg:p-0 lg:text-left lg:shadow-none">
                    <h1 class="text-4xl sm:text-5xl lg:text-6xl font-bold tracking-tight text-[#173F32] leading-[1.12]">
                        {{ $heroHeadline }}
                    </h1>

                    <p class="text-lg sm:text-xl text-[#69736B] max-w-2xl mx-auto lg:mx-0 leading-relaxed">
                        {{ $heroSupporting }}
                    </p>

                    <div class="flex flex-col sm:flex-row items-center justify-center lg:justify-start gap-3.5 pt-2 flex-wrap">
                        <a href="{{ $ctaPrimaryUrl }}" class="w-full sm:w-auto inline-flex items-center justify-center px-8 py-4 rounded-full text-base font-semibold text-white bg-[#245C45] hover:bg-[#173F32] shadow-md hover:shadow-lg transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-[#245C45]">
                            <span>{{ $ctaPrimary }}</span>
                            <svg class="ml-2 w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                            </svg>
                        </a>

                        <a href="{{ $ctaSecondaryUrl }}" class="w-full sm:w-auto inline-flex items-center justify-center px-8 py-4 rounded-full text-base font-semibold text-[#173F32] bg-white border-2 border-[#245C45]/20 hover:border-[#245C45] hover:bg-[#FAF8F2] shadow-sm transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45]">
                            <span>{{ $ctaSecondary }}</span>
                        </a>

                        <a href="{{ $ctaAdoptionUrl }}" class="w-full sm:w-auto inline-flex items-center justify-center px-6 py-4 rounded-full text-base font-semibold text-[#245C45] hover:text-[#173F32] hover:bg-[#245C45]/5 transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#245C45]">
                            <span>{{ $ctaAdoption }}</span>
                        </a>
                    </div>

                    <div class="grid max-w-lg grid-cols-3 gap-4 rounded-2xl border border-white/90 bg-white/80 px-4 py-4 text-left shadow-sm mx-auto lg:mx-0">
                        <div>
                            <div class="text-sm font-bold text-[#173F32]">Moderated</div>
                            <div class="text-xs text-[#69736B]">Pre-reviewed listings</div>
                        </div>
                        <div>
                            <div class="text-sm font-bold text-[#173F32]">PawHaven Shop</div>
                            <div class="text-xs text-[#69736B]">Single-store supplies</div>
                        </div>
                        <div>
                            <div class="text-sm font-bold text-[#173F32]">Rescue Network</div>
                            <div class="text-xs text-[#69736B]">Direct shelter adoption</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- A. BROWSE BY PET CATEGORY --}}
        <section id="categories" class="py-14 sm:py-20 bg-white border-y border-[#202820]/10">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-10">
                    <div>
                        <span class="text-xs uppercase tracking-widest font-bold text-[#245C45]">Categories</span>
                        <h2 class="text-3xl sm:text-4xl font-bold tracking-tight text-[#173F32] mt-1">Browse by Pet Category</h2>
                        <p class="text-[#69736B] mt-2 max-w-xl">Find companions, adoption inquiries, and essential care guides tailored to every pet.</p>
                    </div>
                    <a href="{{ route('listings.index') }}" class="text-sm font-semibold text-[#245C45] hover:underline shrink-0">View all listings &rarr;</a>
                </div>

                @if(isset($petCategories) && $petCategories->isNotEmpty())
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 sm:gap-5">
                        @foreach($petCategories as $cat)
                            <a href="{{ route('listings.index', ['category' => $cat->id]) }}" class="group rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] p-5 text-center flex flex-col items-center justify-center hover:border-[#245C45]/40 hover:shadow-md transition-all">
                                <div class="w-14 h-14 rounded-full bg-[#245C45]/10 text-[#245C45] flex items-center justify-center mb-3 group-hover:bg-[#245C45] group-hover:text-white transition-colors">
                                    <svg class="w-7 h-7 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M12 11.5c-2.2 0-4 1.8-4 4 0 1.9 1.5 3.5 3.5 3.5.7 0 1.3-.2 1.8-.5.5.3 1.1.5 1.8.5 2 0 3.5-1.6 3.5-3.5 0-2.2-1.8-4-4-4zm-5.5-3c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2zm11 0c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2z"/>
                                    </svg>
                                </div>
                                <h3 class="font-bold text-[#173F32] group-hover:text-[#245C45] transition-colors text-sm sm:text-base">{{ $cat->name }}</h3>
                                <p class="text-xs text-[#69736B] mt-1">{{ $cat->pet_listings_count }} available</p>
                            </a>
                        @endforeach
                    </div>
                @else
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-4 sm:gap-6">
                        <a href="{{ route('listings.index') }}" class="group rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] p-6 text-center flex flex-col items-center hover:border-[#245C45]/40 hover:shadow-md transition-all">
                            <img src="https://images.unsplash.com/photo-1543466835-00a7907e9de1?auto=format&fit=crop&w=400&q=80" alt="Dogs" class="w-20 h-20 rounded-full object-cover border-2 border-[#245C45]/20 mb-3" loading="lazy">
                            <h3 class="font-bold text-[#173F32]">Dogs</h3>
                            <p class="text-xs text-[#69736B] mt-1">Puppies &amp; adult companions</p>
                        </a>
                        <a href="{{ route('listings.index') }}" class="group rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] p-6 text-center flex flex-col items-center hover:border-[#245C45]/40 hover:shadow-md transition-all">
                            <img src="https://images.unsplash.com/photo-1573865526739-10659fec78a5?auto=format&fit=crop&w=400&q=80" alt="Cats" class="w-20 h-20 rounded-full object-cover border-2 border-[#245C45]/20 mb-3" loading="lazy">
                            <h3 class="font-bold text-[#173F32]">Cats</h3>
                            <p class="text-xs text-[#69736B] mt-1">Kittens &amp; feline companions</p>
                        </a>
                        <a href="{{ route('listings.index') }}" class="group rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] p-6 text-center flex flex-col items-center hover:border-[#245C45]/40 hover:shadow-md transition-all col-span-2 sm:col-span-1">
                            <img src="https://images.unsplash.com/photo-1549608276-5786777e6587?auto=format&fit=crop&w=400&q=80" alt="Birds" class="w-20 h-20 rounded-full object-cover border-2 border-[#245C45]/20 mb-3" loading="lazy">
                            <h3 class="font-bold text-[#173F32]">Birds</h3>
                            <p class="text-xs text-[#69736B] mt-1">Parrots, canaries &amp; finches</p>
                        </a>
                    </div>
                @endif
            </div>
        </section>

        {{-- B. PET MARKETPLACE SEARCH & I. FEATURED PET MATCHES --}}
        @if($sectionMarketplace)
        <section id="find-pets" class="py-14 sm:py-20 bg-[#FAF8F2]">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex flex-col md:flex-row md:items-end justify-between mb-8 gap-4">
                    <div>
                        <span class="text-xs uppercase tracking-widest font-bold text-[#245C45]">Pet Marketplace</span>
                        <h2 class="text-3xl sm:text-4xl font-bold tracking-tight text-[#173F32] mt-1">Meet your future companion</h2>
                        <p class="text-[#69736B] mt-2">Explore approved pet listings and rehoming opportunities pre-screened by PawHaven administrators.</p>
                    </div>
                    <a href="{{ route('listings.index') }}" class="text-sm font-semibold text-[#245C45] hover:underline shrink-0">Browse full marketplace &rarr;</a>
                </div>

                {{-- Marketplace Search Bar --}}
                <div class="bg-white rounded-2xl p-4 sm:p-6 shadow-sm border border-[#202820]/10 mb-10">
                    <form method="GET" action="{{ route('listings.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <label for="filter-search" class="block text-xs font-semibold uppercase tracking-wider text-[#69736B] mb-1.5">Keyword or Location</label>
                            <input
                                type="text"
                                id="filter-search"
                                name="q"
                                placeholder="Breed, pet name, or city..."
                                class="w-full px-3.5 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm text-[#202820] placeholder-[#69736B]/60 focus:outline-none focus:ring-2 focus:ring-[#245C45] focus:bg-white"
                            >
                        </div>

                        <div>
                            <label for="filter-category" class="block text-xs font-semibold uppercase tracking-wider text-[#69736B] mb-1.5">Pet Category</label>
                            <select
                                id="filter-category"
                                name="category"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm text-[#202820] focus:outline-none focus:ring-2 focus:ring-[#245C45] focus:bg-white"
                            >
                                <option value="">All Categories</option>
                                @if(isset($petCategories))
                                    @foreach($petCategories as $cat)
                                        <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                                    @endforeach
                                @endif
                            </select>
                        </div>

                        <div>
                            <label for="filter-type" class="block text-xs font-semibold uppercase tracking-wider text-[#69736B] mb-1.5">Listing Type</label>
                            <select
                                id="filter-type"
                                name="type"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm text-[#202820] focus:outline-none focus:ring-2 focus:ring-[#245C45] focus:bg-white"
                            >
                                <option value="">All Types</option>
                                <option value="sale">For Sale (Commercial)</option>
                                <option value="adoption">Adoption &amp; Rescue (No Fee)</option>
                            </select>
                        </div>

                        <div class="flex items-end">
                            <button
                                type="submit"
                                class="w-full py-2.5 px-4 rounded-xl text-sm font-semibold text-white bg-[#245C45] hover:bg-[#173F32] shadow-sm transition-colors"
                            >
                                Search Marketplace
                            </button>
                        </div>
                    </form>
                </div>

                {{-- Featured Pet Matches (Real Published Listings Only) --}}
                @if(isset($featuredListings) && $featuredListings->isNotEmpty())
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        @foreach($featuredListings as $listing)
                            <article class="bg-white rounded-2xl overflow-hidden border border-[#202820]/10 shadow-sm hover:shadow-md transition-all flex flex-col justify-between">
                                <div>
                                    <div class="relative aspect-video w-full bg-[#FAF8F2] overflow-hidden">
                                        @if($listing->images->isNotEmpty())
                                            <img src="{{ $listing->images->first()->url() }}" alt="{{ $listing->title }}" class="w-full h-full object-cover" loading="lazy">
                                        @else
                                            <div class="w-full h-full flex items-center justify-center text-xs text-[#69736B]">No photo</div>
                                        @endif
                                        <span class="absolute top-3 left-3 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-600 text-white shadow-sm">
                                            Available
                                        </span>
                                        <span class="absolute top-3 right-3 px-2.5 py-1 rounded-full text-xs font-semibold bg-white/95 text-[#173F32] shadow-sm">
                                            {{ ucfirst($listing->listing_type->value ?? 'Listing') }}
                                        </span>
                                    </div>
                                    <div class="p-5">
                                        <div class="text-xs font-semibold uppercase text-[#245C45] tracking-wider mb-1">
                                            {{ $listing->petCategory->name ?? 'Pet' }}
                                            @if($listing->breed) &middot; {{ $listing->breed->name }} @endif
                                        </div>
                                        <h3 class="text-lg font-bold text-[#173F32]">{{ $listing->title }}</h3>
                                        <p class="text-sm text-[#69736B] line-clamp-2 mt-2 leading-relaxed">{{ $listing->description }}</p>
                                    </div>
                                </div>

                                <div class="p-5 pt-3 border-t border-[#202820]/10 space-y-3">
                                    <div class="flex items-center justify-between text-sm">
                                        <span class="font-bold text-[#173F32]">
                                            @if($listing->price_minor)
                                                {{ $listing->currency }} {{ number_format($listing->price_minor / 100, 2) }}
                                            @else
                                                Adoption / Free
                                            @endif
                                        </span>
                                        @if($listing->location)
                                            <span class="text-xs text-[#69736B] font-medium">{{ $listing->location }}</span>
                                        @endif
                                    </div>
                                    <a
                                        href="{{ route('listings.show', $listing) }}"
                                        class="w-full inline-flex items-center justify-center py-2.5 px-4 rounded-xl text-xs font-semibold text-[#245C45] bg-[#245C45]/10 hover:bg-[#245C45] hover:text-white transition-colors"
                                    >
                                        View Listing &amp; Contact Seller &rarr;
                                    </a>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-2xl border border-dashed border-[#245C45]/25 bg-white p-8 text-center max-w-2xl mx-auto">
                        <h3 class="text-lg font-bold text-[#173F32]">No approved pet listings are currently published</h3>
                        <p class="text-sm text-[#69736B] mt-1">Moderated companion listings will appear here once reviewed and approved by the PawHaven team.</p>
                        <div class="mt-5 flex flex-wrap items-center justify-center gap-3">
                            <a href="{{ route('listings.index') }}" class="px-6 py-2.5 rounded-full text-sm font-semibold text-[#173F32] bg-[#FAF8F2] border border-[#202820]/15 hover:bg-white">Explore Marketplace</a>
                            @auth
                                @if(! $isStorefrontAdmin)
                                    <a href="{{ auth()->user()->isSeller() ? route('seller.dashboard') : route('dashboard') }}" class="px-6 py-2.5 rounded-full text-sm font-semibold text-white bg-[#245C45] hover:bg-[#173F32]">Go to Dashboard</a>
                                @endif
                            @else
                                @if(Route::has('register'))
                                    <a href="{{ route('register') }}" class="px-6 py-2.5 rounded-full text-sm font-semibold text-white bg-[#245C45] hover:bg-[#173F32]">Create Customer Account</a>
                                @endif
                            @endauth
                        </div>
                    </div>
                @endif
            </div>
        </section>
        @endif

        {{-- FEATURED ADS SLIDER (ADMIN-CONTROLLED, BEFORE PRODUCT SHOWCASE) --}}
        @if($promoSliderEnabled && count($promoSliderSlides) > 0)
        <section id="featured-ads-slider" class="py-10 sm:py-12 bg-white border-t border-[#202820]/10" aria-roledescription="carousel" aria-label="Featured PawHaven products">
            <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700;12..96,800&family=Nunito:wght@500;600;700&display=swap" rel="stylesheet">
            <style>
                #featured-ads-slider{--ink:#12352B;--leaf:#1F5F4A;--paper:#F8F6F1;--line:#E3DFD3;--muted:#4A645A;--dur:6s;font-family:Nunito,system-ui,sans-serif;color:var(--ink)}
                #featured-ads-slider .ph-ads-wrap{max-width:1280px;margin:0 auto;padding:0 24px}
                #featured-ads-slider .ads{border-radius:32px;overflow:hidden;border:1px solid var(--line);background:var(--paper);position:relative}
                #featured-ads-slider .track{display:flex;transition:transform .7s cubic-bezier(.65,0,.25,1)}
                #featured-ads-slider .slide{flex:0 0 100%;display:grid;grid-template-columns:1.05fr 1fr;min-height:400px}
                #featured-ads-slider .copy{padding:52px 52px 92px;display:flex;flex-direction:column;justify-content:center;gap:16px;align-items:flex-start}
                #featured-ads-slider .chip{background:#E5EBDD;color:var(--ink);border-radius:999px;padding:7px 16px;font-weight:800;font-size:13px;letter-spacing:.06em;text-transform:uppercase}
                #featured-ads-slider h2{font-family:'Bricolage Grotesque',sans-serif;font-weight:800;font-size:clamp(30px,4vw,50px);line-height:1.06;letter-spacing:-.025em;margin:0;max-width:14em;color:var(--ink)}
                #featured-ads-slider .copy p{margin:0;font-size:18px;line-height:1.6;color:var(--muted);max-width:32em}
                #featured-ads-slider .btn{display:inline-flex;align-items:center;gap:10px;min-height:50px;padding:0 26px;border-radius:999px;background:var(--ink);color:#fff;font-weight:700;font-size:15.5px;text-decoration:none;margin-top:4px;transition:transform .2s}
                #featured-ads-slider .btn:hover{transform:translateY(-2px)}
                #featured-ads-slider .art{position:relative;display:grid;place-items:center;overflow:hidden;padding:24px}
                #featured-ads-slider .art svg{width:min(400px,86%);height:auto;position:relative;z-index:1}
                #featured-ads-slider .art .photo{width:min(540px,90%);aspect-ratio:3/2;object-fit:cover;border-radius:22px;box-shadow:0 24px 48px -24px rgba(18,53,43,.55);position:relative;z-index:1}
                #featured-ads-slider .art:before{content:"";position:absolute;width:480px;height:480px;border-radius:50%;background:rgba(255,255,255,.45);right:-120px;top:-150px}
                #featured-ads-slider .controls{position:absolute;left:52px;bottom:28px;display:flex;align-items:center;gap:16px;z-index:2}
                #featured-ads-slider .arrow{width:44px;height:44px;border-radius:50%;border:1.5px solid var(--ink);background:transparent;color:var(--ink);display:grid;place-items:center;cursor:pointer;transition:background .2s,color .2s}
                #featured-ads-slider .arrow:hover{background:var(--ink);color:#fff}
                #featured-ads-slider .arrow:focus-visible,#featured-ads-slider .dot:focus-visible,#featured-ads-slider .btn:focus-visible{outline:3px solid #E9A93A;outline-offset:3px}
                #featured-ads-slider .dots{display:flex;gap:8px}
                #featured-ads-slider .dot{width:34px;height:20px;background:none;border:0;padding:0;cursor:pointer;display:grid;place-items:center}
                #featured-ads-slider .dot i{display:block;width:100%;height:6px;border-radius:9px;background:#CFCBBE;overflow:hidden;position:relative}
                #featured-ads-slider .dot i:after{content:"";position:absolute;inset:0;background:var(--ink);transform:scaleX(0);transform-origin:left}
                #featured-ads-slider .dot.on i:after{animation:ph-ads-fill var(--dur) linear forwards}
                #featured-ads-slider .dot.done i:after{transform:scaleX(1)}
                #featured-ads-slider .ads:hover .dot.on i:after,#featured-ads-slider .ads:focus-within .dot.on i:after{animation-play-state:paused}
                @keyframes ph-ads-fill{to{transform:scaleX(1)}}
                #featured-ads-slider .count{font-weight:800;font-size:14px;color:var(--muted);min-width:44px}
                @media(max-width:860px){#featured-ads-slider .slide{grid-template-columns:1fr}#featured-ads-slider .art{order:-1;min-height:240px}#featured-ads-slider .copy{padding:28px 22px 88px}#featured-ads-slider .controls{left:22px}}
                @media(prefers-reduced-motion:reduce){#featured-ads-slider .track{transition:none}#featured-ads-slider .dot.on i:after{animation:none;transform:scaleX(1)}}
            </style>

            <svg width="0" height="0" style="position:absolute" aria-hidden="true">
                <symbol id="ph-ad-dog" viewBox="0 0 200 200"><ellipse cx="42" cy="88" rx="22" ry="40" fill="#8B5A33" transform="rotate(14 42 88)"/><ellipse cx="158" cy="88" rx="22" ry="40" fill="#8B5A33" transform="rotate(-14 158 88)"/><ellipse cx="100" cy="104" rx="58" ry="56" fill="#E0A96D"/><ellipse cx="76" cy="88" rx="17" ry="19" fill="#8B5A33"/><ellipse cx="100" cy="126" rx="32" ry="25" fill="#F7E3C4"/><circle cx="76" cy="90" r="8" fill="#2d1f17"/><circle cx="124" cy="90" r="8" fill="#2d1f17"/><circle cx="79" cy="87" r="2.8" fill="#fff"/><circle cx="127" cy="87" r="2.8" fill="#fff"/><path d="M100 120v10M100 130q-9 9-17 2M100 130q9 9 17 2" stroke="#2d1f17" stroke-width="4" fill="none" stroke-linecap="round"/><ellipse cx="100" cy="112" rx="12" ry="8.5" fill="#2d1f17"/><path d="M92 136q8 24 16 0z" fill="#FF7F95"/><circle cx="58" cy="116" r="9" fill="#FF9C8A" opacity=".45"/><circle cx="142" cy="116" r="9" fill="#FF9C8A" opacity=".45"/></symbol>
                <symbol id="ph-ad-cat" viewBox="0 0 200 200"><path d="M46 84L54 22L96 54z" fill="#F2A65A"/><path d="M154 84L146 22L104 54z" fill="#F2A65A"/><path d="M58 66L60 40L80 56z" fill="#FFB5B0"/><path d="M142 66L140 40L120 56z" fill="#FFB5B0"/><ellipse cx="100" cy="108" rx="62" ry="54" fill="#F2A65A"/><path d="M100 56v18M84 60l4 14M116 60l-4 14" stroke="#D9822B" stroke-width="6" stroke-linecap="round"/><ellipse cx="100" cy="128" rx="26" ry="17" fill="#FFF4E6"/><path d="M68 102q9-12 18 0M114 102q9-12 18 0" stroke="#2d1f17" stroke-width="5" fill="none" stroke-linecap="round"/><path d="M93 116h14l-7 8z" fill="#FF8FA0"/><path d="M100 124q-7 10-15 4M100 124q7 10 15 4" stroke="#2d1f17" stroke-width="3.5" fill="none" stroke-linecap="round"/><path d="M30 112l26 4M30 128l26-6M170 112l-26 4M170 128l-26-6" stroke="#fff" stroke-width="3" stroke-linecap="round"/><circle cx="64" cy="118" r="9" fill="#FF8A7A" opacity=".5"/><circle cx="136" cy="118" r="9" fill="#FF8A7A" opacity=".5"/></symbol>
                <symbol id="ph-ad-bowl" viewBox="0 0 400 120"><path d="M70 30h260q0 78-58 78H128Q70 108 70 30z" fill="#12352B"/><ellipse cx="200" cy="30" rx="130" ry="18" fill="#1F5F4A"/><path d="M200 82s-20-11-20-24c0-8 8-12 14-8l6 5 6-5c6-4 14 0 14 8 0 13-20 24-20 24z" fill="#FFD76A"/></symbol>
            </svg>

            <div class="ph-ads-wrap">
                <div class="ads">
                    <div class="track" id="ph-ads-track">
                        @foreach($promoSliderSlides as $slideIndex => $slide)
                            @php
                                $slideUrl = $slide['cta_url'] ?: route('shop.index');
                                $rawImg = $slide['image_url'] ?? '';
                                $resolvedImg = $rawImg !== ''
                                    ? (str_starts_with($rawImg, 'http://') || str_starts_with($rawImg, 'https://') || str_starts_with($rawImg, '/') ? $rawImg : asset($rawImg))
                                    : asset('Media/Images/Products/Promotional Advertisement PawHaven Happy Puppy Toy Showcase.png');
                            @endphp
                            <article class="slide" aria-roledescription="slide" aria-label="{{ $slideIndex + 1 }} of {{ count($promoSliderSlides) }}">
                                <div class="copy">
                                    @if($slide['chip'] !== '')
                                        <span class="chip">{{ $slide['chip'] }}</span>
                                    @endif
                                    <h2>{{ $slide['title'] }}</h2>
                                    @if($slide['description'] !== '')
                                        <p>{{ $slide['description'] }}</p>
                                    @endif
                                    @if($slide['cta_label'] !== '')
                                        <a class="btn" href="{{ $slideUrl }}">{{ $slide['cta_label'] }} <span aria-hidden="true">&rarr;</span></a>
                                    @endif
                                </div>
                                <div class="art" style="background:{{ $slide['bg_color'] }}">
                                    @if($slide['art_type'] === 'dog')
                                        <svg viewBox="0 0 400 330" role="img" aria-label="Illustration of a happy dog behind a full food bowl"><ellipse cx="200" cy="250" rx="86" ry="70" fill="#C98F52"/><use href="#ph-ad-dog" x="90" y="20" width="220" height="220"/><use href="#ph-ad-bowl" x="0" y="190" width="400" height="120"/><g fill="#B9753A"><circle cx="150" cy="212" r="9"/><circle cx="178" cy="206" r="9"/><circle cx="208" cy="210" r="9"/><circle cx="238" cy="206" r="9"/><circle cx="262" cy="214" r="9"/><circle cx="194" cy="196" r="9"/><circle cx="224" cy="196" r="9"/></g></svg>
                                    @elseif($slide['art_type'] === 'cat')
                                        <svg viewBox="0 0 400 330" role="img" aria-label="Illustration of a cat behind a full food bowl"><ellipse cx="200" cy="250" rx="84" ry="68" fill="#E8984A"/><use href="#ph-ad-cat" x="90" y="20" width="220" height="220"/><use href="#ph-ad-bowl" x="0" y="190" width="400" height="120"/><g fill="#D9822B"><circle cx="150" cy="212" r="9"/><circle cx="178" cy="206" r="9"/><circle cx="208" cy="210" r="9"/><circle cx="238" cy="206" r="9"/><circle cx="262" cy="214" r="9"/><circle cx="194" cy="196" r="9"/><circle cx="224" cy="196" r="9"/></g></svg>
                                    @elseif($slide['art_type'] === 'fish')
                                        <svg viewBox="0 0 400 330" role="img" aria-label="Illustration of fish swimming above a tin of fish food"><g fill="none" stroke="#fff" stroke-width="4"><circle cx="90" cy="90" r="14"/><circle cx="120" cy="50" r="9"/><circle cx="310" cy="70" r="12"/><circle cx="335" cy="120" r="7"/></g><g fill="#FF8A4C"><path d="M110 150c30-36 86-36 112 0-26 36-82 36-112 0z"/><path d="M222 150l36-26v52z"/></g><circle cx="136" cy="144" r="6" fill="#12352B"/><g fill="#FFC857"><path d="M250 90c20-24 56-24 74 0-18 24-54 24-74 0z"/><path d="M324 90l24-18v36z"/></g><circle cx="268" cy="86" r="4" fill="#12352B"/><rect x="140" y="196" width="120" height="116" rx="14" fill="#12352B"/><rect x="140" y="196" width="120" height="22" rx="10" fill="#1F5F4A"/><rect x="156" y="236" width="88" height="52" rx="10" fill="#F8F6F1"/><path d="M170 262c10-14 30-14 40 0-10 14-30 14-40 0zM210 262l12-9v18z" fill="#FF8A4C"/><g fill="#B9753A"><circle cx="190" cy="176" r="5"/><circle cx="214" cy="168" r="5"/><circle cx="170" cy="186" r="5"/></g></svg>
                                    @elseif($slide['art_type'] === 'collar')
                                        <svg viewBox="0 0 400 330" role="img" aria-label="Illustration of a cat wearing a red collar with a bell"><ellipse cx="200" cy="270" rx="86" ry="58" fill="#E8984A"/><use href="#ph-ad-cat" x="90" y="30" width="220" height="220"/><path d="M130 186Q200 222 270 186" fill="none" stroke="#E4573F" stroke-width="13" stroke-linecap="round"/><circle cx="200" cy="214" r="13" fill="#FFD76A" stroke="#12352B" stroke-width="4"/><path d="M200 204v20" stroke="#12352B" stroke-width="3"/></svg>
                                    @else
                                        <img class="photo" src="{{ $resolvedImg }}" alt="{{ $slide['title'] }}" loading="lazy">
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                    <div class="controls">
                        <button type="button" class="arrow" id="ph-ads-prev" aria-label="Previous slide"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg></button>
                        <div class="dots" id="ph-ads-dots"></div>
                        <button type="button" class="arrow" id="ph-ads-next" aria-label="Next slide"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button>
                        <span class="count" id="ph-ads-count">1 / {{ count($promoSliderSlides) }}</span>
                    </div>
                </div>
            </div>

            <script>
                (function () {
                    var track = document.getElementById('ph-ads-track');
                    if (!track || !track.children.length) return;
                    var n = track.children.length, i = 0, x0 = null;
                    var dots = document.getElementById('ph-ads-dots'), count = document.getElementById('ph-ads-count'), ds = [];
                    for (var k = 0; k < n; k++) {
                        (function (k) {
                            var b = document.createElement('button');
                            b.type = 'button';
                            b.className = 'dot';
                            b.setAttribute('aria-label', 'Go to slide ' + (k + 1));
                            b.innerHTML = '<i></i>';
                            b.onclick = function () { go(k); };
                            dots.appendChild(b);
                            ds.push(b);
                        })(k);
                    }
                    function go(t) {
                        i = (t + n) % n;
                        track.style.transform = 'translateX(-' + (i * 100) + '%)';
                        ds.forEach(function (d, k) {
                            d.classList.remove('on', 'done');
                            void d.offsetWidth;
                            if (k < i) d.classList.add('done');
                            if (k === i) d.classList.add('on');
                            d.setAttribute('aria-current', k === i);
                        });
                        count.textContent = (i + 1) + ' / ' + n;
                    }
                    dots.addEventListener('animationend', function () { go(i + 1); });
                    document.getElementById('ph-ads-prev').onclick = function () { go(i - 1); };
                    document.getElementById('ph-ads-next').onclick = function () { go(i + 1); };
                    var s = document.querySelector('#featured-ads-slider .ads');
                    s.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
                    s.addEventListener('touchend', function (e) {
                        if (x0 === null) return;
                        var d = e.changedTouches[0].clientX - x0;
                        if (Math.abs(d) > 50) go(i + (d < 0 ? 1 : -1));
                        x0 = null;
                    });
                    s.addEventListener('keydown', function (e) {
                        if (e.key === 'ArrowRight') go(i + 1);
                        if (e.key === 'ArrowLeft') go(i - 1);
                    });
                    go(0);
                })();
            </script>
        </section>
        @endif

        {{-- C, D, E, F, G. PAWHAVEN OFFICIAL PET SHOP --}}
        @if($sectionShop)
        <section id="pet-shop" class="py-14 sm:py-20 bg-white border-y border-[#202820]/10">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">

                {{-- Section Header --}}
                <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
                    <div>
                        <span class="text-xs uppercase tracking-widest font-bold text-[#245C45]">Official PawHaven Store</span>
                        <h2 class="text-3xl sm:text-4xl font-bold tracking-tight text-[#173F32] mt-1">Everything your companion needs</h2>
                        <p class="text-[#69736B] mt-2 max-w-2xl">Food &amp; Treats, Toys &amp; Enrichment, and daily essentials curated and fulfilled directly by PawHaven.</p>
                    </div>
                    <a href="{{ route('shop.index') }}" class="inline-flex items-center justify-center px-5 py-2.5 rounded-full text-xs font-semibold text-[#173F32] bg-[#FAF8F2] border border-[#202820]/15 hover:border-[#245C45] transition-colors shrink-0">
                        Open Full Pet Shop &rarr;
                    </a>
                </div>

                {{-- C. Real Pet Shop Categories --}}
                <div>
                    <h3 class="text-sm font-bold uppercase tracking-wider text-[#69736B] mb-4">Pet Shop Categories</h3>
                    @if($shopCategoriesList->isNotEmpty())
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4">
                            @foreach($shopCategoriesList as $shopCategory)
                                <a href="{{ route('shop.index', ['category' => $shopCategory->id]) }}" class="rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] p-4 hover:border-[#245C45]/40 hover:shadow-sm transition-all flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        @if($shopCategory->parent)
                                            <span class="text-[10px] font-semibold uppercase tracking-wider text-[#69736B] block">{{ $shopCategory->parent->name }}</span>
                                        @endif
                                        <span class="font-bold text-sm text-[#173F32] block truncate">{{ $shopCategory->name }}</span>
                                        <span class="text-xs text-[#69736B]">{{ $shopCategory->products_count }} {{ $shopCategory->products_count === 1 ? 'item' : 'items' }}</span>
                                    </div>
                                    <span class="text-[#245C45] text-sm font-bold shrink-0">&rarr;</span>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <div class="flex flex-wrap gap-2.5 text-xs font-semibold text-[#173F32]">
                            <span class="rounded-full bg-[#FAF8F2] border border-[#202820]/10 px-4 py-2">Food &amp; Treats</span>
                            <span class="rounded-full bg-[#FAF8F2] border border-[#202820]/10 px-4 py-2">Toys &amp; Enrichment</span>
                            <span class="rounded-full bg-[#FAF8F2] border border-[#202820]/10 px-4 py-2">Collars &amp; Accessories</span>
                        </div>
                    @endif
                </div>

                {{-- E & F. Signature PawHeaven Essentials & Official Products --}}
                <div>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
                        <div>
                            <h3 class="text-2xl font-bold text-[#173F32]">Signature PawHaven Essentials</h3>
                            <p class="text-xs text-[#69736B] mt-0.5">PawHaven Official Products &middot; Real-time inventory and online display pricing</p>
                        </div>

                        @if($shopCategoriesList->isNotEmpty())
                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    @click="activeShopCategory = 'all'"
                                    :class="activeShopCategory === 'all' ? 'bg-[#173F32] text-white border-[#173F32]' : 'bg-[#FAF8F2] text-[#202820] border-[#202820]/15'"
                                    class="rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors"
                                >
                                    All Featured
                                </button>
                                @foreach($featuredProducts->pluck('category')->filter()->unique('id') as $filterCategory)
                                    <button
                                        type="button"
                                        @click="activeShopCategory = '{{ $filterCategory->id }}'"
                                        :class="activeShopCategory === '{{ $filterCategory->id }}' ? 'bg-[#173F32] text-white border-[#173F32]' : 'bg-[#FAF8F2] text-[#202820] border-[#202820]/15'"
                                        class="rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors"
                                    >
                                        {{ $filterCategory->name }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                        @forelse($featuredProducts as $product)
                            @php
                                $effectiveUnitMinor = (int) ($product->display_effective_unit_minor ?? $product->display_price_minor ?? ($product->sale_price_minor ?? $product->price_minor));
                                $baseUnitMinor = (int) ($product->display_base_unit_minor ?? $product->price_minor);
                                $isOnSale = (bool) ($product->display_is_on_sale ?? ($effectiveUnitMinor < $baseUnitMinor));
                                $discountPercent = (int) ($product->display_discount_percent ?? 0);
                                $promotionName = $product->display_promotion_name ?? null;
                                $conditionalPromotion = is_array($product->display_conditional_promotion ?? null) ? $product->display_conditional_promotion : null;
                            @endphp
                            <article
                                x-show="activeShopCategory === 'all' || activeShopCategory === '{{ $product->product_category_id }}'"
                                class="bg-[#FAF8F2] rounded-2xl overflow-hidden border border-[#202820]/10 shadow-sm flex flex-col justify-between hover:shadow-md transition-all"
                            >
                                <div>
                                    <a href="{{ route('shop.show', $product->slug) }}" class="relative block aspect-[4/3] w-full overflow-hidden bg-white p-3">
                                        @if($product->image_path)
                                            <img
                                                src="{{ $product->image_path }}"
                                                alt="{{ $product->name }}"
                                                class="w-full h-full object-contain"
                                                loading="lazy"
                                            >
                                        @else
                                            <div class="flex h-full w-full items-center justify-center text-xs text-[#69736B]">No image</div>
                                        @endif
                                        @if($product->stock_quantity > 0)
                                            <span class="absolute top-3 left-3 inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                                In Stock
                                            </span>
                                        @else
                                            <span class="absolute top-3 left-3 inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-rose-100 text-rose-800 border border-rose-200">
                                                Out of Stock
                                            </span>
                                        @endif
                                        <span class="absolute top-3 right-3 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-white/95 text-[#173F32] border border-[#202820]/10">
                                            {{ $product->category->name ?? 'Supplies' }}
                                        </span>
                                    </a>
                                    <div class="p-4 pb-2">
                                        <h4 class="font-bold text-[#173F32] text-sm leading-snug">
                                            <a href="{{ route('shop.show', $product->slug) }}" class="hover:text-[#245C45]">{{ $product->name }}</a>
                                        </h4>
                                        <p class="text-xs text-[#69736B] mt-2 line-clamp-2 leading-relaxed">{{ $product->short_description ?: $product->description }}</p>
                                    </div>
                                </div>

                                <div class="p-4 pt-2 space-y-2.5">
                                    <div class="flex items-baseline justify-between gap-2">
                                        <div class="flex items-baseline gap-2 flex-wrap">
                                            <span class="text-lg font-bold text-[#173F32]">{{ $product->currency }} {{ number_format($effectiveUnitMinor / 100, 2) }}</span>
                                            @if($isOnSale)
                                                <span class="text-[11px] text-[#69736B] line-through">{{ $product->currency }} {{ number_format($baseUnitMinor / 100, 2) }}</span>
                                            @endif
                                        </div>
                                        @if($isOnSale && $discountPercent > 0)
                                            <span class="text-[11px] font-semibold text-[#245C45] shrink-0">Save {{ $discountPercent }}%</span>
                                        @else
                                            <a href="{{ route('shop.show', $product->slug) }}" class="text-[11px] font-semibold text-[#245C45] hover:underline shrink-0">Details</a>
                                        @endif
                                    </div>
                                    @if($promotionName)
                                        <p class="text-[11px] font-medium text-[#245C45]">{{ $promotionName }} applied</p>
                                    @endif
                                    @if($conditionalPromotion)
                                        <p class="text-[11px] text-[#69736B]">
                                            {{ $conditionalPromotion['name'] }} available on orders {{ $product->currency }} {{ number_format(((int) $conditionalPromotion['minimum_purchase_minor']) / 100, 2) }}+
                                        </p>
                                    @endif

                                    @if($isStorefrontAdmin)
                                        <a
                                            href="{{ route('shop.show', $product->slug) }}"
                                            class="w-full inline-flex items-center justify-center py-2 px-3 rounded-xl text-xs font-semibold text-[#173F32] bg-white border border-[#202820]/15 hover:border-[#245C45] transition-colors"
                                        >
                                            View Product Details
                                        </a>
                                    @else
                                        @if($product->stock_quantity > 0)
                                            <div class="flex items-center gap-2">
                                                <form method="POST" action="{{ route('shop.cart.add') }}" class="flex-1">
                                                    @csrf
                                                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                                                    <input type="hidden" name="quantity" value="1">
                                                    <button type="submit" class="w-full py-2 px-3 rounded-xl text-xs font-semibold text-white bg-[#245C45] hover:bg-[#173F32] transition-colors">
                                                        Add to Cart
                                                    </button>
                                                </form>
                                                @auth
                                                    <button
                                                        type="button"
                                                        @click="buyProduct = { id: {{ $product->id }}, name: @js($product->name), price: '', signature: '', issuedAt: '', breakdown: '' }; buySubmissionKey = crypto.randomUUID(); buyQuoteMessage = ''; buyQuoteLoading = true; priceChangeNeedsAcceptance = false; priceChangeAccepted = false; buyModalOpen = true; $nextTick(() => refreshBuyQuote(document.getElementById('buy-order-form')));"
                                                        class="py-2 px-3 rounded-xl text-xs font-semibold text-[#245C45] bg-white border border-[#245C45]/25 hover:bg-[#245C45]/5 transition-colors"
                                                    >
                                                        Buy Now
                                                    </button>
                                                @endauth
                                            </div>
                                        @else
                                            <button type="button" disabled class="w-full py-2 px-3 rounded-xl text-xs font-semibold bg-zinc-100 text-zinc-400 cursor-not-allowed">
                                                Out of Stock
                                            </button>
                                        @endif
                                    @endif
                                </div>
                            </article>
                        @empty
                            <div class="col-span-full rounded-2xl border border-dashed border-[#245C45]/25 bg-[#FAF8F2] px-6 py-10 text-center space-y-2">
                                <p class="text-sm font-semibold text-[#173F32]">No published shop products are currently listed.</p>
                                <p class="text-xs text-[#69736B]">Published PawHaven catalogue items will appear here automatically once added by the Shop Owner.</p>
                                <div class="pt-2 flex flex-wrap items-center justify-center gap-2 text-[11px] font-semibold text-[#173F32]">
                                    <span class="rounded-full bg-white border border-[#202820]/10 px-3 py-1">Colorful Cat Collar Collection</span>
                                    <span class="rounded-full bg-white border border-[#202820]/10 px-3 py-1">Premium Cat Food — Chicken Flavor, 1.5 kg</span>
                                    <span class="rounded-full bg-white border border-[#202820]/10 px-3 py-1">Premium Aquarium Fish Food — 100 g</span>
                                    <span class="rounded-full bg-white border border-[#202820]/10 px-3 py-1">Chicken and Vegetables Feast</span>
                                </div>
                            </div>
                        @endforelse
                    </div>
                </div>

                {{-- G. Centrally Managed Platform Store --}}
                <div class="bg-[#FAF8F2] rounded-2xl border border-[#245C45]/20 p-6 sm:p-8 shadow-sm flex flex-col md:flex-row items-center justify-between gap-6">
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-xl bg-[#245C45]/10 text-[#245C45] flex items-center justify-center shrink-0 mt-1">
                            <svg class="w-6 h-6 stroke-current" fill="none" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-base font-bold text-[#173F32]">Centrally Managed PawHaven Store</h4>
                            <p class="text-xs sm:text-sm text-[#69736B] mt-1 leading-relaxed">
                                PawHaven is the sole provider and retailer for pet products. We do not support third-party vendor stores or marketplace commissions in our shop.
                            </p>
                        </div>
                    </div>
                    <div class="shrink-0 flex flex-wrap gap-2.5 w-full md:w-auto">
                        <a href="{{ route('shop.index') }}" class="flex-1 md:flex-none text-center px-5 py-2.5 rounded-full text-xs font-semibold text-[#173F32] bg-white border border-[#202820]/15 hover:bg-[#FAF8F2]">
                            Browse Shop
                        </a>
                        @if(! $isStorefrontAdmin)
                            <a href="{{ route('shop.cart') }}" class="flex-1 md:flex-none text-center px-5 py-2.5 rounded-full text-xs font-semibold text-white bg-[#245C45] hover:bg-[#173F32]">
                                View Cart ({{ $cartCount }})
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </section>
        @endif

        {{-- H. ADOPTION & RESCUE COMMUNITY --}}
        @if($sectionAdoption)
        <section id="adoption-rescue" class="relative overflow-hidden" style="background:#EAF4EE;color:#12352B;">
            <div id="community" class="scroll-mt-24"></div>
            <link rel="preconnect" href="https://fonts.googleapis.com">
            <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=Nunito:wght@500;600;700&display=swap" rel="stylesheet">
            <style>
                #adoption-rescue{--ink:#12352B;--bg:#EAF4EE;--sun:#FFD76A;--blush:#FFD3CC;--sky:#CFE8F2;--mint:#CDEBD3;--muted:#3F5E53;font-family:Nunito,system-ui,sans-serif}
                #adoption-rescue .ph-adopt-wrap{max-width:1200px;margin:0 auto;padding:88px 40px 96px}
                #adoption-rescue .ph-adopt-hero{display:grid;grid-template-columns:1.05fr 1fr;gap:64px;align-items:center}
                #adoption-rescue .ph-adopt-badge{display:inline-flex;align-items:center;gap:8px;background:#fff;border-radius:999px;padding:8px 16px 8px 10px;font-weight:700;font-size:15px;color:var(--ink)}
                #adoption-rescue .ph-adopt-badge i{width:26px;height:26px;border-radius:50%;background:var(--blush);display:grid;place-items:center}
                #adoption-rescue .ph-adopt-h2{font-family:'Bricolage Grotesque',sans-serif;font-weight:800;font-size:clamp(36px,5vw,64px);line-height:1.04;letter-spacing:-.03em;margin:22px 0 22px;color:var(--ink)}
                #adoption-rescue .ph-adopt-lead{font-size:19px;line-height:1.65;color:var(--muted);max-width:30em;margin:0 0 32px}
                #adoption-rescue .ph-adopt-btn{display:inline-flex;align-items:center;gap:10px;min-height:54px;padding:0 28px;border-radius:999px;background:var(--ink);color:#fff;font-weight:700;font-size:16px;text-decoration:none;transition:transform .2s}
                #adoption-rescue .ph-adopt-btn:hover{transform:translateY(-2px)}
                #adoption-rescue .ph-adopt-btn:focus-visible{outline:3px solid var(--sun);outline-offset:3px}
                #adoption-rescue .ph-adopt-stage{position:relative}
                #adoption-rescue .ph-adopt-blob{position:absolute;inset:-24px -16px 40px 20px;background:var(--sun);border-radius:48% 52% 44% 56%/56% 44% 56% 44%}
                #adoption-rescue .ph-adopt-pets{position:relative;display:flex;justify-content:center;align-items:flex-end;margin-bottom:-58px;z-index:2}
                #adoption-rescue .ph-adopt-pets svg.dog{width:min(260px,46%);transform:rotate(-5deg)}
                #adoption-rescue .ph-adopt-pets svg.cat{width:min(230px,42%);transform:rotate(6deg);margin-left:-20px}
                #adoption-rescue .ph-adopt-card{position:relative;z-index:1;background:#fff;border-radius:28px;padding:76px 32px 30px;text-align:center;box-shadow:0 18px 40px -22px rgba(18,53,43,.45)}
                #adoption-rescue .ph-adopt-chip{display:inline-block;background:var(--blush);color:var(--ink);border-radius:999px;padding:6px 16px;font-weight:800;font-size:14px;margin-bottom:14px}
                #adoption-rescue .ph-adopt-card h3{font-family:'Bricolage Grotesque',sans-serif;font-size:26px;line-height:1.15;margin:0 0 10px;color:var(--ink);font-weight:800}
                #adoption-rescue .ph-adopt-card p{margin:0;color:var(--muted);line-height:1.6;font-size:15.5px}
                #adoption-rescue .ph-adopt-tag{position:absolute;z-index:3;right:-8px;top:-22px;transform-origin:50% 0;animation:ph-adopt-swing 2.4s ease-in-out 1;background:var(--ink);color:#fff;font-weight:800;font-size:15px;padding:10px 16px 10px 26px;border-radius:10px 22px 22px 10px;rotate:8deg}
                #adoption-rescue .ph-adopt-tag:before{content:"";position:absolute;left:9px;top:50%;width:8px;height:8px;margin-top:-4px;border-radius:50%;background:var(--bg)}
                @keyframes ph-adopt-swing{0%{rotate:-14deg}35%{rotate:16deg}65%{rotate:3deg}100%{rotate:8deg}}
                #adoption-rescue .ph-adopt-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:22px;margin-top:84px}
                #adoption-rescue .ph-adopt-tile{position:relative;border-radius:26px;padding:34px 26px 28px;display:flex;flex-direction:column;gap:12px}
                #adoption-rescue .ph-adopt-tile:before{content:"";position:absolute;top:14px;right:18px;width:14px;height:14px;border-radius:50%;background:var(--bg)}
                #adoption-rescue .ph-adopt-tile .ico{width:76px;height:76px}
                #adoption-rescue .ph-adopt-tile h3{font-family:'Bricolage Grotesque',sans-serif;font-size:21px;line-height:1.2;margin:6px 0 0;color:var(--ink);font-weight:800}
                #adoption-rescue .ph-adopt-tile p{margin:0;line-height:1.6;font-size:15.5px;color:#25463B}
                #adoption-rescue .t1{background:var(--sun)}#adoption-rescue .t2{background:var(--blush)}#adoption-rescue .t3{background:var(--sky)}#adoption-rescue .t4{background:var(--mint)}
                @media(max-width:900px){#adoption-rescue .ph-adopt-hero{grid-template-columns:1fr;gap:56px}#adoption-rescue .ph-adopt-wrap{padding:56px 22px 64px}#adoption-rescue .ph-adopt-tag{right:4px}}
                @media(prefers-reduced-motion:reduce){#adoption-rescue .ph-adopt-tag{animation:none}#adoption-rescue .ph-adopt-btn{transition:none}}
            </style>

            <svg width="0" height="0" style="position:absolute" aria-hidden="true">
                <symbol id="ph-adopt-dog" viewBox="0 0 200 200">
                    <ellipse cx="42" cy="88" rx="22" ry="40" fill="#8B5A33" transform="rotate(14 42 88)"/>
                    <ellipse cx="158" cy="88" rx="22" ry="40" fill="#8B5A33" transform="rotate(-14 158 88)"/>
                    <ellipse cx="100" cy="104" rx="58" ry="56" fill="#E0A96D"/>
                    <ellipse cx="76" cy="88" rx="17" ry="19" fill="#8B5A33"/>
                    <ellipse cx="100" cy="126" rx="32" ry="25" fill="#F7E3C4"/>
                    <circle cx="76" cy="90" r="8" fill="#2d1f17"/><circle cx="124" cy="90" r="8" fill="#2d1f17"/>
                    <circle cx="79" cy="87" r="2.8" fill="#fff"/><circle cx="127" cy="87" r="2.8" fill="#fff"/>
                    <path d="M100 120v10M100 130q-9 9-17 2M100 130q9 9 17 2" stroke="#2d1f17" stroke-width="4" fill="none" stroke-linecap="round"/>
                    <ellipse cx="100" cy="112" rx="12" ry="8.5" fill="#2d1f17"/>
                    <path d="M92 136q8 24 16 0z" fill="#FF7F95"/>
                    <circle cx="58" cy="116" r="9" fill="#FF9C8A" opacity=".45"/><circle cx="142" cy="116" r="9" fill="#FF9C8A" opacity=".45"/>
                </symbol>
                <symbol id="ph-adopt-cat" viewBox="0 0 200 200">
                    <path d="M46 84L54 22L96 54z" fill="#F2A65A"/><path d="M154 84L146 22L104 54z" fill="#F2A65A"/>
                    <path d="M58 66L60 40L80 56z" fill="#FFB5B0"/><path d="M142 66L140 40L120 56z" fill="#FFB5B0"/>
                    <ellipse cx="100" cy="108" rx="62" ry="54" fill="#F2A65A"/>
                    <path d="M100 56v18M84 60l4 14M116 60l-4 14" stroke="#D9822B" stroke-width="6" stroke-linecap="round"/>
                    <ellipse cx="100" cy="128" rx="26" ry="17" fill="#FFF4E6"/>
                    <path d="M68 102q9-12 18 0M114 102q9-12 18 0" stroke="#2d1f17" stroke-width="5" fill="none" stroke-linecap="round"/>
                    <path d="M93 116h14l-7 8z" fill="#FF8FA0"/>
                    <path d="M100 124q-7 10-15 4M100 124q7 10 15 4" stroke="#2d1f17" stroke-width="3.5" fill="none" stroke-linecap="round"/>
                    <path d="M30 112l26 4M30 128l26-6M170 112l-26 4M170 128l-26-6" stroke="#fff" stroke-width="3" stroke-linecap="round"/>
                    <circle cx="64" cy="118" r="9" fill="#FF8A7A" opacity=".5"/><circle cx="136" cy="118" r="9" fill="#FF8A7A" opacity=".5"/>
                </symbol>
            </svg>

            <div class="ph-adopt-wrap">
                <div class="ph-adopt-hero">
                    <div>
                        <span class="ph-adopt-badge">
                            <i>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="#E4573F" aria-hidden="true">
                                    <path d="M12 21s-7.5-4.6-9.6-9.2C.9 8.3 2.7 4.5 6.4 4.5c2 0 3.5 1 5.6 3.3 2.1-2.3 3.6-3.3 5.6-3.3 3.7 0 5.5 3.8 4 7.3C19.5 16.4 12 21 12 21z"/>
                                </svg>
                            </i>
                            Adoption &amp; Rescue Mission
                        </span>
                        <h2 class="ph-adopt-h2">Every pet deserves a safe place to call home.</h2>
                        <p class="ph-adopt-lead">PawHaven unites local rescue centers, foster parents, and families facing unavoidable transitions. We believe adoption should be compassionate, transparent, and focused entirely on animal welfare.</p>
                        <a class="ph-adopt-btn" href="{{ route('listings.index', ['type' => 'adoption']) }}">
                            Browse Adoption &amp; Rescue Listings
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </a>
                    </div>

                    <div class="ph-adopt-stage">
                        <div class="ph-adopt-blob" aria-hidden="true"></div>
                        <div class="ph-adopt-tag">Zero fees</div>
                        <div class="ph-adopt-pets" role="img" aria-label="Illustration of a happy dog and a cat peeking over the adoption card">
                            <svg class="dog" viewBox="0 0 200 200"><use href="#ph-adopt-dog"/></svg>
                            <svg class="cat" viewBox="0 0 200 200"><use href="#ph-adopt-cat"/></svg>
                        </div>
                        <div class="ph-adopt-card">
                            <span class="ph-adopt-chip">Zero adoption fees</span>
                            @if(isset($featuredAdoptions) && $featuredAdoptions->isNotEmpty())
                                <h3>Ready for Adoption &amp; Foster Care</h3>
                                <div class="mt-4 space-y-2.5 text-left">
                                    @foreach($featuredAdoptions as $adopt)
                                        <a href="{{ route('listings.show', $adopt) }}" class="flex items-center justify-between gap-3 rounded-2xl border border-[#12352B]/10 bg-[#EAF4EE]/60 px-4 py-3 hover:bg-[#EAF4EE] transition-colors">
                                            <div class="min-w-0">
                                                <div class="text-[11px] font-bold uppercase tracking-wider text-[#3F5E53]">{{ $adopt->petCategory?->name ?? 'Rescue' }} @if($adopt->breed) &middot; {{ $adopt->breed->name }} @endif</div>
                                                <div class="font-bold text-sm text-[#12352B] truncate">{{ $adopt->title }}</div>
                                                <div class="text-xs text-[#3F5E53]">{{ $adopt->location ?? 'Shelter / Foster' }}</div>
                                            </div>
                                            <span class="shrink-0 rounded-full bg-[#12352B] px-3 py-1.5 text-xs font-bold text-white">Apply &rarr;</span>
                                        </a>
                                    @endforeach
                                </div>
                            @else
                                <h3>Direct Shelter &amp; Rehoming Connections</h3>
                                <p>Approved adoption and rehoming posts appear here once published. Shelter adoptions never carry commercial fees.</p>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="ph-adopt-tiles" aria-label="How PawHaven helps">
                    <article class="ph-adopt-tile t1">
                        <svg class="ico" viewBox="0 0 200 200" aria-hidden="true"><use href="#ph-adopt-dog"/></svg>
                        <h3>Shelter &amp; Rescue Network</h3>
                        <p>Direct visibility for verified shelters without commercial markups or broker fees.</p>
                    </article>
                    <article class="ph-adopt-tile t2">
                        <svg class="ico" viewBox="0 0 200 200" aria-hidden="true"><use href="#ph-adopt-cat"/></svg>
                        <h3>Gentle Rehoming Service</h3>
                        <p>A compassionate alternative when life circumstances change, keeping pets out of cages.</p>
                    </article>
                    <article class="ph-adopt-tile t3">
                        <svg class="ico" viewBox="0 0 80 80" aria-hidden="true" fill="none" stroke="#12352B" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><circle cx="34" cy="34" r="22" fill="#fff"/><path d="M51 51l18 18"/><g fill="#12352B" stroke="none"><circle cx="25" cy="31" r="3.5"/><circle cx="31" cy="24" r="3.5"/><circle cx="39" cy="24" r="3.5"/><circle cx="45" cy="31" r="3.5"/><path d="M35 33c-5 0-9 4-9 8 0 3 2 4 5 4 2 0 3-1 4-1s2 1 4 1c3 0 5-1 5-4 0-4-4-8-9-8z"/></g></svg>
                        <h3>Lost &amp; Found Community</h3>
                        <p>A neighborhood network helping reunite missing animals with worried owners.</p>
                    </article>
                    <article class="ph-adopt-tile t4">
                        <svg class="ico" viewBox="0 0 80 80" aria-hidden="true" fill="none" stroke="#12352B" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 38L40 12l30 26M16 34v32h48V34" fill="#fff"/><path d="M40 58s-12-7-12-15c0-5 5-8 9-5l3 3 3-3c4-3 9 0 9 5 0 8-12 15-12 15z" fill="#FF8A7A"/></svg>
                        <h3>Foster &amp; Volunteer Network</h3>
                        <p>Open your home temporarily to support recovering rescue animals.</p>
                    </article>
                </div>
            </div>
        </section>
        @endif

        {{-- BREED ENCYCLOPEDIA --}}
        @if($sectionBreeds)
        <section id="breeds" class="py-14 sm:py-20 bg-white border-b border-[#202820]/10">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center max-w-2xl mx-auto mb-12">
                    <span class="text-xs uppercase tracking-widest font-bold text-[#245C45]">Curated Breed Spotlights • Encyclopedia Preview</span>
                    <h2 class="text-3xl sm:text-4xl font-bold tracking-tight text-[#173F32] mt-1">Get to know your perfect match</h2>
                    <p class="text-[#69736B] mt-3">Learn about exercise needs, temperament, grooming, and lifespan before welcoming a new companion into your home.</p>
                </div>

                @if(isset($featuredBreeds) && $featuredBreeds->isNotEmpty())
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                        @foreach($featuredBreeds as $b)
                            <div class="rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] p-5 flex flex-col justify-between">
                                <div>
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-[#245C45]">{{ $b->petCategory?->name ?? 'Companion' }}</span>
                                    <h3 class="text-lg font-bold text-[#173F32] mt-1">{{ $b->name }}</h3>
                                    <p class="text-xs text-[#69736B] mt-2 leading-relaxed">{{ $b->description ?? 'Discover breed traits, temperament, and care guidelines.' }}</p>
                                </div>
                                <a href="{{ route('listings.index', ['breed' => $b->id]) }}" class="mt-4 pt-3 border-t border-[#202820]/10 text-xs font-semibold text-[#245C45] hover:underline">
                                    Find {{ $b->name }} Listings &rarr;
                                </a>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                        <div class="rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] overflow-hidden flex flex-col">
                            <img src="https://images.unsplash.com/photo-1552053831-71594a27632d?auto=format&fit=crop&w=600&q=80" alt="Golden Retriever breed" class="h-44 w-full object-cover" loading="lazy">
                            <div class="p-5 flex-1">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-[#245C45]">Dog &bull; Active Family</span>
                                <h3 class="text-lg font-bold text-[#173F32] mt-1">Golden Retriever</h3>
                                <p class="text-xs text-[#69736B] mt-2 leading-relaxed">Friendly, intelligent, and devoted. Thrives in active households with outdoor exercise.</p>
                            </div>
                        </div>
                        <div class="rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] overflow-hidden flex flex-col">
                            <img src="https://images.unsplash.com/photo-1573865526739-10659fec78a5?auto=format&fit=crop&w=600&q=80" alt="British Shorthair breed" class="h-44 w-full object-cover" loading="lazy">
                            <div class="p-5 flex-1">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-[#245C45]">Cat &bull; Calm Living</span>
                                <h3 class="text-lg font-bold text-[#173F32] mt-1">British Shorthair</h3>
                                <p class="text-xs text-[#69736B] mt-2 leading-relaxed">Easygoing, patient, and quiet. Well-suited for apartments and gentle family living.</p>
                            </div>
                        </div>
                        <div class="rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] overflow-hidden flex flex-col">
                            <img src="https://images.unsplash.com/photo-1585110396000-c9ffd4e4b308?auto=format&fit=crop&w=600&q=80" alt="Holland Lop breed" class="h-44 w-full object-cover" loading="lazy">
                            <div class="p-5 flex-1">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-[#245C45]">Rabbit &bull; Gentle Companion</span>
                                <h3 class="text-lg font-bold text-[#173F32] mt-1">Holland Lop</h3>
                                <p class="text-xs text-[#69736B] mt-2 leading-relaxed">Sweet-tempered and curious with distinctive lopped ears. Needs gentle handling.</p>
                            </div>
                        </div>
                        <div class="rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] overflow-hidden flex flex-col">
                            <img src="https://images.unsplash.com/photo-1549608276-5786777e6587?auto=format&fit=crop&w=600&q=80" alt="Cockatiel bird breed" class="h-44 w-full object-cover" loading="lazy">
                            <div class="p-5 flex-1">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-[#245C45]">Bird &bull; Vocal Friend</span>
                                <h3 class="text-lg font-bold text-[#173F32] mt-1">Cockatiel</h3>
                                <p class="text-xs text-[#69736B] mt-2 leading-relaxed">Playful, vocal, and affectionate flock bird that enjoys gentle companionship.</p>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </section>
        @endif

        {{-- J. HOW PAWHAVEN WORKS --}}
        <section id="how-it-works" class="py-14 sm:py-20 bg-[#FAF8F2] border-b border-[#202820]/10">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center max-w-2xl mx-auto mb-12">
                    <span class="text-xs uppercase tracking-widest font-bold text-[#245C45]">Simple Journey</span>
                    <h2 class="text-3xl sm:text-4xl font-bold tracking-tight text-[#173F32] mt-1">How PawHaven Works</h2>
                    <p class="text-[#69736B] mt-3">Distinct, transparent flows for pet marketplace inquiries and official PawHaven supply orders.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="text-center p-6 rounded-2xl bg-white border border-[#202820]/10">
                        <div class="w-12 h-12 rounded-full bg-[#245C45] text-white flex items-center justify-center text-lg font-bold mx-auto mb-4">1</div>
                        <h3 class="text-lg font-bold text-[#173F32]">Discover</h3>
                        <p class="text-sm text-[#69736B] mt-2 leading-relaxed">Browse moderated companion listings in the Marketplace or shop essentials in the Official Store.</p>
                    </div>
                    <div class="text-center p-6 rounded-2xl bg-white border border-[#202820]/10">
                        <div class="w-12 h-12 rounded-full bg-[#245C45] text-white flex items-center justify-center text-lg font-bold mx-auto mb-4">2</div>
                        <h3 class="text-lg font-bold text-[#173F32]">Connect or Order</h3>
                        <p class="text-sm text-[#69736B] mt-2 leading-relaxed">Inquire directly with sellers for in-person pet handover, or place a Cash on Delivery cart order for supplies.</p>
                    </div>
                    <div class="text-center p-6 rounded-2xl bg-white border border-[#202820]/10">
                        <div class="w-12 h-12 rounded-full bg-[#245C45] text-white flex items-center justify-center text-lg font-bold mx-auto mb-4">3</div>
                        <h3 class="text-lg font-bold text-[#173F32]">Welcome Home</h3>
                        <p class="text-sm text-[#69736B] mt-2 leading-relaxed">Track your requests and shop orders from your customer account with full order history.</p>
                    </div>
                </div>
            </div>
        </section>

        {{-- K. TRUST, SAFETY & COMMUNITY --}}
        <section id="trust-safety" class="py-14 sm:py-20 bg-white">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center max-w-2xl mx-auto mb-12">
                    <span class="text-xs uppercase tracking-widest font-bold text-[#245C45]">Integrity First</span>
                    <h2 class="text-3xl sm:text-4xl font-bold tracking-tight text-[#173F32] mt-1">Built on Trust, Care &amp; Community</h2>
                    <p class="text-[#69736B] mt-3">Animal welfare and transparent record-keeping guide every interaction on PawHaven.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    <div class="bg-[#FAF8F2] rounded-2xl p-6 border border-[#202820]/10">
                        <h3 class="font-bold text-[#173F32] text-base">Listing Moderation</h3>
                        <p class="text-xs text-[#69736B] mt-2 leading-relaxed">Every pet listing is reviewed by PawHaven administrators before public visibility.</p>
                    </div>
                    <div class="bg-[#FAF8F2] rounded-2xl p-6 border border-[#202820]/10">
                        <h3 class="font-bold text-[#173F32] text-base">Role Accountability</h3>
                        <p class="text-xs text-[#69736B] mt-2 leading-relaxed">Distinct customer, seller, staff, and admin accounts enforce clear access boundaries.</p>
                    </div>
                    <div class="bg-[#FAF8F2] rounded-2xl p-6 border border-[#202820]/10">
                        <h3 class="font-bold text-[#173F32] text-base">Data &amp; Record Integrity</h3>
                        <p class="text-xs text-[#69736B] mt-2 leading-relaxed">Inventory movements, pricing snapshots, and moderation actions are logged for auditing.</p>
                    </div>
                    <div class="bg-[#FAF8F2] rounded-2xl p-6 border border-[#202820]/10">
                        <h3 class="font-bold text-[#173F32] text-base">Animal Welfare Focus</h3>
                        <p class="text-xs text-[#69736B] mt-2 leading-relaxed">Commercial pet settlements occur in person upon physical inspection with zero advance deposits.</p>
                    </div>
                </div>
            </div>
        </section>
    </main>

    {{-- L. FOOTER --}}
    <footer class="bg-[#173F32] text-white pt-14 pb-10 border-t border-white/10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-10 pb-10 border-b border-white/10">
                <div class="lg:col-span-2 space-y-4">
                    <a href="{{ route('public.home') }}" class="flex items-center gap-3 group">
                        <img
                            src="{{ \App\Services\MediaManager::logoUrl('white') }}"
                            alt="{{ $brandName }} Logo"
                            height="48"
                            class="h-12 w-auto max-h-12 max-w-[200px] shrink-0 object-contain"
                            style="height: 48px !important; max-height: 48px !important; width: auto !important; max-width: 200px !important; object-fit: contain !important;"
                        >
                        <div>
                            <span class="text-2xl font-bold tracking-tight text-white block leading-none">{{ $brandName }}</span>
                            <span class="text-[11px] tracking-wider uppercase font-semibold text-white/60 block mt-1">Pet Marketplace &amp; Adoption</span>
                        </div>
                    </a>
                    <p class="text-sm text-white/70 max-w-sm leading-relaxed">
                        {{ $brandTagline }} PawHaven is an ethical platform connecting pet owners, adoption partners, and official pet supplies.
                    </p>
                </div>

                <div>
                    <h4 class="text-xs uppercase tracking-wider font-bold text-white/80 mb-4">Platform</h4>
                    <ul class="space-y-2.5 text-sm text-white/80">
                        <li><a href="{{ route('public.home') }}" class="hover:text-white transition-colors">Home</a></li>
                        <li><a href="{{ route('listings.index') }}" class="hover:text-white transition-colors">Find Pets</a></li>
                        <li><a href="{{ route('shop.index') }}" class="hover:text-white transition-colors">Pet Shop</a></li>
                        @if(! $isStorefrontAdmin)
                            <li><a href="{{ route('shop.cart') }}" class="hover:text-white transition-colors">Shopping Cart</a></li>
                        @endif
                    </ul>
                </div>

                <div>
                    <h4 class="text-xs uppercase tracking-wider font-bold text-white/80 mb-4">Community</h4>
                    <ul class="space-y-2.5 text-sm text-white/80">
                        <li><a href="{{ route('listings.index', ['type' => 'adoption']) }}" class="hover:text-white transition-colors">Adoption &amp; Rescue</a></li>
                        <li><a href="#breeds" class="hover:text-white transition-colors">Breed Spotlights</a></li>
                        <li><a href="#how-it-works" class="hover:text-white transition-colors">How It Works</a></li>
                        <li><a href="{{ route('careers.index') }}" class="hover:text-white transition-colors">Careers</a></li>
                    </ul>
                </div>

                <div>
                    <h4 class="text-xs uppercase tracking-wider font-bold text-white/80 mb-4">Account</h4>
                    <ul class="space-y-2.5 text-sm text-white/80">
                        @auth
                            @if(auth()->user()->isSeller())
                                <li><a href="{{ route('seller.dashboard') }}" class="hover:text-white transition-colors">Seller Dashboard</a></li>
                            @elseif($isStorefrontAdmin)
                                <li><a href="{{ route('admin.dashboard') }}" class="hover:text-white transition-colors">Admin Dashboard</a></li>
                            @else
                                <li><a href="{{ route('dashboard') }}" class="hover:text-white transition-colors">Customer Dashboard</a></li>
                            @endif
                            <li><a href="{{ route('profile.edit') }}" class="hover:text-white transition-colors">Profile Settings</a></li>
                            <li><a href="{{ route('security.edit') }}" class="hover:text-white transition-colors">Security &amp; Password</a></li>
                        @else
                            @if(Route::has('login'))
                                <li><a href="{{ route('login') }}" class="hover:text-white transition-colors">Log In</a></li>
                            @endif
                            @if(Route::has('register'))
                                <li><a href="{{ route('register') }}" class="hover:text-white transition-colors">Create Account</a></li>
                            @endif
                        @endauth
                    </ul>
                </div>
            </div>

            <div class="pt-8 flex flex-col sm:flex-row items-center justify-between text-xs text-white/60 gap-4">
                <p>&copy; {{ date('Y') }} {{ $brandName }}. All rights reserved.</p>
                <p class="text-center sm:text-right">Dedicated to ethical pet parenthood and lifelong companion care.</p>
            </div>
        </div>
    </footer>

    {{-- Buy Request Modal for Authenticated Customers Only --}}
    @auth
    @if(! $isStorefrontAdmin)
    <div
        x-show="buyModalOpen"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-black/60 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div
            @click.away="buyModalOpen = false"
            class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-8 shadow-2xl border border-[#202820]/10 space-y-6"
        >
            <div class="flex items-center justify-between pb-4 border-b border-[#202820]/10">
                <div>
                    <span class="text-[11px] font-bold uppercase tracking-wider text-[#245C45]">Direct Shop Order</span>
                    <h3 class="text-xl font-bold text-[#173F32] mt-0.5">Submit Buy Request</h3>
                </div>
                <button type="button" @click="buyModalOpen = false" class="p-2 text-zinc-400 hover:text-zinc-600 rounded-lg hover:bg-zinc-100">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form id="buy-order-form" method="POST" action="{{ route('orders.request') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="product_id" :value="buyProduct.id">
                <input type="hidden" name="submission_key" :value="buySubmissionKey">
                <input type="hidden" name="pricing_signature" :value="buyProduct.signature">
                <input type="hidden" name="pricing_issued_at" :value="buyProduct.issuedAt">
                <input type="hidden" name="accepted_pricing_signature" :value="!priceChangeNeedsAcceptance || priceChangeAccepted ? buyProduct.signature : ''">

                <div class="p-4 rounded-2xl bg-[#FAF8F2] border border-[#202820]/10 flex items-center justify-between">
                    <div>
                        <span class="text-xs font-bold text-[#173F32] block" x-text="buyProduct.name"></span>
                        <span class="text-[11px] text-[#69736B]">Estimated order total including current delivery charge &middot; Cash on Delivery</span>
                    </div>
                    <span class="text-base font-bold text-[#245C45]" x-text="buyQuoteLoading ? 'Calculating...' : (buyProduct.price || 'Unavailable')"></span>
                </div>
                <p class="text-[11px] text-[#69736B]" x-text="buyQuoteLoading ? 'Confirming live price and delivery charge...' : buyProduct.breakdown"></p>
                <label x-show="priceChangeNeedsAcceptance" class="flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                    <input type="checkbox" class="mt-0.5 rounded border-amber-500" x-model="priceChangeAccepted">
                    <span>The price changed. I reviewed and accept the updated total shown above.</span>
                </label>

                <div>
                    <label for="buy-qty" class="block text-xs font-bold uppercase tracking-wider text-[#69736B] mb-1.5">Quantity</label>
                    <input id="buy-qty" type="number" name="quantity" min="1" max="10" value="1" @change="$root.refreshBuyQuote($event.target.form)" class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm text-[#202820] focus:ring-2 focus:ring-[#245C45] focus:bg-white focus:outline-none" required>
                </div>

                <div>
                    <label for="buy-coupon" class="block text-xs font-bold uppercase tracking-wider text-[#69736B] mb-1.5">Coupon code (optional)</label>
                    <input id="buy-coupon" type="text" name="coupon_code" maxlength="48" @change="$root.refreshBuyQuote($event.target.form)" class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm uppercase" autocomplete="off">
                    <p class="mt-1 text-xs text-rose-700" x-show="buyQuoteMessage" x-text="buyQuoteMessage"></p>
                </div>

                <div>
                    <label for="buy-phone" class="block text-xs font-bold uppercase tracking-wider text-[#69736B] mb-1.5">Contact Phone</label>
                    <input id="buy-phone" type="tel" name="customer_phone" placeholder="Include country calling code" class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm text-[#202820] focus:ring-2 focus:ring-[#245C45] focus:bg-white focus:outline-none" required>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="buy-address" class="block text-xs font-bold uppercase tracking-wider text-[#69736B] mb-1.5">Shipping Address</label>
                        <input id="buy-address" type="text" name="shipping_address" placeholder="Street address & Apt" class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm text-[#202820] focus:ring-2 focus:ring-[#245C45] focus:bg-white focus:outline-none" required>
                    </div>
                    <div>
                        <label for="buy-city" class="block text-xs font-bold uppercase tracking-wider text-[#69736B] mb-1.5">City</label>
                        <input id="buy-city" type="text" name="shipping_city" placeholder="City / Region" class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm text-[#202820] focus:ring-2 focus:ring-[#245C45] focus:bg-white focus:outline-none" required>
                    </div>
                </div>

                <div>
                    <label for="buy-notes" class="block text-xs font-bold uppercase tracking-wider text-[#69736B] mb-1.5">Delivery Notes (Optional)</label>
                    <textarea id="buy-notes" name="notes" rows="2" placeholder="Special delivery instructions..." class="w-full px-4 py-2 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm text-[#202820] focus:ring-2 focus:ring-[#245C45] focus:bg-white focus:outline-none"></textarea>
                </div>

                <div class="pt-2 flex items-center justify-end gap-3">
                    <button type="button" @click="buyModalOpen = false" class="px-5 py-2.5 rounded-full text-xs font-semibold text-[#69736B] hover:text-[#202820] border border-[#202820]/15 hover:bg-[#FAF8F2]">Cancel</button>
                    <button
                        type="submit"
                        :disabled="buyQuoteLoading || !buyProduct.signature || (priceChangeNeedsAcceptance && !priceChangeAccepted)"
                        class="px-6 py-2.5 rounded-full text-xs font-semibold text-white bg-[#245C45] hover:bg-[#173F32] shadow-sm transition-all disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Confirm Buy Request &rarr;
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif
    @endauth

    @fluxScripts
    @include('partials.custom-cursor')
</body>
</html>
