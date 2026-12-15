<?php

namespace App\Services;

use App\Enums\SalesChannel;
use App\Models\Branch;
use App\Models\BranchProductPrice;
use App\Models\Coupon;
use App\Models\Company;
use App\Models\DiscountRedemption;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Single server-side price resolver for the online order-request and POS flows.
 * Monetary values are integer minor units; percent values are basis points.
 */
class PricingService
{
    public const QUOTE_TTL_SECONDS = 900;

    /**
     * @param  array<int|string, int|string>  $cart
     * @return array<string, mixed>
     */
    public function quote(
        array $cart,
        SalesChannel|string $channel,
        ?int $branchId = null,
        ?string $couponCode = null,
        ?User $customer = null,
        ?string $customerKey = null,
        bool $lockForCheckout = false,
        ?int $issuedAt = null,
    ): array {
        $issuedAt ??= now()->getTimestamp();
        $this->assertQuoteFresh($issuedAt);

        $channelValue = $channel instanceof SalesChannel ? $channel->value : $channel;
        if (! in_array($channelValue, [SalesChannel::Online->value, SalesChannel::PointOfSale->value], true)) {
            throw ValidationException::withMessages(['cart' => 'This sales channel cannot be priced.']);
        }
        if ($cart === [] || count($cart) > 30) {
            throw ValidationException::withMessages(['cart' => 'Add at least one available product before checkout.']);
        }

        $normalized = [];
        foreach ($cart as $productId => $quantity) {
            if (! ctype_digit((string) $productId) || (int) $productId < 1
                || filter_var($quantity, FILTER_VALIDATE_INT) === false || (int) $quantity < 1 || (int) $quantity > 10) {
                throw ValidationException::withMessages(['cart' => 'Product quantities must be whole numbers from 1 to 10.']);
            }
            $normalized[(int) $productId] = (int) $quantity;
        }
        ksort($normalized);

        $products = Product::query()->withoutGlobalScopes()
            ->whereIn('id', array_keys($normalized))
            ->whereHas('category', fn (Builder $query) => $query->where('is_active', true)->whereColumn('product_categories.company_id', 'products.company_id'))
            ->orderBy('id')
            ->when($lockForCheckout, fn (Builder $query) => $query->lockForUpdate())
            ->get()->keyBy(fn (Product $product): int => (int) $product->getKey());
        if ($products->count() !== count($normalized)) {
            throw ValidationException::withMessages(['cart' => 'One or more products are no longer available.']);
        }

        $companyIds = $products->pluck('company_id')->unique();
        if ($companyIds->count() !== 1 || $products->contains(fn (Product $product): bool => ! $product->isPurchasable())) {
            throw ValidationException::withMessages(['cart' => 'Products must be published, unarchived, and from one active catalogue.']);
        }
        $companyId = (int) $companyIds->first();
        $company = Company::query()->withoutGlobalScopes()->whereKey($companyId)->where('is_active', true)->first();
        if (! $company) {
            throw ValidationException::withMessages(['cart' => 'This company catalogue is not currently available.']);
        }
        app(BusinessAccessService::class)->installationCompany($companyId);
        if ($branchId !== null && ! \App\Models\Branch::query()->withoutGlobalScopes()
            ->whereKey($branchId)->where('company_id', $companyId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['cart' => 'The selected branch is not currently available.']);
        }
        $currency = null;
        foreach ($products as $product) {
            if ($product->branch_id !== null && ($branchId === null || (int) $product->branch_id !== $branchId)) {
                throw ValidationException::withMessages(['cart' => 'A product is assigned to a different branch.']);
            }
            if ($currency !== null && $currency !== $product->currency) {
                throw ValidationException::withMessages(['cart' => 'Products with different currencies cannot be combined in one order.']);
            }
            $currency = $product->currency;
        }
        $currency ??= app(CurrencyPolicy::class)->current();
        app(CurrencyPolicy::class)->assertCanCreateIn($currency);

        $branchPrices = $branchId === null ? collect() : BranchProductPrice::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)->where('branch_id', $branchId)
            ->whereIn('product_id', array_keys($normalized))
            ->when($lockForCheckout, fn (Builder $query) => $query->lockForUpdate())
            ->get()->keyBy('product_id');

