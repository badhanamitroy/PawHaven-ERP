<?php

namespace App\Http\Controllers;

use App\Enums\SalesChannel;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\HomepageCatalogService;
use App\Services\PricingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function index(Request $request, PricingService $pricing, HomepageCatalogService $catalog): View|RedirectResponse
    {
        if ($request->user()?->isCustomer()) {
            $filters = [];
            if ($request->filled('q')) {
                $filters['shop_q'] = trim((string) $request->query('q'));
            }
            if ($request->filled('category')) {
                $filters['shop_category'] = $request->integer('category');
            }
            if ($request->filled('sort')) {
                $filters['shop_sort'] = (string) $request->query('sort');
            }

            return redirect()->to(route('dashboard', $filters).'#shop');
        }

        $search = trim((string) $request->query('q', ''));
        $categoryId = $request->integer('category') ?: null;
        $sort = (string) $request->query('sort', 'featured');

        $categories = $catalog->activeShopCategories(24);

        $query = $catalog->publishedStorefrontQuery()
            ->with(['category' => fn ($category) => $category->withoutGlobalScope('business_access')]);

        if ($categoryId !== null) {
            $query->where('product_category_id', $categoryId);
        }

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('short_description', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        match ($sort) {
            'price_asc' => $query->orderByRaw('COALESCE(sale_price_minor, price_minor) asc'),
            'price_desc' => $query->orderByRaw('COALESCE(sale_price_minor, price_minor) desc'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->orderByDesc('is_featured')->orderByDesc('created_at')->orderByDesc('id'),
        };

        $products = $query->paginate(12)->withQueryString();

        if ($products->isNotEmpty()) {
            $displayPricing = $pricing->resolveDisplayPricing($products->getCollection(), SalesChannel::Online);
            foreach ($products->getCollection() as $product) {
                $this->attachDisplayPricing($product, $displayPricing[(int) $product->getKey()] ?? null);
            }
        }

        return view('shop.index', [
            'products' => $products,
            'categories' => $categories,
            'activeCategoryId' => $categoryId,
            'search' => $search,
            'sort' => $sort,
        ]);
    }

    public function show(string $slug, PricingService $pricing, HomepageCatalogService $catalog): View
    {
        $product = $catalog->publishedStorefrontQuery()
            ->where('slug', $slug)
            ->with(['category' => fn ($category) => $category->withoutGlobalScope('business_access')])
            ->firstOrFail();

        $displayPricing = $pricing->resolveDisplayPricing(collect([$product]), SalesChannel::Online);
        $this->attachDisplayPricing($product, $displayPricing[(int) $product->getKey()] ?? null);

        $relatedProducts = $catalog->publishedStorefrontQuery()
            ->where('id', '!=', $product->id)
            ->when($product->product_category_id, fn (Builder $q) => $q->where('product_category_id', $product->product_category_id))
            ->with(['category' => fn ($category) => $category->withoutGlobalScope('business_access')])
            ->orderByDesc('is_featured')
            ->take(4)
            ->get();

        if ($relatedProducts->isNotEmpty()) {
            $relatedPricing = $pricing->resolveDisplayPricing($relatedProducts, SalesChannel::Online);
            foreach ($relatedProducts as $related) {
                $this->attachDisplayPricing($related, $relatedPricing[(int) $related->getKey()] ?? null);
            }
        }

        return view('shop.show', [
            'product' => $product,
            'relatedProducts' => $relatedProducts,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $pricing
     */
    private function attachDisplayPricing(Product $product, ?array $pricing): void
    {
        if ($pricing === null) {
            return;
        }

        $product->setAttribute('display_base_unit_minor', $pricing['base_unit_minor']);
        $product->setAttribute('display_resolved_unit_minor', $pricing['resolved_unit_minor']);
        $product->setAttribute('display_effective_unit_minor', $pricing['effective_unit_minor']);
        $product->setAttribute('display_price_minor', $pricing['effective_unit_minor']);
        $product->setAttribute('display_promotion_discount_minor', $pricing['promotion_discount_minor']);
        $product->setAttribute('display_savings_minor', $pricing['savings_minor']);
        $product->setAttribute('display_discount_percent', $pricing['discount_percent']);
        $product->setAttribute('display_is_on_sale', $pricing['is_on_sale']);
        $product->setAttribute('display_promotion_name', $pricing['promotion_name']);
        $product->setAttribute('display_conditional_promotion', $pricing['conditional_promotion']);
    }
}
