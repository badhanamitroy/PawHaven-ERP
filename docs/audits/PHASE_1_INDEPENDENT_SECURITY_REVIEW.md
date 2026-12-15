# Phase 1 Independent Code Review — Security, Data Integrity & Regression Verification

**Project Root:** `D:\PawHaven\PH Web Version\WebApp`  
**Review Mode:** Strictly Read-Only (zero source, migration, test, `.env`, or persistent DB modifications)  
**Final Verdict:** **PASS — Safe to proceed to Phase 2**  

---

## 1. Files & Exact Line Ranges Inspected

| File | Line Range | Scope |
| :--- | :--- | :--- |
| `database/migrations/2026_12_08_000100_add_owner_role_to_pet_listings_table.php` | L1–L26 | `owner_role` column, indexes, rollback |
| `database/migrations/2026_12_08_000200_create_adoption_inquiries_tables.php` | L1–L53 | `adoption_inquiries` & `adoption_inquiry_messages` schema, FKs, rollback |
| `app/Enums/AdoptionInquiryStatus.php` | L1–L37 | Inquiry statuses, `canReply()`, `isTerminal()`, `canTransitionTo()` |
| `app/Models/AdoptionInquiry.php` | L1–L169 | Fillable, `creating` hook, casts, relations, scopes, `addMessage()`, `transitionStatus()` |
| `app/Models/AdoptionInquiryMessage.php` | L1–L48 | Fillable, `creating` participant & status guard, relations |
| `app/Models/PetListing.php` | L1–L263 | Fillable, `creating` `owner_role` default, relations, scopes, lifecycle, moderation |
| `app/Models/User.php` | L1–L30, L157–L290 | Role helpers, suspension check, `petListings()`, `submittedAdoptionInquiries()`, `receivedAdoptionInquiries()` |
| `app/Policies/PetListingPolicy.php` | L1–L79 | `view`, `create`, `update`, `delete`, `moderate` |
| `app/Policies/AdoptionInquiryPolicy.php` | L1–L52 | `view`, `reply`, `updateStatus` |
| `tests/Feature/PetMarketplace/CustomerAdoptionFoundationTest.php` | L1–L201 | Phase 1 foundation & security tests |
| `tests/Feature/PetMarketplace/PetListingAuthorizationTest.php` | L1–L180 | Updated policy & lifecycle tests |

---

## 2. `owner_role` Integrity Findings

- **Backward Compatibility:** `2026_12_08_000100_add_owner_role_to_pet_listings_table.php:12` adds `owner_role` (`string(20)`, non-null, default `'seller'`). `PetListing::booted()` (`PetListing.php:41-43`) defaults `owner_role` to `'seller'` if unset. Existing seller records, `PetListingFactory`, and `SellerListingController::store()` remain backward-compatible.
- **Mass-Assignment Protection:** `PetListing` `#[Fillable]` (`PetListing.php:27`) does **not** include `owner_role`. Passing `'owner_role' => 'customer'` to `PetListing::create(...)` is silently ignored and stored as `'seller'` (verified by `CustomerAdoptionFoundationTest::test_owner_role_defaults_to_seller_and_is_not_mass_assignable`).
- **Immutability Across Ordinary Updates:** Because `owner_role` is excluded from `$fillable`, neither a customer nor a seller can flip `owner_role` via ordinary `update()` operations.
- **Dual Ownership Enforcement:** `PetListingPolicy::update()` and `delete()` (`PetListingPolicy.php:52-73`) verify **both** `$petListing->seller_id === $user->id` **and** role-matched `owner_role` (`isSellerOwned()` for sellers; `isCustomerOwned()` + `listing_type !== Sale` for customers).

---

## 3. Complete `PetListingPolicy` Authorization Matrix

| Actor | `view` (Published) | `view` (Own Draft/Paused) | `view` (Other's Draft) | `create` (Adoption/Rescue/Rehoming) | `create` (`Sale`) | `update` / `delete` (Own) | `update` / `delete` (Other's) | `moderate` |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **Guest (`null`)** | **Allow** *(unless owner suspended)* | Deny | Deny | N/A | N/A | N/A | N/A | N/A |
| **Normal Customer** | **Allow** *(unless owner suspended)* | **Allow** *(if `owner_role=customer`)* | Deny | **Allow** | **Deny** | **Allow** *(if `owner_role=customer` & non-`Sale`)* | Deny | Deny |
| **Suspended Customer** | **Allow** *(unless owner suspended)* | **Allow** *(if `owner_role=customer`)* | Deny | **Deny** | **Deny** | **Deny** | Deny | Deny |
| **Marketplace Seller** | **Allow** *(unless owner suspended)* | **Allow** *(if `owner_role=seller`)* | Deny | **Allow** | **Allow** | **Allow** *(if `owner_role=seller`)* | Deny | Deny |
| **Suspended Marketplace Seller** | **Allow** *(unless owner suspended)* | **Allow** *(if `owner_role=seller`)* | Deny | **Deny** | **Deny** | **Deny** | Deny | Deny |
| **Seller (`marketplace_seller_enabled=false`)** | **Allow** *(unless owner suspended)* | **Allow** *(if `owner_role=seller`)* | Deny | **Deny** | **Deny** | **Allow** *(existing `update`/`pause`/`complete`; `submitForReview`/`resume` blocked in model)* | Deny | Deny |
| **Admin (with Owner membership)** | **Allow** | N/A | **Allow** | **Deny** | **Deny** | N/A | Deny | **Allow** |
| **Secondary / Platform-only Admin** | **Allow** | N/A | **Allow** | **Deny** | **Deny** | N/A | Deny | **Allow** |

