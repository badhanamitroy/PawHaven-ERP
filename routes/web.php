<?php

use App\Enums\OrderStatus;
use App\Enums\SalesChannel;
use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Http\Controllers\Auth\EmailOtpChallengeController;
use App\Http\Controllers\Auth\InvitationRegistrationController;
use App\Http\Controllers\CareersController;
use App\Http\Controllers\CareerOfferController;
use App\Http\Controllers\Customer\AdoptionInquiryController;
use App\Http\Controllers\Customer\AdoptionListingController;
use App\Http\Controllers\Marketplace\ListingBrowseController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderRequestController;
use App\Http\Controllers\PaymentRefundController;
use App\Http\Controllers\ProductReturnController;
use App\Http\Controllers\ShopCartController;
use App\Http\Controllers\ShopController;
use App\Models\Breed;
use App\Models\InAppNotification;
use App\Models\Order;
use App\Models\PetCategory;
use App\Models\PetListing;
use App\Models\User;
use App\Services\FulfilmentService;
use App\Services\HomepageCatalogService;
use App\Services\PricingService;
use App\Services\BusinessAccessService;
use App\Services\OrderInventoryService;
use App\Services\UserDeviceSessionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Fortify\RoutePath;

/** @var Closure(): \Illuminate\View\View $renderHomepage */
$renderHomepage = function () {
    // 1. Featured Commercial Pet Listings (Sale only)
    $featuredListings = PetListing::query()
        ->where('status', PetListingStatus::Published)
        ->where('listing_type', PetListingType::Sale)
        ->with(['petCategory', 'breed', 'images', 'seller'])
        ->latest()
        ->take(6)
        ->get();

    // 2. Featured Adoption & Rescue Highlights (Separate from commercial)
    $featuredAdoptions = PetListing::query()
        ->where('status', PetListingStatus::Published)
        ->whereIn('listing_type', [
            PetListingType::Adoption,
            PetListingType::Rescue,
            PetListingType::Rehoming,
        ])
        ->with(['petCategory', 'breed', 'images', 'seller'])
        ->latest()
        ->take(3)
        ->get();

    // 3. Category discovery counts
    $petCategories = PetCategory::query()
        ->withCount(['petListings' => fn ($query) => $query->where('status', PetListingStatus::Published)])
        ->get();

    // 4. Breed discovery
    $featuredBreeds = Breed::query()
        ->with('petCategory')
        ->latest()
        ->take(4)
        ->get();

    // 5. Featured Shop Products, Active Shop Categories & Active Online Promotions
    $catalog = app(HomepageCatalogService::class);
    $featuredProducts = $catalog->featuredProducts();
    $shopCategories = $catalog->activeShopCategories();
    $activePromotions = $catalog->activeOnlinePromotions();

    return view('welcome', [
        'featuredListings' => $featuredListings,
        'featuredAdoptions' => $featuredAdoptions,
        'petCategories' => $petCategories,
        'featuredBreeds' => $featuredBreeds,
        'featuredProducts' => $featuredProducts,
        'shopCategories' => $shopCategories,
        'activePromotions' => $activePromotions,
    ]);
};

Route::get('/home', $renderHomepage)->name('public.home');

Route::get('careers', [CareersController::class, 'index'])->name('careers.index');
Route::get('careers/{slug}', [CareersController::class, 'show'])->name('careers.show');
Route::post('careers/{slug}/apply', [CareersController::class, 'apply'])->middleware('throttle:5,10,careers-application')->name('careers.apply');
Route::get('career-offers/complete', [CareerOfferController::class, 'complete'])->name('careers.complete');
Route::get('career-offers/verify', [CareerOfferController::class, 'verifyPage'])->name('careers.offers.verify');
Route::post('career-offers/verify', [CareerOfferController::class, 'verify'])->middleware('throttle:5,10,career-otp-verify')->name('careers.offers.verify.submit');
Route::post('career-offers/verify/resend', [CareerOfferController::class, 'resendChallenge'])->middleware('throttle:3,10,career-otp-resend')->name('careers.offers.verify.resend');
Route::get('career-offers/{token}', [CareerOfferController::class, 'show'])->where('token', '[A-Za-z0-9]+')->name('careers.offers.show');
Route::post('career-offers/{token}/accept', [CareerOfferController::class, 'accept'])->middleware('throttle:5,10,career-offer-accept')->where('token', '[A-Za-z0-9]+')->name('careers.offers.accept');
Route::post('career-offers/{token}/decline', [CareerOfferController::class, 'decline'])->middleware('throttle:5,10,career-offer-decline')->where('token', '[A-Za-z0-9]+')->name('careers.offers.decline');
Route::post('career-offers/{token}/resend', [CareerOfferController::class, 'resend'])->middleware('throttle:3,10,career-offer-otp-resend')->where('token', '[A-Za-z0-9]+')->name('careers.offers.resend');

