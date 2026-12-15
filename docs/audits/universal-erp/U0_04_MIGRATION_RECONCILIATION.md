# U0-04 — Migration Reconciliation Report

## 1. Persistent Database Protection
- **Target:** `database/database.sqlite`
- **Applied Migrations:** `28` (unchanged; no migrations were executed against the persistent database)
- **Pending Migrations (`7`):**
  1. `2026_12_03_000000_add_seller_suspension_to_users_table`
  2. `2026_12_04_000000_create_in_app_notifications_table`
  3. `2026_12_06_000000_enhance_payment_refund_transactions_for_two_step_workflow`
  4. `2026_12_08_000100_add_owner_role_to_pet_listings_table`
  5. `2026_12_08_000200_create_adoption_inquiries_tables`
  6. `2026_12_08_000300_add_branch_and_coordinator_fields_to_adoption_tables`
  7. `2026_12_08_000400_create_adoption_case_assignments_and_notes_tables`

---

## 2. Disposable SQLite Verification Results

| Scenario | Database | Result | Integrity |
|---|---|---|---|
| **Fresh Migration Sequence** | Disposable empty SQLite (`storage/framework/testing/u0_fresh.sqlite`, deleted after test) | **PASS** — `35/35` migrations applied cleanly | Exit code `0` |
| **Upgrade Migration Sequence** | Disposable copy of `database/database.sqlite` (`storage/framework/testing/u0_upgrade.sqlite`, deleted after test) | **PASS** — `7` pending migrations applied cleanly (`28 -> 35`) | `PRAGMA integrity_check` = `ok` |

---

## 3. MySQL 8 / MariaDB Compatibility Status
- **Execution Status:** **NOT VERIFIED** (no MySQL 8 or MariaDB server was available in this Windows 11 local environment).
- **Schema Concerns Noted for U1:** `companies.installation_guard` and `business_memberships` (`active_assignment_user_id`, `active_owner_company_id`) use SQLite generated columns; MySQL/MariaDB trigger/generated-column parity in `2026_11_15_000000_add_business_integrity_guards.php` must be tested on an actual MySQL 8+/MariaDB instance before commercial production claims.
