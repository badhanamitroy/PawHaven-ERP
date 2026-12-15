# PawHaven — Homepage & Image Asset Audit (`D:\PawHaven\PH Web Version\WebApp`)

**Date:** 2026-12-07  
**Project Root:** `D:\PawHaven\PH Web Version\WebApp`  
**Image Directory:** `D:\PawHaven\PH Web Version\WebApp\public\Media\Images`

---

## 1. Image Inventory Summary (`public\Media\Images`)

- **Total image files inspected:** `61`
- **Formats verified via `getimagesize()`:** `image/jpeg`, `image/png`, `image/webp`, `image/avif` (`0` unreadable files).
- **Relocated Homepage Subdirectory (`public\Media\Images\Homepage\`):**
  1. `Homepage/Hero-Banner.png` — `1,867,915 B`, `2140×735` (ratio `2.91`), `image/png` (`0d16a15dc922`)
  2. `Homepage/birds-category.jpg` — `42,122 B`, `800×534` (ratio `1.5`), `image/jpeg` (`93fa5ba124e8`)
  3. `Homepage/british-shorthair.jpg` — `288,638 B`, `2000×2000` (ratio `1`), `image/jpeg` (`549ab7eb39fe`)
  4. `Homepage/holland-lop.webp` — `36,692 B`, `448×332` (ratio `1.35`), `image/webp` (`a06761562e71`)
  5. `Homepage/rabbits-category.jpg` — `10,094 B`, `281×350` (ratio `0.8`), `image/jpeg` (`760b6335da90`)
- **Other Subdirectories:**
  - `Adoption Pets/` (`25` files across `Aqurium Fish Breeds`, `Bird Breeds`, `Cat Breeds`, `Dog Breeds`, `Rabbit Breeds`)
  - `Products/` (`5` PNGs, e.g. `Promotional Advertisement PawHaven Happy Puppy Toy Showcase.png`, `1536×1024`)
  - `Trade Pets/` (`26` files across `Aqurium Fish Breeds`, `Bird Breeds`, `Cat Breeds`, `Dog Breeds`, `Rabbit Breeds`)
- **Exact SHA-256 Duplicates (`9` pairs):** All `9` rabbit breed images in `Adoption Pets/Rabbit Breeds/` are byte-identical to their counterparts in `Trade Pets/Rabbit Breeds/`.
- **Storage Junction:** `public/storage` is a valid Windows Junction targeting `D:\PawHaven\PH Web Version\WebApp\storage\app\public`.

---

## 2. Image References Audited & Relocated Corrections

`Hero-Banner.png` was located at `public/Media/Images/Homepage/Hero-Banner.png` (not `public/Media/Images/Hero-Banner.png`), so the following references were updated safely:
1. `app/Services/MediaManager.php` (`CANONICAL_ASSETS['hero_banner']['relative_path']`): `'Media/Images/Hero-Banner.png'` -> `'Media/Images/Homepage/Hero-Banner.png'`.
2. `app/Services/SettingsService.php` (`defaults()['brand.hero_banner_path']`): `'/Media/Images/Hero-Banner.png'` -> `'/Media/Images/Homepage/Hero-Banner.png'`.
3. `resources/views/admin/brand/index.blade.php` (canonical location help text): `public/Media/Images/Hero-Banner.png` -> `public/Media/Images/Homepage/Hero-Banner.png`.

No image files were modified, moved, renamed, optimized, or deleted. `BrandIdentityTest` passed (`7/7` tests, `31` assertions) after the updates.

---

## 3. Browser Verification Results (`http://127.0.0.1:8000`)

- **Homepage (`/`):** Tested at Desktop (`1440×900`), Tablet (`768×1024`), and Mobile (`375×812`) with full-page scrolling — `0` console errors, `0` page errors, `0` visual horizontal overflow, and **HTTP 200** for all assets including:
  - `http://127.0.0.1:8000/Media/Images/Homepage/Hero-Banner.png?v=1795368512` (**200**)
  - `http://127.0.0.1:8000/Media/Logos/PawHeaven-Green-logo.png?v=1795893659` (**200**)
  - `http://127.0.0.1:8000/Media/Logos/PawHeaven-White-logo.png?v=1795517023` (**200**)
  - `http://127.0.0.1:8000/Media/Logos/PawHeaven-icon.png?v=1795893659` (**200**)
  - `http://127.0.0.1:8000/Media/Paw%20Cursor/Darkgreen_paw_print.svg?v=1795375112` (**200**)
  - `http://127.0.0.1:8000/Media/Paw%20Cursor/white_paw_print.svg?v=1795375177` (**200**)
  - `http://127.0.0.1:8000/Media/Images/Products/Promotional%20Advertisement%20PawHaven%20Happy%20Puppy%20Toy%20Showcase.png` (**200**)
  - All `4` `/storage/products/*.png` images (**200**)
  - All `4` Unsplash breed spotlight images (**200**)
- **Shop (`/shop`):** **200**, `0` console errors, all `5` `/storage/products/*` images (**200**), logos and cursor SVGs (**200**).
- **Listings (`/listings`):** **200**, `0` console errors, logos and cursor SVGs (**200**).

---

## 4. Image Inventory Reconciliation & Usage Classification

- **Actively referenced in code (`2` of `61`):**
  1. `Homepage/Hero-Banner.png` — `app/Services/MediaManager.php`, `app/Services/SettingsService.php`, `resources/views/welcome.blade.php`, `resources/views/admin/brand/index.blade.php`.
  2. `Products/Promotional Advertisement PawHaven Happy Puppy Toy Showcase.png` — `app/Services/HomepageCatalogService.php`, `resources/views/welcome.blade.php`, `resources/views/admin/homepage/index.blade.php`.
- **Dynamic / Database-Backed Image Patterns (`0` from `public/Media/Images/`):**
  - **Products (`products` table = `6` rows):** Serve uploaded files from `storage/app/public/products/*` via `public/storage` junction (verified HTTP 200 on `/` and `/shop`) or external URLs.
  - **Pet Listings & Listing Images (`pet_listings` table = `0` rows):** `MarketplaceSeeder` uses external Unsplash URLs; however, the persistent `database/database.sqlite` contains **`0` pet listings**, so `/listings` rendered an empty catalog state and **no actual listing images were available for browser verification** (documented limitation).
  - **Category & Breed Spotlight Cards (`welcome.blade.php`):** Use external Unsplash URLs (`https://images.unsplash.com/...`).
- **Apparently Unused Assets on Disk (`59` of `61`, preserved untouched):**
  - `4` in `Homepage/` (`birds-category.jpg`, `british-shorthair.jpg`, `holland-lop.webp`, `rabbits-category.jpg`)
  - `4` in `Products/` (`PawHaven Chicken and Vegetables Feast.png`, `PawHaven Colorful Cat Collar Collection.png`, `PawHaven Premium Aquarium Fish Food.png`, `PawHaven Premium Cat Food Advertisement.png`)
  - `25` in `Adoption Pets/`
  - `26` in `Trade Pets/`
- **Consistency Check:** All three `Hero-Banner.png` references (`app/Services/MediaManager.php`, `app/Services/SettingsService.php`, `resources/views/admin/brand/index.blade.php`) consistently point to `Media/Images/Homepage/Hero-Banner.png`. No image files were deleted, renamed, relocated, or optimized.
