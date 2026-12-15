# 16 — MySQL Verification Branch: Migration Dependency & Publication Audit

**Audit Date:** 2026-12-14  
**Mode:** Strictly Read-Only (no commits, pushes, staging, branch switches, or persistent SQLite modifications)  
**Baseline:** `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c` | `git status --short` = `297` entries | `database/database.sqlite` SHA-256 = `2F227585EA061F10BDD18812A0CEAE5DE237FD9FA4192E7B260B7B080038F613`

---

## 1. Inventory of All 35 Migration Files

**Summary Counts:** `19` Committed and unchanged | `5` Modified (` M`) | `1` Staged (`A `) | `10` Untracked (`??`) = **`35` total** (`16` uncommitted/modified).

| # | Migration File | Git Classification | Status Code |
|---|---|---|---|
| 1 | `0001_01_01_000000_create_users_table.php` | Committed and unchanged | — |
| 2 | `0001_01_01_000001_create_cache_table.php` | Committed and unchanged | — |
| 3 | `0001_01_01_000002_create_jobs_table.php` | Committed and unchanged | — |
| 4 | `2024_01_01_000000_create_passkeys_table.php` | Committed and unchanged | — |
| 5 | `2025_08_14_170933_add_two_factor_columns_to_users_table.php` | Committed and unchanged | — |
| 6 | `2026_10_28_190144_add_role_to_users_table.php` | Committed and unchanged | — |
| 7 | `2026_10_29_020000_create_pet_categories_and_breeds_tables.php` | Committed and unchanged | — |
| 8 | `2026_10_29_020100_create_pet_listings_and_related_tables.php` | Committed and unchanged | — |
| 9 | `2026_10_29_030000_create_settings_table.php` | Committed and unchanged | — |
| 10 | `2026_10_29_030100_create_shop_and_order_tables.php` | Committed and unchanged | — |
| 11 | `2026_10_30_160000_add_seller_and_pet_fields_to_orders_table.php` | Committed and unchanged | — |
| 12 | `2026_11_08_000000_add_inventory_reserved_at_to_orders_table.php` | Committed and unchanged | — |
| 13 | `2026_11_08_000100_create_user_device_sessions_table.php` | Committed and unchanged | — |
| 14 | `2026_11_10_000000_add_company_branch_business_access.php` | **Modified** | ` M` |
| 15 | `2026_11_14_000000_create_invitations_table.php` | Committed and unchanged | — |
| 16 | `2026_11_15_000000_add_business_integrity_guards.php` | **Modified** | ` M` |
| 17 | `2026_11_16_000000_create_careers_recruitment_tables.php` | **Modified** | ` M` |
| 18 | `2026_11_17_000000_add_employee_sales_attribution_to_orders_table.php` | **Modified** | ` M` |
| 19 | `2026_11_18_000000_add_pos_submission_key_to_orders_table.php` | Committed and unchanged | — |
| 20 | `2026_11_19_000000_create_payment_transactions_table.php` | Committed and unchanged | — |
| 21 | `2026_11_20_000000_add_currency_snapshots_and_refund_transactions.php` | Committed and unchanged | — |
| 22 | `2026_11_21_000000_create_inventory_movements_and_product_returns.php` | Committed and unchanged | — |
| 23 | `2026_11_22_000000_add_order_fulfilment_workflow.php` | Committed and unchanged | — |
| 24 | `2026_11_23_000000_create_pricing_and_promotion_tables.php` | **Modified** | ` M` |
| 25 | `2026_11_29_000000_add_customer_settings_columns_to_users_table.php` | **Staged** | `A ` |
| 26 | `2026_12_01_000000_create_company_settings_table.php` | **Untracked** | `??` |
| 27 | `2026_12_01_000100_backfill_company_settings_from_global_settings.php` | **Untracked** | `??` |
| 28 | `2026_12_02_000000_add_category_hierarchy_and_product_metadata.php` | **Untracked** | `??` |
| 29 | `2026_12_03_000000_add_seller_suspension_to_users_table.php` | **Untracked** | `??` |
| 30 | `2026_12_04_000000_create_in_app_notifications_table.php` | **Untracked** | `??` |
| 31 | `2026_12_06_000000_enhance_payment_refund_transactions_for_two_step_workflow.php` | **Untracked** | `??` |
| 32 | `2026_12_08_000100_add_owner_role_to_pet_listings_table.php` | **Untracked** | `??` |
| 33 | `2026_12_08_000200_create_adoption_inquiries_tables.php` | **Untracked** | `??` |
| 34 | `2026_12_08_000300_add_branch_and_coordinator_fields_to_adoption_tables.php` | **Untracked** | `??` |
| 35 | `2026_12_08_000400_create_adoption_case_assignments_and_notes_tables.php` | **Untracked** | `??` |

---

## 2. Dependency & Application-Code Audit of the 16 Migration Changes

