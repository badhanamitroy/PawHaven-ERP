@php
    $isSeller = request()->routeIs('seller.*') || (auth()->user()?->isSeller() ?? false);
    $brandName = \App\Facades\Settings::get('brand.name', config('app.name', 'PawHaven'));
@endphp

@if($isSeller)
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        @include('partials.head')
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
        <style>
            body { margin: 0; font-family: Inter, system-ui, -apple-system, sans-serif; color: #1B2420; background: #F4F6F5; }
            .ph-seller-shell { display: flex; min-height: 100vh; background: #F4F6F5; }
            .ph-seller-side { width: 260px; flex: none; background: #0F2A20; color: #fff; box-sizing: border-box; position: sticky; top: 0; height: 100vh; display: flex; flex-direction: column; z-index: 50; }
            .ph-seller-nav { flex: 1; overflow-y: auto; padding: 12px; }
            .ph-seller-grp { font-size: 10.5px; letter-spacing: .1em; text-transform: uppercase; color: #7E9E8D; margin: 18px 12px 6px; font-weight: 600; }
            .ph-seller-nav a { display: flex; align-items: center; gap: 11px; padding: 0 12px; min-height: 40px; border-radius: 8px; color: #C3D4CB; font-size: 13.5px; font-weight: 500; margin-bottom: 2px; position: relative; text-decoration: none; }
            .ph-seller-nav a svg { flex: none; color: #8FB09F; }
            .ph-seller-nav a:hover { background: rgba(255,255,255,.07); color: #fff; text-decoration: none; }
            .ph-seller-nav a:hover svg { color: #D5E3DB; }
            .ph-seller-nav a.on { background: rgba(255,255,255,.12); color: #fff; font-weight: 600; }
            .ph-seller-nav a.on svg { color: #4ADE80; }
            .ph-seller-nav a.on::before { content: ""; position: absolute; left: -12px; top: 8px; bottom: 8px; width: 3px; border-radius: 0 3px 3px 0; background: #4ADE80; }
            .ph-seller-grp-btn { display: flex; align-items: center; gap: 11px; width: 100%; min-height: 42px; padding: 0 12px; border: 0; border-radius: 8px; background: transparent; color: #C3D4CB; font: inherit; font-size: 13.5px; font-weight: 600; cursor: pointer; margin-bottom: 2px; text-align: left; }
            .ph-seller-grp-btn svg:first-child { color: #8FB09F; }
            .ph-seller-grp-btn:hover { background: rgba(255,255,255,.07); color: #fff; }
            .ph-seller-grp-btn[aria-expanded="true"] { background: rgba(255,255,255,.07); color: #fff; }
            .ph-seller-grp-btn[aria-expanded="true"] svg:first-child { color: #4ADE80; }
            .ph-seller-chev { margin-left: auto; flex: none; transition: transform .18s ease; }
            .ph-seller-grp-btn[aria-expanded="true"] .ph-seller-chev { transform: rotate(180deg); }
            .ph-seller-sub { margin: 2px 0 8px 22px; padding-left: 10px; border-left: 1px solid rgba(255,255,255,.14); }
            .ph-seller-sub[hidden] { display: none; }
            .ph-seller-sub a { min-height: 36px; font-size: 13px; font-weight: 500; padding: 0 12px; }
            .ph-seller-sub a:hover { background: rgba(255,255,255,.07); }
            .ph-seller-sub a.on { background: rgba(255,255,255,.12); color: #fff; font-weight: 600; }
            .ph-seller-sub a.on::before { left: -11px; }
            .ph-seller-main-col { flex: 1; min-width: 0; display: flex; flex-direction: column; }
            .ph-seller-main { flex: 1; min-width: 0; padding: 24px 32px 40px; }
            [x-cloak] { display: none !important; }
            @media(max-width: 1023px) {
                .ph-seller-side { position: fixed !important; left: 0; top: 0; bottom: 0; height: 100vh !important; transform: translateX(-100%); transition: transform .2s ease; }
                .ph-seller-side.is-open { transform: translateX(0); }
            }
            @media(max-width: 760px) {
                .ph-seller-main { padding: 20px 16px 32px; }
            }
        </style>
    </head>
    <body class="min-h-full font-sans antialiased text-[#1B2420] bg-[#F4F6F5]" x-data="{ sidebarOpen: false }">
        {{-- Mobile Sidebar Backdrop --}}
        <div
            x-show="sidebarOpen"
            x-cloak
            @click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-black/60 lg:hidden transition-opacity"
        ></div>

        <div class="ph-seller-shell">
            {{-- Seller Sidebar (Admin-matched design) --}}
            <aside class="ph-seller-side" :class="{ 'is-open': sidebarOpen }">
                {{-- Brand Bar --}}
                <div style="display:flex;align-items:center;justify-content:space-between;padding:18px 20px;border-bottom:1px solid rgba(255,255,255,.1)">
                    <a href="{{ route('seller.dashboard') }}" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:#fff">
                        <div style="width:34px;height:34px;border-radius:8px;background:#fff;color:#0F2A20;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:16px;flex-shrink:0">
                            {{ strtoupper(substr($brandName, 0, 1)) }}
                        </div>
                        <div>
                            <div style="font-weight:700;font-size:15px;letter-spacing:-.01em;color:#fff;line-height:1.2">{{ $brandName }}</div>
                            <div style="font-size:11px;letter-spacing:.08em;color:#9DB8AA;line-height:1.2">SELLER PORTAL</div>
                        </div>
                    </a>
                    <div style="display:flex;align-items:center;gap:6px">
                        <x-notification-bell variant="dark" align="left" />
                        <button
                            type="button"
                            @click="sidebarOpen = false"
                            class="lg:hidden"
                            style="border:0;background:transparent;color:#C3D4CB;cursor:pointer;padding:4px"
                            aria-label="Close sidebar"
                        >
                            <svg style="width:20px;height:20px" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>

                @php
                    $isListingsActive = request()->routeIs('seller.listings.*');
                    $isOrdersActive = request()->routeIs('seller.requests.*');
                    $isStoreActive = request()->routeIs('seller.profile.*');
                @endphp

                {{-- Scrollable Navigation --}}
                <nav class="ph-seller-nav" aria-label="Seller Portal Navigation">
                    <a href="{{ route('seller.dashboard') }}" class="{{ request()->routeIs('seller.dashboard') ? 'on' : '' }}" aria-current="{{ request()->routeIs('seller.dashboard') ? 'page' : 'false' }}">
                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="3" width="7" height="7" rx="1"/>
                            <rect x="14" y="3" width="7" height="7" rx="1"/>
                            <rect x="14" y="14" width="7" height="7" rx="1"/>
                            <rect x="3" y="14" width="7" height="7" rx="1"/>
                        </svg>
                        <span>Dashboard</span>
                    </a>

                    <div class="ph-seller-grp">Manage</div>

                    {{-- Listings Group --}}
                    <div x-data="{ open: {{ $isListingsActive ? 'true' : 'false' }} }">
                        <button type="button" class="ph-seller-grp-btn" @click="open = !open" :aria-expanded="open.toString()" aria-controls="seller-sub-listings">
                            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>
                            </svg>
                            <span>Listings</span>
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="ph-seller-chev">
                                <path d="m6 9 6 6 6-6"/>
                            </svg>
                        </button>
                        <div class="ph-seller-sub" id="seller-sub-listings" :hidden="!open">
                            <a href="{{ route('seller.listings.index') }}" class="{{ request()->routeIs('seller.listings.index', 'seller.listings.edit') ? 'on' : '' }}">
                                <span>My Listings</span>
                            </a>
                            <a href="{{ route('seller.listings.create') }}" class="{{ request()->routeIs('seller.listings.create') ? 'on' : '' }}">
                                <span>Create Listing</span>
                            </a>
                        </div>
                    </div>

                    {{-- Orders & Store Group --}}
                    <div x-data="{ open: {{ ($isOrdersActive || $isStoreActive) ? 'true' : 'false' }} }">
                        <button type="button" class="ph-seller-grp-btn" @click="open = !open" :aria-expanded="open.toString()" aria-controls="seller-sub-store">
                            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="m3 9 1-5h16l1 5M4 9v11h16V9M9 20v-6h6v6"/>
                            </svg>
                            <span>Store &amp; Orders</span>
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="ph-seller-chev">
                                <path d="m6 9 6 6 6-6"/>
                            </svg>
                        </button>
                        <div class="ph-seller-sub" id="seller-sub-store" :hidden="!open">
                            <a href="{{ route('seller.requests.index') }}" class="{{ request()->routeIs('seller.requests.*') ? 'on' : '' }}">
                                <span>Orders &amp; Inquiries</span>
                            </a>
                            <a href="{{ route('seller.profile.edit') }}" class="{{ request()->routeIs('seller.profile.*') ? 'on' : '' }}">
                                <span>Store Profile</span>
                            </a>
                        </div>
                    </div>

                    <div class="ph-seller-grp">Marketplace</div>

                    <a href="{{ route('public.home') }}">
                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>
                        </svg>
                        <span>Public Home</span>
                    </a>
                    <a href="{{ route('listings.index') }}">
                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>
                        </svg>
                        <span>Browse Marketplace</span>
                    </a>

                    <div class="ph-seller-grp">Account</div>

                    <a href="{{ route('profile.edit') }}">
                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>
                        </svg>
                        <span>Profile Settings</span>
                    </a>
                    @if(Route::has('security.edit'))
                        <a href="{{ route('security.edit') }}">
                            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>
                            </svg>
                            <span>Security</span>
                        </a>
                    @endif
                    <a href="{{ route('devices.index') }}">
                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>
                        </svg>
                        <span>Active Devices</span>
                    </a>
                </nav>

                {{-- Logged In User Footer (Admin-matched) --}}
                <div style="display:flex;align-items:center;gap:10px;padding:14px 16px;border-top:1px solid rgba(255,255,255,.1);background:rgba(0,0,0,.14)">
                    <div style="width:34px;height:34px;border-radius:50%;background:#1F6B4A;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:13px;color:#fff;flex-shrink:0">
                        {{ strtoupper(substr(auth()->user()->name ?? 'S', 0, 1)) }}
                    </div>
                    <div style="flex:1;min-width:0">
                        <div style="font-size:13px;font-weight:600;color:#fff;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ auth()->user()->name }}</div>
                        <div style="font-size:11px;color:#9DB8AA;letter-spacing:.06em">MARKETPLACE SELLER</div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}" style="margin:0;flex-shrink:0">
                        @csrf
                        <button
                            type="submit"
                            aria-label="Sign out"
                            title="Sign out"
                            data-test="logout-button"
                            style="width:44px;height:44px;border:0;border-radius:8px;background:transparent;color:#C3D4CB;cursor:pointer;display:flex;align-items:center;justify-content:center"
                        >
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M9 21H5V3h4M16 17l5-5-5-5M21 12H9"/>
                            </svg>
                        </button>
                    </form>
                </div>
            </aside>

            {{-- Main Column Area --}}
            <div class="ph-seller-main-col">
                {{-- Mobile Top Header --}}
                <div class="lg:hidden flex items-center justify-between px-4 py-3 bg-[#0F2A20] text-white border-b border-white/10">
                    <a href="{{ route('seller.dashboard') }}" class="flex items-center gap-2">
                        <div style="width:28px;height:28px;border-radius:6px;background:#fff;color:#0F2A20;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px">
                            {{ strtoupper(substr($brandName, 0, 1)) }}
                        </div>
                        <span class="font-bold text-sm">{{ $brandName }}</span>
                    </a>
                    <div class="flex items-center gap-1.5">
                        <x-notification-bell variant="dark" align="right" />
                        <button type="button" @click="sidebarOpen = !sidebarOpen" class="p-1.5 rounded-lg text-white/80 hover:text-white hover:bg-white/10" aria-label="Toggle navigation">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="ph-seller-main">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
        @include('partials.custom-cursor')
    </body>
</html>
@else
@php($currentUser = auth()->user())
@php($userAvatarUrl = $currentUser?->avatarUrl())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-[#F4F6F5] dark:bg-[#0B1410]">
    <head>
        @include('partials.head')
        @include('partials.appearance-script')
    </head>
    <body class="customer-portal antialiased selection:bg-[#17603F] selection:text-white">
        <div class="cp-shell">
            <aside class="cp-side">
                <div class="cp-side-top" style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:nowrap">
                    <a href="{{ route('dashboard') }}" class="cp-brand" wire:navigate style="min-width:0;flex:1">
                        <span class="cp-mark">{{ strtoupper(substr($brandName, 0, 1)) }}</span>
                        <span style="font-weight:700;font-size:16px;letter-spacing:-.01em;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $brandName }}</span>
                    </a>

                    <div style="display:flex;align-items:center;gap:6px;flex:none">
                        <x-notification-bell variant="light" align="sidebar" />
                        <div class="cp-mobile-user" x-data="{ mOpen: false }" @click.outside="mOpen = false" @keydown.escape.window="mOpen = false">
                        <button type="button" class="cp-ub" style="min-height:40px;padding:0 6px" @click="mOpen = !mOpen" aria-label="Account menu" :aria-expanded="String(mOpen)">
                            <span class="cp-av">
                                @if($userAvatarUrl)
                                    <img src="{{ $userAvatarUrl }}" alt="{{ $currentUser?->name }}" class="h-full w-full object-cover">
                                @else
                                    {{ $currentUser?->initials() }}
                                @endif
                            </span>
                        </button>
                        <div class="cp-pop" style="top:54px;bottom:auto;left:auto;right:12px;width:210px" x-show="mOpen" x-cloak>
                            <a href="{{ route('dashboard') }}#account-settings">Profile &amp; Appearance</a>
                            <a href="{{ route('dashboard') }}#notifications">Notifications</a>
                            <a href="{{ route('dashboard') }}#devices">Devices &amp; Security</a>
                            <form method="POST" action="{{ route('logout') }}" style="margin:0">
                                @csrf
                                <button type="submit" data-test="logout-button">Sign out</button>
                            </form>
                        </div>
                    </div>
                    </div>
                </div>

                <div class="cp-gl">PawHaven Platform</div>

                <nav class="cp-nav" aria-label="Customer Dashboard Sections">
                    <a href="{{ route('dashboard') }}#overview" class="{{ request()->routeIs('dashboard') ? 'on' : '' }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m3 11 9-8 9 8M5 10v10h14V10"/>
                        </svg>
                        <span>My Dashboard</span>
                    </a>
                    <a href="{{ route('dashboard') }}#marketplace">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>
                        </svg>
                        <span>Find Pets</span>
                    </a>
                    <a href="{{ route('dashboard') }}#shop">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M5 8h14l-1 12H6zM9 8V6a3 3 0 0 1 6 0v2"/>
                        </svg>
                        <span>Pet Shop <small class="cp-cart-count">{{ $cartCount ?? 0 }}</small></span>
                    </a>
                    <a href="{{ route('dashboard') }}#adoption">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 20s-7-4.5-7-10a4 4 0 0 1 7-2.5A4 4 0 0 1 19 10c0 5.5-7 10-7 10z"/>
                        </svg>
                        <span>Adoption &amp; Rescue</span>
                    </a>
                    <a href="{{ route('dashboard') }}#orders">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 8h10M7 12h10M7 16h6"/>
                        </svg>
                        <span>My Orders</span>
                    </a>
                    <a href="{{ route('dashboard') }}#adoption-posts">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 5v14M5 12h14"/>
                        </svg>
                        <span>My Adoption Posts</span>
                    </a>
                    <a href="{{ route('dashboard') }}#inquiries">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                        </svg>
                        <span>Adoption Inquiries</span>
                    </a>
                    <a href="{{ route('dashboard') }}#notifications">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 8-3 8h18s-3-1-3-8M10 21h4"/>
                        </svg>
                        <span>Notifications</span>
                    </a>
                    <a href="{{ route('dashboard') }}#devices">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="12" rx="2"/>
                            <path d="M8 20h8M12 16v4"/>
                        </svg>
                        <span>Active devices</span>
                    </a>
                    <a href="{{ route('dashboard') }}#account-settings">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="8" r="4"/>
                            <path d="M4 21a8 8 0 0 1 16 0"/>
                        </svg>
                        <span>Settings</span>
                    </a>
                </nav>

                {{-- Desktop User Menu (exact bottom popover pattern from reference) --}}
                <div
                    class="cp-um"
                    x-data="{
                        open: false,
                        uName: @js($currentUser?->name ?? ''),
                        uAvatar: @js($userAvatarUrl),
                        uInitials: @js($currentUser?->initials() ?? '')
                    }"
                    @click.outside="open = false"
                    @keydown.escape.window="open = false"
                    @profile-updated.window="
                        if ($event.detail?.name) uName = $event.detail.name;
                        uAvatar = $event.detail?.avatarUrl ?? null;
                        if ($event.detail?.initials) uInitials = $event.detail.initials;
                    "
                >
                    <div class="cp-pop" x-show="open" x-cloak role="menu">
                        <a href="{{ route('dashboard') }}#account-settings">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="8" r="4"/>
                                <path d="M4 21a8 8 0 0 1 16 0"/>
                            </svg>
                            <span>Profile &amp; Appearance</span>
                        </a>
                        <a href="{{ route('dashboard') }}#devices">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="5" y="11" width="14" height="9" rx="2"/>
                                <path d="M8 11V8a4 4 0 0 1 8 0v3"/>
                            </svg>
                            <span>Devices &amp; Security</span>
                        </a>
                        <a href="{{ route('dashboard') }}#notifications">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8M10 21h4"/>
                            </svg>
                            <span>Notifications</span>
                        </a>
                        <a href="{{ route('dashboard') }}#account-settings">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="4"/>
                                <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>
                            </svg>
                            <span>Appearance</span>
                        </a>
                        <form method="POST" action="{{ route('logout') }}" style="margin:0">
                            @csrf
                            <button type="submit" data-test="logout-button">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M9 21H5V3h4M16 17l5-5-5-5M21 12H9"/>
                                </svg>
                                <span>Sign out</span>
                            </button>
                        </form>
                    </div>

                    <button
                        type="button"
                        class="cp-ub"
                        aria-haspopup="true"
                        :aria-expanded="String(open)"
                        @click="open = !open"
                        data-test="sidebar-menu-button"
                    >
                        <span class="cp-av">
                            <template x-if="uAvatar">
                                <img :src="uAvatar" :alt="uName" class="h-full w-full object-cover">
                            </template>
                            <template x-if="!uAvatar">
                                <span x-text="uInitials">{{ $currentUser?->initials() }}</span>
                            </template>
                        </span>
                        <span style="flex:1;font-size:14px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" x-text="uName">{{ $currentUser?->name }}</span>
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="opacity:.65" aria-hidden="true">
                            <path d="m8 9 4-4 4 4M8 15l4 4 4-4"/>
                        </svg>
                    </button>
                </div>
            </aside>

            {{ $slot }}
        </div>

        <div
            class="cp-toast-wrap"
            x-data="{
                toasts: [],
                push(message) {
                    if (!message) return;
                    const id = Date.now() + Math.random();
                    this.toasts.push({ id, message });
                    setTimeout(() => { this.toasts = this.toasts.filter(t => t.id !== id); }, 2500);
                }
            }"
            x-on:pawhaven-toast.window="push($event.detail?.message ?? $event.detail)"
            role="status"
            aria-live="polite"
        >
            <template x-for="t in toasts" :key="t.id">
                <div class="cp-toast" x-text="t.message"></div>
            </template>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
        @include('partials.custom-cursor')
    </body>
</html>
@endif
