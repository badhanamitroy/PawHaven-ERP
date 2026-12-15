@props([
    'title' => null,
    'description' => null,
])
@php
    use App\Facades\Settings;
    use App\Http\Controllers\ShopCartController;

    $brandName = Settings::get('brand.name', 'PawHaven');
    $brandTagline = Settings::get('brand.tagline', 'Find Pets. Give Hope. Shop with Love.');
    $isStorefrontAdmin = auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isStaff());
    $isCustomerDashboardUser = auth()->check() && auth()->user()->isCustomer();
    $cartCount = $isStorefrontAdmin ? 0 : array_sum(array_map('intval', (array) session(ShopCartController::SESSION_KEY, [])));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' — '.$brandName : $brandName.' — '.$brandTagline }}</title>
    <meta name="description" content="{{ $description ?? Settings::get('brand.meta_description', 'PawHaven is a premium pet marketplace, adoption and rescue community, breed encyclopedia, and pet supplies shop.') }}">

    @include('partials.favicon')
    @include('partials.custom-cursor-head')

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fluxAppearance
    @include('partials.appearance-script')
    <style>
        :root {
            --g9: #123524;
            --g8: #1b4332;
            --g7: #2d6a4f;
            --g5: #40916c;
            --g4: #52b788;
            --g3: #95d5b2;
            --g2: #d8f3dc;
            --g1: #effaf2;
            --ink: #1b2a22;
            --muted: #587064;
            --line: #e2ece6;
        }
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            color: var(--ink);
            background: #ffffff;
        }
        h1, h2, h3, .font-display {
            font-family: 'Fraunces', Georgia, serif;
            letter-spacing: -0.02em;
        }
    </style>
