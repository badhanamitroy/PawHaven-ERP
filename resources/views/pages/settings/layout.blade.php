@php($isSeller = request()->routeIs('seller.*'))

@if($isSeller)
    <div class="flex items-start max-md:flex-col">
        <div class="me-10 w-full pb-4 md:w-[220px]">
            <flux:navlist aria-label="{{ __('Settings') }}">
                <flux:navlist.item :href="route('profile.edit')" wire:navigate>{{ __('Profile') }}</flux:navlist.item>
                <flux:navlist.item :href="route('security.edit')" wire:navigate>{{ __('Security') }}</flux:navlist.item>
                <flux:navlist.item :href="route('notifications.edit')" wire:navigate>{{ __('Notifications') }}</flux:navlist.item>
                <flux:navlist.item :href="route('appearance.edit')" wire:navigate>{{ __('Appearance') }}</flux:navlist.item>
                <flux:navlist.item :href="route('devices.index')" wire:navigate>{{ __('Active devices') }}</flux:navlist.item>
            </flux:navlist>
        </div>

        <flux:separator class="md:hidden" />

        <div class="flex-1 self-stretch max-md:pt-6">
            @isset($heading)
                <flux:heading>{{ $heading }}</flux:heading>
            @endisset
            @isset($subheading)
                <flux:subheading>{{ $subheading }}</flux:subheading>
            @endisset

            <div class="mt-5 w-full max-w-2xl">
                {{ $slot }}
            </div>
        </div>
    </div>
@else
    <div class="cp-set">
        <nav aria-label="{{ __('Settings sections') }}" class="cp-card cp-tl">
            <a
                href="{{ route('profile.edit') }}"
                wire:navigate
                class="cp-tb {{ request()->routeIs('profile.*') ? 'on' : '' }}"
                @if(request()->routeIs('profile.*')) aria-current="page" @endif
            >
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="8" r="4"/>
                    <path d="M4 21a8 8 0 0 1 16 0"/>
                </svg>
                <span>{{ __('Profile') }}</span>
            </a>

            <a
                href="{{ route('security.edit') }}"
                wire:navigate
                class="cp-tb {{ request()->routeIs('security.*') ? 'on' : '' }}"
                @if(request()->routeIs('security.*')) aria-current="page" @endif
            >
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="5" y="11" width="14" height="9" rx="2"/>
                    <path d="M8 11V8a4 4 0 0 1 8 0v3"/>
                </svg>
                <span>{{ __('Security') }}</span>
            </a>

            <a
                href="{{ route('notifications.edit') }}"
                wire:navigate
                class="cp-tb {{ request()->routeIs('notifications.*') ? 'on' : '' }}"
                @if(request()->routeIs('notifications.*')) aria-current="page" @endif
            >
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8M10 21h4"/>
                </svg>
                <span>{{ __('Notifications') }}</span>
            </a>

            <a
                href="{{ route('appearance.edit') }}"
                wire:navigate
                class="cp-tb {{ request()->routeIs('appearance.*') ? 'on' : '' }}"
                @if(request()->routeIs('appearance.*')) aria-current="page" @endif
            >
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="4"/>
                    <path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6 7 7M17 17l1.4 1.4M5.6 18.4 7 17M17 7l1.4-1.4"/>
                </svg>
                <span>{{ __('Appearance') }}</span>
            </a>

            <a
                href="{{ route('devices.index') }}"
                wire:navigate
                class="cp-tb {{ request()->routeIs('devices.*') ? 'on' : '' }}"
                @if(request()->routeIs('devices.*')) aria-current="page" @endif
            >
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="4" width="18" height="12" rx="2"/>
                    <path d="M8 20h8M12 16v4"/>
                </svg>
                <span>{{ __('Active devices') }}</span>
            </a>
        </nav>

        <div class="cp-pn">
            {{ $slot }}
        </div>
    </div>
@endif
