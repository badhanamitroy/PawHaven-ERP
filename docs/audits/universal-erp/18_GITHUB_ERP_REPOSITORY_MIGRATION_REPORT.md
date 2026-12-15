# 18 — GitHub `PawHaven-ERP` Repository Migration Report

**Migration Date:** 2026-12-15  
**Mode:** Staging / Preparation Only (no commit, no push, no deletion of source project, no SQLite modification)

---

## 1. Source and Destination Repository Details
- **Source Directory:** `D:\PawHaven\PH Web Version\WebApp` (preserved untouched)
  - Source Branch & HEAD: `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c`
  - Source Old Remotes: `origin`, `full-repo` (unmodified, not transferred)
- **Destination Directory:** `D:\PawHaven-ERP`
  - Canonical Remote (`origin`): `https://github.com/badhanamitroy/PawHaven-ERP.git`
  - Destination Branch & HEAD: `main` @ `bea2fa12baf5f86bd2d21bcfc1c15ea0d2f6708e9fccce4d959bea2cf4b5e964` (`Initial commit`)

---

## 2. Files Transferred & Excluded

### Transferred (`825` files, `ROBOCOPY_EXIT=1`)
- Complete Laravel 13 application (`app/`, `bootstrap/`, `config/`, `routes/`, `artisan`)
- All `35` migration files (`database/migrations/`), seeders, and factories
- Complete frontend (`resources/`, `public/Media/`, `vite.config.js`, `tsconfig.json`, `package.json`, `package-lock.json`)
- Complete test suite (`tests/`), PHPStan/Pint/PHPUnit configs (`phpstan.neon`, `pint.json`, `phpunit.xml`), `composer.json`, `composer.lock`
- All documentation (`docs/audits/universal-erp/`, etc.) and GitHub Actions workflows (`.github/workflows/mysql-stage-0-1.yml`, `tests.yml`, `release-verification.yml`)
- `.env.example` (verified secret-free) and `.gitignore`

### Excluded (Intentionally Omitted)
| Excluded Path / Pattern | Reason |
|---|---|
| `.git/` | Prevent copying old repository history, remotes, and index |
| `vendor/`, `node_modules/` | Generated dependencies (rebuilt via `composer install` / `npm ci`) |
| `.env`, `.env.backup`, `.env.production` | Environment secrets / local config |
| `database/*.sqlite`, `database/*.sqlite-*` | Persistent local SQLite database protection |
| `storage/logs/`, `storage/framework/{cache,sessions,views,testing}/`, `storage/app/{private,public}/` | Runtime logs, caches, sessions, temp test DBs, and user uploads |
| `public/build/`, `public/storage/`, `.phpunit.cache/`, `.phpunit.result.cache` | Build/test caches and storage symlink |
| `test1.png`, `test2.png` | Root scratch screenshots |
| `README.md` | Preserved destination `D:\PawHaven-ERP\README.md` (`# PawHaven-ERP`, `14` bytes) from `bea2fa1` |

---

## 3. Inventory, SHA-256 & Secret-Exposure Verification
- **Destination File Count (excluding `.git`):** `825` files
- **Migrations Accounted For:** `35 / 35` (`database/migrations/*.php`)
- **MySQL Stage 0–1 Workflow:** Present at `.github/workflows/mysql-stage-0-1.yml` (alongside all `21` previously approved verification files)
- **SHA-256 Spot Verification (`10` key files across `.github`, `app`, `database/migrations`, `resources`, configs):** `0` mismatches (`HASH_MISMATCHES=0`)
- **Secret-Exposure Check (`.env*` excluding `.env.example`, `*.sqlite*`, `*.log`, `*.key`, `*.pem`):** `0` sensitive files found (`SENSITIVE_COUNT=0`)
- **`git -C D:\PawHaven-ERP status --short`:** `27` top-level untracked/skeleton entries ready for initial snapshot staging on `main`.

---

## 4. Persistent SQLite Integrity (`D:\PawHaven\PH Web Version\WebApp\database\database.sqlite`)
- **SHA-256 (Before & After):** `2F227585EA061F10BDD18812A0CEAE5DE237FD9FA4192E7B260B7B080038F613` (**unchanged**)
- **`PRAGMA integrity_check`:** `ok`
- **Applied Migrations:** `28` (unchanged)

---

## 5. MySQL Workflow Readiness & Unresolved Notes
1. `.github/workflows/mysql-stage-0-1.yml` is present in `D:\PawHaven-ERP` and compatible with `main` via `workflow_dispatch`.
2. **README Note:** `D:\PawHaven-ERP\README.md` currently retains the initial commit's `# PawHaven-ERP` (14 bytes) per Section 3.3 preservation rules; update it in a separate commit if you want the full project README reflected on GitHub.
3. **Git TLS Note:** On this workstation, running Git inside the sandbox proxy requires `-c http.sslBackend=openssl` (to use `GIT_SSL_CAINFO`), whereas your direct Windows PowerShell terminal uses `schannel` directly against `github.com`.

---

## 6. Exact Next Steps to Commit & Push (Awaiting Owner Approval)

```powershell
cd D:\PawHaven-ERP
git status --short
git add -A
git commit -m "chore: import PawHaven-ERP baseline snapshot from WebApp"
git push -u origin main
```

After pushing `main`, trigger **Actions → `mysql-stage-0-1-verification` → Run workflow** on `https://github.com/badhanamitroy/PawHaven-ERP`.
