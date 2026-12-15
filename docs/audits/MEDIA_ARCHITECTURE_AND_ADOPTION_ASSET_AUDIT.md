# Step 2 — Complete Media Architecture & Adoption Asset Audit (READ-ONLY)

**Project:** `D:\PawHaven\PH Web Version\WebApp`  
**Audit Type:** Strictly Read-Only Investigation (no code, routes, views, media files, config, or database records modified)  
**Target Viewport Verified:** `1440×900` Desktop  

---

## 1. Executive Summary

PawHaven's media layer is split across two distinct storage mechanisms and two divergent frontend rendering stacks:

1. **Static & Canonical Branding Assets (`public/Media/`):** **67 files** total (`61` in `public/Media/Images/`, `4` in `public/Media/Logos/`, `2` in `public/Media/Paw Cursor/`). All 67 files decode cleanly (`0` corrupt, `0` animated), and **9 exact SHA-256 duplicate pairs** exist between `Adoption Pets/Rabbit Breeds/` and `Trade Pets/Rabbit Breeds/`.
2. **Dynamic Uploads (`storage/app/public/` via `public/storage` Junction):** Customer avatars (`avatars/`), shop products (`products/`), product categories (`categories/`), and seller pet listings (`listings/`) are stored on the `public` filesystem disk and served via the `public/storage` Windows Junction. Career CVs are stored privately on the `local` disk (`careers/cvs`).
3. **Key Architectural Gaps Identified:**
   - **Blade vs. Inertia/React Brand Logo Divergence:** Blade views (`welcome.blade.php`, `storefront-layout.blade.php`, `marketplace/*`, `admin/brand/*`, `admin/auth/*`, `layouts/auth/*`) render canonical logos via `MediaManager::logoUrl(...)`, whereas Inertia React layouts (`AuthLayout.tsx`, `FoundationLayout.tsx`, `SettingsLayout.tsx`) render `BrandLogo.tsx` with a hardcoded inline `<svg>` paw icon, ignoring `public/Media/Logos/`.
   - **External Unsplash Dependencies in `welcome.blade.php`:** **7 hardcoded `https://images.unsplash.com/photo-...` URLs** are embedded directly in `resources/views/welcome.blade.php` (3 category circles + 4 breed cards), bypassing `public/Media/` and breaking offline/self-contained buyer media portability.
   - **Unreferenced Adoption & Trade Pet Stock Libraries:** All **25 files** in `public/Media/Images/Adoption Pets/` and **26 files** in `public/Media/Images/Trade Pets/` are unreferenced by application code, while `pet_listings` and `listing_images` currently have **0 rows** in `database/database.sqlite`.
   - **Legacy Branding Copies & Naming Inconsistencies:** `storage/app/public/branding/` holds 3 legacy PNGs matching the exact byte sizes of the canonical logos, and `public/Media/` contains spelling inconsistencies (`PawHeaven-*` instead of `PawHaven`, `Aqurium Fish Breeds`, `Scotish Fold.jpg`, `Ragdol Cat.jpg`, `Crème d'Argent.jpg`) and oversized assets (`Beagle.jpg` at `4500×4350`, `PawHeaven-icon.png` at `2690×2261` / `2.33 MB`).

---

## 2. Public Media Directory Structure (`public/Media/`)

Actual directory layout differs from assumed `Media/Images/Logo/`, `Media/Images/Adoption/`, and `Media/Images/Pets/` names:

