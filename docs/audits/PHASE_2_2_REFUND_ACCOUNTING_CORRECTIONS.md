# PawHeaven — Phase 2.2: Refund Accounting Corrections

**Date:** 2026-12-06  
**Workspace:** `D:\PawHaven\PH Web Version\WebApp`  
**Scope:** Implementation and verification of the two confirmed Phase 2.1 findings:
1. **Scope A:** Distinct `PartiallyRefunded` (`partially_refunded`) `PaymentStatus` for partially refunded orders.
2. **Scope B:** Consistent `ValidationException` handling on concurrent `submission_key` idempotency race conflicts in `PaymentRefundService::request()`.

---

## 1. Files Changed & Rationale

| File | Change & Rationale |
| :--- | :--- |
| `app/Enums/PaymentStatus.php` | Added `case PartiallyRefunded = 'partially_refunded'` with `label()` returning `'Partially Refunded'`. |
| `app/Services/PaymentRefundService.php` | (1) Updated `complete()` to set `Order.payment_status` to `PartiallyRefunded` when `$refundedForOrder > 0` and `$netCollected > 0 && $netCollected < $order->total_minor`. (2) Updated `request()` `catch (QueryException)` to throw `ValidationException` on `refund_submission_key` when `$existing` has mismatched parameters, while still returning `$existing` on matching duplicates and rethrowing unrelated `QueryException`s. |
| `app/Services/PaymentTransactionService.php` | Updated `verify()` to use the same `PartiallyRefunded` logic when recalculating `Order.payment_status` after verifying a payment on an order that already has completed refunds. |
| `resources/views/admin/orders/index.blade.php` | Added distinct `Partially Refunded` violet pill badge and switched fallback `Refunded` badge text to `$order->payment_status->label()`. |
| `resources/views/admin/sales-reports/partials/filters.blade.php` | Replaced `ucfirst($status->value)` with `$status->label()` so `partially_refunded` renders as `Partially Refunded` in the filter dropdown. |
| `resources/views/admin/sales-reports/employee-order.blade.php` | Replaced `ucfirst($sale->payment_status->value)` with `$sale->payment_status->label()`. |
| `tests/Feature/PaymentRefundsTest.php` | Updated partial refund assertion from `Pending` to `PartiallyRefunded`; added `test_multiple_partial_refunds_transition_from_paid_to_partially_refunded_then_refunded` and `test_duplicate_and_mismatched_submission_key_race_returns_validation_error_instead_of_server_error`. |

**Schema Compatibility Note:** `orders.payment_status` was created in `database/migrations/2026_10_29_030100_create_shop_and_order_tables.php:53` as `$table->string('payment_status', 30)->default('pending')->index()` with no database `CHECK` or `ENUM` constraint. `'partially_refunded'` is 18 characters (`<= 30`), so **no new migration was required** and all historical rows remain valid.

---

## 2. Payment Status Consumer Inventory

Inspected all references to `PaymentStatus` and `payment_status` across `app/`, `resources/views/`, `database/`, and `tests/`:
- **Services:** `PaymentRefundService::complete()`, `PaymentTransactionService::verify()`, `SalesReportingService` (`applyFilters()`, `summary()`), `EmployeeSalesDeskService`.
- **Models & Controllers:** `Order` (`$casts['payment_status' => PaymentStatus::class]`), `Admin\DashboardController` (counts `PaymentStatus::Pending` only — `PartiallyRefunded` is excluded from pending-collection review counts), `Admin\SalesReportController` (`Rule::enum(PaymentStatus::class)` automatically accepts `partially_refunded`), `Seller\SellerDashboardController`, `Seller\SellerRequestController`, `OrderRequestController`, `Marketplace\ListingBrowseController`.
- **Views & Mail:** `admin/orders/index.blade.php`, `admin/orders/show.blade.php`, `admin/sales-reports/partials/filters.blade.php`, `admin/sales-reports/employee-order.blade.php`, `emails/orders/order-status-updated.blade.php`, `emails/orders/payment-status-updated.blade.php`, `seller/requests/index.blade.php`, `seller/requests/show.blade.php`, `seller/dashboard.blade.php`.

---

## 3. Partial & Full Refund Behavior