1. **Critical Application-Code Dependency Found (`2026_12_01_000100_backfill_company_settings_from_global_settings.php`):**
   - Line `3` & `10`: Imports `App\Services\CompanyConfigBackfillService` and executes `app(CompanyConfigBackfillService::class)->backfillPending();` in `up()` (and references `STATUS_KEY` / `UNRESOLVED_KEY` in `down()`).
   - `app/Services/CompanyConfigBackfillService.php` is **untracked (`??`)** — it does **not** exist in `HEAD`.
   - `CompanyConfigBackfillService.php` line `7` imports `App\Models\CompanySetting`, which is **also untracked (`??`)** in `app/Models/CompanySetting.php` (whereas `AdminAuditLog`, `Company`, and `Setting` already exist in `HEAD`).
2. **Other 15 Changed/New Migrations:**
   - All 15 other migrations (`2026_11_10`–`2026_11_23` modified, `2026_11_29` staged, and the remaining 9 untracked `2026_12_*` files) use only `Illuminate\Support\Facades\Schema`, `DB`, `Blueprint`, and `Migration` — zero `App\*` class imports.
   - `2026_11_15_000000_add_business_integrity_guards.php` contains essential MySQL/MariaDB `down()` fixes (explicit `dropForeign` constraint names and `invitations_company_id_index` handling) required for Stage 1 rollback.
3. **Configuration / Composer Files (`HEAD` vs. Working Tree):**
   - `composer.json`, `composer.lock`, and `bootstrap/app.php` are modified in the working tree (for PHP `^8.4.1`, `inertiajs/inertia-laravel`, and `HandleInertiaRequests`), **but are NOT required** for `php artisan migrate --force` on the verification branch: `HEAD`'s `composer.json` works with PHP `8.5` in `.github/workflows/mysql-stage-0-1.yml`, and `HEAD`'s `bootstrap/app.php` does not reference untracked Inertia middleware.

---

## 3. Sufficiency Verdict

- **Is publishing ONLY the 16 migration files + workflow + report sufficient?**
  - **NO.** On GitHub Actions checkout, `2026_12_01_000100_backfill_company_settings_from_global_settings.php` would fail immediately with `Class "App\Services\CompanyConfigBackfillService" not found` (and then `Class "App\Models\CompanySetting" not found`).
- **Publishing the 16 migration files + the 2 untracked migration-runtime classes (`CompanyConfigBackfillService.php`, `CompanySetting.php`) + workflow + report (`20` files total)** is sufficient for a clean `php artisan migrate --force`, `information_schema` inspection, `migrate:rollback --step=35 --force`, and re-migration on MySQL 8.4.

---

## 4. Exact 20-File Verification Branch Allowlist

1. `.github/workflows/mysql-stage-0-1.yml`
2. `docs/audits/universal-erp/15_MYSQL_84_STAGE_0_1_REPORT.md`
3. `docs/audits/universal-erp/16_MYSQL_VERIFICATION_BRANCH_AUDIT.md` (optional audit doc if desired on branch)
4. `app/Services/CompanyConfigBackfillService.php`
5. `app/Models/CompanySetting.php`
6. `database/migrations/2026_11_10_000000_add_company_branch_business_access.php`
7. `database/migrations/2026_11_15_000000_add_business_integrity_guards.php`
8. `database/migrations/2026_11_16_000000_create_careers_recruitment_tables.php`
9. `database/migrations/2026_11_17_000000_add_employee_sales_attribution_to_orders_table.php`
10. `database/migrations/2026_11_23_000000_create_pricing_and_promotion_tables.php`
11. `database/migrations/2026_11_29_000000_add_customer_settings_columns_to_users_table.php`
12. `database/migrations/2026_12_01_000000_create_company_settings_table.php`
13. `database/migrations/2026_12_01_000100_backfill_company_settings_from_global_settings.php`
14. `database/migrations/2026_12_02_000000_add_category_hierarchy_and_product_metadata.php`
15. `database/migrations/2026_12_03_000000_add_seller_suspension_to_users_table.php`
16. `database/migrations/2026_12_04_000000_create_in_app_notifications_table.php`
17. `database/migrations/2026_12_06_000000_enhance_payment_refund_transactions_for_two_step_workflow.php`
18. `database/migrations/2026_12_08_000100_add_owner_role_to_pet_listings_table.php`
19. `database/migrations/2026_12_08_000200_create_adoption_inquiries_tables.php`
20. `database/migrations/2026_12_08_000300_add_branch_and_coordinator_fields_to_adoption_tables.php`
21. `database/migrations/2026_12_08_000400_create_adoption_case_assignments_and_notes_tables.php`

---

## 5. Safe Branch Creation & Isolated Commit Procedure (Not Executed)

Because pre-staged files exist in the Git index alongside ~280 other uncommitted files, **`git commit --only`** must be used so Git commits **strictly** the allowlisted paths and leaves all other staged/unstaged/untracked files untouched in your working tree:

```powershell
# 1. Create dedicated branch without resetting or touching working tree
git switch -c verify/mysql-stage-0-1

# 2. Stage untracked files in the allowlist so git commit --only recognizes them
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

# 3. Commit ONLY the allowlisted paths (ignoring any other pre-staged files in index)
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

# 4. Verify the commit contains ONLY the 21 allowlisted files before pushing
git show --stat --oneline -1
git push -u origin verify/mysql-stage-0-1
```

**Stopped for owner approval before executing any Git branch, commit, or push.**
