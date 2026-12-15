<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\CompanyConfigService;
use App\Services\CurrencyPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BusinessSettingController extends Controller
{
    public function shop(CompanyConfigService $companyConfig): View
    {
        $company = $this->authorizeShopOwner();

        return view('admin.settings.shop', [
            'settings' => $companyConfig->getGroup('shop', (int) $company->id),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function updateShop(Request $request, CompanyConfigService $companyConfig): RedirectResponse
    {
        $company = $this->authorizeShopOwner();

        $validated = $request->validate([
            'currency' => ['required', 'string', 'max:3', 'regex:/^[A-Za-z]{3}$/'],
            'currency_symbol' => ['required', 'string', 'max:5'],
            'timezone' => ['nullable', 'string', 'timezone'],
            'delivery_fee' => ['required', 'numeric', 'min:0', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'free_shipping_threshold' => ['required', 'numeric', 'min:0', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'cod_enabled' => ['nullable', 'boolean'],
            'store_address' => ['nullable', 'string', 'max:500'],
            'customer_support_phone' => ['nullable', 'string', 'max:50'],
            'delivery_zones_info' => ['nullable', 'string', 'max:2000'],
            'tax_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        app(CurrencyPolicy::class)->assertCanSet(strtoupper($validated['currency']));

        $deliveryFeeMinor = (int) round(((float) $validated['delivery_fee']) * 100);
        $thresholdMinor = (int) round(((float) $validated['free_shipping_threshold']) * 100);
        $timezone = $validated['timezone'] ?? (string) $companyConfig->get('shop.timezone', 'UTC', (int) $company->id);
        $lowStockThreshold = array_key_exists('low_stock_threshold', $validated) && $validated['low_stock_threshold'] !== null
            ? (int) $validated['low_stock_threshold']
            : (int) $companyConfig->get('shop.low_stock_threshold', 5, (int) $company->id);
        $deliveryZonesInfo = array_key_exists('delivery_zones_info', $validated)
            ? (string) ($validated['delivery_zones_info'] ?? '')
            : (string) $companyConfig->get('shop.delivery_zones_info', '', (int) $company->id);

        $companyConfig->setMany([
            'shop.currency' => strtoupper($validated['currency']),
            'shop.currency_symbol' => $validated['currency_symbol'],
            'shop.timezone' => $timezone,
            'shop.delivery_fee_minor' => $deliveryFeeMinor,
            'shop.free_shipping_threshold_minor' => $thresholdMinor,
            'shop.low_stock_threshold' => $lowStockThreshold,
            'shop.cod_enabled' => $request->boolean('cod_enabled'),
            'shop.store_address' => $validated['store_address'] ?? '',
            'shop.customer_support_phone' => $validated['customer_support_phone'] ?? '',
            'shop.delivery_zones_info' => $deliveryZonesInfo,
            'shop.tax_percentage' => (string) ($validated['tax_percentage'] ?? '0.00'),
        ], (int) $company->id, $request->user());

        AdminAuditLog::record(
            'settings.shop.update',
            'Updated shop and delivery commerce settings.',
            [
                'company_id' => $company->id,
                'currency' => strtoupper($validated['currency']),
                'delivery_fee_minor' => $deliveryFeeMinor,
                'cod_enabled' => $request->boolean('cod_enabled'),
            ]
        );

        return redirect()->route('admin.settings.shop')->with('success', 'Shop & Delivery settings saved successfully.');
    }

    public function features(CompanyConfigService $companyConfig): View
    {
        $company = $this->authorizeShopOwner();
        $branches = Branch::orderBy('name')->get();

        return view('admin.settings.features', [
            'settings' => $companyConfig->getGroup('features', (int) $company->id),
            'branches' => $branches,
        ]);
    }

    public function updateFeatures(Request $request, CompanyConfigService $companyConfig): RedirectResponse
    {
        $company = $this->authorizeShopOwner();
        $companyId = (int) $company->id;
        $multiStaff = $request->boolean('multi_staff_enabled');
        $multiBranch = $request->boolean('multi_branch_enabled');
        $employeeSeller = $request->has('employee_seller_enabled')
            ? $request->boolean('employee_seller_enabled')
            : (bool) $companyConfig->get('features.employee_seller_enabled', true, $companyId);
        $marketplaceSeller = $request->has('marketplace_seller_enabled')
            ? $request->boolean('marketplace_seller_enabled')
            : (bool) $companyConfig->get('features.marketplace_seller_enabled', true, $companyId);
        $onlineCustomer = $request->has('online_customer_enabled')
            ? $request->boolean('online_customer_enabled')
            : (bool) $companyConfig->get('features.online_customer_enabled', true, $companyId);
        $offlineCustomer = $request->has('offline_customer_enabled')
            ? $request->boolean('offline_customer_enabled')
            : (bool) $companyConfig->get('features.offline_customer_enabled', true, $companyId);

        $companyConfig->setMany([
            'features.multi_staff_enabled' => $multiStaff,
            'features.multi_branch_enabled' => $multiBranch,
            'features.employee_seller_enabled' => $employeeSeller,
            'features.marketplace_seller_enabled' => $marketplaceSeller,
            'features.online_customer_enabled' => $onlineCustomer,
            'features.offline_customer_enabled' => $offlineCustomer,
        ], $companyId, $request->user());

        AdminAuditLog::record(
            'settings.features.update',
            "Updated feature flags: multi-staff={$multiStaff}, multi-branch={$multiBranch}.",
            [
                'company_id' => $companyId,
                'multi_staff_enabled' => $multiStaff,
                'multi_branch_enabled' => $multiBranch,
                'employee_seller_enabled' => $employeeSeller,
                'marketplace_seller_enabled' => $marketplaceSeller,
                'online_customer_enabled' => $onlineCustomer,
                'offline_customer_enabled' => $offlineCustomer,
            ]
        );

        return redirect()->route('admin.settings.features')->with('success', 'Feature flags updated successfully.');
    }

    public function storeBranch(Request $request): RedirectResponse
    {
        $access = app(BusinessAccessService::class);
        $company = $access->installationCompany();
        abort_unless($access->canManageCompany($request->user(), (int) $company->id), 403);

        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:50', 'unique:branches,code'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $branch = DB::transaction(function () use ($company, $request, $validated): Branch {
            Company::query()->withoutGlobalScopes()->whereKey($company->id)->lockForUpdate()->firstOrFail();

            if (! (bool) app(CompanyConfigService::class)->get('features.multi_branch_enabled', false, (int) $company->id)
                && Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'Multiple branches are disabled. Enable multi-branch physical fulfillment in Feature Flags to create another branch.',
                ]);
            }

            return Branch::create([
                'company_id' => $company->id,
                'name' => $validated['name'],
                'code' => strtoupper($validated['code']),
                'address' => $validated['address'],
                'city' => $validated['city'],
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'is_active' => $request->boolean('is_active', true),
            ]);
        });

        AdminAuditLog::record(
            'branch.create',
            "Created branch '{$branch->name}' ({$branch->code}).",
            ['company_id' => $branch->company_id, 'branch_code' => $branch->code]
        );

        return redirect()->route('admin.settings.features')->with('success', "Branch '{$branch->name}' created successfully.");
    }

    public function destroyBranch(Branch $branch): RedirectResponse
    {
        $company = app(BusinessAccessService::class)->installationCompany((int) $branch->company_id);
        abort_unless(app(BusinessAccessService::class)->canManageCompany(request()->user(), (int) $company->id), 403);

        if ($branch->memberships()->exists()
            || Product::query()->where('branch_id', $branch->id)->exists()
            || Order::query()->where('branch_id', $branch->id)->exists()
            || Invitation::query()->where('branch_id', $branch->id)->exists()
            || AdminAuditLog::query()->where('branch_id', $branch->id)->exists()) {
            return redirect()->route('admin.settings.features')
                ->with('error', "Branch '{$branch->name}' is assigned to staff or business records and cannot be deleted.");
        }

        $name = $branch->name;
        DB::transaction(function () use ($branch, $company): void {
            Company::query()->withoutGlobalScopes()->whereKey($company->id)->lockForUpdate()->firstOrFail();
            $lockedBranch = Branch::query()->withoutGlobalScopes()->whereKey($branch->id)->lockForUpdate()->firstOrFail();
            if ($lockedBranch->memberships()->exists()
                || Product::query()->withoutGlobalScopes()->where('branch_id', $lockedBranch->id)->exists()
                || Order::query()->withoutGlobalScopes()->where('branch_id', $lockedBranch->id)->exists()
                || Invitation::query()->where('branch_id', $lockedBranch->id)->exists()
                || AdminAuditLog::query()->withoutGlobalScopes()->where('branch_id', $lockedBranch->id)->exists()) {
                abort(409, 'This branch is in use and cannot be deleted.');
            }
            $lockedBranch->delete();
        });

        AdminAuditLog::record(
            'branch.delete',
            "Deleted branch #{$branch->id}.",
            ['deleted_branch_id' => $branch->id, 'company_id' => $branch->company_id]
        );

        return redirect()->route('admin.settings.features')->with('success', "Branch '{$name}' deleted.");
    }

    private function authorizeShopOwner(): Company
    {
        $user = request()->user();
        abort_unless($user instanceof User, 403);

        $access = app(BusinessAccessService::class);
        $company = $access->installationCompany();
        abort_unless($access->canManageCompany($user, (int) $company->id), 403);

        return $company;
    }
}
