@extends('layouts.admin')

@section('title', 'Users & Staff Roles')

@section('content')
@php
    $roleLabels = [
        'admin' => 'Admin',
        'seller' => 'Marketplace Seller',
        'customer' => 'Customer',
    ];
    $hasFilters = request()->filled('search') || request()->filled('role');
@endphp

<main class="ph-main">
    <style>
        .usr-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; }
        @media(max-width:1000px) { .usr-stats { grid-template-columns: 1fr 1fr; } }
        @media(max-width:600px) { .usr-stats { grid-template-columns: 1fr; } }
        .usr-stat { padding: 18px 20px; }
        .usr-stat .k { font-size: 12px; letter-spacing: .06em; color: #5B6460; font-weight: 600; text-transform: uppercase; }
        .usr-stat .v { font-size: 30px; font-weight: 700; margin: 6px 0 2px; color: #101814; line-height: 1.15; }
        .usr-stat .d { font-size: 13px; color: #5B6460; }
        .usr-fb { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto; gap: 12px; align-items: end; padding: 18px 20px; }
        @media(max-width:860px) { .usr-fb { grid-template-columns: 1fr; } }
        .usr-av { width: 34px; height: 34px; border-radius: 50%; background: #E3F3E9; color: #14573A; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 13px; flex: none; }
        .usr-r { display: inline-flex; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
        .usr-r.admin { background: #FDECEA; color: #9B1C12; }
        .usr-r.staff { background: #EAF2FB; color: #173F7A; }
        .usr-r.seller { background: #F0E8FA; color: #5A2A97; }
        .usr-r.customer { background: #ECEEED; color: #46504A; }
        .usr-ra { display: flex; gap: 8px; justify-content: flex-end; align-items: center; }
        .usr-ra .inp { min-height: 40px; width: 170px; font-size: 13.5px; }
        .usr-ap { min-height: 40px; padding: 0 14px; border: 0; border-radius: 8px; background: #17603F; color: #fff; font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
        .usr-ap:hover:not(:disabled) { background: #12503A; }
        .usr-ap:disabled { background: #E3E7E4; color: #8A938E; cursor: not-allowed; }
        .usr-you { font-size: 12px; color: #5B6460; font-weight: 500; margin-left: 6px; }
    </style>

    {{-- Header --}}
    <header class="ph-header">
        <div class="ph-header-title">
            <div class="ph-crumb">Platform / Users &amp; Staff Roles</div>
            <h1 class="ph-h1">Users &amp; staff roles</h1>
            <div class="ph-sub">Manage platform administrators, independent marketplace sellers, and customer accounts.</div>
        </div>
        <a href="{{ route('admin.invitations.create') }}" class="ph-btn ph-btn-primary">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                <path d="M12 5v14M5 12h14"/>
            </svg>
            <span>Invite Staff or Seller</span>
        </a>
        <a href="{{ route('admin.invitations.index') }}" class="ph-btn ph-btn-secondary">View invitations</a>
    </header>

    {{-- PawHaven Role Architecture Separation Notice --}}
    <div class="ph-note">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" style="flex:none;margin-top:1px">
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 11v5M12 8h.01"/>
        </svg>
        <span>
            This directory lists platform-level accounts (<strong>Administrators</strong>, independent <strong>Marketplace Sellers</strong>, and <strong>Customers</strong>).
            Internal company employees (<strong>Shop Owners</strong>, <strong>Branch Managers</strong>, and <strong>Employee Sellers</strong>) are managed separately through Company &amp; Branch business assignments and Careers recruitment, not through platform role switching.
        </span>
    </div>

    {{-- Role Summary KPIs --}}
    <section class="usr-stats" aria-label="Role summary">
        <div class="card usr-stat">
            <div class="k">Administrators</div>
            <div class="v">{{ $adminCount }}</div>
            <div class="d">Platform management access</div>
        </div>
        <div class="card usr-stat">
            <div class="k">Shop staff</div>
            <div class="v">{{ $staffCount }}</div>
            <div class="d">Managed via branch business access</div>
        </div>
        <div class="card usr-stat">
            <div class="k">Marketplace sellers</div>
            <div class="v">{{ $sellerCount }}</div>
            <div class="d">Independent pet &amp; listing sellers</div>
        </div>
        <div class="card usr-stat">
            <div class="k">Customers</div>
            <div class="v">{{ $customerCount }}</div>
            <div class="d">Standard user accounts</div>
        </div>
    </section>

    {{-- Search & Filter --}}
    <form method="GET" action="{{ route('admin.users.index') }}" class="card usr-fb" role="search">
        <div class="f">
            <label for="usr-search">Search</label>
            <input
                id="usr-search"
                class="inp"
                type="search"
                name="search"
                value="{{ request('search') }}"
                placeholder="Name or email"
            >
        </div>

        <div class="f">
            <label for="usr-role">Role</label>
            <select id="usr-role" name="role" class="inp sel">
                <option value="">All platform roles</option>
                <option value="admin" @selected(request('role') === 'admin')>Admin</option>
                <option value="seller" @selected(request('role') === 'seller')>Marketplace Seller</option>
                <option value="customer" @selected(request('role') === 'customer')>Customer</option>
                @if(request('role') === 'staff')
                    <option value="staff" selected>Shop Staff (managed separately)</option>
                @endif
            </select>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="submit" class="ph-btn ph-btn-primary">Filter</button>
            @if($hasFilters)
                <a href="{{ route('admin.users.index') }}" class="ph-btn ph-btn-secondary">Reset</a>
            @endif
        </div>
    </form>

    {{-- Users Table Card --}}
    <section class="card" style="overflow:hidden">
        <div style="display:flex;align-items:center;justify-content:space-between;padding:16px 20px;border-bottom:1px solid #E3E7E4;flex-wrap:wrap;gap:8px">
            <h2 style="margin:0;font-size:16px;font-weight:700;color:#101814">
                Accounts
                <span style="font-weight:500;color:#5B6460;font-size:13px;margin-left:6px" aria-live="polite">
                    @if($users->total() > 0)
                        Showing {{ $users->firstItem() }}–{{ $users->lastItem() }} of {{ $users->total() }}
                    @else
                        0 accounts
                    @endif
                </span>
            </h2>
        </div>

        @if($users->isEmpty())
            <div class="ph-empty">
                <div style="font-weight:600;font-size:15px;color:#101814">No matching users</div>
                <div style="font-size:13px;color:#5B6460;margin-top:4px">
                    @if(request('role') === 'staff')
                        Internal employee accounts are excluded from platform role switching and managed via business branch access.
                    @else
                        Try a different search, or reset the filters.
                    @endif
                </div>
                @if($hasFilters)
                    <div style="margin-top:16px">
                        <a href="{{ route('admin.users.index') }}" class="ph-btn ph-btn-secondary">Reset filters</a>
                    </div>
                @endif
            </div>
        @else
            <div class="ph-table-wrap">
                <table class="ph-table" style="min-width:900px">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Email</th>
                            <th>Current role</th>
                            <th>Registered</th>
                            <th style="text-align:right">Role assignment</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $u)
                            @php
                                $currentRole = $u->role ?? 'customer';
                                $roleClass = in_array($currentRole, ['admin', 'staff', 'seller'], true) ? $currentRole : 'customer';
                                $roleLabel = $roleLabels[$currentRole] ?? ucfirst($currentRole);
                            @endphp
                            <tr>
                                <td>
                                    <div style="display:flex;align-items:center;gap:12px">
                                        <span class="usr-av">{{ strtoupper(substr($u->name, 0, 1)) }}</span>
                                        <div>
                                            <span style="font-weight:600;color:#101814">{{ $u->name }}</span>
                                            @if($u->id === auth()->id())
                                                <span class="usr-you">(You)</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td style="color:#46504A;font-size:13.5px">{{ $u->email }}</td>
                                <td>
                                    <span class="usr-r {{ $roleClass }}">{{ $roleLabel }}</span>
                                    @if($u->isSeller() && $u->isSuspended())
                                        <span class="usr-r admin" style="margin-left:4px" title="{{ $u->suspension_reason }}">Suspended</span>
                                    @endif
                                </td>
                                <td style="color:#46504A;white-space:nowrap;font-size:13.5px">{{ $u->created_at?->format('M d, Y') }}</td>
                                <td>
                                    <div class="usr-ra">
                                        @if($u->id === auth()->id())
                                            <span style="font-size:12.5px;color:#7B857F">Cannot change your own role</span>
                                        @else
                                            <form
                                                method="POST"
                                                action="{{ route('admin.users.update-role', $u) }}"
                                                class="usr-ra usr-role-form"
                                                style="margin:0"
                                                x-data="{ selected: '{{ $currentRole }}', original: '{{ $currentRole }}' }"
                                                data-user-name="{{ $u->name }}"
                                                data-original-role="{{ $currentRole }}"
                                            >
                                                @csrf
                                                @method('PATCH')
                                                <select
                                                    name="role"
                                                    x-model="selected"
                                                    class="inp sel"
                                                    aria-label="Role for {{ $u->name }}"
                                                >
                                                    <option value="customer" @selected($currentRole === 'customer')>Customer</option>
                                                    <option value="seller" @selected($currentRole === 'seller')>Marketplace Seller</option>
                                                    <option value="admin" @selected($currentRole === 'admin')>Admin</option>
                                                </select>
                                                <button
                                                    type="submit"
                                                    class="usr-ap"
                                                    :disabled="selected === original"
                                                    aria-label="Apply role change for {{ $u->name }}"
                                                >
                                                    Apply
                                                </button>
                                            </form>
                                            @if($u->isSeller() && \Illuminate\Support\Facades\Schema::hasColumn('users', 'suspended_at'))
                                                @if($u->isSuspended())
                                                    <form method="POST" action="{{ route('admin.users.reactivate', $u) }}" style="margin:0">
                                                        @csrf
                                                        <button type="submit" class="ph-btn ph-btn-secondary" style="min-height:40px;padding:0 12px;font-size:12.5px">
                                                            Reactivate
                                                        </button>
                                                    </form>
                                                @else
                                                    <form method="POST" action="{{ route('admin.users.suspend', $u) }}" style="margin:0;display:flex;gap:6px;align-items:center">
                                                        @csrf
                                                        <input type="text" name="reason" required placeholder="Suspension reason" aria-label="Suspension reason for {{ $u->name }}" class="inp" style="min-height:40px;width:150px;font-size:12.5px">
                                                        <button type="submit" class="ph-btn ph-btn-secondary" style="min-height:40px;padding:0 12px;font-size:12.5px;color:#9B1C12;border-color:#F7C7C3">
                                                            Suspend
                                                        </button>
                                                    </form>
                                                @endif
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($users->hasPages())
                <div style="border-top:1px solid #E3E7E4;padding:14px 20px">
                    {{ $users->links() }}
                </div>
            @endif
        @endif
    </section>

    {{-- Role Change Confirmation Modal --}}
    <dialog id="usr-confirm-dialog" class="ph-dialog" style="width:min(480px,92vw)" aria-labelledby="usr-confirm-title">
        <div style="padding:24px">
            <h2 id="usr-confirm-title" style="margin:0 0 6px;font-size:18px;font-weight:700;color:#101814">Confirm role change</h2>
            <p id="usr-confirm-message" style="margin:0 0 20px;font-size:14px;line-height:1.55;color:#46504A"></p>
            <div style="display:flex;gap:8px;justify-content:flex-end">
                <button type="button" id="usr-confirm-cancel" class="ph-btn ph-btn-secondary">Cancel</button>
                <button type="button" id="usr-confirm-accept" class="ph-btn ph-btn-primary">Change role</button>
            </div>
        </div>
    </dialog>
</main>

<script>
    (function () {
        var dialog = document.getElementById('usr-confirm-dialog');
        var msg = document.getElementById('usr-confirm-message');
        var cancelBtn = document.getElementById('usr-confirm-cancel');
        var acceptBtn = document.getElementById('usr-confirm-accept');
        if (!dialog || typeof dialog.showModal !== 'function') return;

        var labels = { admin: 'Admin', seller: 'Marketplace Seller', customer: 'Customer' };
        var pendingForm = null;

        document.addEventListener('submit', function (e) {
            var form = e.target.closest('.usr-role-form');
            if (!form || form.dataset.confirmed === '1') return;

            var select = form.querySelector('select[name="role"]');
            if (!select) return;
            var fromRole = form.getAttribute('data-original-role') || '';
            var toRole = select.value;
            if (toRole === fromRole) {
                e.preventDefault();
                return;
            }

            e.preventDefault();
            pendingForm = form;
            var userName = form.getAttribute('data-user-name') || 'this user';
            msg.textContent = 'Change ' + userName + ' from ' + (labels[fromRole] || fromRole) + ' to ' + (labels[toRole] || toRole) + '?'
                + (toRole === 'admin' ? ' Administrators have full platform management access.' : '');
            dialog.showModal();
            if (acceptBtn) acceptBtn.focus();
        });

        if (cancelBtn) {
            cancelBtn.addEventListener('click', function () {
                pendingForm = null;
                dialog.close();
            });
        }

        if (acceptBtn) {
            acceptBtn.addEventListener('click', function () {
                if (!pendingForm) {
                    dialog.close();
                    return;
                }
                pendingForm.dataset.confirmed = '1';
                pendingForm.submit();
            });
        }

        dialog.addEventListener('click', function (e) {
            if (e.target === dialog) {
                pendingForm = null;
                dialog.close();
            }
        });
    })();
</script>
@endsection
