<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\ProductCategory;
use App\Services\ProductCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductCategoryController extends Controller
{
    public function index(ProductCategoryService $categoryService): View
    {
        Gate::authorize('viewAny', ProductCategory::class);

        $categoryTree = $categoryService->orderedTree();
        $categories = $categoryTree->pluck('category');
        $companies = Company::query()->where('is_active', true)->orderBy('name')->get();

        return view('admin.categories.index', compact('categories', 'categoryTree', 'companies'));
    }

    public function store(Request $request, ProductCategoryService $categoryService): RedirectResponse
    {
        Gate::authorize('create', ProductCategory::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'parent_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'description' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);
        $category = $categoryService->create($request->user(), $validated, $request->file('image'));

        return redirect()->route('admin.categories.index')->with('success', "Category '{$category->name}' created successfully.");
    }

    public function update(Request $request, ProductCategory $category, ProductCategoryService $categoryService): RedirectResponse
    {
        Gate::authorize('update', $category);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'parent_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'description' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
        ]);

        $validated['is_active'] = $request->boolean('is_active');
        $updated = $categoryService->update(
            $request->user(),
            $category,
            $validated,
            $request->file('image'),
            $request->boolean('remove_image'),
        );

        return redirect()->route('admin.categories.index')->with('success', "Category '{$updated->name}' updated successfully.");
    }

    public function destroy(Request $request, ProductCategory $category, ProductCategoryService $categoryService): RedirectResponse
    {
        Gate::authorize('delete', $category);

        $name = $category->name;
        try {
            $categoryService->delete($request->user(), $category);
        } catch (ValidationException $exception) {
            return redirect()->route('admin.categories.index')
                ->with('error', $exception->validator->errors()->first() ?: "Cannot delete category '{$name}'.");
        }

        return redirect()->route('admin.categories.index')->with('success', "Category '{$name}' deleted successfully.");
    }
}
