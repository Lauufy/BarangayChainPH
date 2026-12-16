# Development Progress

Last updated: 2026-12-14 (Asia/Singapore)

## Phase status

- Documentation setup: complete.
- Phase 1 — Project Assessment: complete (static, read-only review). No application code, configuration, or database records changed.
- Phase 2 — Audit Logs, Staff Accountability, and UI Improvements: implemented; focused regression checks pass. Migration is not applied to any database.
- Phase 3: pending. Phase 4: complete. Phase 5: in progress; Step 1 is complete and Steps 2–3 remain pending. Phase 6: assessment complete; implementation awaits approval.

## Project assessment

- **Architecture:** Laravel 13 / PHP 8.3+, Blade views, Tailwind CSS 4 and Vite; Chart.js for reports. Livewire is not implemented. Laravel uses PDO PostgreSQL when configured; `config/database.php` defaults to SQLite if `DB_CONNECTION` is unset. Laravel auth is used; no Supabase Auth SDK. Supabase S3-compatible private storage is wrapped by `SupabaseStorage`.
- **Modules:** citizen service requests/permits, identity verification, documents, profile/privacy, notifications, help/tickets; staff/admin permits, identity review, users/permissions, audit logs, reports/exports, document authentication, blockchain ledger/contracts; public contact and permit verification.
- **Relationships:** User has citizen/employee profiles and identity submissions; service request belongs to applicant and processor and has documents, revisions, issued documents, verification logs and an optional ticket; issued document belongs to a request and has one blockchain record and optional replacement link; tickets have messages; audit logs morph to subjects.
- **Reusable UI:** `x-form.input`, `x-form.button`, `x-admin.modal`, `x-admin.table` / `x-tables.*`, `x-feedbacks.toast`, `x-feedbacks.t-confirmation`, `x-loading-indicator`, `x-skeleton.*`, and `x-lazy`. Shared data-loading and form-validation JavaScript exists. Preserve these; inspect exact call sites before changes.
- **Validation/workflows:** Form Requests exist for identity uploads/finalization and report filters; controllers validate remaining operations. Permit submission, review, printing, corrections and reissue use status checks, transactions/row locks, print limits, and after-commit blockchain jobs. Identity verification uses staged private uploads, consent, OCR, review attribution, and evidence cleanup. Rate limits and focused feature tests exist.
- **Errors/loading:** shared form errors, loading buttons/spinners, confirmation dialogs and toast feedback are present. Identity endpoints return friendly validation failures; blockchain failures are logged and presented as status messages; charts have a fallback state. `bootstrap/app.php` only customizes JSON exception negotiation; no project-specific HTML exception renderer was found. Verify production `APP_DEBUG=false` and expected status/error pages before deployment.
- **Accountability:** shared redacting `AuditLogger`, `Auditable` trait/observer, login/logout listeners, and explicit action logging record actor/context. Bulk query updates bypass Eloquent observers; keep explicit audit events for such paths. Permit and identity processors/reviewers have actor/timestamp fields.
- **Reports:** reports use shared validated date filters, charts, CSV/PDF and module exports. App timezone defaults to Asia/Manila and export formatting uses it. Core timestamps are Laravel `timestamp` columns; blockchain recovery currently writes worker `now()` into `recorded_at` when a chain record is found, and new submissions also record worker time rather than the chain event time.
- **Blockchain:** existing Solidity registry stores an opaque document ID, file hash, version/fields hash, issuer and issue/revoke times; no raw personal data is written on-chain. Jobs are unique, retried, locked, verify state before writes, and retain transaction/error metadata. Sepolia is configured as the default network; mainnet writes are gated. Deployment documentation still has TODO placeholders and must not be treated as live deployment evidence.
- **Security:** role/permission middleware, account/identity gates, security headers, rate limits, encrypted sensitive fields/messages and private signed-file access exist. Migration review shows the catch-all migration enables RLS on public tables present at its run time; `permit_revisions` and `data_subject_requests` were created later without visible per-table `Rls::enable` calls, and `supabase/rls.sql` omits them. This is migration evidence only; it does not prove RLS is disabled in the actual database. The runtime RLS checker/catalog was not queried, no live Supabase connection or `.env` secrets were read. Verify actual table RLS flags, policies, grants and production DB role before relying on RLS.
- **Redundancy:** `audit-logs.md` documents the admin page while `audit-logging.md` documents event logging; they are complementary. The legacy `permit_edit_history` table is dropped by its forward migration and `PermitRevision` is the current revision model. Preserve migration history; no safe code removal was established in this read-only pass.

## Prioritized proposals

| Priority | Classification | Proposal / affected files | Estimate |
| --- | --- | --- | --- |
| P1 | MODIFY (conditional) | Verify actual RLS flags, policies, grants and production DB role first. If RLS enablement is absent or migration consistency needs a guard, add per-table enablement for `permit_revisions` and `data_subject_requests`; update `supabase/rls.sql`, their creation migrations, and relevant security tests. Review rollback recreation in `database/migrations/2026_11_30_000000_drop_permit_edit_history_table.php`. | 0.5–1 day plus approved read-only deployment verification |
| P1 | MODIFY | Make blockchain `recorded_at` use the confirmed chain event/block time or remain null when unavailable; inspect recovery and retry semantics. `app/Jobs/RecordPermitOnBlockchain.php`, `app/Services/BlockchainRegistry.php`, `blockchain/scripts/registry-cli.js`, and blockchain job tests. | 0.5–1 day |
| P2 | REUSE | Use existing forms, validation, loading/confirmation, tables, feedback, private storage, audit, export and reporting services for any approved workflow enhancements. No replacement library or duplicate component is warranted. | Per approved feature |
| NO CHANGE | NO CHANGE | Keep the Blade/Tailwind/Laravel-auth architecture, current modules, PostgreSQL-compatible migrations, and existing smart contracts. Do not add Livewire, Supabase Auth/Storage, or dependencies without a demonstrated need and approval. | None |
| N/A | NO CHANGE | No duplicate application implementation or missing core module was established. Do not remove migrations or create replacement modules from this assessment. | None |

## Original requirement review

Effort assumes one developer, excludes approval/deployment waits, and is provisional until scope is approved.

| # | Existing implementation and gap | Classification; relevant files/methods | Database change | Priority / effort |
| --- | --- | --- | --- | --- |
| 1. Audit Logs | Search/filter table, readable labels/change values and export exist. Actor, role, request context and status changes are captured by `AuditLogger`/`AuditableObserver`; no duplicate status event was found in the permit path. `processed_by` is the latest processor, while prior transitions remain in audit logs. Bulk updates bypass observers; audit writes have no general dedupe key. | **REUSE** logger, observer, table and tests. **MODIFY** only if broader event coverage/dedupe is required. `AuditLogController::tableData`, `AuditLogger::write`, `AuditableObserver::updated`, `PermitController::markProcessing/decide`, `resources/views/admin/audit-logs/*`, `tests/Feature/Audit/*`. | None for readability/coverage; optional dedupe schema only if a concrete duplicate source is demonstrated. | P1; 0.5–1 day targeted audit review/fix |
| 2. Searchable custom IDs | `reference_number` is unique (`BRGY-...`); permit numbers use a different `PERMIT-...` format and are unique; document UUID is unique. Permit table offers client-side search, and `PermitIndexSearchTest` confirms server query search is ignored, so search is limited to loaded/page rows. | **REUSE** existing IDs and toolbar. **MODIFY** `PermitsExport::query` / `PermitController::tableData` for complete server-side search over reference/permit IDs; keep existing values. `ServiceApplicationController::store`, `ServiceRequest::generatePermitNumber`, `app/Exports/PermitsExport.php`, `resources/views/admin/permits/partials/table.blade.php`. | Existing uniqueness/indexes suffice unless query plans show a need for another index. | P2; 0.5–1 day |
| 3. Explicit Start Review | `PermitController::show` calls `markProcessing` on GET for eligible staff, changing Pending to Processing and assigning actor/time. No explicit Start Review route/action exists. | **MODIFY** keep `markProcessing` locking logic but call it from an explicit POST action; remove the GET side effect. `routes/web/admin.php`, `PermitController::show/markProcessing`, permit review view, audit/workflow tests. | None; reuse `processed_by`, `processed_at`, audit logs. | P1 accountability; 0.5 day |
| 4. Limited dashboard vs management list | Admin dashboard recent list is limited to five; permit management has a separate paginated table (10/15/25/50). | **REUSE / NO CHANGE** `DashboardDataService::recentPermits`, `DashboardController::recent`, `admin/dashboard/partials/recent.blade.php`, `PermitController::tableData`. | None. | No change; 0 days |
| 5. Registration without online accounts | Registration requires an online account/OTP. Service requests require `user_id`; no anonymous/offline resident registration flow exists. Admin can create a citizen account, which is still an account. | **CREATE / MODIFY** approved resident intake and account-linking workflow; preserve resident/request history. `RegisterController::store`, `UserController::store`, `ServiceApplicationController::store`, `ServiceRequest` model. | Yes: current `service_requests.user_id` is non-nullable; choose nullable applicant linkage or a separate resident/intake entity before implementation. | P1 scope decision; 2–3 days |
| 6. Assisted walk-in applications | Application creation is citizen-authenticated and identity-gated; no staff route or walk-in channel was found. Validation, requirements and private file storage already exist. | **MODIFY** expose a permission-gated assisted intake path reusing `ServiceApplicationController` validation/storage and audit logging; avoid duplicating workflow logic. `routes/web/citizen.php`, `routes/web/admin.php`, `ServiceApplicationController::store`, request notifications. | Likely yes if no-account applicants are in scope; record submitting staff/channel using an existing audit or additive fields. | P1/P2 after requirement decision; 1–2 days for account-linked assistance, 2–3 days with no-account intake |
| 7. In-person identity, OCR, selfie, resubmission, permissions | Online flow captures ID front/back and a camera selfie, queues OCR, supports resubmission and staff review; staff identity permissions are granular. No staff-assisted/in-person enrollment path was found. | **REUSE** OCR, private storage, camera UI, resubmission and permission gates. **MODIFY** intake/review entry for in-person assistance. `IdentityVerificationController::storeId/storeSelfie/storeDocument/resubmit`, `ProcessIdentityOcr`, `IdentityReviewController`, identity views, `config/permissions.php`. | None when tied to an existing citizen; depends on the no-account data model otherwise. | P1; 1–2 days (plus no-account scope) |
| 8. Signing, stamping, physical pickup/release | Permit PDF has signatory lines and a seal/logo graphic; `issued_at`, print counts/limits and version/reissue tracking exist. No actual signature/stamp artifact or physical release actor/time/status was found; print count is not release tracking. | **REUSE / MODIFY** existing `IssuedDocument` issuance and permit PDF; add explicit release capture and staff action. `DocumentIssuer`, `IssuedDocument`, `PermitController`, `resources/views/permits/pdf.blade.php`, admin permit views. | Yes, additive release/signature metadata migration (or separate history only if multiple release events must be retained). Do not overload `issued_at`. | P2; 1–2 days |
| 9. Report filters | Reports have category tabs and validate date range, permit/service type and grouping; status and staff appear as breakdowns, not user-selectable filters. No `staff_id` or status filter is accepted. | **MODIFY** shared filters and propagate to report queries/tabs/exports. `ReportFilters::rules/toFilters`, `ReportFilterRequest`, `ReportService::requestQuery/staffPerformance`, report UI/controller. | None expected; add indexes only if measured query cost warrants. | P2; 0.5–1 day |
| 10. Printable/PDF reports | PDF includes selected date/type, generator/time, summary statistics and tables/trends; it has no chart rendering. Web report uses charts. Date bounds use app timezone (Asia/Manila); DB UTC/timezone semantics are unverified. Generated time is app time; blockchain `recorded_at` accuracy is a separate known issue. | **REUSE / MODIFY** report datasets and PDF template to add printable charts and verify displayed timestamps. `ReportController`, `ReportDataService`, `ReportsExport`, `resources/views/admin/reports/pdf.blade.php`, `resources/js/reports.js`. | None for charts; depends on blockchain timestamp correction for chain-time claims. | P2; 0.5–1 day |
| 11. Shared UX, validation, loading, duplicate prevention, errors | Shared inputs/buttons/modals/tables/toasts, loading JS, confirmation, server validation and friendly workflow feedback exist. Service submission prevents open duplicates with a transaction and `lockForUpdate()->exists()`, but an empty-row lock may not serialize concurrent first submissions on PostgreSQL; no partial unique constraint was found. General HTML error rendering is framework-default; production debug state is unverified. | **REUSE** shared components and validations. **MODIFY** duplicate guard to serialize on a stable parent/atomic key; verify production error configuration. `ServiceApplicationController::store/pendingQuery`, `data-loading.js`, `x-form.button`, `bootstrap/app.php`, security/workflow tests. | None if locking the existing user row; otherwise an appropriate PostgreSQL constraint/index. | P1 integrity; 0.5–1 day |
| 12. Blockchain time and recovery | Jobs are unique/retried, verify existing chain state before resubmitting, preserve signed transactions and recover transaction hashes. `RecordPermitOnBlockchain` writes worker `now()` to `recorded_at` both on a confirmed write and recovered on-chain record; chain contract exposes `issuedAt`. | **MODIFY** return/use confirmed chain event time; leave null if it cannot be verified. Reuse existing retry/reconciliation. `RecordPermitOnBlockchain`, `BlockchainRegistry`, `blockchain/scripts/registry-cli.js`, blockchain job tests. | None; reuse `recorded_at`, do not fabricate history. | P1 data integrity; 0.5–1 day |

### RLS evidence boundary

The migration files show that the catch-all RLS migration only covers tables present when it runs, and that the two later table migrations lack explicit enable calls. This is not proof that RLS is disabled in a deployed database: operators may have enabled it separately, and no live catalog was queried. Before proposing a database change, inspect actual `pg_class.relrowsecurity`, policies/grants, and the connection role using an approved read-only check. Preserve the earlier P1 RLS remediation candidate pending that verification.

## Security verification checkpoint

- **Live Supabase:** Blocked. The authorized Supabase connector returned no connected projects. No live database query was possible; actual RLS flags, policies, grants, exposed schemas, and role attributes remain unverified.
- **Laravel DB role / RLS bypass:** Unverified. Repository config reads the runtime connection from environment settings, but the active production principal and its superuser, `BYPASSRLS`, ownership, and effective grants cannot be established from source. Do not infer policy enforcement from migration files.
- **APP_DEBUG:** `config/app.php` defaults to false, but the local `.env` is `APP_ENV=local` and `APP_DEBUG=true`. This is local configuration only; production `APP_DEBUG` remains unverified.
- **Confirmed vulnerabilities:** None confirmed for live RLS, database grants, or production debug configuration. The two post-catch-all migration omissions remain migration coverage concerns, not proof that deployed RLS is disabled.
- **Minimum fixes:** First obtain authorized read-only production access and inspect `pg_class.relrowsecurity`, `pg_policies`, effective role attributes/grants, and exposed schemas. If exposed tables lack RLS, enable it and define least-privilege policies; if Laravel connects as owner/superuser/`BYPASSRLS`, move it to a least-privilege runtime role or otherwise ensure policies apply. Set production `APP_DEBUG=false`. Make no database or application changes until findings and fixes are approved.
- **Checkpoint changes:** This document only. No application code, migrations, configurations, or database records were changed.

## Verification and pending work

- Focused audit, identity-review, and export suites: **44 passed, 251 assertions**. Pint formatting was applied to changed PHP files; final UI detector result is recorded in Phase 2 below.
- No live Supabase database was accessed or changed. Actual RLS, grants, production Laravel role, and production `APP_DEBUG` remain unverified; preserve the security checkpoint above.
- PHP 8.4.27 and Composer 2.10.2 are available. The original Artisan command listing stalled in this environment; the focused feature test command ran successfully outside the sandbox.
- Next: wait for approval of another phase. RLS verification and Phase 3 custom IDs remain pending. Phase 4 permit workflow is complete. Phase 10 retains advanced reports/charts.

## Phase 1 affected files

- `docs/development-progress.md` only. The assessment read, but did not change, application code, configuration, or database records.

## Phase 2 — Audit Logs and Staff Accountability

- **Completed:** Added the six audit categories, server-side category/filter/sort/pagination, local table-row search, exact role/action/outcome and PHT date/time filters, a compact fixed-width table, updated detail modal, one CSV/PDF download menu, and export metadata. Local search only filters rows on the current page; it does not query the database or affect downloaded records. Audit events now snapshot actor ID/name/type and role, store a timezone-aware UTC occurrence timestamp for new events, and classify event outcomes. Sensitive fields including email and personal names are redacted from old/new values. Existing permit and identity detail pages show the latest 25 audit events through one shared partial.
- **Accountability fixes:** Identity review now locks and saves the pending verification through its existing observer inside a transaction. Privacy erasure now records each affected data-subject request in the same transaction as the bulk status change. Existing append-only model guards and authorization on the audit routes/exports remain in use.
- **Reuse:** `AuditLog`, `AuditLogger`, `AuditableObserver`, `AuditLogsExport`, `ExportService`, `x-tables.*`, `x-admin.modal`, Reports-style tab navigation, existing permit/identity detail views, and existing export authorization.
- **Database:** Added migration `2026_12_03_000001_add_audit_actor_snapshots_and_event_time.php` with nullable actor snapshots/outcome and nullable `occurred_at_utc` (`timestampTz`). It does not backfill historical actor names, outcomes, or timestamps. The migration has not been run; live Supabase data remains untouched.
- **Historical limits:** Legacy actor names are identified as current account names when available; deleted/unknown actors remain unknown. Legacy outcomes and UTC occurrence timestamps remain unknown. Their original `created_at` values are preserved and displayed using the configured application timezone converted to Manila time. New events use the UTC occurrence field.
- **Known limits:** Existing export support is CSV and PDF; no Excel dependency was added. Production RLS and DB-role checks remain unresolved and are not presumed fixed by this phase.
- **UI review:** Impeccable detector on the changed Audit Logs and detail views returned `[]` (no findings).
- **Verification:** `php artisan test tests/Feature/Audit tests/Feature/Admin/IdentityReviewControllerTest.php tests/Feature/Admin/ExportControllerTest.php` — 44 passed, 251 assertions. Pint formatting applied to changed PHP files. No live database tests or writes.
- **UI refinement:** Reused `x-tables.search` for client-side search, made filter controls auto-submit from the filter dropdown with reset inside it, consolidated downloads into one menu, and enabled optional equal-width non-wrapping columns in `x-tables.table`. CSV/PDF export queries ignore local search and continue to apply authorized server-side filters.
- **Refinement verification:** Audit and export suites — 39 passed, 162 assertions; Pint passed; Impeccable detector returned `[]`. Search is limited to rendered rows on the current page; no browser interaction test was run.
- **Files changed:** `app/Exports/AuditLogsExport.php`; `app/Http/Controllers/Admin/AuditLogController.php`, `IdentityReviewController.php`, `PermitController.php`; `app/Models/AuditLog.php`; `app/Services/AuditLogger.php`, `DataErasureService.php`, `ExportService.php`; `config/audit.php`, `config/exports.php`; the new audit migration; `resources/views/admin/audit-logs/index.blade.php`, `admin/audit-logs/partials/table.blade.php`, new `admin/audit-logs/partials/history.blade.php`, `admin/permits/review.blade.php`, `admin/identity-verifications/show.blade.php`, `exports/admin-table-pdf.blade.php`, `components/tables/table.blade.php`; `tests/Feature/Audit/AdminAuditLogTest.php`, `tests/Feature/Admin/ExportControllerTest.php`.
- **Setup note:** The required Laravel Boost installation added the permanent BarangayChain PH instructions to `AGENTS.md` and updated `boost.json`. Its transient changes to existing `CLAUDE.md` and `.claude/skills` were restored.

## Phase 4 — Permit Management Workflow

- **Completed:** Permit detail GETs and refreshes no longer change status. Pending applications now transition only through an explicit, confirmed Start Review action; it assigns the acting reviewer and records the existing `processed_at` timestamp. Admins can reassign an in-progress review to an authorized reviewer without resetting its start time. Approve, reject, and correction requests require Processing and the assigned reviewer or an administrator. All state changes are row-locked and audited through existing `ServiceRequest` observer/audit history. Corrected submissions continue to clear the previous assignment and return to Pending; cancellation and service-specific rules were preserved.
- **Search:** Reused the existing table-local search and added reference and permit IDs to each rendered row's searchable text. Search remains client-side over displayed table rows and does not add server query filtering.
- **Reuse:** `ServiceRequest.processed_by`/`processed_at`, existing status/audit observer and processing-history partial, `PermitController`, `DocumentIssuer`, permit resubmission controller, `x-form.button` loading behavior, native confirmation dialogs, existing table toolbar/search, and existing routes/permissions.
- **Classification:** REUSE existing schema, audit, and UI systems; MODIFY permit show/start/decision/reassignment paths, resubmission guards, permit review view and ID search text; CREATE only the Start Review and admin reassignment route actions; NO CHANGE to database schema, migrations, existing records, live Supabase, cancellation, blockchain records, or service-specific rules; REMOVE automatic state mutation from GET detail.
- **Files affected:** `app/Http/Controllers/Admin/PermitController.php`; `app/Http/Controllers/Shared/PermitResubmissionController.php`; `app/Services/DocumentIssuer.php`; `routes/web/admin.php`; `resources/views/admin/permits/review.blade.php`; `resources/views/admin/permits/partials/table.blade.php`; `tests/Feature/Permit/ProcessingStatusTest.php`; `tests/Feature/Permit/PermitResubmissionTest.php`; `tests/Feature/PermitIndexSearchTest.php`; `tests/Feature/Verification/PermitWorkflowTest.php`; `tests/Feature/Verification/PermitVerificationTest.php`.
- **Database:** No migration or live database operation. Existing assignment and review-start columns were reused. Database feature tests run on in-memory SQLite; tests verify read-only GET behavior, duplicate/stale decisions, reassignment, and the resubmission queue. PostgreSQL `lockForUpdate()` protects simultaneous requests in production, but a true parallel PostgreSQL integration test was not available in this local test setup.
- **Verification:** Four focused permit/issuance suites: 41 passed, 262 assertions. Follow-up resubmission and permit table search suites: 5 passed, 74 assertions (the three resubmission tests overlap the first run); final workflow and search reruns passed 10 tests/50 assertions and 2 tests/23 assertions. Pint passed on changed PHP files; PHP lint and `git diff --check` passed; Impeccable detector returned `[]`. The initial sandbox test launch could not open the existing vendor autoloader; elevated test execution completed successfully. No live database was accessed.
- **Remaining security/environment limits:** Actual production Supabase RLS, database-role privileges, and production `APP_DEBUG` remain unverified as recorded in the security checkpoint. Concurrency locking is covered by the PostgreSQL row-locking implementation, not a concurrent PostgreSQL integration test.

## Phase 5 — Admin Dashboard Recent Permit Requests