</head>
<body class="public-customer bg-white text-[#1b2a22] antialiased selection:bg-[#2d6a4f] selection:text-white" x-data="{ mobileOpen: false }">
    <header class="sticky top-0 z-50 border-b border-[#e2ece6] bg-white/95 backdrop-blur-md">
        <div class="mx-auto flex h-[74px] max-w-[1200px] items-center justify-between gap-4 px-4 sm:px-6">
            <a href="{{ $isCustomerDashboardUser ? route('dashboard').'#overview' : route('public.home') }}" class="flex items-center gap-2.5 text-[#1b4332]">
                <img
                    src="{{ \App\Services\MediaManager::logoUrl('green') }}"
                    alt="{{ $brandName }} Logo"
                    height="36"
                    class="h-9 w-auto max-h-9 object-contain"
                >
                <span class="font-display text-2xl font-bold tracking-tight text-[#1b4332]">{{ $brandName }}</span>
            </a>

            <nav class="hidden lg:flex items-center gap-6 text-[14.5px] font-medium text-[#587064]" aria-label="Main navigation">
                <a href="{{ $isCustomerDashboardUser ? route('dashboard').'#overview' : route('public.home') }}" class="hover:text-[#1b4332] transition-colors">Home</a>
                <a href="{{ $isCustomerDashboardUser ? route('dashboard').'#marketplace' : route('listings.index') }}" class="hover:text-[#1b4332] transition-colors">Find Pets</a>
                <a href="{{ $isCustomerDashboardUser ? route('dashboard').'#shop' : route('shop.index') }}" class="{{ request()->routeIs('shop.*') ? 'text-[#1b4332] font-semibold' : 'hover:text-[#1b4332]' }} transition-colors">Pet Shop</a>
                <a href="{{ $isCustomerDashboardUser ? route('dashboard').'#adoption' : route('public.home').'#adopt' }}" class="hover:text-[#1b4332] transition-colors">Adoption &amp; Rescue</a>
                <a href="{{ route('careers.index') }}" class="hover:text-[#1b4332] transition-colors">Careers</a>
            </nav>

            <div class="flex items-center gap-2.5">
                @if(! $isStorefrontAdmin)
                    <a
                        href="{{ $isCustomerDashboardUser ? route('dashboard').'#cart' : route('shop.cart') }}"
                        class="relative inline-flex items-center gap-2 rounded-full border border-[#e2ece6] bg-[#effaf2] px-3.5 py-2 text-xs font-semibold text-[#1b4332] hover:bg-[#d8f3dc] transition-colors"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                        </svg>
                        <span>Cart</span>
                        <span class="inline-flex min-w-[18px] h-[18px] items-center justify-center rounded-full bg-[#2d6a4f] px-1 text-[11px] font-bold text-white">{{ $cartCount }}</span>
                    </a>
                @endif

                @auth
                    <x-notification-bell variant="light" align="right" />
                    @if(auth()->user()->isSeller())
                        <a href="{{ route('seller.dashboard') }}" class="hidden sm:inline-flex items-center rounded-full bg-[#2d6a4f] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1b4332] transition-colors">Seller Dashboard</a>
                    @elseif(auth()->user()->isAdmin() || auth()->user()->isStaff())
                        <a href="{{ route('admin.dashboard') }}" class="hidden sm:inline-flex items-center rounded-full bg-[#2d6a4f] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1b4332] transition-colors">Admin Panel</a>
                    @else
                        <a href="{{ route('dashboard') }}#orders" class="hidden sm:inline-flex items-center rounded-full bg-[#2d6a4f] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1b4332] transition-colors">My Orders</a>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="hidden sm:inline-flex items-center rounded-full border border-[#e2ece6] px-4 py-2 text-xs font-semibold text-[#1b4332] hover:bg-[#effaf2] transition-colors">Log In</a>
                    <a href="{{ route('register') }}" class="hidden sm:inline-flex items-center rounded-full bg-[#2d6a4f] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1b4332] transition-colors">Sign Up</a>
                @endauth

                <button
                    type="button"
                    @click="mobileOpen = !mobileOpen"
                    class="lg:hidden p-2 rounded-lg text-[#1b4332] hover:bg-[#effaf2]"
                    aria-label="Toggle menu"
                >
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
            </div>
        </div>

        <div x-show="mobileOpen" x-cloak class="lg:hidden border-t border-[#e2ece6] bg-white px-4 py-4 space-y-2 text-sm">
            <a href="{{ $isCustomerDashboardUser ? route('dashboard').'#overview' : route('public.home') }}" class="block rounded-lg px-3 py-2 text-[#1b2a22] hover:bg-[#effaf2]">Home</a>
            <a href="{{ $isCustomerDashboardUser ? route('dashboard').'#marketplace' : route('listings.index') }}" class="block rounded-lg px-3 py-2 text-[#1b2a22] hover:bg-[#effaf2]">Find Pets</a>
            <a href="{{ $isCustomerDashboardUser ? route('dashboard').'#shop' : route('shop.index') }}" class="block rounded-lg px-3 py-2 font-semibold text-[#1b4332] bg-[#effaf2]">Pet Shop</a>
            <a href="{{ $isCustomerDashboardUser ? route('dashboard').'#adoption' : route('public.home').'#adopt' }}" class="block rounded-lg px-3 py-2 text-[#1b2a22] hover:bg-[#effaf2]">Adoption &amp; Rescue</a>
            @if(! $isStorefrontAdmin)
                <a href="{{ $isCustomerDashboardUser ? route('dashboard').'#cart' : route('shop.cart') }}" class="block rounded-lg px-3 py-2 text-[#1b2a22] hover:bg-[#effaf2]">Cart ({{ $cartCount }})</a>
            @endif
            @auth
                <a href="{{ route('dashboard') }}#overview" class="block rounded-lg px-3 py-2 font-semibold text-[#2d6a4f] hover:bg-[#effaf2]">My Dashboard</a>
            @else
                <a href="{{ route('login') }}" class="block rounded-lg px-3 py-2 text-[#1b2a22] hover:bg-[#effaf2]">Log In</a>
            @endauth
        </div>
    </header>

    @if(session('success'))
        <div role="status" class="border-b border-[#b4dfca] bg-[#effaf2] px-4 py-3 text-center text-sm font-medium text-[#1b4332]">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div role="alert" class="border-b border-rose-200 bg-rose-50 px-4 py-3 text-center text-sm font-medium text-rose-800">
            {{ session('error') }}
        </div>
    @endif

    <main>
        {{ $slot }}
    </main>

    <footer class="mt-16 bg-[#123524] text-[#cfe8d8] py-12">
        <div class="mx-auto max-w-[1200px] px-4 sm:px-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs">
            <div class="flex items-center gap-2.5">
                <img src="{{ \App\Services\MediaManager::logoUrl('white') }}" alt="{{ $brandName }} Logo" class="h-8 w-auto object-contain">
                <span class="font-display text-lg font-bold text-white">{{ $brandName }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-5">
                <a href="{{ route('public.home') }}" class="hover:text-white transition-colors">Home</a>
                <a href="{{ route('shop.index') }}" class="hover:text-white transition-colors">Pet Shop</a>
                @if(! $isStorefrontAdmin)
                    <a href="{{ route('shop.cart') }}" class="hover:text-white transition-colors">Cart</a>
                @endif
                <a href="{{ route('listings.index') }}" class="hover:text-white transition-colors">Find Pets</a>
            </div>
            <p class="text-[#8cbba0]">&copy; {{ date('Y') }} {{ $brandName }}. Ethical Pet Marketplace &amp; Official Supplies.</p>
        </div>
    </footer>

    @fluxScripts
    @include('partials.custom-cursor')
</body>
</html>
