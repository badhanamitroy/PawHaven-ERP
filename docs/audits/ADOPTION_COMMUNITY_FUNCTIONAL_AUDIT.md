# PawHeaven — Adoption Community Real-World UX Audit, Demo & Video Report

**Project Root:** `D:\PawHaven\PH Web Version\WebApp`  
**Audit Type:** Read-Only Source/Database Inspection + Real-User Browser E2E Verification & Video Recording  
**Target Viewport:** `1440×900` Desktop  

---

## 1. Actual Environment & URL Tested

- **Application URL:** `http://localhost:8000` (matching `.env` `APP_URL=http://localhost:8000`)
- **Environment:** `APP_ENV=local`
- **Database:** `DB_CONNECTION=sqlite` → `D:\PawHaven\PH Web Version\WebApp\database\database.sqlite` (`PRAGMA integrity_check` = `ok`, `28` migrations)
- **Mail Transport:** `.env` configures `MAIL_MAILER=smtp` (`smtp.gmail.com:587`). To prevent sending real external emails during demo OTP registration without modifying `.env` or source code, the local `php artisan serve` process was launched with `MAIL_MAILER=log` so OTP emails wrote safely to `storage/logs/laravel.log`.

---

## 2. Adoption Community Maturity Assessment

**Classification:** **Adoption marketplace** (NOT a social-style adoption community or full adoption community).

PawHaven's adoption system is built on top of the **Marketplace Seller** `PetListing` & `Order` (`payment_method = 'inquiry'`) architecture (`routes/seller.php`, `SellerListingController`, `SellerRequestController`, `ListingBrowseController`, `MarketplaceModerationController`). While customer `/dashboard` includes a read-only `"My Rehoming & Adoption Posts"` table, **customers (`role = 'customer'`) cannot create, edit, delete, or respond to adoption listings** (`PetListingPolicy::create()` strictly requires `$user->isSeller()`).

---

## 3. Feature Completion Matrix

| Feature | Status | Evidence & Notes |
| :--- | :--- | :--- |
| Public adoption listing feed | **Complete** (empty DB) | `GET /listings?type=adoption` (`ListingBrowseController@index`) filters `Published` `adoption`/`rescue`/`rehoming` listings; renders clean empty state (`0` rows in `pet_listings`). |
| Listing details | **Backend + Frontend** (unverified with live row) | `GET /listings/{listing}` (`ListingBrowseController@show`) & `resources/views/marketplace/show.blade.php`; blocked from live UI test by empty `pet_listings` and customer creation block. |
| Customer listing creation | **Not implemented** | `PetListingPolicy::create()` requires `$user->isSeller()`. All create/store routes live in `routes/seller.php` (`middleware(['auth', 'verified', 'seller'])`). Customer `/dashboard` has no create button or route. |
| Image upload | **Partially functional** (Seller-only) | `SellerListingController@store` supports up to 5 images (`2 MB` max) on `public` disk (`listings/`). Not available to customers. |
| Listing editing | **Partially functional** (Seller-only) | `SellerListingController@edit`/`update` restricted to `seller` owner via `PetListingPolicy::update()`. |
| Listing ownership | **Complete** | `PetListingPolicy` enforces `$petListing->seller_id === $user->id` for `update`/`delete` and blocks self-inquiry/self-purchase. |
| Adoption inquiry | **Backend + Frontend** (blocked in live customer demo) | `POST /listings/{listing}/inquire` (`ListingBrowseController@inquire`) creates an `Order` (`ADOPT-*`, `payment_method = 'inquiry'`). Could not be triggered live because 0 published adoption listings exist. |
| Owner response | **Partially functional** (Seller-only) | `SellerRequestController@respond` appends timestamped notes to `Order.notes` and sends `InAppNotificationService` + `OrderStatusUpdatedMail`. Not available to customer rehomers. |
| Inquiry notifications | **Complete** (architecture verified) | `InAppNotificationService` sends `listing.adoption_inquiry`, `inquiry.seller_response`, `listing.moderated`; customer `/notifications` renders Notification Center (`200`). |
| Listing moderation | **Complete** (architecture verified) | `MarketplaceModerationController` (`approve`/`reject`/`remove`) + `AdminAuditLog` + `ListingModeratedMail` + `InAppNotificationService`. Blocked from live test (requires Admin + pending listing). |
| Reporting/flagging | **Not implemented** | No routes, controllers, UI buttons, or DB tables exist for reporting or flagging listings/users. |
| Search and filtering | **Complete** | `ListingBrowseController@index` supports `type`, `category`, `breed`, `q` (title/description/location), and `sort`. |
| Customer interaction/community features | **Partially functional** | Only `POST /listings/{listing}/favorite` (`saved_pets`) and one-way inquiry + seller note append exist. No comments, likes, follows, user-to-user chat, or community feed posts. |
| Responsive layout | **Verified (Desktop `1440×900`)** | Blade storefront/listings & Inertia auth pages rendered cleanly at `1440×900`. |
| Access control | **Complete** | Verified `403` for customers on `/seller/listings/create` and `/admin/marketplace/moderation`. |

