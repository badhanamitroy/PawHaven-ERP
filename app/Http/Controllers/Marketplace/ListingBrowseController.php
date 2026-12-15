<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Http\Controllers\Controller;
use App\Models\AdoptionInquiry;
use App\Models\AdoptionInquiryMessage;
use App\Models\Breed;
use App\Models\Company;
use App\Services\AdoptionCaseService;
use App\Models\Order;
use App\Models\PetCategory;
use App\Models\PetListing;
use App\Services\InAppNotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ListingBrowseController extends Controller
{
    /**
     * Browse all publicly available, verified pet listings.
     */
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user()?->isCustomer()) {
            $filters = $request->query();
            $isAdoption = in_array($filters['type'] ?? '', ['adoption', 'rescue', 'rehoming'], true);
            unset($filters['type']);

            if (isset($filters['q'])) {
                $filters[$isAdoption ? 'adoption_q' : 'pet_q'] = $filters['q'];
                unset($filters['q']);
            }

            return redirect()->to(route('dashboard', $filters).($isAdoption ? '#adoption' : '#marketplace'));
        }

        $query = PetListing::query()
            ->where('status', PetListingStatus::Published)
            ->when(Schema::hasColumn('users', 'suspended_at'), function ($q): void {
                $q->whereHas('seller', fn ($sq) => $sq->whereNull('suspended_at'));
            })
            ->with(['petCategory', 'breed', 'images', 'seller']);

        // Filter by category
        if ($categoryId = $request->input('category')) {
            $query->where('pet_category_id', $categoryId);
        }

        // Filter by breed
        if ($breedId = $request->input('breed')) {
            $query->where('breed_id', $breedId);
        }

        // Filter by listing type (e.g. sale vs adoption)
        if ($type = $request->input('type')) {
            if ($type === 'adoption') {
                $query->whereIn('listing_type', [
                    PetListingType::Adoption,
                    PetListingType::Rescue,
                    PetListingType::Rehoming,
                ]);
            } elseif ($type === 'sale') {
                $query->where('listing_type', PetListingType::Sale);
            } elseif ($enumType = PetListingType::tryFrom($type)) {
                $query->where('listing_type', $enumType);
            }
        }

        // Search by keywords (title, description, location)
        if ($search = $request->input('q')) {
            $searchString = trim((string) $search);
            $query->where(function ($q) use ($searchString) {
                $q->where('title', 'like', "%{$searchString}%")
                    ->orWhere('description', 'like', "%{$searchString}%")
                    ->orWhere('location', 'like', "%{$searchString}%");
            });
        }

        // Sort order
        $sort = $request->input('sort', 'latest');
        if ($sort === 'price_asc') {
            $query->orderBy('price_minor', 'asc');
        } elseif ($sort === 'price_desc') {
            $query->orderBy('price_minor', 'desc');
        } else {
            $query->latest();
        }

        $listings = $query->paginate(12)->withQueryString();

        $categories = PetCategory::query()->orderBy('name')->get();
        $breeds = Breed::query()->orderBy('name')->get();

        return view('marketplace.index', [
            'listings' => $listings,
            'categories' => $categories,
            'breeds' => $breeds,
            'currentCategory' => $categoryId ? PetCategory::find($categoryId) : null,
            'currentBreed' => $breedId ? Breed::find($breedId) : null,
            'currentType' => $type,
            'searchQuery' => $search,
            'sort' => $sort,
        ]);
    }

    /**
     * Display a single public pet listing detail page.
     */
    public function show(PetListing $listing): View
    {
        abort_unless(
            Gate::allows('view', $listing),
            404,
            'Pet listing not found or is currently undergoing moderation.'
        );

        $listing->load(['petCategory', 'breed', 'images', 'seller']);

        // Related published listings in the same category (or same type)
        $relatedListings = PetListing::query()
            ->where('status', PetListingStatus::Published)
            ->where('id', '!=', $listing->id)
            ->where(function ($q) use ($listing) {
                if ($listing->pet_category_id) {
                    $q->where('pet_category_id', $listing->pet_category_id);
                } else {
                    $q->where('listing_type', $listing->listing_type);
                }
            })
            ->with(['petCategory', 'breed', 'images'])
            ->latest()
            ->take(3)
            ->get();

        return view('marketplace.show', [
            'listing' => $listing,
            'relatedListings' => $relatedListings,
            'isOwner' => auth()->check() && auth()->id() === $listing->seller_id,
        ]);
    }

    /**
     * Submit a customer purchase request for a commercial pet listing.
     */
    public function purchase(Request $request, PetListing $listing): RedirectResponse
    {
        // Must be published, of type sale, and from a non-suspended seller
        if ($listing->status !== PetListingStatus::Published
            || $listing->listing_type !== PetListingType::Sale
            || $listing->seller?->isSuspended()) {
            abort(400, 'This listing is not eligible for commercial purchase requests.');
        }

        // Sellers cannot purchase their own listing
        if (auth()->id() === $listing->seller_id) {
            return back()->with('error', 'You cannot submit a purchase request for your own listing.');
        }

        $validated = $request->validate([
            'customer_phone' => ['required', 'string', 'max:30'],
            'shipping_address' => ['required', 'string', 'max:500'],
            'shipping_city' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $price = $listing->price_minor ?? 0;
        if ($price < 0 || $price > 4_294_967_295) {
            throw ValidationException::withMessages([
                'listing' => 'This listing price exceeds the amount range supported by order records.',
            ]);
        }

        $order = DB::transaction(function () use ($listing, $user, $validated, $price): Order {
            $order = Order::create([
                'order_number' => 'PET-'.strtoupper(Str::random(8)),
                'user_id' => $user->id,
                'seller_id' => $listing->seller_id,
                'pet_listing_id' => $listing->id,
                'customer_name' => $user->name,
                'customer_email' => $user->email,
                'customer_phone' => $validated['customer_phone'],
                'shipping_address' => $validated['shipping_address'],
                'shipping_city' => $validated['shipping_city'],
                'status' => OrderStatus::Pending,
                'payment_method' => 'cod',
                'payment_status' => PaymentStatus::Pending,
                'subtotal_minor' => $price,
                'delivery_fee_minor' => 0,
                'total_minor' => $price,
                'currency' => $listing->currency,
                'notes' => "Purchase request for pet listing #{$listing->id} ({$listing->title}). Seller: {$listing->seller?->name}. ".($validated['notes'] ?? ''),
            ]);

            $order->items()->create([
                'product_name' => $listing->title,
                'sku' => "PET-{$listing->id}",
                'price_minor' => $price,
                'quantity' => 1,
                'subtotal_minor' => $price,
            ]);

            return $order;
        });

        if ((int) $listing->seller_id > 0) {
            app(InAppNotificationService::class)->send(
                recipient: (int) $listing->seller_id,
                category: 'marketplace',
                type: 'listing.purchase_request',
                title: "New purchase request {$order->order_number}",
                body: "{$user->name} submitted a purchase request for \"{$listing->title}\".",
                actionUrl: route('seller.requests.show', $order, false),
                severity: 'info',
                meta: ['order_id' => $order->id, 'pet_listing_id' => $listing->id],
                dedupeKey: "seller_request:{$order->id}:created",
            );
        }

        return redirect()->route('dashboard')->with(
            'success',
            "Your purchase request for '{$listing->title}' (Request #{$order->order_number}) was submitted to the seller! You can monitor progress on your dashboard."
        );
    }

    /**
     * Submit an adoption inquiry or application for an adoption/rescue post.
     */
    public function inquire(Request $request, PetListing $listing): RedirectResponse
    {
        if ($listing->status !== PetListingStatus::Published
            || $listing->listing_type === PetListingType::Sale
            || ($listing->seller?->isSuspended() ?? false)) {
            abort(400, 'This listing is not eligible for adoption inquiries.');
        }

        if ((int) $request->user()?->id === (int) $listing->seller_id) {
            return back()->with('error', 'You cannot submit an adoption inquiry for your own post.');
        }

        if ($listing->isCustomerOwned()) {
            return $this->inquireCustomerOwnedListing($request, $listing);
        }

        $validated = $request->validate([
            'customer_phone' => ['required', 'string', 'max:30'],
            'shipping_address' => ['required', 'string', 'max:500'],
            'shipping_city' => ['required', 'string', 'max:100'],
            'notes' => ['required', 'string', 'max:1000'], // Household / pet experience details
        ]);

        $user = $request->user();

        $order = DB::transaction(function () use ($listing, $user, $validated): Order {
            $order = Order::create([
                'order_number' => 'ADOPT-'.strtoupper(Str::random(8)),
                'user_id' => $user->id,
                'seller_id' => $listing->seller_id,
                'pet_listing_id' => $listing->id,
                'customer_name' => $user->name,
                'customer_email' => $user->email,
                'customer_phone' => $validated['customer_phone'],
                'shipping_address' => $validated['shipping_address'],
                'shipping_city' => $validated['shipping_city'],
                'status' => OrderStatus::Pending,
                'payment_method' => 'inquiry',
                'payment_status' => PaymentStatus::Pending,
                'subtotal_minor' => 0,
                'delivery_fee_minor' => 0,
                'total_minor' => 0,
                'currency' => $listing->currency,
                'notes' => "Adoption inquiry for pet listing #{$listing->id} ({$listing->title}). Rehoming Shelter/Owner: {$listing->seller?->name}. Applicant Notes: {$validated['notes']}",
            ]);

            $order->items()->create([
                'product_name' => "Adoption: {$listing->title}",
                'sku' => "ADOPT-{$listing->id}",
                'price_minor' => 0,
                'quantity' => 1,
                'subtotal_minor' => 0,
            ]);

            return $order;
        });

        if ((int) $listing->seller_id > 0) {
            app(InAppNotificationService::class)->send(
                recipient: (int) $listing->seller_id,
                category: 'marketplace',
                type: 'listing.adoption_inquiry',
                title: "New adoption inquiry {$order->order_number}",
                body: "{$user->name} submitted an adoption inquiry for \"{$listing->title}\".",
                actionUrl: route('seller.requests.show', $order, false),
                severity: 'info',
                meta: ['order_id' => $order->id, 'pet_listing_id' => $listing->id],
                dedupeKey: "seller_inquiry:{$order->id}:created",
            );
        }

        return redirect()->route('dashboard')->with(
            'success',
            "Your adoption application for '{$listing->title}' (Application #{$order->order_number}) has been sent to the shelter/owner! They will reach out to you."
        );
    }

    private function inquireCustomerOwnedListing(Request $request, PetListing $listing): RedirectResponse
    {
        $validated = $request->validate([
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'shipping_address' => ['nullable', 'string', 'max:500'],
            'shipping_city' => ['nullable', 'string', 'max:100'],
            'notes' => ['required', 'string', 'max:1000'],
        ]);

        $initialBody = trim((string) $validated['notes']);
        if ($initialBody === '') {
            throw ValidationException::withMessages([
                'notes' => 'Please enter a message for the pet owner.',
            ]);
        }

        $user = $request->user();
        if ($user->isSuspended()) {
            abort(403, 'Suspended accounts cannot submit adoption inquiries.');
        }

        $existing = AdoptionInquiry::query()
            ->where('pet_listing_id', $listing->id)
            ->where('applicant_user_id', $user->id)
            ->whereIn('status', ['pending', 'reviewing'])
            ->first();

        if ($existing !== null) {
            return redirect()->route('customer.adoption-inquiries.show', $existing)
                ->with('info', 'You already have an active adoption conversation for this listing.');
        }

        $inquiry = DB::transaction(function () use ($listing, $user, $validated, $initialBody): AdoptionInquiry {
            $lockedListing = PetListing::query()->lockForUpdate()->findOrFail($listing->id);

            $activeDuplicate = AdoptionInquiry::query()
                ->where('pet_listing_id', $lockedListing->id)
                ->where('applicant_user_id', $user->id)
                ->whereIn('status', ['pending', 'reviewing'])
                ->first();

            if ($activeDuplicate !== null) {
                return $activeDuplicate;
            }

            $inquiry = new AdoptionInquiry([
                'applicant_phone' => isset($validated['customer_phone']) ? trim((string) $validated['customer_phone']) ?: null : null,
                'applicant_city' => isset($validated['shipping_city']) ? trim((string) $validated['shipping_city']) ?: null : null,
                'applicant_address' => isset($validated['shipping_address']) ? trim((string) $validated['shipping_address']) ?: null : null,
            ]);
            $inquiry->pet_listing_id = $lockedListing->id;
            $inquiry->company_id = $lockedListing->company_id ?? Company::query()->withoutGlobalScopes()->value('id');
            $inquiry->branch_id = $lockedListing->branch_id;
            $inquiry->setAttribute('applicant_user_id', $user->id);
            $inquiry->last_message_at = now()->toImmutable();
            $inquiry->save();

            $message = new AdoptionInquiryMessage(['body' => $initialBody]);
            $message->adoption_inquiry_id = $inquiry->id;
            $message->setAttribute('sender_user_id', $user->id);
            $message->channel = AdoptionInquiryMessage::CHANNEL_APPLICANT;
            $message->sender_role = 'applicant';
            $message->save();

            return $inquiry;
        });

        app(AdoptionCaseService::class)->assignInitialCoordinator($inquiry);
        app(InAppNotificationService::class)->notifyAdoptionInquiryReceived($inquiry);

        return redirect()->route('customer.adoption-inquiries.show', $inquiry)->with(
            'success',
            "Your adoption inquiry ({$inquiry->inquiry_number}) for '{$listing->title}' has been sent!"
        );
    }

    /**
     * Toggle saving a pet listing for the authenticated customer.
     */
    public function toggleFavorite(Request $request, PetListing $listing): RedirectResponse
    {
        abort_unless(
            Gate::allows('view', $listing),
            404,
            'Pet listing not found or is currently undergoing moderation.'
        );

        $user = $request->user();

        if ($user->savedPets()->where('pet_listing_id', $listing->id)->exists()) {
            $user->savedPets()->detach($listing->id);
            $message = "Removed '{$listing->title}' from your saved pets.";
        } else {
            $user->savedPets()->attach($listing->id);
            $message = "Saved '{$listing->title}' to your favorites!";
        }

        return back()->with('success', $message);
    }
}