- **Suspended Owner Public Visibility:** `PetListingPolicy::view()` (`PetListingPolicy.php:15`) checks `! ($petListing->seller?->isSuspended() ?? false)`. If a customer or seller owner is suspended, their `Published` listings are immediately hidden from guests and other users, matching existing business rules.

---

## 4. Inquiry Participant & Message Security Findings

- **Derived Ownership (No Duplicated `owner_user_id`):** `AdoptionInquiry` derives the listing owner via `pet_listing_id -> pet_listings.seller_id` (`AdoptionInquiry.php:85-100`). There is zero risk of `owner_user_id` drifting out of sync with `pet_listings.seller_id`.
- **Mass-Assignment Protections:**
  - `AdoptionInquiry` `#[Fillable]` (`AdoptionInquiry.php:22`) allows only `['applicant_phone', 'applicant_city', 'applicant_address']`. `inquiry_number`, `pet_listing_id`, `applicant_user_id`, `status`, and `last_message_at` cannot be mass-assigned.
  - `AdoptionInquiryMessage` `#[Fillable]` (`AdoptionInquiryMessage.php:10`) allows only `['body']`. `adoption_inquiry_id` and `sender_user_id` cannot be mass-assigned.
- **Self-Inquiry & Sale Rejection:** `AdoptionInquiry::booted()` (`AdoptionInquiry.php:36-49`) throws `ValidationException` if `listing_type === PetListingType::Sale` or `(int) $listing->seller_id === (int) $inquiry->applicant_user_id`.
- **Anti-Spoofing Message Guard:** `AdoptionInquiryMessage::booted()` (`AdoptionInquiryMessage.php:15-30`) runs on every `creating` event (including direct `new AdoptionInquiryMessage()` or relationship `messages()->create()`), verifying that `sender_user_id` is an actual participant (`applicant_user_id` or `petListing->seller_id`) and that `$inquiry->status->canReply()` is `true`. Arbitrary users cannot forge `sender_user_id` or `adoption_inquiry_id`.

---

## 5. Complete Inquiry Status Transition Matrix (`AdoptionInquiryStatus`)

| Current Status | `canReply()` | `isTerminal()` | Valid `canTransitionTo()` Targets | Owner Allowed Targets (`AdoptionInquiryPolicy`) | Applicant Allowed Targets (`AdoptionInquiryPolicy`) |
| :--- | :---: | :---: | :--- | :--- | :--- |
| `pending` | **Yes** | No | `reviewing`, `accepted`, `declined`, `withdrawn`, `closed` | `reviewing`, `accepted`, `declined`, `closed` | `withdrawn` only |
| `reviewing` | **Yes** | No | `accepted`, `declined`, `withdrawn`, `closed` | `accepted`, `declined`, `closed` | `withdrawn` only |
| `accepted` | **Yes** | No | `closed` | `closed` | None |
| `declined` | **No** *(policy blocks `updateStatus`; `canReply()` returns `true` — see note)* | **Yes** | None | None | None |
| `withdrawn` | **No** | **Yes** | None | None | None |
| `closed` | **No** | **Yes** | None | None | None |

- **Verified Restrictions:**
  - Applicant **cannot** transition to `reviewing`, `accepted`, `declined`, or `closed` (`AdoptionInquiryPolicy.php:46-48`).
  - Owner **cannot** transition to `withdrawn` (`AdoptionInquiryPolicy.php:37-44`).
  - `closed` and `withdrawn` inquiries reject all `reply` attempts (`AdoptionInquiryPolicy.php:20` and `AdoptionInquiryMessage.php:25-29`).
  - No reopening transitions exist from `declined`, `withdrawn`, or `closed` (`AdoptionInquiryStatus.php:34`).
  - *(Note: `AdoptionInquiryStatus::canReply()` returns `true` for `declined` because only `Withdrawn` and `Closed` are excluded at `AdoptionInquiryStatus.php:16`; if declined inquiries should also lock replies, Phase 2/3 can add `self::Declined` to `canReply()` or keep owner follow-up open until `closed`.)*

