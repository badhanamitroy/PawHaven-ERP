<?php

namespace Tests\Feature\Settings;

use App\Models\PetListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $this->actingAs($user = User::factory()->create());

        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $user->refresh();

        $this->assertEquals('Test User', $user->name);
        $this->assertEquals('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_profile_update_does_not_change_the_users_role(): void
    {
        $user = User::factory()->create(['role' => 'seller']);

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertSame('seller', $user->refresh()->role);
    }

    public function test_customer_cannot_escalate_role_via_profile_update(): void
    {
        $user = User::factory()->create(['role' => 'customer']);

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('name', 'Customer User')
            ->set('email', 'customer@example.com')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertSame('customer', $user->refresh()->role);
    }

    public function test_email_verification_status_is_unchanged_when_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', $user->email)
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'password')
            ->call('deleteUser');

        $response
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertNull($user->fresh());
        $this->assertFalse(auth()->check());
    }

    public function test_platform_administrator_cannot_self_delete(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->actingAs($user);

        Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'password')
            ->call('deleteUser')
            ->assertHasErrors(['account']);

        $this->assertNotNull($user->fresh());
    }

    public function test_business_employee_cannot_self_delete(): void
    {
        $user = User::factory()->create(['role' => 'staff']);

        $this->actingAs($user);

        Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'password')
            ->call('deleteUser')
            ->assertHasErrors(['account']);

        $this->assertNotNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'wrong-password')
            ->call('deleteUser');

        $response->assertHasErrors(['password']);

        $this->assertNotNull($user->fresh());
    }

    public function test_account_cannot_be_deleted_while_user_owns_listings(): void
    {
        $listing = PetListing::factory()->create();
        $user = $listing->seller;

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'password')
            ->call('deleteUser');

        $response
            ->assertHasErrors(['listings'])
            ->assertSee('You cannot delete your account while you own pet listings.');

        $this->assertNotNull($user->fresh());
        $this->assertDatabaseHas('pet_listings', ['id' => $listing->id]);
    }

    public function test_profile_extended_fields_and_photo_can_be_updated_and_removed(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $this->actingAs($user);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $photo = UploadedFile::fake()->createWithContent('avatar.png', $pngBytes);

        Livewire::test('pages::settings.profile')
            ->set('name', 'Badhan Roy')
            ->set('email', $user->email)
            ->set('phone', '+880 1711-000000')
            ->set('city', 'Chattogram')
            ->set('bio', 'Loving home for rescue cats.')
            ->set('photo', $photo)
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('+880 1711-000000', $user->phone);
        $this->assertSame('Chattogram', $user->city);
        $this->assertSame('Loving home for rescue cats.', $user->bio);
        $this->assertNotNull($user->avatar_path);
        Storage::disk('public')->assertExists($user->avatar_path);

        $storedPath = $user->avatar_path;

        Livewire::test('pages::settings.profile')
            ->call('removeSelectedPhoto')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertNull($user->refresh()->avatar_path);
        Storage::disk('public')->assertMissing($storedPath);
    }

    public function test_appearance_preference_can_be_rendered_and_persisted(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($user);

        $this->get(route('appearance.edit'))
            ->assertOk()
            ->assertSee('Appearance')
            ->assertDontSee("localStorage.setItem('flux.appearance', 'light')");

        Livewire::test('pages::settings.appearance')
            ->call('setAppearance', 'dark')
            ->assertSet('appearance', 'dark');

        $this->assertSame('dark', $user->refresh()->appearance_preference);

        Livewire::test('pages::settings.appearance')
            ->call('setAppearance', 'system')
            ->assertSet('appearance', 'system');

        $this->assertSame('system', $user->refresh()->appearance_preference);

        Livewire::test('pages::settings.appearance')
            ->call('setAppearance', 'invalid-theme')
            ->assertSet('appearance', 'system');

        $this->assertSame('system', $user->refresh()->appearance_preference);
    }

    public function test_notification_preferences_can_be_rendered_and_persisted(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($user);

        $this->get(route('notifications.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Notifications')
                ->where('preferences.order_updates', true)
                ->where('preferences.adoption_alerts', true)
                ->where('preferences.saved_pet_updates', false)
                ->where('preferences.tips_and_offers', false)
            );

        Livewire::test('pages::settings.notifications')
            ->set('order_updates', false)
            ->set('saved_pet_updates', true)
            ->set('tips_and_offers', true);

        $user->refresh();
        $this->assertSame([
            'order_updates' => false,
            'adoption_alerts' => true,
            'saved_pet_updates' => true,
            'tips_and_offers' => true,
        ], $user->resolvedNotificationPreferences());
    }
}
