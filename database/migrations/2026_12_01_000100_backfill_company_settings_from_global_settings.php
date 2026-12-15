<?php

use App\Services\CompanyConfigBackfillService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(CompanyConfigBackfillService::class)->backfillPending();
    }

    public function down(): void
    {
        // Non-destructive rollback: original global settings remain untouched.
        if (\Illuminate\Support\Facades\Schema::hasTable('settings')) {
            \Illuminate\Support\Facades\DB::table('settings')
                ->whereIn('key', [
                    CompanyConfigBackfillService::STATUS_KEY,
                    CompanyConfigBackfillService::UNRESOLVED_KEY,
                ])
                ->delete();
        }
    }
};
