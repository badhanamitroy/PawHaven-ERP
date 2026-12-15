<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class CompanyConfigBackfillService
{
    public const STATUS_KEY = 'internal.company_settings_backfill_status';

    public const UNRESOLVED_KEY = 'internal.company_settings_backfill_unresolved';

    /**
     * Read-only inspection of current backfill state without mutating any data.
     *
     * @return array{
     *     status: string,
     *     company_count: int,
     *     company_id: int|null,
     *     pending_import_count: int,
     *     preserved_count: int,
     *     unresolved: list<array{key: string, primary: string|null, alias: string, alias_value: string|null}>,
     *     errors: list<string>
     * }
     */
    public function inspect(): array
    {
        if (! Schema::hasTable('companies') || ! Schema::hasTable('company_settings')) {
            return [
                'status' => 'missing_schema',
                'company_count' => 0,
                'company_id' => null,
                'pending_import_count' => 0,
                'preserved_count' => 0,
                'unresolved' => [],
                'errors' => ['Required tables (companies, company_settings) are not present.'],
            ];
        }

        $companies = Company::query()->withoutGlobalScopes()->orderBy('id')->get(['id']);
        $companyCount = $companies->count();

        if ($companyCount > 1) {
            return [
                'status' => 'invalid_company_count',
                'company_count' => $companyCount,
                'company_id' => null,
                'pending_import_count' => 0,
                'preserved_count' => 0,
                'unresolved' => [],
                'errors' => ["Found {$companyCount} companies; automatic backfill fails closed when multiple companies exist."],
            ];
        }

        if ($companyCount === 0) {
            $recordedStatus = $this->recordedStatus() ?? 'pending';

            return [
                'status' => $recordedStatus,
                'company_count' => 0,
                'company_id' => null,
                'pending_import_count' => $this->countLegacyImportCandidates(null)['imported'],
                'preserved_count' => 0,
                'unresolved' => $this->detectAliasConflicts(),
                'errors' => [],
            ];
        }

        $companyId = (int) $companies->first()->id;
        $plan = $this->countLegacyImportCandidates($companyId);

        return [
            'status' => $this->recordedStatus() ?? ($plan['imported'] > 0 ? 'pending' : 'completed'),
            'company_count' => 1,
            'company_id' => $companyId,
            'pending_import_count' => $plan['imported'],
            'preserved_count' => $plan['preserved'],
            'unresolved' => $this->detectAliasConflicts(),
            'errors' => [],
        ];
    }

    /**
     * Execute idempotent backfill for the installation, or persist pending state if 0 companies exist.
     *
     * @return array{
     *     status: string,
     *     company_id: int|null,
     *     imported: int,
     *     preserved: int,
     *     unresolved: list<array{key: string, primary: string|null, alias: string, alias_value: string|null}>,
     *     errors: list<string>
     * }
     */
    public function backfillPending(): array
    {
        if (! Schema::hasTable('companies') || ! Schema::hasTable('company_settings')) {
            throw new RuntimeException('Cannot backfill company settings before companies and company_settings tables exist.');
        }

        $companies = Company::query()->withoutGlobalScopes()->orderBy('id')->get();
        $count = $companies->count();

        if ($count > 1) {
            throw new RuntimeException("Company settings backfill aborted: found {$count} companies. Fail-closed policy prohibits arbitrary company assignment.");
        }

        if ($count === 0) {
            $this->recordInternalMetadata(self::STATUS_KEY, 'pending');
            Log::info('Company settings backfill marked as pending because no installation company exists yet.');

            return [
                'status' => 'pending',
                'company_id' => null,
                'imported' => 0,
                'preserved' => 0,
                'unresolved' => [],
                'errors' => [],
            ];
        }

        /** @var Company $company */
        $company = $companies->first();

        return $this->backfillForCompany($company);
    }

    /**
     * Idempotently backfill legacy global settings into a specific single installation company.
     *
     * @return array{
     *     status: string,
     *     company_id: int,
     *     imported: int,
     *     preserved: int,
     *     unresolved: list<array{key: string, primary: string|null, alias: string, alias_value: string|null}>,
     *     errors: list<string>
     * }
     */
    public function backfillForCompany(Company $company): array
    {
        $companyCount = Company::query()->withoutGlobalScopes()->count();
        if ($companyCount !== 1) {
            throw new RuntimeException("Company settings backfill aborted: expected exactly 1 company, found {$companyCount}.");
        }

        $result = DB::transaction(function () use ($company): array {
            Company::query()->withoutGlobalScopes()
                ->whereKey($company->id)
                ->lockForUpdate()
                ->firstOrFail();

            $legacyRows = Schema::hasTable('settings')
                ? Setting::query()->pluck('value', 'key')->all()
                : [];

            $existingKeys = CompanySetting::query()
                ->where('company_id', $company->id)
                ->pluck('value', 'key')
                ->all();

            $imported = 0;
            $preserved = 0;
            $unresolved = [];
            $now = now();
            $toInsert = [];

            foreach (CompanyConfigService::definitions() as $key => $definition) {
                $primaryLegacy = array_key_exists($key, $legacyRows) ? $legacyRows[$key] : null;
                $selectedRaw = $primaryLegacy;

                foreach ($definition['legacy_aliases'] ?? [] as $alias) {
                    if (! array_key_exists($alias, $legacyRows) || $legacyRows[$alias] === null) {
                        continue;
                    }

                    $aliasRaw = $legacyRows[$alias];
                    if ($primaryLegacy !== null && $this->valuesConflict($primaryLegacy, $aliasRaw, $definition['type'])) {
                        $unresolved[] = [
                            'key' => $key,
                            'primary' => $primaryLegacy,
                            'alias' => $alias,
                            'alias_value' => $aliasRaw,
                        ];
                    } elseif ($selectedRaw === null) {
                        $selectedRaw = $aliasRaw;
                    }
                }

                if (array_key_exists($key, $existingKeys)) {
                    $preserved++;

                    continue;
                }

                if ($selectedRaw === null) {
                    continue;
                }

                $toInsert[] = [
                    'company_id' => (int) $company->id,
                    'key' => $key,
                    'value' => $this->normalizeLegacyValue($selectedRaw, $definition),
                    'group' => $definition['group'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $imported++;
            }

            if ($toInsert !== []) {
                CompanySetting::query()->insertOrIgnore($toInsert);
            }

            $this->recordInternalMetadata(self::STATUS_KEY, 'completed');
            $this->recordInternalMetadata(
                self::UNRESOLVED_KEY,
                $unresolved === [] ? '[]' : (string) json_encode($unresolved, JSON_THROW_ON_ERROR),
            );

            if ($unresolved !== []) {
                Log::warning('Unresolved legacy feature flag alias conflicts detected during company config backfill.', [
                    'company_id' => $company->id,
                    'conflicts' => $unresolved,
                ]);
                if (Schema::hasTable('admin_audit_logs')) {
                    AdminAuditLog::record(
                        'company_config.backfill.conflicts',
                        'Detected conflicting legacy feature flag aliases during company configuration backfill.',
                        ['company_id' => $company->id, 'conflicts' => $unresolved],
                    );
                }
            }

            DB::afterCommit(function () use ($company): void {
                app(CompanyConfigService::class)->forgetCache((int) $company->id);
            });

            return [
                'status' => 'completed',
                'company_id' => (int) $company->id,
                'imported' => $imported,
                'preserved' => $preserved,
                'unresolved' => $unresolved,
                'errors' => [],
            ];
        }, 3);

        return $result;
    }

    /**
     * @return array{imported: int, preserved: int}
     */
    private function countLegacyImportCandidates(?int $companyId): array
    {
        $legacyRows = Schema::hasTable('settings')
            ? Setting::query()->pluck('value', 'key')->all()
            : [];

        $existingKeys = $companyId !== null
            ? CompanySetting::query()->where('company_id', $companyId)->pluck('key')->all()
            : [];
        $existingMap = array_flip($existingKeys);

        $imported = 0;
        $preserved = 0;

        foreach (CompanyConfigService::definitions() as $key => $definition) {
            if (isset($existingMap[$key])) {
                $preserved++;

                continue;
            }

            $hasValue = array_key_exists($key, $legacyRows) && $legacyRows[$key] !== null;
            if (! $hasValue) {
                foreach ($definition['legacy_aliases'] ?? [] as $alias) {
                    if (array_key_exists($alias, $legacyRows) && $legacyRows[$alias] !== null) {
                        $hasValue = true;
                        break;
                    }
                }
            }

            if ($hasValue) {
                $imported++;
            }
        }

        return ['imported' => $imported, 'preserved' => $preserved];
    }

    /**
     * @return list<array{key: string, primary: string|null, alias: string, alias_value: string|null}>
     */
    private function detectAliasConflicts(): array
    {
        if (! Schema::hasTable('settings')) {
            return [];
        }

        $legacyRows = Setting::query()->pluck('value', 'key')->all();
        $conflicts = [];

        foreach (CompanyConfigService::definitions() as $key => $definition) {
            if (! array_key_exists($key, $legacyRows) || $legacyRows[$key] === null) {
                continue;
            }

            foreach ($definition['legacy_aliases'] ?? [] as $alias) {
                if (! array_key_exists($alias, $legacyRows) || $legacyRows[$alias] === null) {
                    continue;
                }

                if ($this->valuesConflict($legacyRows[$key], $legacyRows[$alias], $definition['type'])) {
                    $conflicts[] = [
                        'key' => $key,
                        'primary' => $legacyRows[$key],
                        'alias' => $alias,
                        'alias_value' => $legacyRows[$alias],
                    ];
                }
            }
        }

        return $conflicts;
    }

    private function valuesConflict(string $a, string $b, string $type): bool
    {
        if ($type === 'bool') {
            return filter_var($a, FILTER_VALIDATE_BOOLEAN) !== filter_var($b, FILTER_VALIDATE_BOOLEAN);
        }

        return trim($a) !== trim($b);
    }

    /**
     * @param  array{type: 'string'|'bool'|'int'|'decimal'}  $definition
     */
    private function normalizeLegacyValue(string $raw, array $definition): string
    {
        return match ($definition['type']) {
            'bool' => filter_var($raw, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false',
            'int' => (string) (int) $raw,
            'decimal' => number_format((float) $raw, 2, '.', ''),
            'string' => $raw,
        };
    }

    private function recordedStatus(): ?string
    {
        if (! Schema::hasTable('settings')) {
            return null;
        }

        $val = Setting::query()->where('key', self::STATUS_KEY)->value('value');

        return is_string($val) && $val !== '' ? $val : null;
    }

    private function recordInternalMetadata(string $key, string $value): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        Setting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'group' => 'internal'],
        );
    }
}
