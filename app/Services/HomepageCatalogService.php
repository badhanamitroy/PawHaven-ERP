<?php

namespace App\Services;

use App\Enums\SalesChannel;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Loads public storefront featured products with batched Online display pricing.
 */
class HomepageCatalogService
{
    public function __construct(
        private readonly PricingService $pricing,
    ) {}

    /**
     * Build the canonical public storefront product query with strict single-company and active-branch checks.
     *
     * @return Builder<Product>
     */
    public function publishedStorefrontQuery(): Builder
    {
        $companyIds = Company::query()
            ->withoutGlobalScope('business_access')
            ->orderBy('id')
            ->pluck('id');

        $query = Product::query()
            ->withoutGlobalScope('business_access')
            ->where('is_published', true)
            ->whereNull('archived_at')
            ->whereHas('company', fn (Builder $company) => $company
                ->withoutGlobalScope('business_access')
                ->where('is_active', true))
            ->whereHas('category', fn (Builder $category) => $category
                ->withoutGlobalScope('business_access')
                ->where('is_active', true)
                ->whereColumn('product_categories.company_id', 'products.company_id'))
            ->where(function (Builder $scope): void {
                $scope->whereNull('branch_id')->orWhereHas('branch', function (Builder $branch): void {
                    $branch->withoutGlobalScope('business_access')
                        ->where('is_active', true)
                        ->whereColumn('branches.company_id', 'products.company_id');
                });
            });

        // Fail closed on public storefront if installation has multiple companies.
        if ($companyIds->count() !== 1) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('products.company_id', (int) $companyIds->first());
    }

    /**
     * Retrieve featured storefront products ordered for homepage and customizer preview.
     *
     * @return EloquentCollection<int, Product>
     */
    public function featuredProducts(int $limit = 4): EloquentCollection
    {
        $products = $this->publishedStorefrontQuery()
            ->with([
                'category' => fn ($category) => $category->withoutGlobalScope('business_access'),
            ])
            ->orderByDesc('is_featured')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take($limit)
            ->get();

        if ($products->isEmpty()) {
            return $products;
        }

        $displayPricing = $this->pricing->resolveDisplayPricing($products, SalesChannel::Online);

        foreach ($products as $product) {
            $pricing = $displayPricing[(int) $product->getKey()] ?? null;
            if ($pricing === null) {
                continue;
            }

            $product->setAttribute('display_base_unit_minor', $pricing['base_unit_minor']);
            $product->setAttribute('display_resolved_unit_minor', $pricing['resolved_unit_minor']);
            $product->setAttribute('display_effective_unit_minor', $pricing['effective_unit_minor']);
            $product->setAttribute('display_price_minor', $pricing['effective_unit_minor']);
            $product->setAttribute('display_promotion_discount_minor', $pricing['promotion_discount_minor']);
            $product->setAttribute('display_savings_minor', $pricing['savings_minor']);
            $product->setAttribute('display_discount_percent', $pricing['discount_percent']);
            $product->setAttribute('display_is_on_sale', $pricing['is_on_sale']);
            $product->setAttribute('display_has_sale_price', $pricing['has_sale_price']);
            $product->setAttribute('display_has_branch_override', $pricing['has_branch_override']);
            $product->setAttribute('display_promotion_name', $pricing['promotion_name']);
            $product->setAttribute('display_conditional_promotion', $pricing['conditional_promotion']);
        }

        return $products;
    }

