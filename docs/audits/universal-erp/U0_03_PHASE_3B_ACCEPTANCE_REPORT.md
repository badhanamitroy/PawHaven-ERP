# U0-03 — Phase 3B Adoption Coordination Acceptance Report

## 1. Automated Verification Result
- **Suites Executed:** `CoordinatorAdoptionCaseTest`, `CustomerAdoptionInquiryTest`, `CustomerAdoptionFoundationTest`
- **Status:** **PASS** (verified in `task-10944` alongside `ShopSeederTest`: **23 tests, 23 passed, 142 assertions**; isolated Phase 3B: **20 tests, 20 passed, 133 assertions**)

---

## 2. Role & Authorization Matrix (Code-Verified)

| Role | Access Scope | Policy / Controller Enforcement | Status |
|---|---|---|---|
| **Customer 1 (Listing Owner)** | Own `owner_role=customer` adoption listings & `CHANNEL_OWNER` messages only | `AdoptionInquiryPolicy::viewChannel`, `replyChannel`, `requestOwnerWithdrawal` | **PASS** |
| **Customer 2 (Applicant)** | Own inquiries & `CHANNEL_APPLICANT` messages only; can withdraw | `AdoptionInquiryPolicy::viewChannel`, `replyChannel`, `updateStatus` (`Withdrawn`) | **PASS** |
| **Branch Manager** | Cases matching active `BusinessMembership` (`role=manager`, `branch_id=inquiry.branch_id`); can add internal notes, reply/relay channels, recommend outcome | `AdoptionInquiryPolicy::isAssignedBranchManager`, `AdoptionCaseController::index/show` | **PASS** |
| **Central Admin / Shop Owner** | Company-wide cases across all branches; exclusive authority to assign/reassign coordinator & make final `Accepted`/`Declined`/`Closed` decision | `AdoptionInquiryPolicy::isCentralAdmin` (`isShopOwner`), `assignCoordinator`, `decide` | **PASS** |
| **Platform / Secondary Admin** | Excluded from company-wide adoption coordination without active Owner membership | `isShopOwner($user)` check | **PASS** |
| **Employee Seller / Marketplace Seller** | Denied adoption coordination (`403`) | `AdoptionCaseController::index/show` & `AdoptionInquiryPolicy` | **PASS** |

---

## 3. Minimum Safe Browser Acceptance Scope (Disposable DB)
**Execution Status:** **NOT VERIFIED** (no disposable-DB browser server was executed in this session).

To complete Phase 3B browser acceptance safely using a disposable SQLite copy and synthetic accounts (`DemoAccountsSeeder`):
1. **Customer 1 (`/my/adoptions/create` -> `/my/adoptions/{listing}/edit`):** Create an adoption listing assigned to Branch A, submit for moderation, verify public visibility on `/listings/{listing}` only after approval.
2. **Customer 2 (`/listings/{listing}` -> `/my/adoption-inquiries/{inquiry}`):** Submit an adoption inquiry; verify Customer 2 cannot see Customer 1's owner channel or internal notes.
3. **Customer 1 ↔ Customer 2 Direct Messaging Restriction:** On `/my/adoption-inquiries/{inquiry}`, send a reply as Customer 1 (`owner` channel) and verify Customer 2 does not receive it directly; send as Customer 2 (`applicant` channel) and verify Customer 1 does not receive it directly.
4. **Branch Manager (`/admin/adoption-cases` & `/admin/adoption-cases/{inquiry}`):** Log in as Branch A Manager; verify access to Branch A case, add an internal note (`notes.store`), relay message (`relay`), and verify Branch B Manager receives `403` on Branch A case. Verify internal notes never render in customer views.
5. **Central Admin / Shop Owner (`/admin/adoption-cases`):** Verify company-wide access across Branch A & Branch B, test `assignCoordinator` (`assign`), and test final `decide` (`Accepted`/`Declined`).

---

## 4. Adoption Watermark Policy Status
Repository search for `watermark`, `Authorised Adoption`, and `Authorised Pet` returned **0 matches**.
- **Approval Authority:** Missing (no Central Admin watermark-approval action or column exists).
- **Watermark Eligibility & Poster-Name Handling:** Missing (no adoption vs. commercial product/pet watermark text logic exists).
- **Image Processing & Privacy Safeguards:** Missing (no server-side image watermarking pipeline exists; original unwatermarked uploads are served via `ListingImage::url()`).
- **Roadmap Placement Recommendation:** Implement as part of **Phase U1 / Pet Vertical Module Isolation** (not U0 stabilization), gated behind Central Admin authorization and `modules.pet_marketplace`.
