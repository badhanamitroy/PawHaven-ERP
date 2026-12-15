# PawHeaven — Commercial Release Manifest

**Package Root:** `PawHeaven-v1.0.0/`  
**Prepared Date:** 2026-12-06  
**Based On:** `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c` (with Phase 2–3.3 verified code)

---

## 1. Included in Release Package

- **Application Code:** `app/`, `bootstrap/app.php`, `bootstrap/providers.php`, `config/`, `routes/`, `resources/`
- **Database:** `database/factories/`, `database/migrations/` (31 migrations), `database/seeders/`
- **Public Entry & Pre-Built Assets:** `public/index.php`, `public/.htaccess`, `public/robots.txt`, `public/build/` (`manifest.json` + compiled CSS/JS), `public/Media/`, `public/PawHaven Logos/`, `public/*.png`
- **Tests & Quality Config:** `tests/`, `phpunit.xml`, `phpstan.neon`, `pint.json`
- **Dependency Lockfiles & Root Scripts:** `artisan`, `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `vite.config.js`, `.env.example`, `.editorconfig`, `.gitattributes`, `.gitignore`, `README.md`
- **Storage Directory Skeleton:** `storage/app/.gitignore`, `storage/app/public/.gitignore`, `storage/framework/cache/.gitignore`, `storage/framework/sessions/.gitignore`, `storage/framework/views/.gitignore`, `storage/logs/.gitignore`
- **Release Documentation:** `docs/release/BUYER_INSTALLATION_GUIDE.md`, `docs/release/THIRD_PARTY_LICENSES.md`, `docs/release/RELEASE_MANIFEST.md`

---

## 2. Explicitly Excluded from Release Package

- **Secrets & Local Config:** `.env`
- **Installed Dependencies:** `vendor/`, `node_modules/`
- **Persistent / Dev Databases:** `database/database.sqlite`
- **Logs, Caches & Symlinks:** `storage/logs/*.log`, `bootstrap/cache/*.php`, `public/storage` (recreated by buyer via `php artisan storage:link`), `.phpunit.result.cache`
- **Developer Artifacts & Internal Audits:** `.git/`, `.github/`, `.npmrc`, `test1.png`, `test2.png`, `PAWHAVEN_DEVELOPMENT_PROGRESS.md`, `docs/audits/`
