@extends('layouts.admin')

@section('title', 'Shop Categories')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-[#173F32]">Shop Categories</h1>
        <p class="text-xs text-[#69736B] mt-1">Organize products into parent categories and subcategories (up to {{ \App\Services\ProductCategoryService::MAX_DEPTH }} levels).</p>
    </div>

    @if($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-800">
            <p class="font-bold">Please review the category form:</p>
            <ul class="mt-1 list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Add Category Form --}}
        <div class="lg:col-span-1">
            <div class="rounded-2xl border border-[#245C45]/15 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-bold text-[#173F32] mb-4">Add New Category</h2>

                <form method="POST" action="{{ route('admin.categories.store') }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <div>
                        <label for="name" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1">
                            Category Name <span class="text-red-500">*</span>
                        </label>
                        <input
                            type="text"
                            name="name"
                            id="name"
                            value="{{ old('name') }}"
                            required
                            placeholder="e.g. Pet Beds &amp; Blankets"
                            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                        />
                        @error('name')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="parent_id" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1">
                            Parent Category <span class="text-gray-400 font-normal">(Optional)</span>
                        </label>
                        <select
                            name="parent_id"
                            id="parent_id"
                            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                        >
                            <option value="">Top-level category</option>
                            @foreach($categoryTree as $node)
                                @php $parentOption = $node['category']; @endphp
                                @if($node['depth'] < \App\Services\ProductCategoryService::MAX_DEPTH - 1)
                                    <option value="{{ $parentOption->id }}" @selected(old('parent_id') == $parentOption->id)>
                                        {{ str_repeat('— ', $node['depth']) }}{{ $parentOption->name }}{{ $parentOption->is_active ? '' : ' (Inactive)' }}
                                    </option>
                                @endif
                            @endforeach
                        </select>
                        @error('parent_id')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="description" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1">
                            Description
                        </label>
                        <textarea
                            name="description"
                            id="description"
                            rows="2"
                            placeholder="Brief description for customers"
                            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                        >{{ old('description') }}</textarea>
                    </div>

                    <div>
                        <label for="image" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1">
                            Category Image <span class="text-gray-400 font-normal">(Optional)</span>
                        </label>
                        <input
                            type="file"
                            name="image"
                            id="image"
                            accept="image/png,image/jpeg,image/webp"
                            class="w-full rounded-xl border border-gray-200 px-3 py-1.5 text-xs text-[#202820] file:mr-2 file:rounded-lg file:border-0 file:bg-[#245C45] file:px-2.5 file:py-1 file:text-[11px] file:font-semibold file:text-white"
                        />
                    </div>

                    <div>
                        <label for="order" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1">
                            Display Sort Order
                        </label>
                        <input
                            type="number"
                            min="0"
                            name="order"
                            id="order"
                            value="{{ old('order', 0) }}"
                            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none focus:ring-1 focus:ring-[#245C45]"
                        />
                    </div>

                    <div class="space-y-2 border-t border-gray-100 pt-3">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#69736B]">SEO Metadata (Optional)</p>
                        <input
                            type="text"
                            name="meta_title"
                            value="{{ old('meta_title') }}"
                            maxlength="160"
                            placeholder="SEO Meta Title"
                            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none"
                        />
                        <textarea
                            name="meta_description"
                            rows="2"
                            maxlength="320"
                            placeholder="SEO Meta Description"
                            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs text-[#202820] focus:border-[#245C45] focus:outline-none"
                        >{{ old('meta_description') }}</textarea>
                    </div>

                    <div>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input
                                type="checkbox"
                                name="is_active"
                                value="1"
                                {{ old('is_active', '1') ? 'checked' : '' }}
                                class="rounded border-gray-300 text-[#245C45] focus:ring-[#245C45]"
                            />
                            <span class="text-xs font-semibold text-[#173F32]">Active in shop navigation</span>
                        </label>
                    </div>

                    <button
                        type="submit"
                        class="w-full rounded-xl bg-[#245C45] py-2.5 text-xs font-semibold text-white shadow-sm hover:bg-[#173F32] transition-colors"
                    >
                        Save Category
                    </button>
                </form>
            </div>
        </div>

        {{-- Categories Table --}}
        <div class="lg:col-span-2">
            <div class="overflow-hidden rounded-2xl border border-[#245C45]/15 bg-white shadow-sm">
                <div class="border-b border-gray-100 bg-[#FAF8F2] px-6 py-3.5 flex items-center justify-between">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-[#173F32]">Category Hierarchy</h3>
                    <span class="text-xs text-[#69736B]">{{ $categories->count() }} total</span>
                </div>

                @if($categoryTree->isEmpty())
                    <div class="p-8 text-center text-xs text-[#69736B]">
                        No shop categories created yet.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-gray-100 bg-gray-50/50 text-[11px] font-bold uppercase tracking-wider text-[#69736B]">
                                <tr>
                                    <th class="py-3 pl-6 pr-3">Category</th>
                                    <th class="px-3 py-3">Slug</th>
                                    <th class="px-3 py-3 text-center">Products</th>
                                    <th class="px-3 py-3 text-center">Order</th>
                                    <th class="px-3 py-3">Status</th>
                                    <th class="py-3 pl-3 pr-6 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($categoryTree as $node)
                                    @php
                                        $cat = $node['category'];
                                        $depth = $node['depth'];
                                    @endphp
                                    <tr class="hover:bg-gray-50/70 transition-colors">
                                        <td class="py-3 pl-6 pr-3">
                                            <div class="flex items-start gap-2.5" style="padding-left: {{ $depth * 18 }}px">
                                                @if($cat->image_path)
                                                    <img src="{{ $cat->image_path }}" alt="{{ $cat->name }}" class="h-8 w-8 rounded-lg object-cover border border-gray-200 shrink-0" />
                                                @endif
                                                <div>
                                                    <div class="flex items-center gap-1.5 font-bold text-[#173F32]">
                                                        @if($depth > 0)
                                                            <span class="text-[#69736B] font-normal">&rdsh;</span>
                                                        @endif
                                                        <span>{{ $cat->name }}</span>
                                                        @if($depth === 0)
                                                            <span class="rounded bg-[#FAF8F2] px-1.5 py-0.5 text-[10px] font-semibold text-[#245C45]">Parent</span>
                                                        @else
                                                            <span class="rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-medium text-[#69736B]">Subcategory</span>
                                                        @endif
                                                    </div>
                                                    @if($cat->parent)
                                                        <div class="text-[11px] text-[#69736B]">Under: {{ $cat->parent->name }}</div>
                                                    @endif
                                                    @if($cat->description)
                                                        <div class="text-[11px] text-[#69736B] line-clamp-1">{{ $cat->description }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-3 py-3 font-mono text-[11px] text-gray-500">{{ $cat->slug }}</td>
                                        <td class="px-3 py-3 text-center">
                                            <a
                                                href="{{ route('admin.products.index', ['category' => $cat->id]) }}"
                                                class="inline-flex items-center rounded-full bg-[#FAF8F2] px-2.5 py-0.5 text-[11px] font-bold text-[#245C45] hover:bg-[#245C45] hover:text-white transition-colors"
                                            >
                                                {{ $cat->products_count }}
                                            </a>
                                        </td>
                                        <td class="px-3 py-3 text-center text-gray-600 font-mono">{{ $cat->order }}</td>
                                        <td class="px-3 py-3">
                                            @if($cat->is_active)
                                                <span class="rounded-md bg-green-50 px-2 py-0.5 text-[10px] font-bold text-green-700 ring-1 ring-inset ring-green-600/20">Active</span>
                                            @else
                                                <span class="rounded-md bg-gray-100 px-2 py-0.5 text-[10px] font-bold text-gray-600">Inactive</span>
                                            @endif
                                        </td>
                                        <td class="py-3 pl-3 pr-6 text-right">
                                            <div class="flex flex-col items-end gap-1.5">
                                                <div class="flex items-center justify-end gap-2">
                                                    <details class="inline-block text-left">
                                                        <summary class="cursor-pointer rounded-lg border border-gray-200 px-2 py-1 text-[11px] font-semibold text-[#173F32] hover:bg-[#FAF8F2]">
                                                            Edit
                                                        </summary>
                                                        <form method="POST" action="{{ route('admin.categories.update', $cat) }}" enctype="multipart/form-data" class="mt-2 w-72 rounded-xl border border-[#245C45]/20 bg-[#FAF8F2] p-3 space-y-2.5 shadow-sm">
                                                            @csrf
                                                            @method('PUT')
                                                            <div>
                                                                <label class="block text-[10px] font-bold uppercase text-[#173F32] mb-0.5">Name</label>
                                                                <input type="text" name="name" value="{{ $cat->name }}" required class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs" />
                                                            </div>
                                                            <div>
                                                                <label class="block text-[10px] font-bold uppercase text-[#173F32] mb-0.5">Parent</label>
                                                                <select name="parent_id" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs">
                                                                    <option value="">Top-level category</option>
                                                                    @foreach($categoryTree as $opt)
                                                                        @if($opt['category']->id !== $cat->id)
                                                                            <option value="{{ $opt['category']->id }}" @selected($cat->parent_id === $opt['category']->id)>
                                                                                {{ str_repeat('— ', $opt['depth']) }}{{ $opt['category']->name }}
                                                                            </option>
                                                                        @endif
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                            <div>
                                                                <label class="block text-[10px] font-bold uppercase text-[#173F32] mb-0.5">Order</label>
                                                                <input type="number" name="order" min="0" value="{{ $cat->order }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs" />
                                                            </div>
                                                            <div>
                                                                <label class="block text-[10px] font-bold uppercase text-[#173F32] mb-0.5">Description</label>
                                                                <textarea name="description" rows="2" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs">{{ $cat->description }}</textarea>
                                                            </div>
                                                            <div>
                                                                <label class="block text-[10px] font-bold uppercase text-[#173F32] mb-0.5">SEO Title</label>
                                                                <input type="text" name="meta_title" maxlength="160" value="{{ $cat->meta_title }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs" />
                                                            </div>
                                                            <div>
                                                                <label class="block text-[10px] font-bold uppercase text-[#173F32] mb-0.5">SEO Description</label>
                                                                <textarea name="meta_description" rows="2" maxlength="320" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs">{{ $cat->meta_description }}</textarea>
                                                            </div>
                                                            <div>
                                                                <label class="block text-[10px] font-bold uppercase text-[#173F32] mb-0.5">Category Image</label>
                                                                @if($cat->image_path)
                                                                    <div class="mb-1.5 flex items-center gap-2">
                                                                        <img src="{{ $cat->image_path }}" alt="{{ $cat->name }}" class="h-10 w-10 rounded-lg object-cover border border-gray-200" />
                                                                        <label class="flex items-center gap-1.5 text-[11px] text-red-700 cursor-pointer">
                                                                            <input type="checkbox" name="remove_image" value="1" class="rounded border-gray-300 text-red-600" />
                                                                            <span>Remove image</span>
                                                                        </label>
                                                                    </div>
                                                                @endif
                                                                <input type="file" name="image" accept="image/png,image/jpeg,image/webp" class="w-full rounded-lg border border-gray-200 bg-white px-2 py-1 text-[11px]" />
                                                            </div>
                                                            <label class="flex items-center gap-2 text-xs text-[#173F32]">
                                                                <input type="checkbox" name="is_active" value="1" @checked($cat->is_active) class="rounded border-gray-300 text-[#245C45]" />
                                                                <span>Active</span>
                                                            </label>
                                                            <button type="submit" class="w-full rounded-lg bg-[#245C45] py-1.5 text-xs font-semibold text-white hover:bg-[#173F32]">
                                                                Update Category
                                                            </button>
                                                        </form>
                                                    </details>

                                                    @if((int) ($cat->products_count ?? 0) === 0 && (int) ($cat->children_count ?? 0) === 0)
                                                        <form
                                                            method="POST"
                                                            action="{{ route('admin.categories.destroy', $cat) }}"
                                                            onsubmit="return confirm('Delete category \'{{ $cat->name }}\'?');"
                                                            class="inline"
                                                        >
                                                            @csrf
                                                            @method('DELETE')
                                                            <button
                                                                type="submit"
                                                                class="rounded p-1 text-gray-400 hover:text-red-600 transition-colors"
                                                                title="Delete"
                                                            >
                                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                                </svg>
                                                            </button>
                                                        </form>
                                                    @else
                                                        <span class="text-[10px] text-[#69736B]" title="Has products or subcategories; deactivate instead">In use</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
