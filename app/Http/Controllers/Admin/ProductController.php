<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\BusinessAccessService;
use App\Services\InventoryMovementService;
use App\Services\ProductCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Product::class);

        $query = Product::with('category');

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category')) {
            $query->where('product_category_id', $request->input('category'));
        }

        if ($request->filled('stock_status')) {
            $status = $request->input('stock_status');
            if ($status === 'out_of_stock') {
                $query->where('stock_quantity', '<=', 0);
            } elseif ($status === 'low_stock') {
                $query->whereColumn('stock_quantity', '<=', 'low_stock_threshold')
                    ->where('stock_quantity', '>', 0);
            } elseif ($status === 'in_stock') {
                $query->whereColumn('stock_quantity', '>', 'low_stock_threshold');
            }
        }

        $products = $query->latest()->paginate(15)->withQueryString();
        $categories = ProductCategory::orderBy('name')->get();

        return view('admin.products.index', compact('products', 'categories'));
    }

    public function create(ProductCategoryService $categoryService): View
    {
        Gate::authorize('create', Product::class);

        $categoryTree = $categoryService->orderedTree(onlyActive: true);
        $categories = $categoryTree->pluck('category');
        $branches = Branch::query()->with('company')->where('is_active', true)->orderBy('name')->get();

        return view('admin.products.create', compact('categories', 'categoryTree', 'branches'));
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Product::class);
        abort_if($request->hasAny(['cost_price', 'cost_price_minor']) && ! Gate::allows('manageCostPrice', Product::class), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'product_category_id' => ['required', 'exists:product_categories,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'sku' => ['required', 'string', 'max:100', 'unique:products,sku'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'brand' => ['nullable', 'string', 'max:120'],
            'product_type' => ['nullable', 'string', 'max:60'],
            'price' => ['required', 'string', 'max:11', 'regex:/^(0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/'],
            'sale_price' => ['nullable', 'string', 'max:11', 'regex:/^(0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/'],
            'cost_price' => ['nullable', 'string', 'max:11', 'regex:/^(0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/'],
            'tax_rate_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'low_stock_threshold' => ['required', 'integer', 'min:0'],
            'is_published' => ['nullable', 'boolean'],
            'is_featured' => ['nullable', 'boolean'],
            'is_physical' => ['nullable', 'boolean'],
            'weight_grams' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'length_mm' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'width_mm' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'height_mm' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:3072'],
            'ingredients' => ['nullable', 'string', 'max:1000'],
            'storage_instructions' => ['nullable', 'string', 'max:1000'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
        ]);

        $category = $this->assertVisibleCategory((int) $validated['product_category_id']);
        $branchId = isset($validated['branch_id']) && $validated['branch_id'] !== ''
            ? (int) $validated['branch_id']
            : null;
        $this->assertVisibleBranch($branchId, $category->company_id);
        $assignment = app(BusinessAccessService::class)->creationAssignment(
            $request->user(),
            true,
            $category->company_id,
            $branchId,
        );

        $priceMinor = $this->decimalToMinor($validated['price'], 'price');
        $salePriceMinor = isset($validated['sale_price']) && $validated['sale_price'] !== ''
            ? $this->decimalToMinor($validated['sale_price'], 'sale_price')
            : null;
        if ($salePriceMinor !== null && $salePriceMinor > $priceMinor) {
            throw ValidationException::withMessages(['sale_price' => 'The sale price cannot exceed the regular product price.']);
        }
        $costPriceMinor = isset($validated['cost_price']) && $validated['cost_price'] !== ''
            ? $this->decimalToMinor($validated['cost_price'], 'cost_price')
            : null;

        $slug = Str::slug($validated['name']);
        $originalSlug = $slug;
        $count = 1;
        while (Product::query()->withoutGlobalScopes()->where('slug', $slug)->exists()) {
            $slug = "{$originalSlug}-{$count}";
            $count++;
        }

        $imagePath = null;
        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('products', 'public');
            if ($path !== false) {
                $imagePath = Storage::url($path);
            }
        }

        $isPhysical = $request->has('is_physical') ? $request->boolean('is_physical') : true;

        $product = DB::transaction(function () use ($request, $validated, $assignment, $slug, $priceMinor, $salePriceMinor, $costPriceMinor, $imagePath, $isPhysical): Product {
            $product = new Product([
                'company_id' => $assignment['company_id'],
                'branch_id' => $assignment['branch_id'],
                'product_category_id' => (int) $validated['product_category_id'],
                'name' => $validated['name'],
                'slug' => $slug,
                'sku' => strtoupper($validated['sku']),
                'short_description' => $validated['short_description'] ?? null,
                'description' => $validated['description'] ?? null,
                'brand' => $validated['brand'] ?? null,
                'product_type' => $validated['product_type'] ?? null,
                'price_minor' => $priceMinor,
                'sale_price_minor' => $salePriceMinor,
                'tax_rate_bps' => (int) ($validated['tax_rate_bps'] ?? 0),
                'stock_quantity' => (int) $validated['stock_quantity'],
                'low_stock_threshold' => (int) $validated['low_stock_threshold'],
                'is_published' => $request->boolean('is_published'),
                'is_featured' => $request->boolean('is_featured'),
                'is_physical' => $isPhysical,
                'weight_grams' => $isPhysical && isset($validated['weight_grams']) ? (int) $validated['weight_grams'] : null,
                'length_mm' => $isPhysical && isset($validated['length_mm']) ? (int) $validated['length_mm'] : null,
                'width_mm' => $isPhysical && isset($validated['width_mm']) ? (int) $validated['width_mm'] : null,
                'height_mm' => $isPhysical && isset($validated['height_mm']) ? (int) $validated['height_mm'] : null,
                'image_path' => $imagePath,
                'ingredients' => $validated['ingredients'] ?? null,
                'storage_instructions' => $validated['storage_instructions'] ?? null,
                'meta_title' => $validated['meta_title'] ?? null,
                'meta_description' => $validated['meta_description'] ?? null,
            ]);
            if ($costPriceMinor !== null) {
                $product->setOwnerCostPriceMinor($request->user(), $costPriceMinor);
            }
            $product->save();
            app(InventoryMovementService::class)->recordOpening($product, $request->user());

            return $product;
        });

        AdminAuditLog::record(
            'product.create',
            "Created product '{$product->name}' (SKU: {$product->sku}).",
            [
                'product_id' => $product->id, 'sku' => $product->sku,
                'company_id' => $product->company_id, 'branch_id' => $product->branch_id,
                'price_minor' => $product->price_minor, 'sale_price_minor' => $product->sale_price_minor,
                'cost_price_updated' => $costPriceMinor !== null,
                'tax_rate_bps' => $product->tax_rate_bps,
                'currency' => $product->currency,
            ]
        );

        return redirect()->route('admin.products.index')->with('success', "Product '{$product->name}' created successfully.");
    }

    public function edit(Request $request, Product $product, ProductCategoryService $categoryService): View
    {
        Gate::authorize('update', $product);

        $categoryTree = $categoryService->orderedTree((int) $product->company_id);
        $categories = $categoryTree->pluck('category');
        $branches = Branch::query()->with('company')->where('is_active', true)->orderBy('name')->get();
        $ownerCostPrice = $product->canViewCostPrice($request->user()) && $product->ownerCostPriceMinor($request->user()) !== null
            ? number_format($product->ownerCostPriceMinor($request->user()) / 100, 2, '.', '')
            : null;

        return view('admin.products.edit', compact('product', 'categories', 'categoryTree', 'branches', 'ownerCostPrice'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        Gate::authorize('update', $product);
        if ($product->archived_at !== null) {
            return redirect()->route('admin.products.index')->with('error', 'Archived products are read-only to preserve catalogue history.');
        }
        abort_if($request->hasAny(['cost_price', 'cost_price_minor']) && ! Gate::allows('manageCostPrice', $product), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'product_category_id' => ['required', 'exists:product_categories,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'sku' => ['required', 'string', 'max:100', 'unique:products,sku,'.$product->id],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'brand' => ['nullable', 'string', 'max:120'],
            'product_type' => ['nullable', 'string', 'max:60'],
            'price' => ['required', 'string', 'max:11', 'regex:/^(0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/'],
            'sale_price' => ['nullable', 'string', 'max:11', 'regex:/^(0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/'],
            'cost_price' => ['nullable', 'string', 'max:11', 'regex:/^(0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/'],
            'tax_rate_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'stock_adjustment_reason' => ['nullable', 'string', 'max:1000'],
            'low_stock_threshold' => ['required', 'integer', 'min:0'],
            'is_published' => ['nullable', 'boolean'],
            'is_featured' => ['nullable', 'boolean'],
            'is_physical' => ['nullable', 'boolean'],
            'weight_grams' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'length_mm' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'width_mm' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'height_mm' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:3072'],
            'ingredients' => ['nullable', 'string', 'max:1000'],
            'storage_instructions' => ['nullable', 'string', 'max:1000'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
        ]);

        $category = $this->assertVisibleCategory((int) $validated['product_category_id']);
        if ($category->company_id !== $product->company_id) {
            throw ValidationException::withMessages([
                'product_category_id' => 'A product cannot be moved to another company by changing its category.',
            ]);
        }

        $branchId = isset($validated['branch_id']) && $validated['branch_id'] !== ''
            ? (int) $validated['branch_id']
            : null;
        $this->assertVisibleBranch($branchId, $product->company_id);
        if ($branchId !== $product->branch_id
            && ! app(BusinessAccessService::class)->canManageCompany($request->user(), $product->company_id, $branchId)) {
            throw ValidationException::withMessages([
                'branch_id' => 'Only a company owner or manager can reassign a product to another branch.',
            ]);
        }

        if ($branchId !== $product->branch_id
            && ($product->stock_quantity > 0 || $product->orderItems()->exists() || $product->inventoryMovements()->exists())) {
            throw ValidationException::withMessages([
                'branch_id' => 'Products with stock or movement history cannot change inventory branches until branch transfers are implemented.',
            ]);
        }

        $priceMinor = $this->decimalToMinor($validated['price'], 'price');
        $salePriceMinor = isset($validated['sale_price']) && $validated['sale_price'] !== ''
            ? $this->decimalToMinor($validated['sale_price'], 'sale_price')
            : null;
        if ($salePriceMinor !== null && $salePriceMinor > $priceMinor) {
            throw ValidationException::withMessages(['sale_price' => 'The sale price cannot exceed the regular product price.']);
        }
        $canManageCost = Gate::allows('manageCostPrice', $product);
        $hasCostPriceInput = array_key_exists('cost_price', $validated);
        $newCostPriceMinor = $hasCostPriceInput && $validated['cost_price'] !== null && $validated['cost_price'] !== ''
            ? $this->decimalToMinor($validated['cost_price'], 'cost_price')
            : null;

        $isPhysical = $request->has('is_physical') ? $request->boolean('is_physical') : (bool) $product->is_physical;

        $updateData = [
            'product_category_id' => (int) $validated['product_category_id'],
            'branch_id' => $branchId,
            'name' => $validated['name'],
            'sku' => strtoupper($validated['sku']),
            'short_description' => $validated['short_description'] ?? null,
            'description' => $validated['description'] ?? null,
            'brand' => $validated['brand'] ?? null,
            'product_type' => $validated['product_type'] ?? null,
            'price_minor' => $priceMinor,
            'sale_price_minor' => $salePriceMinor,
            'tax_rate_bps' => (int) ($validated['tax_rate_bps'] ?? $product->tax_rate_bps),
            'low_stock_threshold' => (int) $validated['low_stock_threshold'],
            'is_published' => $request->boolean('is_published'),
            'is_featured' => $request->boolean('is_featured'),
            'is_physical' => $isPhysical,
            'weight_grams' => $isPhysical && isset($validated['weight_grams']) ? (int) $validated['weight_grams'] : null,
            'length_mm' => $isPhysical && isset($validated['length_mm']) ? (int) $validated['length_mm'] : null,
            'width_mm' => $isPhysical && isset($validated['width_mm']) ? (int) $validated['width_mm'] : null,
            'height_mm' => $isPhysical && isset($validated['height_mm']) ? (int) $validated['height_mm'] : null,
            'ingredients' => $validated['ingredients'] ?? null,
            'storage_instructions' => $validated['storage_instructions'] ?? null,
            'meta_title' => $validated['meta_title'] ?? null,
            'meta_description' => $validated['meta_description'] ?? null,
        ];

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('products', 'public');
            if ($path !== false) {
                $updateData['image_path'] = Storage::url($path);
            }
        }

        $targetStock = (int) $validated['stock_quantity'];
        $reason = trim((string) ($validated['stock_adjustment_reason'] ?? ''));
        if ($targetStock !== (int) $product->stock_quantity && $reason === '') {
            throw ValidationException::withMessages([
                'stock_adjustment_reason' => 'Explain the stock change so it can be reconciled later.',
            ]);
        }

        $oldPriceMinor = (int) $product->price_minor;
        $oldSalePriceMinor = $product->sale_price_minor === null ? null : (int) $product->sale_price_minor;
        $oldCostPriceMinor = $canManageCost ? $product->ownerCostPriceMinor($request->user()) : null;
        DB::transaction(function () use ($product, $updateData, $targetStock, $reason, $request, $canManageCost, $hasCostPriceInput, $newCostPriceMinor): void {
            $lockedProduct = Product::query()->withoutGlobalScopes()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();
            $lockedProduct->update($updateData);
            if ($canManageCost && $hasCostPriceInput) {
                $lockedProduct->setOwnerCostPriceMinor($request->user(), $newCostPriceMinor)->save();
            }
            if ($targetStock !== (int) $lockedProduct->stock_quantity) {
                app(InventoryMovementService::class)->adjustToQuantity(
                    $lockedProduct,
                    $request->user(),
                    $targetStock,
                    $reason,
                    (string) Str::uuid(),
                );
            }
        });

        $auditPayload = [
            'product_id' => $product->id, 'company_id' => $product->company_id, 'branch_id' => $product->branch_id,
            'old_price_minor' => $oldPriceMinor, 'new_price_minor' => $priceMinor,
            'old_sale_price_minor' => $oldSalePriceMinor, 'new_sale_price_minor' => $salePriceMinor,
            'tax_rate_bps' => (int) $updateData['tax_rate_bps'],
            'currency' => $product->currency,
        ];
        if ($canManageCost && $hasCostPriceInput && $oldCostPriceMinor !== $newCostPriceMinor) {
            $auditPayload['cost_price_updated'] = true;
        }

        AdminAuditLog::record(
            'product.update',
            "Updated product '{$product->name}' (SKU: {$product->sku}).",
            $auditPayload
        );

        return redirect()->route('admin.products.index')->with('success', "Product '{$product->name}' updated successfully.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        Gate::authorize('delete', $product);

        // Check if product has been ordered
        if ($product->orderItems()->exists() || $product->inventoryMovements()->exists() || $product->branchPrices()->exists()) {
            return redirect()->route('admin.products.index')
                ->with('error', "Cannot delete '{$product->name}' because order, inventory, or branch pricing history exists. Archive it instead.");
        }

        $name = $product->name;
        $sku = $product->sku;
        $product->delete();

        AdminAuditLog::record(
            'product.delete',
            "Deleted product '{$name}' (SKU: {$sku}).",
            [
                'sku' => $sku,
                'company_id' => $product->company_id,
                'branch_id' => $product->branch_id,
            ]
        );

        return redirect()->route('admin.products.index')->with('success', "Product '{$name}' was deleted successfully.");
    }

    public function archive(Request $request, Product $product): RedirectResponse
    {
        Gate::authorize('update', $product);
        if ($product->archived_at !== null) {
            return redirect()->route('admin.products.index')->with('success', "'{$product->name}' is already archived.");
        }

        DB::transaction(function () use ($product): void {
            $locked = Product::query()->withoutGlobalScopes()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill(['is_published' => false, 'archived_at' => now()])->save();
        });
        AdminAuditLog::record('product.archive', "Archived product '{$product->name}'.", [
            'product_id' => $product->id, 'company_id' => $product->company_id, 'branch_id' => $product->branch_id,
        ]);

        return redirect()->route('admin.products.index')->with('success', "'{$product->name}' was archived and is no longer purchasable.");
    }

    private function assertVisibleCategory(int $categoryId): ProductCategory
    {
        $category = ProductCategory::query()->whereKey($categoryId)->first();
        if ($category === null) {
            throw ValidationException::withMessages([
                'product_category_id' => 'Choose a category in your assigned company.',
            ]);
        }

        return $category;
    }

    private function decimalToMinor(string $value, string $field = 'price'): int
    {
        if (! preg_match('/^(0|[1-9][0-9]*)(?:\.([0-9]{1,2}))?$/', $value, $matches)) {
            throw ValidationException::withMessages([$field => 'Enter a non-negative amount with no more than two decimal places.']);
        }
        $minor = ((int) $matches[1] * 100) + (int) str_pad($matches[2] ?? '', 2, '0');
        if ($minor > 4_294_967_295) {
            throw ValidationException::withMessages([$field => 'The amount exceeds the maximum supported by the current product schema.']);
        }

        return $minor;
    }

    private function assertVisibleBranch(?int $branchId, int $companyId): void
    {
        if ($branchId !== null && ! Branch::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->whereKey($branchId)
            ->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => 'Choose an active branch in the product company.',
            ]);
        }
    }
}