| Actual Directory | File Count | Purpose / Status |
| :--- | :---: | :--- |
| `public/Media/Images/Adoption Pets/Aqurium Fish Breeds/` | 4 | Breed stock images (unreferenced; note `Aqurium` typo) |
| `public/Media/Images/Adoption Pets/Bird Breeds/` | 3 | Breed stock `.avif` images (unreferenced) |
| `public/Media/Images/Adoption Pets/Cat Breeds/` | 6 | Breed stock images (unreferenced) |
| `public/Media/Images/Adoption Pets/Dog Breeds/` | 3 | Breed stock images (unreferenced) |
| `public/Media/Images/Adoption Pets/Rabbit Breeds/` | 9 | Breed stock images (unreferenced; **all 9 duplicated** in `Trade Pets/Rabbit Breeds/`) |
| `public/Media/Images/Homepage/` | 5 | `Hero-Banner.png` actively used via `MediaManager::heroBannerUrl()` |
| `public/Media/Images/Products/` | 5 | 1 promotional showcase PNG actively referenced in `welcome.blade.php` |
| `public/Media/Images/Trade Pets/Aqurium Fish Breeds/` | 4 | Breed stock images (unreferenced) |
| `public/Media/Images/Trade Pets/Bird Breeds/` | 4 | Breed stock images (unreferenced) |
| `public/Media/Images/Trade Pets/Cat Breeds/` | 6 | Breed stock images (unreferenced) |
| `public/Media/Images/Trade Pets/Dog Breeds/` | 3 | Breed stock images (unreferenced) |
| `public/Media/Images/Trade Pets/Rabbit Breeds/` | 9 | Breed stock images (unreferenced; exact duplicates of Adoption Rabbits) |
| `public/Media/Logos/` | 4 | Canonical logos & icon (`PawHeaven-*.png`) managed by `MediaManager` |
| `public/Media/Paw Cursor/` | 2 | Canonical SVG cursors (`Darkgreen_paw_print.svg`, `white_paw_print.svg`) |
| **Total** | **67** | **0 corrupt, 0 animated, 9 exact SHA-256 duplicate pairs** |

---

## 3. Asset Quality, Duplicates & Anomalies

### 3.1 Duplicate Files (Exact SHA-256 Matches)
All **9 files** in `public/Media/Images/Adoption Pets/Rabbit Breeds/` are byte-for-byte identical (same SHA-256 hash) to the corresponding 9 files in `public/Media/Images/Trade Pets/Rabbit Breeds/` (hashes `db0e3025e352...` through `5aecec66fa6b...`).

### 3.2 Naming, Encoding & Format Anomalies
- **Brand Spelling Mismatch:** Canonical logos in `public/Media/Logos/` are named `PawHeaven-Green-logo.png` (`781×618`, `156,938 B`), `PawHeaven-NavyBlue-logo.png` (`781×617`, `256,962 B`), `PawHeaven-White-logo.png` (`781×618`, `124,497 B`), and `PawHeaven-icon.png` (`2690×2261`, `2,334,542 B`), using `PawHeaven` while the configured brand name is `PawHaven`.
- **Typos & Non-ASCII Filenames:** `Aqurium Fish Breeds` (both Adoption and Trade directories), `Scotish Fold.jpg`, `Ragdol Cat.jpg`, `Crème d'Argent.jpg` (accented character), plus spaces across folder and file names requiring `%20` URL encoding.
- **Mixed Formats & Heavy Assets:** `Adoption Pets/Bird Breeds/` uses `.avif` (`1000×1002` to `1804×1806`). Several assets are unnecessarily large for web UI cards or favicons:
  - `PawHeaven-icon.png`: `2690×2261` (`2,334,542 B` / `2.23 MiB`) served directly as favicon and `apple-touch-icon`.
  - `Beagle.jpg`: `4500×4350` (`1,020,841 B`).
  - `Flemish Giant.jpg`: `2242×2237` (`1,238,601 B`).
  - `Adoption Pets/Aqurium Fish Breeds/`: smaller dimensions starting at `500×323`, and dogs/cats starting at `510×486` and `611×637`.

---

## 4. Canonical Branding & `MediaManager` Architecture

`app/Services/MediaManager.php` defines `CANONICAL_ASSETS` for 7 buyer-replaceable brand files inside `public/Media/`:

| Key | Canonical Relative Path | Helper Method |
| :--- | :--- | :--- |
| `hero_banner` | `Media/Images/Homepage/Hero-Banner.png` | `MediaManager::heroBannerUrl()` |
| `logo_green` | `Media/Logos/PawHeaven-Green-logo.png` | `MediaManager::logoUrl('green')` |
| `logo_white` | `Media/Logos/PawHeaven-White-logo.png` | `MediaManager::logoUrl('white')` |
| `logo_navy` | `Media/Logos/PawHeaven-NavyBlue-logo.png` | `MediaManager::logoUrl('navy')` |
| `logo_icon` | `Media/Logos/PawHeaven-icon.png` | `MediaManager::iconUrl()` |
| `paw_cursor_white` | `Media/Paw Cursor/white_paw_print.svg` | `MediaManager::cursorWhiteUrl()` |
| `paw_cursor_svg` | `Media/Paw Cursor/Darkgreen_paw_print.svg` | `MediaManager::cursorDarkgreenUrl()` |

