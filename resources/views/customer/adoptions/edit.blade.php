<x-layouts::app :title="__('Edit Adoption / Rehoming Post')">
    <div class="flex flex-col gap-6 max-w-4xl mx-auto">
        @if (session('success'))
            <div role="status" class="cp-card" style="padding:14px 18px;border-color:#B4DFCA;background:#E3F3E9;color:#14573A;font-size:14px;font-weight:600">
                {{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div role="alert" class="cp-card" style="padding:14px 18px;border-color:#F7C7C3;background:#FDECEA;color:#9B1C12;font-size:14px;font-weight:600">
                {{ session('error') }}
            </div>
        @endif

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

        @if ($listing->status === \App\Enums\PetListingStatus::Rejected && $listing->moderationActions->isNotEmpty())
            <div class="rounded-3xl border border-rose-200 bg-rose-50 p-6 text-rose-900 shadow-xs">
                <h3 class="text-sm font-bold text-rose-900">Moderation Feedback — Action Required</h3>
                <p class="text-xs text-rose-800 mt-1">
                    <strong>Administrator Note:</strong> {{ $listing->moderationActions->first()->note ?? 'Please update your post details to meet PawHaven adoption guidelines.' }}
                </p>
            </div>
        @endif

        @if ($listing->status === \App\Enums\PetListingStatus::Removed)
            <div class="rounded-3xl border border-rose-200 bg-rose-50 p-6 text-rose-900 shadow-xs">
                <h3 class="text-sm font-bold text-rose-900">Post Removed by Moderation</h3>
                <p class="text-xs text-rose-800 mt-1">
                    This post has been removed and is locked from further editing or resubmission.
                </p>
            </div>
        @endif

        {{-- Header --}}
        <div class="rounded-3xl border border-[#202820]/10 bg-white p-6 sm:p-8 shadow-xs">
            <div class="inline-flex items-center gap-2 text-xs font-semibold text-[#69736B] uppercase tracking-wider">
                <a href="{{ route('dashboard') }}" class="hover:underline">My Dashboard</a>
                <span>&bull;</span>
                <a href="{{ route('customer.adoptions.index') }}" class="hover:underline">My Adoption Posts</a>
                <span>&bull;</span>
                <span>Edit #{{ $listing->id }}</span>
            </div>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mt-1">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-[#173F32]">
                        Edit: {{ $listing->title }}
                    </h1>
                    <p class="text-xs sm:text-sm text-[#69736B] mt-1">
                        Status: <strong class="uppercase font-semibold text-[#173F32]">{{ str_replace('_', ' ', $listing->status->value) }}</strong>
                    </p>
                </div>
                @if ($listing->status === \App\Enums\PetListingStatus::Published)
                    <a href="{{ route('listings.show', $listing) }}" target="_blank" class="text-xs font-semibold text-[#245C45] hover:underline shrink-0">
                        View Public Listing &rarr;
                    </a>
                @endif
            </div>
        </div>

        {{-- Lifecycle Quick Actions --}}
        @if (in_array($listing->status, [\App\Enums\PetListingStatus::Published, \App\Enums\PetListingStatus::Paused, \App\Enums\PetListingStatus::Draft, \App\Enums\PetListingStatus::Rejected], true))
            <div class="rounded-2xl border border-[#202820]/10 bg-white p-4 flex flex-wrap items-center justify-between gap-3">
                <span class="text-xs font-semibold text-[#5B6460]">Lifecycle Actions:</span>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($listing->status === \App\Enums\PetListingStatus::Published)
                        <form method="POST" action="{{ route('customer.adoptions.status.update', $listing) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="action" value="pause">
                            <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-semibold border border-[#202820]/15 bg-[#FAF8F2] text-[#173F32] hover:bg-white">
                                Pause Listing
                            </button>
                        </form>
                    @endif
                    @if ($listing->status === \App\Enums\PetListingStatus::Paused)
                        <form method="POST" action="{{ route('customer.adoptions.status.update', $listing) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="action" value="resume">
                            <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-semibold bg-[#245C45] text-white hover:bg-[#173F32]">
                                Resume Listing
                            </button>
                        </form>
                    @endif
                    @if (in_array($listing->status, [\App\Enums\PetListingStatus::Published, \App\Enums\PetListingStatus::Paused], true))
                        <form method="POST" action="{{ route('customer.adoptions.status.update', $listing) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="action" value="mark_completed">
                            <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-semibold bg-[#173F32] text-white hover:bg-[#0F2A20]">
                                Mark Adoption Completed
                            </button>
                        </form>
                    @endif
                    @if (in_array($listing->status, [\App\Enums\PetListingStatus::Draft, \App\Enums\PetListingStatus::Rejected], true))
                        <form method="POST" action="{{ route('customer.adoptions.destroy', $listing) }}" onsubmit="return confirm('Delete this adoption post permanently?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-semibold border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100">
                                Delete Draft
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @endif

        {{-- Current Photos --}}
        @if ($listing->images->isNotEmpty())
            <div class="rounded-3xl border border-[#202820]/10 bg-white p-6 shadow-xs">
                <h2 class="text-xs font-bold uppercase tracking-wider text-[#173F32] mb-3">
                    Current Photos ({{ $listing->images->count() }} / 5)
                </h2>
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                    @foreach ($listing->images as $image)
                        <div class="relative rounded-xl overflow-hidden border border-[#202820]/15 bg-[#FAF8F2] aspect-square">
                            <img src="{{ $image->url() }}" alt="{{ $listing->title }}" class="w-full h-full object-cover">
                            @if ($listing->status !== \App\Enums\PetListingStatus::Removed)
                                <form method="POST" action="{{ route('customer.adoptions.images.destroy', [$listing, $image]) }}" class="absolute top-1.5 right-1.5">
                                    @csrf
                                    @method('DELETE')
                                    <button
                                        type="submit"
                                        aria-label="Remove photo"
                                        class="px-2 py-1 rounded-lg bg-black/70 text-white text-[11px] font-semibold hover:bg-rose-700"
                                    >
                                        Remove
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Edit Form --}}
        @if ($listing->status !== \App\Enums\PetListingStatus::Removed)
            <form method="POST" action="{{ route('customer.adoptions.update', $listing) }}" enctype="multipart/form-data" class="space-y-6">
                @csrf
                @method('PUT')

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
                            value="{{ old('title', $listing->title) }}"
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
                                <option value="adoption" @selected(old('listing_type', $listing->listing_type->value) === 'adoption')>Adoption (Free)</option>
                                <option value="rehoming" @selected(old('listing_type', $listing->listing_type->value) === 'rehoming')>Gentle Rehoming</option>
                                <option value="rescue" @selected(old('listing_type', $listing->listing_type->value) === 'rescue')>Rescue</option>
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
                                required
                                class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                            >
                                <option value="">Select Category...</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected(old('pet_category_id', $listing->pet_category_id) == $category->id)>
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
                                    <option value="{{ $breed->id }}" @selected(old('breed_id', $listing->breed_id) == $breed->id)>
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
                            value="{{ old('location', $listing->location) }}"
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
                                <option value="">Central Coordination</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected(old('branch_id', $listing->branch_id) == $branch->id)>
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
                            class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                        >{{ old('description', $listing->description) }}</textarea>
                        @error('description') <span class="text-xs text-rose-600 block mt-1">{{ $message }}</span> @enderror
                    </div>

                    @if ($listing->images->count() < 5)
                        <div>
                            <label for="images" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                                Add More Photos (Up to {{ 5 - $listing->images->count() }} remaining; JPG, PNG, or WEBP, max 2MB each)
                            </label>
                            <input
                                type="file"
                                name="images[]"
                                id="images"
                                multiple
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                class="w-full px-4 py-2.5 rounded-xl border border-dashed border-[#202820]/25 bg-[#FAF8F2] text-xs focus:outline-none file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#245C45] file:text-white hover:file:bg-[#173F32]"
                            >
                            <p class="text-[11px] text-[#69736B] mt-1.5">
                                Demo &amp; Welfare Notice: Uploaded demo images are illustrative only and do not represent confirmed real-world animal availability.
                            </p>
                            @error('images') <span class="text-xs text-rose-600 block mt-1">{{ $message }}</span> @enderror
                            @error('images.*') <span class="text-xs text-rose-600 block mt-1">{{ $message }}</span> @enderror
                        </div>
                    @endif
                </div>

                <div class="flex flex-wrap items-center justify-between gap-4">
                    <a href="{{ route('customer.adoptions.index') }}" class="px-5 py-2.5 rounded-xl text-xs font-semibold text-[#69736B] hover:text-[#202820]">
                        Back to My Posts
                    </a>

                    <div class="flex flex-wrap items-center gap-3">
                        <button
                            type="submit"
                            name="action"
                            value="save"
                            class="px-5 py-2.5 rounded-xl text-xs font-semibold text-[#173F32] bg-white border border-[#202820]/15 hover:bg-[#FAF8F2] transition-colors"
                        >
                            Save Changes
                        </button>
                        @if (in_array($listing->status, [\App\Enums\PetListingStatus::Draft, \App\Enums\PetListingStatus::Rejected], true))
                            <button
                                type="submit"
                                name="action"
                                value="submit"
                                class="px-6 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider text-white bg-[#245C45] hover:bg-[#173F32] shadow-xs transition-colors"
                            >
                                {{ $listing->status === \App\Enums\PetListingStatus::Rejected ? 'Resubmit for Review' : 'Submit for Review' }}
                            </button>
                        @endif
                    </div>
                </div>
            </form>
        @endif
    </div>
</x-layouts::app>