- **Step 1 complete:** Filtered `DashboardDataService::recentPermits()` to `pending`, `processing`, and `resubmission_required` using `ServiceRequest` constants. Existing newest-first ordering and five-row limit are unchanged. The actual query is in `DashboardDataService`; `DashboardController` delegates to it.
- **Classification:** MODIFY `app/Services/DashboardDataService.php::recentPermits`; MODIFY its existing `AdminDashboardTest` coverage; REUSE existing `ServiceRequest` status constants and dashboard flow; NO CHANGE to database, Blade, or dashboard controller.
- **Status evidence:** `ServiceRequest` defines `PENDING='pending'`, `PROCESSING='processing'`, and `RESUBMISSION_REQUIRED='resubmission_required'`. The attached/named `resubmission` value is not the model value.
- **Verification:** `php artisan test tests/Feature/Admin/AdminDashboardTest.php` — 8 passed, 33 assertions. Pint check passed. No database records were modified.
- **Pending steps:** Step 2 — reduce the Blade badge `match()` to those three statuses. Step 3 — add the Action column/button after the user specifies its behavior and we confirm the existing route. Stop between steps until the user replies `next`.

## Phase 6 — Resident Management (Assessment)

- **Existing model:** No standalone Resident model/table or resident ID was found. `CitizenProfile` already stores encrypted demographic/address details and has audit logging, but it is one-to-one with a required `user_id` that cascades on account deletion. `User` separately supports email or phone login, both optional in the schema but one required at registration, and always has a password. `UserController::store` also requires an email and password. No no-account resident registration path exists.
- **Current history/status:** `ServiceRequest` and `IdentityVerification` each require `user_id` with cascade-on-delete; neither has a resident/profile foreign key. `ServiceRequest` has a user relationship but `CitizenProfile` has no request-history relation. `User::identityStatus()` reads the latest account-owned `IdentityVerification`; a profile without a linked account cannot use that status flow. `IdentityVerification.id_number_hash` is indexed but no application code populating it or resident duplicate check was found.
- **Duplicates and authorization:** Unique user email/phone constraints and OTP duplicate validation protect account registration. `ServiceApplicationController::pendingQuery()` blocks an open request per user/service, but it is not resident-level duplicate detection; its empty-result row lock is not a reliable PostgreSQL serialization key. No fuzzy-name merge exists. Admin user routes reuse `users.view/add/update`; citizen profile edits require the signed-in user's verified account; identity decisions use `identity.review`. New resident actions need an explicit permission gate and the existing AuditLogger/Auditable history.
- **Privacy/retention risk:** `DataErasureService` removes identity-verification rows and `CitizenProfile` while retaining qualifying issued permit records; `UserController::destroy` explicitly deletes profiles and relies on related-record checks. Making the profile independent changes that behavior. Define what personal fields to anonymize and which permit/identity references must remain before changing deletion or erasure semantics.
- **Recommended design/classification:** **REUSE** `CitizenProfile` as the resident record rather than creating a parallel `residents` table; reuse its encrypted casts, timestamps, `Auditable` trait, existing `ServiceRequest`/`IdentityVerification` records, and shared admin table/form/feedback components. **MODIFY** `CitizenProfile.user_id` to nullable unique with safe account unlink behavior; add a unique generated resident ID, optional resident contact fields, and resident links from service and identity records; add resident profile/history relationships and display the authoritative linked identity status. **CREATE** a permission-gated staff resident-management controller/routes/views because no resident management screen exists. **NO CHANGE** existing login credentials, IDs/references, records, smart contracts, or automatic name-based merges. No new table/model is recommended at this assessment stage.
- **Candidate files/methods:** New `app/Http/Controllers/Admin/ResidentController.php` and `resources/views/admin/residents/*`; modify `app/Models/CitizenProfile.php` (`user`, new request/verification relations and resident ID), `app/Models/ServiceRequest.php` and `IdentityVerification.php` (profile relationships), `app/Models/User.php` (`citizenProfile`, identity status), `app/Http/Controllers/Admin/UserController.php` (account-link/delete safety), `app/Http/Controllers/Admin/IdentityReviewController.php` (resident attribution), `app/Services/DataErasureService.php` (retention/anonymization), `routes/web/admin.php`, `config/permissions.php`, and a new forward migration. If accountless service/identity intake is approved, also modify `ServiceApplicationController::store/pendingQuery`, `IdentityVerificationController`, ticket/notification callers and resident-facing admin views. Add focused resident CRUD, dedupe, linking, history, and authorization tests; extend `tests/Feature/Admin/UserControllerTest.php`, `tests/Feature/Citizen/ProfileControllerTest.php`, `tests/Feature/Auth/OtpAuthenticationTest.php`, and relevant privacy/identity suites.
- **Account linking:** Keep one account per resident using the existing unique link constraint. Link only through a separately authorized, audited process with identity proof, transaction locking, and a uniqueness check. Never link by similar name alone or create placeholder credentials.
- **Migration/backfill proposal:** Use a new additive Laravel migration against PostgreSQL; do not rewrite historical migrations or run it on live Supabase here. Add resident ID and nullable relationship columns first, retaining legacy `user_id`. Backfill profile IDs from exact existing `user_id` foreign-key matches in bounded batches; preserve existing `created_at`/`updated_at`, leave historical `registered_by` unknown, and do not invent registration dates or profiles for unmatched rows. Backfill service/identity links by the same exact FK mapping; emit a preflight count and stop deployment if unmapped records need resolution. Add/validate unique ID and optional-account constraints only after backfill checks. Keep rollback non-destructive once resident data exists. If new no-account permit/identity submissions are in scope, make their existing `user_id` nullable only after all dependent controllers, notifications, ticket logic, views, exports, and retention flows are updated.
- **RLS boundary:** `supabase/rls.sql` contains policies for `citizen_profiles`, but deployed RLS, policies/grants, and the Laravel connection role remain unverified per the existing security checkpoint. Do not assume the SQL file matches live configuration; inspect actual catalogs read-only before any deployment and update policies for the resident access model.
- **Scope decision:** Approved Phase 6 registers no-account residents and displays linked history/status. New staff-assisted walk-in service applications and in-person identity evidence remain outside this phase; existing authenticated submission flows are preserved.
- **Estimate:** 2–3 developer days for resident registration/search/update, ID, account linking, linked application history/status, authorization and tests. Add roughly 2–3 days if staff-assisted no-account service/identity intake is included.
- **Verification:** Read-only code/test review confirmed account-only registration, optional email-or-phone account modes, account profile authorization, and the permit identity gate. Focused existing suites (`OtpAuthenticationTest`, admin `UserControllerTest`, citizen `ProfileControllerTest`, `PermitIdentityGateTest`) passed: 75 tests, 539 assertions. Tests used in-memory SQLite; no live Supabase or database records were accessed.
- **Assessment changes:** This section records the read-only baseline before implementation. Implementation results follow.

### Phase 6 implementation

- **Completed:** Reused `CitizenProfile` as the resident registry. Staff with explicit `residents.view/add/update` permissions can register accountless residents, search by name or generated `RES-` ID, review a profile and linked service history, see linked identity status, and update resident details. Exact name + birth date + barangay matches are blocked for staff review; profiles are never automatically merged. Linked account profiles retain one-to-one uniqueness; account deletion unlinks and preserves the profile. Privacy erasure removes identity evidence and scrubs resident PII while retaining the pseudonymous profile and official application links.
- **Reuse / changes:** **REUSE** `CitizenProfile`, `Auditable`, existing account/profile relationships, service and identity models/workflows, `x-form.input`, `x-form.button` loading behavior, admin layout/navigation, and existing server feedback. **MODIFY** profile relationships, account profile creation/update/deletion, identity review attribution, service/identity submissions, permission catalog, navigation, and erasure retention. **CREATE** only the resident controller, two Blade screens, focused tests, and one additive migration. No new model/table/package or blockchain field.
- **Database migration:** `2026_12_03_000002_extend_citizen_profiles_for_resident_registry.php` adds a unique resident number, nullable name/contact and registrar fields, and nullable profile links on requests and identity verifications. It backfills existing resident names and relationships from exact `user_id` matches in batches without rewriting historical timestamps. A preflight stops if existing requests/verifications lack a profile match. PostgreSQL changes the existing profile account FK to nullable / `ON DELETE SET NULL`; the SQLite test adapter preserves the old FK action while exercising nullable profile links. `down()` refuses destructive rollback. Migration was exercised only through test `RefreshDatabase`; it has not been applied to local or live Supabase data.
- **Files affected:** `app/Http/Controllers/Admin/ResidentController.php`; `app/Http/Controllers/Admin/UserController.php`; `app/Http/Controllers/Admin/IdentityReviewController.php`; `app/Http/Controllers/Auth/OtpController.php`; `app/Http/Controllers/Citizen/IdentityVerificationController.php`; `app/Http/Controllers/Citizen/ServiceApplicationController.php`; `app/Models/CitizenProfile.php`, `IdentityVerification.php`, `ServiceRequest.php`; `app/Services/DataErasureService.php`; `config/permissions.php`; `routes/web/admin.php`; `resources/views/layouts/admin.blade.php`; `resources/views/admin/residents/index.blade.php`, `show.blade.php`; the new resident migration; `tests/Feature/Admin/ResidentControllerTest.php`; and `tests/Feature/Citizen/IdentityVerificationStorageTest.php`.
- **Verification:** Resident, identity-review, and erasure suites: **15 passed, 160 assertions**. Citizen identity draft/photo/storage suites: **24 passed, 253 assertions**. Account/profile/permit-gate regression suites: **75 passed, 539 assertions**. Pint passed; PHP lint passed for all changed PHP files; `git diff --check` passed. Tests use in-memory SQLite; PostgreSQL runtime migration/locking and concurrent production behavior were not integration-tested. No live database was accessed or changed.
- **Pending / risks:** The secure account-linking operation is reserved for a separate identity-proofed, authorized, audited workflow; this phase only establishes the nullable unique account link. Assisted no-account permit intake is implemented in Phase 7; staff-assisted identity OCR/selfie intake remains outside that phase. Actual Supabase RLS policies/grants and the Laravel runtime DB role are still unverified from the earlier checkpoint; obtain authorized read-only verification before deployment. Confirm that no unmatched historical rows exist before applying the resident migration.

## Phase 7 — Assisted Walk-in Applications

- **Status:** Implemented. Authorized staff can search the resident registry, register a resident when permitted, choose a service, complete the existing dynamic application wizard, review requirements, record the in-person ID check and resident confirmation, choose the permit expiry, and submit. Walk-in permits are issued directly without the standard review step; staff print the official PDF from the permit record after blockchain confirmation. Residents without accounts receive no fake credentials or account-owned ticket.
- **Workflow reuse:** Walk-in and online applications share `ServiceApplicationController` validation/details resolution, service config, private uploads, `ServiceRequest`, and the existing PDF, blockchain, and audit paths. `PermitApprovalService` shares document issuance and blockchain recording between standard approvals and direct walk-in issuance. Duplicate submissions remain idempotent. Staff-assisted corrections reuse `PermitRevision` validation and private document replacement. Physical release is recorded against the active issued document only after its blockchain issuance state is confirmed; a locked transaction prevents duplicate release records.
- **Actor and time data:** Applications keep `created_at` as submission time and store channel, submitter, ID-check method/actor/time, and resident consent method/actor/time. Release stores method, staff actor, and server timestamp. Existing records receive the `online` default; no historical actor or release data is fabricated. Accountless requests keep `user_id` null and do not create tickets.
- **Permissions and security:** Direct issuance uses the existing admin-side `permits.review` and `permits.walk-in` gates. A submitting staff member can print their own walk-in permit without the general `permits.print` permission; admins can print walk-in permits. Printing still requires a recorded blockchain confirmation and retains document hash/QR checks. Walk-in insertion policy source was added to `supabase/rls.sql`; this is migration/source evidence only, not verification that deployed RLS is enabled or that Laravel's database role is subject to it. No live database was accessed or changed.
- **Files affected:** `app/Http/Controllers/Admin/PermitController.php`, `app/Http/Controllers/Citizen/ServiceApplicationController.php`, `ServiceRequestController.php`, `app/Services/PermitApprovalService.php`, `app/Support/PermitExpiry.php`, `config/permissions.php`, `routes/web/admin.php`, admin permit and shared citizen service-request views, and `tests/Feature/Admin/WalkInApplicationTest.php`.
- **Database:** Additive PostgreSQL migration makes `service_requests.user_id` nullable and adds walk-in attribution/confirmation fields plus issued-document release fields. Migration uses existing `created_at`; it has run only through test `RefreshDatabase`, not local/live Supabase. Its rollback refuses to discard walk-in or release records.
- **Verification:** Walk-in, accountless approval, blockchain dispatch and release tests **6 passed, 54 assertions**; resident registry regression **5 passed, 32 assertions**; permit resubmission regression **3 passed, 51 assertions**; online submission rate-limit/duplicate regression **5 passed, 93 assertions**. Focused regression suites use SQLite; PostgreSQL advisory/row-lock behavior was not integration-tested. Pint passed; PHP lint passed for changed PHP files; `git diff --check` passed.
- **Known limits:** Staff walk-in identity review records an in-person verification method on the application; it does not run the account-bound OCR/selfie identity flow or change the resident's global identity status. Secure future account linking remains separate. Blockchain `recorded_at` accuracy remains unresolved as documented in the security/blockchain assessment; release is gated on the existing confirmation state and does not correct chain-time semantics. Phase 5 steps 2/3 remain pending; no later phase started.

## Phase 8 — Unified Citizen & Roles

- **Status:** Implemented. The existing Users & Roles and Resident Registry navigation now opens one Citizen & Roles module with Accounts & Roles and Resident Registry tabs. Selecting Citizen in the shared create modal switches to accountless resident registration and reveals resident profile inputs; Staff/Admin retain account credentials and employment fields. Citizen login accounts remain available through public sign-up.
- **Reuse / changes:** **REUSE** `CitizenProfile`, the existing resident registration endpoint, permissions, account creation flow, and shared form/loading controls. **MODIFY** `UserController` to restrict admin account creation to Staff/Admin, resident registration to accept the integrated profile fields and return through the existing registry, and module views/navigation. **CREATE** one shared module-tabs partial and focused regression tests. No redundant resident table/entity or new dependency.
- **Files affected:** `app/Http/Controllers/Admin/UserController.php`, `app/Http/Controllers/Admin/ResidentController.php`, `resources/views/admin/users/create-user.blade.php`, `resources/views/admin/users/index.blade.php`, `resources/views/admin/users/partials/module-tabs.blade.php`, `resources/views/admin/residents/index.blade.php`, `resources/views/layouts/admin.blade.php`, `tests/Feature/Admin/UserControllerTest.php`, and `tests/Feature/Admin/ResidentControllerTest.php`.
- **Database:** No schema/migration changes and no database records modified. Existing resident/profile relationships and duplicate checks are reused.
- **Verification:** The focused resident suite passed **7 tests / 51 assertions** and user suite **17 tests / 82 assertions** during implementation. Changed PHP files pass lint; Pint passed; `git diff --check` passed. The UI detector found only existing layout-transition warnings at lines 43 and 53 of the shared admin layout. A later PHPUnit rerun could not open its bootstrap script (`vendor/autoload.php` exists and a direct PHP include succeeds, but PHPUnit reports it cannot open it). No live database was accessed.
- **Pending / risks:** Resolve the local PHPUnit bootstrap issue and rerun the focused suites. Confirm the role switch and resident-only modal visually when the test/browser environment is available. Existing public citizen self-registration is unchanged by the admin-account role restriction.

## Phase 9 — Combined Citizen & Roles Directory

- **Status:** Implemented. Replaced the separate module navigation with **All | Citizen | Employee** table tabs. The directory uses the agreed columns: **ID | Account / Name | Role | Contact | Account Status / Identity Status | Date Created / Registered | Actions**. Citizen/resident rows show the resident number, employee rows show the employee ID, and the internal user ID is not displayed. Search is restricted to row ID and name. Linked citizen profiles stay on their account row; accountless residents appear once. The Employee tab shows staff; Admin accounts remain under All. Column widths are explicitly balanced (12% ID, 18% name, 10% role, 14% contact, 18% status, 14% date, 14% actions) so long IDs do not take excess space. Each row now has one shared View action that opens the account/resident details modal; resident details are included when linked, with an authorized link to application history and full profile. Row actions reuse `x-tables.action`. The existing header action is the single registration entry point for account managers; the old Registry route forwards them to the Citizen tab with a `View|RedirectResponse` return type. Resident-only access and walk-in registration remain available.
- **Reuse / changes:** **REUSE** existing `User`/`CitizenProfile` models, role/resident permissions, paginators, table toolbar/table/user-cell/actions, account modals, and resident profile view. **MODIFY** account directory query/pagination and resident route/view to use the common row layout; extend the table toolbar with optional tab-page resets. **CREATE** `admin/users/partials/directory-table.blade.php`. **REMOVE** obsolete Accounts & Roles / Resident Registry tabs partial. No unrelated account workflow changes.
- **Files affected:** `app/Http/Controllers/Admin/UserController.php`, `app/Http/Controllers/Admin/ResidentController.php`, `resources/views/admin/users/index.blade.php`, `view-user.blade.php`, `row-actions.blade.php`, `resources/views/admin/users/partials/table.blade.php`, new `directory-table.blade.php`, `resources/views/admin/residents/index.blade.php`, `resources/views/components/tables/toolbar.blade.php`, `table.blade.php`, `row.blade.php`, `search.blade.php`, removed `resources/views/admin/users/partials/module-tabs.blade.php`, and focused User/Resident feature tests.
- **Database:** No schema, migration, or record changes. The combined query unions accounts with only profiles whose `user_id` is null, avoiding duplicate rows for linked residents. Profiles are included only for users authorized with `residents.view`.
- **Verification:** PHP lint, direct Blade compilation for the changed views, route listing, and `git diff --check` passed. Impeccable UI detector returned no findings. PHPUnit could not start because it reports `vendor/autoload.php` cannot be opened although PHP can include it directly. Pint could not write its temporary file, including when directed to workspace storage. No project Playwright package or running local app was available for rendered visual review. Feature tests and Pint remain unverified for this phase. No database was accessed.
- **Pending / risks:** Rerun User/Resident tests and Pint when local PHP temp-file/bootstrap access is resolved. Browser visual review remains pending.

## Admin table redesign — Users

- The Citizen & Roles table now uses six columns, with the visible ID below the name and phone and email grouped together. The role label is Citizen for both linked and accountless records. The status cell shows account status or the existing account availability fallback. It uses full rows on desktop, horizontal table scrolling on tablet, and stacked cards on phones. The All, Citizen, and Employee tabs retain their existing styling, counts, and role scopes.
- Search filters the rendered page by name or ID on every keystroke. `UserController::tableData()` applies account status and the selected Manila creation date before pagination. Clearing the calendar shows all dates in the default newest-first order. Tab and per-page links carry the database filters. The existing Users routes, authorization checks, modal data, and schema are reused.
- `resources/views/admin/users/partials/directory-table.blade.php` and `table.blade.php` opt in to the updated `x-tables` toolbar, search, filter, table, row, user-cell, card, and pager. The existing badges and action controls are reused. Styles and dropdown submission handling live in `resources/css/app.css`, `resources/css/mobile-tables.css`, and `resources/js/global/table-details.js`.
- `tests/Feature/Admin/UserControllerTest.php` covers cross-page status and date filtering, Manila date boundaries when timestamps are stored in UTC, accountless citizen dates, filter retention, and client-side search markup. The isolated SQLite suites cover Users, account status, the Resident Registry, the admin ticket inbox, and shared citizen pages.
- Verification passed with **46 feature tests and 311 assertions**. The production frontend build, Pint check for the changed PHP files, and `git diff --check` also passed.
- Headless Chrome checks used synthetic account and resident records. They covered the desktop and tablet toolbar, phone cards in light and dark mode, keyboard focus, dropdown submission, and the existing View dialog.
- The text brief guided the layout because the two reference images were unavailable. Other admin tables remain pending separate approval.
- The All, Citizen, and Employee tabs use layers, person, and briefcase icons through the shared toolbar's existing icon support.

## Permit management header alignment

- **Completed:** Moved the New Walk-in Application link into the shared `x-admin.page-header` slot in `resources/views/admin/permits/index.blade.php`. It sits beside the title and description on desktop and stacks below them on phones.
- **Reuse:** The existing `permits.walk-in` permission, route, and button styles. No database changes.
- **Verification:** Headless Chrome confirmed the header layout at 1440 px and 390 px. Blade rendering confirmed the link appears for an administrator and is hidden for staff without the permission. The permit index and walk-in feature suites passed (8 tests, 77 assertions). The production frontend build and layout detector passed.

## Walk-in resident picker layout

- **Completed:** `resources/views/admin/permits/walk-in/index.blade.php` uses the Digital Identity Verification page's shared table card, toolbar, rows, resident cells, badges, actions, and pagination. The search field, Search button, and Register Resident button are 40 px tall. Phone cards retain the resident ID and Select resident action.
- **Reuse:** `resources/views/components/tables/search.blade.php` accepts a named input for opt-in server-side search. The walk-in picker keeps the existing name and ID query, pagination, permissions, and routes. No migrations or database changes.
- **Verification:** `tests/Feature/Admin/WalkInApplicationTest.php` covers registry-wide search, filtered pagination, the empty state, and registration permissions. It passed alongside the identity and permit index suites (14 tests, 190 assertions on in-memory SQLite). The production build, Pint, layout detector, and `git diff --check` passed. Headless Chrome verified control alignment, resident IDs and actions, and table fit at 320, 390, 650, 746, and 1440 px using synthetic records.
- **Header placement follow-up:** Moved Register Resident from the table toolbar into the shared page header beside the title and subtitle on desktop and below them on phones. The search controls remain in the table toolbar. Headless Chrome confirmed the placement and 40 px control heights, and the walk-in suite passed (7 tests, 71 assertions).
- **Resident action follow-up:** Added a right-arrow icon to `resources/views/components/tables/action.blade.php` and used it for the walk-in picker at 640 px and wider. On phones, the same action shows only Select resident and fills the card’s content width. Chrome verified the breakpoint, keyboard focus, and service link. The walk-in and identity suites passed (12 tests, 167 assertions), along with the production build and layout detector.

## Register Resident from the walk-in picker

- **Completed:** Register Resident on `resources/views/admin/permits/walk-in/index.blade.php` opens Citizen & Roles with the existing registration modal visible and Citizen selected when staff have both relevant permissions. New Walk-in Application opens the resident picker, where staff with resident-only registration access can still reach their registration form.
- **Reuse:** `UserController::index` authorizes the modal state. `resources/views/admin/users/create-user.blade.php` offers a link back to the picker and carries the walk-in context through the existing resident form. `ResidentController::store` continues to service selection after registration for staff with walk-in permission. No database or route changes.
- **Verification:** The walk-in, resident, permit index, and targeted create-modal suites passed (20 tests, 195 assertions). They covered the two links, permission fallback, retaining input after validation, and continuation to service selection. Chrome verified that the modal opens with Citizen selected and receives focus at desktop and phone widths. The production build, Pint, and layout detector passed.

## Walk-in live search and selection icon

