<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InertiaFoundationSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_foundation_smoke_test_renders_inertia_page_with_seo_meta(): void
    {
        $response = $this->get(route('foundation.smoke-test'));

        $response->assertOk();
        $response->assertSee('<title inertia>Foundation Smoke Test', false);
        $response->assertSee('rel="canonical"', false);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('FoundationSmokeTest')
            ->has('brand.name')
            ->where('auth.user', null)
            ->where('stack.inertia', 'v3')
            ->where('meta.title', 'Foundation Smoke Test')
        );
    }

    public function test_existing_blade_storefront_remains_unaffected(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertDontSee('FoundationSmokeTest');
    }
}
