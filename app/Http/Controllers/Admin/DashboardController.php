<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\ListingModerationAction;
use App\Models\Order;
use App\Models\PetListing;
use App\Models\Product;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\OwnerSetupWizardService;
use App\Services\SalesReportingService;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(
        BusinessAccessService $businessAccess,
        SalesReportingService $reports,
        OwnerSetupWizardService $wizard,
    ): View {
        $user = request()->user();
        abort_unless($user instanceof User, 403);

        $platformAdmin = $user->isAdmin();
        $memberships = $businessAccess->activeMemberships($user);
        $primaryMembership = $memberships->first();
        $businessMember = $memberships->isNotEmpty();

        abort_unless($platformAdmin || $businessMember, 403);

        // 1. Employee Seller Dashboard (strictly scoped to own POS transactions & branch)
        if (! $platformAdmin && $primaryMembership?->role === BusinessAccessService::EMPLOYEE_SELLER) {
            $branch = Branch::query()->withoutGlobalScopes()->findOrFail($primaryMembership->branch_id);
            $employeeQuery = $reports->employeeOrders($user, $primaryMembership);
            $summary = $reports->summary(clone $employeeQuery);
            $recentTransactions = (clone $employeeQuery)->latest()->take(5)->get();

            return view('admin.dashboards.employee-seller', compact(
                'branch',
                'summary',
                'recentTransactions',
            ));
        }

        // 2. Branch Manager Dashboard (strictly scoped to assigned branch)
        if (! $platformAdmin && $primaryMembership?->role === BusinessAccessService::MANAGER) {
            $branch = Branch::query()->withoutGlobalScopes()->findOrFail($primaryMembership->branch_id);
            $branchQuery = $reports->branchOrders($primaryMembership);
            $summary = $reports->summary(clone $branchQuery);
            $pendingOrdersCount = (clone $branchQuery)->where('status', OrderStatus::Pending)->count();
            $lowStockCount = Product::lowStock()->count();
            $assignedStaff = BusinessMembership::query()
                ->where('company_id', $primaryMembership->company_id)
                ->where('branch_id', $primaryMembership->branch_id)
                ->where('is_active', true)
                ->with('user:id,name,email')
                ->orderBy('role')
                ->get();
            $recentOrders = (clone $branchQuery)->latest()->take(5)->get();
            $recentAuditLogs = AdminAuditLog::with('user')->latest()->take(6)->get();

            return view('admin.dashboards.branch-manager', compact(
                'branch',
                'summary',
                'pendingOrdersCount',
                'lowStockCount',
                'assignedStaff',
                'recentOrders',
                'recentAuditLogs',
            ));
        }

        // 3. Shop Owner & Platform Admin Dashboard
        $isShopOwner = $businessAccess->isShopOwner($user);
        $canUseSetupWizard = $wizard->canAccess($user);
        $wizardState = $canUseSetupWizard ? $wizard->stateFor($user) : null;

        // Platform Administration metrics
        $activeCommercialListings = $platformAdmin ? PetListing::query()
            ->where('status', PetListingStatus::Published)
            ->where('listing_type', PetListingType::Sale)
            ->count() : 0;

        $publishedAdoptionPosts = $platformAdmin ? PetListing::query()
            ->where('status', PetListingStatus::Published)
            ->whereIn('listing_type', [
                PetListingType::Adoption,
                PetListingType::Rescue,
                PetListingType::Rehoming,
            ])
            ->count() : 0;

        $pendingModerationTasks = $platformAdmin ? PetListing::query()
            ->where('status', PetListingStatus::PendingReview)
            ->count() : 0;

        $recentModerations = $platformAdmin
            ? ListingModerationAction::with(['petListing'])->latest()->take(5)->get()
            : new Collection;

        // Company Business metrics (Shop Owner only; secondary Platform Admins do not see company financials)
        $totalOrders = $isShopOwner ? Order::count() : 0;
        $pendingPurchaseRequests = $isShopOwner ? Order::where('status', OrderStatus::Pending)->count() : 0;
        $paymentsRequiringReview = $isShopOwner ? Order::where('payment_status', PaymentStatus::Pending)->count() : 0;
        $deliveredOrders = $isShopOwner ? Order::where('status', OrderStatus::Delivered)->count() : 0;
        $totalSalesMinor = $isShopOwner ? Order::where('status', OrderStatus::Delivered)->sum('total_minor') : 0;
        $productsCount = $isShopOwner ? Product::count() : 0;
        $lowStockCount = $isShopOwner ? Product::lowStock()->count() : 0;
        $recentOrders = $isShopOwner ? Order::with('user')->latest()->take(5)->get() : new Collection;
        $recentAuditLogs = $isShopOwner ? AdminAuditLog::with('user')->latest()->take(6)->get() : new Collection;

        $branchesOverview = $isShopOwner
            ? Branch::query()
                ->where('is_active', true)
                ->withCount([
                    'orders',
                    'memberships as active_staff_count' => fn ($query) => $query->where('is_active', true),
                ])
                ->orderBy('name')
                ->get()
            : new Collection;

        return view('admin.dashboard', compact(
            'isShopOwner',
            'canUseSetupWizard',
            'wizardState',
            'activeCommercialListings',
            'publishedAdoptionPosts',
            'pendingModerationTasks',
            'totalOrders',
            'pendingPurchaseRequests',
            'paymentsRequiringReview',
            'deliveredOrders',
            'totalSalesMinor',
            'productsCount',
            'lowStockCount',
            'recentOrders',
            'recentModerations',
            'recentAuditLogs',
            'branchesOverview',
        ));
    }
}