    /**
     * Retrieve active top-level and child shop categories with published product counts.
     *
     * @return EloquentCollection<int, ProductCategory>
     */
    public function activeShopCategories(int $limit = 8): EloquentCollection
    {
        return ProductCategory::query()
            ->withoutGlobalScope('business_access')
            ->where('is_active', true)
            ->whereHas('company', fn (Builder $company) => $company
                ->withoutGlobalScope('business_access')
                ->where('is_active', true))
            ->with(['parent' => fn ($parent) => $parent->withoutGlobalScope('business_access')])
            ->withCount(['products' => fn (Builder $query) => $query
                ->withoutGlobalScope('business_access')
                ->where('is_published', true)
                ->whereNull('archived_at')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->take($limit)
            ->get();
    }

    /**
     * Retrieve currently eligible Online storefront promotions.
     *
     * @return EloquentCollection<int, Promotion>
     */
    public function activeOnlinePromotions(int $limit = 3): EloquentCollection
    {
        $now = now();

        return Promotion::query()
            ->withoutGlobalScope('business_access')
            ->where('is_active', true)
            ->whereNull('branch_id')
            ->whereIn('sales_channel', ['online', 'all'])
            ->whereIn('company_id', Company::query()
                ->withoutGlobalScope('business_access')
                ->where('is_active', true)
                ->select('id'))
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->take($limit)
            ->get();
    }

    /**
     * Default slides for the Admin-controlled Featured Ads Slider before the product showcase.
     *
     * @return list<array{chip: string, title: string, description: string, cta_label: string, cta_url: string, bg_color: string, art_type: string, image_url: string}>
     */
    public static function defaultPromoSliderSlides(): array
    {
        return [
            [
                'chip' => 'Toys & Enrichment Spotlight',
                'title' => 'Happy Puppy Toy Collection',
                'description' => "Explore PawHaven's official pet essentials: cat collars, dry nutrition, and aquarium food, managed in one store with live stock tracking.",
                'cta_label' => 'Browse Official Products',
                'cta_url' => '/shop',
                'bg_color' => '#DCE8F6',
                'art_type' => 'photo',
                'image_url' => 'Media/Images/Products/Promotional Advertisement PawHaven Happy Puppy Toy Showcase.png',
            ],
            [
                'chip' => 'Dog Food',
                'title' => 'Dry nutrition for happy dogs',
                'description' => 'Official PawHaven dog food, listed with live stock tracking so you always know what is available.',
                'cta_label' => 'Shop Dog Food',
                'cta_url' => '/shop',
                'bg_color' => '#FFE7B0',
                'art_type' => 'dog',
                'image_url' => '',
            ],
            [
                'chip' => 'Cat Food',
                'title' => 'Everyday meals cats come running for',
                'description' => 'Official PawHaven cat food in one place, with stock updated live as you browse.',
                'cta_label' => 'Shop Cat Food',
                'cta_url' => '/shop',
                'bg_color' => '#FFD9D2',
                'art_type' => 'cat',
                'image_url' => '',
            ],
            [
                'chip' => 'Fish Food',
                'title' => 'Aquarium food for a thriving tank',
                'description' => 'Official PawHaven aquarium food, managed in the same store as everything else for your pets.',
                'cta_label' => 'Shop Fish Food',
                'cta_url' => '/shop',
                'bg_color' => '#C9E6F1',
                'art_type' => 'fish',
                'image_url' => '',
            ],
            [
                'chip' => 'Cat Accessories',
                'title' => 'Collars and extras, picked for cats',
                'description' => 'Browse official PawHaven cat collars and accessories, all tracked live in one store.',
                'cta_label' => 'Shop Cat Accessories',
                'cta_url' => '/shop',
                'bg_color' => '#D6EBD3',
                'art_type' => 'collar',
                'image_url' => '',
            ],
        ];
    }

    /**
     * Normalize stored slider slides JSON or array into a safe list.
     *
     * @return list<array{chip: string, title: string, description: string, cta_label: string, cta_url: string, bg_color: string, art_type: string, image_url: string}>
     */
    public static function resolvePromoSliderSlides(mixed $raw): array
    {
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }

        if (! is_array($raw) || $raw === []) {
            return self::defaultPromoSliderSlides();
        }

        $slides = [];
        foreach ($raw as $item) {
            if (! is_array($item) || trim((string) ($item['title'] ?? '')) === '') {
                continue;
            }

            $artType = (string) ($item['art_type'] ?? 'photo');
            if (! in_array($artType, ['photo', 'dog', 'cat', 'fish', 'collar'], true)) {
                $artType = 'photo';
            }

            $bgColor = (string) ($item['bg_color'] ?? '#DCE8F6');
            if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $bgColor)) {
                $bgColor = '#DCE8F6';
            }

            $slides[] = [
                'chip' => trim((string) ($item['chip'] ?? 'Featured')),
                'title' => trim((string) ($item['title'] ?? '')),
                'description' => trim((string) ($item['description'] ?? '')),
                'cta_label' => trim((string) ($item['cta_label'] ?? 'Browse Products')),
                'cta_url' => trim((string) ($item['cta_url'] ?? '/shop')),
                'bg_color' => $bgColor,
                'art_type' => $artType,
                'image_url' => trim((string) ($item['image_url'] ?? '')),
            ];
        }

        return $slides !== [] ? $slides : self::defaultPromoSliderSlides();
    }
}
