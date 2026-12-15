<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Notification settings')] class extends Component
{
    public bool $order_updates = true;

    public bool $adoption_alerts = true;

    public bool $saved_pet_updates = false;

    public bool $tips_and_offers = false;

    public function mount(): void
    {
        $prefs = Auth::user()->resolvedNotificationPreferences();

        $this->order_updates = $prefs['order_updates'];
        $this->adoption_alerts = $prefs['adoption_alerts'];
        $this->saved_pet_updates = $prefs['saved_pet_updates'];
        $this->tips_and_offers = $prefs['tips_and_offers'];
    }

    public function updated(string $property): void
    {
        if (! in_array($property, ['order_updates', 'adoption_alerts', 'saved_pet_updates', 'tips_and_offers'], true)) {
            return;
        }

        $user = Auth::user();
        $user->notification_preferences = [
            'order_updates' => $this->order_updates,
            'adoption_alerts' => $this->adoption_alerts,
            'saved_pet_updates' => $this->saved_pet_updates,
            'tips_and_offers' => $this->tips_and_offers,
        ];
        $user->save();

        $this->dispatch('pawhaven-toast', message: __('Preference saved'));
    }
}; ?>

<section class="mx-auto w-full max-w-5xl">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Notification settings') }}</flux:heading>

    <x-pages::settings.layout>
        <section class="cp-card cp-blk">
            <h2>{{ __('Notifications') }}</h2>
            <p class="cp-sub">{{ __('Choose what PawHaven emails you about.') }}</p>

            <div>
                <div class="cp-row">
                    <div class="flex-1">
                        <b id="notif-order-label">{{ __('Order and request updates') }}</b>
                        <span class="s">{{ __('Status changes on your purchase and adoption requests.') }}</span>
                    </div>
                    <label class="cp-sw">
                        <input type="checkbox" role="switch" wire:model.live="order_updates" aria-labelledby="notif-order-label">
                        <i></i>
                    </label>
                </div>

                <div class="cp-row">
                    <div class="flex-1">
                        <b id="notif-adoption-label">{{ __('Adoption alerts') }}</b>
                        <span class="s">{{ __('Urgent rehoming cases near you.') }}</span>
                    </div>
                    <label class="cp-sw">
                        <input type="checkbox" role="switch" wire:model.live="adoption_alerts" aria-labelledby="notif-adoption-label">
                        <i></i>
                    </label>
                </div>

                <div class="cp-row">
                    <div class="flex-1">
                        <b id="notif-saved-label">{{ __('Saved pet updates') }}</b>
                        <span class="s">{{ __('When a saved pet is sold or its price changes.') }}</span>
                    </div>
                    <label class="cp-sw">
                        <input type="checkbox" role="switch" wire:model.live="saved_pet_updates" aria-labelledby="notif-saved-label">
                        <i></i>
                    </label>
                </div>

                <div class="cp-row">
                    <div class="flex-1">
                        <b id="notif-tips-label">{{ __('Tips and offers') }}</b>
                        <span class="s">{{ __('Occasional pet-care tips and shop offers.') }}</span>
                    </div>
                    <label class="cp-sw">
                        <input type="checkbox" role="switch" wire:model.live="tips_and_offers" aria-labelledby="notif-tips-label">
                        <i></i>
                    </label>
                </div>
            </div>
        </section>
    </x-pages::settings.layout>
</section>