- **Completed:** Removed the separate Search button from the walk-in toolbar. The shared search field queries the full registry after a short pause in typing. It displays a loading state, keeps keyboard focus, and accepts Enter through the existing GET form. Select resident uses a person-with-check icon on desktop and remains a full-width text button on phones.
- **Reuse:** The walk-in Blade view uses the shared search, card, action, and loading components. The opt-in behavior in `resources/js/global/table-details.js` refreshes the existing server-rendered table and pagination. No database or route changes.
- **Verification:** The walk-in, identity, and permit index suites passed (16 tests, 232 assertions). Chrome verified typing, loading, focus, stale response handling, clearing and recovery, and both responsive action styles using synthetic results. The production build and layout detector passed.

## Shorter resident IDs

- **Completed:** The shared `CitizenProfile` creation hook issues `CTZ-YYYY-NN-LLLL` for new profiles. It uses the profile’s creation year in Asia/Manila, starts the counter at `01` each year, expands to three or more digits as needed, and generates four random uppercase letters. Staff registration, walk-ins, and citizen signup share the generator. Legacy `RES-…` IDs remain valid and searchable by fragments.
- **Database:** `2026_12_09_000001_create_resident_number_counters_table.php` adds a year-keyed counter with atomic allocation. PostgreSQL enables RLS for the counter and revokes access from the public API roles. The existing unique `resident_number` constraint continues to protect full IDs. The migration refuses rollback once any numbers have been allocated. The hosted migration is pending.
- **Verification:** Resident, walk-in, signup, and identity storage suites passed (79 tests, 643 assertions in SQLite), covering the Manila year rollover, number `100`, and legacy ID search. A separate concurrent SQLite check allocated 100 distinct year-number pairs. Pint, PHP lint, and `git diff --check` passed. PostgreSQL runtime verification remains pending because an isolated PostgreSQL instance was unavailable.

## Consistent table status badges

- **Completed:** Added a status style to `resources/views/components/tables/badge.blade.php` and used it across 14 admin and citizen table views. It renders a rounded pill with a decorative colored dot and visible status text. The existing component continues to serve role and network labels. The change is limited to Blade and requires no database work.
- **Verification:** The production build and design detector passed. Chrome verified light and dark mode at desktop and phone widths, including long labels and a minimum text contrast of 4.85:1. The targeted suites passed 74 of 75 tests. The permit-detail processing-history assertion expecting `Status Changed` failed in `AdminAuditLogTest`; that view and its audit labels were outside this phase.

## Walk-in barangay service cards

- **Completed:** Updated `resources/views/admin/permits/walk-in/services.blade.php` to follow the public service cards’ numbered layout, badges, dividers, and arrow links. The grid uses the available content width to switch between one, two, and three columns. The existing admin theme toggle updates the card surface, borders, text, and focus indicator.
- **Reuse:** The service catalog, resident profile checks, and Start application routes continue to drive all five cards. The cards use walk-in descriptions. No database changes.
- **Verification:** The walk-in and permit index suites passed (11 tests, 137 assertions on in-memory SQLite). The production frontend build and design detector passed. Chrome used synthetic resident data to confirm both themes at 320, 390, 900, and 1440 px, along with theme persistence, keyboard focus, and the incomplete profile warning. Measured card text contrast was at least 7.24:1.

## Citizen account exports

- **Completed.** The Citizen & Roles header opens an admin-only dialog for PDF and Excel (.xlsx). Admins can download all citizen accounts or accounts created on one Philippine calendar date. Both formats use the same six columns and account scope. The directory’s selected date prefills the export date when present.
- **Files and reuse.** `admin/users/index.blade.php` and `admin/users/partials/export-citizens.blade.php` use the shared admin modal, inputs, buttons, confirmation, and loading controls. `resources/js/global/citizen-export.js` handles downloads and feedback. `ExportController::show`, `config/exports.php`, and `ExportService::download` use the existing export route and audit logger. `CitizensExport` reuses the citizen tab’s account query. PDF uses `exports/admin-table-pdf.blade.php`. `CitizenWorkbook` writes a native workbook using PHP ZipArchive and XMLWriter.
- **Database.** This phase requires no migrations or live data changes. The existing audit log captures the requesting admin, format, selection, outcome, and timestamp. Large PDF exports prompt the admin to select Excel or choose a creation date. The workbook preserves leading zeros and treats formula-like values as text.
- **Verification.** `ExportControllerTest.php` passed 21 tests and 115 assertions on isolated SQLite. Chrome verified desktop and phone layouts, focus, cancellation, date validation and retry, and all four format and scope combinations. Independent readers opened the downloaded PDFs and workbooks and confirmed matching selections. PDF rendering, the production build, the layout detector, Pint, PHP lint, and `git diff --check` passed. The nearby directory and audit suites had three failing assertions covering two directory markup expectations and the permit history label documented above.

## Permit review submission date

- **Completed.** `resources/views/admin/permits/review.blade.php` displays the submitted date and time after the application reference in the review header. The header reuses the date already formatted by `PermitController::show`. No database changes.
- **Verification.** The header rendered the reference followed by the submitted date and time, including a UTC timestamp that fell on the next day in Asia/Manila. Five targeted page tests passed (50 assertions on in-memory SQLite). The broader run completed 22 tests, with two failures and one error on approval tests. PDF image readability triggered the error.

## Standalone phase — Link an On-Site Resident Record to an Online Account

- **Completed.** Citizens can request a link from Account & Identity using their existing Resident ID. Staff compare the account’s approved online identity with the on-site record and record a decision. The citizen sees the pending stage, approval, or a rejection reason with a next step. Pending requests keep resident details, walk-in applications, and issued documents private.
- **Permissions and ownership.** Staff need `residents.view` and `identity.review` for the queue and comparison, plus `identity.approve` or `identity.reject` for the respective action. Approved links reuse the unique `citizen_profiles.user_id` relationship. Approval locks and rechecks the account, request, verification, and profiles, then records the link and audit decision together. The original profile keeps its Resident ID and timestamps. Signup profiles with only verification data are superseded and retained for verification history. Profiles with independent records or conflicting edits stay in staff review.
- **Portal and records.** The existing dashboard, Applications, and Documents pages include eligible accountless walk-ins through the approved profile link. Original application ownership fields, references, submission and release metadata, and blockchain identifiers are preserved. PDF downloads use the existing integrity, availability, print-limit, and blockchain-confirmation checks. Existing assisted intake, physical pickup, applicant ticket ownership, and in-person identity verification workflows retain their roles.
- **Files and reuse.** Added `ResidentLinkRequest`, `ResidentLinkService`, the citizen and staff link controllers, two staff views under `admin/residents/links`, and `ResidentAccountLinkingTest`. Updated the citizen and admin routes, account/profile and resident directory controllers and views, `IdentityReviewController`, `ServiceApplicationController`, `DashboardController`, `ServiceRequestController`, their affected models, the audit observer, and `DataErasureService`. Reused the Laravel account and identity flows, audit logger, existing staff permissions, Blade form and feedback components, and PDF release checks.
- **Database.** `2026_12_09_113005_create_resident_link_requests_table.php` adds request, reviewer, decision and timestamp records, an encrypted approved identity snapshot, and a superseded profile reference. Partial unique indexes prevent duplicate pending requests for an account and multiple approvals for a resident. RLS and restricted grants keep the link request table server-only in PostgreSQL. `supabase/rls.sql` mirrors that rule. The migration was exercised only on isolated SQLite.
- **Verification.** The account linking suite passed 6 tests and 145 assertions. A two-process SQLite check synchronized competing approvals for the same resident and confirmed one approval, one blocked claim, and preservation of the competing signup profile. The broader run passed 122 of 125 tests, with 1,096 assertions. The three failing test cases also failed on the original checkout, covering two citizen directory assertions and PDF image readability. The frontend build, Pint, PHP lint, and `git diff --check` passed.
- **Known limits.** Older identity verifications can support linking when the original profile and account values predate staff approval and their relationship can be established. Other legacy verifications need staff follow-up. This phase includes no merge or transfer of conflicting profiles. The Docker PostgreSQL engine was unavailable, so PostgreSQL locking and deployed Supabase grants and RLS remain unverified. No live Supabase database was accessed or changed.
- **Header follow-up.** Both Citizen & Roles headers use the same blue action-button style for Resident Link Requests as the resident creation action. The two headers share one Blade partial. The resident and account-linking suites passed 15 tests and 208 assertions, and the frontend build and design detector passed.

## Resident sign-in details — Step 1, in-person verification

- **Completed.** Staff with `residents.view` and `residents.verify-in-person` see Take Resident Photo after registering a resident in Citizen & Roles. They can reopen it from resident details. Staff with registration access can complete registration without the verification permission. Permit Management registration still returns to service selection.
- **Verification and reuse.** The shared admin modal, form feedback, loading buttons, private photo storage, `CitizenProfile`, `IdentityVerification`, and audit observer support the check. Staff confirm original-ID inspection, name and birth date, and photo consent before submitting. The server writes a Verified record immediately, recording the reviewer, server timestamps, and the existing encrypted identity snapshot. The check captures a photo and leaves ID type, ID files, and OCR fields empty. A profile lock and a version tied to the confirmed details and last check prevent duplicate and stale submissions. A fresh retake records a new check.
- **Files.** Updated `ResidentController`, `UserController`, `IdentityReviewController`, `IdentityVerificationsExport`, `CitizenProfile`, `IdentityVerification`, `routes/web/admin.php`, `config/permissions.php`, and `supabase/rls.sql`. Updated the Users, Resident Registry, and Identity Verification views. Added the shared `admin/residents/partials/take-photo.blade.php` view and `resources/js/global/resident-photo.js`. Extended `tests/Feature/Admin/ResidentControllerTest.php`.
- **Database.** `2026_12_09_120000_support_in_person_identity_verifications.php` adds the verification method and profile lookup index, and allows account and ID type to be null for the new accountless records. The PostgreSQL migration retains the legacy field requirements and restricts in-person writes from Supabase API roles. Live Supabase was untouched.
- **Results.** The resident, walk-in, identity review, citizen identity storage, and approved-link suites passed **36 tests, 506 assertions** on isolated SQLite. The suites covered immediate verification, staff attribution, incomplete and unauthorized requests, duplicate rejection, retakes, and the existing walk-in continuation. PHPUnit required an elevated local launch to read its bootstrap file. Pint, PHP lint, the frontend build, and `git diff --check` passed. Headless Chrome with a simulated camera passed modal fit, focus, missing-photo feedback, capture, retake, and reopen at 320, 390, and 1440 px. The design detector reported the pre-existing hidden avatar placeholder in the Users View popup.
- **Pending.** Test the migration, RLS policy, and simultaneous submissions on an isolated PostgreSQL instance. Verify the camera on staff hardware. Step 2 awaits `done` or `next`. Credential issuance will need to compare the confirmed name and birth date snapshot with the current profile before creating an account.
- **Face Scan follow-up.** The staff photo modal and citizen identity step share `components/identity/face-camera.blade.php` and `resources/js/identity/face-camera.js`. The staff camera opens after photo consent and uses the circular guide, positioning prompts, centered square crop, and Retake action. The existing detector can fall back to manual framing if it is unavailable. Headless Chrome used a simulated camera and detector to verify consent, capture, square crop, retake, permission retry, and offline fallback at 320, 390, and 1440 px, plus capture through the citizen Face Scan component. The resident and citizen identity suites passed **35 tests, 372 assertions**. The frontend build, design detector, and `git diff --check` passed. Live detector assets and staff cameras remain unverified.
- **Registration redirect follow-up.** Reproduced the missing photo modal by running the existing admin background poll between registration and its redirect. The poll consumed the one-request session flag. The registration redirect now identifies the new resident in the destination URL, and the directory applies the existing verification permission and profile eligibility checks before rendering the open modal. The photo script clears the URL parameter after initialization. The resident and walk-in suites passed **21 tests, 243 assertions**, including the interleaved poll, the resident-only registry, registration without verification permission, and the Permit Management service-selection return for staff who can verify. The frontend build, Pint, PHP lint, and `git diff --check` passed.
- **Hosted verification follow-up.** The local log showed PostgreSQL rejecting accountless inserts under `identity_verification_channel_owner`. A read-only catalog check of the configured `BrgyChainTESTDB` confirmed that its existing constraints require `channel = 'in_person'` and an encrypted `observed_identity` snapshot for these records. `ResidentController::verifyInPerson` supplies both fields when the schema includes them. `IdentityVerification` encrypts and hides the extra snapshot, and the audit observer excludes it. The base schema continues to use the existing approved snapshot. The resident, identity review, storage, and approved-link suites passed **29 tests, 412 assertions**, including an isolated reproduction of the hosted constraint. Pint, PHP lint, and `git diff --check` passed. The catalog query read schema metadata only. No hosted write was performed. The hosted constraint requires in-person verification rows to retain a null `user_id`, so Step 2 must use the original profile relationship to find the verification.
- **Directory status follow-up.** A read-only aggregate in `BrgyChainTESTDB` confirmed one saved Verified in-person check for a resident without an account. The Citizen & Roles table now uses the existing success badge to show `Identity: Verified` alongside `No online account` on such rows. Credential issuance is Step 2. The resident suite passed **13 tests, 141 assertions**, including both labels on the same row. The design detector and `git diff --check` passed.
- **Verified resident actions.** Citizen & Roles now labels a verified resident awaiting credentials as `Sign-in details not issued`. The View popup omits the first-photo action after verification. Authorized staff retain `Retake Resident Photo` on the full profile. The resident and walk-in suites passed **22 tests, 258 assertions**, including the status label, post-verification popup action, and retake. PHP lint, the design detector, and `git diff --check` passed. This change requires no database update.

## Resident sign-in details — Step 2, issuance and link retirement

- **Credential issuance.** Staff with `residents.view` and `residents.issue-sign-in` can confirm issuance from the verified resident’s original profile. `ResidentController::issueSignInDetails` locks the profile, checks the in-person photo record and confirmed name and birth date, and creates the account and audit event in one transaction. It retains the original profile ID, Resident ID, timestamps, verification ownership, and walk-in records. The temporary password is hashed in storage and appears only in the non-cacheable POST receipt. Duplicate or stale submissions leave existing credentials intact. The first-password setup requirement blocks portal access pending the first sign-in flow.
- **Resident link retirement.** Removed the citizen request form, staff queue and header buttons, link routes, controllers, and request/decision service. Kept the model, table, approved and historical rows, and the authorized access path for approved-link walk-ins and released documents. The citizen profile shows the Resident ID for its own profile. Online identity review still captures its approval snapshot in `IdentityReviewController`.
- **Files and reuse.** Updated `ResidentController`, `IdentityReviewController`, `CitizenProfile`, `User`, `EnsureAccountActive`, `DataErasureService`, `config/permissions.php`, admin and citizen routes, and their affected profile and directory views. Added `admin/residents/sign-in-details.blade.php`. Reused the shared admin modal, loading button, password cast, protected-response headers, and audit logger. Erasure for issued accounts now covers in-person verification files attached to the original profile.
- **Database.** `2026_12_09_120200_add_barangay_credentials_to_users.php` adds the nullable UTC issuance timestamp and password-setup flag. The migration ran on isolated SQLite only. Applying it to hosted Supabase requires explicit approval. No hosted account was created.
- **Results.** The issuance, historic-link, resident, identity-review, walk-in, and login regression suites passed **59 tests, 695 assertions**. They covered one-time issuance, authorization, stale details, duplicate requests, protected receipts, portal gating before password setup, verified profile preservation, erased photo evidence, retired routes, and approved-link document access. The frontend build, Pint, PHP lint, design detector, and `git diff --check` passed. The local Docker engine was unavailable for PostgreSQL runtime or concurrency tests.
- **Pending.** Step 3 covers directory Edit and Change Status behavior for issued accounts. Step 4 covers Resident ID sign-in, password setup, and issued-account access to eligible walk-ins. Continue on `done` or `next`.

## Resident sign-in details — Step 3, Users table actions

- **Completed.** Issued resident accounts use the shared **View**, **Edit**, and **Change Status** row actions. Edit accepts blank contacts and incomplete optional profile fields. Staff-entered contact details are saved on the original resident profile. The issued password, login identifiers, role, and Resident ID stay protected from this edit flow. Validation errors reopen Edit or Change Status for the authorized route target and retain the submitted values.
- **Permissions and status.** Reused `users.view`, `users.update`, and `users.change-status`. The separate status popup identifies issued accounts by Resident ID and uses Active, Inactive, and Suspended. The status endpoint locks the target account during the update. Admins cannot deactivate or suspend their own accounts. The existing login and session middleware enforce inactive and suspended status.
- **Files.** Updated `UserController::index`, `::tableData`, `::update`, and `::updateStatus`, the shared row-actions and Edit and Status popups, and `config/audit.php` for contact phone redaction. Added `tests/Feature/Admin/IssuedResidentAccountActionsTest.php`. This step requires no database migration.
- **Results.** The focused actions, status, issuance, resident, and login suites passed **54 tests, 557 assertions** on isolated SQLite. Tests covered blank contact fields, audit redaction, field validation, unauthorized updates, self-status protection, status changes, the login block, and reactivation through the existing login identifier. Headless Chrome opened all three controls and checked their target forms at 320, 390, and 1440 px. The frontend build, Pint, PHP lint, design detector, and `git diff --check` passed. The broader permissions run had two failures outside Step 3 in the recent-permits dashboard and a staff test that submits a citizen to the staff-account creation endpoint.
- **Pending.** Resident ID sign-in, password setup, and issued-account portal access are Step 4. Continue on `done` or `next`.

## Resident sign-in details — Step 4, first sign-in and portal access

- **Completed.** The existing sign-in field accepts barangay-issued Resident IDs, including older `RES-` IDs. The temporary password opens a ten-minute password setup challenge tied to the account, original profile, and current password hash. The resident stays signed out during setup. Saving a different password consumes the challenge and starts the portal session. Active status is rechecked under the account lock. The flow requires no email, mobile number, or OTP. Existing email, mobile, and employee sign-in continue to use their existing paths.
- **Profile and portal.** The resident sees their original Resident ID and can save optional contact details on the profile. The verified issued account can view its eligible accountless walk-ins and issued documents through the original profile. The shared request and PDF authorization paths retain status, blockchain, integrity, and download checks, and approved historical links retain access. The Digital ID uses the existing private photo route with an ownership check against the current in-person verification.
- **Files and reuse.** Updated `LoginController`, `ProfileController`, `IdentityVerificationController`, `User`, `ServiceRequest::scopeVisibleToCitizen`, auth and citizen routes, and the sign-in, citizen profile, and Digital ID views. Added `auth/resident-password-setup.blade.php` and `tests/Feature/Auth/ResidentSignInTest.php`. Reused the existing password policy, rate limiting, authentication guard, feedback, form controls, and PDF authorization.
- **Results.** **113 tests, 1,116 assertions** passed on isolated SQLite, covering issuance through first sign-in, password replacement and expiry, status blocks, other residents’ records and photos, document release, optional contacts, approved historical links, and existing email, mobile, employee, and OTP paths. The frontend build, PHP lint, Pint, design detector, and `git diff --check` passed.
- **Deployment dependency.** Step 4 requires no new migration. A read-only catalog check confirmed the Step 2 credential migration is pending on the configured `BrgyChainTESTDB`. Applying it requires explicit approval. Hosted credentials and portal access have yet to be verified against PostgreSQL. No hosted changes were made.

## Resident sign-in details — BrgyChainTESTDB migration

- **Applied with approval.** Ran only `2026_12_09_120200_add_barangay_credentials_to_users.php` against `BrgyChainTESTDB` through Laravel after confirming the PostgreSQL project reference.
- **Verified.** The PostgreSQL catalog confirmed a nullable `barangay_credentials_issued_at` timestamp with time zone and a non-null `resident_password_setup_required` boolean defaulting to false. Laravel’s migration history contains exactly one entry. The credential lookup and walk-in visibility queries passed through Laravel in a read-only PostgreSQL transaction.
- **Scope.** Hosted verification queried schema and used synthetic identifiers without writing resident data. Full credential issuance and first sign-in were exercised on isolated SQLite. The production project was outside the approved scope.

## Register, verify, and issue in one flow

- **Completed.** Registering a resident from Citizen & Roles opens the first Face Scan. If the registering staff member has both verification and issuance permissions, **Verify and Issue Sign-In Details** saves the check and account together and opens the credential dialog in the non-cacheable POST response. The password is shown once and cleared when the dialog closes. An authenticated registration token ties automatic issuance to the staff member, original profile, and first verification.
- **Reuse.** `ResidentController::store`, `::verifyInPerson`, and `::issueSignInDetails` share the existing account eligibility checks, transaction, and receipt. Updated `CitizenProfile`, the directory and photo views, the receipt, and `resident-photo.js`. Staff with verification permission alone can finish the check. Previously verified residents retain manual issuance, retakes preserve existing credentials, and Permit Management registration returns to service selection.
- **Results.** Registration, issuance, walk-in, sign-in, and historical-link suites passed **37 tests, 487 assertions** on isolated SQLite. Tests covered incomplete submits, automatic issuance, duplicate rejection, verification without issuance permission, retakes, and rollback with private photo cleanup. Headless Chrome verified opening, mobile and desktop fit, and password clearing with a synthetic receipt at 320, 390, and 1440 px. The frontend build, Pint, PHP lint, design detector, and `git diff --check` passed. The change requires no database migration and was tested without hosted writes.
- **Citizen & Roles dialogs.** Replaced the full-profile link in the Users View popup with **Issue Sign-In Details** for eligible residents and authorized staff. It opens the shared confirmation in the directory. Both manual and automatic issuance render the one-time receipt over Citizen & Roles, and Done clears the password. Other workflows can still use the resident profile. The focused suites passed **39 tests, 549 assertions** on SQLite. Chrome verified the View-to-Issue confirmation and receipt in Citizen & Roles at 320, 390, and 1440 px. Pint and the frontend build passed. The detector reported the existing hidden avatar placeholder. No hosted changes were made.
- **Standalone Resident Profile removed.** Deleted the standalone Blade view, GET route, and controller action. Citizen & Roles retains its View popup and opens profile editing and photo capture or retake in directory modals. The resident registry’s View modal includes application history. Permit Management opens the edit modal for incomplete profiles and returns to service selection when the profile is complete. Account status cells omit the identity badge, with verification shown in the View dialog. The focused suites passed **40 tests, 562 assertions** on isolated SQLite. The frontend build, PHP lint, and `git diff --check` passed. No database changes were needed.
- **View dialog cleanup.** Removed Retake Resident Photo and Edit Resident Details from the View dialogs. Staff use the row Edit action for updates. Authorized staff can still open the first photo check or issue sign-in details when eligible. The focused suites passed **35 tests, 464 assertions** on isolated SQLite. PHP lint and `git diff --check` passed.
- **Total Citizens.** Added a third Citizen & Roles stat card using the same scope as the Citizen tab. It counts citizen accounts in every status and includes current accountless residents for viewers with registry permission. Linked and superseded profiles do not add duplicates. Directory filters do not change the total. The focused tests passed **18 tests, 239 assertions** on isolated SQLite. The frontend build and `git diff --check` passed.
- **Inline resident Edit.** Accountless resident rows open the existing editor as a popup and fill it with the selected resident’s details. The URL and table filters stay in place when opening or cancelling. Save returns to the same directory view, and validation can reopen the popup with the submitted input. The Permit Management profile-completion path still returns to service selection. The focused suites passed **28 tests, 369 assertions**. Chrome verified the correct resident fields, URL, and focus at 390 and 1440 px. The frontend build, design detector, PHP lint, and `git diff --check` passed.
- **Stats card order.** Citizen & Roles shows Total Citizen, Registered Accounts, then Employee. The first card still counts accountless residents and shows the newest citizen user account’s creation date in Manila time. The focused directory, stats, and full-page fallback checks passed **16 tests, 183 assertions** on isolated SQLite. PHP lint and `git diff --check` passed.
- **Edit ID inputs.** The account and resident Edit popups display Employee ID or Resident ID in a read-only shared input. The focused suites passed **18 tests, 251 assertions**. The frontend build and `git diff --check` passed.
- **Shared Edit popup layout.** Reused the admin modal and shared form inputs. The account editor and resident editor now use `components/admin/edit-section.blade.php` for consistent Account, Employment, and Citizen Details sections. Headless Chrome rendered all four record types with synthetic data and verified read-only ID values and single-column and two-column layouts at 500 and 1424 px. The focused local SQLite suites passed **36 tests, 400 assertions**. The frontend build, design detector, and `git diff --check` passed. No database changes were needed.