Route::get('/', function (Request $request) use ($renderHomepage) {
    $user = $request->user();

    if ($user) {
        if ($user->isAdmin() || $user->isStaff()) {
            return redirect()->route('admin.dashboard');
        }

        if ($user->isSeller()) {
            return redirect()->route('seller.dashboard');
        }

        abort_unless($user->isCustomer(), 403, 'Access denied. A recognized account role is required.');

        return redirect()->route('dashboard');
    }

    return $renderHomepage();
})->name('home');

// Public Pet Marketplace Browsing & Detail Routes
Route::get('listings', [ListingBrowseController::class, 'index'])->name('listings.index');
Route::get('listings/{listing}', [ListingBrowseController::class, 'show'])->name('listings.show');

// Public PawHaven Shop Storefront & Session Cart
Route::get('shop', [ShopController::class, 'index'])->name('shop.index');
Route::get('shop/cart', [ShopCartController::class, 'index'])->name('shop.cart');
Route::post('shop/cart', [ShopCartController::class, 'add'])->name('shop.cart.add');
Route::patch('shop/cart/{product}', [ShopCartController::class, 'update'])->name('shop.cart.update');
Route::delete('shop/cart/{product}', [ShopCartController::class, 'remove'])->name('shop.cart.remove');
Route::get('shop/{slug}', [ShopController::class, 'show'])->name('shop.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/feed', [NotificationController::class, 'feed'])->middleware('throttle:60,1')->name('notifications.feed');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead'])->whereNumber('notification')->name('notifications.read');
    Route::get('notifications/{notification}/open', [NotificationController::class, 'open'])->whereNumber('notification')->name('notifications.open');

    Route::get('dashboard', function (Request $request) {
        /** @var User $user */
        $user = auth()->user();

        if ($user->isAdmin() || $user->isStaff()) {
            return redirect()->route('admin.dashboard');
        }

        if ($user->isSeller()) {
            return redirect()->route('seller.dashboard');
        }

        abort_unless($user->isCustomer(), 403, 'Access denied. A recognized account role is required.');

        $orders = $user->orders()
            ->with([
                'items.productReturns.reviewedBy', 'items.productReturns.receivedBy', 'items.product', 'petListing.images', 'seller',
                'paymentTransactions.refunds.initiatedBy', 'paymentTransactions.refunds.approvedBy',
                'fulfilmentEvents' => fn ($events) => $events->select(['id', 'order_id', 'event_type', 'to_status', 'buyer_message', 'created_at'])
                    ->whereNotNull('buyer_message')->orderBy('created_at'),
            ])
            ->latest()
            ->paginate(10);

        $savedPets = $user->savedPets()
            ->where('pet_listings.status', PetListingStatus::Published)
            ->with(['petCategory', 'breed', 'images', 'seller'])
            ->latest()
            ->get();
        $savedPetIds = $savedPets->modelKeys();

        $customerListingsQuery = $user->petListings()
            ->when(Schema::hasColumn('pet_listings', 'owner_role'), fn ($q) => $q->customerOwned());
        $myListingCount = (clone $customerListingsQuery)->count();
        $postStatusFilter = (string) $request->query('post_status', 'all');
        if ($postStatusFilter === 'pending') {
            $postStatusFilter = 'pending_review';
        }
        $postStatus = PetListingStatus::tryFrom($postStatusFilter);
        $myListings = (clone $customerListingsQuery)
            ->when($postStatusFilter !== 'all' && $postStatus, fn ($query) => $query->where('status', $postStatus))
            ->with(['petCategory', 'breed', 'images', 'moderationActions'])
            ->latest()
            ->paginate(10, ['*'], 'posts_page')
            ->withQueryString();

        $hasAdoptionInquiriesTable = Schema::hasTable('adoption_inquiries');

        $receivedAdoptionInquiriesCount = $hasAdoptionInquiriesTable
            ? \App\Models\AdoptionInquiry::query()->forOwner($user)->count()
            : 0;

        $submittedAdoptionInquiriesCount = $hasAdoptionInquiriesTable
            ? \App\Models\AdoptionInquiry::query()->forApplicant($user)->count()
            : 0;

        $listingTypeFilter = (string) $request->query('type', '');
        $listingSearch = trim((string) $request->query('pet_q', ($listingTypeFilter === 'adoption' ? '' : $request->query('q', ''))));
        $adoptionSearch = trim((string) $request->query('adoption_q', ($listingTypeFilter === 'adoption' ? $request->query('q', '') : '')));
        $browseCategoryId = $request->integer('category') ?: null;
        $browseBreedId = $request->integer('breed') ?: null;
        $browseSort = (string) $request->query('sort', 'latest');
        $listingQuery = PetListing::query()
            ->where('status', PetListingStatus::Published)
            ->where('listing_type', PetListingType::Sale)
            ->when($browseCategoryId, fn ($query) => $query->where('pet_category_id', $browseCategoryId))
            ->when($browseBreedId, fn ($query) => $query->where('breed_id', $browseBreedId))
            ->when(Schema::hasColumn('users', 'suspended_at'), fn ($query) => $query->whereHas('seller', fn ($seller) => $seller->whereNull('suspended_at')))
            ->with(['petCategory', 'breed', 'images', 'seller']);

        if ($listingSearch !== '') {
            $listingQuery->where(function ($query) use ($listingSearch): void {
                $query->where('title', 'like', "%{$listingSearch}%")
                    ->orWhere('description', 'like', "%{$listingSearch}%")
                    ->orWhere('location', 'like', "%{$listingSearch}%")
                    ->orWhereHas('breed', fn ($breed) => $breed->where('name', 'like', "%{$listingSearch}%"))
                    ->orWhereHas('petCategory', fn ($category) => $category->where('name', 'like', "%{$listingSearch}%"));
            });
        }

        if ($browseSort === 'price_asc') {
            $listingQuery->orderBy('price_minor');
        } elseif ($browseSort === 'price_desc') {
            $listingQuery->orderByDesc('price_minor');
        } else {
            $listingQuery->latest();
        }

        $marketplaceListings = $listingQuery->paginate(12, ['*'], 'marketplace_page')->withQueryString();
        $adoptionQuery = PetListing::query()
            ->where('status', PetListingStatus::Published)
            ->whereIn('listing_type', [PetListingType::Adoption, PetListingType::Rescue, PetListingType::Rehoming])
            ->when($browseCategoryId, fn ($query) => $query->where('pet_category_id', $browseCategoryId))
            ->when($browseBreedId, fn ($query) => $query->where('breed_id', $browseBreedId))
            ->when(Schema::hasColumn('users', 'suspended_at'), fn ($query) => $query->whereHas('seller', fn ($seller) => $seller->whereNull('suspended_at')))
            ->with(['petCategory', 'breed', 'images', 'seller']);

        if ($adoptionSearch !== '') {
            $adoptionQuery->where(function ($query) use ($adoptionSearch): void {
                $query->where('title', 'like', "%{$adoptionSearch}%")
                    ->orWhere('description', 'like', "%{$adoptionSearch}%")
                    ->orWhere('location', 'like', "%{$adoptionSearch}%")
                    ->orWhereHas('breed', fn ($breed) => $breed->where('name', 'like', "%{$adoptionSearch}%"))
                    ->orWhereHas('petCategory', fn ($category) => $category->where('name', 'like', "%{$adoptionSearch}%"));
            });
        }

        if ($browseSort === 'price_asc') {
            $adoptionQuery->orderBy('price_minor');
        } elseif ($browseSort === 'price_desc') {
            $adoptionQuery->orderByDesc('price_minor');
        } else {
            $adoptionQuery->latest();
        }

        $adoptionBrowseListings = $adoptionQuery->paginate(12, ['*'], 'adoption_page')->withQueryString();
        $browseCategories = PetCategory::query()->orderBy('name')->get();
        $browseBreeds = Breed::query()->orderBy('name')->get();
        $shopCatalog = app(HomepageCatalogService::class);
        $shopCategoryId = $request->integer('shop_category') ?: null;
        $shopSearch = trim((string) $request->query('shop_q', ''));
        $shopSort = (string) $request->query('shop_sort', 'featured');
        $shopCategories = $shopCatalog->activeShopCategories(24);
        $shopQuery = $shopCatalog->publishedStorefrontQuery()
            ->with(['category' => fn ($category) => $category->withoutGlobalScope('business_access')])
            ->when($shopCategoryId, fn ($query) => $query->where('product_category_id', $shopCategoryId));

        if ($shopSearch !== '') {
            $shopQuery->where(function ($query) use ($shopSearch): void {
                $query->where('name', 'like', "%{$shopSearch}%")
                    ->orWhere('short_description', 'like', "%{$shopSearch}%")
                    ->orWhere('description', 'like', "%{$shopSearch}%")
                    ->orWhere('sku', 'like', "%{$shopSearch}%");
            });
        }

        match ($shopSort) {
            'price_asc' => $shopQuery->orderByRaw('COALESCE(sale_price_minor, price_minor) asc'),
            'price_desc' => $shopQuery->orderByRaw('COALESCE(sale_price_minor, price_minor) desc'),
            'newest' => $shopQuery->orderByDesc('created_at')->orderByDesc('id'),
            default => $shopQuery->orderByDesc('is_featured')->orderByDesc('created_at')->orderByDesc('id'),
        };

        $shopProducts = $shopQuery->paginate(12, ['*'], 'shop_page')->withQueryString();
        if ($shopProducts->isNotEmpty()) {
            $displayPricing = app(PricingService::class)->resolveDisplayPricing($shopProducts->getCollection(), SalesChannel::Online);
            foreach ($shopProducts as $product) {
                $pricing = $displayPricing[(int) $product->getKey()] ?? null;
                if ($pricing !== null) {
                    $product->setAttribute('display_base_unit_minor', $pricing['base_unit_minor']);
                    $product->setAttribute('display_effective_unit_minor', $pricing['effective_unit_minor']);
                }
            }
        }
        $cartCount = array_sum(array_map('intval', (array) $request->session()->get(ShopCartController::SESSION_KEY, [])));
        $cartRaw = (array) $request->session()->get(ShopCartController::SESSION_KEY, []);
        $cartProducts = $cartRaw === []
            ? collect()
            : $shopCatalog->publishedStorefrontQuery()
                ->whereIn('id', array_map('intval', array_keys($cartRaw)))
                ->with(['category' => fn ($category) => $category->withoutGlobalScope('business_access')])
                ->get()->keyBy('id');
        if ($cartProducts->isNotEmpty()) {
            $cartPricing = app(PricingService::class)->resolveDisplayPricing($cartProducts->values(), SalesChannel::Online);
            foreach ($cartProducts as $product) {
                $pricing = $cartPricing[(int) $product->getKey()] ?? null;
                if ($pricing !== null) {
                    $product->setAttribute('display_effective_unit_minor', $pricing['effective_unit_minor']);
                }
            }
        }
        $dashboardCartItems = collect($cartRaw)->map(function ($quantity, $productId) use ($cartProducts): ?array {
            $product = $cartProducts->get((int) $productId);
            if (! $product || $product->stock_quantity <= 0) {
                return null;
            }

            return ['product' => $product, 'quantity' => max(1, min((int) $quantity, min(10, (int) $product->stock_quantity)))];
        })->filter()->values();
        $cartCount = $dashboardCartItems->sum('quantity');
        $appearancePreference = $user->resolvedAppearancePreference();
        $notificationPreferences = $user->resolvedNotificationPreferences();
        $currentDeviceId = (int) $request->session()->get(UserDeviceSessionService::SESSION_KEY, 0);
        $deviceSessions = $user->deviceSessions()->latest('last_activity_at')->paginate(20, ['*'], 'devices_page')->withQueryString();
        $inAppNotifications = Schema::hasTable('in_app_notifications')
            ? InAppNotification::query()
                ->visibleTo($user, app(BusinessAccessService::class))
                ->latest('id')
                ->paginate(12, ['*'], 'notifications_page')->withQueryString()
            : collect();
        $receivedInquiries = $hasAdoptionInquiriesTable
            ? \App\Models\AdoptionInquiry::query()->forOwner($user)
                ->with(['petListing.images', 'assignedCoordinator', 'branch', 'ownerMessages'])
                ->latest()->paginate(10, ['*'], 'received_inquiries_page')->withQueryString()
            : collect();
        $submittedInquiries = $hasAdoptionInquiriesTable
            ? \App\Models\AdoptionInquiry::query()->forApplicant($user)
                ->with(['petListing.images', 'assignedCoordinator', 'branch', 'applicantMessages'])
                ->latest()->paginate(10, ['*'], 'submitted_inquiries_page')->withQueryString()
            : collect();

        return view('dashboard', compact(
            'orders',
            'savedPets',
            'savedPetIds',
            'myListings',
            'myListingCount',
            'postStatusFilter',
            'receivedAdoptionInquiriesCount',
            'submittedAdoptionInquiriesCount',
            'marketplaceListings',
            'listingSearch',
            'adoptionBrowseListings',
            'adoptionSearch',
            'browseCategories',
            'browseBreeds',
            'browseCategoryId',
            'browseBreedId',
            'browseSort',
            'shopProducts',
            'shopCategories',
            'shopCategoryId',
            'shopSearch',
            'shopSort',
            'cartCount',
            'dashboardCartItems',
            'appearancePreference',
            'notificationPreferences',
            'currentDeviceId',
            'deviceSessions',
            'inAppNotifications',
            'receivedInquiries',
            'submittedInquiries',
        ));
    })->name('dashboard');

    Route::middleware('customer')->group(function () {
        Route::post('orders/{order}/cancel', function (
            Order $order,
            OrderInventoryService $inventory,
            FulfilmentService $fulfilment,
            Request $request,
        ) {
            Gate::authorize('cancel', $order);

            if ($order->company_id !== null && $order->seller_id === null && $order->pet_listing_id === null) {
                $cancelled = $fulfilment->cancelByBuyer($order, $request->user());

                return $cancelled
                    ? back()->with('success', "Your order #{$order->order_number} has been cancelled.")
                    : back()->with('error', 'This order can no longer be cancelled at its current stage.');
            }

            $cancelledOrder = DB::transaction(function () use ($order, $inventory, $request): ?Order {
                $order = Order::query()->lockForUpdate()->findOrFail($order->id);
                Gate::authorize('cancel', $order);

                if (! $order->status->canTransitionTo(OrderStatus::Cancelled)) {
                    return null;
                }

                $order->status = OrderStatus::Cancelled;
                $order->save();
                $inventory->restoreReservedInventory($order, $request->user());

                return $order;
            });

            if ($cancelledOrder === null) {
                return back()->with('error', 'This request cannot be cancelled at its current stage.');
            }

            return back()->with('success', "Your request #{$cancelledOrder->order_number} has been cancelled.");
        })->name('orders.cancel');

        Route::post('orders/quote', [OrderRequestController::class, 'quote'])->name('orders.quote');
        Route::post('orders/request', [OrderRequestController::class, 'store'])->name('orders.request');
        Route::post('shop/cart/quote', [OrderRequestController::class, 'cartQuote'])->name('shop.cart.quote');
        Route::post('shop/cart/checkout', [OrderRequestController::class, 'checkoutCart'])->name('shop.cart.checkout');
        Route::post('orders/{order}/refunds', [PaymentRefundController::class, 'request'])->name('orders.refunds.store');
        Route::post('orders/{order}/items/{item}/returns', [ProductReturnController::class, 'store'])->name('orders.items.returns.store');

        Route::post('listings/{listing}/purchase', [ListingBrowseController::class, 'purchase'])->name('listings.purchase');
        Route::post('listings/{listing}/inquire', [ListingBrowseController::class, 'inquire'])
            ->middleware('throttle:10,1')
            ->name('listings.inquire');
        Route::post('listings/{listing}/favorite', [ListingBrowseController::class, 'toggleFavorite'])->name('listings.favorite');

        Route::prefix('my/adoptions')->name('customer.adoptions.')->group(function (): void {
            Route::get('/', [AdoptionListingController::class, 'index'])->name('index');
            Route::get('/create', [AdoptionListingController::class, 'create'])->name('create');
            Route::post('/', [AdoptionListingController::class, 'store'])->name('store');
            Route::get('/{listing}/edit', [AdoptionListingController::class, 'edit'])->name('edit');
            Route::put('/{listing}', [AdoptionListingController::class, 'update'])->name('update');
            Route::delete('/{listing}', [AdoptionListingController::class, 'destroy'])->name('destroy');
            Route::delete('/{listing}/images/{image}', [AdoptionListingController::class, 'destroyImage'])->name('images.destroy');
            Route::patch('/{listing}/status', [AdoptionListingController::class, 'updateStatus'])->name('status.update');
        });

        Route::prefix('my/adoption-inquiries')->name('customer.adoption-inquiries.')->group(function (): void {
            Route::get('/', [AdoptionInquiryController::class, 'index'])->name('index');
            Route::get('/{inquiry}', [AdoptionInquiryController::class, 'show'])->name('show');
            Route::post('/{inquiry}/messages', [AdoptionInquiryController::class, 'reply'])->name('reply');
            Route::patch('/{inquiry}/status', [AdoptionInquiryController::class, 'updateStatus'])->name('status.update');
            Route::post('/{inquiry}/request-withdrawal', [AdoptionInquiryController::class, 'requestWithdrawal'])->name('request-withdrawal');
        });
    });
});