- **Cache Busting & URL Generation:** `MediaManager::url()` encodes spaces (`str_replace(' ', '%20', $relativePath)`) and appends `?v=<filemtime>` so replacing any canonical file on disk immediately invalidates browser caches.
- **Admin Replacement Flow:** `app/Http/Controllers/Admin/BrandIdentityController.php` delegates uploads to `MediaManager::replaceCanonicalAsset($targetKey, $file)`, which validates extension, MIME (`getMimeType()` + `mime_content_type()`), file size, and raster dimensions, performs an atomic `.tmp` + `.bak` overwrite with rollback on failure, clears PHP stat cache, and syncs `Settings::set($config['setting_key'], ...)`.

---

## 5. Dynamic Uploads & Storage Link Architecture

- **`public/storage` Junction:** `public/storage` is a Windows directory `Junction` targeting `D:\PawHaven\PH Web Version\WebApp\storage\app\public`.
- **Upload Flows:**
  - **User Avatars:** `AccountSettingsController.php:84` and `resources/views/pages/settings/⚡profile.blade.php:103` store uploads via `->store('avatars', 'public')`. `User::avatarUrl()` (`app/Models/User.php:148-151`) returns `asset('storage/'.ltrim($this->avatar_path, '/')).'?v='.$version` (or `Storage::disk('public')->url($this->avatar_path)`).
  - **Products:** `ProductController.php:138,320` stores uploads via `$request->file('image')->store('products', 'public')` and persists `Storage::url($path)` (`/storage/products/...`).
  - **Product Categories:** `ProductCategoryService.php:355` stores uploads via `$image->store('categories', 'public')` and persists `Storage::url($path)`.
  - **Seller Pet Listings:** `SellerListingController.php:131,227` stores uploads via `$file->store('listings', 'public')`. `ListingImage::url()` (`app/Models/ListingImage.php:39`) returns `Storage::disk('public')->url($this->path)`.
  - **Career CVs:** `CareersController.php:60` stores CVs on the private `local` disk (`$cvFile->store('careers/cvs', 'local')`).
- **Observed `storage/app/public/` Contents:**
  - `avatars/`: 1 PNG (`339,409 B`).
  - `products/`: 5 files (`4` PNGs at `2.50–2.66 MB` each, `1` JPG at `108,024 B`).
  - `branding/`: 3 unreferenced/legacy PNGs (`124,497 B`, `156,938 B`, `256,962 B`) matching the exact byte sizes of the White, Green, and Navy logos in `public/Media/Logos/`.

---

## 6. Database Schema & Stored Path Formats

Read-only inspection of `database/database.sqlite` revealed inconsistent path conventions across tables:

| Table | Row Count | Image Column & Stored Format | Notes |
| :--- | :---: | :--- | :--- |
| `users` | 5 | `avatar_path` (1 populated): `avatars/BzknhAdFzsntv6NbqH8eEW1uAXa8G1TxL1ICRCXQ.png` | Relative to `public` disk |
| `products` | 6 | `image_path` (5 populated, 1 `NULL`): `/storage/products/<hash>.<ext>` | Prefixed with `/storage/` via `Storage::url()` |
| `product_categories` | 5 | `image_path` (`0` populated, all `NULL`) | — |
| `pet_listings` | 0 | N/A | Empty database table |
| `listing_images` | 0 | `path` (0 rows) | `ListingImage::url()` expects `public`-disk relative path |
| `breeds` | 0 | N/A | Empty database table |
| `pet_categories` | 3 | N/A | — |
| `settings` | — | `brand.name` (`PawHaven`), `brand.tagline`, `brand.custom_paw_cursor` (`true`), colors, contact, meta description | No `brand.logo_*` or `brand.hero_banner` overrides stored in `settings` |

---

## 7. Frontend Rendering & Portability Gaps

1. **Inertia/React `BrandLogo.tsx` Ignores `MediaManager`:**
   - `app/Http/Middleware/HandleInertiaRequests.php` shares only `brand.name` and `brand.tagline` (not `MediaManager` logo URLs).
   - `resources/js/Components/BrandLogo.tsx` (used in `AuthLayout.tsx`, `FoundationLayout.tsx`, `SettingsLayout.tsx`) renders a static inline `<svg>` paw icon instead of the buyer-configurable `public/Media/Logos/` assets.