## Citizen & Roles export choices

- **Completed.** PDF and Excel offer All Citizens, All Registered Accounts, and Selected Date. All Citizens includes current unlinked residents and citizen accounts in every status. All Registered Accounts includes citizen, employee, and administrator accounts. Selected Date includes accounts and current unlinked residents created on the chosen Manila day and prefills the directory's date filter.
- **Reuse.** `CitizensExport` feeds the existing `ExportService` and `CitizenWorkbook` download paths. The export keeps administrator-only access, rate limiting, locking, validation, and audit logging. Linked and superseded profiles do not add extra rows. No live data or schema changes were made.
- **Results.** The focused `ExportControllerTest` suite passed **22 tests, 136 assertions** on in-memory SQLite, including all three workbook selections, exact membership, Manila date boundaries, PDF download, validation, and authorization. A synthetic headless Chrome fixture verified the modal, date prefill, and form data when switching scopes. The frontend build, Pint, and `git diff --check` passed. The separate directory suite passed 17 of 20 tests. Its three failures expect the removed full-profile link, no occurrence of “Citizen” in a table containing that label, and an earlier search-input attribute sequence.

## Resident registration address dropdowns

- Moved the address group in `admin/users/create-user.blade.php` to the Resident profile grid and repaired its fieldset opening tag. Reused the existing modal, select component, and PSGC script. No database changes.
- The rendered modal contained all three selects in both initial states. The cascade loaded and preselected the three levels with mocked PSGC responses. `ResidentControllerTest` passed **14 tests, 169 assertions** on in-memory SQLite. The local Vite server was unreachable, so the live browser flow remains unverified.

## Project-wide address dropdowns

- Reused the shared form input and PSGC cascade across account and resident editors, Resident Registry and walk-in registration, Citizen Profile, and Identity Verification. The Create User form uses the same cascade. Request fields, permissions, and database schema remain unchanged.
- The cascade retains saved or resubmitted address values, supports Metro Manila and independent cities, retries failed requests, and ignores stale responses when a user changes a selection. The admin refresh reinitializes replaced controls, and the browser connection policy allows the PSGC origin.
- The resident, issued-account actions, walk-in, profile, and identity draft suites passed **62 tests, 746 assertions** on in-memory SQLite. The Vite build and `git diff --check` passed. Headless Chrome with mocked PSGC responses verified legacy prefill, inline resident editing, dependent resets, concurrent changes, Metro Manila, independent cities, retry, and refreshed controls. The stale local Vite marker was backed up, and Laravel resolved the built bundle. Authenticated browser flows against live PSGC remain unverified.

## San Luis address defaults and gender option

- Centralized the Rizal, City of Antipolo, and San Luis defaults in `config/app.php`. Registration and wholly blank editable address groups use the defaults. The shared cascade preserves existing, partial, and validation-retry values. All six views list Province, City/Municipality, and Barangay in that order.
- Added Others to the shared citizen gender options used by resident creation, resident editing, and Identity Verification. The corresponding Laravel validation rules accept the new value. No database changes.
- **62 Laravel tests and 754 assertions** passed on in-memory SQLite. Headless Chrome with mocked PSGC responses verified defaults, saved values, partial values, validation retries, and the profile Edit action. The Vite build, PHP and JavaScript syntax checks, and `git diff --check` passed. Pint passed the model, controllers, and tests. The configuration file has a pre-existing array-indentation finding.

## Account deactivation — Step 1

- Added Deactivate Account below the password and two-factor controls for citizen and staff profiles. Reused the shared profile security component, modal, loading button, Laravel role middleware, audit observer, and sign-out flow.
- Capped the Deactivate Account dialog at 28 rem using the shared modal size option. Chrome verified the dialog and Cancel button at 360 px and 1280 px viewport widths.
- `LoginController::deactivate` locks the signed-in account and saves its inactive status and UTC deactivation time before signing out. `UserController::updateStatus` clears the timestamp when an authorized operator changes the status. Repeating the same status preserves the timestamp.
- The Laravel migration adds nullable `users.deactivated_at` with time zone. Existing inactive accounts retain a null value. Hosted Supabase was left untouched.
- The local SQLite regression run passed **52 tests and 428 assertions**, including profile visibility and order, guest and administrator restrictions, account ownership, the UTC timestamp, audit attribution, sign-out, and timestamp preservation on repeat requests. Vite, Pint, and `git diff --check` passed.
- The user approved permanent deletion after 30 days. Authorized staff can restore an account while it still exists.

## Account deactivation — Step 2

- Added `PurgeDeactivatedAccounts` and registered `accounts:purge-deactivated --force` daily at 2:30 a.m. Asia/Manila in `routes/console.php`. The command defaults to a count-only preview. The schedule requires `DEACTIVATED_ACCOUNT_PURGE_ENABLED=true`. Apply both account deactivation migrations before enabling the schedule. Confirm the host runs Laravel's scheduler every minute.
- The command rechecks the cutoff under a row lock, then deletes the login account, sessions, reset token, notifications, and private online identity evidence. It retains resident and employee records, applications, issued permits, blockchain references, in-person identity records, and ticket history. Detached tickets close and remain readable in the staff inbox. The existing audit logger records the system outcome. Identity cleanup failures leave database records available for retry.
- `2026_12_09_214539_allow_detached_account_profiles_and_tickets.php` allows null account references for employee profiles and tickets. The purge reuses the existing nullable links for residents and applications and the photo cleanup extracted from `DataErasureService::erase`.
- **40 tests and 393 assertions** passed on local SQLite. Verified eligibility at the 30-day cutoff, dry run, retry, system audit results, and preservation of permit, blockchain, resident, employee, and ticket records. `schedule:list`, the Vite build, Pint, and `git diff --check` passed. Local Docker was unavailable for PostgreSQL verification. No hosted migration or purge was run.
- Pending after this step. Reactivation prompt, OTP, expired-login feedback, and the standards and privacy note.

## Account deactivation — Step 3

- Citizens can start reactivation after successful password or already-linked Google sign-in. The guest-only Blade prompt offers verified email and SMS, plus Cancel. It directs citizens with no verified contact to barangay staff. The shared OTP service and code page enforce ten-minute codes and five attempts per account across both channels. Completion rechecks the deadline and the verified destination under an account lock, restores active status, clears the timestamp, audits the citizen, and signs them in.
- Staff sign-in directs self-deactivated staff to an administrator. The existing Change Status action checks administrator authority under the account lock. A staff operator cannot bypass that check by suspending a self-deactivated staff account first.
- Deactivation now revokes existing database sessions and rotates the remember token. Updating an email address in the account editor clears its old verification. Updated `LoginController`, `GoogleController`, `OtpController`, `UserController`, `User`, `OtpService`, the shared directory row actions, and auth routes. Added `AccountReactivation`, `auth/reactivate-account.blade.php`, and regression coverage. No database migration was needed.
- **120 tests and 1,102 assertions** passed on in-memory SQLite, using simulated email and SMS. The tests cover cancellation, eligibility, channel choice, expiry, attempt limits across channels, administrator-only staff recovery, session revocation, and existing login paths. The frontend build, Pint, and `git diff --check` passed. No hosted changes or real OTP sends were made.
- The exact expiry message appears for citizens who authenticate successfully while their expired account still exists.

## Account deactivation — Step 4

- The existing sign-in error area now adds “Need help signing in? Please contact barangay staff.” for credential failures and login lockouts. Deleted and unknown accounts receive the same guidance as a wrong password on an existing account. No identifier is retained for deleted-account lookup.
- Updated `auth/login.blade.php` and the login and purge feature tests. **16 tests and 201 assertions** passed on local SQLite. The frontend build, Pint, and `git diff --check` passed. This step adds no routes or migrations.

## Account deactivation — Step 5

