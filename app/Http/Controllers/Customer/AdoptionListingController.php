<?php

namespace App\Http\Controllers\Customer;

use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Breed;
use App\Models\Company;
use App\Models\ListingImage;
use App\Models\PetCategory;
use App\Models\PetListing;
use App\Models\User;
use App\Services\InAppNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdoptionListingController extends Controller
{
    private const MAX_IMAGES = 5;

    public function index(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $statusFilter = (string) $request->query('status', 'all');

        if ($user->isCustomer()) {
            $filters = $statusFilter === 'all' ? [] : ['post_status' => $statusFilter];

            return redirect()->to(route('dashboard', $filters).'#adoption-posts');
        }

        $baseQuery = $user->petListings()->customerOwned();

        $query = (clone $baseQuery)
            ->with(['petCategory', 'breed', 'images', 'moderationActions'])
            ->latest();

        match ($statusFilter) {
            'published' => $query->where('status', PetListingStatus::Published),
            'pending', 'pending_review' => $query->where('status', PetListingStatus::PendingReview),
            'draft' => $query->where('status', PetListingStatus::Draft),
            'rejected' => $query->where('status', PetListingStatus::Rejected),
            'paused' => $query->where('status', PetListingStatus::Paused),
            'completed' => $query->where('status', PetListingStatus::Completed),
            default => null,
        };

        $listings = $query->paginate(10)->withQueryString();

        return view('customer.adoptions.index', [
            'listings' => $listings,
            'currentFilter' => $statusFilter,
            'counts' => [
                'all' => (clone $baseQuery)->count(),
                'published' => (clone $baseQuery)->where('status', PetListingStatus::Published)->count(),
                'pending' => (clone $baseQuery)->where('status', PetListingStatus::PendingReview)->count(),
                'draft' => (clone $baseQuery)->where('status', PetListingStatus::Draft)->count(),
                'rejected' => (clone $baseQuery)->where('status', PetListingStatus::Rejected)->count(),
                'paused' => (clone $baseQuery)->where('status', PetListingStatus::Paused)->count(),
                'completed' => (clone $baseQuery)->where('status', PetListingStatus::Completed)->count(),
            ],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', [PetListing::class, PetListingType::Adoption]);

        return view('customer.adoptions.create', [
            'categories' => PetCategory::query()->orderBy('name')->get(),
            'breeds' => Breed::query()->orderBy('name')->get(),
            'branches' => Branch::query()->withoutGlobalScopes()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', [PetListing::class, PetListingType::Adoption]);

        $validated = $this->validateListing($request, maxImages: self::MAX_IMAGES, allowedActions: ['draft', 'submit']);
        $uploadedFiles = $this->extractAndVerifyImageFiles($request);

        /** @var User $user */
        $user = $request->user();
        $initialStatus = $validated['action'] === 'submit'
            ? PetListingStatus::PendingReview
            : PetListingStatus::Draft;

        $listing = $this->persistCreatedListing($user, $validated, $initialStatus, $uploadedFiles);

        if ($initialStatus === PetListingStatus::PendingReview) {
            app(InAppNotificationService::class)->notifyListingSubmittedForReview($listing);
        }

        $message = $initialStatus === PetListingStatus::PendingReview
            ? "Adoption post '{$listing->title}' created and submitted for review."
            : "Draft adoption post '{$listing->title}' saved.";

        return redirect()->route('customer.adoptions.index')->with('success', $message);
    }

    public function edit(PetListing $listing): View
    {
        Gate::authorize('update', $listing);

        $listing->load(['images', 'moderationActions']);

        return view('customer.adoptions.edit', [
            'listing' => $listing,
            'categories' => PetCategory::query()->orderBy('name')->get(),
            'breeds' => Breed::query()->orderBy('name')->get(),
            'branches' => Branch::query()->withoutGlobalScopes()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, PetListing $listing): RedirectResponse
    {
        Gate::authorize('update', $listing);

        if ($listing->status === PetListingStatus::Removed) {
            return redirect()->route('customer.adoptions.index')
                ->with('error', 'Listings removed by moderation cannot be edited or resubmitted.');
        }

        $existingCount = $listing->images()->count();
        $remainingSlots = max(0, self::MAX_IMAGES - $existingCount);
        $validated = $this->validateListing($request, maxImages: $remainingSlots, allowedActions: ['save', 'submit']);
        $uploadedFiles = $this->extractAndVerifyImageFiles($request);

        /** @var User $user */
        $user = $request->user();
        $submittedForReview = false;

        $this->persistUpdatedListing($listing, $user, $validated, $uploadedFiles, $submittedForReview);

        if ($submittedForReview) {
            app(InAppNotificationService::class)->notifyListingSubmittedForReview($listing);
        }

        return redirect()->route('customer.adoptions.index')
            ->with('success', "Adoption post '{$listing->title}' updated.");
    }

    public function destroyImage(PetListing $listing, ListingImage $image): RedirectResponse
    {
        Gate::authorize('update', $listing);
        abort_unless((int) $image->pet_listing_id === (int) $listing->id, 404);

        if ($listing->status === PetListingStatus::Removed) {
            return back()->with('error', 'Listings removed by moderation cannot be modified.');
        }

        if ($image->path !== '' && Storage::disk('public')->exists($image->path)) {
            Storage::disk('public')->delete($image->path);
        }

        $image->delete();

        return back()->with('success', 'Photo removed.');
    }

    public function destroy(PetListing $listing): RedirectResponse
    {
        Gate::authorize('delete', $listing);

        if ($listing->adoptionInquiries()->exists() || $listing->orders()->exists()) {
            return back()->with(
                'error',
                'This listing has existing inquiries and cannot be deleted. You can pause or mark it completed instead.'
            );
        }

        foreach ($listing->images as $image) {
            if ($image->path !== '' && Storage::disk('public')->exists($image->path)) {
                Storage::disk('public')->delete($image->path);
            }
            $image->delete();
        }

        $title = $listing->title;
        $listing->delete();

        return redirect()->route('customer.adoptions.index')
            ->with('success', "Adoption post '{$title}' deleted.");
    }

    public function updateStatus(Request $request, PetListing $listing): RedirectResponse
    {
        Gate::authorize('update', $listing);

        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(['pause', 'resume', 'submit_review', 'mark_completed'])],
        ]);

        /** @var User $user */
        $user = $request->user();
        $action = (string) $validated['action'];

        match ($action) {
            'pause' => $listing->pause($user),
            'resume' => $listing->resume($user),
            'submit_review' => $listing->submitForReview($user),
            'mark_completed' => $listing->markCompleted($user),
            default => throw ValidationException::withMessages(['action' => 'Unsupported status action.']),
        };

        if ($action === 'submit_review') {
            app(InAppNotificationService::class)->notifyListingSubmittedForReview($listing);
        }

        return back()->with('success', 'Listing status updated.');
    }

    /**
     * @param  list<string>  $allowedActions
     * @return array<string, mixed>
     */
    private function validateListing(Request $request, int $maxImages, array $allowedActions): array
    {
        $categoryId = $request->input('pet_category_id');

        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'pet_category_id' => ['required', 'integer', 'exists:pet_categories,id'],
            'breed_id' => [
                'nullable',
                'integer',
                Rule::exists('breeds', 'id')->where(fn ($q) => $q->where('pet_category_id', $categoryId)),
            ],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'listing_type' => ['required', 'string', Rule::in(['adoption', 'rescue', 'rehoming'])],
            'location' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:3000'],
            'action' => ['nullable', 'string', Rule::in($allowedActions)],
            'images' => ['nullable', 'array', 'max:'.$maxImages],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'images.max' => $maxImages === 0
                ? 'This listing already has the maximum of 5 photos. Remove a photo before uploading more.'
                : "You may upload at most {$maxImages} photo(s) for this listing.",
            'listing_type.in' => 'Customers may only post adoption, rescue, or rehoming listings.',
        ]);
    }

    /**
     * @return list<UploadedFile>
     */
    private function extractAndVerifyImageFiles(Request $request): array
    {
        $files = $request->file('images');
        if (! is_array($files) || $files === []) {
            return [];
        }

        $verified = [];
        foreach ($files as $index => $file) {
            if (! $file->isValid()) {
                throw ValidationException::withMessages([
                    "images.{$index}" => 'One of the uploaded photos is invalid or corrupted.',
                ]);
            }

            $imageInfo = @getimagesize($file->getRealPath());
            $width = (int) ($imageInfo[0] ?? 0);
            $height = (int) ($imageInfo[1] ?? 0);
            if ($imageInfo === false || $width < 1 || $height < 1 || $width > 6000 || $height > 6000) {
                throw ValidationException::withMessages([
                    "images.{$index}" => 'Uploaded photo must be a valid raster image (JPG, PNG, or WEBP) up to 6000×6000 pixels.',
                ]);
            }

            $verified[] = $file;
        }

        return $verified;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  list<UploadedFile>  $uploadedFiles
     */
    private function persistCreatedListing(
        User $user,
        array $validated,
        PetListingStatus $initialStatus,
        array $uploadedFiles,
    ): PetListing {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($user, $validated, $initialStatus, $uploadedFiles, &$storedPaths): PetListing {
                $listing = new PetListing([
                    'pet_category_id' => (int) $validated['pet_category_id'],
                    'breed_id' => ! empty($validated['breed_id']) ? (int) $validated['breed_id'] : null,
                    'title' => (string) $validated['title'],
                    'description' => (string) $validated['description'],
                    'listing_type' => PetListingType::from((string) $validated['listing_type']),
                    'price_minor' => 0,
                    'location' => (string) $validated['location'],
                ]);
                $listing->setAttribute('seller_id', $user->id);
                $listing->owner_role = 'customer';
                $branch = ! empty($validated['branch_id'])
                    ? Branch::query()->withoutGlobalScopes()->find((int) $validated['branch_id'])
                    : null;
                $listing->company_id = $branch->company_id ?? Company::query()->withoutGlobalScopes()->value('id');
                $listing->branch_id = $branch?->id;
                $listing->status = $initialStatus;
                $listing->save();

                foreach ($uploadedFiles as $position => $file) {
                    $path = $file->store('listings', 'public');
                    if (! is_string($path)) {
                        throw new \RuntimeException('Failed to store uploaded adoption image.');
                    }
                    $storedPaths[] = $path;
                    $listing->images()->create([
                        'path' => $path,
                        'position' => $position,
                    ]);
                }

                return $listing;
            });
        } catch (\Throwable $exception) {
            foreach ($storedPaths as $path) {
                if (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  list<UploadedFile>  $uploadedFiles
     */
    private function persistUpdatedListing(
        PetListing $listing,
        User $user,
        array $validated,
        array $uploadedFiles,
        bool &$submittedForReview,
    ): void {
        $storedPaths = [];

        try {
            DB::transaction(function () use ($listing, $user, $validated, $uploadedFiles, &$storedPaths, &$submittedForReview): void {
                $listing->update([
                    'pet_category_id' => (int) $validated['pet_category_id'],
                    'breed_id' => ! empty($validated['breed_id']) ? (int) $validated['breed_id'] : null,
                    'title' => (string) $validated['title'],
                    'description' => (string) $validated['description'],
                    'listing_type' => PetListingType::from((string) $validated['listing_type']),
                    'price_minor' => 0,
                    'location' => (string) $validated['location'],
                ]);
                if (array_key_exists('branch_id', $validated)) {
                    $branch = ! empty($validated['branch_id'])
                        ? Branch::query()->withoutGlobalScopes()->find((int) $validated['branch_id'])
                        : null;
                    $listing->company_id = $branch->company_id ?? $listing->company_id ?? Company::query()->withoutGlobalScopes()->value('id');
                    $listing->branch_id = $branch?->id;
                    $listing->save();
                }

                if (($validated['action'] ?? null) === 'submit'
                    && in_array($listing->status, [PetListingStatus::Draft, PetListingStatus::Rejected], true)) {
                    $listing->submitForReview($user);
                    $submittedForReview = true;
                }

                $nextPosition = ((int) ($listing->images()->max('position') ?? -1)) + 1;
                foreach ($uploadedFiles as $file) {
                    $path = $file->store('listings', 'public');
                    if (! is_string($path)) {
                        throw new \RuntimeException('Failed to store uploaded adoption image.');
                    }
                    $storedPaths[] = $path;
                    $listing->images()->create([
                        'path' => $path,
                        'position' => $nextPosition,
                    ]);
                    $nextPosition++;
                }
            });
        } catch (\Throwable $exception) {
            foreach ($storedPaths as $path) {
                if (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
            }

            throw $exception;
        }
    }
}
