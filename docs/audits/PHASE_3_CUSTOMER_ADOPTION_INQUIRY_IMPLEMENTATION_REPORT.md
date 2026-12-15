# Phase 3 — Customer Adoption Inquiry & Two-Way Messaging Implementation Report

**Project Root:** `D:\PawHaven\PH Web Version\WebApp`  
**Phase:** 3 of 5  
**Mode:** Autonomous, controlled implementation and verification  

---

## 1. Pre-Implementation Architecture Findings

- `AdoptionInquiry`, `AdoptionInquiryMessage`, `AdoptionInquiryStatus`, and `AdoptionInquiryPolicy` were established in Phase 1, but `ListingBrowseController::inquire()` still routed all adoption inquiries into commercial `Order` (`ADOPT-*`, `payment_method = 'inquiry'`), `InAppNotificationService::notifyListingModerated()` hardcoded `seller.listings.edit`, and `marketplace/show.blade.php` hardcoded `seller.dashboard` for `$isOwner`.
- `AdoptionInquiryStatus::canReply()` previously allowed replies on `declined` and `accepted` inquiries; Phase 3 reconciled it so only `pending` and `reviewing` permit replies (`accepted`, `declined`, `withdrawn`, and `closed` are read-only).
- **Inertia `409 Conflict` Investigation (Section 10):** `EmailOtpChallengeController::verify()` delegates to Fortify's `LoginResponse` (`Inertia::location(route('dashboard'))`), which intentionally returns HTTP `409` with `X-Inertia-Location` when an Inertia XHR transitions to a non-Inertia Blade page (`/dashboard`). Confirmed expected Inertia protocol behavior, not a user-facing defect.
- **Image Dimension Guard (Section 10):** Added a `6000×6000` max pixel bound in `AdoptionListingController::extractAndVerifyImageFiles()` to guard against pixel-bomb uploads while keeping all valid demo assets (`<= 4500×4350`) supported.

---

## 2. Files Created & Modified

### Created
- `app/Http/Controllers/Customer/AdoptionInquiryController.php`
- `resources/views/customer/adoption-inquiries/index.blade.php`
- `resources/views/customer/adoption-inquiries/show.blade.php`
- `tests/Feature/PetMarketplace/CustomerAdoptionInquiryTest.php`
- `docs/audits/PHASE_3_CUSTOMER_ADOPTION_INQUIRY_IMPLEMENTATION_REPORT.md`

### Modified
- `app/Enums/AdoptionInquiryStatus.php` (`canReply()` restricted to `Pending` and `Reviewing`)
- `app/Models/AdoptionInquiry.php` (added `lockForUpdate()` inside `DB::transaction` on `addMessage()` and `transitionStatus()`)
- `app/Http/Controllers/Marketplace/ListingBrowseController.php` (branched `inquire()` into `inquireCustomerOwnedListing()` for `owner_role='customer'` while preserving `Order` for `owner_role='seller'`)
- `app/Http/Controllers/Customer/AdoptionListingController.php` (added `6000×6000` dimension guard + PHPStan-clean storage & match checks)
- `app/Services/InAppNotificationService.php` (role-aware `notifyListingModerated()`, plus `notifyAdoptionInquiryReceived()`, `notifyAdoptionInquiryReply()`, `notifyAdoptionInquiryStatusChanged()`)
- `routes/web.php` (added `customer.adoption-inquiries.*` routes, `throttle:10,1` on `listings.inquire`, and dashboard inquiry counts)
- `resources/views/dashboard.blade.php` (added `Adoption Inquiries` summary card with `Received` / `Sent` counts and links)
- `resources/views/layouts/app/sidebar.blade.php` (added `Adoption Inquiries` nav link)
- `resources/views/marketplace/show.blade.php` (branched `$isOwner` card for customer-owned vs. seller-owned listings)

---

## 3. Final Route & Middleware Inventory

Under `middleware(['auth', 'verified', 'customer'])` (`routes/web.php`):
- `POST /listings/{listing}/inquire` (`throttle:10,1`) → `listings.inquire`
- `GET /my/adoption-inquiries` → `customer.adoption-inquiries.index`
- `GET /my/adoption-inquiries/{inquiry}` → `customer.adoption-inquiries.show`
- `POST /my/adoption-inquiries/{inquiry}/messages` → `customer.adoption-inquiries.reply`
- `PATCH /my/adoption-inquiries/{inquiry}/status` → `customer.adoption-inquiries.status.update`

Verified via `php artisan route:list --path=my/adoption` (`12` routes total across `my/adoptions` and `my/adoption-inquiries`).

---

## 4. Inquiry State Transition Matrix

| Current Status | `canReply()` | `isTerminal()` | Owner Allowed Targets | Applicant Allowed Targets |
| :--- | :---: | :---: | :--- | :--- |
| `pending` | **Yes** | No | `reviewing`, `accepted`, `declined`, `closed` | `withdrawn` |
| `reviewing` | **Yes** | No | `accepted`, `declined`, `closed` | `withdrawn` |
| `accepted` | **No** | No | `closed` | None |
| `declined` | **No** | **Yes** | None | None |
| `withdrawn` | **No** | **Yes** | None | None |
| `closed` | **No** | **Yes** | None | None |

