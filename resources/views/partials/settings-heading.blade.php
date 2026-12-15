@php($isSeller = request()->routeIs('seller.*'))

@if($isSeller)
    <div class="relative mb-6 w-full">
        <flux:heading size="xl" level="1">{{ __('Settings') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('Manage your profile, security and preferences.') }}</flux:subheading>
        <flux:separator variant="subtle" />
    </div>
@else
    <header class="cp-card" style="padding:24px 28px">
        <div class="text-xs font-semibold uppercase tracking-[0.1em] text-[var(--cp-muted)]">{{ __('ACCOUNT') }}</div>
        <h1 class="mt-1 text-[28px] font-bold tracking-[-0.02em] text-[var(--cp-ink)]">{{ __('Settings') }}</h1>
        <p class="mt-0.5 text-sm text-[var(--cp-muted)]">{{ __('Manage your profile, security and preferences.') }}</p>
    </header>
@endif