---

## 4. Adoption Image Inventory (`public/Media/Images/Adoption Pets/`)

All **25 files** across 5 subdirectories are valid, decodable, non-animated images (`0` corrupt):

| Subdirectory | Count | Format | Dimensions Range | Size Range | Notes |
| :--- | :---: | :--- | :--- | :--- | :--- |
| `Aqurium Fish Breeds/` | 4 | JPEG | `500×323` – `500×333` | `23,729` – `28,739 B` | Directory typo (`Aqurium`); low-res for hero/large cards |
| `Bird Breeds/` | 3 | AVIF | `1000×1002` – `1804×1806` | `51,254` – `171,906 B` | `Parakeet.avif`, `Parrotlet.avif`, `Pionus.avif` |
| `Cat Breeds/` | 6 | JPEG | `611×637` – `1920×2790` | `42,065` – `601,038 B` | `American Wirehair`, `British Shorthair`, `Devon Rex`, `Maine Coon`, `Munchkin`, `Norwegian Forest Cat` |
| `Dog Breeds/` | 3 | JPEG | `510×486` – `4500×4350` | `21,353` – `1,020,841 B` | `Beagle.jpg` (`4500×4350`, `1.02 MB`), `Cavalier King Charles Spaniel.jpg`, `French Bulldog.jpg` |
| `Rabbit Breeds/` | 9 | JPEG | `1011×1011` – `2242×2237` | `172,832` – `1,238,601 B` | **All 9** are exact SHA-256 duplicates of `Trade Pets/Rabbit Breeds/`; includes `Crème d'Argent.jpg` (accented filename) |

*(Note: Because customer listing creation is not implemented, no demo adoption listings were created, and these images remain untouched on disk.)*

---

## 5. Demo Customer Accounts Created (No Credentials Exposed)

| Demo Label | User ID | Role | Email | Verification Method |
| :--- | :---: | :--- | :--- | :--- |
| **Demo Customer A** | `7` | `customer` | `demo.customer.a@example.invalid` | Real `/register` UI + `/login/email-otp` (`MAIL_MAILER=log`) |
| **Demo Customer B** | `8` | `customer` | `demo.customer.b@example.invalid` | Real `/register?role=seller` UI + `/login/email-otp` (`MAIL_MAILER=log`) |

---

## 6. Demo Listings Created & Statuses

- **0 demo adoption listings created.**
- **Reason (Verified Architectural Block):** Customers (`role = 'customer'`) cannot create adoption listings (`PetListingPolicy::create()` requires `seller`, `/dashboard` has no create button/route, and `/seller/listings/create` returns `403`). In accordance with audit rules, no authorization rules were weakened, no existing real user accounts were used, and no rows were inserted directly into SQLite.

---

## 7. Workflow Test Results (Separated by Verification Status)

### Verified PASS
- Homepage (`GET /`) and Adoption & Rescue section anchor (`/#adoption-rescue`) load cleanly (`200`).
- Public Adoption Community feed (`GET /listings?type=adoption`) renders empty state (`200`).
- Customer registration (`POST /register`) + real Email OTP verification (`POST /login/email-otp`) succeeds for both Demo Customer A and Demo Customer B, landing on `/dashboard` (`200`).
- Customer Notification Center (`GET /notifications`) loads cleanly (`200`, `0 unread notifications`).
- Authorization boundaries enforced: `GET /seller/listings/create` → `403`, `GET /admin/marketplace/moderation` → `403`, `GET /listings/999999` → `404`.
- Clean logout (`POST /logout`) → `/home`.

### Verified FAIL / Defects
1. **Customer Listing Creation Missing (Critical Gap):** Customer `/dashboard` `"My Rehoming & Adoption Posts"` promises `"Need to rehome a pet? Submit a post and our team will review it."`, but provides no create button, route, or controller, and `PetListingPolicy::create()` blocks customers (`403`).
2. **`/seller/register` Redirect & Ignored `?role=seller`:** `GET /seller/register` redirects to `/register` (dropping `?role=seller` in browser navigation), and `POST /register?role=seller` ignores `role=seller` and silently registers a `customer` account (`CreateNewUser.php` sets `$user->role = 'customer'`).
3. **Inertia `409 Conflict` Console Error on OTP Login Redirect:** Submitting `POST /login/email-otp` (Inertia XHR) to redirect to Blade `/dashboard` triggers an HTTP `409` (`X-Inertia-Location` full-page redirect), which Chromium logs as `Failed to load resource: the server responded with a status of 409 (Conflict)`.
4. **Missing `/favicon.ico` on 403 Error Page:** `GET /favicon.ico` returned `404` when viewing the `403` error page on `/seller/listings/create`.

