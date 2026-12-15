# 15 — MySQL 8.4 Verification (Gate 1, Stage 0–1) Report

**Execution Date:** 2026-12-14  
**Scope:** Stage 0 (Environment Provisioning) & Stage 1 (Migration Compatibility Verification)  

---

## 1. Initial Git Status & Environment Baseline
- **Git Branch & HEAD:** `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c`
- **Initial `git status --short` count:** `296`
- **Git Remotes:** `origin` (`badhanamitroy/PawHaven.git`), `full-repo` (`badhanamitroy/PawHaven---an-Online-based-Pet-Shop-Marketplace-and-management-system.git`)
- **GitHub CLI (`gh`):** Not installed (`where.exe gh` empty)
- **Persistent SQLite (`database/database.sqlite`):** `856,064` bytes | SHA-256 `2F227585EA061F10BDD18812A0CEAE5DE237FD9FA4192E7B260B7B080038F613` | `PRAGMA integrity_check` = `ok` | `28` applied migrations (`35` total files)

---

## 2. Workflow & Configuration Changes
- **Existing Workflows Inspected (Unmodified):**
  - `.github/workflows/tests.yml` (runs `composer ci:check` on SQLite `:memory:`)
  - `.github/workflows/release-verification.yml` (verifies PHP `8.5` + `pdo_mysql`/`pdo_sqlite` + `npm run build`, no DB migrations)
- **New Workflow Provisioned:** `.github/workflows/mysql-stage-0-1.yml` (`workflow_dispatch` manual trigger)
  - Provisions `mysql:8.4` service container with `pawhaven_verify_u0` disposable database and `mysqladmin ping` healthcheck.
  - Configures PHP `8.5` with `pdo_mysql`, installs Composer packages, and executes Stage 0 + Stage 1 checks against `127.0.0.1:3306`.
  - **Application Code / Migrations / Persistent SQLite:** Zero files modified.

---

## 3. MySQL Version & Configuration
- **Target Container:** `mysql:8.4` (`InnoDB`, `utf8mb4` / `utf8mb4_unicode_ci`)
- **Runtime Execution Status:** **NOT EXECUTED YET** — Because local Docker/MySQL installation is prohibited and GitHub Actions only runs remotely after committing and pushing `.github/workflows/mysql-stage-0-1.yml` (and triggering `workflow_dispatch`), no live MySQL 8.4 server has executed these commands yet.

---

## 4. Migration, Trigger, Generated-Column, Index, FK & Rollback Results

| Verification Check | Planned Check in `.github/workflows/mysql-stage-0-1.yml` | Execution Status |
|---|---|---|
| **Stage 0: MySQL 8.4 Version, InnoDB, `utf8mb4`** | PDO query on `VERSION()`, `default_storage_engine`, `information_schema.SCHEMATA` | **PENDING CI RUN** |
| **Stage 1: Fresh Migrations (`35/35`)** | `php artisan migrate --force` + `migrations` row count = `35` | **PENDING CI RUN** |
| **Stage 1: Generated Columns (`3`)** | `information_schema.COLUMNS` (`installation_guard`, `active_assignment_user_id`, `active_owner_company_id`) | **PENDING CI RUN** |
| **Stage 1: Triggers (`4`)** | `information_schema.TRIGGERS` (`business_memberships_guard_insert/update`, `invitations_branch_company_guard_insert/update`) | **PENDING CI RUN** |
| **Stage 1: Composite FK & InnoDB Engine** | `information_schema.REFERENTIAL_CONSTRAINTS` (`business_memberships_branch_company_fk`) & `TABLES.ENGINE = InnoDB` | **PENDING CI RUN** |
| **Stage 1: Full Rollback (`--step=35`)** | `php artisan migrate:rollback --step=35 --force` + verify only empty `migrations` table and `0` triggers remain | **PENDING CI RUN** |
| **Stage 1: Re-Migration After Rollback** | `php artisan migrate --force` + verify `35/35` migrations & `4/4` triggers | **PENDING CI RUN** |

---

## 5. Failures & Root Causes
- No runtime failures occurred because the GitHub Actions job has not yet been pushed/dispatched.
- **Blocking Condition for Live Execution:** Local machine has no Docker/MySQL (`VirtualizationFirmwareEnabled = False`), and repository policy prohibits committing/pushing uncommitted work without explicit owner action.

---

## 6. Stage 1 Verdict & Recommended Next Step
- **Stage 1 Status:** **PENDING EXECUTION (WORKFLOW PROVISIONED, NOT YET RUN ON LIVE MYSQL 8.4)**
- **Recommended Next Step:**
  1. Owner commits and pushes `.github/workflows/mysql-stage-0-1.yml` to a branch on GitHub (`origin`), then triggers **Actions → `mysql-stage-0-1-verification` → Run workflow**.
  2. Review the GitHub Actions run log for Stage 0 and Stage 1 (`35/35` migrations, `3` generated columns, `4` triggers, `migrate:rollback --step=35` schema removal, and re-migration).
  3. Only after Stage 1 passes on GitHub Actions, request explicit approval to proceed to **Stage 2** (functional regression on MySQL 8.4).