        $lines = [];
        foreach ($normalized as $productId => $quantity) {
            /** @var Product $product */
            $product = $products->get($productId);
            $branchPrice = $branchPrices->get($productId);
            if ($branchPrice && strtoupper($branchPrice->currency) !== strtoupper($currency)) {
                throw ValidationException::withMessages(['cart' => 'Branch price currency does not match the product currency.']);
            }
            $resolved = $branchPrice !== null
                ? $branchPrice->price_minor
                : ($product->sale_price_minor ?? $product->price_minor);
            $lines[$productId] = [
                'product' => $product,
                'quantity' => $quantity,
                'base_unit_minor' => (int) $product->price_minor,
                'resolved_unit_minor' => (int) $resolved,
                'promotion_discount_minor' => 0,
                'coupon_discount_minor' => 0,
                'promotion_id' => null,
                'coupon_id' => null,
            ];
        }

        $now = now();
        $promotions = Promotion::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)->where('is_active', true)->where('currency', $currency)
            ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->where(fn (Builder $query) => $query->where('sales_channel', 'both')->orWhere('sales_channel', $channelValue))
            ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->orderByDesc('priority')->orderBy('id')
            ->when($lockForCheckout, fn (Builder $query) => $query->lockForUpdate())
            ->get();

        $selectedPromotion = null;
        foreach ($promotions as $promotion) {
            $used = $this->countRedemptions(
                DiscountRedemption::query()->where('promotion_id', $promotion->id),
                $lockForCheckout,
            );
            if ($promotion->usage_limit !== null && $used >= $promotion->usage_limit) {
                continue;
            }
            $eligibleIds = $this->eligibleLineIds($promotion, $lines);
            $eligibleTotal = $this->lineTotal($lines, $eligibleIds, 'resolved_unit_minor');
            if ($eligibleIds === [] || $eligibleTotal < $promotion->minimum_purchase_minor) {
                continue;
            }
            $discount = $this->discountAmount($promotion->discount_type, $promotion->discount_value, $eligibleTotal, $promotion->maximum_discount_minor);
            if ($discount <= 0) {
                continue;
            }
            $this->allocateDiscount($lines, $eligibleIds, $discount, 'resolved_unit_minor', 'promotion_discount_minor');
            foreach ($eligibleIds as $id) {
                $lines[$id]['promotion_id'] = (int) $promotion->id;
            }
            $selectedPromotion = $promotion;
            break;
        }

        $coupon = null;
        $normalizedCode = strtoupper(trim((string) $couponCode));
        if ($normalizedCode !== '') {
            $couponQuery = Coupon::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)->where('code', $normalizedCode)
                ->where('is_active', true)->where('currency', $currency)
                ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $branchId))
                ->where(fn (Builder $query) => $query->where('sales_channel', 'both')->orWhere('sales_channel', $channelValue))
                ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now));
            $coupon = $lockForCheckout ? $couponQuery->lockForUpdate()->first() : $couponQuery->first();
            if (! $coupon) {
                throw ValidationException::withMessages(['coupon_code' => 'This coupon is invalid, inactive, expired, or not available for this order.']);
            }
            if ($selectedPromotion && ! $selectedPromotion->stack_with_coupon) {
                throw ValidationException::withMessages(['coupon_code' => 'The active promotion cannot be combined with a coupon.']);
            }
            $redeemed = DiscountRedemption::query()->where('coupon_id', $coupon->id);
            if ($coupon->usage_limit !== null
                && $this->countRedemptions(clone $redeemed, $lockForCheckout) >= $coupon->usage_limit) {
                throw ValidationException::withMessages(['coupon_code' => 'This coupon has reached its usage limit.']);
            }
            if ($coupon->per_customer_limit !== null) {
                $customerKey = $customerKey === null ? null : hash('sha256', mb_strtolower(trim($customerKey)));
                if (! $customer && $customerKey === null) {
                    throw ValidationException::withMessages(['coupon_code' => 'Enter the customer identity before applying this coupon.']);
                }
                $customerRedemptions = (clone $redeemed)->where(function ($query) use ($customer, $customerKey): void {
                    if ($customer) {
                        $query->where('customer_user_id', $customer->id);
                        if ($customerKey !== null) {
                            $query->orWhere('customer_key', $customerKey);
                        }
                    } else {
                        $query->where('customer_key', $customerKey);
                    }
                });
                $customerUses = $this->countRedemptions($customerRedemptions, $lockForCheckout);
                if ($customerUses >= $coupon->per_customer_limit) {
                    throw ValidationException::withMessages(['coupon_code' => 'This customer has reached the coupon usage limit.']);
                }
            }
            $eligibleIds = $this->eligibleLineIds($coupon, $lines);
            $afterPromotionTotal = $this->lineTotal($lines, $eligibleIds, 'resolved_unit_minor', true);
            if ($eligibleIds === [] || $afterPromotionTotal < $coupon->minimum_purchase_minor) {
                throw ValidationException::withMessages(['coupon_code' => 'This order does not meet the coupon requirements.']);
            }
            $couponDiscount = $this->discountAmount($coupon->discount_type, $coupon->discount_value, $afterPromotionTotal, $coupon->maximum_discount_minor);
            $this->allocateDiscount($lines, $eligibleIds, $couponDiscount, 'resolved_unit_minor', 'coupon_discount_minor', true);
            foreach ($eligibleIds as $id) {
                $lines[$id]['coupon_id'] = (int) $coupon->id;
            }
        }

        $baseSubtotal = 0;
        $promotionDiscount = 0;
        $couponDiscount = 0;
        $subtotal = 0;
        foreach ($lines as &$line) {
            $product = $line['product'];
            $quantity = $line['quantity'];
            $baseSubtotal += $line['base_unit_minor'] * $quantity;
            $promotionDiscount += $line['promotion_discount_minor'];
            $couponDiscount += $line['coupon_discount_minor'];
            // Keep the legacy OrderItem unit price as the resolved pre-discount price;
            // order/line discount snapshots reconcile it to the final subtotal exactly.
            $line['unit_price_minor'] = $line['resolved_unit_minor'];
            $line['line_subtotal_minor'] = $line['resolved_unit_minor'] * $quantity
                - $line['promotion_discount_minor'] - $line['coupon_discount_minor'];
            $subtotal += $line['line_subtotal_minor'];
            $line['product_id'] = (int) $product->id;
            unset($line['product']);
        }
        unset($line);

        // The existing order, order-item and discount snapshot columns are unsigned
        // 32-bit minor-unit integers. Reject quotes that cannot be persisted instead
        // of allowing a later database overflow (even when a discount lowers the net).
        $maximumOrderAmount = 4_294_967_295;
        if ($baseSubtotal > $maximumOrderAmount || $subtotal > $maximumOrderAmount
            || $promotionDiscount > $maximumOrderAmount || $couponDiscount > $maximumOrderAmount) {
            throw ValidationException::withMessages([
                'cart' => 'The order amount exceeds the range supported by the current order schema.',
            ]);
        }

        return [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'channel' => $channelValue,
            'currency' => $currency,
            'issued_at' => $issuedAt,
            'lines' => $lines,
            'base_subtotal_minor' => $baseSubtotal,
            'promotion_discount_minor' => $promotionDiscount,
            'coupon_discount_minor' => $couponDiscount,
            'subtotal_minor' => $subtotal,
            'promotion_id' => $selectedPromotion?->id,
            'coupon_id' => $coupon?->id,
            'coupon_code' => $coupon?->code,
            'promotion_name' => $selectedPromotion?->name,
        ];
    }

    /**
     * Resolve read-only single-unit display pricing for catalog and POS grids without generating checkout quotes.
     *
     * @param  Collection<int, Product>  $products
     * @return array<int, array{
     *     product_id: int,
     *     currency: string,
     *     branch_id: int|null,
     *     base_unit_minor: int,
     *     resolved_unit_minor: int,
     *     promotion_discount_minor: int,
     *     effective_unit_minor: int,
     *     savings_minor: int,
     *     discount_percent: int,
     *     is_on_sale: bool,
     *     has_sale_price: bool,
     *     has_branch_override: bool,
     *     promotion_id: int|null,
     *     promotion_name: string|null,
     *     conditional_promotion: array{
     *         id: int,
     *         name: string,
     *         discount_type: string,
     *         discount_value: int,
     *         minimum_purchase_minor: int,
     *         maximum_discount_minor: int|null
     *     }|null
     * }>
     */
    public function resolveDisplayPricing(
        Collection $products,
        SalesChannel|string $channel,
        ?int $branchId = null,
    ): array {
        $channelValue = $channel instanceof SalesChannel ? $channel->value : $channel;
        if (! in_array($channelValue, [SalesChannel::Online->value, SalesChannel::PointOfSale->value], true)) {
            throw ValidationException::withMessages(['cart' => 'This sales channel cannot be priced.']);
        }

        if ($products->isEmpty()) {
            return [];
        }

        /** @var Collection<int, Product> $keyedProducts */
        $keyedProducts = $products->keyBy(fn (Product $product): int => (int) $product->getKey());
        $productIds = $keyedProducts->keys()->all();

        $companyIds = $keyedProducts->pluck('company_id')->unique();
        if ($companyIds->count() !== 1 || $keyedProducts->contains(fn (Product $product): bool => ! $product->isPurchasable())) {
            throw ValidationException::withMessages(['cart' => 'Products must be published, unarchived, and from one active catalogue.']);
        }

        $companyId = (int) $companyIds->first();
        $company = Company::query()->withoutGlobalScope('business_access')->whereKey($companyId)->where('is_active', true)->first();
        if (! $company) {
            throw ValidationException::withMessages(['cart' => 'This company catalogue is not currently available.']);
        }
        app(BusinessAccessService::class)->installationCompany($companyId);

        if ($branchId !== null && ! Branch::query()->withoutGlobalScope('business_access')
            ->whereKey($branchId)->where('company_id', $companyId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['cart' => 'The selected branch is not currently available.']);
        }

        $categoryIds = $keyedProducts->pluck('product_category_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $activeCategoryCount = ProductCategory::query()
            ->withoutGlobalScope('business_access')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->whereIn('id', $categoryIds)
            ->count();
        if ($activeCategoryCount !== count($categoryIds)) {
            throw ValidationException::withMessages(['cart' => 'One or more products are no longer available.']);
        }

        $currency = null;
        $productBranches = [];
        $unvalidatedBranchIds = [];
        foreach ($keyedProducts as $productId => $product) {
            if ($product->branch_id !== null && $branchId !== null && (int) $product->branch_id !== $branchId) {
                throw ValidationException::withMessages(['cart' => 'A product is assigned to a different branch.']);
            }
            if ($currency !== null && $currency !== $product->currency) {
                throw ValidationException::withMessages(['cart' => 'Products with different currencies cannot be combined in one order.']);
            }
            $currency = $product->currency;

            $effectiveBranchId = $branchId ?? ($product->branch_id === null ? null : (int) $product->branch_id);
            $productBranches[$productId] = $effectiveBranchId;
            if ($branchId === null && $effectiveBranchId !== null) {
                $unvalidatedBranchIds[$effectiveBranchId] = $effectiveBranchId;
            }
        }

        if ($unvalidatedBranchIds !== []) {
            $activeBranchCount = Branch::query()->withoutGlobalScope('business_access')
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->whereIn('id', array_values($unvalidatedBranchIds))
                ->count();
            if ($activeBranchCount !== count($unvalidatedBranchIds)) {
                throw ValidationException::withMessages(['cart' => 'The selected branch is not currently available.']);
            }
        }

        $currencyPolicy = app(CurrencyPolicy::class);
        $activeCurrency = $currencyPolicy->current();
        if ($currency !== null && strtoupper($currency) !== $activeCurrency) {
            throw ValidationException::withMessages([
                'currency' => 'The current shop currency does not match the currency of this monetary record.',
            ]);
        }
        $currency ??= $activeCurrency;

        $effectiveBranchIds = array_values(array_unique(array_filter(
            $productBranches,
            static fn (?int $id): bool => $id !== null,
        )));

        $branchPrices = $effectiveBranchIds === []
            ? collect()
            : BranchProductPrice::query()->withoutGlobalScope('business_access')
                ->where('company_id', $companyId)
                ->whereIn('branch_id', $effectiveBranchIds)
                ->whereIn('product_id', $productIds)
                ->get()
                ->keyBy(fn (BranchProductPrice $price): string => $price->product_id.':'.$price->branch_id);

        $now = now();
        $promotions = Promotion::query()->withoutGlobalScope('business_access')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->where('currency', $currency)
            ->where(function (Builder $query) use ($effectiveBranchIds): void {
                $query->whereNull('branch_id');
                if ($effectiveBranchIds !== []) {
                    $query->orWhereIn('branch_id', $effectiveBranchIds);
                }
            })
            ->where(fn (Builder $query) => $query->where('sales_channel', 'both')->orWhere('sales_channel', $channelValue))
            ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();

        $promotionProductMap = [];
        $promotionCategoryMap = [];
        $redemptionCounts = [];

        if ($promotions->isNotEmpty()) {
            $promoIds = $promotions->pluck('id')->map(fn ($id): int => (int) $id)->all();

            foreach (DB::table('promotion_products')->whereIn('promotion_id', $promoIds)->get(['promotion_id', 'product_id']) as $pivot) {
                $promotionProductMap[(int) $pivot->promotion_id][(int) $pivot->product_id] = true;
            }
            foreach (DB::table('promotion_categories')->whereIn('promotion_id', $promoIds)->get(['promotion_id', 'product_category_id']) as $pivot) {
                $promotionCategoryMap[(int) $pivot->promotion_id][(int) $pivot->product_category_id] = true;
            }

            $limitedPromoIds = $promotions->whereNotNull('usage_limit')->pluck('id')->map(fn ($id): int => (int) $id)->all();
            if ($limitedPromoIds !== []) {
                $redemptionCounts = DiscountRedemption::query()
                    ->whereIn('promotion_id', $limitedPromoIds)
                    ->selectRaw('promotion_id, COUNT(*) as redemption_count')
                    ->groupBy('promotion_id')
                    ->pluck('redemption_count', 'promotion_id')
                    ->map(fn ($count): int => (int) $count)
                    ->all();
            }
        }

        $results = [];
        foreach ($keyedProducts as $productId => $product) {
            $effectiveBranchId = $productBranches[$productId];
            /** @var BranchProductPrice|null $branchPrice */
            $branchPrice = $effectiveBranchId === null
                ? null
                : $branchPrices->get($productId.':'.$effectiveBranchId);

            if ($branchPrice && strtoupper($branchPrice->currency) !== strtoupper($currency)) {
                throw ValidationException::withMessages(['cart' => 'Branch price currency does not match the product currency.']);
            }

            $baseUnit = (int) $product->price_minor;
            $resolvedUnit = $branchPrice !== null
                ? (int) $branchPrice->price_minor
                : ($product->sale_price_minor ?? $baseUnit);

            $appliedPromotion = null;
            $promotionDiscount = 0;
            $conditionalPromotion = null;

            foreach ($promotions as $promotion) {
                $promoId = (int) $promotion->id;

                if ($promotion->branch_id !== null && (int) $promotion->branch_id !== $effectiveBranchId) {
                    continue;
                }
                if ($promotion->usage_limit !== null && ($redemptionCounts[$promoId] ?? 0) >= $promotion->usage_limit) {
                    continue;
                }

                $targetProducts = $promotionProductMap[$promoId] ?? [];
                $targetCategories = $promotionCategoryMap[$promoId] ?? [];
                $isStorewide = $targetProducts === [] && $targetCategories === [];
                $isTargeted = isset($targetProducts[$productId]) || isset($targetCategories[(int) $product->product_category_id]);
                if (! $isStorewide && ! $isTargeted) {
                    continue;
                }

                $discount = $this->discountAmount(
                    $promotion->discount_type,
                    $promotion->discount_value,
                    $resolvedUnit,
                    $promotion->maximum_discount_minor,
                );
                if ($discount <= 0) {
                    continue;
                }

                if ($resolvedUnit < $promotion->minimum_purchase_minor) {
                    if ($conditionalPromotion === null) {
                        $conditionalPromotion = [
                            'id' => $promoId,
                            'name' => $promotion->name,
                            'discount_type' => $promotion->discount_type,
                            'discount_value' => (int) $promotion->discount_value,
                            'minimum_purchase_minor' => (int) $promotion->minimum_purchase_minor,
                            'maximum_discount_minor' => $promotion->maximum_discount_minor,
                        ];
                    }

                    continue;
                }

                $appliedPromotion = $promotion;
                $promotionDiscount = $discount;
                break;
            }

            $effectiveUnit = $resolvedUnit - $promotionDiscount;
            $savingsMinor = max(0, $baseUnit - $effectiveUnit);
            $discountPercent = $baseUnit > 0 && $savingsMinor > 0
                ? (int) round(($savingsMinor / $baseUnit) * 100)
                : 0;

            $results[$productId] = [
                'product_id' => $productId,
                'currency' => $currency,
                'branch_id' => $effectiveBranchId,
                'base_unit_minor' => $baseUnit,
                'resolved_unit_minor' => $resolvedUnit,
                'promotion_discount_minor' => $promotionDiscount,
                'effective_unit_minor' => $effectiveUnit,
                'savings_minor' => $savingsMinor,
                'discount_percent' => $discountPercent,
                'is_on_sale' => $effectiveUnit < $baseUnit,
                'has_sale_price' => $branchPrice === null && $product->sale_price_minor !== null && $product->sale_price_minor < $baseUnit,
                'has_branch_override' => $branchPrice !== null,
                'promotion_id' => $appliedPromotion?->id,
                'promotion_name' => $appliedPromotion?->name,
                'conditional_promotion' => $conditionalPromotion,
            ];
        }

        return $results;
    }

    /** @param array<string, mixed> $quote */
    public function signature(array $quote): string
    {
        $payload = [
            'issued_at' => $quote['issued_at'],
            'company' => $quote['company_id'], 'branch' => $quote['branch_id'], 'channel' => $quote['channel'],
            'currency' => $quote['currency'], 'coupon' => $quote['coupon_code'],
            'promotion' => $quote['promotion_id'], 'total' => $quote['subtotal_minor'],
            'delivery_fee' => $quote['delivery_fee_minor'] ?? 0,
            'payable_total' => $quote['subtotal_minor'] + ($quote['delivery_fee_minor'] ?? 0),
            'lines' => array_map(fn (array $line): array => [
                $line['product_id'], $line['quantity'], $line['base_unit_minor'], $line['resolved_unit_minor'],
                $line['promotion_discount_minor'], $line['coupon_discount_minor'], $line['line_subtotal_minor'],
                $line['promotion_id'], $line['coupon_id'],
            ], array_values($quote['lines'])),
        ];

        return hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function assertQuoteFresh(int $issuedAt): void
    {
        $now = now()->getTimestamp();
        if ($issuedAt > $now || $now - $issuedAt > self::QUOTE_TTL_SECONDS) {
            throw ValidationException::withMessages([
                'pricing_signature' => 'This price quote has expired. Refresh the price and review it before checkout.',
            ]);
        }
    }

    /** @param Builder<DiscountRedemption> $query */
    private function countRedemptions(Builder $query, bool $useCurrentRead): int
    {
        if (! $useCurrentRead) {
            return $query->count();
        }

        // The intent is to count committed redemptions after checkout acquires the
        // campaign/coupon lock. Verify this locking-read behavior on the production
        // database and isolation level; SQLite does not emulate row-lock concurrency.
        return $query->orderBy('id')->lockForUpdate()->get(['id'])->count();
    }

    /** @param array<string, mixed> $quote */
    public function recordRedemption(array $quote, \App\Models\Order $order, ?User $customer, ?string $customerKey = null): void
    {
        if (! $quote['promotion_id'] && ! $quote['coupon_id']) {
            return;
        }

        DiscountRedemption::create([
            'order_id' => $order->id,
            'promotion_id' => $quote['promotion_id'],
            'coupon_id' => $quote['coupon_id'],
            'customer_user_id' => $customer?->id,
            'customer_key' => $customerKey === null ? null : hash('sha256', mb_strtolower(trim($customerKey))),
            'coupon_code_snapshot' => $quote['coupon_code'],
            'promotion_discount_minor' => $quote['promotion_discount_minor'],
            'coupon_discount_minor' => $quote['coupon_discount_minor'],
            'currency' => $quote['currency'],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return list<int>
     */
    private function eligibleLineIds(Promotion|Coupon $discountable, array $lines): array
    {
        $prefix = $discountable instanceof Promotion ? 'promotion' : 'coupon';
        $foreignKey = $prefix.'_id';
        $productIds = DB::table($prefix.'_products')->where($foreignKey, $discountable->id)
            ->pluck('product_id')->map(fn ($id): int => (int) $id)->all();
        $categoryIds = DB::table($prefix.'_categories')->where($foreignKey, $discountable->id)
            ->pluck('product_category_id')->map(fn ($id): int => (int) $id)->all();
        if ($productIds === [] && $categoryIds === []) {
            return array_keys($lines);
        }
        $eligible = [];
        foreach ($lines as $id => $line) {
            /** @var Product $product */
            $product = $line['product'];
            if (in_array((int) $id, $productIds, true) || in_array((int) $product->product_category_id, $categoryIds, true)) {
                $eligible[] = $id;
            }
        }

        return $eligible;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @param  list<int>  $ids
     */
    private function lineTotal(array $lines, array $ids, string $priceField, bool $afterPromotion = false): int
    {
        $sum = 0;
        foreach ($ids as $id) {
            $line = $lines[$id];
            $total = $line[$priceField] * $line['quantity'] - $line['promotion_discount_minor'];
            $sum += $afterPromotion ? $total : $line[$priceField] * $line['quantity'];
        }

        return $sum;
    }

    private function discountAmount(string $type, int $value, int $eligibleTotal, ?int $cap): int
    {
        if ($eligibleTotal <= 0) {
            return 0;
        }
        $amount = $type === 'percentage'
            ? intdiv(($eligibleTotal * $value) + 5000, 10000)
            : min($value, $eligibleTotal);
        if ($cap !== null) {
            $amount = min($amount, $cap);
        }

        return min(max(0, $amount), $eligibleTotal);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @param  list<int>  $ids
     */
    private function allocateDiscount(array &$lines, array $ids, int $discount, string $unitField, string $targetField, bool $afterPromotion = false): void
    {
        if ($discount <= 0 || $ids === []) {
            return;
        }
        $weights = [];
        $weightTotal = 0;
        foreach ($ids as $id) {
            $line = $lines[$id];
            $weight = ((int) $line[$unitField] * (int) $line['quantity']) - ($targetField === 'coupon_discount_minor' ? (int) $line['promotion_discount_minor'] : 0);
            $weights[$id] = max(0, $weight);
            $weightTotal += $weights[$id];
        }
        if ($weightTotal <= 0) {
            return;
        }
        $remaining = $discount;
        foreach ($ids as $index => $id) {
            $share = $index === array_key_last($ids)
                ? $remaining
                : intdiv($discount * $weights[$id], $weightTotal);
            $share = min($share, $weights[$id]);
            $lines[$id][$targetField] += $share;
            $remaining -= $share;
        }
        if ($remaining > 0) {
            foreach ($ids as $id) {
                $capacity = $weights[$id] - $lines[$id][$targetField];
                $extra = min($remaining, max(0, $capacity));
                $lines[$id][$targetField] += $extra;
                $remaining -= $extra;
                if ($remaining === 0) {
                    break;
                }
            }
        }
    }
}
