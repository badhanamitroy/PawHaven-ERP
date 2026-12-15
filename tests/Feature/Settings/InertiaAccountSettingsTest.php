<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InertiaAccountSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_pages_render_react_inertia_components(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));

        $this->get(route('register'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Register'));

        $this->get(route('password.request'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));

        $this->get(route('admin.login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Auth/Login'));
    }

    public function test_profile_and_preferences_can_be_updated_via_inertia_endpoints(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($user);

        $this->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Profile')
                ->where('profile.email', $user->email)
            );

        $this->post(route('profile.update'), [
            'name' => 'Updated React User',
            'email' => $user->email,
            'phone' => '01700000000',
            'city' => 'Dhaka',
            'bio' => 'Pet lover',
        ])->assertRedirect();

        $this->assertSame('Updated React User', $user->refresh()->name);
        $this->assertSame('Dhaka', $user->city);

        $this->patch(route('appearance.update'), [
            'appearance' => 'dark',
        ])->assertRedirect();

        $this->assertSame('dark', $user->refresh()->resolvedAppearancePreference());

        $this->patch(route('notifications.update'), [
            'order_updates' => false,
            'adoption_alerts' => true,
            'saved_pet_updates' => true,
            'tips_and_offers' => false,
        ])->assertRedirect();

        $this->assertSame([
            'order_updates' => false,
            'adoption_alerts' => true,
            'saved_pet_updates' => true,
            'tips_and_offers' => false,
        ], $user->refresh()->resolvedNotificationPreferences());
    }

    public function test_security_password_update_and_account_deletion_via_inertia_endpoints(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'password' => Hash::make('OldPassword123!'),
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->put(route('security.password.update'), [
                'current_password' => 'OldPassword123!',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('NewPassword123!', $user->refresh()->password));

        $this->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'NewPassword123!',
            ])
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull(User::find($user->id));
    }
}