---

## 5. Customer-Owned vs. Seller-Owned Workflow Separation

- **`owner_role = 'customer'`:** `ListingBrowseController::inquire()` validates message/optional contact fields, prevents self-inquiry and duplicate open (`pending`/`reviewing`) inquiries under a `lockForUpdate()` transaction, creates `AdoptionInquiry` + initial `AdoptionInquiryMessage`, notifies owner via `notifyAdoptionInquiryReceived()`, and redirects to `customer.adoption-inquiries.show`.
- **`owner_role = 'seller'`:** `ListingBrowseController::inquire()` preserves the existing `Order` (`ADOPT-*`, `payment_method = 'inquiry'`) + `OrderItem` + `seller.requests.show` notification + `/dashboard` redirect flow untouched.

---

## 6. Authorization & Privacy Controls

- `AdoptionInquiryPolicy` restricts `view` to Admin or inquiry participants (`applicant_user_id` or `petListing->seller_id`), `reply` to non-suspended participants when `status->canReply()`, and `updateStatus` to valid role-specific transitions.
- All user-generated messages render with escaped Blade output (`{{ $msg->body }}`); notification bodies omit private message text.
- Unrelated customers receive `403 Forbidden` on `show`, `reply`, and `status.update`. Customers receive `403` on `/seller/requests`.

---

## 7. Messaging & Notification Behavior

- `InAppNotificationService::notifyListingModerated()` routes customer owners to `customer.adoptions.edit` and seller owners to `seller.listings.edit`.
- Inquiry creation, two-way replies, and status changes (`accepted`, `declined`, `withdrawn`) notify only the opposite participant (never the actor/sender) and link to `customer.adoption-inquiries.show`.

---

## 8. Database Changes

- **None in Phase 3** (reused Phase 1 `adoption_inquiries` and `adoption_inquiry_messages` migrations).

---

## 9. Automated Test Commands & Exact Results

Executed on isolated `:memory:` SQLite:

```
php artisan test tests/Feature/PetMarketplace tests/Feature/SellerAndMarketplaceIntegrationTest.php tests/Feature/SellerDashboardTest.php tests/Feature/Admin/OrderManagementTest.php tests/Feature/Admin/SellerDashboardAccessTest.php tests/Feature/Admin/DashboardOrderStatusTest.php tests/Feature/Batch24NotificationCentreTest.php
```

- **Result:** **85 passed, 472 assertions, 0 failed** (including 8 new test methods in `CustomerAdoptionInquiryTest`).

---

## 10. Pint & PHPStan Results

- **PHPStan** (`phpstan analyse` on all 6 modified/created PHP core files): **Passed, 0 errors**.
- **Pint** (`vendor/bin/pint --test` on all 7 Phase 3 PHP files): **Passed**.
- **TypeScript / Vite:** No TypeScript or Vite frontend assets were modified in Phase 3.

---

## 11. Browser Acceptance Scenarios & Results (`1440×900` on Disposable DB)

Verified on `http://localhost:8016` backed by a temporary disposable SQLite copy (`D:\PawHaven\Temp\phase3_e2e.sqlite`, deleted after testing):

- **14 / 14 Scenarios PASSED:** Customer A login + OTP, browsing `/listings?type=adoption`, submitting inquiry on Customer B's published adoption listing (`ADQ-6V5TEMSX`), `/dashboard` & `/my/adoption-inquiries?tab=sent` visibility, `403` on `/seller/requests` for Customer A, Seller-owned adoption inquiry preserved (`#ADOPT-XCPMSOSR` → `/dashboard`), Customer B login + `/notifications` open → `/my/adoption-inquiries/1`, two-way reply, `Decline Inquiry` → `Declined` read-only state, Customer A notification + read-only verification, and Marketplace Seller `/seller/requests` visibility.

---

## 12. Tooling Limitations / Observations

- No application JS errors occurred; only expected `403` on `/seller/requests`, standard Inertia `409` location redirect after OTP login, and browser extension (`chrome-extension://`) `net::ERR_FAILED` events were observed in browser telemetry.

---

## 13. Persistent SQLite & Git Baseline Comparison

- **Persistent `database/database.sqlite`:** Untouched — `PRAGMA integrity_check` = `ok`, `migrations` = `28`, SHA-256 unchanged (`C913761FBB323B791D6CBB6D580AE760A03F363F6E47004FB0C9AF09D021281C`).
- **Git `HEAD`:** `edff4ff41761135cb560c54834adb51ed0c5b03c` (unchanged; no commits, staging, pushes, or resets).
- **Working Tree Count:** `282` (Phase 3 start) → `284` (after creating Phase 3 controller, views, tests, and report).

---

## 14. Remaining Risks & Phase 4 Recommendations

- Phase 4 can focus on storefront/adoption community polish (replacing the remaining 7 Unsplash homepage URLs with curated `public/Media/` assets, syncing React `BrandLogo.tsx` with `MediaManager`, and running a full end-to-end release acceptance check once migrations are intentionally applied to the target environment).
