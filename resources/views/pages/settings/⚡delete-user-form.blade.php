<?php

use Livewire\Component;

new class extends Component {}; ?>

<section class="cp-card cp-blk cp-dz">
    <h2 style="color:var(--cp-danger)">{{ __('Delete account') }}</h2>
    <p class="cp-sub">
        {{ __('Permanently delete your account and all of its resources, including saved pets, requests and listings. This cannot be undone.') }}
    </p>

    <flux:modal.trigger name="confirm-user-deletion">
        <button type="button" class="cp-btn cp-btn-danger" data-test="delete-user-button">
            {{ __('Delete account') }}
        </button>
    </flux:modal.trigger>

    <livewire:pages::settings.delete-user-modal />
</section>
