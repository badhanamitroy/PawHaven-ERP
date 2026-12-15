<x-layouts::app :title="__('Active devices')">
    <section class="mx-auto w-full max-w-5xl space-y-5">
        @include('partials.settings-heading')

        <x-pages::settings.layout>
            @if(session('success'))
                <div role="status" class="cp-card border-[#B4DFCA] bg-[var(--cp-green-soft)] px-5 py-3.5 text-sm font-semibold text-[var(--cp-green-ink)]">
                    {{ session('success') }}
                </div>
            @endif

            {{-- Active Devices Card --}}
            <section class="cp-card cp-blk">
                <div class="mb-2 flex flex-wrap items-start gap-3">
                    <div class="flex-1 min-w-[220px]">
                        <h2>{{ __('Active devices') }}</h2>
                        <p class="cp-sub mb-0">
                            {{ __('Devices currently signed in to your account. Device details are approximate and are not used to authenticate you.') }}
                        </p>
                    </div>
                    <form method="POST" action="{{ route('devices.revoke-others') }}" class="shrink-0">
                        @csrf
                        @method('DELETE')
                        @php
                            $hasOtherActiveDevices = $devices->contains(
                                fn ($d) => $d->id !== $currentDeviceId
                                    && $d->revoked_at === null
                                    && ! ($d->expires_at->isPast() || $d->last_activity_at->lt(now()->subDays(config('device_sessions.idle_days', 30)))),
                            );
                        @endphp
                        <button type="submit" class="cp-btn" @if(! $hasOtherActiveDevices) title="{{ __('No other active sessions') }}" @endif>
                            {{ __('Sign out other devices') }}
                        </button>
                    </form>
                </div>

                <div class="mt-3">
                    @forelse($devices as $device)
                        @php
                            $expired = $device->expires_at->isPast()
                                || $device->last_activity_at->lt(now()->subDays(config('device_sessions.idle_days', 30)));
                            $active = $device->revoked_at === null && ! $expired;
                            $isCurrent = $device->id === $currentDeviceId;
                        @endphp
                        <article class="cp-dv flex-wrap sm:flex-nowrap">
                            <div class="cp-av" style="width:40px;height:40px">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                                    <rect x="3" y="4" width="18" height="12" rx="2"/>
                                    <path d="M8 20h8M12 16v4"/>
                                </svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-semibold text-[var(--cp-ink)]">{{ $device->device_name }}</span>
                                    @if($isCurrent && $active)
                                        <span class="cp-cur" style="margin-left:4px">{{ __('This device') }}</span>
                                    @endif
                                    <span class="cp-badge {{ $active ? 'cp-badge-approved' : 'cp-badge-done' }}">
                                        {{ $active ? __('Active') : ($device->revoked_at ? __('Signed out') : __('Expired')) }}
                                    </span>
                                </div>
                                <div class="mt-0.5 text-[13px] text-[var(--cp-muted)]">
                                    {{ $device->browser_name ?? __('Unknown browser') }}{{ $device->browser_version ? ' '.$device->browser_version : '' }}
                                    &middot; {{ $device->platform ?? __('Unknown platform') }}
                                    &middot; {{ ucfirst($device->device_type) }}
                                    &middot; {{ __('Last active') }} {{ $device->last_activity_at->diffForHumans() }}
                                </div>
                                <div class="mt-1 flex flex-wrap gap-x-5 gap-y-1 text-xs text-[var(--cp-muted)]">
                                    <span>{{ __('First sign-in:') }} {{ $device->created_at->format('M j, Y H:i T') }}</span>
                                    <span>
                                        {{ __('Approximate IP:') }}
                                        <span class="font-mono">{{ $device->ip_address ? \Illuminate\Support\Str::mask($device->ip_address, '•', max(0, strlen($device->ip_address) - 4)) : __('Not available') }}</span>
                                    </span>
                                </div>
                            </div>
                            @if($active)
                                <form method="POST" action="{{ route('devices.revoke', $device->id) }}" class="shrink-0">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="cp-tx" style="color:var(--cp-danger)">
                                        {{ $isCurrent ? __('Sign out') : __('Sign out') }}
                                    </button>
                                </form>
                            @endif
                        </article>
                    @empty
                        <div class="cp-empty">
                            <b>{{ __('No device sign-ins recorded') }}</b>
                            <span>{{ __('Active browser sessions will appear here after you sign in.') }}</span>
                        </div>
                    @endforelse
                </div>
            </section>

            {{-- Log Out All Devices Danger Zone --}}
            <section class="cp-card cp-blk cp-dz">
                <h2 style="color:var(--cp-danger)">{{ __('Log out all devices') }}</h2>
                <p class="cp-sub" style="margin-bottom:14px">
                    {{ __('This signs out this browser and revokes every other active device session.') }}
                </p>

                <form method="POST" action="{{ route('devices.revoke-all') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    @csrf
                    @method('DELETE')
                    <label class="flex-1">
                        <span class="cp-lbl" style="color:var(--cp-danger)">
                            {{ __('Type') }} <span class="font-mono font-bold">LOG OUT ALL DEVICES</span> {{ __('to confirm') }}
                        </span>
                        <input
                            name="confirmation"
                            required
                            autocomplete="off"
                            class="cp-inp"
                            placeholder="LOG OUT ALL DEVICES"
                        >
                        @error('confirmation')
                            <div class="cp-err" role="alert">{{ $message }}</div>
                        @enderror
                    </label>
                    <button type="submit" class="cp-btn cp-btn-danger">
                        {{ __('Log out everywhere') }}
                    </button>
                </form>

                <p class="cp-hint mt-4">
                    {{ __('Approximate IP addresses are retained with device records for up to :days days after expiry or revocation. They may be personal data under your local privacy rules; publish an appropriate privacy notice.', ['days' => config('device_sessions.retention_days', 30)]) }}
                </p>
            </section>
        </x-pages::settings.layout>
    </section>
</x-layouts::app>