Route::middleware('guest')->prefix('login/email-otp')->name('login.otp.')->group(function () {
    Route::get('/', [EmailOtpChallengeController::class, 'show'])->name('show');
    Route::post('/', [EmailOtpChallengeController::class, 'verify'])->middleware('throttle:5,1')->name('verify');
    Route::post('resend', [EmailOtpChallengeController::class, 'resend'])->middleware('throttle:3,1')->name('resend');
    Route::post('cancel', [EmailOtpChallengeController::class, 'cancel'])->name('cancel');
});

Route::middleware('guest')->prefix('invitations')->name('invitations.')->group(function () {
    Route::get('{token}', [InvitationRegistrationController::class, 'show'])->name('register');
    Route::post('{token}', [InvitationRegistrationController::class, 'complete'])->name('complete');
});

// Passkey login is disabled until it can complete the mandatory OTP/TOTP policy.
Route::get(RoutePath::for('passkey.login-options', '/passkeys/login/options'), function () {
    abort(404);
})->name('passkey.login-options');

Route::post(RoutePath::for('passkey.login', '/passkeys/login'), function () {
    abort(404);
})->name('passkey.login');

// Dedicated seller authentication shortcuts
Route::get('seller/login', function () {
    return redirect()->route('login', ['role' => 'seller']);
})->name('seller.login');

Route::get('seller/register', function () {
    return redirect()->route('register');
})->name('seller.register');

Route::get('foundation-smoke-test', function () {
    return \Inertia\Inertia::render('FoundationSmokeTest', [
        'environment' => app()->environment(),
        'stack' => [
            'laravel' => app()->version(),
            'inertia' => 'v3',
            'react' => 'React 19 + TypeScript',
        ],
        'meta' => [
            'title' => 'Foundation Smoke Test',
            'description' => 'Isolated React, TypeScript, and Inertia.js foundation verification page.',
        ],
    ]);
})->name('foundation.smoke-test');

require __DIR__.'/admin.php';
require __DIR__.'/seller.php';
require __DIR__.'/settings.php';