- **ISO/IEC.** Session revocation, verified recovery, administrator-only staff restoration, audit logging, and scheduled deletion support ISO/IEC 27002 control objectives. ISO/IEC 27001 conformity is assessed across the barangay’s information security management system. [ISO/IEC 27001:2022](https://www.iso.org/standard/27001) · [ISO/IEC 27002:2022](https://www.iso.org/standard/75652.html)
- **Philippine privacy law.** The 30-day account period is a project policy choice. Republic Act No. 10173 requires purpose-based retention, disclosure of retention periods, safeguards, and qualified erasure rights under Sections 11, 16, and 20. Before enabling automatic deletion on live data, the barangay should document the period in its privacy notice and retention policy and confirm which login and identity records may be disposed of under its approved public-records schedule and applicable authorization. Retained permit, resident, employee, ticket, and audit records need their own lawful retention periods. [Data Privacy Act of 2012](https://privacy.gov.ph/DATA-PRIVACY-ACT/) · [NPC Circular 2023-06](https://privacy.gov.ph/wp-content/uploads/2024/03/NPC-Circular-Repeal-16-01-Signed.pdf#page=8) · [National Archives Act, Sections 17–19](https://elibrary.judiciary.gov.ph//thebookshelf//showdocs/2/19575)

## Help requests from confirmed application previews

- The shared application and document preview keeps **View Ticket** until approval and blockchain confirmation of the current document. It then offers **Submit a Help Request** and retains access to ticket history. Confirmed requests without an application ticket can also open the form with the request ID.
- `ServiceRequest::hasConfirmedDocument()` supplies the check used by `ServiceRequestController::showApplication()` and `TicketController::create()` and `store()`. Both help endpoints use the existing citizen visibility scope. The form shows the official request ID and the existing `PostTicketMessage` service stores it in the first message in Admin Communications. A form token prevents repeat submissions from opening duplicate tickets. The flow uses the existing ticket tables and notification.
- The focused SQLite suites passed **24 tests and 267 assertions**. The handoff also passed with the database cache driver, with **1 test and 31 assertions**. The frontend build passed. The broader permit workflow run reported eight PDF image-loading errors in the local environment. No schema changes or hosted writes were needed.
- Reran the permit suites outside the Windows sandbox on in-memory SQLite with fake storage and a mocked blockchain. The eight PNG readability errors cleared. The permit workflow, admin document authentication, public verification, and blockchain job suites passed. A rendered certificate showed its logos, seal, and verification QR code. The combined run passed 56 tests and reported three dispatch test failures. Those fixtures start from `pending`, while issuance requires an application under review and an assigned reviewer for staff approval.

## Request Help for closed application tickets

- The application and document preview now uses the ticket's saved status. Open tickets show **View Ticket**. Closed tickets show the closure notice, **Ticket history**, and **Request Help**, including while document confirmation is pending. Applications with no ticket can still reach the general Help Center.
- `TicketController::helpApplication()` checks on both form load and submission that the resident owns the closed ticket. The existing form and message delivery carry the official request ID into Admin Communications. No database migration was required.
- The seven relevant suites passed **46 tests and 382 assertions** on in-memory SQLite outside the Windows sandbox. Coverage includes open and closed tickets, a closed ticket awaiting blockchain confirmation, and delivery of the request ID to Admin Communications. The frontend build passed.

## Help request reasons

- The existing help form asks **What do you need help with?** and offers eight short reasons. `TicketController` uses the same list to render and validate the dropdown. The first ticket message shows the selected reason in Admin Communications alongside the request ID for application follow-ups. No database migration was required.
- The ticket, inbox, citizen module, and encryption suites passed **21 tests and 244 assertions** on in-memory SQLite. PHP syntax, the design detector, and `git diff --check` passed.

## My Documents permit preview

- The eye icon opens the shared modal from the resident's document table or mobile details sheet. It shows every page of the issued digital permit, with Close and Download PDF in the footer. The existing request-details and ticket routes remain available.
- `ServiceRequestController::previewDocument` reuses citizen visibility, current-version checks, private PDF storage, and the issued file hash. `IssuedPdfPreview` renders the verified bytes as page images with Poppler and removes its temporary files. Missing clearance, corrupt files, and rendering failures show an inline explanation.
- The existing print endpoint still serves the original PDF and updates the download count under its database lock. The modal sends the previewed permit UUID so that a reissued document requires reopening the preview. Preview access is audited independently and does not use a download.
- No migration was required. Poppler's `pdftoppm` must be available on the PHP host. The local Herd project's ignored `.env` points `PDFTOPPM_PATH` to the installed renderer. Hosts with `pdftoppm` on PATH use the default.
- **Verification.** The citizen and permit suites passed 27 tests and 336 assertions on SQLite. Chrome verified a two-page PDF, the eye icon on the desktop table, the mobile modal and footer, focus return, and the download count. Vite, Pint, the design detector, and `git diff --check` passed.

## My Documents reference layout

- The document list uses the existing document-with-magnifier icon. The permit preview uses the shared modal's compact layout and keeps the request ID, document title, permit number, and View Request link above the issued PDF pages.
- The footer displays the remaining allowance, an outlined Cancel button, and Download. The request header and footer stay visible while the permit scrolls. The existing preview and download endpoints continue to serve the files and enforce access and download limits. No database changes were required.
- **Verification.** All 27 targeted tests passed with 338 assertions. Chrome verified the two-page preview and pinned controls at 1280 px, 390 px, and 320 px across light and dark themes. Cancel restored desktop focus, and downloading the original PDF updated the allowance. Vite, the design detector, and `git diff --check` passed.

## My Documents blockchain status

- Added Status before Actions in `resources/views/citizen/documents/partials/table.blade.php` and updated the loading skeleton in `resources/views/citizen/documents/index.blade.php`. The shared badge shows whether the current document is awaiting blockchain confirmation or confirmed. It is also visible on mobile cards.
- Extended `tests/Feature/Citizen/DocumentPreviewTest.php` to check both states and verify that an older confirmation does not carry over to a reissued document. The document preview and citizen module suites passed 8 tests with 128 assertions on in-memory SQLite. No database changes were required.


## My Documents blockchain proof

- `ServiceRequestController::previewDocument()` supplies issuance proof from the selected document version after the existing citizen visibility check. `resources/views/citizen/documents/partials/preview.blade.php` reuses the shared badge and shows the recording status, network, shortened issuance hash, and public explorer link. A confirmed record without a link shows the unavailable message. The existing PDF and download checks still govern document access.
- `tests/Feature/Citizen/DocumentPreviewTest.php` compares the citizen and admin issuance URLs for a replacement permit and checks pending confirmation, missing hashes, unavailable explorer configuration, separate revocation hashes, and access by another citizen.
- The citizen preview and admin ledger suites passed 9 tests with 124 assertions on in-memory SQLite. Pint and the Vite production build passed. No migration, live data change, or contract deployment was required.

## Reports & Analytics redesign and exports

- Kept Service Requests, Citizens & KYC, Verification & Ledger, and Staff Performance in separate tabs. Removed the top statistics strip and retained report alerts. Each category uses the existing Chart.js renderer and full-width shared Blade tables. Staff with report access see a workload table governed by their existing permissions.
- Report Filters uses the shared admin modal and form controls. Date presets use the Asia/Manila calendar and take effect on Apply. Tab changes use the applied filters, and Apply and Reset preserve the current category. The report URL carries the category for refreshes and direct links.
- Customize Export selects individual datasets across categories. Export All includes the report datasets and insights within the selected scope, including ledger and staff rows beyond the dashboard previews. CSV, Excel, and PDF share dataset definitions and use the existing export endpoint, confirmation, loading, authorization, and audit services. PDF ledger exports accept up to 1,500 transactions per file. Larger selections are available in CSV or Excel.
- Main changes are in the report index, tabs, filter and export partials, and PDF view, plus `reports.js`, `ReportController`, `ReportDataService`, `ReportService`, `ReportsExport`, and the shared export service. Reused the existing modal, form controls, responsive table, chart, workbook writer, and download feedback. No database migration, new dependency, or hosted data changes were needed.
- The reports and shared-export feature suites passed 53 tests with 408 assertions on isolated in-memory SQLite. The tests cover scoped exports, full ledger and staff exports beyond dashboard limits, Excel workbook content, PDF downloads, validation, authorization, and audit metadata. Pint, the Vite production build, and `git diff --check` passed.
- Headless Chrome on an isolated SQLite fixture verified the dashboard at 1440, 390, and 320 px. Apply and Reset preserved the active tab, draft filters stayed isolated, empty custom selection showed feedback, and Export All downloaded a CSV containing all four categories.

## Admin dashboard layout and recent permit navigation

- Removed Shortcuts. The dashboard pairs the original monthly permit line chart with a compact request-status semicircle and shows Recent Permit Requests below at full width. The charts stack on narrow screens.
- Updated the dashboard Blade views, `DashboardController::index()`, `DashboardDataService::recentPermits()`, and the shared Chart.js renderer. The recent table reuses the responsive table, status badges, lazy loading, and the permission-protected permit details route. Each row opens its own permit, with a standard link on the reference for keyboard navigation. Removed the Citizen column and the associated user and photo lookups.
- The dashboard, reports, and permit-list feature suites passed 26 tests on in-memory SQLite. Headless Chrome verified the layout at 1440, 390, and 320 px with synthetic permits, including a pointer click on a lazy-loaded row and keyboard activation of the reference link on the full-page view. The Vite production build, JavaScript syntax check, Pint, and `git diff --check` passed. No database migration or live data change was required.

## Dashboard permit analytics

- Added the administrator-only Permit Analytics panel to the dashboard chart section and its full-page fallback. `DashboardDataService` reuses the report's default 30-day submission window and aggregates for approval rate, decision time, and the five most requested services. The panel links to the Service Requests report for the same dates. Missing decision timestamps are excluded from the average.
- Updated the dashboard Blade views and dashboard-specific styles to use the available width and adapt the panels to the content area. Reused the original smooth line chart, status semicircle, and full-width recent requests table with its existing keyboard and pointer navigation. No migration, new dependency, or live data changes were required.
- The dashboard, reports, and permit-list suites passed 28 tests and 275 assertions on in-memory SQLite, plus 8 checks for the synthetic browser fixture. Chrome verified the panels at 2560, 1440, 1280, 390, and 320 px and opened the selected permit by pointer and keyboard. The Vite build, Pint, and `git diff --check` passed.

## Dashboard three-card chart layout

- Moved Permit Analytics between the monthly line chart and the Request Status semicircle. It reuses the shared Blade chart and Chart.js bar renderer for rounded bars. A numbered list gives each bar's full service name and request count, and the chart component supplies a no-script data table.
- Updated the dashboard chart and analytics partials, `reports.js`, and the dashboard feature tests. The cards reflow from three columns to two rows and then stack as the content area narrows. The full-width recent requests table retains pointer and keyboard links. No data, permissions, dependencies, or migrations changed.
- The dashboard, reports, and permit-list suites passed 28 tests with 277 assertions on in-memory SQLite. Chrome verified the cards from 320 to 2560 px, checked long service names, and opened the selected permit with pointer and keyboard. The Vite build, Pint, JavaScript syntax check, and `git diff --check` passed.

## Recent requests and permit analytics layout

- Added a permit overview partial that places Permit Analytics to the right of Recent Permit Requests when there is room and below it when space is limited. The smooth line chart and status semicircle remain above. Both dashboard render paths reuse the permit overview, with the existing permit-review and administrator access checks.
- Each request row has a **View Request** action using the shared table action component and the existing permit details route. The action is a navigation link styled as a button and is described by the permit reference for screen readers. The row click opens the same permit.
- The dashboard, reports, and permit-list suites passed 28 tests and 282 assertions on in-memory SQLite. Chrome verified the layout from 320 to 2560 px, a row click, a View Request click, and keyboard activation. Pint, the Vite build, JavaScript syntax, and `git diff --check` passed. No migration or live data change was needed.

- The recent requests and analytics cards now match heights when side by side. **View Reports** reuses the shared text button style and links to the same report dates. The Request Status half-circle uses more of the card and leaves only the standard bottom padding beneath the legend. Chrome verified these changes from 320 to 2560 px. The 28 targeted tests passed, and the dashboard suite passed again after the status chart adjustment.

## Dashboard reference styling

- Updated the dashboard chart and analytics partials with a compact 12-month total, rounded status arcs, status proportion bars, and separate approval and decision-time tiles. The smooth line and shared Chart.js lifecycle remain in use.
- The new shared admin share bar renders the ranked services with counts and percentages. `DashboardDataService::permitAnalytics()` calculates each share from all reported service requests in the 30-day window before limiting the list to five. The horizontal bars are rendered in Blade. The equal-height cards, clickable rows, and existing View Request and View Reports actions remain in place.
- The dashboard, reports, and permit-list suites passed 28 tests and 285 assertions on in-memory SQLite. Chrome verified the layout, proportional widths, and navigation from 320 to 2560 px. Pint, the Vite build, JavaScript syntax, and `git diff --check` passed. No database migration or live data change was required.

- Restored the Request Status semicircle's earlier flatter segment ends in `reports.js`. The 11 dashboard tests, Vite build, JavaScript syntax check, and desktop and mobile Chrome checks passed.

- Restored the shared table action's text-only option so **View Reports** displays its label without an icon. The 11 dashboard tests include a check of the rendered link text and report date range. Desktop and mobile Chrome checks and the Vite build passed.

## Mobile permit and citizen directory cards

- Recent Permit Requests uses the shared mobile card layout. The title and status share the top row, the submission time uses Asia/Manila, and the reference sits beside **View Request** in the footer. The existing row click and keyboard navigation open the selected permit.
- Citizen & Roles and the resident registry use the same card pattern. **View Details** opens the shared details sheet, which retains the permitted record actions. The desktop column layouts are preserved. Changes are limited to the Blade table views, shared table component and mobile styles, and feature assertions. No migration or live data change was needed.
- Chrome verified the phone layouts at 320 and 390 px, the desktop table beginning at 640 px, mobile permit-card navigation, and the Citizen & Roles details flow. Vite and `git diff --check` passed. Of 48 targeted tests, 45 passed. The same three UserController assertions also failed with the prior templates, covering the full resident profile label, Citizen text, and search markup.

## Cedula gross annual income

- The online and walk-in forms use the shared service-request select and conditional input. Gross annual income is optional, with five presets from ₱10,000 to ₱50,000. Others requires an exact amount above ₱50,000, with up to two decimal places.
- Updated the Cedula configuration in `config/barangay_services.php`, the shared `ServiceApplicationController` field setup and validation, and `citizen/service-requests/app-details.blade.php`. `PermitCorrectionFields::for()` keeps the exact numeric field for corrections, including older amounts. The existing `annual_income` detail key stores the amount. No migration or hosted data change was required.
- The service submission, walk-in, and permit resubmission suites passed 22 tests with 297 assertions on in-memory SQLite. Pint and the Vite production build passed. The income form markup was checked by the feature tests.

## Identity verification review actions

- Pending reviews offer Approve and Request Resubmission, subject to the existing staff permissions. Removed the rejection form, dialog, permission option, and POST route. Historical rejection status and reasons remain visible. The existing approval transaction, notification, evidence cleanup, and resubmission form are reused.
- Updated `IdentityReviewController`, the admin review Blade view, `routes/web/admin.php`, and `config/permissions.php`. No migration or live data change was required.
- The identity and targeted staff permission tests passed 40 tests with 415 assertions on in-memory SQLite. Coverage includes the retired URL, the two available actions, and historical rejection details. Pint and the Vite build passed. A broader staff suite also reported dashboard recent-request and user role validation failures outside this change.

## Physical permit release in Document Records

- Certificate Management links to the active permit version in the Document Records modal. The modal identifies the applicant and permit and displays a per-version release form and history below the PDF area. Releases show the handover method, responsible staff account, and Manila time.
- Updated the permit review and Document Records Blade views, `DocumentAuthenticationController::record()`, `PermitController::recordRelease()`, and the admin route and PDF preview security header. The modal reuses the existing form controls, confirmation and loading button. Staff with release access can open the selected record. The full list and PDF retain their Document Records permission.
- The existing locked release transaction verifies that the selected document still belongs to the permit, is the active blockchain-confirmed version, and has no saved release. The release remains on the existing issued document. No migration or live data change was required.
- The Document Records, walk-in, permit workflow, and security header suites passed 32 tests with 296 assertions on in-memory SQLite. The Vite build and Pint passed. The in-app browser verified the shortcut, cancellation, confirmed release, and the resulting history at desktop and phone widths. The browser loaded the PDF blob but did not draw its pages inline. The PDF response passed its integrity and permission tests, and the modal offers Open PDF.

## Document Records preview and staff printing

- Certificate Management uses Release Document to open the selected version on the regular Document Records page. The existing modal displays the request header, rendered certificate pages, release form and history, and a pinned Cancel and Print footer. Closing restores the records list. Removed Download from Permit Review and redirected older record links to the regular page.
- Reused the existing PDF page renderer, shared modal and confirmation, and audited staff print endpoint. The print request supplies the previewed UUID so a replaced permit cannot be printed from a stale modal. Staff printing preserves citizen download counts. No new modal file or database migration was required.
- Updated the ignored local `PDFTOPPM_PATH` setting to the installed Poppler executable. On the synthetic browser fixture, the permit rendered at desktop and phone widths, Cancel returned to the document list, and release details persisted. The print confirmation sent a successful audited print request. The operating-system print dialog was outside the in-app browser inspection surface.
- The focused suites passed 33 tests with 309 assertions. Pint, Vite, and `git diff --check` passed. The broader run reported one unrelated mismatch between the citizen preview's shortened blockchain hash and its test expectation.

## Barangay Clearance residency year

- The shared `citizen/service-requests/app-details.blade.php` form uses the existing select component for **Resident since (year)** on citizen and staff walk-in applications. It lists the current year through 1000 in descending order and restores the selected year after a validation error. The existing server rules and `resident_since` detail key remain in use. No migration or hosted data change was required.
- `ServiceSubmissionRateLimitTest` verifies the year-only choices, rejection of a future year and a full date, and restoration of the selected year. The service submission, walk-in, and permit resubmission suites passed 23 tests with 319 assertions on in-memory SQLite.

## Certificate of Residency and Cedula format

- The shared San Luis template now renders Certificate of Residency and Community Tax Certificate previews and newly issued PDFs. `DocumentIssuer::usesSanLuisTemplate()` selects the same layout for both paths. The new certificate bodies reuse the Barangay Clearance header, watermark, signature areas, and verification QR. Residency displays the declared purpose, and Cedula displays the declared occupation when available.
- The Cedula service configuration requires Gross annual income on citizen and walk-in submissions. The existing presets, custom amount validation, and `annual_income` detail field are reused. No migration, hosted data change, or regeneration of issued documents was required.
- The service submission, permit workflow, walk-in, and permit resubmission suites passed 36 tests with 424 assertions on in-memory SQLite. Both new PDF outputs were rendered with Poppler and visually checked against Barangay Clearance. Pint and `git diff --check` passed.

## Citizen Help Center guides

- Updated `resources/help.php` with 38 guides across the existing four categories. The guides cover all five online services, identity verification, application status and resubmission, cancellation, document downloads, public verification, and support tickets. Added direct links to the existing forms and pages. Staff confirm fees, processing estimates, and services outside the online catalog.
- Updated `resources/js/help-search.js` so the existing search can match full questions, ignore punctuation and common question words, and treat apply and request as related terms. Reused the article controller, Markdown renderer, category cards, and ticket flows. No database changes were needed.
- Updated the existing `HelpTicketTest`. The suite passed 8 tests with 133 assertions on in-memory SQLite. All 17 distinct article links matched Laravel GET routes. Search interaction checks, PHP and JavaScript syntax checks, Pint, the Vite production build, and `git diff --check` passed.

## Change-only live sync

- The admin and citizen layouts reuse the authenticated sync version endpoint. The shared `live-sync.blade.php` poller checks every five seconds in a visible tab and updates only sections with changed server markup. Back and Forward cache restores trigger a version check. Updates wait for an open dialog or tracked menu to close and for form edits to be resolved.
- Updated `BumpsSyncVersion::bootBumpsSyncVersion()` and the notification listeners in `AppServiceProvider::boot()` to publish versions after commit. Unchanged saves and rolled-back writes leave the version alone. Direct Supabase writes bypass these listeners. No migration, dependency, or hosted data change was needed.
- `ProcessingStatusTest` verifies commit timing, rollback behavior, unchanged saves, and per-citizen scoping. The focused suites passed 33 tests with 372 assertions on in-memory SQLite. JavaScript behavior checks, the Vite production build, Pint, and `git diff --check` passed.

## Citizen account actions on phones

- The Citizen & Roles details sheet shows View, Edit, and Change Status as full-width rows below 640 px. `admin/users/row-actions.blade.php` identifies citizen account actions, and `mobile-tables.css` stacks them using the existing buttons and details sheet. Desktop actions retain their inline layout. No database changes were needed.
- Chrome verified the button order and widths at 320 and 390 px and the horizontal desktop layout at 780 px using a synthetic citizen rendered by Laravel. The account actions and resident feature suites passed 18 tests with 260 assertions. The Vite build and `git diff --check` passed.

## Audit Logs mobile cards

- `admin/audit-logs/partials/table.blade.php` uses the shared table and row components to show stacked cards below 640 px on the full page and when the table loads asynchronously. Each card opens the existing audit details dialog. The staff filter has its own ID so the dialog displays the actor and the filter retains its options. No database or controller changes were needed.
- Chrome verified cards without horizontal scrolling at 320 and 390 px and verified that View details opened the selected record at all checked widths. The layout showed six columns at 640 and 1440 px, with some horizontal scrolling inside the table at 640 px. Six audit tests passed with 44 assertions. The broader audit run also reported a separate permit processing-history assertion failure.

## Staff and admin hire year and password confirmation

- The Add New Staff/Admin form (`admin/users/create-user.blade.php`) reuses the shared select and form validation. `UserController::store()` validates the optional four-digit hire year against the current Manila year and places password mismatch errors under Confirm Password. The form restores the selected year after a validation error.
- The migration adds nullable `employee_profiles.hire_year`. `EmployeeProfile`, the user directory, the admin profile, and `UsersExport` display the year when it is the recorded value. Existing full dates stay intact, and saving a full date through either existing edit path replaces a year-only value. The migration was exercised on SQLite and has yet to be applied to Supabase.
- Chrome verified year selection and password validation at 390 and 1440 px. Six focused tests passed with 100 assertions. The broader run passed 57 of 61 tests, with four failures involving directory content, search markup, and the profile security heading. Pint, the Vite build, and `git diff --check` passed.

## Reports & Analytics category tabs on phones

- `admin/reports/index.blade.php` follows the Audit Logs layout with a single horizontal tab row. `resources/css/app.css` removes the reports-only mobile grid and excludes this tab list from the shared mobile grid. The existing links, active states, and report panels are reused. No database or controller changes were needed.
- Chrome verified horizontal scrolling at 320 and 390 px and a single row at 1440 px. Keyboard navigation opened the asynchronously loaded Staff Performance tab, and a click opened the full-page fallback. The reports access and export suite passed 15 tests with 186 assertions. The Vite build and `git diff --check` passed.

## Philippine mobile and contact inputs

- The shared Blade input, contact tabs, and `phone-input.js` provide the login-style +63 field for authentication, user management, profiles, residents, identity checks, and permit submissions and corrections. They display the national digits, accept pasted local and international formats, and show an inline error for invalid entries without truncating them. The legacy citizen account phone is read-only on the profile page.
- `Phone` supplies the shared format rule and normalization for the corresponding controllers and correction fields. New and changed numbers are saved in canonical +639 format. Unchanged existing values keep their stored representation, and a changed staff or admin account phone loses its former verification. No migration or hosted data changes were required.
- Chrome verified login at 390 px and account creation and editing at 1440 px, including paste, inline errors, prefilled numbers, and unchanged legacy numbers. The Vite build, Pint, PHP and JavaScript syntax checks, and scoped `git diff --check` passed. The feature run passed 122 of 123 tests with 1,216 assertions. The remaining failure expects the phone number to be displayed on the citizen dashboard.

## Permit numbers on issued PDFs

- The shared `permits/san-luis.blade.php` template prints the issued `PERMIT-…` number beneath the title for all five permit types. The public upload form explains where to find the number and how to use the `BRGY-…` reference printed on older PDFs.
- `PermitVerification::findByPrintedNumber()` resolves the permit number first and falls back to the application reference. Both use the existing document version, PDF hash, and blockchain checks. Existing PDFs and QR codes remain usable. No migration or live data change was required.
- The focused permit workflow, verification, rate-limit, and home suites passed 43 tests with 252 assertions on in-memory SQLite and a mocked blockchain registry. Coverage includes all five PDF layouts, the supported identifiers, and a mismatched PDF under an older reference. Pint and `git diff --check` passed.

## Permit upload file selection

- `permits/upload.blade.php` passes PDF, JPEG, and PNG extensions alongside MIME types to the existing upload component. The picker and drag-and-drop handler keep valid files even if the browser supplies no MIME type or reports a generic one. Laravel still validates the actual file type before comparing the PDF hash and blockchain record.
- The JavaScript handler checks passed for selection, drag-and-drop, and rejection of unsupported and oversized files. The focused Laravel suites passed 43 tests and 252 assertions, including rejection of a text file named with a `.pdf` extension. The configured database had no issued permits during the read-only check, so verification of the screenshot permit remains unconfirmed. No database changes were required.

## Smart Contract Management transaction recovery

- **Recover pending** queues confirmation checks for the active registry. The issuance and revocation jobs read the registry and verify saved receipts or recover matching transaction events. Recovery runs while issuance is paused and uses the on-chain event time when it confirms a transaction.
- **Retry failed transactions** also handles unsent permits and stalled submissions with a saved signature or error. It checks the previous attempt first. An unresolved hash is retained, the saved signature can be reused, and a verified reverted receipt moves the old attempt to history. The dashboard shows which action was requested or that no transactions qualify after redirect.
- Updated `SmartContractController`, the Smart Contract Management views, the existing issuance and revocation jobs, `BlockchainRegistry`, and `blockchain/scripts/registry-cli.js`. Reused admin authorization, job uniqueness, per-permit locking, queue dispatch, the shared confirmation and loading indicator, and operation auditing.
- The focused Laravel suites passed 38 tests with 191 assertions using in-memory SQLite and mocked registry calls. Six CLI receipt scenarios passed against a local JSON-RPC fixture, including confirmed issuance and revocation, a reverted receipt, an unconfirmed hash, and mismatched evidence. The fixture saw zero broadcasts. Pint, JavaScript syntax checks, and `git diff --check` passed.
- The read-only environment check found one confirmed record with a transaction hash and zero pending records or queued blockchain jobs. No live transaction, hosted database change, migration, or Solidity deployment was performed. Running workers need to reload the code when it is deployed.

## Public verification result preview

- The upload result shows document details and status history on the left and the verified PDF on the right. A single **Verify another permit** button opens a fresh form. It is right-aligned on wider screens and full width on narrow phones, where the preview follows the details. The public QR result keeps masked details and links to the existing PDF upload form.
- `PermitVerificationController::verify()` reuses `IssuedPdfPreview` to render the bytes from successful PDF uploads. The response remains private and non-cacheable. If rendering fails, the verified status and details remain visible with an inline message. Updated `permits/result.blade.php` and its shared layout. No migration, dependency, or hosted data change was needed.
- The focused verification, rate-limit, home, and security header suites passed 32 tests with 183 assertions. The in-app browser rendered an issued synthetic PDF at 1440 and 390 px and verified the QR-only upload link. The Vite build passed. A broader run reported three failures in the separate permit blockchain dispatch suite.
- After consolidating the result buttons, the verification suite passed 21 tests with 132 assertions and the Vite build passed again. The browser timed out during the button alignment check.

## Shared PDF upload and QR result layout

- The public result view now uses a narrower card and equally sized desktop columns. Document details reuse the read-only form input. The displayed fields omit the application reference, version, and issuing office. The official-site issuance note appears in the card footer.
- PermitVerificationController::resultPage() reuses the recorded blockchain relationship and explorer URL for the Blockchain Viewer above Status lifecycle. The QR result shows the original PDF upload action in the same preview panel. Verified uploads show the PDF. No migration, dependency, or hosted data change was needed.
- The focused verification, rate-limit, home, and security header suites passed 32 tests with 205 assertions. Pint, the Vite build, and Blade compilation passed. The in-app browser confirmed equal columns on both flows at 1440 px, upload stacking at 390 px, and navigation from the QR panel to the upload form using a synthetic permit.

## Public QR preview with personal details covered

- The QR result shows an image of the issued document's first page in the existing preview panel. It retains the original barangay branding, title, and permit number. The image body is covered on the server and the public Holder field displays Hidden. The original PDF upload action remains available.
- PermitVerificationController::show() calls IssuedPdfPreview::renderRedacted() for recognized valid, expired, or revoked records. The renderer checks the stored PDF hash and compares the issued header to a public-only rendering of the San Luis template before copying it into a fresh PNG. Missing files, hash mismatches, unrecognized layouts, or unavailable image tooling use the existing upload panel. No migration, added package, or hosted data change was needed.
- A feature test verifies that altering private PDF fields leaves the redacted image identical and that mismatched or unrecognized PDFs yield no image. The focused suites passed 49 tests with 329 assertions. Pint, Blade compilation, and the Vite build passed. All five current permit types rendered with their body covered using synthetic data. The browser checked the QR preview at 1440 and 390 px and confirmed that the upload action opens the verification form.

## Blockchain proof panel layout

- Extracted the existing citizen preview's blockchain proof panel into a shared Blade component. The public QR and upload results use the same layout with navy styling, an issuance badge, network and shortened hash above the divider, and a mint explorer button beside the issuance note. Narrow cards stack the contents. The full hash remains in the explorer link and tooltip.
- The public and citizen preview suites passed 26 tests with 258 assertions. Blade compilation and the Vite production build passed. The browser confirmed the panel content and explorer link on a synthetic upload result. The visual breakpoint check timed out. No database or verification logic changes were required.

## System theme on public verification

- The shared verification layout applies the system color preference before styles load and updates it when the preference changes. The Blockchain Viewer inherits the page theme and uses its existing light and dark colors. Both upload and QR results use the same layout. No database or verification logic changes were needed.
- The theme script passed simulated light and dark starts and live changes in both directions. The security header, home, and verification suites passed 32 tests with 215 assertions, including the theme script's nonce under enforced CSP. The Vite production build passed.

## Fixed light appearance on public verification

- The shared public verification layout now specifies a light color scheme, with white page and header backgrounds. The header uses the regular BarangayChain PH logo. The QR and upload Blockchain Viewer panels use their existing white styling.
- Chrome checked a synthetic QR scan and a full PDF upload under emulated light and dark device preferences. The page, header, and viewer stayed white in all four cases, and the four Blockchain Viewer screenshots matched pixel for pixel. The focused home, security header, and verification suites passed 31 tests with 213 assertions. Pint and the production build passed. No database or blockchain data changes were required.

## Citizen service request eligibility

- `ServiceRequestEligibility` loads the citizen's authorized requests and issued documents in bulk. `ServiceApplicationController` uses the same result for the services list, direct form access, and submission. A second submission check runs inside the existing transaction after the user and resident rows are locked.
- The citizen services Blade view keeps blocked cards visible with a disabled request button, a status or expiry notice, and a link to the existing application. The citizen route reuses the existing application controller, and blocked browser requests reuse the citizen error toast. Legacy documents without an expiry remain active while unrevoked.
- The eligibility, submission rate-limit, citizen modules, walk-in, and resident-linking feature suites passed 40 tests with 482 assertions on in-memory SQLite. The tests cover the eligibility states, direct GET and POST, owner and service isolation, bulk queries, and a request appearing between the initial read and the transaction recheck. Pint, Blade compilation, and the Vite production build passed. The walk-in PDF test needed a run outside the Windows sandbox to read its temporary images.
- This phase required no migration or hosted data change. The transaction recheck was tested in SQLite. A two-connection PostgreSQL concurrency test and a mobile browser check were outside this verification run.

## Citizen document reissue

- Citizens can request reissue from the document preview. Barangay Clearance and Certificate of Residency are enabled in `config/barangay_services.php`. A type can override the 30-day default window. Eligibility uses Manila dates and requires verified identity, document ownership, a current, blockchain-confirmed original, and no open reissue for that document.
- The citizen controllers and Blade views reuse the document preview, shared modal, loading buttons, upload field, application persistence, private supporting-document storage, and request tickets. Staff Permit Management shows All, Request, and Reissue with server-side search, status filters, and ascending or descending submission dates. My Applications lists requests awaiting a decision or with a closed outcome other than approval. My Documents identifies replaced originals.
- The service request migration adds `request_type` with a `new` default and an optional foreign key to the original issued document. Staff use the existing permit review flow. The issuance job saves blockchain confirmation and marks the original replaced in the same database transaction, then queues the original's on-chain revocation.
- The focused feature and regression run passed 96 tests with 873 assertions on in-memory SQLite and mocked blockchain calls, including QR image rendering with the installed Poppler executable. The run covers eligibility, the opening-date boundary, ownership, duplicates, list query combinations, the old PDF during pending confirmation, and replacement after confirmation. Pint, Blade compilation, and the Vite build passed.
- The migration remains pending on hosted Supabase. No live blockchain transaction was sent. PostgreSQL concurrency and browser interaction were outside this verification run.

### Permit Management list controls

- Moved All, Request, Reissue, and submission-date sorting from My Applications to Permit Management. The staff controller and permit table reuse the existing tab toolbar, Filter menu, sort select, and pager. The server applies search and status before pagination and keeps those values when changing tabs, sort, or page.
- Restored the citizen applications list and its normal submission redirect. Citizens still see pending reissues there and can request reissue in My Documents. The relocation uses the existing request type migration.
- The focused regression run passed 26 tests with 327 assertions. The final Filter menu and reissue run passed 9 tests with 130 assertions. Pint and the Vite build passed. The broader staff run still reported the dashboard recent-permit ordering and user role validation failures.

## Walk-in form navigation

- The shared application form renders Back using the entry controller's named route. For admins and staff, the first step returns to the current resident's walk-in service picker. For citizens, it returns to Services. Later steps and privacy Cancel stay within the form.
- Walk-in submission errors redirect to the named walk-in form and preserve input. Successful submissions open the staff acknowledgment. The breadcrumb, permission middleware, and database required no changes.
- Updated the service application controller, shared create view, and the walk-in and citizen submission feature tests. The focused run passed 38 tests with 493 assertions. Pint, the Vite build, and `git diff --check` passed.

## Admin table date filters and sort

- Date and Newest/Oldest controls cover Users, Resident Registry, Service Requests, Identity Verification, Document Authentication, Blockchain Ledger, Audit Logs, both Communications tabs, Contract Deployment History, Dashboard Recent Permit Requests, and the Reports blockchain transaction list.
- The shared Blade controls reuse the table toolbar, search, status filter, pager, and loading button. Date ranges use inclusive Manila days. Database queries apply filters and stable date order before pagination or the existing preview limits. Report transaction dates narrow the selected report period. Rows with missing dates follow dated records, and the existing user, audit, and document date links remain supported.
- No migrations, dependencies, hosted data changes, or on-chain operations were required. Ticket search uses citizen and reference fields. Ticket message bodies remain encrypted.

- The focused in-memory SQLite run passed 115 of 118 tests with 1,104 assertions. Two directory display assertions and one permit processing-history label assertion failed. Vite, compiled Blade syntax, the JavaScript checks for date boundaries, popover placement and sort submission, and `git diff --check` passed. The phase was verified locally with synthetic data.

### Files changed for admin date and sort controls

**Laravel queries and validation**

- `app/Exports/AuditLogsExport.php`
- `app/Http/Controllers/Admin/AuditLogController.php`
- `app/Http/Controllers/Admin/BlockchainLedgerController.php`
- `app/Http/Controllers/Admin/ContactMessageController.php`
- `app/Http/Controllers/Admin/DashboardController.php`
- `app/Http/Controllers/Admin/DocumentAuthenticationController.php`
- `app/Http/Controllers/Admin/IdentityReviewController.php`
- `app/Http/Controllers/Admin/PermitController.php`
- `app/Http/Controllers/Admin/ReportController.php`
- `app/Http/Controllers/Admin/ResidentController.php`
- `app/Http/Controllers/Admin/SmartContractController.php`
- `app/Http/Controllers/Admin/UserController.php`
- `app/Http/Requests/Admin/ReportFilterRequest.php`
- `app/Services/DashboardDataService.php`
- `app/Services/ReportService.php`
- `app/Support/AdminTableQuery.php`

**Table components and frontend behavior**

- `resources/css/app.css`
- `resources/js/global/table-details.js`
- `resources/views/components/partials/live-sync.blade.php`
- `resources/views/components/tables/date-filter.blade.php`
- `resources/views/components/tables/filter.blade.php`
- `resources/views/components/tables/pager.blade.php`
- `resources/views/components/tables/query-fields.blade.php`
- `resources/views/components/tables/sort.blade.php`
- `resources/views/components/tables/toolbar.blade.php`

**Admin views**

- `resources/views/admin/audit-logs/index.blade.php`
- `resources/views/admin/audit-logs/partials/table.blade.php`
- `resources/views/admin/blockchain-ledger/partials/table.blade.php`
- `resources/views/admin/dashboard/index.blade.php`
- `resources/views/admin/dashboard/partials/recent.blade.php`
- `resources/views/admin/document-authentication/partials/table.blade.php`
- `resources/views/admin/identity-verifications/partials/table.blade.php`
- `resources/views/admin/permits/partials/table.blade.php`
- `resources/views/admin/reports/partials/filters.blade.php`
- `resources/views/admin/reports/tabs/verification.blade.php`
- `resources/views/admin/residents/index.blade.php`
- `resources/views/admin/smart-contracts/index.blade.php`
- `resources/views/admin/smart-contracts/partials/content.blade.php`
- `resources/views/admin/tickets/partials/table.blade.php`
- `resources/views/admin/users/partials/table.blade.php`

**Regression tests and progress log**

- `docs/development-progress.md`
- `tests/Feature/Admin/UserControllerTest.php`
- `tests/Feature/AdminTicketInboxTest.php`
- `tests/Feature/Audit/AdminAuditLogTest.php`
- `tests/Feature/Verification/AdminBlockchainLedgerTest.php`
- `tests/Feature/Verification/AdminDocumentAuthenticationTest.php`

### Automatic admin table search

- The shared `tables/live-search.blade.php`, `tables/card.blade.php`, `tables/toolbar.blade.php`, and `global/table-details.js` restore search-as-you-type across Users, Resident Registry, Service Requests, both Verification lists, Blockchain Ledger, Audit Logs, and Communications. Search waits 300 ms after typing, refreshes the database results in place, and retains applied filters and keyboard focus. The Users table refreshes the record data for its dialogs, and Audit Logs retains the search when switching categories.
- Vite, Blade compilation, and a JavaScript interaction check passed. In-memory SQLite passed 81 of 84 feature tests with 862 assertions. The same two directory display assertions and one permit processing-history assertion failed. In-app browser validation timed out connecting to the synthetic local fixture.

### Document actions and service cards

- Removed the staff reissue dialog from admin/permits/review.blade.php. Moved eligible resident requests from citizen/documents/partials/preview.blade.php to partials/table.blade.php using components/tables/action.blade.php, ServiceRequestEligibility and the existing request modal. Updated ServiceRequestController::previewDocument, citizen-document-preview.js and DocumentReissueTest.
- Updated citizen/services/index.blade.php for full-width single actions and equal paired buttons. Corrected local PDFTOPPM_PATH after a runtime update. The installed path is version-specific. Laravel rendered a synthetic PDF to PNG. No schema changes.
- Vite passed. Focused SQLite run passed 45/47 with 489 assertions. StaffPermissionsTest failures concern recent dashboard requests and role selection. Browser layout verification pending.

### Citizen request history in the directory View modal

- Updated routes/web/admin.php, Admin/UserController::requestHistory, admin/users/view-user.blade.php and the new admin/users/partials/request-history.blade.php. Added coverage in tests/Feature/Admin/UserControllerTest.php.
- Reused visibleToCitizen, issuedDocuments, AdminTableQuery, the admin modal, loading indicator, badges and table actions. History requires users.view and permits.review. Accountless walk-ins also require residents.view. No schema or live data changes.
- Vite build and modal JavaScript syntax passed. In-memory SQLite history tests passed 2/2 with 26 assertions. UserControllerTest passed 21/23 with 177 assertions. Existing directory assertions for Open full resident profile and Citizen remain unresolved. Browser layout verification pending.

### Request history filters and mobile layout

- Updated admin/users/view-user.blade.php and admin/users/partials/request-history.blade.php to reuse tables.filter, date-filter, sort, table and row. Controls align to the right and wrap on narrow screens. Stacked rows retain all seven fields below 640px.
- Updated UserControllerTest to check the replacement sign-in action and both citizen roles instead of requiring the retired profile link and rejecting a fixture name. No controller, database or shared component changes in this refinement.
- In-memory SQLite UserControllerTest passed 23/23 with 201 assertions. Vite, JavaScript syntax and simulated filter, date apply, pagination and clear checks passed. Visual browser verification remains pending.

### Compact citizen history and permit review

- Updated admin/users/partials/request-history.blade.php to use automatic column sizing, compact spacing and five columns with request type under the service. Reused stacked mobile rows, badges and the View link. UserController::requestHistory no longer loads documents for the list.
- PermitController::show displays the request type and available approval, issue and expiry dates alongside existing submission details in Manila time. No database changes.
- UserControllerTest passed 23/23 (208 assertions) including the View destination and expiry. PermitWorkflowTest passed 16/16 (109 assertions) on isolated SQLite. Vite and git diff --check passed. Browser sizing remains unverified.

## 2026-12-13 — Blockchain Phase 1 readiness assessment

- Updated docs/blockchain-deployment.md and this log. Reused PermitRegistry, Laravel configuration, contract_deployments, the queue tables and existing test suites. No application, schema or live data changes. No transactions submitted.
- Read-only checks confirmed the successful Sepolia deployment, matching runtime, current owner, authorized funded issuer, unpaused registry and one matching active synchronized Supabase row. One local worker was visible. Zero queued or failed jobs at inspection. Database retry interval 150 seconds, permit job timeout 120 seconds.
- Hardhat passed 33 tests. PHPUnit on isolated SQLite ran 82 tests with 516 assertions, 79 passed, one failure and two errors. PHPUnit also flagged one risky test. PermitBlockchainDispatchTest attempts approval directly on pending applications without assigned review. DocumentIssuer::issue requires PROCESSING and checks reviewer assignment. Approval never reaches the intended blockchain scenarios.
- Pending approval for a focused test correction and rerun. Preserve reviewer authorization. Public source verification, Hostinger worker operation and live synthetic issuance, verification and revocation remain unconfirmed.

## 2026-12-13 — Blockchain Phase 1B completed

- Updated tests/Feature/Verification/PermitBlockchainDispatchTest.php and this log. All four scenarios use the existing start-review route and check the assigned reviewer and processing status before approval. The outage scenario mocks the versioned registry lookup and checks the stored failure, absent transaction hash and absent confirmation time.
- Isolated SQLite with mocked blockchain calls passed 4/4 dispatch tests (43 assertions) and 82/82 in the broader regression run (548 assertions). PHPUnit reported no risky tests on rerun. The earlier summary did not identify the risky test or its cause. Pint formatted the test file. git diff --check passed.
- No application, authorization, schema or live data changes. Live Sepolia lifecycle testing using synthetic data awaits separate approval. Hostinger worker operation and explorer source verification remain open.

## 2026-12-13 — Phase 2 synthetic Sepolia lifecycle

- Updated docs/blockchain-deployment.md and this log. Reused deployment synchronization, DocumentIssuer, RecordPermitOnBlockchain, RevokePermitOnBlockchain, PermitVerification, the QR route and ledger view. No application or schema changes. Isolated SQLite and private local files only. Two public Sepolia transactions consumed test ETH.
- Confirmed issuance in block 12326214 and revocation in 12326221. Both receipt events matched the document ID. The PDF digest matched the issuance event. Original PDF and local QR status changed from valid to revoked. The modified PDF remained invalid. Both links rendered in the isolated ledger.
- Direct job execution and a simulated local revocation did not exercise the hosted staff workflow. Public phone scanning, Hostinger worker operation, hosted database integration and Etherscan page visibility remain unverified. See the deployment record for the exact scope and transaction evidence.

## 2026-12-13 — Phase 3A beta permit safeguards

- .env.example and config/app.php define PERMIT_MODE independently of APP_ENV. The default is beta. Only official selects standard numbering. Unknown modes block issuance. Use separate databases and storage for hosted beta and official operation. No migration or historical conversion was performed.
- app/Models/ServiceRequest.php and IssuedDocument.php use the stored PERMIT-BETA- prefix and Manila date. app/Services/DocumentIssuer.php checks the mode before rendering and prevents cross-mode replacements. BlockchainRegistry.php limits beta permits to Sepolia and blocks Mainnet writes in beta even when the Mainnet switch is enabled. IssuedPdfPreview.php accepts both number formats while retaining hash and pixel checks.
- resources/views/permits/san-luis.blade.php and pdf.blade.php include warnings, watermarks and beta footers before hashing. result.blade.php distinguishes database QR matches from verified uploads and retains invalid, expired and revoked statuses.
- Tests updated in tests/Feature/Verification/PermitWorkflowTest.php, PermitVerificationTest.php, PermitBlockchainJobsTest.php and tests/Feature/Citizen/DocumentReissueTest.php. Final SQLite regression run with mocked blockchain passed 92/92 (674 assertions), including the corrected citizen QR expectation. Pint and git diff --check passed. Both sample templates rendered on one page. The San Luis sample QR decoded to the expected synthetic URL.
- Existing unprefixed samples retain their previous presentation. Keep those separate from official records. Phase 3B staff and citizen notices, hosted HTTPS QR scans and environment isolation remain pending. No live transactions, Supabase writes or smart contract changes.

## 2026-12-13 — Phase 3B staff and resident beta safeguards

- Added resources/views/components/partials/beta-notice.blade.php to the admin and citizen layouts and document previews. Updated admin/permits/review, admin/document-authentication/index and partials/table, citizen/documents/partials/table and preview, citizen/applications/partials/table, components/blockchain-proof and resources/js/global/citizen-document-preview.js. Reused existing badges, confirmation dialog, loading buttons, validated document version and print counter.
- Citizen/ServiceRequestController::printApplication and recordPrint require acknowledgment on beta copies before a download is counted or a staff print is returned. Admin/PermitController::recordRelease checks acknowledgment on the locked beta document before writing the simulated release with the actual actor and timestamp. Existing unprefixed records keep their previous behavior. Keep real records out of the beta environment.
- Expanded PermitWorkflowTest and AdminDocumentAuthenticationTest. SQLite regression run passed 116/116 (1,066 assertions) with mocked blockchain. Pint, ten changed Blade template compilation and syntax checks, Vite build and git diff --check passed.
- Playwright with headless Chrome used synthetic Laravel responses and intercepted requests at 1280x800 and 375x800. Verified banners, approval, mobile View Details, download cancel and recovery after an intentional 422, print cancellation and simulated release submission. My Applications filters out approved permits so its fallback direct action was not exercised in Chrome.
- No schema changes, live Supabase writes or blockchain transactions. Still pending separate hosted beta storage and database, HTTPS QR scan, deployment worker verification and real-device checks.

## 2026-12-13 — Phase 4A Hostinger beta hardening

- Updated Dockerfile and compose.hostinger.yml. Render retains the default all-in-one command, existing migration switch and PORT behavior. Hostinger uses the same image build with CLI PCNTL, separate web, worker and scheduler services, a 180-second stop grace period, 120-second worker timeout and 150-second retry interval. Reused Laravel queue jobs, schedule, health route and deployment synchronization.
- Updated .dockerignore, .env.example and config/database.php. Hostinger uses a dedicated external beta env file and project reference, Sepolia only and verify-full with a mounted CA. The startup check validates configuration before running the service. Added docs/hostinger-deployment.md for isolated setup, review, startup and recovery.
- Compose resolved three services using synthetic settings. All 20 offline configuration checks and five stubbed startup path checks passed. Git Bash syntax, Pint, git diff --check and 27 SQLite deployment and blockchain tests (112 assertions) passed. The offline checks used a stand-in file for CA readability. They did not test actual certificate trust, network connectivity or signer permissions.
- Blocker: Docker Desktop Linux engine unavailable. Docker build --check could not connect. Build and run both image variants in isolation before release. Confirm separate beta credentials, issuer authorization, actual TLS connection, reverse proxy, worker shutdown, scheduled processing, backups and hosted smoke tests. No changes to Render, DNS, running services, live data, schema, wallet credentials or blockchain. No push or public deployment.

### Phase 4B.1 — Blockchain monitoring (2026-12-13)

- Added BlockchainHealthService. AppServiceProvider and routes/console.php record separate default queue and scheduler signals using Laravel cache. Hostinger Compose specifies database cache. Keep the three services on the same beta cache and isolate Render. Missing signals show Unknown. A heartbeat alone cannot confirm a transaction.
- Updated config/blockchain.php and .env.example with defaults of five minutes for heartbeat warnings, over ten minutes for overdue submissions and 0.01 ETH for the issuer reserve warning.
- Updated SmartContractController, DashboardDataService and admin smart-contracts content, dashboard stats and blockchain-ledger table partials. Reused registry recovery scope, recorded operation timestamps, existing permissions and cached contract checks. Refresh Smart Contract Management for current issuer information. Dashboard wallet warnings depend on the short-lived contract cache. No automatic retries or persistent alerts.
- Updated SmartContractControllerTest, AdminDashboardTest and AdminBlockchainLedgerTest. Together with PermitBlockchainDispatchTest, 33 tests passed with 243 assertions on in-memory SQLite. Vite build, service Pint and git diff --check passed. Playwright at 375 and 1280 px showed overdue and low balance warnings and a recent worker after refresh with synthetic responses. No browser errors observed.
- Pending hosted checks include PostgreSQL aggregates, shared cache, worker and scheduler signals and a Sepolia receipt. Prior Docker engine blocker remains unverified. No migrations, live changes, blockchain writes or deployment.

### Phase 4B.2 — Persistent blockchain alerts (2026-12-13)

- Added app/Notifications/BlockchainHealthAlert.php. Updated app/Services/BlockchainHealthService.php, routes/console.php and app/Http/Controllers/Admin/SmartContractController.php. Every minute the scheduler checks worker activity and active deployment failed and overdue counts. Verified contract page checks update pause and issuer reserve notices. Unknown checks leave the corresponding alert unchanged.
- Reused database notifications, admin bell and inbox. Updated app/Models/User.php, app/Http/Controllers/Admin/NotificationController.php and resources/views/layouts/admin.blade.php to enforce contracts.view on admin list, count and read operations. Active administrators and permitted staff get one notice per condition transition. Recipient row locks serialize updates and history tracks recovery separately from read status.
- Updated tests/Feature/AdminNotificationTest.php and tests/Feature/Admin/SmartContractControllerTest.php. Six suites covering notifications, dashboard, contract management, ledger and dispatch passed on isolated SQLite (42 tests, 316 assertions). No migrations, dependencies, live writes, blockchain submissions or deployments.
- Pending hosted checks include PostgreSQL concurrency, scheduler execution, real worker signals and Sepolia status. A stopped scheduler cannot alert on itself. Wallet and pause checks depend on contract page activity. Monitor per-user notification history query cost as volume grows.

### Phase 4C — Panel demonstration evidence (2026-12-13)

- Updated docs/blockchain-deployment.md and this log only. Reused the existing synthetic sample, contract artifact, Laravel verification and admin suites, Hardhat contract and CLI tests. No schema, application, deployment, hosted data or signing changes.
- 114 Laravel tests passed with 831 assertions using in-memory SQLite. All 33 Hardhat tests passed on local networks. Coverage included issuance, public verification, altered files, duplicate prevention, recovery, revocation, monitoring and alerts.
- Read-only Sepolia checks confirmed chain ID, runtime, both successful receipts, event identity and issuance digest. Historical verification returned valid and mismatch at block 12326214, then revoked at 12326221 and latest. No new transactions.
- Pending hosted browser approval, real queue execution, phone scan, original and altered PDF checks, hosted revocation and feedback. The historical sample uses beta.invalid and cannot demonstrate hosted QR access.

### Phase 5 — Render public checks (2026-12-13, partial)

- Tested https://barangaychainph.onrender.com over HTTPS. The first /up request returned 200 after 29.6 seconds. Render showed a wake-up screen before /verify loaded. The verification form and unknown QR result fit a narrow browser viewport. The isolated Phase 4C UUID produced the expected no-match response. The sign-in page loaded. No physical phone scan or hosted PDF authentication yet.
- GitHub main was 9aedffd, two commits behind local e7b1f1c. Remote main lacks config/app.php permit_mode. Monitoring and alerts remain local. Render's deployed revision is unverified. Confirm the beta safeguards, synthetic recipients, isolated data and Sepolia configuration before issuance. Awaiting authorized test access for admin and worker checks.
- Only this log changed for Phase 5. No deployment, schema changes, application submissions or blockchain transactions initiated.

### Phase 5 — Signed-in Render checks (2026-12-13, partial)

- The admin dashboard and Smart Contract Management loaded. The configured registry matches Phase 4C, chain 11155111 was connected, recording was enabled, and the authorized issuer had approximately 0.03093 test ETH. Pending, submitted, failed and paused blockchain counts were zero. No worker or scheduler heartbeat panel was visible.
- Two existing confirmed ledger entries independently matched successful Sepolia DocumentIssued receipts at blocks 12321323 and 12316532. Both event digests returned Valid at the time of the read-only RPC check. This checks registry state only. Original PDFs were not compared.
- One pending application had no visible test designation. No application was changed. The main branch approval notification can send email. Its reissue action revokes the previous document and creates a replacement. Verify a dedicated synthetic request and beta safeguards before exercising either action. Hosted worker execution, mobile scan and PDF tests remain pending.

### Phase 5 — Local review (2026-12-13)

- Switched to https://barangaychainph.test per user direction. No push or deployment. Keep the existing request untouched and use a new synthetic request later.
- Herd served login and verification. The browser reported a Vite live reload WebSocket error. Local settings point to remote Supabase and SMTP. Admin sign-in is separate from Render.
- Isolated in-memory SQLite run passed 114 tests and 831 assertions. Synthetic admin HTML included the beta banner, three alerts and one additional recovery notice after the worker resumed. No hosted issuance or real notifications tested.

### Phase 5 — Local authenticated review (2026-12-13)

- Started Herd after connection refusal. The local admin dashboard loaded all four sections. Beta notice, ledger links and Smart Contract Management refresh worked. Sepolia was connected, recording enabled and issuer authorized. Pending, submitted, failed, paused and overdue counts were zero.
- Worker heartbeat was recent. Scheduler remained Unknown after refresh. No active PHP schedule worker was observed. An isolated schedule listing showed both blockchain tasks registered every minute. The full scheduler also runs retention and account cleanup, so it was left stopped with remote Supabase configured. Vite reported WebSocket errors. Fresh synthetic issuance and revocation remain pending. No push or deployment.

### Phase 5A — Local environment readiness (2026-12-13)

- Updated vite.config.js to allow the lowercase Herd hostname barangaychainph.test. Verified WebSocket connection with Node and the browser after reproducing an abnormal close. Vite build passed. No host wildcard or token bypass.
- Tested the existing scheduled heartbeat and processing callbacks at five simulated times with SQLite in memory, array cache and synthetic admin. Scheduler stayed Recent and an overdue worker generated one alert followed by one recovery without duplicates. The real local scheduler remains Unknown. Avoid running the full schedule against shared Supabase during isolated testing.
- Local dashboard loaded four sections and the beta notice. Dashboard and Smart Contract Management fit mobile and desktop widths. Refresh worked at 375 CSS pixels. No browser warnings or errors observed during the recheck. Dashboard, notification and contract suites passed 29 tests with 222 assertions.
- No schema change, permit action, GitHub push or deployment. Phase 5B requires a fresh synthetic request and an isolated environment.

### Phase 5B — Synthetic issuance and revocation (2026-12-13)

- Updated docs/blockchain-deployment.md with public receipt links and verification evidence. Used isolated SQLite, local PDFs, array mail and two one-shot Laravel database queue runs. The first sandbox PDF render failed on image access before any blockchain submission. A fresh isolated run using Herd PHP succeeded.
- Beta PDF and embedded QR verified. Sepolia issuance and revocation succeeded at blocks 12327600 and 12327604. The original and QR went from valid to revoked. A modified copy remained invalid. Admin ledger showed both links and revoked status. No failed or pending jobs remained. Replacement stayed local.
- No project code or shared schema changes, existing permit actions, Render changes or GitHub push. Hosted browser approval, physical phone scan and ongoing worker operation remain unverified.

### Phase 5C — Pre-release review (2026-12-13)

**Hold the real-user beta.** Review only. No application fixes, lockfile edits, staging, push, hosted migrations or deployment. The user will push after review.

- Release contents. Git reported app/Services/BlockchainHealthService.php and app/Notifications/BlockchainHealthAlert.php as untracked. Include both with the tracked integration changes. Review the separate dashboard recent.blade.php removal of date and sort controls. A clean checkout must contain all required files.
- Credential review. Checked 662 text files for common secret patterns and compared 14 selected local credential values against tracked and nonignored candidate files and the two unpublished commit diffs. No exact matches. This does not cover unknown keys, older history, server settings or provider logs. Both environment files are ignored. Do not reuse developer settings (debug enabled and unencrypted sessions) on a public host.
- Production dependency audits. Composer reported 40 advisories (3 high, 31 medium, 6 low). High entries affect laravel/framework 13.40.0 (GHSA-c25c-x5r7-2v5m) and phpseclib 4.0.3 (GHSA-q4pw-cp3q-jxmp and GHSA-f6hj-qcr5-v472). npm reported one high package in the frontend tree and two in blockchain including the ethers dependency path. Both trees include affected ws versions (8.22.0 and 8.21.0, GHSA-37g9-w4hg-h9qr). Update compatible lockfiles, review remaining advisories, rerun audits and regression tests. The reports identify affected versions, not confirmed exploitability.
- SQLite security, permissions, storage, audit and notifications run. 66 tests, 59 passed, 3 assertion failures, 2 errors, 2 PostgreSQL-only skips, 349 assertions. StaffPermissionsTest expects resident names on the dashboard and citizen creation through a staff/admin endpoint. AdminAuditLogTest expects Status Changed in processing history. AuditLoggingTest posts approval and rejection directly from Pending. An isolated temporary copy with start-review and Processing as the prior status passed both decisions and 14 assertions. Reconcile tests with intended access and audit behavior without weakening permissions or exposing names.
- Dockerfile check passed and Compose resolved app, worker and scheduler with synthetic settings. Render image built and passed offline autoload, manifest, contract artifact, Node syntax, four contract routes and two scheduled blockchain registrations. Render lacks PCNTL. Review queue timeouts and automatic migration settings before deploying. Ensure the dedicated beta issuer differs from the owner and Render signer. Verify private storage, database access policies, temporary URLs, TLS, backups, test mail, scheduler and worker behavior on the intended beta environment before inviting users.
- PostgreSQL 17. Fresh migrations succeeded in disposable loopback-only containers. The first mixed-driver run produced three passes and two SQLite-specific failures with a PostgreSQL URL override. Both PostgreSQL-only tests then passed separately (33 assertions). The security:check-rls command correctly failed because public.data_subject_requests and public.permit_revisions have RLS disabled. This violates docs/security-rls.md. Check grants and add a forward migration with regression coverage before beta. No live Supabase state was inspected or changed.
- Hostinger image also built. Offline smoke checks passed for autoload, PCNTL on CLI, synthetic configuration, scheduler without signing key and rejection of missing worker issuer key. CA file readability only was tested. Docker Desktop started locally and both review images are retained under barangaychainph:review5c-0 and review5c-1. No external deployment.

### Phase 5D — Private request tables (2026-12-13)

- Added database/migrations/2026_12_13_000001_secure_data_subject_requests_and_permit_revisions.php. Reused App\Support\Rls::enable and the existing resident link table grant pattern. PostgreSQL enables RLS and revokes direct table and ID sequence privileges from PUBLIC and any existing anon and authenticated roles for data_subject_requests and permit_revisions. Rollback intentionally keeps protections. Other drivers skip these PostgreSQL statements.
- Updated tests/Feature/Security/SecurityCheckRlsTest.php to require both tables, RLS flags, both sequences and no direct grants to client roles. Fresh and upgrade PostgreSQL 17 runs each passed 3 tests with 43 assertions. Both returned an all-enabled public base table report. The disposable upgrade started with both gaps, populated rows, simulated API roles and grants. Effective grants were removed, both rows including foreign keys stayed unchanged, and repeated application and down retained protections.
- SQLite security and resubmission run passed 12 tests with 91 assertions and 3 PostgreSQL-specific skips. Pint passed. No live migration, hosted changes, push or blockchain transaction. Include the new migration when committing. Verify the Laravel database role and actual Supabase grants before deployment. Prior dependency and regression review findings remain open.

### Phase 5E — Dependency security updates (2026-12-13)

- Updated composer.lock within existing constraints. Laravel 13.46.0, Guzzle 8.7.0, guzzlehttp/promises 3.2.0, guzzlehttp/psr7 3.6.1, CommonMark 2.10.12, Carbon 3.15.2, phpseclib 4.0.4, laravel/mcp 1.4.0 and Pint 1.32.3. No PHP packages added or removed in the lockfile. Composer install reconciled five local-only spreadsheet and ZIP packages absent from the lockfile after a backup outside the repository. Composer audit including development packages went from 42 advisories to zero. PHP platform checks passed. Composer validation retained existing warnings about exact DOMPDF and S3 adapter constraints.
- Updated package-lock.json and blockchain/package-lock.json to ws 8.23.2. blockchain/package.json overrides only the affected ws 8.21.0 beneath ethers 6.17.0. Use npm ci inside blockchain when updating an existing checkout. A normal install reported the patched version but left old files. Confirmed the resolved version after npm ci in development and production-only installs. Frontend audit and build passed. Blockchain runtime audit reported zero vulnerabilities.
- Blockchain development audit still reports 18 affected packages (13 high, 5 moderate) through Zod, Glob and Minimatch. Current Hardhat and plugin dependencies require Zod 3, Mocha uses Glob 13 and Minimatch 10, and TypeChain pins Glob 7.1.7. Avoid forced incompatible major upgrades. Revisit upstream compatibility before running untrusted inputs. Rebuild the release images from the new locks before rollout.
- Focused SQLite regression run passed 126 tests with 922 assertions and skipped 3 PostgreSQL checks. All 3 passed separately with 43 assertions after fresh PostgreSQL 17 migrations. Every public base table had RLS enabled. 33 local Hardhat tests passed after clean install. The 5 earlier staff permission and audit test issues remain outside this targeted run. No contract, application logic, live data, external blockchain transaction, push or deployment changes.

### Phase 5F — Permission and audit regression fixes (2026-12-13)

- Resolved all five failures from Phase 5C in tests only. StaffPermissionsTest verifies dashboard access, omitted resident names, blocked citizen creation through the employee endpoint and permitted edits to an existing citizen. AdminAuditLogTest and AuditLoggingTest now start review before inspecting history or submitting decisions. Approval and rejection assertions check both transitions, reviewer, outcome and event timestamps.
- Extracted the existing PermitBlockchainDispatchTest review helper into tests/Concerns/StartsPermitReview.php for reuse. No production permissions, schema or live records changed.
- Focused SQLite run passed 113 tests with 791 assertions. The three PostgreSQL-only checks passed separately with 43 assertions on disposable PostgreSQL 17. Every public base table had RLS enabled. Pint and whitespace checks passed.
- Next review should include the four untracked release files, updated image builds and remaining development-only advisories. The user retains control of the push. No deployment or hosted migration performed.

### Phase 5G — Local pre-push review (2026-12-13)

**Hold the release.** The full PHP suite is not green. This phase updated only this log and the Render checklist in docs/blockchain-deployment.md. No staging, commit, push, hosted migration, blockchain write or deployment. The existing request was untouched.

- Reviewed the working tree against local origin/main, including two unpublished commits. Git listed 60 changed tracked files and four untracked files. Include app/Notifications/BlockchainHealthAlert.php, app/Services/BlockchainHealthService.php, database/migrations/2026_12_13_000001_secure_data_subject_requests_and_permit_revisions.php and tests/Concerns/StartsPermitReview.php. Confirm the dashboard recent.blade.php removal of date and sort controls is intentional. The images built from this working tree include untracked files. A push containing only existing commits will omit local changes.
- All 34 changed non-Blade PHP files passed syntax checks. Git whitespace checks passed. No exact matches for 14 selected local credential values across candidate files and unpublished commit diffs. This is a limited check. Composer and frontend audits reported zero advisories. Blockchain production audit reported zero. Development still reports 13 high and 5 moderate affected packages.
- Full SQLite PHPUnit run: 581 tests, 569 passed, 7 failed assertions, 1 error, 4 skipped, 4,841 assertions. Separate disposable PostgreSQL 17 migration and security run passed 3 tests with 43 assertions and all public tables had RLS enabled. The QR privacy preview test passed separately. All 6 JavaScript and 33 isolated Hardhat tests passed.
- Seven assertions and one error reproduced in a targeted rerun. AuditLogsExportTest expects the older heading/row shape. LoginControllerTest (two cases) and PurgeDeactivatedAccountsTest expect old help text after the generic credentials error. OtpAuthenticationTest expects a phone number on the citizen dashboard. ProfileAndEmployeeLoginTest expects different security heading capitalization. StaffIdentityReviewAccessTest expects client-only search while IdentityReviewController filters on the server. MovePhoneToUsersMigrationTest inserts a fixture missing citizen_profiles.resident_number. Confirm intended behavior and downstream assertions before changing tests. Keep existing privacy, authorization and data constraints.
- Updated local Docker builds barangaychainph:review5g-0 and review5g-1 passed autoload checks and lacked a root .env. Both reported Laravel 13.46.0 and ws 8.23.2. Offline Render startup with disposable SQLite returned HTTP 200 on /up, /login and /verify, 302 on /admin/dashboard and Recent worker and scheduler signals. Offline Hostinger preflight with synthetic settings validated PCNTL, keyless scheduler and rejection of a missing worker signer. No external TLS, Supabase, storage, mail or public-host tests were performed. Use the deployment checklist before any manual push or rollout.

### Phase 5H — Pre-push regression fixes (2026-12-13)

- Restored generic help for failed credentials in resources/views/auth/login.blade.php inside the existing lockout wrapper alongside the shared form errors. LoginControllerTest and PurgeDeactivatedAccountsTest passed unchanged.
- Updated tests/Unit/Exports/AuditLogsExportTest.php to check all nine columns, the historical actor after an account rename and Manila time. Updated tests/Feature/Auth/MovePhoneToUsersMigrationTest.php with distinct resident numbers and tests/Feature/Auth/OtpAuthenticationTest.php to check the phone-only greeting and absence of raw digits.
- Updated tests/Feature/ProfileAndEmployeeLoginTest.php to check shared security controls and the unverified editing restriction. Updated tests/Feature/StaffIdentityReviewAccessTest.php for server filtering, pagination and exclusion of a matching draft.
- SQLite in memory passed 578 of 581 with 4,930 assertions and zero failures. Three PostgreSQL-only checks skipped here passed separately in 5G. Focused rerun including permit verification and the strengthened draft fixture passed 63 of 66 with 535 assertions and the same three skips. Git whitespace check passed.
- No schema changes, staging, push, deployment or live data operations. Review four untracked files and remaining 5G release checklist before manual push. Hosted synthetic testing remains pending.

### Phase 5I — Manual release preparation (2026-12-13)

- Reviewed the four untracked files. BlockchainHealthService checks active recipients and contracts.view under a lock. BlockchainHealthAlert uses database notifications with hashed scope. The PostgreSQL migration tightens table and sequence access with no rollback grants. StartsPermitReview exercises the existing route and checks status and reviewer.
- Updated docs/blockchain-deployment.md with commit checks, build precautions and a fresh controlled citizen reissue workflow using three receipts. Reviewed Docker startup, permit mode, PDF markings and replacement processing. No application, dependency, database or deployment changes.
- HEAD e7b1f1c on main contained only the three lockfiles of the seven required paths checked. Include the four untracked paths and intended edits before pushing. Review the dashboard control removals. Confirm target settings, backup, migration approval, issuer and notification isolation before live testing.
- npm blockchain production audit found zero. Full audit flagged 13 high and 5 moderate affected packages including transitive findings from zod, glob and minimatch. Hardhat is used before pruning. Assess major version changes in isolation. Phase 5H results stand. No new PHP test run for documentation only.

### Digital ID photo (2026-12-13)

- Updated resources/views/citizen/identity-verifications/digital-id.blade.php to use the verification selfie and existing initial fallback. Removed the profile link. Profile editing and database unchanged.
- IdentityVerificationPhotoTest and Citizen/ProfileControllerTest passed (4 tests, 68 assertions). Card display checked in source only.

### Friendly browser and AJAX errors (2026-12-13)

- Added centralized 401, 403, 404, 419, 429 and 500 handling in bootstrap/app.php, a routes/web.php fallback, and intended redirects in LoginController, OtpController and GoogleController. Reused the role dashboards, Laravel sessions, existing authorization and production debug guard. No database changes.
- Added components/feedbacks/error-modal.blade.php to home and the admin, app, citizen, guest, legal and permit-verification layouts. Help inherits citizen. Used native dialog focus and Escape handling with existing Tailwind colors and resources/js/app.js fetch and XHR hooks. Public verifier rate limits and failed fallback destinations retain their status with a standalone warning.
- Added FriendlyErrorHandlingTest and updated StaffPermissionsTest. These and PermitVerifyRateLimitTest, PermitVerificationTest, LoginControllerTest and GoogleLoginTest passed on PHP 8.4 with SQLite (74 tests, 562 assertions). Vite build and mocked fetch/XHR smoke checks passed.
- Pending browser keyboard and mobile checks, PHP 8.3 verification and full suite. Other suites including IssuedResidentAccountActionsTest and AccountDeactivationTest still expect direct browser 403 responses and may need updated assertions.

### Error popup regression checks (2026-12-13)

- Updated 25 feature test files across admin, authentication, citizen, permits, reports, verification, resident linking and help. Browser denials check redirects and specific warning titles. Retired POST endpoints check HTTP 405 from Laravel's GET fallback. Existing JSON, data integrity and public verification assertions remain in place.
- Fixed Tab and Shift+Tab leaving Close in resources/views/components/feedbacks/error-modal.blade.php. In the isolated local app with built assets, checked the missing-page redirect and AJAX popup at 1280x800 and 390x844. Esc, Close, keyboard containment and returning AJAX focus to the opener passed. No console errors. The signed-in Herd session timed out on initial navigation and the warning was not visible afterward. No physical mobile device was used.
- Full php artisan test on PHP 8.4 with SQLite went from 40 failures to 589 passing, 3 PostgreSQL-only RLS skips, 0 failures (592 tests, 5,080 assertions). No dependency, schema or live database changes.

### Warning card redesign (2026-12-13)

- Updated bootstrap/app.php, resources/js/app.js, resources/views/components/feedbacks/error-modal.blade.php and FriendlyErrorHandlingTest. The compact card shows a fixed public error label under the explanation. No technical dropdown, exception data or action retry. AJAX retains the title/message JSON and receives the same label in X-Error-Code. Both close controls support focus wrap.
- Full SQLite suite initiated before the last label change passed 589 with 3 PostgreSQL skips (5,084 assertions). Final FriendlyErrorHandlingTest passed all 11 (71 assertions), Vite build passed, and the isolated browser displayed the 403 label on desktop and 390x844 mobile. Checked both dismissal controls, Esc, Tab, Shift+Tab and AJAX focus return. No console errors. Removed the temporary storage/framework/popup-qa.php picked up in commit 6c3a3de. No database changes.

### ID uploads by document type (2026-12-14)

- Added config/identity_documents.php. Updated StoreIdentityVerificationIdRequest, citizen IdentityVerificationController and admin IdentityReviewController. Only a matching draft can satisfy required uploads. Passport submission skips back storage and review.
- Updated citizen identity-verifications index, steps/id, steps/review and pending, admin identity-verifications/show and components/scanner/id-scanner. Reused form.input, upload-docu, scanner and staged storage. Scanning and upload remain hidden and disabled until selection. Changing types resets captures and previews.
- Updated IdentityVerificationDraftTest and StaffIdentityReviewAccessTest. SQLite php artisan test --filter=Identity passed 48 tests with 474 assertions. Node mock checks passed for blank, UMID, Passport and reset. Physical camera and browser checks remain pending. No schema or live data changes.

## 2026-12-14 — Direct service-first walk-in intake

- Replaced the resident-first walk-in picker with direct service selection. Staff enter applicant details in the existing application wizard; the resulting request has no user account or resident profile. The request records the staff submitter, identity-check method, and applicant consent.
- Reused the shared application validation, document handling, review, permit processing, and acknowledgment flows. Added submission-token idempotency and updated redirects that previously returned to a resident-specific picker.
- **Files affected:** `ServiceApplicationController.php`, `ResidentController.php`, `routes/web/admin.php`, the admin walk-in and permit views, shared citizen service-request views, and `WalkInApplicationTest.php`.
- **Database:** No schema migration or live data changes. Requests store applicant details; no identity-document images or account/profile are created in this phase.
- **Verification:** `WalkInApplicationTest` passed 12 tests / 161 assertions; `ResidentControllerTest` passed 15 tests / 189 assertions; Pint, `git diff --check`, and the Vite production build passed.
- **Follow-up completed:** Account-aware walk-in intake and staff-side resident registration with transient front/back ID capture are recorded below.

## 2026-12-14 — Account-aware walk-in and staff ID registration

- **Walk-in intake:** The New Walk-in Application route now asks whether the applicant has an existing account. Authorized staff immediately see the current active citizen account list and can filter it by name only; the list shows names without birth dates, contact details, or resident numbers. Staff must still explicitly confirm the selected account against the applicant’s original ID before submission. Applicants without accounts continue to the existing service-first wizard, which creates no profile or account.
- **Resident registration:** Added a separate Permit Management button and profile-only registration form. Staff enter resident details, select an ID type, capture/upload the front and (when applicable) back using the shared scanner, confirm they checked the registry and original ID, and record applicant consent. Verification is completed immediately by the staff member. ID capture files are validated but never stored or attached to the resident profile.
- **Reuse:** Existing service wizard, request processing, idempotency, permissions, `IdentityVerification` model/audit trail, `x-form.input`, `x-form.upload-docu`, `x-scanner.id-scanner`, and shared loading button. Admin identity review copy now describes in-person records without a selfie.
- **Files affected:** `ServiceApplicationController.php`, `ResidentController.php`, `StoreResidentIdCaptureRequest.php`, `routes/web/admin.php`, the admin permit/resident and identity-review views, shared service-request views, the new walk-in/account-search and ID-registration views, and focused feature tests.
- **Database:** Added `2026_12_14_225816_allow_in_person_identity_verification_without_selfie.php` to relax only the existing PostgreSQL in-person selfie requirement. Its rollback refuses when no-selfie in-person records exist. The migration has not been run against the configured database; no live data or schema was changed.
- **Verification:** Walk-in and resident feature suites passed **32 tests / 442 assertions** after the name-only account-search refinement. Pint, production Vite build, route checks, and `git diff --check` passed. Tests use SQLite; PostgreSQL constraint behavior and physical camera capture were not exercised.
- **Remaining:** Review the additive migration before deployment and validate webcam/external-camera capture in the staff workstation environment.

## 2026-12-14 — Direct walk-in permit issuance

- **Completed:** Accountless and account-linked walk-in submissions now issue the official permit directly, recording the submitting staff member as processor and approver. Staff choose a valid-until date using the same 3-month, 6-month, and 1-year presets as Permit Management. Submission opens the permit record instead of an acknowledgment slip.
- **Print and security:** The record displays a print action only after blockchain confirmation. The submitting staff member may print their own walk-in permit with the existing integrity checks; admins may print walk-in permits. The general `permits.print` permission and all non-walk-in print behavior remain unchanged. The walk-in permission label now reflects direct issuance.
- **Reuse and failures:** Extracted shared expiry rules and approval/document/blockchain coordination for both the existing review approval and direct walk-in issuance. Submission-token idempotency prevents duplicate applications/documents. Issuance errors do not display success; the application remains attributable and retryable through the same form.
- **Database:** No schema migration or live data/schema changes.
- **Verification:** `WalkInApplicationTest` passed **19 tests / 250 assertions**; approval, blockchain retry, and blockchain job regressions passed **40 tests / 231 assertions**. Pint, production Vite build, permit route checks, and `git diff --check` passed. Feature tests use SQLite; no live database was changed.
- **UI follow-up:** Removed the standalone registration button from Permit Management; the registration flow, route, and permissions remain unchanged.
- **Walk-in form follow-up:** Moved identity verification before supporting documents and made all staff-assisted uploads optional in the UI and server validation. Barangay-record verification can be submitted without uploading an ID.
- **Applicant age validation:** The walk-in date picker caps date of birth at 14 years ago, with matching server-side validation. Ages below 14 and future dates are rejected; the exact 14-year boundary is accepted.
- **Follow-up verification:** `WalkInApplicationTest` and `ServiceSubmissionRateLimitTest` passed **30 tests / 443 assertions**; Pint and `git diff --check` passed.
- **Privacy flow:** The explicit privacy-consent modal is omitted for staff-assisted walk-ins; citizen applications retain the existing consent gate.
- **Document badge:** Removed compact Beta Document badges from admin and citizen document tables; beta notices and PDF markings remain.

### 2026-12-15 — Permit walk-in modal

- The permit index opens the account question and citizen directory in a native dialog. Service selection still uses the existing manual and registered routes.
- ServiceApplicationController serves directory fragments. The start and account-search views share choice and directory partials with the modal, including the existing form and loading components. No schema changes.
- WalkInApplicationTest passed 21 tests with 285 assertions. JavaScript syntax and git diff --check passed. Authenticated browser verification remains pending.
- Centered the loading indicator and message in walk-in/modal. Updated walk-in/directory to reuse permit table search, applicant cells, badges and selection actions. WalkInApplicationTest passed 21 tests with 289 assertions. Browser appearance remains unverified.
- Walk-in directory and modal now share a 300 ms live search with cancellation and clear-to-reset. Removed the submit button. WalkInApplicationTest passed 21 tests with 291 assertions before widening the responsive modal to max-w-4xl. Browser verification pending.
- Walk-in directory now shows Current citizen accounts instead of the manual shortcut. Added a modal subtitle and removed loading indicators from both search views. Live search and the initial manual choice remain. WalkInApplicationTest passed 21 tests with 295 assertions. JavaScript syntax passed. Visual verification pending.
- Change applicant and related return links now target Permit Management with #new-walk-in. The shared script opens the dialog once and clears the fragment. Removed walk-in/start.blade.php and retained a compatibility redirect. WalkInApplicationTest passed 21 tests with 300 assertions. Simulated DOM checks passed for open and URL cleanup. Browser verification pending.

### 2026-12-15 Permit branding
- Removed global banners from admin and citizen layouts. Updated shared document notice, blockchain proof, admin authentication and permit review, PermitController release feedback, citizen preview JS, verification result and both permit PDF templates (pdf and san-luis). Restored status colors. Preserved non-official warnings, acknowledgments, identifiers, issuance mode and stored PDFs. No database changes.
- Updated PermitVerificationTest, AdminDocumentAuthenticationTest and DocumentReissueTest. With PermitWorkflowTest, 54 passed, 1 skipped, 489 assertions. Vite build, JS syntax and diff checks passed. Browser and PDF visual inspection pending.

### 2026-12-15 Official permit mode
- Set local .env PERMIT_MODE=official and verified Laravel configuration. Reused existing PDF and verification logic. Historical beta labels remain. No database changes. PermitWorkflowTest passed 18 tests with 132 assertions on in-memory SQLite. Separate deployment configuration and visual PDF check remain unverified.

### 2026-12-15 Permit warning cleanup
- Removed banners and watermarks from permits/pdf and san-luis. Updated permits/result, shared beta-notice and blockchain-proof, admin authentication and review, citizen-document-preview.js and validation messages in PermitController and ServiceRequestController. Retained test record status, confirmations and verification checks. No database or stored PDF changes.
- PermitWorkflowTest, PermitVerificationTest and AdminDocumentAuthenticationTest on SQLite had 48 passes, 405 assertions and one skipped preview test requiring Poppler and GD. Production build, JS syntax and diff checks passed. Visual review pending.

### 2026-12-15 Manual payments
- Added approval-time fee snapshots in centavos, one fixed or percentage discount before the first payment attempt, private QR and screenshot uploads, reference uniqueness across all attempts, staff verification with rejection reasons, walk-in cash collection and payment checks for document access, reissue eligibility and physical release. Existing approvals default to free. Existing blockchain issuance and confirmation requirements remain.
- Reused the service catalog, request visibility, roles, permissions, private local disk, audit logger, shared inputs, loading buttons, confirmation dialog and feedback. Admins manage fees, discount definitions and QR settings. Grant staff permits.review and permits.payments to verify, discount or collect cash. Existing print and release permissions still apply.
- Migration adds service_fees, discounts, payment_settings and payments with PostgreSQL RLS, plus original_fee, discount_id, discount_amount, total_due and payment_status on service_requests. No live migration performed. Verify RLS and private persistent storage on deployment.
- SQLite combined run of ManualPaymentTest, PermitWorkflowTest, AdminDocumentAuthenticationTest, WalkInApplicationTest, DocumentReissueTest, PermitVerificationTest and StaffPermissionsTest passed 99 with 1 rendered-preview skip and 1,044 assertions. After adding confirmed-chain release coverage and adjusting dialog handlers, ManualPaymentTest passed 5 with 82 assertions. Vite, simulated dialog and duplicate-submit checks, and git diff --check passed. Browser visual testing and Supabase integration are pending.
- Test on a migrated development database. In Permit Management open Payments and configure the QR account, a fee and a discount. Approve a test application, apply a discount, then submit a screenshot and reference under My Applications. Reject with a reason and verify re-upload with a different reference. Approve proof and confirm release after blockchain confirmation. Repeat with free and cash walk-in requests. Never pay twice to resolve a rejected screenshot.

#### Changed files for manual payments
- app/Http/Controllers/Admin/DocumentAuthenticationController.php
- app/Http/Controllers/Admin/PermitController.php
- app/Http/Controllers/Citizen/ServiceApplicationController.php
- app/Http/Controllers/Citizen/ServiceRequestController.php
- app/Models/ServiceRequest.php
- app/Services/DocumentIssuer.php
- app/Services/PermitApprovalService.php
- app/Services/ServiceRequestEligibility.php
- config/permissions.php
- resources/views/admin/document-authentication/index.blade.php
- resources/views/admin/permits/index.blade.php
- resources/views/admin/permits/partials/table.blade.php
- resources/views/admin/permits/review.blade.php
- resources/views/citizen/applications/partials/table.blade.php
- resources/views/citizen/applications/review.blade.php
- resources/views/citizen/documents/partials/table.blade.php
- routes/web/admin.php
- routes/web/citizen.php
- app/Http/Controllers/Admin/PaymentController.php
- app/Http/Controllers/Admin/PaymentSettingsController.php
- app/Http/Controllers/Citizen/PaymentController.php
- app/Models/Discount.php
- app/Models/Payment.php
- app/Models/PaymentSetting.php
- app/Models/ServiceFee.php
- app/Services/PaymentService.php
- database/migrations/2026_12_15_000001_add_manual_payments.php
- resources/views/admin/payments/confirm.blade.php
- resources/views/admin/payments/index.blade.php
- resources/views/admin/payments/request.blade.php
- resources/views/admin/payments/settings.blade.php
- resources/views/citizen/applications/partials/payment.blade.php
- resources/views/components/payment-summary.blade.php
- tests/Feature/ManualPaymentTest.php
- docs/development-progress.md

### 2026-12-15 Payment Management, QR options and downloadable receipts
- Separate permission-aware admin navigation for verification, receipts, fees, discounts and payment methods. Full-width verification action opens a request-specific modal. Citizen wallet actions and application payment buttons use one responsive dialog with method selection, private QR, reference, screenshot, status and PDF download. Reused table actions, upload-docu, modal, input, button, confirmation, audit, local disk, live sync and DomPDF.
- Migration 2026_12_15_000002 extends payment_settings with name, active and revision. It preserves the original account and aligns the PostgreSQL sequence. Payments store the selected account ID and name plus a unique receipt number. Existing paid rows get stable internal receipt numbers. Historical online payments without provider data display QR payment. No live database changes. Receipts confirm payment and do not replace government official receipts.
- Test after migration on a development database. Configure two active methods, select each in My Documents, verify the QR and account match, then submit proof. Check inactive and stale options fail. Reject and resubmit with a different reference. Approve and download the same PDF receipt as staff and citizen. Check walk-in cash receipts, permission denials and mobile layouts.
- Final payment-only rerun passed 6 tests with 128 assertions. Combined SQLite payment, permit workflow, document authentication, reissue, verification, walk-in and permissions suites passed 100 tests with 1 Poppler/GD preview skip and 1,092 assertions. Production build, JS syntax, simulated selection, retry, duplicate-click and live refresh checks, and git diff --check passed. Browser visual checks, printed layout and live PostgreSQL/RLS verification remain pending.

#### Changed files for Payment Management and receipts
- app/Http/Controllers/Admin/PaymentController.php
- app/Http/Controllers/Admin/PaymentSettingsController.php
- app/Http/Controllers/Citizen/PaymentController.php
- app/Http/Controllers/Shared/PaymentReceiptController.php
- app/Models/Payment.php
- app/Models/PaymentSetting.php
- app/Services/PaymentService.php
- app/Services/PaymentReceipt.php
- database/migrations/2026_12_15_000002_add_payment_options_and_receipts.php
- routes/web/admin.php
- routes/web/citizen.php
- resources/js/app.js
- resources/js/global/payments.js
- resources/views/layouts/admin.blade.php
- resources/views/admin/permits/index.blade.php
- resources/views/admin/payments/{index,nav,request,review,settings}.blade.php
- resources/views/citizen/applications/review.blade.php
- resources/views/citizen/applications/partials/{payment,payment-panel,payment-dialog}.blade.php
- resources/views/citizen/documents/index.blade.php
- resources/views/citizen/documents/partials/table.blade.php
- resources/views/components/{admin/modal,tables/action,payment-summary}.blade.php
- resources/views/payments/{receipt,summary}.blade.php
- tests/Feature/ManualPaymentTest.php
- docs/development-progress.md

### 2026-12-15 Service fees, special rates and payment controls
- Added an explicit BarangayFeeSeeder for clearance and proof of residency at ₱60 each, free indigency, regular Cedula at ₱10 and a staff-verified Senior Citizen Cedula final price of ₱5. Barangay ID ₱60 and filing ₱50 are separate fee listings only. Neither enables a new application or adds a surcharge. Business clearance remains unchanged.
- Reused existing service fees and discounts, server-side permit approval and walk-in issuance, private documents, audit logging, form inputs and loading buttons. The shared approval control lists applicable discounts with final amounts. Approval checks the fee under lock and snapshots discount names and amounts. Payment buttons and single-line form controls use 56px height, with equal widths for paired approval actions and existing compact icon actions.
- Deployment pending. Review pending migrations and apply the payment migrations in order through 2026_12_15_000003_scope_payment_discounts.php. Then run php artisan db:seed --class=BarangayFeeSeeder on the approved target. Re-running restores these listed prices and the named senior rate. Previously approved requests keep their totals. No live Supabase writes performed.
- Verification on SQLite in memory passed 45 payment, walk-in and permit workflow tests with 561 assertions. The expanded ManualPaymentTest rerun passed 9 tests with 165 assertions, including repeat seeding, service restrictions, stale prices and discounted approval. Vite production build and git diff --check passed. Live PostgreSQL and visual browser checks pending.
- Manual checks after setup. Inspect Payment Management > Service fees and Discounts. Approve regular and eligible senior Cedulas and check ₱10 and ₱5 respectively. Confirm the senior rate does not appear on clearance, free indigency requires no payment, and filing is not included in any other service.

#### Files for service fees and special rates
- config/barangay_services.php
- database/migrations/2026_12_15_000003_scope_payment_discounts.php
- database/seeders/BarangayFeeSeeder.php
- app/Models/{Discount,ServiceFee}.php
- app/Services/{PaymentService,DocumentIssuer,PermitApprovalService}.php
- app/Http/Controllers/Admin/{PaymentSettingsController,PermitController}.php
- app/Http/Controllers/Citizen/ServiceApplicationController.php
- resources/views/components/{approval-pricing,payment-summary}.blade.php
- resources/views/admin/payments/{settings,request,review}.blade.php
- resources/views/admin/permits/review.blade.php
- resources/views/citizen/service-requests/review.blade.php
- resources/views/citizen/applications/partials/{payment,payment-dialog}.blade.php
- resources/views/payments/summary.blade.php
- tests/Feature/ManualPaymentTest.php
- docs/development-progress.md

### 2026-12-15 Supabase payment activation
- With explicit approval, verified payment migrations 000001 and 000002 were already recorded, applied only 2026_12_15_000003_scope_payment_discounts and ran BarangayFeeSeeder. This completes the pending database deployment above.
- Read back all three migration records and all six expected fee amounts from the configured Supabase database. Verified the senior final price is ₱5 on a ₱10 Cedula and does not apply to Barangay Clearance. Filing and Barangay ID remain listings only. No live test applications or payments created.

### 2026-12-15 Service Fees cleanup
- Removed Barangay ID and Filing Fee from config/barangay_services.php, app/Models/ServiceFee.php, database/seeders/BarangayFeeSeeder.php and resources/views/admin/payments/settings.blade.php. Reused the service catalog for display and edit validation. Existing Supabase records were left untouched.
- tests/Feature/ManualPaymentTest.php passed 9 tests with 172 assertions on in-memory SQLite, including hidden legacy rows and rejected edits. git diff --check passed.
- Follow-up with explicit user approval removed only barangay_id and filing from Supabase service_fees with audit entries. Verified all five remaining rows were unchanged and confirmed the saved amounts after commit.

### 2026-12-15 Automatic senior Cedula pricing
- New Cedula approvals apply the existing ₱5 final price starting on the 60th birthday in Manila. Online and registered applications use the linked birth date when present. Accountless walk-ins use age calculated from the validated birth date. Older records without a profile birth date use recorded age. The rate cannot be selected manually, stacked or edited in payment settings. Missing or invalid senior configuration pauses eligible approvals. Existing approved totals stay unchanged.
- Reused the approval transaction, fee snapshot, audit logger, pricing component, walk-in age preview and receipt. No migration, reseeding or live data changes.
- Changed app/Models/{Discount,ServiceRequest}.php, app/Services/{DocumentIssuer,PaymentService}.php, app/Http/Controllers/{Admin/PaymentSettingsController,Citizen/ServiceApplicationController}.php, database/seeders/BarangayFeeSeeder.php, resources/views/{admin/payments/settings,admin/permits/review,citizen/service-requests/create,components/approval-pricing,payments/receipt}.blade.php, tests/Feature/{ManualPaymentTest,Admin/WalkInApplicationTest}.php and this log.
- SQLite ManualPaymentTest, WalkInApplicationTest, PermitWorkflowTest and ServiceSubmissionRateLimitTest passed 63 tests with 819 assertions. Vite build, git diff --check and simulated walk-in preview checks passed. Visual browser review pending.

### 2026-12-15 Payment Management table styling
- Updated resources/views/admin/payments/{nav,index,settings}.blade.php with Audit Logs tab styling, shared table cards, count toolbars, status badges, mobile card footers and modal actions across all five tabs. Payment methods now use table rows with QR thumbnails. No database or payment logic changes.
- ManualPaymentTest and AdminAuditLogTest passed on in-memory SQLite with 18 tests and 237 assertions. Vite production build passed. Checked mobile markup against mobile-tables.css. Browser visual review pending.

### 2026-12-16 Payment Management controls and row actions
- Added live search, Manila date ranges, newest/oldest sorting and tab-specific filters across all five tables. Settings use last update time. Unsaved fees remain visible without a date filter.
- Updated app/Http/Controllers/Admin/{PaymentController,PaymentSettingsController}.php, resources/views/admin/payments/{index,settings,nav,toolbar}.blade.php, resources/views/components/{tables/action,admin/modal,admin/modal-script}.blade.php and tests/Feature/ManualPaymentTest.php.
- Reused AdminTableQuery, table toolbar, action tooltips and confirmation forms. Extracted modal initialization for live results. No database or processing changes.
- SQLite ManualPaymentTest and AdminAuditLogTest passed (20 tests, 277 assertions). Vite build passed. Desktop and mobile browser review pending.

### 2026-12-16 Payment Management summary cards
- Added four shared x-admin.stat-card summaries above all five tabs in resources/views/admin/payments/{nav,stats}.blade.php. Both app/Http/Controllers/Admin/{PaymentController,PaymentSettingsController}.php index methods use app/Models/Payment.php managementStats() independently of table filters. Only paid amounts count toward collections. Manila days use UTC confirmation boundaries.
- Updated tests/Feature/ManualPaymentTest.php. Payment and audit suites passed on in-memory SQLite (21 tests, 294 assertions). Vite build and git diff --check passed. No schema or live data changes. Browser and PostgreSQL verification pending.

### 2026-12-16 Admin receipt dialog
- Updated resources/views/{admin/payments/review,payments/summary,components/admin/modal}.blade.php to display paid receipts as one compact panel with an accessible title and corner close button. Existing verification and citizen layouts retain their defaults.
- Updated tests/Feature/ManualPaymentTest.php. Payment and audit suites passed on SQLite (21 tests, 295 assertions). Vite build and git diff --check passed. No database changes. Browser review pending.

### 2026-12-16 Payment header actions
- Moved the method and discount Add buttons from the toolbar to the shared page-header slot in resources/views/admin/payments/{nav,toolbar,settings}.blade.php. Retained tab-specific dialog targets. No backend or database changes.
- ManualPaymentTest passed on SQLite (14 tests, 246 assertions). Vite build and git diff --check passed. Browser review pending.

### 2026-12-16 Payment method availability icons
- Added circle-slash and circle-check to resources/views/components/tables/action.blade.php and selected them in resources/views/admin/payments/settings.blade.php for Disable and Enable. Existing labels, colors and confirmation form retained. No database changes.
- ManualPaymentTest passed on SQLite (14 tests, 246 assertions). Browser review pending.

### 2026-12-16 Admin navigation and titles
- Aligned the shared admin layout and page headers, browser titles, links and accessibility labels in admin users, residents, permits, payments, smart-contracts, tickets, contact-messages, dashboard and reports. Updated config/permissions.php display names, ExportService.php export title and seven feature test files. Reused existing Blade components. No database or authorization changes.
- Nine SQLite feature suites passed (105 tests, 1,148 assertions). Static label scan and git diff --check passed. Browser review pending.

### 2026-12-16 Removed permit e-signatures
- Removed the admin modal, routes, controller, signing service, configuration, migration files and signature fixtures. Restored DocumentIssuer, permit templates, shared checkbox and validation behavior. Printed official names and manual signature areas remain.
- Existing PDFs and database records were untouched. No signature key or migration is required for issuance.
- Seven SQLite suites completed with 99 passed, 1 skipped and 1,061 assertions. Vite build and git diff --check passed. The old admin endpoint is absent.

### 2026-12-16 Citizen two-factor login
- User::requiresTwoFactor() enforces verified account contacts even when the saved preference is off. Barangay-issued accounts with neither email nor phone skip the code. Optional resident profile contacts alone do not verify a login destination.
- LoginController (including resident password setup) and GoogleController reuse OtpService and the existing chooser. UpdatesTwoFactor prevents citizen overrides. Citizen profile and shared security views show automatic status. Staff and admin behavior is unchanged.
- Updated authentication, Google, profile, issued-account, audit and intended redirect tests. SQLite in memory passed 169 tests with 1,414 assertions. No schema or live data changes. Live email and SMS delivery remain untested.

### 2026-12-16 Render ledger and deployment diagnostics
- BlockchainLedgerController::statsData caches ISO dates under a new key using CacheVersion and the existing stat card. Restricted cache deserialization stays enabled.
- SyncContractDeployment and blockchain/scripts/registry-cli.js distinguish deployment validation failures using safe messages and existing audit logging. No schema or contract changes.
- AdminBlockchainLedgerTest and SyncContractDeploymentTest passed on SQLite in memory (9 tests, 58 assertions). Node syntax and local mock checks for network, address and owner failures passed. Missing RPC returned the expected failure.
- Pending Render redeploy to identify the production sync failure. No live RPC or Supabase changes.

### 2026-12-16 Sepolia bytecode match
- Read-only eth_chainId and eth_getCode verified chain 11155111 and registry 0xC4B7b0828Fabc1a797a2c99e6DaB7A4140F8AaEb. Restored blockchain/contracts/PermitRegistry.sol from 1bcb965 using the saved Hardhat build input as evidence.
- Forced Hardhat build (solc 0.8.24, Paris, optimizer 200) reproduced the deployed runtime keccak256 0x3bfbc5755641af7865910ed252b79ac72edab2e3a4f180e2bfae755152a32c77. Existing Docker compile and strict CLI checks unchanged.
- Hardhat 33 passed. AdminBlockchainLedgerTest and SyncContractDeploymentTest 9 passed, 58 assertions on SQLite in memory. No live writes or schema changes. Pending Render rebuild and startup verification against the same address.

### 2026-12-16 Permit approval latency
- Removed the synchronous contractInfo call in app/Services/PermitApprovalService.php. Existing RecordPermitOnBlockchain job handles paused contracts after commit. PDF generation and storage remain synchronous. No schema changes.
- Updated PermitBlockchainDispatchTest, WalkInApplicationTest and DocumentReissueTest. These suites plus PermitBlockchainJobsTest and PermitBlockchainRetryTest passed on in-memory SQLite (57 tests, 563 assertions).
- Pending deployed latency measurement and worker verification. Paused status appears after job processing.

### 2026-12-16 Citizen payment modal
- Updated citizen applications partials payment-dialog.blade.php and payment-panel.blade.php and resources/js/global/payments.js (bindPaymentDialog) for application review and My Documents. Reused modal, payment summary, input, upload and loading button. Selected method reveals configured QR and proof form. MariBank uses the InstaPay label shown in the reference.
- No schema or payment processing changes. ManualPaymentTest passed on SQLite in memory (14 tests, 246 assertions). Vite emitted the updated JS and CSS. Pending authenticated desktop and mobile visual comparison with configured QR artwork.

### 2026-12-16 Admin permit payment card placement
- In resources/views/admin/permits/review.blade.php, moved admin.payments.request into a separate card below Submitted Documents for approved applications. No database or permission changes.
- Vite build passed. ManualPaymentTest passed on in-memory SQLite (14 tests, 246 assertions). Browser appearance unverified.

### 2026-12-16 Citizen transaction history
- Added Transaction History to layouts/citizen.blade.php. routes/web/citizen.php and Citizen/PaymentController serve citizen/payments/index and partials/table using My Documents lazy loading, table components, pagination and visibleToCitizen.
- Shared/PaymentReceiptController and PaymentReceipt reuse eligibility checks, audit logging and the existing PDF for inline printing. Downloads remain available. No schema changes.
- ManualPaymentTest passed on SQLite in memory (14 tests, 263 assertions), including history, receipt visibility and cross-account denial. Authenticated desktop/mobile layout and browser printing remain unverified.

### 2026-12-16 Paid document actions and history verification
- citizen/documents/partials/table hides the wallet action for paid documents. ManualPaymentTest checks paid removal, unpaid availability and history receipt access. No schema changes.
- 14 payment tests passed in SQLite memory (272 assertions including six extra fixture-render checks in a temporary test copy). Headless Chrome at 1366 and 390 px confirmed matching shared tables/cards and pagination. Both receipt clicks requested the sample inline PDF, via View Details on mobile. Native print dialog and physical printing untested.

### 2026-12-16 Citizen receipt modal
- Updated citizen/payments/index and partials/table to open the shared modal with payments/summary, Cancel and Download PDF. Existing summary downloads remain the default elsewhere. No database or authorization changes.
- ManualPaymentTest passed on in-memory SQLite (14 tests, 273 assertions). Headless Chrome with rendered test fixtures at 390 and 1366 px verified opening, Cancel, reopening and downloads matching the Laravel PDF byte for byte. Mobile Chrome timed out on shutdown after saving the screenshot and download.

### 2026-12-16 Admin permit action sizing
- admin/permits/review and admin/payments/request share compact sizing for View receipt, Print permit, Release Document and Update Print Allowance. Matched mobile card padding. Reused form and table actions. No schema or behavior changes.
- Vite build passed. SQLite payment lifecycle fixture passed (1 test, 90 assertions). Chrome measured all four at 308 × 40 on 390px mobile and 345 × 40 on 1366px desktop, with 14px text.

### 2026-12-16 Unpaid permit payment buttons
- admin/payments/request.blade.php reuses the permit action class for Apply discount, Payment verification and Mark paid in cash. Removed extra verification margin. No payment logic or schema changes.
- Vite passed. SQLite payment fixture suite passed (4 tests, 151 assertions). Chrome online and walk-in forms measured 308 × 40 at 390px and 345 × 40 at 1366px, with 16px gaps.

### 2026-12-16 Citizen receipt footer sizing
- citizen/payments/partials/table uses equal grid columns for the existing Cancel button and Download PDF link. No database or logic changes.
- Vite and SQLite lifecycle fixture passed (1 test, 95 assertions). Chrome measured 158 × 40 each at 390px and 195 × 40 each at 1366px. Cancel and reopen worked, both PDFs matched the test receipt. Mobile Chrome timed out on exit after capture and download.

### 2026-12-16 Shared admin and citizen receipt footer
- Added payments/receipt-footer and reused it in admin/payments/review and citizen/payments/partials/table. Paid receipts keep role-specific download routes. Verification forms and database unchanged.
- Vite passed. ManualPaymentTest lifecycle with temporary SQLite fixture checks passed (1 test, 97 assertions). Chrome tested Permit Review and Payments & Fees at 390px and 1366px. Buttons matched the citizen dimensions (158 × 40 and 195 × 40), Cancel and reopen worked, and all four downloads matched the sample PDF. Mobile Chrome processes timed out on exit after capturing results.

### 2026-12-16 Admin payment verification controls
- admin/payments/review.blade.php uses compact sizing for Approve payment, Reject payment and Confirm rejection. Existing forms, validation and confirmation behavior retained. No database changes.
- Vite and SQLite lifecycle fixture passed (1 test, 96 assertions). Chrome measured all three controls in Permit Review and Payments & Fees at 332 × 40 on 390px and 349 × 40 on 1366px. Rejection expanded with a required reason and no horizontal overflow.

### 2026-12-16 Cross-user authorization tests
- Added tests/Feature/CrossUserAccessTest.php using RefreshDatabase, existing factories, fake storage and mocked signed URLs. Two verified citizens, staff without grants and staff with users.view exercise portal boundaries, personal records, service submissions, identity files, tickets, payments, notifications, privacy requests and protected admin modules. Checked auth and role middleware on every registered admin and citizen route.
- SQLite in memory passed 6 new tests (518 assertions) and 127 existing tests (1,435 assertions). The skipped QR redaction test passed separately (20 assertions) with PDFTOPPM_PATH set to the installed executable for that process. Total 134 passed. Pint formatted the test.
- No application, schema, live data or policy changes. Route middleware coverage does not prove every action and permission combination. Live PostgreSQL RLS and private storage policies remain separate checks.

### 2026-12-16 BrgyChainTESTDB API privilege hardening
- Applied Supabase migrations revoke_public_table_truncate_from_api_roles and revoke_default_truncate_for_postgres_public_tables to BrgyChainTESTDB only. Removed TRUNCATE for anon and authenticated on existing public tables and from postgres defaults in public. Both roles went from 28 to 0 tables. Other table grants matched the original fingerprint. Supabase-managed supabase_admin defaults still include TRUNCATE, so recheck new tables created under that role.
- Laravel live read-only checks passed for 33 public tables with zero rows fetched. INSERT, UPDATE and DELETE permissions remained on all 33 for the Laravel connection. security:check-rls passed. No live business writes performed.
- Full PHPUnit suite on isolated SQLite passed 630 tests with 6,163 assertions. The three PostgreSQL-only tests skipped there passed separately on BrgyChainTESTDB with 48 assertions (633 total passing). Used the installed pdftoppm executable for the test process.
- No application code changes. BarangayChainPH unchanged, with TRUNCATE still granted on 28 tables per API role. Production rollout pending approval.

### 2026-12-16 BarangayChainPH production API privilege hardening
- Applied approved Supabase migration revoke_api_truncate_on_existing_and_future_public_tables. Removed TRUNCATE for anon and authenticated from existing public tables and postgres defaults in public.
- Live metadata checks confirmed 28 to 0 tables for each API role, RLS still enabled on 32/32, postgres read/write privileges on all 32, unchanged RLS policies and matching other table and default grants. No business records or application code changed. No production write tests or deployed app session tests.
- Recheck future tables created by supabase_admin because its managed default grants remain in place.
