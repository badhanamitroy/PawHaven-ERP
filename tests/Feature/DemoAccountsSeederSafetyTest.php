<?php

namespace Tests\Feature;

use Database\Seeders\DemoAccountsSeeder;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class DemoAccountsSeederSafetyTest extends TestCase
{
    #[Test]
    public function demo_account_setup_is_rejected_outside_the_isolated_testing_environment(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('restricted to an isolated testing environment');

            (new DemoAccountsSeeder)->run();
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    #[Test]
    public function demo_account_setup_requires_explicit_demo_passwords_even_in_testing_environment(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PAWHAVEN_DEMO_ADMIN_PASSWORD');

        (new DemoAccountsSeeder)->run();
    }
}