2. **Hardcoded External Unsplash URLs in `resources/views/welcome.blade.php`:**
   - Lines `337`, `342`, `347` (Shop by Pet Category circles: Dogs, Cats, Birds) and lines `1039`, `1047`, `1055`, `1063` (Breed Spotlight cards: Golden Retriever, British Shorthair, Holland Lop, Cockatiel) load external `https://images.unsplash.com/photo-...` URLs instead of local assets from `public/Media/Images/`.
3. **Gitignore & Buyer Portability:**
   - `.gitignore` excludes `/public/storage` (line 6) and `/database/*.sqlite` (lines 42–43), while `public/Media/` is tracked in Git.
   - Replacing files inside `public/Media/Logos/`, `public/Media/Images/Homepage/Hero-Banner.png`, and `public/Media/Paw Cursor/` works cleanly for Blade pages, but does **not** update Inertia React auth/settings headers or the 7 Unsplash homepage images.

---

## 8. Browser Verification (`1440×900`, Read-Only)

Verified against `http://127.0.0.1:8014` (`php artisan serve --no-reload`) at `1440×900`:
*(Note: `chrome_devtools/evaluate_script` was blocked by a user-configured deny rule, so `naturalWidth`/`naturalHeight`/`complete` DOM properties were not queried via JS; HTTP statuses, console logs, a11y tree, and screenshots were verified.)*

| Route | Console Errors | Failed / 404 Media | Observed Media & Behaviour |
| :--- | :---: | :---: | :--- |
| `/` | 0 | 0 (24/24 `200`) | Green/White logos (`?v=`), `Hero-Banner.png?v=`, `Happy Puppy Toy Showcase.png`, favicon, 2 cursor SVGs, 4 `/storage/products/*` images (lazy-loaded on scroll), and 4 `images.unsplash.com` breed images all returned `200`. |
| `/shop` | 0 | 0 (18/18 `200`) | Green/White logos, favicon, 2 cursor SVGs, and all 5 `/storage/products/*` images returned `200` and rendered cleanly. |
| `/listings` | 0 | 0 (10/10 `200`) | Shows "No matching pet listings found" (`0` listings in DB); logos, favicon, and cursor SVGs returned `200`. |
| `/login` | 0 | 0 (9/9 `200`) | Inertia React page renders inline `<svg>` `BrandLogo`; only favicon `PawHeaven-icon.png?v=` loaded from `public/Media/`. |
| `/admin/login` | 0 | 0 (9/9 `200`) | Inertia React page renders inline `<svg>` `BrandLogo`; only favicon `PawHeaven-icon.png?v=` loaded from `public/Media/`. |

---

## 9. Recommendations for Future Implementation Phases

1. **Share `MediaManager` URLs to Inertia & Update `BrandLogo.tsx`:** Expose `logo_green`, `logo_white`, and `icon` URLs in `HandleInertiaRequests::share()['brand']` so React auth/settings/dashboard layouts reflect buyer-uploaded `public/Media/Logos/` assets instead of a hardcoded inline SVG.
2. **Replace External Unsplash URLs in `welcome.blade.php`:** Map the 3 category circles and 4 breed spotlight cards to local, curated assets inside `public/Media/Images/` so the storefront works offline and respects buyer-managed media.
3. **Consolidate & Optimize `public/Media/`:** Deduplicate the 9 identical rabbit images shared between `Adoption Pets/Rabbit Breeds/` and `Trade Pets/Rabbit Breeds/`, normalize typos (`Aqurium`, `Scotish`, `Ragdol`, `PawHeaven` vs `PawHaven`, non-ASCII `Crème`), and downscale oversized files (`PawHeaven-icon.png` `2.33 MB`, `Beagle.jpg` `4500×4350`, `Flemish Giant.jpg` `2242×2237`) while preserving canonical filenames or updating `MediaManager`.
4. **Standardize DB Image Path Conventions & Clean Legacy Branding:** Align `products.image_path` and `product_categories.image_path` (currently storing `/storage/...`) with relative `public`-disk paths (like `users.avatar_path` and `listing_images.path`), and remove the 3 unused legacy PNGs in `storage/app/public/branding/` once confirmed unreferenced.
