@extends('layouts.admin')

@section('title', 'Activity & Audit Logs')

@section('content')
@php
    $actionOptions = collect([
        'brand.' => 'Brand & Cursor',
        'homepage.' => 'Website Customizer',
        'settings.' => 'Shop & Feature Settings',
        'branch.' => 'Branch Operations',
        'product.' => 'Products & Catalog',
        'inventory.' => 'Inventory Adjustments',
        'listing.' => 'Marketplace Listings & Moderation',
        'invitation.' => 'Invitations',
        'career.' => 'Careers & Recruitment',
        'order.' => 'Orders & Fulfilment',
        'payment.' => 'Payments & Refunds',
        'user.' => 'Users & Access',
    ]);
    $seenActions = $logs->pluck('action')->filter()->unique()->values();
    $selectedAction = (string) request('action', '');
@endphp

<main class="ph-main">
    <style>
        .audit-fb { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto; gap: 12px; align-items: end; padding: 18px 20px; }
        @media(max-width:860px) { .audit-fb { grid-template-columns: 1fr; } }
    </style>

    {{-- Header --}}
    <header class="ph-header">
        <div class="ph-header-title">
            <div class="ph-crumb">Careers &amp; access / Activity &amp; Audit Trail</div>
            <h1 class="ph-h1">Activity &amp; audit logs</h1>
            <div class="ph-sub">Security audit trail of administrative changes, settings updates, product edits and moderation decisions.</div>
        </div>
        <span class="ph-lock">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="5" y="11" width="14" height="9" rx="2"/>
                <path d="M8 11V8a4 4 0 0 1 8 0v3"/>
            </svg>
            Immutable record
        </span>
    </header>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="card audit-fb" role="search">
        <div class="f">
            <label for="audit-search">Search</label>
            <input
                id="audit-search"
                class="inp"
                type="search"
                name="search"
                value="{{ request('search') }}"
                placeholder="Action, description or IP address"
            >
        </div>

        <div class="f">
            <label for="audit-action">Action</label>
            <select id="audit-action" name="action" class="inp sel">
                <option value="">All actions</option>
                @if($selectedAction !== '' && ! $actionOptions->has($selectedAction) && ! $seenActions->contains($selectedAction))
                    <option value="{{ $selectedAction }}" selected>{{ $selectedAction }}</option>
                @endif
                <optgroup label="Categories">
                    @foreach($actionOptions as $prefix => $label)
                        <option value="{{ $prefix }}" @selected($selectedAction === $prefix)>{{ $label }} ({{ rtrim($prefix, '.') }})</option>
                    @endforeach
                </optgroup>
                @if($seenActions->isNotEmpty())
                    <optgroup label="Recent action keys">
                        @foreach($seenActions as $actionKey)
                            <option value="{{ $actionKey }}" @selected($selectedAction === $actionKey)>{{ $actionKey }}</option>
                        @endforeach
                    </optgroup>
                @endif
            </select>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="submit" class="ph-btn ph-btn-primary">Filter logs</button>
            @if(request()->filled('search') || request()->filled('action'))
                <a href="{{ route('admin.audit-logs.index') }}" class="ph-btn ph-btn-secondary">Reset</a>
            @endif
        </div>
    </form>

    {{-- Log Entries Card --}}
    <section class="card" style="overflow:hidden">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 20px;border-bottom:1px solid #E3E7E4;flex-wrap:wrap">
            <h2 style="margin:0;font-size:16px;font-weight:700;color:#101814">
                Log entries
                <span style="font-weight:500;color:#5B6460;font-size:13px;margin-left:6px" aria-live="polite">
                    @if($logs->total() > 0)
                        Showing {{ $logs->firstItem() }}–{{ $logs->lastItem() }} of {{ $logs->total() }}
                    @else
                        0 entries
                    @endif
                </span>
            </h2>
        </div>

        @if($logs->isEmpty())
            <div class="ph-empty">
                <div style="font-weight:600;font-size:15px;color:#101814">No matching log entries</div>
                <div style="font-size:13px;color:#5B6460;margin-top:4px">
                    @if(request()->filled('search') || request()->filled('action'))
                        Try a different search, or reset the filters.
                    @else
                        Administrative audit events will appear here automatically.
                    @endif
                </div>
                @if(request()->filled('search') || request()->filled('action'))
                    <div style="margin-top:16px">
                        <a href="{{ route('admin.audit-logs.index') }}" class="ph-btn ph-btn-secondary">Reset filters</a>
                    </div>
                @endif
            </div>
        @else
            <div class="ph-table-wrap">
                <table class="ph-table" style="min-width:940px">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>User</th>
                            <th>Action key</th>
                            <th>Description</th>
                            <th>IP address</th>
                            <th style="text-align:right"><span class="sr-only">Payload</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($logs as $log)
                            @php
                                $modalPayload = $log->payload ? [
                                    'timestamp' => $log->created_at?->format('Y-m-d H:i:s'),
                                    'user' => $log->user?->name ?? 'System',
                                    'action' => $log->action,
                                    'description' => $log->description,
                                    'ip_address' => $log->ip_address ?? '127.0.0.1',
                                    'payload' => $log->payload,
                                ] : null;
                            @endphp
                            <tr>
                                <td style="color:#46504A;white-space:nowrap;font-size:13.5px">
                                    {{ $log->created_at?->format('Y-m-d H:i:s') }}
                                </td>
                                <td style="white-space:nowrap">
                                    <div style="font-weight:600;color:#101814">{{ $log->user?->name ?? 'System' }}</div>
                                    @if($log->user?->email)
                                        <div style="font-size:12.5px;color:#5B6460">{{ $log->user->email }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="ph-ak ph-mono">{{ $log->action }}</span>
                                </td>
                                <td style="max-width:380px">
                                    {{ $log->description }}
                                </td>
                                <td class="ph-mono" style="white-space:nowrap;color:#46504A">
                                    {{ $log->ip_address ?? '127.0.0.1' }}
                                </td>
                                <td style="text-align:right;white-space:nowrap">
                                    @if($modalPayload !== null)
                                        <button
                                            type="button"
                                            class="ph-jb audit-view-json"
                                            data-payload="{{ e(json_encode($modalPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) }}"
                                            aria-label="View JSON payload for {{ $log->action }} at {{ $log->created_at?->format('Y-m-d H:i:s') }}"
                                        >
                                            View JSON
                                        </button>
                                    @else
                                        <span style="color:#9CA3AF;font-size:12px">&mdash;</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($logs->hasPages())
                <div style="border-top:1px solid #E3E7E4;padding:14px 20px">
                    {{ $logs->links() }}
                </div>
            @endif
        @endif
    </section>

    {{-- Payload Inspection Modal --}}
    <dialog id="audit-payload-dialog" class="ph-dialog" aria-labelledby="audit-dialog-title">
        <div style="display:flex;align-items:center;padding:16px 20px;border-bottom:1px solid #E3E7E4;gap:8px">
            <h2 id="audit-dialog-title" style="margin:0;font-size:16px;font-weight:700;flex:1;color:#101814">Log payload</h2>
            <button type="button" id="audit-copy-btn" class="ph-btn ph-btn-secondary ph-btn-sm">Copy</button>
            <button type="button" id="audit-close-btn" class="ph-btn ph-btn-primary ph-btn-sm">Close</button>
        </div>
        <pre id="audit-dialog-json" tabindex="0"></pre>
    </dialog>
</main>

<script>
    (function () {
        var dialog = document.getElementById('audit-payload-dialog');
        var pre = document.getElementById('audit-dialog-json');
        var copyBtn = document.getElementById('audit-copy-btn');
        var closeBtn = document.getElementById('audit-close-btn');
        if (!dialog || !pre) return;

        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.audit-view-json');
            if (!btn) return;
            pre.textContent = btn.getAttribute('data-payload') || '{}';
            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', 'open');
            }
            if (closeBtn) closeBtn.focus();
        });

        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                if (typeof dialog.close === 'function') dialog.close();
                else dialog.removeAttribute('open');
            });
        }

        dialog.addEventListener('click', function (e) {
            if (e.target === dialog) {
                if (typeof dialog.close === 'function') dialog.close();
                else dialog.removeAttribute('open');
            }
        });

        if (copyBtn) {
            copyBtn.addEventListener('click', function () {
                var text = pre.textContent || '';
                var onDone = function () {
                    copyBtn.textContent = 'Copied';
                    setTimeout(function () { copyBtn.textContent = 'Copy'; }, 1500);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(onDone, function () { copyBtn.textContent = 'Press Ctrl+C'; });
                } else {
                    copyBtn.textContent = 'Press Ctrl+C';
                }
            });
        }
    })();
</script>
@endsection
