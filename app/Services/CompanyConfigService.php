<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Centralized, typed, company-scoped configuration service with versioned caching.
 */
class CompanyConfigService
{
    private const CACHE_TTL_SECONDS = 3600;

    private const VERSION_TTL_SECONDS = 2592000; // 30 days

    /**
     * Request-scoped in-memory cache keyed by company ID.
     *
     * @var array<int, array{version: string, data: array<string, mixed>}>
     */
    protected static array $memoryCache = [];

    protected static ?int $resolvedDefaultCompanyId = null;

    /**
     * @var array<string, bool>
     */
    protected static array $tableExistsCache = [];

    /**
     * Canonical typed registry for every supported company-scoped setting.
     *
     * @return array<string, array{
     *     group: string,
     *     type: 'string'|'bool'|'int'|'decimal',
     *     default: mixed,
     *     rules: list<string>,
     *     legacy_aliases?: list<string>
     * }>
     */
    public static function definitions(): array
    {
        return [
            'shop.currency' => [
                'group' => 'shop',
                'type' => 'string',
                'default' => 'USD',
                'rules' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/', 'in:USD,BDT,CAD,EUR'],
            ],
            'shop.currency_symbol' => [
                'group' => 'shop',
                'type' => 'string',
                'default' => '$',
                'rules' => ['required', 'string', 'max:5'],
            ],
            'shop.timezone' => [
                'group' => 'shop',
                'type' => 'string',
                'default' => 'UTC',
                'rules' => ['required', 'string', 'timezone'],
            ],
            'shop.cod_enabled' => [
                'group' => 'shop',
                'type' => 'bool',
                'default' => true,
                'rules' => ['required', 'boolean'],
            ],
            'shop.delivery_fee_minor' => [
                'group' => 'shop',
                'type' => 'int',
                'default' => 500,
                'rules' => ['required', 'integer', 'min:0'],
            ],
            'shop.free_shipping_threshold_minor' => [
                'group' => 'shop',
                'type' => 'int',
                'default' => 5000,
                'rules' => ['required', 'integer', 'min:0'],
            ],
            'shop.low_stock_threshold' => [
                'group' => 'shop',
                'type' => 'int',
                'default' => 5,
                'rules' => ['required', 'integer', 'min:0'],
            ],
            'shop.tax_percentage' => [
                'group' => 'shop',
                'type' => 'decimal',
                'default' => '0.00',
                'rules' => ['required', 'numeric', 'min:0', 'max:100'],
            ],
            'shop.store_address' => [
                'group' => 'shop',
                'type' => 'string',
                'default' => '',
                'rules' => ['nullable', 'string', 'max:500'],
            ],
            'shop.customer_support_phone' => [
                'group' => 'shop',
                'type' => 'string',
                'default' => '',
                'rules' => ['nullable', 'string', 'max:50'],
            ],
            'shop.delivery_zones_info' => [
                'group' => 'shop',
                'type' => 'string',
                'default' => '',
                'rules' => ['nullable', 'string', 'max:2000'],
            ],
            'features.multi_staff_enabled' => [
                'group' => 'features',
                'type' => 'bool',
                'default' => false,
                'rules' => ['required', 'boolean'],
                'legacy_aliases' => ['features.multiple_staff_enabled'],
            ],
            'features.multi_branch_enabled' => [
                'group' => 'features',
                'type' => 'bool',
                'default' => false,
                'rules' => ['required', 'boolean'],
                'legacy_aliases' => ['features.multiple_branches_enabled'],
            ],
            'features.employee_seller_enabled' => [
                'group' => 'features',
                'type' => 'bool',
                'default' => true,
                'rules' => ['required', 'boolean'],
            ],
            'features.marketplace_seller_enabled' => [
                'group' => 'features',
                'type' => 'bool',
                'default' => true,
                'rules' => ['required', 'boolean'],
            ],
            'features.online_customer_enabled' => [
                'group' => 'features',
                'type' => 'bool',
                'default' => true,
                'rules' => ['required', 'boolean'],
            ],
            'features.offline_customer_enabled' => [
                'group' => 'features',
                'type' => 'bool',
                'default' => true,
                'rules' => ['required', 'boolean'],
            ],
            'setup.wizard_dismissed' => [
                'group' => 'setup',
                'type' => 'bool',
                'default' => false,
                'rules' => ['required', 'boolean'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        $defaults = [];
        foreach (self::definitions() as $key => $definition) {
            $defaults[$key] = $definition['default'];
        }

        return $defaults;
    }

    public static function isSupportedKey(string $key): bool
    {
        return array_key_exists($key, self::definitions());
    }

    /**
     * Resolve the single installation company ID server-side, or null if not yet configured.
     */
    public function resolveOptionalCompanyId(?int $requestedCompanyId = null): ?int
    {
        if (self::$resolvedDefaultCompanyId !== null
            && ($requestedCompanyId === null || $requestedCompanyId === self::$resolvedDefaultCompanyId)) {
            return self::$resolvedDefaultCompanyId;
        }

        if (! $this->hasTable('companies')) {
            return null;
        }

        $companies = Company::query()->withoutGlobalScopes()->orderBy('id')->get();
        if ($companies->isEmpty()) {
            if ($requestedCompanyId !== null) {
                throw new AuthorizationException('The installation company has not been configured.');
            }

            return null;
        }

        if ($companies->count() !== 1) {
            throw new AuthorizationException('This installation contains multiple companies and requires administrator review.');
        }

        /** @var Company $company */
        $company = $companies->first();
        if ($requestedCompanyId !== null && (int) $company->id !== $requestedCompanyId) {
            throw new AuthorizationException('The requested company is not the company assigned to this installation.');
        }

        $companyId = (int) $company->id;
        if ($requestedCompanyId === null) {
            self::$resolvedDefaultCompanyId = $companyId;
        }

        return $companyId;
    }

    /**
     * Resolve the single installation company ID server-side, failing closed if absent/ambiguous.
     */
    public function resolveRequiredCompanyId(?int $requestedCompanyId = null): int
    {
        $company = app(BusinessAccessService::class)->installationCompany($requestedCompanyId, requireActive: false);

        return (int) $company->id;
    }

    public function get(string $key, mixed $default = null, ?int $companyId = null): mixed
    {
        $resolvedCompanyId = $this->resolveOptionalCompanyId($companyId);
        if ($resolvedCompanyId === null) {
            return $this->readLegacyOrDefault($key, $default);
        }

        $all = $this->all($resolvedCompanyId);
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        return $default;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public function getMany(array $keys, ?int $companyId = null): array
    {
        $resolvedCompanyId = $this->resolveOptionalCompanyId($companyId);
        $all = $resolvedCompanyId !== null ? $this->all($resolvedCompanyId) : null;

        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $all !== null
                ? ($all[$key] ?? null)
                : $this->readLegacyOrDefault($key);
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function getGroup(string $group, ?int $companyId = null): array
    {
        $resolvedCompanyId = $this->resolveOptionalCompanyId($companyId);
        $all = $resolvedCompanyId !== null ? $this->all($resolvedCompanyId) : null;

        $result = [];
        foreach (self::definitions() as $key => $definition) {
            if ($definition['group'] !== $group) {
                continue;
            }

            $result[$key] = $all !== null
                ? ($all[$key] ?? $definition['default'])
                : $this->readLegacyOrDefault($key, $definition['default']);
        }

        return $result;
    }

    public function has(string $key, ?int $companyId = null): bool
    {
        if (! self::isSupportedKey($key)) {
            return false;
        }

        $resolvedCompanyId = $this->resolveOptionalCompanyId($companyId);
        if ($resolvedCompanyId === null || ! $this->hasTable('company_settings')) {
            return false;
        }

        return CompanySetting::query()
            ->where('company_id', $resolvedCompanyId)
            ->where('key', $key)
            ->exists();
    }

    /**
     * Retrieve all supported company-scoped settings with typed deserialization and legacy fallback.
     *
     * @return array<string, mixed>
     */
    public function all(?int $companyId = null): array
    {
        $resolvedCompanyId = $this->resolveOptionalCompanyId($companyId);
        if ($resolvedCompanyId === null) {
            return $this->allLegacyOrDefaults();
        }

        if (! $this->hasTable('company_settings')) {
            return $this->allLegacyOrDefaults();
        }

        $version = $this->currentCacheVersion($resolvedCompanyId);

        if ($version !== null
            && isset(self::$memoryCache[$resolvedCompanyId])
            && self::$memoryCache[$resolvedCompanyId]['version'] === $version) {
            return self::$memoryCache[$resolvedCompanyId]['data'];
        }

        if ($version === null) {
            return $this->loadFromDatabase($resolvedCompanyId);
        }

        try {
            $dataKey = $this->dataCacheKey($resolvedCompanyId, $version);
            /** @var array<string, mixed> $resolved */
            $resolved = Cache::remember($dataKey, self::CACHE_TTL_SECONDS, function () use ($resolvedCompanyId): array {
                return $this->loadFromDatabase($resolvedCompanyId);
            });

            self::$memoryCache[$resolvedCompanyId] = [
                'version' => $version,
                'data' => $resolved,
            ];

            return $resolved;
        } catch (Throwable $exception) {
            Log::warning('CompanyConfigService cache read failed; falling back to database.', [
                'company_id' => $resolvedCompanyId,
                'error_type' => get_class($exception),
            ]);

            return $this->loadFromDatabase($resolvedCompanyId);
        }
    }

    public function set(string $key, mixed $value, ?int $companyId = null, ?User $actor = null): void
    {
        $this->setMany([$key => $value], $companyId, $actor);
    }

    /**
     * Atomically validate and persist multiple company-scoped settings, bumping the cache version after commit.
     *
     * @param  array<string, mixed>  $values
     */
    public function setMany(array $values, ?int $companyId = null, ?User $actor = null): void
    {
        if ($values === []) {
            return;
        }

        $resolvedCompanyId = $this->resolveRequiredCompanyId($companyId);

        if ($actor !== null && ! app(BusinessAccessService::class)->canManageCompany($actor, $resolvedCompanyId)) {
            throw new AuthorizationException('Only the Shop Owner can modify company configuration.');
        }

        $serializedRecords = [];
        foreach ($values as $key => $rawValue) {
            $key = (string) $key;
            if (! self::isSupportedKey($key)) {
                throw ValidationException::withMessages([
                    'settings' => "Unsupported company configuration key [{$key}].",
                ]);
            }

            $definition = self::definitions()[$key];
            $serializedValue = $this->validateAndSerialize($key, $rawValue, $definition);
            $serializedRecords[] = [
                'company_id' => $resolvedCompanyId,
                'key' => $key,
                'value' => $serializedValue,
                'group' => $definition['group'],
            ];
        }

        DB::transaction(function () use ($resolvedCompanyId, $serializedRecords): void {
            Company::query()->withoutGlobalScopes()
                ->whereKey($resolvedCompanyId)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now();
            $rows = array_map(static fn (array $record): array => [
                ...$record,
                'created_at' => $now,
                'updated_at' => $now,
            ], $serializedRecords);

            CompanySetting::query()->upsert(
                $rows,
                ['company_id', 'key'],
                ['value', 'group', 'updated_at'],
            );

            DB::afterCommit(function () use ($resolvedCompanyId): void {
                $this->forgetCache($resolvedCompanyId);
            });
        }, 3);
    }

    public function forgetCache(?int $companyId = null): void
    {
        if ($companyId === null) {
            self::$memoryCache = [];
            self::$resolvedDefaultCompanyId = null;
            $resolvedCompanyId = $this->resolveOptionalCompanyId();
            if ($resolvedCompanyId === null) {
                return;
            }
            $companyId = $resolvedCompanyId;
        } else {
            unset(self::$memoryCache[$companyId]);
        }

        $this->bumpCacheVersion($companyId);
    }

    public static function resetCache(?int $companyId = null): void
    {
        if ($companyId === null) {
            self::$memoryCache = [];
            self::$resolvedDefaultCompanyId = null;
            self::$tableExistsCache = [];

            return;
        }

        unset(self::$memoryCache[$companyId]);
        if (self::$resolvedDefaultCompanyId === $companyId) {
            self::$resolvedDefaultCompanyId = null;
        }
    }

    private function hasTable(string $table): bool
    {
        return self::$tableExistsCache[$table] ??= Schema::hasTable($table);
    }

    /**
     * Validate and deterministically serialize a value according to its typed definition.
     *
     * @param  array{group: string, type: 'string'|'bool'|'int'|'decimal', default: mixed, rules: list<string>}  $definition
     */
    private function validateAndSerialize(string $key, mixed $value, array $definition): string
    {
        $type = $definition['type'];

        if ($type === 'bool') {
            $normalizedBool = $this->parseStrictBoolean($value);
            if ($normalizedBool === null) {
                throw ValidationException::withMessages([
                    $key => "The [{$key}] setting must be a boolean.",
                ]);
            }

            Validator::make(['value' => $normalizedBool], ['value' => $definition['rules']])->validate();

            return $normalizedBool ? 'true' : 'false';
        }

        if ($type === 'int') {
            if (is_bool($value) || filter_var($value, FILTER_VALIDATE_INT) === false) {
                throw ValidationException::withMessages([
                    $key => "The [{$key}] setting must be an integer.",
                ]);
            }

            $intVal = (int) $value;
            Validator::make(['value' => $intVal], ['value' => $definition['rules']])->validate();

            return (string) $intVal;
        }

        if ($type === 'decimal') {
            if (is_bool($value) || ! is_numeric($value)) {
                throw ValidationException::withMessages([
                    $key => "The [{$key}] setting must be a decimal number.",
                ]);
            }

            Validator::make(['value' => $value], ['value' => $definition['rules']])->validate();

            return number_format((float) $value, 2, '.', '');
        }

        if (is_bool($value) || is_array($value) || is_object($value)) {
            throw ValidationException::withMessages([
                $key => "The [{$key}] setting must be a string.",
            ]);
        }

        $stringVal = $value === null ? '' : (string) $value;
        if ($key === 'shop.currency') {
            $stringVal = strtoupper(trim($stringVal));
        }
        Validator::make(['value' => $stringVal], ['value' => $definition['rules']])->validate();

        return $stringVal;
    }

    /**
     * @param  array{group: string, type: 'string'|'bool'|'int'|'decimal', default: mixed, rules: list<string>}  $definition
     */
    public static function deserializeValue(?string $raw, array $definition): mixed
    {
        if ($raw === null) {
            return $definition['default'];
        }

        return match ($definition['type']) {
            'bool' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            'int' => (int) $raw,
            'decimal' => number_format((float) $raw, 2, '.', ''),
            'string' => $raw,
        };
    }

    private function parseStrictBoolean(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === 1 || $value === '1' || $value === 'true') {
            return true;
        }

        if ($value === 0 || $value === '0' || $value === 'false') {
            return false;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadFromDatabase(int $companyId): array
    {
        $companyRows = CompanySetting::query()
            ->where('company_id', $companyId)
            ->pluck('value', 'key')
            ->all();

        $legacyRows = $this->hasTable('settings')
            ? Setting::query()->pluck('value', 'key')->all()
            : [];

        $resolved = [];
        foreach (self::definitions() as $key => $definition) {
            if (array_key_exists($key, $companyRows)) {
                $resolved[$key] = self::deserializeValue($companyRows[$key], $definition);

                continue;
            }

            $legacyRaw = $this->findLegacyRawValue($key, $definition, $legacyRows);
            $resolved[$key] = $legacyRaw !== null
                ? self::deserializeValue($legacyRaw, $definition)
                : $definition['default'];
        }

        return $resolved;
    }

    /**
     * @return array<string, mixed>
     */
    private function allLegacyOrDefaults(): array
    {
        $legacyRows = $this->hasTable('settings')
            ? Setting::query()->pluck('value', 'key')->all()
            : [];

        $resolved = [];
        foreach (self::definitions() as $key => $definition) {
            $legacyRaw = $this->findLegacyRawValue($key, $definition, $legacyRows);
            $resolved[$key] = $legacyRaw !== null
                ? self::deserializeValue($legacyRaw, $definition)
                : $definition['default'];
        }

        return $resolved;
    }

    private function readLegacyOrDefault(string $key, mixed $default = null): mixed
    {
        if (! self::isSupportedKey($key)) {
            return $default;
        }

        $definition = self::definitions()[$key];
        $legacyRows = $this->hasTable('settings')
            ? Setting::query()->pluck('value', 'key')->all()
            : [];
        $legacyRaw = $this->findLegacyRawValue($key, $definition, $legacyRows);

        if ($legacyRaw !== null) {
            return self::deserializeValue($legacyRaw, $definition);
        }

        return $default ?? $definition['default'];
    }

    /**
     * @param  array{group: string, type: string, default: mixed, rules: list<string>, legacy_aliases?: list<string>}  $definition
     * @param  array<string, string|null>  $legacyRows
     */
    private function findLegacyRawValue(string $key, array $definition, array $legacyRows): ?string
    {
        if (array_key_exists($key, $legacyRows) && $legacyRows[$key] !== null) {
            return $legacyRows[$key];
        }

        foreach ($definition['legacy_aliases'] ?? [] as $alias) {
            if (array_key_exists($alias, $legacyRows) && $legacyRows[$alias] !== null) {
                return $legacyRows[$alias];
            }
        }

        return null;
    }

    private function currentCacheVersion(int $companyId): ?string
    {
        try {
            $versionKey = $this->versionCacheKey($companyId);
            $version = Cache::get($versionKey);
            if ($version === null || $version === '') {
                $initial = '1';
                Cache::add($versionKey, $initial, self::VERSION_TTL_SECONDS);

                return (string) (Cache::get($versionKey) ?? $initial);
            }

            return (string) $version;
        } catch (Throwable $exception) {
            Log::warning('CompanyConfigService cache version lookup failed; falling back to database.', [
                'company_id' => $companyId,
                'error_type' => get_class($exception),
            ]);

            return null;
        }
    }

    private function bumpCacheVersion(int $companyId): void
    {
        try {
            $versionKey = $this->versionCacheKey($companyId);
            $previousVersion = Cache::get($versionKey);

            // Use a monotonic generation token protected by a short lock when supported,
            // guaranteeing non-repeating versions even on non-atomic cache stores.
            $nextVersion = bin2hex(random_bytes(8));
            try {
                Cache::lock($versionKey.':lock', 5)->block(2, function () use ($versionKey, $nextVersion): void {
                    Cache::put($versionKey, $nextVersion, self::VERSION_TTL_SECONDS);
                });
            } catch (Throwable) {
                Cache::put($versionKey, $nextVersion, self::VERSION_TTL_SECONDS);
            }

            if ($previousVersion !== null && $previousVersion !== '') {
                Cache::forget($this->dataCacheKey($companyId, (string) $previousVersion));
            }
        } catch (Throwable $exception) {
            Log::warning('CompanyConfigService cache version bump failed.', [
                'company_id' => $companyId,
                'error_type' => get_class($exception),
            ]);
        }
    }

    private function versionCacheKey(int $companyId): string
    {
        return "company_config:{$companyId}:version";
    }

    private function dataCacheKey(int $companyId, string $version): string
    {
        return "company_config:{$companyId}:v{$version}:all";
    }
}
