<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Appearance settings')] class extends Component
{
    public string $appearance = 'light';

    public function mount(): void
    {
        $this->appearance = Auth::user()->resolvedAppearancePreference();
    }

    public function setAppearance(string $mode): void
    {
        if (! in_array($mode, ['light', 'dark', 'system'], true)) {
            return;
        }

        $this->appearance = $mode;

        $user = Auth::user();
        $user->forceFill([
            'appearance_preference' => $mode,
        ])->save();

        $this->dispatch('pawhaven-toast', message: __('Theme preference saved'));
    }
}; ?>

<section class="mx-auto w-full max-w-5xl">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Appearance settings') }}</flux:heading>

    <x-pages::settings.layout>
        <section
            class="cp-card cp-blk"
            x-data="{
                mode: $wire.entangle('appearance'),
                selectMode(nextMode) {
                    this.mode = nextMode;
                    if (typeof window.__pawhavenApplyAppearance === 'function') {
                        window.__pawhavenApplyAppearance(nextMode);
                    } else if (window.$flux) {
                        window.$flux.appearance = nextMode;
                    }
                    $wire.setAppearance(nextMode);
                }
            }"
            x-init="
                try {
                    const stored = localStorage.getItem('flux.appearance');
                    if (stored === 'light' || stored === 'dark' || stored === 'system') {
                        mode = stored;
                    }
                } catch (e) {}
            "
        >
            <h2>{{ __('Appearance') }}</h2>
            <p class="cp-sub">{{ __('Choose how PawHaven looks for you.') }}</p>

            <div class="cp-th" role="radiogroup" aria-label="{{ __('Theme') }}">
                <label class="cp-tc" :class="{ 'is-selected': mode === 'light' }">
                    <input
                        type="radio"
                        name="theme"
                        value="light"
                        :checked="mode === 'light'"
                        @change="selectMode('light')"
                    >
                    <div class="cp-pv" style="background:#ffffff">
                        <div style="display:flex;height:100%;gap:6px;padding:8px">
                            <div style="width:26%;border-radius:4px;background:#F4F6F5;border:1px solid #E3E7E4"></div>
                            <div style="flex:1;display:flex;flex-direction:column;gap:6px">
                                <div style="height:12px;border-radius:4px;background:#E3F3E9;width:65%"></div>
                                <div style="flex:1;border-radius:4px;background:#F4F6F5"></div>
                            </div>
                        </div>
                    </div>
                    <b class="text-sm text-[var(--cp-ink)]">{{ __('Light') }}</b>
                </label>

                <label class="cp-tc" :class="{ 'is-selected': mode === 'dark' }">
                    <input
                        type="radio"
                        name="theme"
                        value="dark"
                        :checked="mode === 'dark'"
                        @change="selectMode('dark')"
                    >
                    <div class="cp-pv" style="background:#0F2A20">
                        <div style="display:flex;height:100%;gap:6px;padding:8px">
                            <div style="width:26%;border-radius:4px;background:#16382B;border:1px solid #24503F"></div>
                            <div style="flex:1;display:flex;flex-direction:column;gap:6px">
                                <div style="height:12px;border-radius:4px;background:#1F7A52;width:65%"></div>
                                <div style="flex:1;border-radius:4px;background:#16382B"></div>
                            </div>
                        </div>
                    </div>
                    <b class="text-sm text-[var(--cp-ink)]">{{ __('Dark') }}</b>
                </label>

                <label class="cp-tc" :class="{ 'is-selected': mode === 'system' }">
                    <input
                        type="radio"
                        name="theme"
                        value="system"
                        :checked="mode === 'system'"
                        @change="selectMode('system')"
                    >
                    <div class="cp-pv" style="background:linear-gradient(90deg,#ffffff 50%,#0F2A20 50%)"></div>
                    <b class="text-sm text-[var(--cp-ink)]">{{ __('System') }}</b>
                </label>
            </div>
        </section>
    </x-pages::settings.layout>
</section>
