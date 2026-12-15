@extends('layouts.admin')

@section('title', 'Issue Onboarding Invitation')

@section('content')
<main
    class="ph-main"
    x-data="{
        role: '{{ old('role', $canInviteEmployees ? 'manager' : 'seller') }}',
        name: '{{ old('name') }}',
        email: '{{ old('email') }}',
        branchId: '{{ old('branch_id') }}',
        branches: {{ Js::from($branches) }},
        get selectedBranchName() {
            const found = this.branches.find(b => String(b.id) === String(this.branchId));
            return found ? found.name + ' (' + found.code + ')' : 'None selected';
        }
    }"
>
    <div style="max-width:780px;width:100%;display:flex;flex-direction:column;gap:20px">
        {{-- Header --}}
        <header class="ph-header">
            <div class="ph-header-title">
                <div class="ph-crumb">
                    <a href="{{ route('admin.invitations.index') }}" style="color:#17603F;font-weight:600">Staff &amp; Seller Invitations</a>
                    <span> / Issue Official Invitation</span>
                </div>
                <h1 class="ph-h1">Issue Exceptional Invitation</h1>
                <div class="ph-sub">
                    @if($canInviteEmployees)
                        Invite a Branch Manager to the company branch you select. Employee Seller assignments are managed separately by the Shop Owner.
                    @else
                        Invite an independent Marketplace Seller. This does not create an employee account.
                    @endif
                </div>
            </div>
            <a href="{{ route('admin.invitations.index') }}" class="ph-btn ph-btn-secondary">
                &larr; Back to list
            </a>
        </header>

        <div class="ph-note">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" style="flex:none;margin-top:1px">
                <circle cx="12" cy="12" r="9"/>
                <path d="M12 11v5M12 8h.01"/>
            </svg>
            <span>Use Careers for ordinary employee recruitment. This invitation form is retained for marketplace sellers and exceptional branch-manager recovery.</span>
        </div>

        @if($errors->any())
            <div style="padding:14px 16px;border-radius:10px;background:#FDECEA;border:1px solid #F7C7C3;color:#9B1C12;font-size:13px" role="alert">
                <div style="font-weight:700;margin-bottom:4px">Please correct the issues below:</div>
                <ul style="margin:0;padding-left:18px">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.invitations.store') }}" class="card" style="padding:24px;display:flex;flex-direction:column;gap:22px">
            @csrf

            {{-- Step 1: Role Selection --}}
            <div>
                <div class="lbl" style="text-transform:uppercase;letter-spacing:.06em;margin-bottom:10px">1. Select onboarding role</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
                    @if($canInviteMarketplaceSellers)
                        <label
                            style="display:flex;flex-direction:column;padding:16px;border-radius:10px;border:1.5px solid;cursor:pointer;transition:border-color .15s,background .15s"
                            :style="role === 'seller' ? 'border-color:#17603F;background:#F4F9F6' : 'border-color:#E3E7E4;background:#fff'"
                        >
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px">
                                <span style="font-size:14px;font-weight:700;color:#101814">Marketplace Seller</span>
                                <input type="radio" name="role" value="seller" x-model="role" style="accent-color:#17603F;width:16px;height:16px" />
                            </div>
                            <span style="font-size:12.5px;color:#5B6460;margin-top:6px;line-height:1.5">
                                Authorized to list pets, manage seller requests, and sell approved marketplace goods platform-wide.
                            </span>
                        </label>
                    @endif

                    @if($canInviteEmployees)
                        <label
                            style="display:flex;flex-direction:column;padding:16px;border-radius:10px;border:1.5px solid;cursor:pointer;transition:border-color .15s,background .15s"
                            :style="role === 'manager' ? 'border-color:#17603F;background:#F4F9F6' : 'border-color:#E3E7E4;background:#fff'"
                        >
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px">
                                <span style="font-size:14px;font-weight:700;color:#101814">Branch Manager</span>
                                <input type="radio" name="role" value="manager" x-model="role" style="accent-color:#17603F;width:16px;height:16px" />
                            </div>
                            <span style="font-size:12.5px;color:#5B6460;margin-top:6px;line-height:1.5">
                                Staff authority is limited to the assigned branch. The manager monitors branch operations without catalog quantity edits.
                            </span>
                        </label>
                    @endif
                </div>
            </div>

            {{-- Step 2: Branch Assignment --}}
            @if($canInviteEmployees)
                <div x-show="role === 'manager'" x-cloak style="padding:16px;border-radius:10px;background:#EAF2FB;border:1px solid #D2E2F7">
                    <label for="branch_id" class="lbl" style="text-transform:uppercase;letter-spacing:.06em;color:#1D4A94">
                        2. Assigned Operational Branch <span style="color:#B42318">*</span>
                    </label>
                    <select
                        id="branch_id"
                        name="branch_id"
                        x-model="branchId"
                        class="inp sel"
                        :required="role === 'manager'"
                    >
                        <option value="">-- Choose an Active Branch --</option>
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }} ({{ $b->code }}) &mdash; {{ $b->city ?? 'Central' }}</option>
                        @endforeach
                    </select>
                    <div class="hint" style="color:#1D4A94">
                        The recipient cannot change their assigned branch during registration. All operational access is bound to this branch.
                    </div>
                </div>
            @endif

            {{-- Step 3: Candidate Details --}}
            <div style="border-top:1px solid #E3E7E4;padding-top:18px">
                <div class="lbl" style="text-transform:uppercase;letter-spacing:.06em;margin-bottom:12px">3. Candidate details</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px">
                    <div class="f">
                        <label for="candidate_name">Full name <span style="font-weight:400;color:#5B6460">(Optional)</span></label>
                        <input
                            type="text"
                            id="candidate_name"
                            name="name"
                            x-model="name"
                            placeholder="e.g. Eleanor Vance"
                            class="inp"
                            autocomplete="off"
                        >
                    </div>
                    <div class="f">
                        <label for="candidate_email">Email <span style="color:#B42318" aria-hidden="true">*</span></label>
                        <input
                            type="email"
                            id="candidate_email"
                            name="email"
                            x-model="email"
                            required
                            placeholder="candidate@example.com"
                            class="inp"
                            autocomplete="off"
                            @error('email') aria-invalid="true" @enderror
                        >
                    </div>
                </div>
            </div>

            {{-- Pre-flight Summary --}}
            <div style="padding:14px 16px;border-radius:10px;background:#F4F6F5;border:1px solid #E3E7E4;font-size:13px">
                <div style="font-weight:700;color:#101814;margin-bottom:8px">Invitation summary</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:8px;color:#5B6460">
                    <div>Recipient: <strong style="color:#101814" x-text="email ? email : '(Enter email above)'"></strong></div>
                    <div>Position: <strong style="color:#17603F" x-text="role === 'seller' ? 'Marketplace Seller' : 'Branch Manager'"></strong></div>
                    <div x-show="role === 'manager'">Branch: <strong style="color:#101814" x-text="selectedBranchName"></strong></div>
                    <div>Validity: <strong style="color:#101814">72 hours from dispatch</strong></div>
                </div>
            </div>

            {{-- Actions --}}
            <div style="display:flex;align-items:center;justify-content:flex-end;gap:10px;border-top:1px solid #E3E7E4;padding-top:16px">
                <a href="{{ route('admin.invitations.index') }}" class="ph-btn ph-btn-secondary">Cancel</a>
                <button type="submit" class="ph-btn ph-btn-primary">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="2" y="4" width="20" height="16" rx="2"/>
                        <path d="m22 7-10 6L2 7"/>
                    </svg>
                    <span>Send Official Invitation Email</span>
                </button>
            </div>
        </form>
    </div>
</main>
@endsection
