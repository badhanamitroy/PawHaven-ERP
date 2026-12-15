# U0-05 — Security Regression Report

## 1. Automated Security & Domain Regression Results (`task-10952`)
Executed against isolated `:memory:` SQLite:
- **Suites:** `PaymentTransactionsTest`, `PaymentRefundsTest`, `EmployeeSalesDeskTest`, `SalesReportingTest`, `SellerAndMarketplaceIntegrationTest`, `ShopStorefrontCheckoutTest`, `PetListingAuthorizationTest`, `AdminAccessTest`, `BusinessAccessIsolationTest`
- **Result:** **PASS** — `91` tests, `91` passed, `776` assertions.

---

## 2. Security Control Verification

| Security Control | Evidence / Observed Behavior | Status |
|---|---|---|
| **Company & Branch Isolation** | `AdminAccessTest`, `BusinessAccessIsolationTest`, `EmployeeSalesDeskTest` all pass; branch-scoped managers & employee sellers cannot cross branch/company boundaries | **PASS** |
| **Payment Re-Authentication & Maker-Checker** | `PaymentTransactionsTest` & `PaymentRefundsTest` pass; current-password confirmation middleware (`password.confirm` / payment action re-auth), `submission_key` idempotency, and two-step refund approval preserved | **PASS** |
| **Adoption Customer Privacy & Note Isolation** | `CoordinatorAdoptionCaseTest` & `CustomerAdoptionInquiryTest` pass (`20/20`); `AdoptionInquiryPolicy` & `AdoptionInquiryController` isolate `CHANNEL_OWNER` vs `CHANNEL_APPLICANT` and block customer access to `AdoptionCaseNote` | **PASS** |
| **Marketplace Listing Ownership & Image URLs** | `PetListingAuthorizationTest`, `ListingImageUrlTest`, `ListingVisibilityAndFavoritesTest` pass | **PASS** |
| **HR / CV & Media Upload Validation** | `CustomerAdoptionListingTest::test_image_upload_validation_limits_and_safe_deletion` failed due to missing PHP `gd` extension on `D:\php85` (`FileFactory::image()`) | **BLOCKED (Env)** |