1. **No completed refunds:** Unpaid/partial-payment orders remain `PaymentStatus::Pending` (`Pending Collection`); fully verified orders remain `PaymentStatus::Paid` (`Paid`).
2. **`Requested`, `Approved`, and `Rejected` refunds:** Do **not** alter `Order.payment_status` or `SalesReportingService` net collected revenue.
3. **Partial refund completed (`$refundedForOrder > 0` and `0 < $netCollected < $order->total_minor`):** Sets `Order.payment_status = PaymentStatus::PartiallyRefunded` (`Partially Refunded`).
4. **Multiple partial refunds:** Cumulative completed refunds are summed across all `Refunded` transactions on verified payments for the order. Once `$netCollected === 0`, `Order.payment_status` transitions to `PaymentStatus::Refunded` (`Refunded`).
5. **Reporting & Fulfilment:** `SalesReportingService::summary()` subtracts completed `refunded` amounts from gross verified collections to compute `net_collected_minor`; unrelated `Order.status` fulfilment states are untouched.

---

## 4. Idempotency Race Handling

- **Matching duplicate `submission_key`:** Both the in-transaction pre-check and the `catch (QueryException)` handler in `PaymentRefundService::request()` return the existing `PaymentRefundTransaction` without creating duplicates.
- **Mismatched `submission_key`:** Both the in-transaction pre-check and the `catch (QueryException)` race handler throw `ValidationException::withMessages(['refund_submission_key' => 'This refund form was already used for a different request.'])` (HTTP 422 instead of HTTP 500).
- **Unrelated `QueryException`:** When no matching `submission_key` row exists in the database, `PaymentRefundService::request()` rethrows the original `QueryException` unchanged.

---

## 5. Regression Results

- **PHP Syntax (`php -l`):** Passed on all modified files (`PaymentStatus.php`, `PaymentRefundService.php`, `PaymentTransactionService.php`, `PaymentRefundsTest.php`).
- **Focused Refund Tests (`PaymentRefundsTest`):** `11/11` passed, `138` assertions (`8.96s`).
- **Full PHPUnit Suite:** `479/479` passed, `3,714` assertions, `0` failures, `0` skipped (`62.94s`).
- **PHPStan (`vendor/bin/phpstan analyse --no-progress`):** `0` errors in all refund/payment files; `12` pre-existing baseline errors remain in unrelated files (`FulfilmentService.php`, `PricingService.php`, `SalesReportingService.php`, `2026_11_15_000000_add_business_integrity_guards.php`, `DemoAccountsSeeder.php`, `MarketplaceSeeder.php`, `ShopSeeder.php`).
- **Vite Production Build (`npm run build`):** Passed (`vp build` succeeded in `19.75s`).

---

## 6. Browser Verification (`http://127.0.0.1:8017`, Disposable SQLite)

Verified on a `$100.00` order (`ORD-P22-PARTIAL`) after completing a `$30.00` cash partial refund:
1. **Shop Owner (`owner@pawhaven.test`):**
   - `/admin/orders`: `#ORD-P22-PARTIAL` displayed `Partially Refunded` under `PAYMENT` (not `Pending`).
   - `/admin/orders/1`: Payment Information displayed `Status: Partially Refunded`, `Gross verified USD 100.00`, `Successful refunds USD 30.00`, `Net collected USD 70.00`.
   - `/admin/sales-reports/business`: `Order payment status` filter dropdown included `Partially Refunded`.
2. **Branch Manager (`manager.a@pawhaven.test`):**
   - `/admin/orders`: `#ORD-P22-PARTIAL` displayed `Partially Refunded`.
   - `/admin/sales-reports/branch`: Filter dropdown included `Partially Refunded`, and `Net collected` displayed `USD 70.00`.
3. **Customer (`customer@pawhaven.test`):**
   - `/dashboard`: `#ORD-P22-PARTIAL` displayed `Refund completed · USD 30.00 — completed Dec 06, 2026` and remaining refundable limit `Amount, max USD 70.00`.

---

## 7. Persistent Database & Git Preservation Evidence

| Check | Before Phase 2.2 | After Phase 2.2 |
| :--- | :--- | :--- |
| Persistent SQLite (`database/database.sqlite`) | `integrity=ok`, `migrations=28`, `orders=0`, `refunds=0` | `integrity=ok`, `migrations=28`, `orders=0`, `refunds=0` |
| Git Branch & HEAD | `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c` | `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c` |
| Git Status (`staged / unstaged / untracked`) | `104 / 114 / 50` (`236` total) | `104 / 117 / 50` (`239` total before adding this report; no staged/prior files reset or committed) |

---

## 8. Remaining Limitations

- Live MariaDB 11.4 execution remains **blocked** (MariaDB service was not started or reconfigured per safety rules).
- Persistent `database/database.sqlite` was intentionally not migrated.
