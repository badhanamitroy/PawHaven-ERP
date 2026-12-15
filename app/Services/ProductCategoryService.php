<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\Company;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductCategoryService
{
    public const MAX_DEPTH = 3;

    /**
     * Load categories ordered hierarchically in a single query (zero N+1).
     *
     * @return Collection<int, array{category: ProductCategory, depth: int}>
     */
    public function orderedTree(?int $companyId = null, bool $onlyActive = false): Collection
    {
        $categories = ProductCategory::query()
            ->with(['company'])
            ->withCount(['products', 'children'])
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
            ->when($onlyActive, fn ($q) => $q->where('is_active', true))
            ->orderBy('order')
            ->orderBy('name')
            ->get();

        $byId = $categories->keyBy('id');
        foreach ($categories as $category) {
            $category->setRelation('parent', $category->parent_id !== null ? $byId->get($category->parent_id) : null);
        }

        $byParent = $categories->groupBy(fn (ProductCategory $cat): int => (int) ($cat->parent_id ?? 0));
        foreach ($categories as $category) {
            $category->setAttribute('children_count', $byParent->get((int) $category->id)?->count() ?? 0);
        }
        $flattened = collect();

        $walk = function (int $parentId, int $depth, array $visited) use (&$walk, $byParent, &$flattened): void {
            /** @var Collection<int, ProductCategory> $nodes */
            $nodes = $byParent->get($parentId, collect());
            foreach ($nodes as $node) {
                if (in_array((int) $node->id, $visited, true)) {
                    continue;
                }
                $flattened->push([
                    'category' => $node,
                    'depth' => $depth,
                ]);
                $walk((int) $node->id, $depth + 1, [...$visited, (int) $node->id]);
            }
        };

        $walk(0, 0, []);

        // Append any orphaned nodes whose parent was inactive when $onlyActive = true.
        if ($flattened->count() < $categories->count()) {
            $seen = $flattened->map(fn (array $item): int => (int) $item['category']->id)->all();
            foreach ($categories as $category) {
                if (! in_array((int) $category->id, $seen, true)) {
                    $flattened->push([
                        'category' => $category,
                        'depth' => 0,
                    ]);
                }
            }
        }

        return $flattened;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data, ?UploadedFile $image = null): ProductCategory
    {
        $assignment = app(BusinessAccessService::class)->creationAssignment(
            $actor,
            false,
            isset($data['company_id']) && $data['company_id'] !== '' ? (int) $data['company_id'] : null,
        );
        $companyId = (int) $assignment['company_id'];
        $isActive = (bool) ($data['is_active'] ?? true);
        $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' ? (int) $data['parent_id'] : null;

        $imagePath = $this->storeImage($image);

        try {
            $category = DB::transaction(function () use ($companyId, $parentId, $data, $imagePath, $isActive): ProductCategory {
                Company::query()->withoutGlobalScopes()->whereKey($companyId)->lockForUpdate()->firstOrFail();

                $this->validateParentAssignment(null, $parentId, $companyId, $isActive);
                $slug = $this->uniqueSlug((string) $data['name']);

                return ProductCategory::create([
                    'company_id' => $companyId,
                    'parent_id' => $parentId,
                    'name' => $data['name'],
                    'slug' => $slug,
                    'description' => $data['description'] ?? null,
                    'image_path' => $imagePath,
                    'order' => (int) ($data['order'] ?? 0),
                    'is_active' => $isActive,
                    'meta_title' => $data['meta_title'] ?? null,
                    'meta_description' => $data['meta_description'] ?? null,
                ]);
            });
        } catch (Throwable $exception) {
            if ($imagePath !== null) {
                $this->deleteStoredImage($imagePath);
            }

            throw $exception;
        }

        AdminAuditLog::record(
            'shop.category.create',
            "Created shop category '{$category->name}'.",
            [
                'category_id' => $category->id,
                'company_id' => $category->company_id,
                'parent_id' => $category->parent_id,
            ]
        );

        return $category;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        User $actor,
        ProductCategory $category,
        array $data,
        ?UploadedFile $image = null,
        bool $removeImage = false,
    ): ProductCategory {
        $companyId = (int) $category->company_id;
        $isActive = (bool) ($data['is_active'] ?? false);
        $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' ? (int) $data['parent_id'] : null;

        $uploadedImagePath = $this->storeImage($image);
        $oldImagePath = null;
        $newImagePath = null;

        try {
            [$oldImagePath, $newImagePath] = DB::transaction(function () use ($category, $companyId, $parentId, $data, $uploadedImagePath, $removeImage, $isActive): array {
                Company::query()->withoutGlobalScopes()->whereKey($companyId)->lockForUpdate()->firstOrFail();

                $locked = ProductCategory::query()
                    ->withoutGlobalScopes()
                    ->whereKey($category->id)
                    ->where('company_id', $companyId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->validateParentAssignment($locked, $parentId, $companyId, $isActive);

                $previousImagePath = $locked->image_path;
                $targetImagePath = $previousImagePath;
                if ($uploadedImagePath !== null) {
                    $targetImagePath = $uploadedImagePath;
                } elseif ($removeImage) {
                    $targetImagePath = null;
                }

                $locked->update([
                    'parent_id' => $parentId,
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'image_path' => $targetImagePath,
                    'order' => (int) ($data['order'] ?? 0),
                    'is_active' => $isActive,
                    'meta_title' => $data['meta_title'] ?? null,
                    'meta_description' => $data['meta_description'] ?? null,
                ]);

                return [$previousImagePath, $targetImagePath];
            });
        } catch (Throwable $exception) {
            if ($uploadedImagePath !== null) {
                $this->deleteStoredImage($uploadedImagePath);
            }

            throw $exception;
        }

        if ($oldImagePath !== null && $oldImagePath !== $newImagePath) {
            $this->deleteStoredImage($oldImagePath);
        }

        $category->refresh();

        AdminAuditLog::record(
            'shop.category.update',
            "Updated shop category '{$category->name}'.",
            [
                'category_id' => $category->id,
                'company_id' => $category->company_id,
                'parent_id' => $category->parent_id,
                'is_active' => $category->is_active,
            ]
        );

        return $category;
    }

    public function delete(User $actor, ProductCategory $category): void
    {
        if ($category->products()->exists() || $category->children()->exists()) {
            throw ValidationException::withMessages([
                'category' => "Cannot delete category '{$category->name}' because it has products or subcategories. Deactivate it instead.",
            ]);
        }

        $name = $category->name;
        $companyId = $category->company_id;
        $imagePath = $category->image_path;

        $category->delete();

        if ($imagePath !== null) {
            $this->deleteStoredImage($imagePath);
        }

        AdminAuditLog::record(
            'shop.category.delete',
            "Deleted shop category '{$name}'.",
            ['name' => $name, 'company_id' => $companyId]
        );
    }

    private function validateParentAssignment(
        ?ProductCategory $current,
        ?int $parentId,
        int $companyId,
        bool $isActive,
    ): void {
        if ($parentId === null) {
            return;
        }

        if ($current !== null && $parentId === (int) $current->id) {
            throw ValidationException::withMessages([
                'parent_id' => 'A category cannot be its own parent.',
            ]);
        }

        $all = ProductCategory::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->get(['id', 'parent_id', 'is_active'])
            ->keyBy('id');

        /** @var ProductCategory|null $parent */
        $parent = $all->get($parentId);
        if ($parent === null) {
            throw ValidationException::withMessages([
                'parent_id' => 'Choose a valid parent category within the same company.',
            ]);
        }

        if ($isActive && ! $parent->is_active) {
            throw ValidationException::withMessages([
                'parent_id' => 'An active category cannot be assigned to an inactive parent category.',
            ]);
        }

        // Walk ancestors to detect cycles and compute parent depth in O(depth) with 1 query.
        $ancestorDepth = 1;
        $cursor = $parent->parent_id;
        $visited = [$parentId];

        while ($cursor !== null) {
            if ($current !== null && (int) $cursor === (int) $current->id) {
                throw ValidationException::withMessages([
                    'parent_id' => 'A category cannot be assigned to one of its own subcategories.',
                ]);
            }

            if (in_array((int) $cursor, $visited, true)) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Circular category hierarchy detected.',
                ]);
            }

            $visited[] = (int) $cursor;
            /** @var ProductCategory|null $next */
            $next = $all->get((int) $cursor);
            $cursor = $next?->parent_id;
            $ancestorDepth++;
        }

        $subtreeDepth = $current !== null ? $this->maxSubtreeDepth((int) $current->id, $all) : 0;
        if (($ancestorDepth + $subtreeDepth) >= self::MAX_DEPTH) {
            throw ValidationException::withMessages([
                'parent_id' => 'Category hierarchy cannot exceed '.self::MAX_DEPTH.' levels deep.',
            ]);
        }
    }

    /**
     * @param  Collection<int|string, ProductCategory>  $all
     */
    private function maxSubtreeDepth(int $rootId, Collection $all): int
    {
        $byParent = $all->groupBy(fn (ProductCategory $cat): int => (int) ($cat->parent_id ?? 0));
        $depth = function (int $id, array $visited) use (&$depth, $byParent): int {
            /** @var Collection<int, ProductCategory> $children */
            $children = $byParent->get($id, collect());
            $max = 0;
            foreach ($children as $child) {
                if (in_array((int) $child->id, $visited, true)) {
                    continue;
                }
                $max = max($max, 1 + $depth((int) $child->id, [...$visited, (int) $child->id]));
            }

            return $max;
        };

        return $depth($rootId, [$rootId]);
    }

    private function uniqueSlug(string $name): string
    {
        $slug = Str::slug($name) ?: Str::uuid()->toString();
        $originalSlug = $slug;
        $count = 1;
        while (ProductCategory::query()->withoutGlobalScopes()->where('slug', $slug)->exists()) {
            $slug = "{$originalSlug}-{$count}";
            $count++;
        }

        return $slug;
    }

    private function storeImage(?UploadedFile $image): ?string
    {
        if ($image === null) {
            return null;
        }

        $path = $image->store('categories', 'public');

        return $path !== false ? Storage::url($path) : null;
    }

    private function deleteStoredImage(string $url): void
    {
        $prefix = '/storage/';
        $position = strpos($url, $prefix);
        if ($position === false) {
            return;
        }

        $relativePath = substr($url, $position + strlen($prefix));
        if (! str_starts_with($relativePath, 'categories/') || str_contains($relativePath, '..')) {
            return;
        }

        try {
            if (Storage::disk('public')->exists($relativePath)) {
                Storage::disk('public')->delete($relativePath);
            }
        } catch (Throwable $exception) {
            Log::warning('Failed to delete category image after database commit.', [
                'path' => $relativePath,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
