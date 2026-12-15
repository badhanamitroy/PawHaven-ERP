# 17 — Final Pre-Publication Review: MySQL Stage 0–1

**Review Date:** 2026-12-15  
**Mode:** Strictly Read-Only (no branch switches, staging, commits, pushes, code edits, or persistent SQLite writes)  
**Target Allowlist Reviewed:** `21` files proposed in `docs/audits/universal-erp/16_MYSQL_VERIFICATION_BRANCH_AUDIT.md`

---

## 1. Diff & Dependency Inspection Summary

### A. Supporting Application Classes (`2` untracked files)
1. **`app/Services/CompanyConfigBackfillService.php`** (`??`):
   - Imports: `App\Models\AdminAuditLog`, `App\Models\Company`, `App\Models\CompanySetting`, `App\Models\Setting`, `Illuminate\Support\Facades\{DB, Log, Schema}`, `RuntimeException`.
   - **Recursive Dependency Check:**
     - `AdminAuditLog`, `Company`, and `Setting` are **all committed in `HEAD`** (`git ls-files` verified; `AdminAuditLog.php` and `Setting.php` have zero uncommitted changes).
     - `Company.php` has a minor working-tree diff (`@property int<0, max> $id` PHPDoc + import order), which has zero runtime effect and is **not** required on the verification branch.
     - `CompanySetting` is included in the `21`-file allowlist.
2. **`app/Models/CompanySetting.php`** (`??`):
   - Imports only `Illuminate\Database\Eloquent\Model`, `BelongsTo`, `Carbon`, and sibling `Company` (in `HEAD`). Zero missing traits, interfaces, or config dependencies.

### B. All 16 Modified/Staged/Untracked Migrations
- **Modified (`5`):** `2026_11_10_000000`, `2026_11_15_000000`, `2026_11_16_000000`, `2026_11_17_000000`, `2026_11_23_000000`.
- **Staged (`1`):** `2026_11_29_000000_add_customer_settings_columns_to_users_table.php`.
- **Untracked (`10`):** `2026_12_01_000000` through `2026_12_08_000400`.
- **`up()` and `down()` Verification:**
  - Only `2026_12_01_000100_backfill_company_settings_from_global_settings.php` references an `App\*` class (`CompanyConfigBackfillService` in both `up()` and `down()` via `STATUS_KEY` / `UNRESOLVED_KEY`), which is in the allowlist.
  - All other 15 migrations use only `Schema`, `DB`, `Blueprint`, and `Migration`.
  - `2026_12_08_000300` (`down()`) drops indexes before `dropConstrainedForeignId()` before `dropColumn()`, and `2026_12_08_000400` (`down()`) drops `adoption_case_notes` then `adoption_case_assignments`.

---

## 2. Clean-Checkout & Workflow Alignment Check

- **Clean Checkout (`HEAD` + `21`-file allowlist):**
  - `HEAD`'s `composer.json` / `composer.lock` installs cleanly on PHP `8.5` (`.github/workflows/mysql-stage-0-1.yml`).
  - `HEAD`'s `bootstrap/app.php` does not reference any untracked Inertia middleware.
  - All `35` migrations (`19` in `HEAD` + `16` in allowlist) and `CompanyConfigBackfillService` + `CompanySetting` are present.
- **Workflow Assertions (`.github/workflows/mysql-stage-0-1.yml`) vs. Allowlist:**
  - Expected migration count: `35` — **Matches** (`19 + 16 = 35`).
  - Expected `InnoDB` engine & `utf8mb4_unicode_ci`: **Matches** MySQL 8.4 container config.
  - Expected generated columns (`>= 3`): `companies.installation_guard`, `business_memberships.active_assignment_user_id`, `business_memberships.active_owner_company_id` — **Matches**.
  - Expected triggers (`4`): `business_memberships_guard_insert/update`, `invitations_branch_company_guard_insert/update` — **Matches**.
  - Expected composite FK: `business_memberships_branch_company_fk` — **Matches**.
  - Rollback (`--step=35 --force`) + empty `migrations` + `0` triggers + re-migration (`35/35`) — **Matches**.

---

## 3. Security & Business-Integrity Review of Temporary Branch

