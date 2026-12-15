@extends('layouts.admin')

@section('title', 'Feature Flags & Modular Architecture')

@section('content')
@php
    $savedMultiStaff = filter_var($settings['features.multi_staff_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $savedMultiBranch = filter_var($settings['features.multi_branch_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $savedEmployeeSeller = filter_var($settings['features.employee_seller_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
    $savedMarketplaceSeller = filter_var($settings['features.marketplace_seller_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
    $savedOnlineCustomer = filter_var($settings['features.online_customer_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
    $savedOfflineCustomer = filter_var($settings['features.offline_customer_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);

    $initialStaff = old('multi_staff_enabled') !== null ? old('multi_staff_enabled') == '1' : $savedMultiStaff;
    $initialBranch = old('multi_branch_enabled') !== null ? old('multi_branch_enabled') == '1' : $savedMultiBranch;
    $initialEmployeeSeller = old('employee_seller_enabled') !== null ? old('employee_seller_enabled') == '1' : $savedEmployeeSeller;
    $initialMarketplaceSeller = old('marketplace_seller_enabled') !== null ? old('marketplace_seller_enabled') == '1' : $savedMarketplaceSeller;
    $initialOnlineCustomer = old('online_customer_enabled') !== null ? old('online_customer_enabled') == '1' : $savedOnlineCustomer;
    $initialOfflineCustomer = old('offline_customer_enabled') !== null ? old('offline_customer_enabled') == '1' : $savedOfflineCustomer;
@endphp

<main
    class="ph-main"
    x-data="{
        submitting: false,
        savedStaff: {{ $savedMultiStaff ? 'true' : 'false' }},
        savedBranch: {{ $savedMultiBranch ? 'true' : 'false' }},
        savedEmployeeSeller: {{ $savedEmployeeSeller ? 'true' : 'false' }},
        savedMarketplaceSeller: {{ $savedMarketplaceSeller ? 'true' : 'false' }},
        savedOnlineCustomer: {{ $savedOnlineCustomer ? 'true' : 'false' }},
        savedOfflineCustomer: {{ $savedOfflineCustomer ? 'true' : 'false' }},
        staff: {{ $initialStaff ? 'true' : 'false' }},
        branch: {{ $initialBranch ? 'true' : 'false' }},
        employeeSeller: {{ $initialEmployeeSeller ? 'true' : 'false' }},
        marketplaceSeller: {{ $initialMarketplaceSeller ? 'true' : 'false' }},
        onlineCustomer: {{ $initialOnlineCustomer ? 'true' : 'false' }},
        offlineCustomer: {{ $initialOfflineCustomer ? 'true' : 'false' }},
        get dirty() {
            return this.staff !== this.savedStaff
                || this.branch !== this.savedBranch
                || this.employeeSeller !== this.savedEmployeeSeller
                || this.marketplaceSeller !== this.savedMarketplaceSeller
                || this.onlineCustomer !== this.savedOnlineCustomer
                || this.offlineCustomer !== this.savedOfflineCustomer;
        },
        discard() {
            this.staff = this.savedStaff;
            this.branch = this.savedBranch;
            this.employeeSeller = this.savedEmployeeSeller;
            this.marketplaceSeller = this.savedMarketplaceSeller;
            this.onlineCustomer = this.savedOnlineCustomer;
            this.offlineCustomer = this.savedOfflineCustomer;
        }
    }"
    @beforeunload.window="if (dirty && !submitting) { $event.preventDefault(); $event.returnValue = ''; }"
>
    <style>
        .fl-card { display: flex; align-items: flex-start; gap: 16px; padding: 20px; border: 1px solid #E3E7E4; border-radius: 10px; background: #fff; transition: border-color .15s, background-color .15s; }
        .fl-card + .fl-card { margin-top: 12px; }
        .fl-card.is-on { border-color: #9BCFB0; background: #F6FBF8; }
        .fl-card h3 { margin: 0; font-size: 15px; font-weight: 700; color: #101814; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .fl-card p { margin: 6px 0 0; font-size: 13.5px; line-height: 1.55; color: #46504A; max-width: 640px; }
        .fl-bar { position: sticky; bottom: 12px; display: flex; align-items: center; gap: 12px; justify-content: flex-end; padding: 14px 20px; background: rgba(255,255,255,.95); backdrop-filter: blur(6px); border: 1px solid #E3E7E4; border-radius: 10px; box-shadow: 0 -2px 12px rgba(16,24,20,.06); flex-wrap: wrap; }
        .fl-branch-grid { display: grid; grid-template-columns: minmax(280px, 1fr) minmax(0, 2fr); gap: 20px; align-items: start; }
        @media(max-width:960px) { .fl-branch-grid { grid-template-columns: 1fr; } }
    </style>

    {{-- Header --}}
    <header class="ph-header">
        <div class="ph-header-title">
            <div class="ph-crumb">Platform / Feature Flags</div>
            <h1 class="ph-h1">Feature flags</h1>
            <div class="ph-sub">Configure optional platform capabilities and modular architecture.</div>
        </div>
    </header>

    {{-- Business Model Independence Notice --}}
    <div class="ph-note" style="max-width:880px">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" style="flex:none;margin-top:1px">
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 11v5M12 8h.01"/>
        </svg>
        <span>In line with PawHaven's business model, multi-staff and multi-branch are independent options and both remain optional. Turning one on never requires the other.</span>
    </div>

    @if($errors->any())
        <div style="max-width:880px;padding:14px 16px;border-radius:10px;background:#FDECEA;border:1px solid #F7C7C3;color:#9B1C12;font-size:13px" role="alert">
            <div style="font-weight:700;margin-bottom:4px">Please check the errors below:</div>
            <ul style="margin:0;padding-left:18px">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Feature Flags Form --}}
    <form
        method="POST"
        action="{{ route('admin.settings.features.update') }}"
        style="max-width:880px;width:100%;display:flex;flex-direction:column;gap:20px"
        @submit="if (submitting) { $event.preventDefault(); return; } submitting = true;"
    >
        @csrf
        @method('PUT')

        <section class="card" style="padding:24px">
            <h2 style="margin:0;font-size:16px;font-weight:700;color:#101814">Company operational flags</h2>
            <p style="margin:2px 0 18px;font-size:13px;color:#5B6460">Changes apply across your company after you save.</p>

            {{-- Multi-Staff Flag --}}
            <div class="fl-card" :class="{ 'is-on': staff }">
                <input type="hidden" name="multi_staff_enabled" value="0">
                <label class="ph-sw" style="margin-top:2px" for="multi_staff_enabled">
                    <input
                        type="checkbox"
                        role="switch"
                        name="multi_staff_enabled"
                        id="multi_staff_enabled"
                        value="1"
                        x-model="staff"
                        @checked($initialStaff)
                    >
                    <i aria-hidden="true"></i>
                </label>
                <div style="flex:1;min-width:0">
                    <h3>
                        <label for="multi_staff_enabled" style="cursor:pointer">Enable multi-staff account management</label>
                        <span
                            class="ph-badge"
                            :class="staff ? 'ph-badge-success' : 'ph-badge-neutral'"
                            x-text="staff !== savedStaff ? (staff ? 'Enabled (unsaved)' : 'Disabled (unsaved)') : (staff ? 'Enabled' : 'Disabled')"
                        >{{ $savedMultiStaff ? 'Enabled' : 'Disabled' }}</span>
                    </h3>
                    <p>
                        Allows designating multiple shop employees with staff permissions to fulfill orders and update product inventory without granting full administrator rights.
                    </p>
                </div>
            </div>

            {{-- Multi-Branch Flag --}}
            <div class="fl-card" :class="{ 'is-on': branch }">
                <input type="hidden" name="multi_branch_enabled" value="0">
                <label class="ph-sw" style="margin-top:2px" for="multi_branch_enabled">
                    <input
                        type="checkbox"
                        role="switch"
                        name="multi_branch_enabled"
                        id="multi_branch_enabled"
                        value="1"
                        x-model="branch"
                        @checked($initialBranch)
                    >
                    <i aria-hidden="true"></i>
                </label>
                <div style="flex:1;min-width:0">
                    <h3>
                        <label for="multi_branch_enabled" style="cursor:pointer">Enable multi-branch physical fulfillment</label>
                        <span
                            class="ph-badge"
                            :class="branch ? 'ph-badge-success' : 'ph-badge-neutral'"
                            x-text="branch !== savedBranch ? (branch ? 'Enabled (unsaved)' : 'Disabled (unsaved)') : (branch ? 'Enabled' : 'Disabled')"
                        >{{ $savedMultiBranch ? 'Enabled' : 'Disabled' }}</span>
                    </h3>
                    <p>
                        Allows defining multiple physical store branches and dispatch warehouses. This is an independent feature and is not required for multi-staff operation.
                    </p>
                </div>
            </div>
        </section>

        {{-- Seller Channels (Independent) --}}
        <section class="card" style="padding:24px">
            <h2 style="margin:0;font-size:16px;font-weight:700;color:#101814">Seller channels (independent)</h2>
            <p style="margin:2px 0 18px;font-size:13px;color:#5B6460">Control Employee Seller and Marketplace Seller availability independently. Disabling a channel never deletes existing accounts, listings, or sales history.</p>

            <div class="fl-card" :class="{ 'is-on': employeeSeller }">
                <input type="hidden" name="employee_seller_enabled" value="0">
                <label class="ph-sw" style="margin-top:2px" for="employee_seller_enabled">
                    <input
                        type="checkbox"
                        role="switch"
                        name="employee_seller_enabled"
                        id="employee_seller_enabled"
                        value="1"
                        x-model="employeeSeller"
                        @checked($initialEmployeeSeller)
                    >
                    <i aria-hidden="true"></i>
                </label>
                <div style="flex:1;min-width:0">
                    <h3>
                        <label for="employee_seller_enabled" style="cursor:pointer">Enable Employee Sellers (POS desk)</label>
                        <span
                            class="ph-badge"
                            :class="employeeSeller ? 'ph-badge-success' : 'ph-badge-neutral'"
                            x-text="employeeSeller !== savedEmployeeSeller ? (employeeSeller ? 'Enabled (unsaved)' : 'Disabled (unsaved)') : (employeeSeller ? 'Enabled' : 'Disabled')"
                        >{{ $savedEmployeeSeller ? 'Enabled' : 'Disabled' }}</span>
                    </h3>
                    <p>Allows branch-assigned staff sellers to operate the in-store Point of Sale desk.</p>
                </div>
            </div>

            <div class="fl-card" :class="{ 'is-on': marketplaceSeller }">
                <input type="hidden" name="marketplace_seller_enabled" value="0">
                <label class="ph-sw" style="margin-top:2px" for="marketplace_seller_enabled">
                    <input
                        type="checkbox"
                        role="switch"
                        name="marketplace_seller_enabled"
                        id="marketplace_seller_enabled"
                        value="1"
                        x-model="marketplaceSeller"
                        @checked($initialMarketplaceSeller)
                    >
                    <i aria-hidden="true"></i>
                </label>
                <div style="flex:1;min-width:0">
                    <h3>
                        <label for="marketplace_seller_enabled" style="cursor:pointer">Enable Marketplace Sellers</label>
                        <span
                            class="ph-badge"
                            :class="marketplaceSeller ? 'ph-badge-success' : 'ph-badge-neutral'"
                            x-text="marketplaceSeller !== savedMarketplaceSeller ? (marketplaceSeller ? 'Enabled (unsaved)' : 'Disabled (unsaved)') : (marketplaceSeller ? 'Enabled' : 'Disabled')"
                        >{{ $savedMarketplaceSeller ? 'Enabled' : 'Disabled' }}</span>
                    </h3>
                    <p>Allows independent marketplace sellers to operate independently of Employee Sellers.</p>
                </div>
            </div>
        </section>

        {{-- Customer Channels (Independent) --}}
        <section class="card" style="padding:24px">
            <h2 style="margin:0;font-size:16px;font-weight:700;color:#101814">Customer channels (independent)</h2>
            <p style="margin:2px 0 18px;font-size:13px;color:#5B6460">Control Online Customer and Offline POS Customer acquisition independently. Existing customer identities and order history are always preserved.</p>

            <div class="fl-card" :class="{ 'is-on': onlineCustomer }">
                <input type="hidden" name="online_customer_enabled" value="0">
                <label class="ph-sw" style="margin-top:2px" for="online_customer_enabled">
                    <input
                        type="checkbox"
                        role="switch"
                        name="online_customer_enabled"
                        id="online_customer_enabled"
                        value="1"
                        x-model="onlineCustomer"
                        @checked($initialOnlineCustomer)
                    >
                    <i aria-hidden="true"></i>
                </label>
                <div style="flex:1;min-width:0">
                    <h3>
                        <label for="online_customer_enabled" style="cursor:pointer">Enable Online Customers</label>
                        <span
                            class="ph-badge"
                            :class="onlineCustomer ? 'ph-badge-success' : 'ph-badge-neutral'"
                            x-text="onlineCustomer !== savedOnlineCustomer ? (onlineCustomer ? 'Enabled (unsaved)' : 'Disabled (unsaved)') : (onlineCustomer ? 'Enabled' : 'Disabled')"
                        >{{ $savedOnlineCustomer ? 'Enabled' : 'Disabled' }}</span>
                    </h3>
                    <p>Allows customers to register and place online orders through the storefront.</p>
                </div>
            </div>

            <div class="fl-card" :class="{ 'is-on': offlineCustomer }">
                <input type="hidden" name="offline_customer_enabled" value="0">
                <label class="ph-sw" style="margin-top:2px" for="offline_customer_enabled">
                    <input
                        type="checkbox"
                        role="switch"
                        name="offline_customer_enabled"
                        id="offline_customer_enabled"
                        value="1"
                        x-model="offlineCustomer"
                        @checked($initialOfflineCustomer)
                    >
                    <i aria-hidden="true"></i>
                </label>
                <div style="flex:1;min-width:0">
                    <h3>
                        <label for="offline_customer_enabled" style="cursor:pointer">Enable Offline POS Customers</label>
                        <span
                            class="ph-badge"
                            :class="offlineCustomer ? 'ph-badge-success' : 'ph-badge-neutral'"
                            x-text="offlineCustomer !== savedOfflineCustomer ? (offlineCustomer ? 'Enabled (unsaved)' : 'Disabled (unsaved)') : (offlineCustomer ? 'Enabled' : 'Disabled')"
                        >{{ $savedOfflineCustomer ? 'Enabled' : 'Disabled' }}</span>
                    </h3>
                    <p>Allows registering and associating walk-in customers during in-store POS checkout.</p>
                </div>
            </div>
        </section>

        {{-- Save Bar --}}
        <div class="fl-bar">
            <span
                id="features-dirty-status"
                style="margin-right:auto;font-size:13px;font-weight:500;color:#5B6460"
                aria-live="polite"
            >No changes</span>
            <button
                type="button"
                id="features-discard-btn"
                class="ph-btn ph-btn-secondary"
                disabled
                style="opacity:.55;cursor:not-allowed"
            >
                Discard
            </button>
            <button type="submit" id="features-submit-btn" class="ph-btn ph-btn-primary">
                Save feature flags
            </button>
        </div>
    </form>
<script>
(() => {
    const form = document.querySelector('form[action="{{ route('admin.settings.features.update') }}"]');
    if (!form) return;
    const statusEl = document.getElementById('features-dirty-status');
    const discardBtn = document.getElementById('features-discard-btn');
    const submitBtn = document.getElementById('features-submit-btn');
    const switches = Array.from(form.querySelectorAll('input[type="checkbox"][role="switch"]'));
    const initial = switches.map((cb) => cb.checked);
    let submitting = false;

    const sync = () => {
        const dirty = switches.some((cb, idx) => cb.checked !== initial[idx]);
        if (statusEl) {
            statusEl.textContent = dirty ? 'Unsaved changes — save to apply across your company' : 'No changes';
            statusEl.style.color = dirty ? '#8A4B06' : '#5B6460';
        }
        if (discardBtn) {
            discardBtn.disabled = !dirty || submitting;
            discardBtn.style.opacity = (!dirty || submitting) ? '.55' : '1';
            discardBtn.style.cursor = (!dirty || submitting) ? 'not-allowed' : 'pointer';
        }
        switches.forEach((cb, idx) => {
            const card = cb.closest('.fl-card');
            if (card) card.classList.toggle('is-on', cb.checked);
            const badge = card ? card.querySelector('.ph-badge') : null;
            if (badge) {
                badge.className = cb.checked ? 'ph-badge ph-badge-success' : 'ph-badge ph-badge-neutral';
                badge.textContent = cb.checked !== initial[idx]
                    ? (cb.checked ? 'Enabled (unsaved)' : 'Disabled (unsaved)')
                    : (cb.checked ? 'Enabled' : 'Disabled');
            }
        });
    };

    switches.forEach((cb) => cb.addEventListener('change', sync));
    if (discardBtn) {
        discardBtn.addEventListener('click', () => {
            switches.forEach((cb, idx) => { cb.checked = initial[idx]; });
            sync();
        });
    }
    form.addEventListener('submit', (e) => {
        if (submitting) {
            e.preventDefault();
            return;
        }
        submitting = true;
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Saving...';
        }
        sync();
    });
    window.addEventListener('beforeunload', (e) => {
        const dirty = switches.some((cb, idx) => cb.checked !== initial[idx]);
        if (dirty && !submitting) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
})();
</script>

    {{-- Physical Store Branches & Dispatch Centers (preserved when multi-branch enabled or branches exist) --}}
    @if($savedMultiBranch || $branches->isNotEmpty())
        <section style="max-width:880px;width:100%;display:flex;flex-direction:column;gap:16px;padding-top:8px">
            <div>
                <h2 style="margin:0;font-size:18px;font-weight:700;color:#101814">Physical store branches &amp; dispatch centers</h2>
                <p style="margin:2px 0 0;font-size:13px;color:#5B6460">Manage local branch stores and fulfillment centers.</p>
            </div>

            <div class="fl-branch-grid">
                {{-- Add Branch Form --}}
                <div class="card" style="padding:20px">
                    <h3 style="margin:0 0 14px;font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#101814">Add store branch</h3>

                    <form method="POST" action="{{ route('admin.settings.branches.store') }}" style="display:flex;flex-direction:column;gap:12px">
                        @csrf
                        <div class="f">
                            <label for="branch_name">Branch name <span style="color:#B42318">*</span></label>
                            <input
                                type="text"
                                name="name"
                                id="branch_name"
                                value="{{ old('name') }}"
                                required
                                placeholder="e.g. Downtown Flagship"
                                class="inp"
                            >
                        </div>

                        <div class="f">
                            <label for="branch_code">Branch code <span style="color:#B42318">*</span></label>
                            <input
                                type="text"
                                name="code"
                                id="branch_code"
                                value="{{ old('code') }}"
                                required
                                placeholder="e.g. BR-DT01"
                                class="inp ph-mono"
                                style="text-transform:uppercase"
                            >
                        </div>

                        <div class="f">
                            <label for="branch_city">City <span style="color:#B42318">*</span></label>
                            <input
                                type="text"
                                name="city"
                                id="branch_city"
                                value="{{ old('city') }}"
                                required
                                placeholder="e.g. Seattle"
                                class="inp"
                            >
                        </div>

                        <div class="f">
                            <label for="branch_address">Street address <span style="color:#B42318">*</span></label>
                            <input
                                type="text"
                                name="address"
                                id="branch_address"
                                value="{{ old('address') }}"
                                required
                                placeholder="e.g. 456 Pine Ave"
                                class="inp"
                            >
                        </div>

                        <div class="f">
                            <label for="branch_phone">Phone number</label>
                            <input
                                type="text"
                                name="phone"
                                id="branch_phone"
                                value="{{ old('phone') }}"
                                placeholder="e.g. +1 (555) 012-3456"
                                class="inp"
                            >
                        </div>

                        <button type="submit" class="ph-btn ph-btn-primary" style="width:100%;margin-top:4px">
                            Add branch
                        </button>
                    </form>
                </div>

                {{-- Configured Branches --}}
                <div class="card" style="overflow:hidden">
                    <div style="padding:14px 20px;border-bottom:1px solid #E3E7E4;background:#F4F6F5">
                        <h3 style="margin:0;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#46504A">
                            Configured branches ({{ $branches->count() }})
                        </h3>
                    </div>

                    @if($branches->isEmpty())
                        <div class="ph-empty" style="padding:36px 20px">
                            <div style="font-weight:600;font-size:14px;color:#101814">No physical branches added yet</div>
                            <div style="font-size:13px;color:#5B6460;margin-top:4px">PawHaven operates as a unified single dispatch center.</div>
                        </div>
                    @else
                        <div>
                            @foreach($branches as $branch)
                                <div style="padding:16px 20px;border-bottom:1px solid #EEF1EF;display:flex;align-items:center;justify-content:space-between;gap:12px">
                                    <div>
                                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                                            <span style="font-weight:700;font-size:14px;color:#101814">{{ $branch->name }}</span>
                                            <span class="ph-ak ph-mono">{{ $branch->code }}</span>
                                        </div>
                                        <div style="font-size:13px;color:#5B6460;margin-top:2px">
                                            {{ $branch->address }}, {{ $branch->city }}
                                            @if($branch->phone)&middot; {{ $branch->phone }}@endif
                                        </div>
                                    </div>
                                    <form
                                        method="POST"
                                        action="{{ route('admin.settings.branches.destroy', $branch) }}"
                                        onsubmit="return confirm('Delete branch \'{{ $branch->name }}\'?');"
                                        style="margin:0"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="ph-rm" title="Delete Branch" aria-label="Delete branch {{ $branch->name }}">
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </section>
    @endif
</main>
@endsection
