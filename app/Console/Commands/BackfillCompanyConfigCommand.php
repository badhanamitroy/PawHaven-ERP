<?php

namespace App\Console\Commands;

use App\Services\CompanyConfigBackfillService;
use Illuminate\Console\Command;
use Throwable;

class BackfillCompanyConfigCommand extends Command
{
    protected $signature = 'pawhaven:backfill-company-config {--inspect : Inspect backfill status without modifying data}';

    protected $description = 'Inspect or idempotently backfill legacy global shop/feature settings into company_settings.';

    public function handle(CompanyConfigBackfillService $backfill): int
    {
        if ((bool) $this->option('inspect')) {
            $report = $backfill->inspect();
            $this->line('Mode: inspection (read-only)');
            $this->line('Status: '.$report['status']);
            $this->line('Company Count: '.$report['company_count']);
            $this->line('Company ID: '.($report['company_id'] ?? 'none'));
            $this->line('Values Preserved: '.$report['preserved_count']);
            $this->line('Pending Imports: '.$report['pending_import_count']);
            $this->line('Unresolved Conflicts: '.count($report['unresolved']));

            foreach ($report['unresolved'] as $conflict) {
                $this->warn("Conflict: {$conflict['key']} ({$conflict['primary']}) vs {$conflict['alias']} ({$conflict['alias_value']})");
            }
            foreach ($report['errors'] as $error) {
                $this->error($error);
            }

            return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
        }

        try {
            $report = $backfill->backfillPending();
            $this->line('Status: '.$report['status']);
            $this->line('Company ID: '.($report['company_id'] ?? 'none'));
            $this->line('Values Preserved: '.$report['preserved']);
            $this->line('Values Imported: '.$report['imported']);
            $this->line('Unresolved Conflicts: '.count($report['unresolved']));

            foreach ($report['unresolved'] as $conflict) {
                $this->warn("Conflict: {$conflict['key']} ({$conflict['primary']}) vs {$conflict['alias']} ({$conflict['alias_value']})");
            }

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error('Status: failed');
            $this->error('Errors: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}
