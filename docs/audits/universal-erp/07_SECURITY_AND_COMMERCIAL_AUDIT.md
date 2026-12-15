# 07 — Security & Commercial Distribution Audit

## 1. Security & Authorization Posture

### Strengths
- **Strict Role & Membership Isolation:** Company and branch permissions are enforced via `BusinessMembership` (`role`: `owner`, `manager`, `seller`, `is_active`, `branch_id`) and SQLite generated-column constraints (`active_assignment_user_id`, `active_owner_company_id`, composite FKs `(branch_id, company_id)`).
- **Authentication Hardening:** Laravel Fortify (`^1.37.2`), 2FA (`two_factor_secret`, `two_factor_recovery_codes`), Email OTP challenges (`EmailOtpChallengeController`), WebAuthn Passkeys (`passkeys` table + `@laravel/passkeys`), and `user_device_sessions` with token rotation (`RestoreUserDeviceSession`).
- **Policy-Driven Access Control:** Explicit policies (`PetListingPolicy`, `AdoptionInquiryPolicy`, `OrderPolicy`, etc.) separate Customer, Marketplace Seller, Employee Seller, Branch Manager, Shop Owner (Central Admin), and Platform-only Admin.
- **Audit Logging:** `admin_audit_logs`, `order_fulfilment_events`, `payment_transaction_events`, `payment_refund_events`, `product_return_events`, and `listing_moderation_actions`.

### Security Gaps / Risks to Address
1. **Unverified Phase 3B Adoption Security:** Phase 3B coordinator-mediated adoption (`AdoptionCaseController`, `AdoptionCaseService`, `AdoptionInquiryPolicy`) was interrupted and recovered with automated tests passing (`89/89`), **but PHPStan reported `15` errors and browser acceptance was not completed**. Message isolation (preventing direct Customer 1 ↔ Customer 2 messaging and internal note leakage) must be independently verified in browser + PHPStan before release.
2. **File Upload & Media Hardening:** Uploaded assets (`avatar_path`, `image_path`, `cv_path`, `listing_images`) require consistent MIME/extension validation, private storage for sensitive HR CVs (`cv_path`), and clear separation from buyer-managed static assets under `public/Media/`.
3. **Multi-Database Constraint Parity:** Generated-column uniqueness guards in SQLite must be tested on MySQL/MariaDB so authorization invariants do not silently weaken on non-SQLite hosts.

---

## 2. Commercial Distribution & Licensing Audit

For a commercial Universal ERP product sold to multiple buyers (CodeCanyon / direct B2B / SaaS), **proprietary UI dependencies are the #1 legal/commercial blocker**.

| Dependency | Ecosystem | Version | License | Commercial Distribution Risk |
|---|---|---|---|---|
| `livewire/flux` | Composer | `^2.13.1` (`2.20.1` locked) | **Proprietary** | **HIGH BLOCKER** — `152` Flux references still exist across Blade/Volt views; must be 100% removed before commercial sale |
| `laravel/framework`, `fortify`, `inertia-laravel`, `livewire/livewire` | Composer | `13.35.0`, `1.37.2`, `3.8`, `4.1` | MIT | **Safe** |
| `react`, `react-dom`, `@inertiajs/react`, `@headlessui/react`, `tailwindcss`, `vite` | npm | `19.3.1`, `3.11.0`, `2.2.10`, `4.0.7`, `8.0.0` | MIT | **Safe** |
| `lucide-react` | npm | `1.88.0` | ISC | **Safe** (permissive) |
| `typescript` | npm | `7.0.2` | Apache-2.0 | **Safe** (dev/build tool) |

> **Note:** Complete transitive npm tree license verification (per `docs/release/THIRD_PARTY_LICENSES.md` and Phase A closeout) should be re-run whenever new React/ERP charting or table packages are added.

---

## 3. Commercial Buyer-Readiness Gaps

- **No Installer / Onboarding Wizard for Vertical Selection:** Currently locked to `"PawHaven"` single-company defaults.
- **Proprietary Flux Still Active:** Admin, POS, Seller, Storefront, and Customer dashboards still depend on Flux.
- **Persistent DB Schema Lag:** `database/database.sqlite` has `7` unapplied migrations, which would crash `/dashboard` if shipped as-is.
