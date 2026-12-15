@props([
    'title' => null,
    'breadcrumbs' => null,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', $title ?? 'Admin Dashboard') — {{ \App\Facades\Settings::get('brand.name', 'PawHaven') }} Admin</title>

    @include('partials.favicon')
    @include('partials.custom-cursor-head')
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        body { margin: 0; font-family: Inter, system-ui, -apple-system, sans-serif; color: #1B2420; background: #F4F6F5; }
        :where(a:not([class*="text-"])) { color: #17603F; }
        a { text-decoration: none; }
        a:hover { text-decoration: underline; }
        .nav a { display: flex; align-items: center; gap: 11px; padding: 0 12px; min-height: 40px; border-radius: 8px; color: #C3D4CB; font-size: 13.5px; font-weight: 500; margin-bottom: 2px; position: relative; }
        .nav a svg { flex: none; color: #8FB09F; }
        .nav a:hover { background: rgba(255,255,255,.07); color: #fff; text-decoration: none; }
        .nav a:hover svg { color: #D5E3DB; }
        .nav a.on { background: rgba(255,255,255,.12); color: #fff; font-weight: 600; }
        .nav a.on svg { color: #4ADE80; }
        .nav a.on::before { content: ""; position: absolute; left: -12px; top: 8px; bottom: 8px; width: 3px; border-radius: 0 3px 3px 0; background: #4ADE80; }
        .grp { font-size: 10.5px; letter-spacing: .1em; text-transform: uppercase; color: #7E9E8D; margin: 18px 12px 6px; font-weight: 600; }
        .card { background: #fff; border: 1px solid #E3E7E4; border-radius: 10px; box-shadow: 0 1px 2px rgba(16,24,20,.04); }
        .kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; }
        .row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .top { display: grid; grid-template-columns: 1.2fr 1fr; gap: 16px; }
        .grp-btn { display: flex; align-items: center; gap: 11px; width: 100%; min-height: 42px; padding: 0 12px; border: 0; border-radius: 8px; background: transparent; color: #C3D4CB; font: inherit; font-size: 13.5px; font-weight: 600; cursor: pointer; margin-bottom: 2px; text-align: left; }
        .grp-btn svg:first-child { color: #8FB09F; }
        .grp-btn:hover { background: rgba(255,255,255,.07); color: #fff; }
        .grp-btn[aria-expanded="true"] { background: rgba(255,255,255,.07); color: #fff; }
        .grp-btn[aria-expanded="true"] svg:first-child { color: #4ADE80; }
        .sub { margin: 2px 0 8px 22px; padding-left: 10px; border-left: 1px solid rgba(255,255,255,.14); }
        .sub a { min-height: 36px; font-size: 13px; font-weight: 500; padding: 0 12px; }
        .sub a:hover { background: rgba(255,255,255,.07); }
        .shell { display: flex; min-height: 100vh; background: #F4F6F5; }
        .btn { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 0 18px; border-radius: 8px; font-size: 14px; font-weight: 600; box-sizing: border-box; text-decoration: none; cursor: pointer; }
        .btn:hover { text-decoration: none; opacity: .95; }
        @media(max-width:1000px) { .kpis { grid-template-columns: 1fr 1fr; } .row2, .top { grid-template-columns: 1fr; } }
        @media(max-width:1023px) {
            .side { position: fixed !important; left: 0; top: 0; bottom: 0; height: 100vh !important; transform: translateX(-100%); transition: transform .2s ease; }
            .side.is-open { transform: translateX(0); }
        }
        @media(max-width:760px) { .shell { flex-direction: column; } .kpis { grid-template-columns: 1fr; } }
        .sub[hidden] { display: none; }
        .chev { margin-left: auto; flex: none; transition: transform .18s ease; }
        .grp-btn[aria-expanded="true"] .chev { transform: rotate(180deg); }
        * { box-sizing: border-box; }

        /* Shared Design System Form, Table, Badge, Button & Dialog Styles */
        .f label, .lbl { display: block; font-size: 12px; font-weight: 600; color: #3B4540; margin-bottom: 6px; }
        .inp { width: 100%; min-height: 44px; padding: 0 12px; border: 1px solid #D3D9D5; border-radius: 8px; background: #fff; font: inherit; font-size: 14px; color: #101814; box-sizing: border-box; }
        textarea.inp { padding: 10px 12px; min-height: 96px; resize: vertical; line-height: 1.5; }
        .inp:focus, .hex:focus, .btn:focus-visible, .ph-btn:focus-visible, .ph-tab:focus-visible, .ph-jb:focus-visible, .ph-rm:focus-visible { outline: 2px solid #17603F; outline-offset: 2px; }
        .inp:focus, .hex:focus { outline-offset: 1px; border-color: #17603F; }
        .inp[aria-invalid="true"] { border-color: #B42318; }
        select.inp.sel, .sel { appearance: none; background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%235B6460' stroke-width='2' stroke-linecap='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E") no-repeat right 12px center; padding-right: 36px; }
        .err { color: #B42318; font-size: 12px; margin-top: 6px; min-height: 16px; }
        .hint { font-size: 12px; color: #5B6460; margin-top: 6px; }
        .chip { display: inline-flex; align-items: center; min-height: 36px; padding: 0 12px; border: 1px solid #D3D9D5; border-radius: 999px; background: #fff; font: inherit; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; }
        .chip:hover { background: #EEF5F0; border-color: #17603F; text-decoration: none; }
        .toast { position: fixed; right: 24px; top: 20px; background: #12392A; color: #fff; padding: 12px 16px; border-radius: 8px; font-size: 14px; font-weight: 600; opacity: 0; transform: translateY(-8px); transition: .2s; pointer-events: none; z-index: 100; }
        .toast.show { opacity: 1; transform: none; }

        .ph-main { flex: 1; min-width: 0; padding: 24px 32px 40px; display: flex; flex-direction: column; gap: 20px; }
        .ph-body-wrap > main:first-of-type:not(.ph-main):not([style*="padding"]),
        .ph-body-wrap > div:first-of-type:not(.ph-main):not([style*="padding"]) { padding: 24px 32px 40px; }
        @media(max-width:760px) {
            .ph-main { padding: 20px 16px 32px; }
            .ph-body-wrap > main:first-of-type:not(.ph-main):not([style*="padding"]),
            .ph-body-wrap > div:first-of-type:not(.ph-main):not([style*="padding"]) { padding: 20px 16px 32px; }
        }
        [x-cloak] { display: none !important; }
        .nav a:focus-visible, .grp-btn:focus-visible { outline: 2px solid #4ADE80; outline-offset: 2px; }
        .ph-header { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .ph-header-title { flex: 1; min-width: 260px; }
        .ph-crumb { font-size: 12px; color: #5B6460; }
        .ph-h1 { margin: 2px 0 0; font-size: 24px; font-weight: 700; letter-spacing: -.01em; color: #101814; }
        .ph-sub { font-size: 13px; color: #5B6460; margin-top: 2px; }

        .ph-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 44px; padding: 0 18px; border-radius: 8px; font: inherit; font-size: 14px; font-weight: 600; box-sizing: border-box; text-decoration: none; cursor: pointer; white-space: nowrap; transition: background .15s ease, border-color .15s ease; }
        .ph-btn:hover { text-decoration: none; }
        .ph-btn-primary { background: #17603F; color: #fff; border: 0; }
        .ph-btn-primary:hover { background: #12503A; color: #fff; }
        .ph-btn-secondary { background: #fff; border: 1px solid #D3D9D5; color: #1B2420; }
        .ph-btn-secondary:hover { background: #F4F6F5; }
        .ph-btn-sm { min-height: 36px; padding: 0 12px; font-size: 13px; }
        .ph-jb { display: inline-flex; align-items: center; min-height: 44px; padding: 0 10px; border: 0; background: transparent; color: #17603F; font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; border-radius: 8px; white-space: nowrap; text-decoration: none; }
        .ph-jb:hover { background: #EEF5F0; text-decoration: none; }
        .ph-rm { display: inline-flex; align-items: center; min-height: 44px; padding: 0 10px; border: 0; background: transparent; color: #9B1C12; font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; border-radius: 8px; white-space: nowrap; }
        .ph-rm:hover { background: #FDECEA; }

        .ph-badge { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
        .ph-badge-success { background: #E3F3E9; color: #14573A; }
        .ph-badge-warning { background: #FFF1DC; color: #8A4B06; }
        .ph-badge-danger { background: #FDECEA; color: #9B1C12; }
        .ph-badge-neutral { background: #ECEEED; color: #46504A; }
        .ph-badge-info { background: #E8EEF9; color: #1D4A94; }
        .ph-lock { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: #EAF2FB; color: #1D4A94; font-size: 12px; font-weight: 600; white-space: nowrap; }
        .ph-note { display: flex; gap: 10px; align-items: flex-start; padding: 12px 16px; border-radius: 10px; background: #EAF2FB; color: #1D4A94; font-size: 13px; line-height: 1.5; }
        .ph-mono { font-family: ui-monospace, Menlo, monospace; font-size: 12.5px; }
        .ph-ak { display: inline-flex; padding: 3px 9px; border-radius: 6px; background: #EEF1EF; color: #26302B; white-space: nowrap; }

        .ph-table-wrap { overflow-x: auto; }
        .ph-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .ph-table th { text-align: left; font-size: 11px; letter-spacing: .08em; text-transform: uppercase; color: #5B6460; font-weight: 600; padding: 12px 20px; background: #F4F6F5; border-bottom: 1px solid #E3E7E4; white-space: nowrap; }
        .ph-table td { padding: 14px 20px; border-bottom: 1px solid #EEF1EF; vertical-align: middle; color: #1B2420; }
        .ph-table tr:last-child td { border-bottom: 0; }
        .ph-table tbody tr:hover { background: #FAFBFA; }
        .ph-empty { padding: 56px 24px; text-align: center; }

        .ph-tabs { display: flex; gap: 4px; border-bottom: 1px solid #E3E7E4; flex-wrap: wrap; }
        .ph-tab { display: inline-flex; align-items: center; min-height: 44px; padding: 0 16px; border: 0; background: transparent; font: inherit; font-size: 14px; font-weight: 600; color: #5B6460; cursor: pointer; border-bottom: 2px solid transparent; margin-bottom: -1px; text-decoration: none; }
        .ph-tab:hover { color: #101814; text-decoration: none; }
        .ph-tab[aria-selected="true"] { color: #17603F; border-bottom-color: #17603F; }
        .ph-tab span { margin-left: 6px; font-weight: 500; font-size: 12px; background: #EEF1EF; border-radius: 999px; padding: 2px 8px; }

        dialog.ph-dialog { border: 0; border-radius: 12px; padding: 0; width: min(560px, 92vw); box-shadow: 0 20px 60px rgba(16,24,20,.3); margin: auto; }
        dialog.ph-dialog::backdrop { background: rgba(16,24,20,.45); }
        dialog.ph-dialog pre { margin: 0; padding: 18px 20px; background: #0F2A20; color: #D5E3DB; font-size: 13px; line-height: 1.6; overflow: auto; max-height: 55vh; font-family: ui-monospace, Menlo, monospace; }

        /* Accessible Toggle Switch (.ph-sw) */
        .ph-sw { position: relative; display: inline-flex; width: 44px; height: 24px; flex: none; cursor: pointer; }
        .ph-sw input { position: absolute; opacity: 0; width: 100%; height: 100%; margin: 0; cursor: pointer; z-index: 2; }
        .ph-sw i { position: relative; width: 44px; height: 24px; border-radius: 999px; background: #C4CCC7; transition: background .18s ease; display: block; }
        .ph-sw i::after { content: ""; position: absolute; left: 3px; top: 3px; width: 18px; height: 18px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(16,24,20,.2); transition: transform .18s ease; }
        .ph-sw input:checked + i { background: #17603F; }
        .ph-sw input:checked + i::after { transform: translateX(20px); }
        .ph-sw input:focus-visible + i { outline: 2px solid #17603F; outline-offset: 2px; }
    </style>
</head>
<body class="min-h-full font-sans antialiased text-[#1B2420] bg-[#F4F6F5]">

    {{-- Mobile Sidebar Backdrop --}}
    <div
        id="admin-sidebar-backdrop"
        hidden
        data-admin-sidebar-close
        class="fixed inset-0 z-40 bg-black/60 lg:hidden transition-opacity"
    ></div>

    <div class="shell">
        {{-- Administrative Sidebar --}}
        <aside
            id="admin-sidebar"
            class="side"
            style="width:260px;flex:none;background:#0F2A20;color:#fff;box-sizing:border-box;position:sticky;top:0;height:100vh;display:flex;flex-direction:column;z-index:50"
        >
            {{-- Brand Bar --}}
            <div style="display:flex;align-items:center;justify-content:space-between;padding:18px 20px;border-bottom:1px solid rgba(255,255,255,.1)">
                <a href="{{ route('admin.dashboard') }}" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:#fff">
                    <div style="width:34px;height:34px;border-radius:8px;background:#fff;color:#0F2A20;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:16px;flex-shrink:0">
                        {{ strtoupper(substr(\App\Facades\Settings::get('brand.name', 'PawHaven'), 0, 1)) }}
                    </div>
                    <div>
                        <div style="font-weight:700;font-size:15px;letter-spacing:-.01em;color:#fff;line-height:1.2">{{ \App\Facades\Settings::get('brand.name', 'PawHaven') }}</div>
                        <div style="font-size:11px;letter-spacing:.08em;color:#9DB8AA;line-height:1.2">ADMIN PORTAL</div>
                    </div>
                </a>
                <button
                    type="button"
                    data-admin-sidebar-close
                    class="lg:hidden"
                    style="border:0;background:transparent;color:#C3D4CB;cursor:pointer;padding:4px"
                    aria-label="Close sidebar"
                >
                    <svg style="width:20px;height:20px" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            {{-- Global Search & Notification Trigger (Desktop Sidebar) --}}
            <div style="padding:12px 12px 2px;display:flex;align-items:center;gap:6px">
                <button
                    type="button"
                    data-global-search-open
                    aria-label="Open global search (Ctrl+K)"
                    style="flex:1;min-width:0;min-height:38px;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:0 11px;border-radius:8px;border:1px solid rgba(255,255,255,.14);background:rgba(255,255,255,.07);color:#D5E3DB;font:inherit;font-size:13px;font-weight:500;cursor:pointer"
                >
                    <span style="display:flex;align-items:center;gap:8px;min-width:0">
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="7"/>
                            <path d="m20 20-3.5-3.5"/>
                        </svg>
                        <span>Quick search…</span>
                    </span>
                    <kbd style="font-family:inherit;font-size:10.5px;font-weight:600;padding:1px 6px;border-radius:5px;background:rgba(255,255,255,.12);color:#C3D4CB">Ctrl+K</kbd>
                </button>
                <x-notification-bell variant="dark" align="left" />
            </div>

            {{-- Scrollable Navigation --}}
            <nav class="nav" style="flex:1;overflow-y:auto;padding:12px">
                @include('layouts.admin.nav')
            </nav>

            {{-- Logged In User Footer --}}
            <div style="display:flex;align-items:center;gap:10px;padding:14px 16px;border-top:1px solid rgba(255,255,255,.1);background:rgba(0,0,0,.14)">
                <div style="width:34px;height:34px;border-radius:50%;background:#1F6B4A;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:13px;color:#fff;flex-shrink:0">
                    {{ strtoupper(substr(auth()->user()->name ?? 'P', 0, 1)) }}
                </div>
                <div style="flex:1;min-width:0">
                    <div style="font-size:13px;font-weight:600;color:#fff;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ auth()->user()->name ?? 'PawHaven Admin' }}</div>
                    <div style="font-size:11px;color:#9DB8AA;letter-spacing:.06em">{{ strtoupper(auth()->user()->role ?? 'ADMINISTRATOR') }}</div>
                </div>
                <form method="POST" action="{{ route('logout') }}" style="margin:0;flex-shrink:0">
                    @csrf
                    <button
                        type="submit"
                        aria-label="Sign out"
                        title="Sign out"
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
        <div style="flex:1;min-width:0;display:flex;flex-direction:column">
            {{-- Mobile & Tablet Top Header --}}
            <div class="lg:hidden flex items-center justify-between px-4 py-3 bg-[#0F2A20] text-white border-b border-white/10">
                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2" style="color:#fff;text-decoration:none">
                    <div style="width:28px;height:28px;border-radius:6px;background:#fff;color:#0F2A20;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px">
                        {{ strtoupper(substr(\App\Facades\Settings::get('brand.name', 'PawHaven'), 0, 1)) }}
                    </div>
                    <span class="font-bold text-sm" style="color:#fff">{{ \App\Facades\Settings::get('brand.name', 'PawHaven') }}</span>
                </a>
                <div class="flex items-center gap-1.5">
                    <x-notification-bell variant="dark" align="right" />
                    <button
                        type="button"
                        data-global-search-open
                        class="p-2 rounded-lg text-white/85 hover:text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-[#4ADE80]"
                        aria-label="Open global search"
                    >
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="7"/>
                            <path d="m20 20-3.5-3.5"/>
                        </svg>
                    </button>
                    <button type="button" data-admin-sidebar-toggle aria-expanded="false" aria-controls="admin-sidebar" class="p-1.5 rounded-lg text-white/80 hover:text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-[#4ADE80]" aria-label="Toggle navigation">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
                </div>
            </div>

            @if(View::hasSection('use_layout_header'))
                {{-- Optional Top Application Header (opt-in only for views without a page-level <h1>) --}}
                <header class="h-16 bg-white border-b border-[#E3E7E4] flex items-center justify-between px-4 sm:px-8 shrink-0">
                    <div class="flex items-center gap-4">
                        <div>
                            @if (isset($breadcrumbs) || View::hasSection('breadcrumbs'))
                                <div class="text-[11px] font-semibold uppercase tracking-wider text-[#5B6460]">
                                    {{ $breadcrumbs ?? '' }}@yield('breadcrumbs')
                                </div>
                            @endif
                            <h1 class="text-base sm:text-lg font-bold tracking-tight text-[#101814]">@yield('title', $title ?? 'Admin Dashboard')</h1>
                        </div>
                    </div>
                </header>
            @endif

            {{-- Flash Alerts --}}
            @if (session('success'))
                <div style="padding:16px 32px 0">
                    <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-xs sm:text-sm font-medium text-emerald-900 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>{{ session('success') }}</span>
                        </div>
                    </div>
                </div>
            @endif

            @if (session('error'))
                <div style="padding:16px 32px 0">
                    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-xs sm:text-sm font-medium text-rose-900 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>{{ session('error') }}</span>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Main Page Body --}}
            <div class="ph-body-wrap" style="flex:1">
                {!! $slot ?? '' !!}
                @yield('content')
            </div>
        </div>
    </div>

    {{-- Interactive Sidebar & Mobile Drawer JS --}}
    <script>
        (function () {
            var sidebar = document.getElementById('admin-sidebar');
            var backdrop = document.getElementById('admin-sidebar-backdrop');
            function setSidebar(open) {
                if (!sidebar || !backdrop) return;
                sidebar.classList.toggle('is-open', open);
                backdrop.hidden = !open;
                document.querySelectorAll('[data-admin-sidebar-toggle]').forEach(function (btn) {
                    btn.setAttribute('aria-expanded', String(open));
                });
            }
            document.addEventListener('click', function (e) {
                if (e.target.closest('[data-admin-sidebar-toggle]')) {
                    setSidebar(!(sidebar && sidebar.classList.contains('is-open')));
                    return;
                }
                if (e.target.closest('[data-admin-sidebar-close]')) {
                    setSidebar(false);
                    return;
                }
                var btn = e.target.closest('.grp-btn');
                if (!btn) return;
                e.preventDefault();
                var isOpen = btn.getAttribute('aria-expanded') === 'true';
                var group = btn.dataset.group;

                // Close all groups (one section open at a time)
                document.querySelectorAll('.grp-btn').forEach(function (b) {
                    b.setAttribute('aria-expanded', 'false');
                    var sub = document.getElementById('sub-' + b.dataset.group);
                    if (sub) {
                        sub.hidden = true;
                    }
                });

                // Open clicked section if it wasn't open
                if (!isOpen) {
                    btn.setAttribute('aria-expanded', 'true');
                    var currentSub = document.getElementById('sub-' + group);
                    if (currentSub) {
                        currentSub.hidden = false;
                    }
                }
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    setSidebar(false);
                }
            });
        })();
    </script>

    @include('layouts.admin.global-search')
    @include('partials.custom-cursor')
</body>
</html>
