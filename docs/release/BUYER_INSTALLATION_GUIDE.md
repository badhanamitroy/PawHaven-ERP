# PawHeaven — Buyer Installation & Deployment Guide

This guide covers installing and running **PawHeaven** on a fresh server or local environment without any pre-existing developer databases or machine-specific paths.

---

## 1. System Requirements

- **PHP:** `8.4.1+` (recommended `PHP 8.5`; verified on `PHP 8.5.13`)
- **Required PHP Extensions:** `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `pdo`, `pdo_mysql` (for MariaDB) and/or `pdo_sqlite` (for SQLite), `session`, `tokenizer`, `xml`, `zip`
- **Database Compatibility:**
  - **MariaDB 11.4.14 (`InnoDB`, `utf8mb4`):** **Verified** (all 31 migrations, rollback/reapply, and multi-process concurrency verified).
  - **SQLite 3:** **Verified** (fresh install, seeding, and full 482-test PHPUnit suite verified; suitable for single-node evaluation/small deployments).
  - **MySQL 8.x:** **Not yet verified** (compatible in principle via `mysql` driver, but requires buyer validation before production use).
- **Package Managers & Build Tools:**
  - **Composer 2.x**
  - **Node.js 20+ & npm** (optional if using the pre-built `public/build/` assets included in the release package; required if customizing CSS/JS)

---

## 2. Step-by-Step Installation

### Step 1: Extract & Install PHP Dependencies
```bash
cd /path/to/pawhaven
composer install --no-dev --optimize-autoloader
```
*(For development/testing environments, omit `--no-dev`.)*

### Step 2: Configure Environment (`.env`)
Copy `.env.example` to `.env` and generate a unique application key:
```bash
cp .env.example .env
php artisan key:generate
```

Update `.env` for **production** before going live:
```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com

# Database (MariaDB 11.4+ recommended for production)
DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pawhaven_prod
DB_USERNAME=pawhaven_user
DB_PASSWORD=replace_with_strong_password

# Session & Cookie Security (enable HTTPS)
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

# Mail (required for 2FA OTP sign-in codes and order notifications)
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-smtp-user
MAIL_PASSWORD=your-smtp-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="no-reply@your-domain.com"
MAIL_FROM_NAME="PawHaven"
```
> **SQLite quick-start (evaluation only):** Set `DB_CONNECTION=sqlite` and `DB_DATABASE=/absolute/path/to/database/database.sqlite` (create an empty `database/database.sqlite` file first).

### Step 3: Storage Permissions & Public Symlink
Ensure `storage/` and `bootstrap/cache/` are writable by the web server user, and link public storage:
```bash
php artisan storage:link
```
On Linux/macOS:
```bash
chmod -R 775 storage bootstrap/cache
```

### Step 4: Run Database Migrations & Initial Seed
Run all 31 database migrations:
```bash
php artisan migrate --force
```
Seed the baseline shop configuration and categories:
```bash
php artisan db:seed --force
```

### Step 5: Frontend Assets
Pre-built production assets (`public/build/manifest.json`) are included in the release package. To rebuild assets after modifying CSS/JS:
```bash
npm ci
npm run build
```

### Step 6: Production Caching
```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

## 3. Initial Shop Owner & Branch Setup

1. Ensure SMTP mail (`MAIL_MAILER`) is configured (or set `MAIL_MAILER=log` during initial local testing so 2FA sign-in codes appear in `storage/logs/laravel.log`).
2. Create or promote your primary Shop Owner account (`role = admin`) with an active `owner` record in `business_memberships` (`company_id` set, `branch_id = null`), or sign in with the seeded administrator account (if `DemoAccountsSeeder` was enabled in a non-production environment) and immediately rotate all passwords.
3. Configure your company settings, branches, staff invitations, and catalog from `/admin`.

---

## 4. Queue Worker & Scheduler (Recommended for Production)

`.env.example` configures `QUEUE_CONNECTION=database`. Run a supervised queue worker and cron scheduler:
```bash
php artisan queue:work --tries=3
```
Add to crontab:
```cron
* * * * * cd /path/to/pawhaven && php artisan schedule:run >> /dev/null 2>&1
```

---

## 5. Payment & Refund Architecture Note

PawHeaven ships with a **manual/offline payment verification and two-step refund workflow** (`Requested -> Approved -> Refunded`, plus `Rejected`). No external payment gateway API keys are required or pre-integrated; bank transfers, mobile financial services (bKash/Nagad/Rocket), and cash collections/refunds are recorded with structured references, maker-checker controls, and immutable audit logs.
