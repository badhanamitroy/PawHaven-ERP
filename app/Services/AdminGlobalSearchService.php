<?php

namespace App\Services;

use App\Enums\PetListingStatus;
use App\Enums\SalesChannel;
use App\Models\Order;
use App\Models\PetListing;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class AdminGlobalSearchService
{
    public const MIN_QUERY_LENGTH = 2;

    public const MAX_QUERY_LENGTH = 80;

    public const PER_CATEGORY_LIMIT = 5;

    public function __construct(
        private readonly BusinessAccessService $businessAccess,
        private readonly SalesReportingService $reports,
    ) {}

    /**
     * @return array{
     *     query: string,
     *     total: int,
     *     groups: list<array{
     *         key: string,
     *         label: string,
     *         items: list<array{
     *             id: int,
     *             title: string,
     *             subtitle: string,
     *             url: string
     *         }>
     *     }>
     * }
     */
    public function search(User $user, string $rawQuery): array
    {
        $query = mb_substr(trim($rawQuery), 0, self::MAX_QUERY_LENGTH);

        if (mb_strlen($query) < self::MIN_QUERY_LENGTH) {
            return [
                'query' => $query,
                'total' => 0,
                'groups' => [],
            ];
        }

        $platformAdmin = $user->isAdmin();
        $memberships = $this->businessAccess->activeMemberships($user);
        $primaryMembership = $memberships->first();

        if (! $platformAdmin && $primaryMembership === null) {
            return [
                'query' => $query,
                'total' => 0,
                'groups' => [],
            ];
        }

        $like = $this->likePattern($query);
        $numericId = $this->extractNumericId($query);
        $groups = [];

        $isOwnerOrManager = $primaryMembership !== null && in_array(
            $primaryMembership->role,
            [BusinessAccessService::OWNER, BusinessAccessService::MANAGER],
            true,
        );
        $isEmployeeSeller = ! $platformAdmin
            && $primaryMembership->role === BusinessAccessService::EMPLOYEE_SELLER;

        if ($isOwnerOrManager || $isEmployeeSeller) {
            $orderQuery = $isEmployeeSeller
                ? $this->reports->employeeOrders($user, $primaryMembership)
                    ->where('sales_channel', SalesChannel::PointOfSale->value)
                : Order::query();

            $orders = $orderQuery
                ->select(['id', 'order_number', 'customer_name', 'customer_phone', 'status', 'company_id', 'branch_id'])
                ->where(function (Builder $matching) use ($like, $numericId): void {
                    $matching->where('order_number', 'like', $like)
                        ->orWhere('customer_name', 'like', $like)
                        ->orWhere('customer_phone', 'like', $like)
                        ->orWhere('payment_reference', 'like', $like);

                    if ($numericId !== null) {
                        $matching->orWhere('id', $numericId);
                    }
                })
                ->latest('id')
                ->limit(self::PER_CATEGORY_LIMIT)
                ->get();

            if ($orders->isNotEmpty()) {
                $groups[] = [
                    'key' => 'orders',
                    'label' => 'Orders',
                    'items' => array_values($orders->map(fn (Order $order): array => [
                        'id' => (int) $order->id,
                        'title' => (string) $order->order_number,
                        'subtitle' => $order->customer_name.' · '.$order->status->label(),
                        'url' => $isEmployeeSeller
                            ? route('admin.sales-desk.receipt', $order)
                            : route('admin.orders.show', $order),
                    ])->all()),
                ];
            }
        }

        if ($isOwnerOrManager) {
            $isOwner = $primaryMembership->role === BusinessAccessService::OWNER;
            $products = Product::query()
                ->with('category:id,name')
                ->select(['id', 'name', 'sku', 'product_category_id', 'company_id', 'branch_id', 'archived_at'])
                ->whereNull('archived_at')
                ->where(function (Builder $matching) use ($like): void {
                    $matching->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhereHas('category', function (Builder $category) use ($like): void {
                            $category->where('name', 'like', $like);
                        });
                })
                ->latest('id')
                ->limit(self::PER_CATEGORY_LIMIT)
                ->get();

            if ($products->isNotEmpty()) {
                $groups[] = [
                    'key' => 'products',
                    'label' => 'Products',
                    'items' => array_values($products->map(fn (Product $product): array => [
                        'id' => (int) $product->id,
                        'title' => (string) $product->name,
                        'subtitle' => $product->sku.' · '.$product->category->name,
                        'url' => $isOwner
                            ? route('admin.products.edit', $product)
                            : route('admin.inventory.index', ['search' => $product->sku]),
                    ])->all()),
                ];
            }
        }

        if ($isOwnerOrManager) {
            $customerQuery = User::customers()
                ->select(['id', 'name', 'phone'])
                ->whereHas('orders');

            $customers = $customerQuery
                ->where(function (Builder $matching) use ($like, $numericId): void {
                    $matching->where('name', 'like', $like)
                        ->orWhere('phone', 'like', $like);

                    if ($numericId !== null) {
                        $matching->orWhere('id', $numericId);
                    }
                })
                ->latest('id')
                ->limit(self::PER_CATEGORY_LIMIT)
                ->get();

            if ($customers->isNotEmpty()) {
                $groups[] = [
                    'key' => 'customers',
                    'label' => 'Customers',
                    'items' => array_values($customers->map(fn (User $customer): array => [
                        'id' => (int) $customer->id,
                        'title' => (string) $customer->name,
                        'subtitle' => 'PH-CUS-'.$customer->id.($customer->phone ? ' · '.$customer->phone : ''),
                        'url' => route('admin.customers.index', ['search' => $customer->name]),
                    ])->all()),
                ];
            }
        }

        if ($platformAdmin) {
            $hasSuspendedAt = Schema::hasColumn('users', 'suspended_at');

            $listings = PetListing::query()
                ->select(['id', 'seller_id', 'title', 'status'])
                ->where('status', PetListingStatus::Published)
                ->whereHas('seller', function (Builder $seller) use ($hasSuspendedAt): void {
                    if ($hasSuspendedAt) {
                        $seller->whereNull('suspended_at');
                    }
                })
                ->where(function (Builder $matching) use ($like, $numericId): void {
                    $matching->where('title', 'like', $like)
                        ->orWhere('location', 'like', $like);

                    if ($numericId !== null) {
                        $matching->orWhere('id', $numericId);
                    }
                })
                ->latest('id')
                ->limit(self::PER_CATEGORY_LIMIT)
                ->get();

            if ($listings->isNotEmpty()) {
                $groups[] = [
                    'key' => 'listings',
                    'label' => 'Marketplace Listings',
                    'items' => array_values($listings->map(fn (PetListing $listing): array => [
                        'id' => (int) $listing->id,
                        'title' => (string) $listing->title,
                        'subtitle' => 'PH-LST-'.$listing->id.' · '.ucfirst(str_replace('_', ' ', $listing->status->value)),
                        'url' => route('admin.marketplace.listings.show', $listing),
                    ])->all()),
                ];
            }

            $sellerQuery = User::query()
                ->select(['id', 'name', 'city'])
                ->where('role', 'seller');

            if ($hasSuspendedAt) {
                $sellerQuery->whereNull('suspended_at');
            }

            $sellers = $sellerQuery
                ->where(function (Builder $matching) use ($like, $numericId): void {
                    $matching->where('name', 'like', $like)
                        ->orWhere('city', 'like', $like);

                    if ($numericId !== null) {
                        $matching->orWhere('id', $numericId);
                    }
                })
                ->latest('id')
                ->limit(self::PER_CATEGORY_LIMIT)
                ->get();

            if ($sellers->isNotEmpty()) {
                $groups[] = [
                    'key' => 'sellers',
                    'label' => 'Sellers',
                    'items' => array_values($sellers->map(fn (User $seller): array => [
                        'id' => (int) $seller->id,
                        'title' => (string) $seller->name,
                        'subtitle' => 'PH-SEL-'.$seller->id.($seller->city ? ' · '.$seller->city : ''),
                        'url' => route('admin.users.index', ['role' => 'seller', 'search' => $seller->name]),
                    ])->all()),
                ];
            }
        }

        $total = array_sum(array_map(
            static fn (array $group): int => count($group['items']),
            $groups,
        ));

        return [
            'query' => $query,
            'total' => $total,
            'groups' => $groups,
        ];
    }

    private function likePattern(string $query): string
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query);

        return '%'.$escaped.'%';
    }

    private function extractNumericId(string $query): ?int
    {
        if (ctype_digit($query)) {
            $id = (int) $query;

            return $id > 0 ? $id : null;
        }

        if (preg_match('/^PH-(?:CUS|LST|SEL)-(\d+)$/i', $query, $matches) === 1) {
            $id = (int) $matches[1];

            return $id > 0 ? $id : null;
        }

        return null;
    }
}
