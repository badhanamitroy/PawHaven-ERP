<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_migration_identifiers_respect_mysql_64_char_limit(): void
    {
        $files = glob(database_path('migrations/*.php'));
        $this->assertNotFalse($files);
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $src = file_get_contents($file);
            $this->assertNotFalse($src);

            if (preg_match_all("/Schema::(?:create|table)\s*\(\s*'([^']+)'(.*?)\n\s*\}\s*\)\s*;/s", $src, $blocks, PREG_SET_ORDER)) {
                foreach ($blocks as $block) {
                    $table = $block[1];
                    $body = $block[2];

                    if (preg_match_all("/->(index|unique)\s*\(\s*\[([^\]]+)\]\s*\)/", $body, $idxs, PREG_SET_ORDER)) {
                        foreach ($idxs as $idx) {
                            preg_match_all("/'([^']+)'/", $idx[2], $cols);
                            $generated = $table.'_'.implode('_', $cols[1]).'_'.$idx[1];
                            $this->assertLessThanOrEqual(
                                64,
                                strlen($generated),
                                "Migration [".basename($file)."] auto-generated identifier [{$generated}] exceeds 64 chars."
                            );
                        }
                    }

                    if (preg_match_all("/->(?:index|unique|foreign)\s*\([^;]+,\s*'([^']+)'\s*\)/", $body, $exps, PREG_SET_ORDER)) {
                        foreach ($exps as $exp) {
                            $this->assertLessThanOrEqual(
                                64,
                                strlen($exp[1]),
                                "Migration [".basename($file)."] explicit identifier [{$exp[1]}] exceeds 64 chars."
                            );
                        }
                    }
                }
            }
        }
    }

    public function test_careers_otp_short_index_and_recent_migrations_rollback_and_reapply(): void
    {
        $this->assertTrue(Schema::hasIndex('employment_offer_otp_challenges', 'eo_otp_offer_exp_cons_inv_idx'));

        $exitRollback = Artisan::call('migrate:rollback', ['--step' => 15, '--force' => true]);
        $this->assertSame(0, $exitRollback);

        $exitMigrate = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $exitMigrate);

        $this->assertTrue(Schema::hasTable('in_app_notifications'));
        $this->assertTrue(Schema::hasColumn('users', 'suspended_at'));
        $this->assertTrue(Schema::hasIndex('employment_offer_otp_challenges', 'eo_otp_offer_exp_cons_inv_idx'));
    }
}