---

## 6. Migration & Foreign-Key Findings

- **Migration Order & Rollback:**
  - `2026_12_08_000100` adds `owner_role` with `default('seller')` and 2 indexes; `down()` drops both indexes then the column cleanly for SQLite.
  - `2026_12_08_000200` creates `adoption_inquiries` then `adoption_inquiry_messages`; `down()` drops `adoption_inquiry_messages` before `adoption_inquiries` (FK-safe).
- **Indexes & Uniqueness:** `inquiry_number` is `unique` (`ADQ-*`); composite indexes cover `['pet_listing_id', 'status']`, `['applicant_user_id', 'status']`, `['status', 'last_message_at']`, `['adoption_inquiry_id', 'created_at']`, and `['sender_user_id', 'created_at']`.
- **Restrictive Deletion (`restrictOnDelete()`):** Both `adoption_inquiries` and `adoption_inquiry_messages` use `restrictOnDelete()`. Deleting a listing or user with existing adoption inquiries is blocked at the DB layer (`QueryException`), preserving conversation history.

---

## 7. Regression Test Results (Isolated `:memory:` SQLite)

Executed without modifying any source or test files:

```
php artisan test tests/Feature/PetMarketplace tests/Feature/SellerAndMarketplaceIntegrationTest.php tests/Feature/SellerDashboardTest.php tests/Feature/Admin/OrderManagementTest.php tests/Feature/Admin/SellerDashboardAccessTest.php tests/Feature/Admin/DashboardOrderStatusTest.php
```

- **Result:** **69 passed, 311 assertions, 0 failed** (`11,963 ms`).
- Includes `PetListingAuthorizationTest`, `CustomerAdoptionFoundationTest`, `ListingImageUrlTest`, `ListingVisibilityAndFavoritesTest`, `PetListingSchemaTest`, `PetListingValidationTest`, `SellerAndMarketplaceIntegrationTest`, `SellerDashboardTest`, and Admin Order/Seller tests.

---

## 8. Non-Blocking Observations for Phase 2/3 (No Critical/High Defects)

1. **Low — `AdoptionInquiry::creating` Listing Status Guard (`app/Models/AdoptionInquiry.php:36-49`):** `creating` blocks `Sale` listings and self-inquiry, but does not enforce `$listing->status === PetListingStatus::Published` or `! $listing->seller?->isSuspended()` at the model level. Phase 3 (`ListingBrowseController::inquire()`) must enforce this before creating an `AdoptionInquiry` (matching existing `Order` inquiry behavior).
2. **Low — `AdoptionInquiryMessage::creating` Suspension Guard (`app/Models/AdoptionInquiryMessage.php:15-23`):** `AdoptionInquiryPolicy::reply()` blocks suspended users, whereas `AdoptionInquiryMessage::creating` checks `isParticipant()` and `canReply()` without checking `! $sender->isSuspended()`. Phase 3 controllers must always authorize via `Gate::authorize('reply', $inquiry)` / `$inquiry->addMessage()`.
3. **Low — `SellerListingController::destroy()` & `restrictOnDelete()` (`app/Http/Controllers/Seller/SellerListingController.php:273`):** If a seller-owned adoption listing ever uses `AdoptionInquiry` records, `$listing->delete()` will throw a `QueryException` due to `restrictOnDelete()`. Keep seller-owned inquiries on `Order` or guard `destroy()` before Phase 3.

---

## 9. Unresolved Business Decisions

1. **Declined Inquiry Replies:** Confirm whether `AdoptionInquiryStatus::Declined` should lock replies (`canReply() = false`, same as `Closed`/`Withdrawn`) or remain reply-eligible until `Closed`.
2. **Seller-Owned Adoption Inquiries:** Confirm whether seller-owned adoption listings continue using `Order` (`SellerRequestController`) in Phase 3 while customer-owned adoption listings use `AdoptionInquiry` (recommended in Step 4 plan to prevent seller regression).

---

## 10. Final Verdict & Baseline Check

- **Verdict:** **PASS — Safe to proceed to Phase 2.**
- **Git `HEAD`:** `edff4ff41761135cb560c54834adb51ed0c5b03c` (unchanged; zero source/migration/test changes).
- **Persistent SQLite (`database/database.sqlite`):** Untouched — `PRAGMA integrity_check` = `ok`, `migrations` = `28`, SHA-256 = `C913761FBB323B791D6CBB6D580AE760A03F363F6E47004FB0C9AF09D021281C`.
