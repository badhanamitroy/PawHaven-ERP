<?php

namespace Tests\Feature\Admin;

use App\Facades\Settings;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Setting;
use App\Models\User;
use App\Services\CompanyConfigBackfillService;
use App\Services\CompanyConfigService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Support\CreatesBusinessMemberships;
use Tests\TestCase;

class CompanyConfigFoundationTest extends TestCase
{
    use CreatesBusinessMemberships;
    use RefreshDatabase;

    private Company $company;

    private CompanyConfigService $config;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();
        $this->config = app(CompanyConfigService::class);
    }

    public function test_typed_registry_preserves_zero_int_decimal_string_and_boolean_values(): void
    {
        $this->config->setMany([
            'shop.delivery_fee_minor' => 0,
            'shop.tax_percentage' => '1.00',
            'shop.currency' => 'bdt',
            'shop.cod_enabled' => true,
            'shop.delivery_zones_info' => 'Dhaka Metro & Chattogram',
            'features.multi_staff_enabled' => false,
        ], $this->company->id);

        $this->config->resetCache();
        $loaded = $this->config->all($this->company->id);

        $this->assertSame(0, $loaded['shop.delivery_fee_minor']);
        $this->assertSame('1.00', $loaded['shop.tax_percentage']);
        $this->assertSame('BDT', $loaded['shop.currency']);
        $this->assertTrue($loaded['shop.cod_enabled']);
        $this->assertSame('Dhaka Metro & Chattogram', $loaded['shop.delivery_zones_info']);
        $this->assertFalse($loaded['features.multi_staff_enabled']);
        $this->assertSame(5000, $this->config->get('shop.free_shipping_threshold_minor', null, $this->company->id));
    }

    public function test_unknown_keys_and_invalid_types_are_rejected(): void
    {
        try {
            $this->config->set('shop.unknown_setting', 'foo', $this->company->id);
            $this->fail('Unknown key must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('settings', $exception->errors());
        }

        try {
            $this->config->set('shop.delivery_fee_minor', 'not-an-integer', $this->company->id);
            $this->fail('Invalid integer type must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('shop.delivery_fee_minor', $exception->errors());
        }

        try {
            $this->config->set('shop.cod_enabled', 'maybe', $this->company->id);
            $this->fail('Invalid boolean type must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('shop.cod_enabled', $exception->errors());
        }
    }

    public function test_database_constraints_enforce_unique_company_key_and_restrict_company_delete(): void
    {
        $this->config->set('shop.currency', 'USD', $this->company->id);

        $this->expectException(QueryException::class);
        DB::table('company_settings')->insert([
            'company_id' => $this->company->id,
            'key' => 'shop.currency',
            'value' => 'BDT',
            'group' => 'shop',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_company_foreign_key_restricts_deletion(): void
    {
        $this->config->set('shop.currency', 'USD', $this->company->id);

        $this->expectException(QueryException::class);
        $this->company->delete();
    }

    public function test_versioned_cache_invalidates_after_commit_and_ignores_rolled_back_writes(): void
    {
        $this->config->set('shop.delivery_fee_minor', 350, $this->company->id);
        $this->assertSame(350, $this->config->get('shop.delivery_fee_minor', null, $this->company->id));

        // Rolled-back transaction must not poison or bump cached value.
        try {
            DB::transaction(function (): void {
                $this->config->set('shop.delivery_fee_minor', 999, $this->company->id);
                throw new RuntimeException('Simulated rollback');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(350, $this->config->get('shop.delivery_fee_minor', null, $this->company->id));

        // Committed update bumps version and serves new value.
        $this->config->set('shop.delivery_fee_minor', 0, $this->company->id);
        $this->assertSame(0, $this->config->get('shop.delivery_fee_minor', null, $this->company->id));
    }

    public function test_cache_outage_falls_back_safely_to_database(): void
    {
        $this->config->set('shop.currency', 'CAD', $this->company->id);
        CompanyConfigService::resetCache();

        Cache::shouldReceive('get')->andThrow(new RuntimeException('Cache unavailable'));
        Cache::shouldReceive('remember')->andThrow(new RuntimeException('Cache unavailable'));
        Cache::shouldReceive('forget')->zeroOrMoreTimes()->andReturn(true);

        try {
            $this->assertSame('CAD', $this->config->get('shop.currency', 'USD', $this->company->id));
        } finally {
            Cache::swap(new \Illuminate\Cache\CacheManager($this->app));
        }
    }

    public function test_company_context_manipulation_is_rejected(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->config->get('shop.currency', 'USD', $this->company->id + 999);
    }

    public function test_full_role_authorization_matrix_for_shop_and_features_settings(): void
    {
        $branch = Branch::query()->withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'name' => 'Main Branch',
            'code' => 'CFG-01',
            'address' => '1 Main St',
            'city' => 'Dhaka',
            'is_active' => true,
        ]);

        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($owner);

        $secondaryAdmin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $manager = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $employeeSeller = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $marketplaceSeller = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);

        BusinessMembership::create([
            'user_id' => $manager->id,
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'role' => 'manager',
            'is_active' => true,
        ]);
        BusinessMembership::create([
            'user_id' => $employeeSeller->id,
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'role' => 'seller',
            'is_active' => true,
        ]);

        // Primary Admin + active Owner succeeds on both Shop & Features settings.
        $this->actingAs($owner)->get(route('admin.settings.shop'))->assertOk();
        $this->actingAs($owner)->get(route('admin.settings.features'))->assertOk();
        $this->actingAs($owner)->put(route('admin.settings.shop.update'), [
            'currency' => 'USD',
            'currency_symbol' => '$',
            'delivery_fee' => '0.00',
            'free_shipping_threshold' => '25.00',
            'cod_enabled' => '1',
            'tax_percentage' => '1.00',
        ])->assertRedirect(route('admin.settings.shop'));

        $this->assertSame(0, $this->config->get('shop.delivery_fee_minor'));
        $this->assertSame('1.00', $this->config->get('shop.tax_percentage'));

        // All non-owner accounts must receive 403 on both GET and PUT.
        foreach ([$secondaryAdmin, $manager, $employeeSeller, $marketplaceSeller, $customer] as $unauthorized) {
            $this->actingAs($unauthorized)->get(route('admin.settings.shop'))->assertForbidden();
            $this->actingAs($unauthorized)->put(route('admin.settings.shop.update'), [
                'currency' => 'USD',
                'currency_symbol' => '$',
                'delivery_fee' => '5.00',
                'free_shipping_threshold' => '50.00',
            ])->assertForbidden();
            $this->actingAs($unauthorized)->get(route('admin.settings.features'))->assertForbidden();
            $this->actingAs($unauthorized)->put(route('admin.settings.features.update'), [
                'multi_staff_enabled' => '1',
            ])->assertForbidden();
        }
    }

    public function test_backfill_handles_zero_company_pending_lifecycle_one_company_idempotency_and_conflicts(): void
    {
        // Seed legacy global settings while preserving them untouched.
        Settings::setMany([
            'shop.currency' => 'BDT',
            'shop.delivery_fee_minor' => '1200',
            'features.multi_staff_enabled' => 'true',
            'features.multiple_staff_enabled' => 'false', // conflicting alias
            'features.multiple_branches_enabled' => 'true', // alias-only
            'brand.name' => 'PawHaven Legacy Brand',
        ], 'shop');

        // Pre-existing company setting must never be overwritten.
        CompanySetting::create([
            'company_id' => $this->company->id,
            'key' => 'shop.currency',
            'value' => 'EUR',
            'group' => 'shop',
        ]);

        /** @var CompanyConfigBackfillService $backfill */
        $backfill = app(CompanyConfigBackfillService::class);
        $report = $backfill->backfillPending();

        $this->assertSame('completed', $report['status']);
        $this->assertSame(1, $report['preserved']);
        $this->assertSame(3, $report['imported']); // delivery_fee_minor + multi_staff_enabled + multi_branch_enabled
        $this->assertCount(1, $report['unresolved']);
        $this->assertSame('features.multi_staff_enabled', $report['unresolved'][0]['key']);

        $this->assertSame('EUR', $this->config->get('shop.currency', null, $this->company->id));
        $this->assertSame(1200, $this->config->get('shop.delivery_fee_minor', null, $this->company->id));
        $this->assertTrue($this->config->get('features.multi_branch_enabled', null, $this->company->id));
        $this->assertSame('PawHaven Legacy Brand', Settings::get('brand.name'));

        // Re-running backfill is idempotent.
        $second = $backfill->backfillPending();
        $this->assertSame(0, $second['imported']);

        // Artisan inspection command succeeds cleanly.
        $this->artisan('pawhaven:backfill-company-config --inspect')->assertSuccessful();
    }

    public function test_zero_company_backfill_records_pending_and_completes_when_company_is_created(): void
    {
        CompanySetting::query()->delete();
        DB::table('branches')->delete();
        DB::table('companies')->delete();

        Setting::query()->updateOrCreate(['key' => 'shop.delivery_fee_minor'], ['value' => '750', 'group' => 'shop']);
        Setting::query()->where('key', CompanyConfigBackfillService::STATUS_KEY)->delete();

        /** @var CompanyConfigBackfillService $backfill */
        $backfill = app(CompanyConfigBackfillService::class);
        $pending = $backfill->backfillPending();

        $this->assertSame('pending', $pending['status']);
        $this->assertNull($pending['company_id']);
        $this->assertSame('pending', Setting::query()->where('key', CompanyConfigBackfillService::STATUS_KEY)->value('value'));

        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($admin)->post(route('admin.business.companies.store'), [
            'name' => 'PawHaven Dhaka',
        ])->assertRedirect(route('admin.business.index'));

        $newCompany = Company::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame(750, $this->config->get('shop.delivery_fee_minor', null, $newCompany->id));
        $this->assertSame('completed', Setting::query()->where('key', CompanyConfigBackfillService::STATUS_KEY)->value('value'));
    }

    public function test_seller_and_customer_feature_toggles_are_independent_and_preserve_existing_records(): void
    {
        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($owner);

        $branch = Branch::query()->withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'name' => 'Preservation Branch',
            'code' => 'PRES-01',
            'address' => '1 Main St',
            'city' => 'Dhaka',
            'is_active' => true,
        ]);
        $employeeSeller = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $employeeSeller->id,
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'role' => 'seller',
            'is_active' => true,
        ]);
        $marketplaceSeller = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);

        $combinations = [
            ['employee' => true, 'marketplace' => true, 'online' => true, 'offline' => true],
            ['employee' => true, 'marketplace' => false, 'online' => true, 'offline' => false],
            ['employee' => false, 'marketplace' => true, 'online' => false, 'offline' => true],
            ['employee' => false, 'marketplace' => false, 'online' => false, 'offline' => false],
        ];

        foreach ($combinations as $combo) {
            $this->actingAs($owner)->put(route('admin.settings.features.update'), [
                'multi_staff_enabled' => '0',
                'multi_branch_enabled' => '0',
                'employee_seller_enabled' => $combo['employee'] ? '1' : '0',
                'marketplace_seller_enabled' => $combo['marketplace'] ? '1' : '0',
                'online_customer_enabled' => $combo['online'] ? '1' : '0',
                'offline_customer_enabled' => $combo['offline'] ? '1' : '0',
            ])->assertRedirect(route('admin.settings.features'));

            $this->assertSame($combo['employee'], $this->config->get('features.employee_seller_enabled'));
            $this->assertSame($combo['marketplace'], $this->config->get('features.marketplace_seller_enabled'));
            $this->assertSame($combo['online'], $this->config->get('features.online_customer_enabled'));
            $this->assertSame($combo['offline'], $this->config->get('features.offline_customer_enabled'));

            // Existing accounts and memberships remain untouched.
            $this->assertTrue(User::query()->whereKey($employeeSeller->id)->where('role', 'staff')->exists());
            $this->assertTrue(BusinessMembership::query()->where('user_id', $employeeSeller->id)->where('is_active', true)->exists());
            $this->assertTrue(User::query()->whereKey($marketplaceSeller->id)->where('role', 'seller')->exists());
            $this->assertTrue(User::query()->whereKey($customer->id)->where('role', 'customer')->exists());
        }
    }

    public function test_extended_shop_settings_fields_persist_across_refresh(): void
    {
        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($owner);

        $this->actingAs($owner)->put(route('admin.settings.shop.update'), [
            'currency' => 'BDT',
            'currency_symbol' => '৳',
            'timezone' => 'Asia/Dhaka',
            'delivery_fee' => '0.00',
            'free_shipping_threshold' => '1500.00',
            'low_stock_threshold' => '8',
            'cod_enabled' => '1',
            'tax_percentage' => '1.00',
            'delivery_zones_info' => 'Dhaka Metro',
            'store_address' => 'Banani, Dhaka',
            'customer_support_phone' => '+8801700000000',
        ])->assertRedirect(route('admin.settings.shop'));

        $this->config->resetCache();

        $this->assertSame('BDT', $this->config->get('shop.currency'));
        $this->assertSame('Asia/Dhaka', $this->config->get('shop.timezone'));
        $this->assertSame(0, $this->config->get('shop.delivery_fee_minor'));
        $this->assertSame(150000, $this->config->get('shop.free_shipping_threshold_minor'));
        $this->assertSame(8, $this->config->get('shop.low_stock_threshold'));
        $this->assertSame('1.00', $this->config->get('shop.tax_percentage'));
        $this->assertSame('Dhaka Metro', $this->config->get('shop.delivery_zones_info'));

        $this->actingAs($owner)->get(route('admin.settings.shop'))
            ->assertOk()
            ->assertSee('Asia/Dhaka')
            ->assertSee('Dhaka Metro')
            ->assertSee('Banani, Dhaka');
    }
}
