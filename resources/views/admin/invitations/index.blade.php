@extends('layouts.admin')

@section('title', 'Staff & Seller Invitations')

@section('content')
<main class="ph-main">
    <style>
        .inv-stats { display: grid; grid-template-columns: repeat(5, 1fr); gap: 16px; }
        @media(max-width:1200px) { .inv-stats { grid-template-columns: repeat(3, 1fr); } }
        @media(max-width:700px) { .inv-stats { grid-template-columns: 1fr 1fr; } }
        @media(max-width:480px) { .inv-stats { grid-template-columns: 1fr; } }
        .inv-stat { padding: 18px 20px; }
        .inv-stat .k { font-size: 12px; letter-spacing: .06em; color: #5B6460; font-weight: 600; text-transform: uppercase; }
        .inv-stat .v { font-size: 30px; font-weight: 700; margin: 6px 0 2px; color: #101814; line-height: 1.15; }
        .inv-stat .d { font-size: 13px; color: #5B6460; }
        .inv-fb { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) minmax(0, 1fr) auto; gap: 12px; align-items: end; padding: 18px 20px; }
        @media(max-width:1000px) { .inv-fb { grid-template-columns: 1fr 1fr; } }
        @media(max-width:600px) { .inv-fb { grid-template-columns: 1fr; } }
    </style>

    {{-- Header --}}
    <header class="ph-header">
        <div class="ph-header-title">
            <div class="ph-crumb">Careers &amp; access / Exceptional invitations</div>
            <h1 class="ph-h1">Staff &amp; Seller Invitations</h1>
            <div class="ph-sub">Invite marketplace sellers and recover branch-manager access.</div>
        </div>
        <a href="{{ route('admin.invitations.create') }}" class="ph-btn ph-btn-primary">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                <path d="M12 5v14M5 12h14"/>
            </svg>
            <span>Issue New Invitation</span>
        </a>
    </header>

    {{-- Policy Notice --}}
    <div class="ph-note">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" style="flex:none;margin-top:1px">
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 11v5M12 8h.01"/>
        </svg>
        <span>Careers is the primary employee hiring path. Use direct invitations only for marketplace seller invitations or exceptional branch-manager recovery.</span>
    </div>

    @if($errors->any())
        <div style="padding:14px 16px;border-radius:10px;background:#FDECEA;border:1px solid #F7C7C3;color:#9B1C12;font-size:13px">
            <div style="font-weight:700;margin-bottom:4px">Please check the errors below:</div>
            <ul style="margin:0;padding-left:18px">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Summary KPIs --}}
    <section class="inv-stats" aria-label="Invitation summary">
        <div class="card inv-stat">
            <div class="k">Total issued</div>
            <div class="v">{{ $totalCount }}</div>
            <div class="d">All records</div>
        </div>
        <div class="card inv-stat">
            <div class="k">Pending valid</div>
            <div class="v">{{ $pendingCount }}</div>
            <div class="d">Awaiting candidate</div>
        </div>
        <div class="card inv-stat">
            <div class="k">Accepted</div>
            <div class="v">{{ $acceptedCount }}</div>
            <div class="d">Successfully onboarded</div>
        </div>
        <div class="card inv-stat">
            <div class="k">Seller invites</div>
            <div class="v">{{ $sellerCount }}</div>
            <div class="d">Marketplace vendors</div>
        </div>
        <div class="card inv-stat">
            <div class="k">Branch managers</div>
            <div class="v">{{ $managerCount }}</div>
            <div class="d">Branch store leaders</div>
        </div>
    </section>

    {{-- Filters --}}
    <form method="GET" action="{{ route('admin.invitations.index') }}" class="card inv-fb" role="search">
        <div class="f">
            <label for="inv-search">Search</label>
            <input
                id="inv-search"
                class="inp"
                type="search"
                name="search"
                value="{{ request('search') }}"
                placeholder="Candidate name or email"
            >
        </div>

        <div class="f">
            <label for="inv-role">Role</label>
            <select id="inv-role" name="role" class="inp sel">
                <option value="">All roles</option>
                <option value="seller" @selected(request('role') === 'seller')>Marketplace Seller</option>
                <option value="manager" @selected(in_array(request('role'), ['manager', 'branch_manager'], true))>Branch Manager</option>
            </select>
        </div>

        <div class="f">
            <label for="inv-status">Status</label>
            <select id="inv-status" name="status" class="inp sel">
                <option value="">All statuses</option>
                <option value="pending" @selected(request('status') === 'pending')>Pending</option>
                <option value="accepted" @selected(request('status') === 'accepted')>Accepted</option>
                <option value="expired" @selected(request('status') === 'expired')>Expired</option>
                <option value="revoked" @selected(request('status') === 'revoked')>Revoked</option>
            </select>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="submit" class="ph-btn ph-btn-primary">Filter</button>
            @if(request()->hasAny(['search', 'role', 'status']) && (request()->filled('search') || request()->filled('role') || request()->filled('status')))
                <a href="{{ route('admin.invitations.index') }}" class="ph-btn ph-btn-secondary">Reset</a>
            @endif
        </div>
    </form>

    {{-- Invitations Table Card --}}
    <section class="card" style="overflow:hidden">
        @php
            $hasFilters = request()->filled('search') || request()->filled('role') || request()->filled('status');
        @endphp

        @if($invitations->isEmpty())
            <div class="ph-empty">
                <div style="font-weight:600;font-size:16px;color:#101814">
                    {{ $hasFilters ? 'No matching invitations' : 'No invitations found' }}
                </div>
                <div style="font-size:13px;color:#5B6460;margin:4px 0 16px">
                    {{ $hasFilters ? 'Try a different search, or reset the filters.' : 'Issue a new invitation to onboard a marketplace seller or branch manager.' }}
                </div>
                @if($hasFilters)
                    <a href="{{ route('admin.invitations.index') }}" class="ph-btn ph-btn-secondary">Reset filters</a>
                @else
                    <a href="{{ route('admin.invitations.create') }}" class="ph-btn ph-btn-primary">+ Issue New Invitation</a>
                @endif
            </div>
        @else
            <div class="ph-table-wrap">
                <table class="ph-table" style="min-width:860px">
                    <thead>
                        <tr>
                            <th>Candidate</th>
                            <th>Role</th>
                            <th>Branch scope</th>
                            <th>Status</th>
                            <th>Issued</th>
                            <th>Expires / Timeline</th>
                            <th style="text-align:right"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($invitations as $inv)
                            @php
                                $status = $inv->status();
                                $statusClass = match($status) {
                                    'accepted' => 'ph-badge-success',
                                    'pending' => 'ph-badge-warning',
                                    'revoked' => 'ph-badge-danger',
                                    default => 'ph-badge-neutral',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <div style="display:flex;align-items:center;gap:10px">
                                        <div style="width:32px;height:32px;border-radius:50%;background:#E3F3E9;color:#14573A;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:12px;flex:none">
                                            {{ strtoupper(substr($inv->name ?: $inv->email, 0, 1)) }}
                                        </div>
                                        <div>
                                            <div style="font-weight:600;color:#101814">{{ $inv->name ?: 'Named upon registration' }}</div>
                                            <div style="font-size:12.5px;color:#5B6460">{{ $inv->email }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @if($inv->isSeller())
                                        <span class="ph-badge ph-badge-info">Marketplace Seller</span>
                                    @else
                                        <span class="ph-badge ph-badge-info">Branch Manager</span>
                                    @endif
                                </td>
                                <td>
                                    @if($inv->isBranchManager() && $inv->branch)
                                        <div style="font-weight:600;color:#101814">{{ $inv->branch->name }}</div>
                                        <div class="ph-mono" style="font-size:12px;color:#5B6460">{{ $inv->branch->code }}</div>
                                    @else
                                        <span style="color:#5B6460">All Marketplace</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="ph-badge {{ $statusClass }}">{{ ucfirst($status) }}</span>
                                </td>
                                <td style="white-space:nowrap;color:#46504A;font-size:13.5px">
                                    <div>{{ $inv->created_at?->format('d M Y') }}</div>
                                    <div style="font-size:12px;color:#5B6460">By {{ $inv->invitedBy?->name ?? 'System Admin' }}</div>
                                </td>
                                <td style="white-space:nowrap;font-size:13.5px;color:#46504A">
                                    @if($inv->isAccepted())
                                        <div>Accepted {{ $inv->accepted_at?->format('d M Y') }}</div>
                                        <div style="font-size:12px;color:#14573A">User #{{ $inv->accepted_user_id }}</div>
                                    @elseif($inv->isRevoked())
                                        <div>Revoked {{ $inv->revoked_at?->format('d M Y') }}</div>
                                    @elseif($inv->isExpired())
                                        <div style="color:#9B1C12;font-weight:600">Expired {{ $inv->expires_at?->format('d M Y') }}</div>
                                    @else
                                        <div style="font-weight:600;color:#101814">{{ $inv->expires_at?->format('d M Y') }}</div>
                                        <div style="font-size:12px;color:#5B6460">{{ $inv->expires_at?->diffForHumans(['parts' => 2]) }}</div>
                                    @endif
                                </td>
                                <td style="text-align:right;white-space:nowrap">
                                    @if($inv->isPending())
                                        <div style="display:inline-flex;align-items:center;gap:4px">
                                            <form method="POST" action="{{ route('admin.invitations.resend', $inv) }}" style="margin:0;display:inline">
                                                @csrf
                                                <button type="submit" class="ph-jb" title="Rotate token and dispatch fresh email">
                                                    Resend
                                                </button>
                                            </form>
                                            <form
                                                method="POST"
                                                action="{{ route('admin.invitations.revoke', $inv) }}"
                                                style="margin:0;display:inline"
                                                onsubmit="return confirm('Are you sure you want to revoke this invitation? The candidate will no longer be able to use the link.');"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="ph-rm" aria-label="Revoke invitation for {{ $inv->name ?: $inv->email }}">
                                                    Revoke
                                                </button>
                                            </form>
                                        </div>
                                    @elseif($inv->isExpired())
                                        <form method="POST" action="{{ route('admin.invitations.resend', $inv) }}" style="margin:0;display:inline">
                                            @csrf
                                            <button type="submit" class="ph-jb" title="Re-open and send fresh 72-hour invitation">
                                                Re-Invite
                                            </button>
                                        </form>
                                    @else
                                        <span style="color:#9CA3AF">&mdash;</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($invitations->hasPages())
                <div style="border-top:1px solid #E3E7E4;padding:14px 20px">
                    {{ $invitations->links() }}
                </div>
            @endif
        @endif
    </section>
</main>
@endsection
