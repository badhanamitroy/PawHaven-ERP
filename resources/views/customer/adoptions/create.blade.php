<x-layouts::app :title="__('Submit Adoption / Rehoming Post')">
    <div class="flex flex-col gap-6 max-w-4xl mx-auto">
        @if ($errors->any())
            <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800">
                <p class="font-bold">Please fix the following errors:</p>
                <ul class="list-disc list-inside mt-1 space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="rounded-3xl border border-[#202820]/10 bg-white p-6 sm:p-8 shadow-xs">
            <div class="inline-flex items-center gap-2 text-xs font-semibold text-[#69736B] uppercase tracking-wider">
                <a href="{{ route('dashboard') }}" class="hover:underline">My Dashboard</a>
                <span>&bull;</span>
                <a href="{{ route('customer.adoptions.index') }}" class="hover:underline">My Adoption Posts</a>
                <span>&bull;</span>
                <span>Create</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-[#173F32] mt-1">
                Submit Adoption or Rehoming Post
            </h1>
            <p class="text-xs sm:text-sm text-[#69736B] mt-1">
                Community adoption, rescue, and rehoming posts are always free (zero commercial fee) and require administrator approval before appearing publicly.
            </p>
        </div>

        <form
            method="POST"
            action="{{ route('customer.adoptions.store') }}"
            enctype="multipart/form-data"
            class="space-y-6"
            x-data="{
                selectedCategory: '{{ old('pet_category_id', '') }}',
                previews: [],
                handleFiles(event) {
                    this.previews = [];
                    const files = Array.from(event.target.files || []).slice(0, 5);
                    files.forEach((file) => {
                        const reader = new FileReader();
                        reader.onload = (e) => this.previews.push({ name: file.name, url: e.target.result });
                        reader.readAsDataURL(file);
                    });
                }
            }"
        >
            @csrf

            <div class="rounded-3xl border border-[#202820]/10 bg-white p-6 sm:p-8 shadow-xs space-y-6">
                <div>
                    <label for="title" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Pet Name / Post Title <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        name="title"
                        id="title"
                        maxlength="160"
                        value="{{ old('title') }}"
                        placeholder="e.g. Gentle Indoor Cat Looking for a Loving Home"
                        required
                        class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                    >
                    @error('title') <span class="text-xs text-rose-600 block mt-1">{{ $message }}</span> @enderror
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="listing_type" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                            Post Type <span class="text-rose-500">*</span>
                        </label>
                        <select
                            name="listing_type"
                            id="listing_type"
                            required
                            class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                        >
                            <option value="adoption" @selected(old('listing_type', 'adoption') === 'adoption')>Adoption (Free)</option>
                            <option value="rehoming" @selected(old('listing_type') === 'rehoming')>Gentle Rehoming</option>
                            <option value="rescue" @selected(old('listing_type') === 'rescue')>Rescue</option>
                        </select>
                        @error('listing_type') <span class="text-xs text-rose-600 block mt-1">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label for="pet_category_id" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                            Pet Category <span class="text-rose-500">*</span>
                        </label>
                        <select
                            name="pet_category_id"
                            id="pet_category_id"
                            x-model="selectedCategory"
                            required
                            class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                        >
                            <option value="">Select Category...</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('pet_category_id') == $category->id)>
                                    {{ $category->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('pet_category_id') <span class="text-xs text-rose-600 block mt-1">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label for="breed_id" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                            Breed (Optional)
                        </label>
                        <select
                            name="breed_id"
                            id="breed_id"
                            class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                        >
                            <option value="">Optional / Mixed Breed</option>
                            @foreach ($breeds as $breed)
                                <option
                                    value="{{ $breed->id }}"
                                    data-category="{{ $breed->pet_category_id }}"
                                    @selected(old('breed_id') == $breed->id)
                                >
                                    {{ $breed->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('breed_id') <span class="text-xs text-rose-600 block mt-1">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div>
                    <label for="location" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Location (City / Neighborhood) <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        name="location"
                        id="location"
                        value="{{ old('location') }}"
                        placeholder="e.g. Dhaka, Banani"
                        required
                        class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                    >
                    @error('location') <span class="text-xs text-rose-600 block mt-1">{{ $message }}</span> @enderror
                </div>

                @if(isset($branches) && $branches->isNotEmpty())
                    <div>
                        <label for="branch_id" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                            Coordinating Branch (Optional)
                        </label>
                        <select
                            name="branch_id"
                            id="branch_id"
                            class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                        >
                            <option value="">Central Coordination (Auto-Assign)</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>
                                    {{ $branch->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('branch_id') <span class="text-xs text-rose-600 block mt-1">{{ $message }}</span> @enderror
                    </div>
                @endif

                <div>
                    <label for="description" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Pet Details, Age &amp; Care Notes <span class="text-rose-500">*</span>
                    </label>
                    <textarea
                        name="description"
                        id="description"
                        rows="5"
                        required
                        placeholder="Include approximate age, temperament, diet, vaccination notes, and the kind of home you are looking for..."
                        class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                    >{{ old('description') }}</textarea>
                    @error('description') <span class="text-xs text-rose-600 block mt-1">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label for="images" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Pet Photos (Up to 5 photos; JPG, PNG, or WEBP, max 2MB each)
                    </label>
                    <input
                        type="file"
                        name="images[]"
                        id="images"
                        multiple
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        @change="handleFiles($event)"
                        class="w-full px-4 py-2.5 rounded-xl border border-dashed border-[#202820]/25 bg-[#FAF8F2] text-xs focus:outline-none file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#245C45] file:text-white hover:file:bg-[#173F32]"
                    >
                    <p class="text-[11px] text-[#69736B] mt-1.5">
                        Demo &amp; Welfare Notice: Uploaded demo images are illustrative only and do not represent confirmed real-world animal availability until verified.
                    </p>
                    @error('images') <span class="text-xs text-rose-600 block mt-1">{{ $message }}</span> @enderror
                    @error('images.*') <span class="text-xs text-rose-600 block mt-1">{{ $message }}</span> @enderror

                    <template x-if="previews.length > 0">
                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 mt-4">
                            <template x-for="(item, idx) in previews" :key="idx">
                                <div class="rounded-xl overflow-hidden border border-[#202820]/15 bg-[#FAF8F2] aspect-square">
                                    <img :src="item.url" :alt="item.name" class="w-full h-full object-cover">
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4">
                <a href="{{ route('customer.adoptions.index') }}" class="px-5 py-2.5 rounded-xl text-xs font-semibold text-[#69736B] hover:text-[#202820]">
                    Cancel
                </a>

                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="submit"
                        name="action"
                        value="draft"
                        class="px-5 py-2.5 rounded-xl text-xs font-semibold text-[#173F32] bg-white border border-[#202820]/15 hover:bg-[#FAF8F2] transition-colors"
                    >
                        Save Draft
                    </button>
                    <button
                        type="submit"
                        name="action"
                        value="submit"
                        class="px-6 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider text-white bg-[#245C45] hover:bg-[#173F32] shadow-xs transition-colors"
                    >
                        Submit for Review
                    </button>
                </div>
            </div>
        </form>
    </div>
</x-layouts::app>