### Blocked (Could Not Be Tested Without Bypassing Rules)
- **Customer A creating/uploading/publishing a demo adoption listing** — Blocked by missing customer listing creation feature (`PetListingPolicy::create()` requires `seller`).
- **Customer B viewing live demo listing details & submitting an adoption inquiry** — Blocked because `pet_listings` has `0` rows and Customer A cannot create one.
- **Listing owner viewing & responding to an inquiry** — Blocked by upstream listing/inquiry creation block.
- **Admin moderation (`approve`/`reject`)** — Blocked because no pending listing could be created by a customer and existing Admin account (`id=2`) was not used.

---

## 8. Broken Routes & Regression Check

| Source | Target URL | Observed HTTP | Classification |
| :--- | :--- | :---: | :--- |
| Homepage navbar / CTA | `/#adoption-rescue`, `/listings?type=adoption` | `200` | Working |
| Customer `/dashboard` | (Missing create link in `"My Rehoming & Adoption Posts"`) | N/A | **Defect (Missing Feature)** |
| Direct URL | `/seller/listings/create` (as Customer) | `403` | Intentional access restriction |
| Direct URL | `/admin/marketplace/moderation` (as Customer) | `403` | Intentional access restriction |
| Direct URL | `/listings/999999` | `404` | Intentional 404 |
| `routes/web.php:254` | `/seller/register` | `302` → `/register` | **Misleading / Obsolete link** (silently creates `customer` instead of seller) |
| Error page | `/favicon.ico` | `404` | Minor missing static favicon fallback |

*(Previously fixed routes — Marketplace Seller `/seller/dashboard`, Employee Seller inventory visibility, and Inertia OTP full-window redirect — were not regressed; zero source files were modified.)*

---

## 9. Missing Features Needed for a Genuine Social-Style Adoption Community

1. **Customer-accessible rehoming/adoption submission workflow** (with moderation queue before publishing).
2. **Listing reporting / abuse flagging** for users to flag suspicious or inhumane posts.
3. **Two-way threaded messaging** between adopter and owner/shelter (replacing single `Order.notes` text appends).
4. **Community engagement features:** public Q&A/comments, shelter/rescuer profiles, adoption story updates, and shareable links.
5. **Pet profile metadata:** structured fields for age, sex, vaccination/spay-neuter status, temperament, and shelter verification badge.

---

## 10. Video Recording Status

- **File:** `docs/release/demo/PawHeaven_adoption_community_real_user_demo.mp4`
- **Status:** Recorded cleanly from real browser sessions at `1440×900` (concatenated from the 3 continuous session segments via `ffmpeg -c copy`).
- **Metadata (`ffprobe`):** `1920×912`, `av1`, duration `186.79s` (`00:03:06.78`), size `5,691,343` bytes.
- **Contents:** Shows `http://localhost:8000/`, Adoption & Rescue section, empty `/listings?type=adoption` feed, real Demo Customer A registration + OTP verification + `/dashboard` (confirming missing listing creation), `403` on `/seller/listings/create` & `/admin/marketplace/moderation`, `/notifications`, `404` on `/listings/999999`, `/seller/register` redirect behavior, and Demo Customer B registration + OTP verification + `/listings?type=adoption`.

---

## 11. Final State & Integrity Verification (Phase 8)

- **Git HEAD Before / After:** `edff4ff41761135cb560c54834adb51ed0c5b03c` → `edff4ff41761135cb560c54834adb51ed0c5b03c` (unchanged; no commits/resets/staging).
- **Git Working-Tree Count Before / After:** `271` → `271` existing modified/untracked files preserved, plus `docs/release/demo/PawHeaven_adoption_community_real_user_demo.mp4` and `docs/audits/ADOPTION_COMMUNITY_FUNCTIONAL_AUDIT.md`.
- **Database Integrity & Migrations:** `database/database.sqlite` → `PRAGMA integrity_check` = `ok`, `28` migrations.
- **Adoption Record Counts Before / After:** `pet_listings` (`0` → `0`), `listing_images` (`0` → `0`), `saved_pets` (`0` → `0`), `listing_moderation_actions` (`0` → `0`).
- **Existing Non-Demo Records:** All 5 pre-existing `users` (`id` `2`–`6`: `1` admin, `2` sellers, `2` customers) and all existing tables remained untouched. Only `users` `id=7` (`Demo Customer A`) and `id=8` (`Demo Customer B`) were created through real UI registration.