- **No Secrets Exposed:** `.github/workflows/mysql-stage-0-1.yml` uses ephemeral CI-only placeholder passwords (`ci_root_password_placeholder`, `ci_user_password_placeholder`) scoped strictly to the ephemeral `ubuntu-latest` service container and an empty dummy `APP_KEY`.
- **No Weakened Guards:** `2026_11_15_000000` preserves all company/branch triggers, virtual generated columns, and composite FKs.
- **Residual Risk:** `2026_12_01_000100` (`CompanyConfigBackfillService`) runs `backfillPending()` on an empty fresh DB (where `companies` count is `0`, so it logs info and marks backfill pending cleanly—verified safe for empty MySQL 8.4). Ensure `verify/mysql-stage-0-1` is treated as a **temporary verification branch** and deleted after Stage 0–1 CI completes.

---

## 4. Final Exact `21`-File Allowlist & Safe PowerShell Commands

*(Exact allowlist matches Audit 16 Section 4; `git commit --only` prevents any of the ~278 other modified/pre-staged/untracked files from being committed.)*

```powershell
# 1. Create dedicated temporary verification branch (preserves all working-tree changes)
git switch -c verify/mysql-stage-0-1

# 2. Stage ONLY the untracked files in the allowlist
git add -- `
  .github/workflows/mysql-stage-0-1.yml `
  docs/audits/universal-erp/15_MYSQL_84_STAGE_0_1_REPORT.md `
  docs/audits/universal-erp/16_MYSQL_VERIFICATION_BRANCH_AUDIT.md `
  app/Services/CompanyConfigBackfillService.php `
  app/Models/CompanySetting.php `
  database/migrations/2026_11_29_000000_add_customer_settings_columns_to_users_table.php `
  database/migrations/2026_12_01_000000_create_company_settings_table.php `
  database/migrations/2026_12_01_000100_backfill_company_settings_from_global_settings.php `
  database/migrations/2026_12_02_000000_add_category_hierarchy_and_product_metadata.php `
  database/migrations/2026_12_03_000000_add_seller_suspension_to_users_table.php `
  database/migrations/2026_12_04_000000_create_in_app_notifications_table.php `
  database/migrations/2026_12_06_000000_enhance_payment_refund_transactions_for_two_step_workflow.php `
  database/migrations/2026_12_08_000100_add_owner_role_to_pet_listings_table.php `
  database/migrations/2026_12_08_000200_create_adoption_inquiries_tables.php `
  database/migrations/2026_12_08_000300_add_branch_and_coordinator_fields_to_adoption_tables.php `
  database/migrations/2026_12_08_000400_create_adoption_case_assignments_and_notes_tables.php

# 3. Commit strictly the 21 allowlisted paths (ignoring any other pre-staged files)
git commit --only -m "ci: publish MySQL 8.4 Stage 0-1 verification workflow and migration set" -- `
  .github/workflows/mysql-stage-0-1.yml `
  docs/audits/universal-erp/15_MYSQL_84_STAGE_0_1_REPORT.md `
  docs/audits/universal-erp/16_MYSQL_VERIFICATION_BRANCH_AUDIT.md `
  app/Services/CompanyConfigBackfillService.php `
  app/Models/CompanySetting.php `
  database/migrations/2026_11_10_000000_add_company_branch_business_access.php `
  database/migrations/2026_11_15_000000_add_business_integrity_guards.php `
  database/migrations/2026_11_16_000000_create_careers_recruitment_tables.php `
  database/migrations/2026_11_17_000000_add_employee_sales_attribution_to_orders_table.php `
  database/migrations/2026_11_23_000000_create_pricing_and_promotion_tables.php `
  database/migrations/2026_11_29_000000_add_customer_settings_columns_to_users_table.php `
  database/migrations/2026_12_01_000000_create_company_settings_table.php `
  database/migrations/2026_12_01_000100_backfill_company_settings_from_global_settings.php `
  database/migrations/2026_12_02_000000_add_category_hierarchy_and_product_metadata.php `
  database/migrations/2026_12_03_000000_add_seller_suspension_to_users_table.php `
  database/migrations/2026_12_04_000000_create_in_app_notifications_table.php `
  database/migrations/2026_12_06_000000_enhance_payment_refund_transactions_for_two_step_workflow.php `
  database/migrations/2026_12_08_000100_add_owner_role_to_pet_listings_table.php `
  database/migrations/2026_12_08_000200_create_adoption_inquiries_tables.php `
  database/migrations/2026_12_08_000300_add_branch_and_coordinator_fields_to_adoption_tables.php `
  database/migrations/2026_12_08_000400_create_adoption_case_assignments_and_notes_tables.php

# 4. Verify exact commit file list (must show 21 files) before pushing
git show --stat --oneline -1
git push -u origin verify/mysql-stage-0-1
```

**Approval Gate:** Ready for owner approval to execute branch creation, isolated commit, push, and `workflow_dispatch` on GitHub Actions.
