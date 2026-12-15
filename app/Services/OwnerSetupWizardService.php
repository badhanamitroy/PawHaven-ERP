<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Schema;

class OwnerSetupWizardService
{
    public function __construct(
        private readonly BusinessAccessService $businessAccess,
        private readonly CompanyConfigService $companyConfig,
    ) {}

    public function canAccess(User $user): bool
    {
        return $this->businessAccess->isShopOwner($user)
            || $this->businessAccess->isInitialSetupAdmin($user);
    }

    public function authorizeOwner(User $user): ?Company
    {
        if (! $this->canAccess($user)) {
            throw new AuthorizationException('Only the Shop Owner can access the Setup Wizard.');
        }

        return Company::query()->withoutGlobalScopes()->orderBy('id')->first();
    }

    /**
     * @return array{
     *     company: Company|null,
     *     steps: array<int, array{
     *         key: string,
     *         title: string,
     *         why: string,
     *         completed: bool,
     *         optional: bool,
     *         action_label: string,
     *         action_url: string,
     *         detail: string
     *     }>,
     *     required_completed: int,
     *     required_total: int,
     *     total_completed: int,
     *     total_steps: int,
     *     progress_percent: int,
     *     is_ready: bool,
     *     is_dismissed: bool
     * }
     */
    public function stateFor(User $user): array
    {
        $company = $this->authorizeOwner($user);
        $companyId = $company?->getKey();

        $companyComplete = $company instanceof Company
            && $company->is_active
            && filled($company->name)
            && (filled($company->contact_email) || filled($company->phone) || filled($company->address));

        $branchCount = $companyId !== null
            ? Branch::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->count()
            : 0;
        $branchComplete = $branchCount > 0;

        $currencyConfigured = $companyId !== null
            && CompanySetting::query()
                ->where('company_id', $companyId)
                ->where('key', 'shop.currency')
                ->exists();
        $shopComplete = $currencyConfigured
            && filled($this->companyConfig->get('shop.currency', null, $companyId));

        $publishedProductsCount = $companyId !== null
            ? Product::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('is_published', true)
                ->whereNull('archived_at')
                ->count()
            : 0;
        $productComplete = $publishedProductsCount > 0;

        $staffCount = $companyId !== null
            ? BusinessMembership::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->whereIn('role', [BusinessAccessService::MANAGER, BusinessAccessService::EMPLOYEE_SELLER])
                ->count()
            : 0;
        $staffComplete = $staffCount > 0;

        $storagePath = public_path('storage');
        $storageLinked = file_exists($storagePath) && (is_link($storagePath) || is_dir($storagePath));
        $mailConfigured = filled(config('mail.from.address'));
        $coreTablesReady = Schema::hasTable('companies') && Schema::hasTable('branches') && Schema::hasTable('products');
        $readinessComplete = $companyComplete && $branchComplete && $shopComplete && $productComplete
            && $coreTablesReady && $storageLinked && $mailConfigured;

        $steps = [
            [
                'key' => 'company_profile',
                'title' => 'Company Profile',
                'why' => 'Establishes your business name, receipt identity, and customer contact details.',
                'completed' => $companyComplete,
                'optional' => false,
                'action_label' => $companyComplete ? 'Review Company Profile' : 'Complete Company Profile',
                'action_url' => route('admin.business.index'),
                'detail' => $company instanceof Company
                    ? $company->name.($companyComplete ? ' (Configured)' : ' (Add email, phone, or address)')
                    : 'No active company record yet.',
            ],
            [
                'key' => 'branch_configuration',
                'title' => 'Branch Configuration',
                'why' => 'Active branches scope inventory, employee POS sales, and order fulfilment.',
                'completed' => $branchComplete,
                'optional' => false,
                'action_label' => $branchComplete ? 'Manage Branches' : 'Add First Branch',
                'action_url' => route('admin.business.index'),
                'detail' => $branchComplete
                    ? "{$branchCount} active branch".($branchCount === 1 ? '' : 'es').' configured.'
                    : 'Create at least one active branch location.',
            ],
            [
                'key' => 'shop_configuration',
                'title' => 'Shop Configuration',
                'why' => 'Sets your store currency, delivery fee rules, tax percentage, and COD checkout.',
                'completed' => $shopComplete,
                'optional' => false,
                'action_label' => $shopComplete ? 'Review Shop Settings' : 'Configure Shop Settings',
                'action_url' => route('admin.settings.shop'),
                'detail' => $shopComplete
                    ? 'Currency: '.(string) $this->companyConfig->get('shop.currency', 'USD', $companyId)
                    : 'Save your Shop & Delivery configuration.',
            ],
            [
                'key' => 'first_product',
                'title' => 'First Product',
                'why' => 'Published products power your online Pet Shop storefront and Employee POS.',
                'completed' => $productComplete,
                'optional' => false,
                'action_label' => $productComplete ? 'View Products' : 'Add First Product',
                'action_url' => $productComplete ? route('admin.products.index') : route('admin.products.create'),
                'detail' => $productComplete
                    ? "{$publishedProductsCount} published product".($publishedProductsCount === 1 ? '' : 's').' live.'
                    : 'Publish at least one product to open your shop.',
            ],
            [
                'key' => 'staff_setup',
                'title' => 'Staff Setup',
                'why' => 'Optional: onboard Branch Managers or Employee Sellers if you operate with a team.',
                'completed' => $staffComplete,
                'optional' => true,
                'action_label' => $staffComplete ? 'Manage Staff' : 'Configure Staff (Optional)',
                'action_url' => route('admin.business.index'),
                'detail' => $staffComplete
                    ? "{$staffCount} active staff member".($staffCount === 1 ? '' : 's').' assigned.'
                    : 'Optional — single-owner operation is supported without staff.',
            ],
            [
                'key' => 'final_readiness',
                'title' => 'Final Readiness Check',
                'why' => 'Verifies storage links, mail sender configuration, and required store setup.',
                'completed' => $readinessComplete,
                'optional' => false,
                'action_label' => 'Open System Health',
                'action_url' => route('admin.system.index'),
                'detail' => $readinessComplete
                    ? 'All core checks and required setup steps passed.'
                    : 'Complete required steps and verify storage/mail in System Health.',
            ],
        ];

        $requiredSteps = array_values(array_filter($steps, fn (array $step): bool => ! $step['optional']));
        $requiredCompleted = count(array_filter($requiredSteps, fn (array $step): bool => $step['completed']));
        $requiredTotal = count($requiredSteps);
        $totalCompleted = count(array_filter($steps, fn (array $step): bool => $step['completed']));
        $totalSteps = count($steps);
        $progressPercent = (int) round(($requiredCompleted / $requiredTotal) * 100);

        $isDismissed = $companyId !== null
            && (bool) $this->companyConfig->get('setup.wizard_dismissed', false, $companyId);

        return [
            'company' => $company,
            'steps' => $steps,
            'required_completed' => $requiredCompleted,
            'required_total' => $requiredTotal,
            'total_completed' => $totalCompleted,
            'total_steps' => $totalSteps,
            'progress_percent' => $progressPercent,
            'is_ready' => $readinessComplete,
            'is_dismissed' => $isDismissed,
        ];
    }

    public function setDismissed(User $user, bool $dismissed): void
    {
        $company = $this->authorizeOwner($user);
        if (! $company instanceof Company) {
            return;
        }

        $this->companyConfig->setMany([
            'setup.wizard_dismissed' => $dismissed,
        ], (int) $company->getKey(), $user);
    }
}
