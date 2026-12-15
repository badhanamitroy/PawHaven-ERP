@extends('layouts.admin')

@section('title', 'Shop & Delivery Settings')

@section('content')
@php
    $savedCurrency = (string) ($settings['shop.currency'] ?? 'USD');
    $savedCurrencySymbol = (string) ($settings['shop.currency_symbol'] ?? '$');
    $savedTimezone = (string) ($settings['shop.timezone'] ?? 'UTC');
    $feeMinor = (int) ($settings['shop.delivery_fee_minor'] ?? 500);
    $defaultFee = number_format($feeMinor / 100, 2, '.', '');
    $threshMinor = (int) ($settings['shop.free_shipping_threshold_minor'] ?? 5000);
    $defaultThresh = number_format($threshMinor / 100, 2, '.', '');
    $savedLowStock = (string) ($settings['shop.low_stock_threshold'] ?? 5);
    $codEnabled = filter_var($settings['shop.cod_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
    $savedPhone = (string) ($settings['shop.customer_support_phone'] ?? '');
    $savedTax = (string) ($settings['shop.tax_percentage'] ?? '0.00');
    $savedAddress = (string) ($settings['shop.store_address'] ?? '');
    $savedZones = (string) ($settings['shop.delivery_zones_info'] ?? '');
@endphp
<div class="mx-auto max-w-4xl space-y-6" id="shop-settings-root">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <div class="text-xs font-semibold uppercase tracking-wider text-[#69736B]">Company Configuration &bull; Shop Owner</div>
            <h1 class="text-2xl font-bold tracking-tight text-[#173F32]">Shop &amp; Commerce Settings</h1>
            <p class="text-xs text-[#69736B] mt-1">Manage company-wide currency, delivery logistics, inventory thresholds, and support details. Platform branding remains separate.</p>
        </div>
        <a href="{{ route('admin.settings.features') }}" class="inline-flex items-center gap-1.5 rounded-xl border border-[#245C45]/20 bg-[#FAF8F2] px-3.5 py-2 text-xs font-semibold text-[#173F32] hover:bg-[#245C45]/10 transition-colors">
            Shop Features &rarr;
        </a>
    </div>

    @if($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-800" role="alert">
            <div class="font-bold mb-1">Please fix the following errors before saving:</div>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Section Tabs --}}
    <div class="flex flex-wrap gap-2 rounded-2xl border border-[#245C45]/15 bg-[#FAF8F2] p-1.5" role="tablist" aria-label="Shop Settings Sections">
        <button
            type="button"
            role="tab"
            aria-selected="true"
            data-shop-tab="commerce"
            class="shop-tab-btn rounded-xl px-4 py-2 text-xs font-semibold transition-colors bg-[#245C45] text-white shadow-sm"
        >
            Currency &amp; Tax
        </button>
        <button
            type="button"
            role="tab"
            aria-selected="false"
            data-shop-tab="delivery"
            class="shop-tab-btn rounded-xl px-4 py-2 text-xs font-semibold transition-colors text-[#202820] hover:bg-white/70"
        >
            Delivery &amp; COD
        </button>
        <button
            type="button"
            role="tab"
            aria-selected="false"
            data-shop-tab="operations"
            class="shop-tab-btn rounded-xl px-4 py-2 text-xs font-semibold transition-colors text-[#202820] hover:bg-white/70"
        >
            Operations &amp; Support
        </button>
    </div>

    <form
        method="POST"
        action="{{ route('admin.settings.shop.update') }}"
        class="space-y-6"
        id="shop-settings-form"
    >
        @csrf
        @method('PUT')

        {{-- Tab 1: Currency & Tax --}}
        <div data-shop-panel="commerce" class="rounded-2xl border border-[#245C45]/15 bg-white p-6 shadow-sm space-y-5">
            <h2 class="text-base font-bold text-[#173F32] border-b border-gray-100 pb-3">Currency &amp; Tax Configuration</h2>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                <div>
                    <label for="currency" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Currency Code <span class="text-red-500">*</span>
                    </label>
                    <input
                        type="text"
                        name="currency"
                        id="currency"
                        value="{{ old('currency', $savedCurrency) }}"
                        required
                        class="w-full uppercase font-mono rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                    />
                    <p class="mt-1 text-[11px] text-[#69736B]">Supported: USD, BDT, CAD, EUR. Locked once monetary records exist.</p>
                    @error('currency')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="currency_symbol" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Currency Symbol <span class="text-red-500">*</span>
                    </label>
                    <input
                        type="text"
                        name="currency_symbol"
                        id="currency_symbol"
                        value="{{ old('currency_symbol', $savedCurrencySymbol) }}"
                        required
                        class="w-full font-mono rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                    />
                    @error('currency_symbol')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="tax_percentage" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Sales Tax Rate (%)
                    </label>
                    <input
                        type="number"
                        step="0.01"
                        min="0"
                        max="100"
                        name="tax_percentage"
                        id="tax_percentage"
                        value="{{ old('tax_percentage', $savedTax) }}"
                        class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                    />
                    @error('tax_percentage')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        {{-- Tab 2: Delivery & COD --}}
        <div data-shop-panel="delivery" hidden class="rounded-2xl border border-[#245C45]/15 bg-white p-6 shadow-sm space-y-5">
            <h2 class="text-base font-bold text-[#173F32] border-b border-gray-100 pb-3">Delivery Rates &amp; Cash on Delivery</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div>
                    <label for="delivery_fee" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Flat Standard Delivery Fee ({{ $savedCurrency }}) <span class="text-red-500">*</span>
                    </label>
                    <input
                        type="number"
                        step="0.01"
                        min="0"
                        name="delivery_fee"
                        id="delivery_fee"
                        value="{{ old('delivery_fee', $defaultFee) }}"
                        required
                        class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                    />
                    <p class="mt-1 text-[11px] text-[#69736B]">Applied to online orders below the free shipping threshold.</p>
                </div>

                <div>
                    <label for="free_shipping_threshold" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Free Shipping Threshold ({{ $savedCurrency }}) <span class="text-red-500">*</span>
                    </label>
                    <input
                        type="number"
                        step="0.01"
                        min="0"
                        name="free_shipping_threshold"
                        id="free_shipping_threshold"
                        value="{{ old('free_shipping_threshold', $defaultThresh) }}"
                        required
                        class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                    />
                    <p class="mt-1 text-[11px] text-[#69736B]">Cart totals at or above this amount receive free delivery.</p>
                </div>
            </div>

            <div>
                <label for="delivery_zones_info" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                    Delivery Zones &amp; Coverage Notes
                </label>
                <textarea
                    name="delivery_zones_info"
                    id="delivery_zones_info"
                    rows="2"
                    placeholder="Optional delivery zone notes for customers."
                    class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                >{{ old('delivery_zones_info', $savedZones) }}</textarea>
            </div>

            <div class="border-t border-gray-100 pt-4">
                <label class="flex items-center gap-2 cursor-pointer">
                    <input
                        type="checkbox"
                        name="cod_enabled"
                        value="1"
                        @checked(old('cod_enabled', $codEnabled ? '1' : '0') == '1')
                        class="rounded border-gray-300 text-[#245C45] focus:ring-[#245C45]"
                    />
                    <div>
                        <span class="text-xs font-bold text-[#173F32]">Enable Cash on Delivery (COD)</span>
                        <p class="text-[11px] text-[#69736B]">Allows customers to pay upon receiving their pet supplies order.</p>
                    </div>
                </label>
            </div>
        </div>

        {{-- Tab 3: Operations & Support --}}
        <div data-shop-panel="operations" hidden class="rounded-2xl border border-[#245C45]/15 bg-white p-6 shadow-sm space-y-5">
            <h2 class="text-base font-bold text-[#173F32] border-b border-gray-100 pb-3">Store Operations &amp; Customer Support</h2>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                <div>
                    <label for="timezone" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Shop Timezone
                    </label>
                    <select
                        name="timezone"
                        id="timezone"
                        class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                    >
                        @foreach($timezones ?? ['UTC', 'Asia/Dhaka'] as $tz)
                            <option value="{{ $tz }}" @selected(old('timezone', $savedTimezone) === $tz)>{{ $tz }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="low_stock_threshold" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Low Stock Alert Threshold
                    </label>
                    <input
                        type="number"
                        min="0"
                        max="100000"
                        name="low_stock_threshold"
                        id="low_stock_threshold"
                        value="{{ old('low_stock_threshold', $savedLowStock) }}"
                        class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                    />
                    <p class="mt-1 text-[11px] text-[#69736B]">Units remaining before inventory is flagged low.</p>
                </div>

                <div>
                    <label for="customer_support_phone" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Customer Support Phone
                    </label>
                    <input
                        type="text"
                        name="customer_support_phone"
                        id="customer_support_phone"
                        value="{{ old('customer_support_phone', $savedPhone) }}"
                        class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                    />
                </div>

                <div class="sm:col-span-3">
                    <label for="store_address" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Retail Store / Dispatch Headquarters Address
                    </label>
                    <textarea
                        name="store_address"
                        id="store_address"
                        rows="2"
                        class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                    >{{ old('store_address', $savedAddress) }}</textarea>
                </div>
            </div>
        </div>

        {{-- Persistent Save Bar --}}
        <div class="sticky bottom-3 flex items-center justify-between gap-4 rounded-2xl border border-[#245C45]/20 bg-[#FAF8F2]/95 px-5 py-3.5 shadow-sm backdrop-blur">
            <span id="shop-dirty-status" class="text-xs text-[#69736B]" aria-live="polite">
                All company shop settings saved.
            </span>
            <button
                type="submit"
                id="shop-submit-btn"
                class="rounded-xl bg-[#245C45] px-6 py-2.5 text-xs font-semibold text-white shadow-sm hover:bg-[#173F32] disabled:opacity-60 transition-colors"
            >
                Save Commerce Settings
            </button>
        </div>
    </form>
</div>
<script>
(() => {
    const root = document.getElementById('shop-settings-root');
    const form = document.getElementById('shop-settings-form');
    if (!root || !form) return;

    const tabs = root.querySelectorAll('[data-shop-tab]');
    const panels = root.querySelectorAll('[data-shop-panel]');
    tabs.forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.getAttribute('data-shop-tab');
            tabs.forEach((b) => {
                const active = b.getAttribute('data-shop-tab') === target;
                b.setAttribute('aria-selected', active ? 'true' : 'false');
                b.className = active
                    ? 'shop-tab-btn rounded-xl px-4 py-2 text-xs font-semibold transition-colors bg-[#245C45] text-white shadow-sm'
                    : 'shop-tab-btn rounded-xl px-4 py-2 text-xs font-semibold transition-colors text-[#202820] hover:bg-white/70';
            });
            panels.forEach((p) => {
                p.hidden = p.getAttribute('data-shop-panel') !== target;
            });
        });
    });

    const snapshot = () => Array.from(new FormData(form).entries()).map(([k, v]) => `${k}=${v}`).join('&');
    const initial = snapshot();
    const statusEl = document.getElementById('shop-dirty-status');
    const submitBtn = document.getElementById('shop-submit-btn');
    let dirty = false;
    let submitting = false;

    const updateDirty = () => {
        dirty = snapshot() !== initial;
        if (!statusEl) return;
        statusEl.textContent = dirty
            ? 'Unsaved changes — save to persist across your company.'
            : 'All company shop settings saved.';
        statusEl.className = dirty ? 'text-xs font-semibold text-[#8A4B06]' : 'text-xs text-[#69736B]';
    };

    form.addEventListener('input', updateDirty);
    form.addEventListener('change', updateDirty);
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
    });

    window.addEventListener('beforeunload', (e) => {
        if (dirty && !submitting) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
})();
</script>
@endsection
